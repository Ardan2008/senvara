<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import axios from 'axios'
import { useRoute, useRouter } from 'vue-router'
import { AlertCircle, Bot, Check, CircleHelp, Clock3, Copy as CopyIcon, Info, LoaderCircle, Menu, Pencil, Plus, RotateCw, Search, Send, ShieldCheck, Sparkles, UserRound } from 'lucide-vue-next'
import ConversationSidebar from '@/components/features/ai/ConversationSidebar.vue'
import AIResponseRenderer from '@/components/features/ai/AIResponseRenderer.vue'
import AIApprovalProposalCard from '@/components/features/approval/AIApprovalProposalCard.vue'
import { sendAIMessage, editAIMessage, getAIConversations, getAIConversation, searchAIConversations, setAIConversationPinned, renameAIConversation, deleteAIConversation } from '@/services/ai'
import type { AIChatData, AIChatRequestError, AIChartPayload, AIConversationMessage, AIConversationSummary, AIMessageEditPayload, AIToolName } from '@/types/ai'
import type { ApprovalProposalPayload } from '@/types/approval'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Sheet, SheetContent } from '@/components/ui/sheet'
import { Textarea } from '@/components/ui/textarea'

interface ChatMessage {
  id: string
  databaseId?: number
  role: 'owner' | 'assistant'
  text: string
  state: 'ready' | 'loading' | 'error'
  clientMessageId?: string
  retryClientMessageId?: string
  toolUsed?: AIToolName | null
  toolData?: Record<string, unknown> | null
  charts?: AIChartPayload[]
  approvalProposal?: ApprovalProposalPayload | null
  error?: string
}

const messagesByThread = reactive(new Map<string, ChatMessage[]>())
const pendingThreads = reactive(new Set<string>())
const activeThreadKey = ref<string | null>(null)
const draft = ref('')
const conversationElement = ref<HTMLElement | null>(null)
const sidebarExpanded = ref(true)
const mobileHistoryOpen = ref(false)
const route = useRoute()
const router = useRouter()

const conversations = ref<AIConversationSummary[]>([])
const conversationsLoading = ref(false)
const conversationsError = ref('')
let conversationsVersion = 0

const conversationLoadingKey = ref<string | null>(null)
const conversationError = ref('')
let conversationLoadVersion = 0

const searchOpen = ref(false)
const searchQuery = ref('')
const searchResults = ref<AIConversationSummary[]>([])
const searchLoading = ref(false)
const searchError = ref('')
let searchVersion = 0
let searchTimer: ReturnType<typeof setTimeout> | undefined

const renameTarget = ref<AIConversationSummary | null>(null)
const renameTitle = ref('')
const renameLoading = ref(false)
const renameError = ref('')
const deleteTarget = ref<AIConversationSummary | null>(null)
const deleteLoading = ref(false)
const deleteError = ref('')
const shareTarget = ref<AIConversationSummary | null>(null)
const pinningIds = reactive(new Set<number>())
const toastMessage = ref('')
const toastIsError = ref(false)
let toastTimer: ReturnType<typeof setTimeout> | undefined
const editingMessageId = ref<string | null>(null)
const editingDraft = ref('')
const editError = ref('')
const editPending = ref(false)
const editRequestId = ref<string | null>(null)
const lastEditAttemptFingerprint = ref<string | null>(null)
const discardEditConfirmationOpen = ref(false)
const discardEditTarget = ref<ChatMessage | null>(null)
const copiedMessageId = ref<string | null>(null)
let copiedMessageTimer: ReturnType<typeof setTimeout> | undefined

const currentMessages = computed(() => activeThreadKey.value ? messagesByThread.get(activeThreadKey.value) || [] : [])
const editingMessage = computed(() => currentMessages.value.find(message => message.id === editingMessageId.value) || null)
const activeConversationId = computed(() => {
  const key = activeThreadKey.value
  return key?.startsWith('conversation:') ? Number(key.slice('conversation:'.length)) : null
})
const isCurrentThreadPending = computed(() => Boolean(activeThreadKey.value && pendingThreads.has(activeThreadKey.value)))
const isCurrentConversationLoading = computed(() => activeThreadKey.value !== null && conversationLoadingKey.value === activeThreadKey.value)
const showReadOnlyBanner = computed(() => {
  if (editingMessageId.value || editPending.value || isCurrentThreadPending.value || isCurrentConversationLoading.value) return false
  if (!activeThreadKey.value) {
    const routeConversation = Array.isArray(route.query.conversation)
      ? route.query.conversation[0]
      : route.query.conversation
    return !routeConversation
  }

  const key = activeThreadKey.value
  if (key.startsWith('conversation:')) return false

  const messages = currentMessages.value
  if (messages.length === 0) return key.startsWith('draft:')

  const hasPersistedOwnerMessage = messages.some(message => message.role === 'owner' && message.databaseId !== undefined)
  const firstReplyFailedWithoutSaving = !hasPersistedOwnerMessage
    && messages.some(message => message.role === 'assistant' && message.state === 'error')

  return firstReplyFailedWithoutSaving
})
const canSend = computed(() => draft.value.trim().length > 0 && draft.value.trim().length <= 2000 && !isCurrentThreadPending.value && !editingMessageId.value)
const canSendEditedMessage = computed(() => {
  const original = editingMessage.value?.text
  const updated = editingDraft.value.trim()
  return Boolean(original !== undefined && updated && updated.length <= 2000 && updated !== original && !editPending.value && !isCurrentThreadPending.value)
})
const canSaveRename = computed(() => renameTitle.value.trim().length > 0 && renameTitle.value.trim().length <= 100 && !renameLoading.value)
const examples = [
  { label: 'Summarize my sales for the last 7 days', prompt: 'Summarize my sales for the last 7 days.' },
  { label: 'Which products sold the most this month?', prompt: 'Which products sold the most in the last 30 days?' },
  { label: 'How much profit did I make this month?', prompt: 'Calculate my profit for the last 30 days.' },
  { label: 'Which products are low on stock?', prompt: 'Show me my low-stock products.' },
  { label: 'Summarize my expenses this week', prompt: 'Summarize my expenses for the last 7 days.' },
  { label: 'Suggest a promotion idea', prompt: 'Suggest a promotion idea based on my products.' },
]
watch(() => [activeThreadKey.value, currentMessages.value.length], async () => {
  await nextTick()
  if (conversationElement.value) conversationElement.value.scrollTop = conversationElement.value.scrollHeight
})
watch(searchQuery, (value) => {
  if (!searchOpen.value) return
  if (searchTimer) clearTimeout(searchTimer)
  const version = ++searchVersion
  if (!value.trim()) {
    void runConversationSearch('', version)
    return
  }
  searchLoading.value = true
  searchTimer = setTimeout(() => { void runConversationSearch(value.trim(), version) }, 250)
})
watch(searchOpen, (open) => {
  if (!open) {
    searchVersion++
    if (searchTimer) clearTimeout(searchTimer)
    return
  }
  const version = ++searchVersion
  void runConversationSearch('', version)
})

function newUuid() { return globalThis.crypto.randomUUID() }
function threadKeyFor(id: number) { return `conversation:${id}` }
function formatUpdatedAt(value: string) {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}
function getErrorMessage(error: unknown) {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data
    const errors = data?.errors as Record<string, string[]> | undefined
    const first = errors ? Object.values(errors).flat()[0] : undefined
    const requestError = error as typeof error & AIChatRequestError
    if (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT') {
      return `The assistant request timed out after 75 seconds. You can retry this message. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    if (error.response?.status === 401) return 'Your session has expired. Please sign in again.'
    if (error.response?.status === 429) return 'The assistant is receiving too many requests. Please wait a moment and retry.'
    if (error.response?.status === 503) {
      return `The assistant could not complete this request. Please retry. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    if (!error.response) {
      return `Unable to reach the AI assistant. Check your connection and retry. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    return first || data?.message || 'The assistant could not answer right now. Please try again.'
  }
  return 'An unexpected error occurred. Please try again.'
}
async function refreshConversations() {
  const version = ++conversationsVersion
  conversationsLoading.value = true
  conversationsError.value = ''
  try {
    const result = await getAIConversations(1, 100)
    if (version === conversationsVersion) conversations.value = result.data
  } catch (error) {
    if (version !== conversationsVersion) return
    conversationsError.value = axios.isAxiosError(error)
      ? error.response?.data?.message || 'Unable to load recent conversations.'
      : 'Unable to load recent conversations.'
  } finally {
    if (version === conversationsVersion) conversationsLoading.value = false
  }
}

function updateConversationInLists(updated: AIConversationSummary) {
  const apply = (items: AIConversationSummary[]) => {
    const index = items.findIndex(item => item.id === updated.id)
    if (index >= 0) items[index] = { ...items[index], ...updated }
    return [...items].sort((a, b) => Number(b.is_pinned) - Number(a.is_pinned) || new Date(b.updated_at).getTime() - new Date(a.updated_at).getTime())
  }
  conversations.value = apply(conversations.value)
  searchResults.value = apply(searchResults.value)
}

function removeConversationFromLists(id: number) {
  conversations.value = conversations.value.filter(item => item.id !== id)
  searchResults.value = searchResults.value.filter(item => item.id !== id)
  messagesByThread.delete(threadKeyFor(id))
  if (activeThreadKey.value === threadKeyFor(id)) {
    activeThreadKey.value = null
    draft.value = ''
    clearConversationQuery()
  }
}

function clearConversationQuery() {
  const query = { ...route.query }
  delete query.conversation
  void router.replace({ query })
}

function showToast(message: string, isError = false) {
  toastMessage.value = message
  toastIsError.value = isError
  if (toastTimer) clearTimeout(toastTimer)
  toastTimer = setTimeout(() => { toastMessage.value = '' }, 3200)
}

function apiErrorMessage(error: unknown, fallback: string) {
  return axios.isAxiosError(error)
    ? error.response?.data?.message || fallback
    : fallback
}

async function toggleConversationPin(conversation: AIConversationSummary) {
  if (pinningIds.has(conversation.id)) return
  pinningIds.add(conversation.id)
  try {
    const updated = await setAIConversationPinned(conversation.id, !conversation.is_pinned)
    updateConversationInLists({ ...conversation, ...updated })
  } catch (error) {
    showToast(apiErrorMessage(error, 'Unable to update the pinned chat.'), true)
  } finally {
    pinningIds.delete(conversation.id)
  }
}

function openRenameDialog(conversation: AIConversationSummary) {
  renameTarget.value = conversation
  renameTitle.value = conversation.title
  renameError.value = ''
}

function closeRenameDialog() {
  if (renameLoading.value) return
  renameTarget.value = null
  renameError.value = ''
}

async function saveConversationRename() {
  const target = renameTarget.value
  const title = renameTitle.value.trim()
  if (!target || !title || title.length > 100 || renameLoading.value) return
  renameLoading.value = true
  renameError.value = ''
  try {
    const updated = await renameAIConversation(target.id, title)
    updateConversationInLists({ ...target, ...updated })
    renameTarget.value = null
    showToast('Chat renamed.')
  } catch (error) {
    renameError.value = apiErrorMessage(error, 'Unable to rename this chat.')
  } finally {
    renameLoading.value = false
  }
}

function openDeleteDialog(conversation: AIConversationSummary) {
  deleteTarget.value = conversation
  deleteError.value = ''
}

function closeDeleteDialog() {
  if (deleteLoading.value) return
  deleteTarget.value = null
  deleteError.value = ''
}

async function confirmDeleteConversation() {
  const target = deleteTarget.value
  if (!target || deleteLoading.value) return
  deleteLoading.value = true
  deleteError.value = ''
  try {
    await deleteAIConversation(target.id)
    removeConversationFromLists(target.id)
    deleteTarget.value = null
    showToast('Chat deleted.')
  } catch (error) {
    deleteError.value = apiErrorMessage(error, 'Unable to delete this chat.')
  } finally {
    deleteLoading.value = false
  }
}

function conversationUrl(id: number) {
  const resolved = router.resolve({ name: 'app.ai-assistant', query: { conversation: String(id) } })
  return new URL(resolved.href, window.location.origin).toString()
}

async function copyConversationLink(conversation: AIConversationSummary, closeShareDialog = false) {
  try {
    await navigator.clipboard.writeText(conversationUrl(conversation.id))
    if (closeShareDialog) shareTarget.value = null
    showToast('Link copied!')
  } catch {
    showToast('Unable to copy the link. Check clipboard permissions and try again.', true)
  }
}

function handleRenameOpenChange(open: boolean) { if (!open) closeRenameDialog() }
function handleDeleteOpenChange(open: boolean) { if (!open) closeDeleteDialog() }
function handleShareOpenChange(open: boolean) { if (!open) shareTarget.value = null }

function toChatMessages(records: AIConversationMessage[]): ChatMessage[] {
  const ownerById = new Map<number, ChatMessage>()
  const assistantByOwnerId = new Map<number, ChatMessage>()
  for (const record of records) {
    if (record.role === 'owner') {
      ownerById.set(record.id, {
        id: `owner:${record.id}`,
        databaseId: record.id,
        role: 'owner',
        text: record.content,
        state: 'ready',
        clientMessageId: record.client_message_id || undefined,
      })
    } else if (record.reply_to_id !== null) {
      assistantByOwnerId.set(record.reply_to_id, {
        id: `assistant:${record.id}`,
        databaseId: record.id,
        role: 'assistant',
        text: record.content,
        state: 'ready',
        toolUsed: record.tool_used,
        toolData: record.tool_data,
        charts: record.charts ?? [],
        approvalProposal: record.approval_proposal ?? null,
      })
    }
  }

  const output: ChatMessage[] = []
  for (const record of records) {
    if (record.role !== 'owner') continue
    const ownerMessage = ownerById.get(record.id)
    if (!ownerMessage) continue
    output.push(ownerMessage)
    const assistant = assistantByOwnerId.get(record.id)
    output.push(assistant || {
      id: `retry:${record.id}`,
      role: 'assistant',
      text: '',
      state: 'error',
      retryClientMessageId: ownerMessage.clientMessageId,
      error: 'This reply did not complete. You can retry it.',
    })
  }
  return output
}

async function openConversation(id: number) {
  const key = threadKeyFor(id)
  activeThreadKey.value = key
  draft.value = ''
  mobileHistoryOpen.value = false
  conversationError.value = ''
  void router.replace({ query: { ...route.query, conversation: String(id) } })
  if (messagesByThread.has(key)) return

  const version = ++conversationLoadVersion
  conversationLoadingKey.value = key
  try {
    const conversation = await getAIConversation(id)
    messagesByThread.set(key, toChatMessages(conversation.messages))
  } catch (error) {
    if (version === conversationLoadVersion && activeThreadKey.value === key) {
      conversationError.value = axios.isAxiosError(error)
        ? error.response?.data?.message || 'Unable to load this conversation.'
        : 'Unable to load this conversation.'
    }
  } finally {
    if (version === conversationLoadVersion && conversationLoadingKey.value === key) conversationLoadingKey.value = null
  }
}

function startNewChat() {
  if (activeThreadKey.value?.startsWith('draft:') && !(messagesByThread.get(activeThreadKey.value)?.length)) {
    messagesByThread.delete(activeThreadKey.value)
  }
  const key = `draft:${newUuid()}`
  messagesByThread.set(key, [])
  activeThreadKey.value = key
  conversationError.value = ''
  draft.value = ''
  mobileHistoryOpen.value = false
  clearConversationQuery()
  void nextTick(() => document.getElementById('ai-message')?.focus())
}

function canEditMessage(message: ChatMessage) {
  return message.role === 'owner' && message.databaseId !== undefined && activeConversationId.value !== null && !isCurrentThreadPending.value
}

function resizeEditingTextarea() {
  const textarea = document.querySelector<HTMLTextAreaElement>('[data-ai-edit-textarea]')
  if (!textarea) return
  textarea.style.height = 'auto'
  textarea.style.height = `${Math.max(textarea.scrollHeight, 88)}px`
}

async function startMessageEdit(message: ChatMessage) {
  if (!canEditMessage(message) || editingMessageId.value || editPending.value) return
  editingMessageId.value = message.id
  editingDraft.value = message.text
  editRequestId.value = newUuid()
  lastEditAttemptFingerprint.value = null
  editError.value = ''
  await nextTick()
  const textarea = document.querySelector<HTMLTextAreaElement>('[data-ai-edit-textarea]')
  textarea?.focus()
  resizeEditingTextarea()
}

function cancelMessageEdit() {
  if (editPending.value) return
  discardEditConfirmationOpen.value = false
  discardEditTarget.value = null
  editingMessageId.value = null
  editingDraft.value = ''
  editError.value = ''
  editRequestId.value = null
  lastEditAttemptFingerprint.value = null
}

function onDiscardEditOpenChange(open: boolean) {
  discardEditConfirmationOpen.value = open
  if (!open && !editPending.value) discardEditTarget.value = null
}

async function copyUserMessage(message: ChatMessage) {
  try {
    await navigator.clipboard.writeText(message.text)
    copiedMessageId.value = message.id
    if (copiedMessageTimer) clearTimeout(copiedMessageTimer)
    copiedMessageTimer = setTimeout(() => {
      if (copiedMessageId.value === message.id) copiedMessageId.value = null
    }, 2000)
  } catch {
    showToast('Unable to copy the message. Check clipboard permissions and try again.', true)
  }
}

function hasSubsequentTurns(message: ChatMessage) {
  const index = currentMessages.value.findIndex(item => item.id === message.id)
  return index >= 0 && currentMessages.value.slice(index + 1).some(item => item.role === 'owner')
}

async function sendEditedMessage(discardSubsequent = false) {
  const message = editingMessage.value
  const threadKey = activeThreadKey.value
  const conversationId = activeConversationId.value
  const editedText = editingDraft.value.trim()
  if (
    !message || message.databaseId === undefined || !threadKey || conversationId === null ||
    editPending.value || isCurrentThreadPending.value || !editRequestId.value ||
    !editedText || editedText.length > 2000 || editedText === message.text
  ) return

  if (hasSubsequentTurns(message) && !discardSubsequent) {
    discardEditTarget.value = message
    discardEditConfirmationOpen.value = true
    return
  }

  const attemptFingerprint = JSON.stringify([editedText, discardSubsequent])
  if (lastEditAttemptFingerprint.value && lastEditAttemptFingerprint.value !== attemptFingerprint) {
    editRequestId.value = newUuid()
  }
  lastEditAttemptFingerprint.value = attemptFingerprint

  const threadMessages = messagesByThread.get(threadKey)
  const messageIndex = threadMessages?.findIndex(item => item.id === message.id) ?? -1
  if (!threadMessages || messageIndex < 0) return
  const assistantMessage = threadMessages[messageIndex + 1]
  if (!assistantMessage || assistantMessage.role !== 'assistant') return

  const assistantBeforeEdit = { ...assistantMessage }
  editPending.value = true
  pendingThreads.add(threadKey)
  assistantMessage.state = 'loading'
  assistantMessage.error = undefined
  editError.value = ''

  const payload: AIMessageEditPayload = {
    message: editedText,
    edit_request_id: editRequestId.value,
    discard_subsequent: discardSubsequent,
  }

  try {
    const result = await editAIMessage(conversationId, message.databaseId, payload)
    const data: AIChatData = result.data
    message.text = editedText
    message.databaseId = data.user_message_id
    assistantMessage.databaseId = data.assistant_message_id
    assistantMessage.text = data.answer
    assistantMessage.toolUsed = data.tool_used
    assistantMessage.toolData = data.tool_data
    assistantMessage.charts = data.charts ?? []
    assistantMessage.approvalProposal = data.approval_proposal ?? null
    assistantMessage.state = 'ready'
    assistantMessage.error = undefined
    threadMessages.splice(messageIndex + 2)
    editingMessageId.value = null
    editingDraft.value = ''
    editRequestId.value = null
    lastEditAttemptFingerprint.value = null
    discardEditTarget.value = null
    discardEditConfirmationOpen.value = false
    await refreshConversations()
  } catch (error) {
    Object.assign(assistantMessage, assistantBeforeEdit)
    const status = axios.isAxiosError(error) ? error.response?.status : undefined
    const responseData = axios.isAxiosError(error) ? error.response?.data?.data : undefined
    if (status === 409 && responseData?.confirmation_required === true) {
      discardEditTarget.value = message
      discardEditConfirmationOpen.value = true
    } else {
      editError.value = getErrorMessage(error)
    }
  } finally {
    editPending.value = false
    pendingThreads.delete(threadKey)
    if (activeThreadKey.value === threadKey && conversationElement.value) {
      await nextTick()
      conversationElement.value.scrollTop = conversationElement.value.scrollHeight
    }
  }
}

function onEditKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    event.preventDefault()
    cancelMessageEdit()
    return
  }
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && event.keyCode !== 229) {
    event.preventDefault()
    void sendEditedMessage()
  }
}

function openShareDialog(conversation: AIConversationSummary) {
  shareTarget.value = conversation
}

function moveDraftToConversation(oldKey: string, conversationId: number) {
  const newKey = threadKeyFor(conversationId)
  if (oldKey !== newKey) {
    const threadMessages = messagesByThread.get(oldKey)
    if (threadMessages) {
      const mergedMessages = [...(messagesByThread.get(newKey) || [])]
      for (const localMessage of threadMessages) {
        const existingIndex = localMessage.role === 'owner'
          ? mergedMessages.findIndex(message => message.role === 'owner' && message.clientMessageId === localMessage.clientMessageId)
          : mergedMessages.findIndex(message => message.role === 'assistant' && message.retryClientMessageId === localMessage.retryClientMessageId)
        if (existingIndex >= 0) {
          const savedMessage = mergedMessages[existingIndex]
          localMessage.databaseId ||= savedMessage.databaseId
          mergedMessages[existingIndex] = localMessage
        } else {
          mergedMessages.push(localMessage)
        }
      }
      messagesByThread.set(newKey, mergedMessages)
    }
    messagesByThread.delete(oldKey)
    if (activeThreadKey.value === oldKey) activeThreadKey.value = newKey
    if (pendingThreads.has(oldKey)) {
      pendingThreads.delete(oldKey)
      pendingThreads.add(newKey)
    }
  }
  return newKey
}

async function requestAnswer(
  threadKey: string,
  ownerMessage: ChatMessage,
  assistantMessage: ChatMessage,
) {
  pendingThreads.add(threadKey)
  let responseThreadKey = threadKey
  assistantMessage.state = 'loading'
  assistantMessage.error = undefined
  try {
    const conversationId = threadKey.startsWith('conversation:')
      ? Number(threadKey.slice('conversation:'.length))
      : undefined
    const result = await sendAIMessage({
      message: ownerMessage.text,
      client_message_id: ownerMessage.clientMessageId!,
      ...(conversationId ? { conversation_id: conversationId } : {}),
    })
    const data: AIChatData = result.data
    ownerMessage.databaseId = data.user_message_id
    assistantMessage.databaseId = data.assistant_message_id
    assistantMessage.text = data.answer
    assistantMessage.toolUsed = data.tool_used
    assistantMessage.toolData = data.tool_data
    assistantMessage.charts = data.charts ?? []
    assistantMessage.approvalProposal = data.approval_proposal ?? null
    assistantMessage.state = 'ready'
    responseThreadKey = moveDraftToConversation(threadKey, data.conversation_id)
    if (activeThreadKey.value === responseThreadKey) {
      void router.replace({ query: { ...route.query, conversation: String(data.conversation_id) } })
    }
    pendingThreads.delete(responseThreadKey)
    await refreshConversations()
  } catch (error) {
    assistantMessage.state = 'error'
    assistantMessage.error = getErrorMessage(error)
    const requestError = error as AIChatRequestError
    const failureData = requestError.response?.data?.data
    if (failureData?.user_message_id) ownerMessage.databaseId = failureData.user_message_id
    let nextKey = threadKey
    if (failureData?.conversation_id) nextKey = moveDraftToConversation(threadKey, failureData.conversation_id)
    responseThreadKey = nextKey
    if (failureData?.conversation_id && activeThreadKey.value === responseThreadKey) {
      void router.replace({ query: { ...route.query, conversation: String(failureData.conversation_id) } })
    }
    pendingThreads.delete(responseThreadKey)
    await refreshConversations()
  } finally {
    pendingThreads.delete(threadKey)
    if (conversationElement.value && (activeThreadKey.value === threadKey || activeThreadKey.value === responseThreadKey)) {
      await nextTick()
      conversationElement.value.scrollTop = conversationElement.value.scrollHeight
    }
  }
}

async function sendMessage(prompt?: string) {
  const existingKey = activeThreadKey.value
  const key = existingKey || `draft:${newUuid()}`
  if (pendingThreads.has(key)) return
  const text = (prompt ?? draft.value).trim()
  if (text.length === 0 || text.length > 2000) return
  if (prompt === undefined) draft.value = ''
  if (!messagesByThread.has(key)) messagesByThread.set(key, [])
  activeThreadKey.value = key

  const clientMessageId = newUuid()
  const ownerMessage: ChatMessage = {
    id: `local-owner:${clientMessageId}`,
    role: 'owner',
    text,
    state: 'ready',
    clientMessageId,
  }
  const assistantMessage: ChatMessage = {
    id: `local-assistant:${clientMessageId}`,
    role: 'assistant',
    text: '',
    state: 'loading',
    retryClientMessageId: clientMessageId,
  }
  messagesByThread.get(key)!.push(ownerMessage, assistantMessage)
  await requestAnswer(key, ownerMessage, assistantMessage)
}

async function retryMessage(assistantMessage: ChatMessage) {
  if (assistantMessage.state !== 'error' || !assistantMessage.retryClientMessageId) return
  const key = activeThreadKey.value
  if (!key || pendingThreads.has(key)) return
  const threadMessages = messagesByThread.get(key) || []
  const ownerMessage = threadMessages.find(message => message.role === 'owner' && message.clientMessageId === assistantMessage.retryClientMessageId)
  if (!ownerMessage) return
  await requestAnswer(key, ownerMessage, assistantMessage)
}

function handleKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    if (isCurrentThreadPending.value) return
    void sendMessage()
  }
}

async function runConversationSearch(query: string, version: number) {
  searchLoading.value = true
  searchError.value = ''
  try {
    const result = await searchAIConversations(query, 1, query ? 50 : 6)
    if (version === searchVersion && searchOpen.value) searchResults.value = result.data
  } catch (error) {
    if (version !== searchVersion || !searchOpen.value) return
    searchError.value = axios.isAxiosError(error)
      ? error.response?.data?.message || 'Unable to search conversations.'
      : 'Unable to search conversations.'
    searchResults.value = []
  } finally {
    if (version === searchVersion) searchLoading.value = false
  }
}

function openSearch() {
  searchQuery.value = ''
  searchResults.value = []
  searchError.value = ''
  searchOpen.value = true
  mobileHistoryOpen.value = false
}

function closeSearch() {
  searchOpen.value = false
  searchQuery.value = ''
}

function handleSearchOpenChange(open: boolean) {
  searchOpen.value = open
}

function chooseSearchResult(id: number) {
  closeSearch()
  void openConversation(id)
}

function onSidebarSelect(id: number) { void openConversation(id) }

onMounted(() => {
  void refreshConversations()
  const rawConversationId = Array.isArray(route.query.conversation) ? route.query.conversation[0] : route.query.conversation
  const conversationId = Number(rawConversationId)
  if (rawConversationId && Number.isSafeInteger(conversationId) && conversationId > 0) {
    void openConversation(conversationId)
  }
})
</script>

<template>
  <div class="flex h-[calc(100dvh-6.75rem)] min-h-[17rem] min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm sm:h-[calc(100dvh-7.75rem)] lg:h-[calc(100dvh-8.75rem)]">
    <section class="flex min-h-0 min-w-0 flex-1 flex-col" aria-label="AI Assistant chat">
      <header class="flex min-h-16 shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-3 sm:px-5">
        <div class="flex min-w-0 items-center gap-3">
          <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#E8F1FF] text-[#2457B8]"><Sparkles class="size-5" /></div>
          <div class="flex min-w-0 items-center gap-1.5"><h2 class="truncate text-lg font-bold tracking-tight text-[#172B67] sm:text-xl">AI Assistant</h2><Popover><PopoverTrigger as-child><button type="button" aria-label="About AI Assistant" title="About AI Assistant" class="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition-colors hover:bg-blue-50 hover:text-[#2457B8] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] focus-visible:ring-offset-2"><Info class="size-4" /></button></PopoverTrigger><PopoverContent align="start" class="w-[min(19rem,calc(100vw-2rem))] border-blue-100 bg-white p-4 text-sm text-slate-600 shadow-lg"><p class="font-semibold text-[#172B67]">Read-only business assistant</p><p class="mt-1.5 leading-5">The assistant can analyze available business data and suggest ideas. It cannot change products, stock, sales, or expenses.</p></PopoverContent></Popover><p class="hidden truncate text-xs text-slate-500 sm:block">Saved chat history · Each message is analyzed independently</p></div>
        </div>
        <div class="flex shrink-0 items-center gap-1 xl:hidden">
          <Button variant="ghost" size="icon" aria-label="Search chats" title="Search chats" @click="openSearch"><Search class="size-4" /></Button>
          <Button variant="outline" size="icon" aria-label="New chat" title="New chat" @click="startNewChat"><Plus class="size-4" /></Button>
          <Button variant="ghost" size="icon" aria-label="Open conversation history" title="Open conversation history" @click="mobileHistoryOpen = true"><Menu class="size-4" /></Button>
        </div>
      </header>

      <Alert v-if="showReadOnlyBanner" class="mx-3 mt-3 w-auto min-w-0 shrink-0 border-blue-200 bg-blue-50/70 sm:mx-5"><ShieldCheck class="size-4 text-[#2457B8]" /><AlertTitle class="text-[#172B67]">Read-only business assistant</AlertTitle><AlertDescription class="min-w-0 whitespace-normal">The assistant can analyze available business data and suggest ideas. It cannot change products, stock, sales, or expenses.</AlertDescription></Alert>

      <div ref="conversationElement" class="min-h-0 min-w-0 flex-1 overflow-y-auto px-3 py-4 sm:px-6" role="log" aria-live="polite" aria-label="Conversation">
        <div v-if="(!activeThreadKey || activeThreadKey.startsWith('draft:')) && !currentMessages.length" class="flex min-h-full flex-col items-center justify-center py-8 text-center">
          <div class="flex size-14 items-center justify-center rounded-2xl bg-[#E8F1FF] text-[#2457B8]"><Sparkles class="size-7" /></div><h3 class="mt-4 text-lg font-semibold text-[#172B67]">What would you like to understand?</h3><p class="mt-1 max-w-md text-sm text-slate-500">Ask about sales, top products, profit, low stock, expenses, or promotion ideas.</p>
          <div class="mt-6 grid w-full max-w-2xl grid-cols-1 gap-2 md:grid-cols-2"><Button v-for="example in examples" :key="example.prompt" variant="outline" class="h-auto min-w-0 justify-start whitespace-normal px-3 py-2.5 text-left text-xs leading-5 text-slate-700" @click="sendMessage(example.prompt)"><CircleHelp class="mr-2 size-4 shrink-0 text-[#2457B8]" />{{ example.label }}</Button></div>
        </div>
        <div v-else-if="isCurrentConversationLoading" class="flex items-center justify-center py-16 text-sm text-slate-500" role="status"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading conversation...</div>
        <Alert v-else-if="conversationError" variant="destructive" class="mx-auto max-w-xl"><AlertCircle class="size-4" /><AlertTitle>Unable to load conversation</AlertTitle><AlertDescription>{{ conversationError }}</AlertDescription></Alert>
        <div v-else-if="currentMessages.length === 0" class="flex min-h-full flex-col items-center justify-center py-12 text-center"><Sparkles class="size-8 text-[#2457B8]" /><h3 class="mt-3 font-semibold text-[#172B67]">Start a new conversation</h3><p class="mt-1 text-sm text-slate-500">Send a message to begin. This chat is saved after your first message.</p></div>
        <div v-else class="mx-auto max-w-3xl space-y-5">
          <div v-for="message in currentMessages" :key="message.id" class="group flex items-start gap-3" :class="message.role === 'owner' ? 'justify-end' : 'justify-start'">
            <span v-if="message.role === 'assistant'" class="mt-1 flex size-8 shrink-0 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]"><Bot class="size-4" /></span>
            <div class="max-w-[88%] space-y-2 sm:max-w-[78%]">
              <div class="rounded-2xl px-4 py-3 text-sm leading-6" :class="message.role === 'owner' ? 'rounded-tr-sm bg-[#2457B8] text-white' : 'rounded-tl-sm border border-slate-200 bg-slate-50 text-slate-700'">
                <div v-if="message.role === 'owner' && editingMessageId === message.id" class="min-w-[min(72vw,20rem)] space-y-2">
                  <Textarea v-model="editingDraft" data-ai-edit-textarea maxlength="2000" aria-label="Edit message" class="max-h-[60vh] min-h-22 resize-none border-white/30 bg-white text-slate-900 focus-visible:ring-white/70" @input="resizeEditingTextarea" @keydown="onEditKeydown" />
                  <p v-if="editError" class="whitespace-pre-wrap text-xs leading-5 text-red-100" role="alert">{{ editError }}</p>
                  <div class="flex justify-end gap-2">
                    <Button type="button" variant="ghost" size="sm" class="min-h-9 text-white hover:bg-white/15 hover:text-white" :disabled="editPending" @click="cancelMessageEdit">Cancel</Button>
                    <Button type="button" size="sm" class="min-h-9 bg-white text-[#172B67] hover:bg-blue-50" :disabled="!canSendEditedMessage" @click="sendEditedMessage()"><LoaderCircle v-if="editPending" class="mr-2 size-3.5 animate-spin" />Send</Button>
                  </div>
                </div>
                <p v-else-if="message.role === 'owner'" class="whitespace-pre-wrap">{{ message.text }}</p>
                <div v-else-if="message.state === 'loading'" class="flex items-center gap-2 text-slate-500"><LoaderCircle class="size-4 animate-spin" /> Reviewing the available business data...</div>
                <p v-else-if="message.state === 'error'" class="whitespace-pre-wrap text-red-700">{{ message.error }}</p>
                <div v-else>
                  <AIResponseRenderer :content="message.text" :tool-used="message.toolUsed" :tool-data="message.toolData" :charts="message.charts" :conversation-id="activeConversationId" :message-id="message.databaseId" />
                  <AIApprovalProposalCard v-if="message.approvalProposal" :proposal="message.approvalProposal" />
                </div>
              </div>
              <div v-if="message.role === 'owner' && editingMessageId !== message.id" class="flex h-8 justify-end gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                <Button v-if="canEditMessage(message)" type="button" variant="ghost" size="icon" class="size-8 text-slate-500 hover:bg-blue-50 hover:text-[#2457B8]" aria-label="Edit message" title="Edit message" :disabled="editPending || isCurrentThreadPending" @click="startMessageEdit(message)"><Pencil class="size-4" /></Button>
                <Button type="button" variant="ghost" size="icon" class="size-8 text-slate-500 hover:bg-blue-50 hover:text-[#2457B8]" :aria-label="copiedMessageId === message.id ? 'Copied' : 'Copy message'" :title="copiedMessageId === message.id ? 'Copied' : 'Copy message'" @click="copyUserMessage(message)"><Check v-if="copiedMessageId === message.id" class="size-4 text-emerald-600" /><CopyIcon v-else class="size-4" /></Button>
              </div>
              <div v-if="message.role === 'assistant' && message.state === 'error'" class="pl-1"><Button variant="outline" size="sm" class="gap-2" :disabled="isCurrentThreadPending" @click="retryMessage(message)"><RotateCw class="size-3.5" /> Retry</Button></div>
            </div>
            <span v-if="message.role === 'owner'" class="mt-1 flex size-8 shrink-0 items-center justify-center rounded-full bg-[#2457B8] text-white"><UserRound class="size-4" /></span>
          </div>
        </div>
      </div>

      <CardContent class="w-full min-w-0 shrink-0 border-t border-slate-100 p-3 sm:p-4"><form class="mx-auto flex w-full min-w-0 max-w-3xl items-end gap-2 sm:gap-3" @submit.prevent="sendMessage()"><label class="sr-only" for="ai-message">Message</label><Textarea id="ai-message" v-model="draft" class="max-h-40 min-h-12 min-w-0 flex-1 resize-y text-sm" placeholder="Ask about your business..." maxlength="2000" @keydown="handleKeydown" /><Button type="submit" size="icon" class="size-12 shrink-0" :disabled="!canSend" aria-label="Send message"><LoaderCircle v-if="isCurrentThreadPending" class="size-4 animate-spin" /><Send v-else class="size-4" /></Button></form><div class="mx-auto mt-2 flex w-full max-w-3xl flex-wrap justify-between gap-x-3 gap-y-1 px-1 text-[11px] text-slate-400"><span>Enter to send · Shift+Enter for a new line</span><span>{{ draft.length }}/2000 · Earlier turns are included when editing a message.</span></div></CardContent>
    </section>

    <div class="hidden h-full min-h-0 shrink-0 xl:block"><ConversationSidebar :expanded="sidebarExpanded" :conversations="conversations" :active-conversation-id="activeConversationId" :is-loading="conversationsLoading" :error-message="conversationsError" @toggle="sidebarExpanded = !sidebarExpanded" @new-chat="startNewChat" @search="openSearch" @select="onSidebarSelect" @pin="toggleConversationPin" @rename="openRenameDialog" @share="openShareDialog" @copy-link="copyConversationLink" @delete="openDeleteDialog" /></div>

    <Sheet v-model:open="mobileHistoryOpen"><SheetContent side="right" class="w-[min(22rem,88vw)] max-w-none border-l-0 p-0"><ConversationSidebar expanded :conversations="conversations" :active-conversation-id="activeConversationId" :is-loading="conversationsLoading" :error-message="conversationsError" @toggle="mobileHistoryOpen = false" @new-chat="startNewChat" @search="openSearch" @select="onSidebarSelect" @pin="toggleConversationPin" @rename="openRenameDialog" @share="openShareDialog" @copy-link="copyConversationLink" @delete="openDeleteDialog" /></SheetContent></Sheet>

    <Dialog v-model:open="searchOpen" @update:open="handleSearchOpenChange"><DialogContent class="flex max-h-[85vh] flex-col overflow-hidden p-0 sm:max-w-xl"><DialogHeader class="px-5 pb-0 pt-5"><DialogTitle>Search chats</DialogTitle><DialogDescription class="sr-only">Search conversation titles and your messages.</DialogDescription></DialogHeader><div class="relative px-5"><Search class="absolute left-8 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><Input v-model="searchQuery" class="pl-9" placeholder="Search your conversations..." aria-label="Search your conversations" autofocus /></div><div class="min-h-0 flex-1 overflow-y-auto px-3 pb-3"><p class="px-2 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ searchQuery.trim() ? 'Search results' : 'Recent chats' }}</p><div v-if="searchLoading" class="flex items-center justify-center py-8 text-sm text-slate-500"><LoaderCircle class="mr-2 size-4 animate-spin" /> Searching...</div><Alert v-else-if="searchError" variant="destructive" class="mx-2"><AlertCircle class="size-4" /><AlertTitle>Search failed</AlertTitle><AlertDescription>{{ searchError }}</AlertDescription></Alert><p v-else-if="searchResults.length === 0" class="px-2 py-8 text-center text-sm text-slate-500">{{ searchQuery.trim() ? 'No conversations found.' : 'No conversations yet.' }}</p><div v-else class="space-y-1"><Button v-for="conversation in searchResults" :key="conversation.id" variant="ghost" class="h-auto w-full justify-start gap-3 px-3 py-3 text-left" @click="chooseSearchResult(conversation.id)"><Clock3 class="size-4 shrink-0 text-[#2457B8]" /><span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-[#172B67]">{{ conversation.title }}</span><span class="mt-1 block text-xs text-slate-400">Updated {{ formatUpdatedAt(conversation.updated_at) }}</span></span></Button></div></div></DialogContent></Dialog>

    <Dialog :open="discardEditConfirmationOpen" @update:open="onDiscardEditOpenChange"><DialogContent><DialogHeader><DialogTitle>Replace later conversation history?</DialogTitle><DialogDescription>Sending this edit will replace the selected message and remove every later turn in this conversation. If generation fails, your saved conversation will remain unchanged.</DialogDescription></DialogHeader><p v-if="discardEditTarget" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ discardEditTarget.text }}</p><DialogFooter><Button type="button" variant="outline" :disabled="editPending" @click="onDiscardEditOpenChange(false)">Cancel</Button><Button type="button" :disabled="editPending || !canSendEditedMessage" @click="sendEditedMessage(true)"><LoaderCircle v-if="editPending" class="mr-2 size-4 animate-spin" />Send</Button></DialogFooter></DialogContent></Dialog>

    <Dialog :open="renameTarget !== null" @update:open="handleRenameOpenChange"><DialogContent><DialogHeader><DialogTitle>Rename chat</DialogTitle><DialogDescription>Choose a name up to 100 characters.</DialogDescription></DialogHeader><form class="space-y-4" @submit.prevent="saveConversationRename"><Input v-model="renameTitle" maxlength="100" aria-label="Chat name" autofocus /><p class="text-right text-xs text-slate-400">{{ renameTitle.trim().length }}/100</p><Alert v-if="renameError" variant="destructive"><AlertCircle class="size-4" /><AlertDescription>{{ renameError }}</AlertDescription></Alert><DialogFooter><Button type="button" variant="outline" :disabled="renameLoading" @click="closeRenameDialog">Cancel</Button><Button type="submit" :disabled="!canSaveRename"><LoaderCircle v-if="renameLoading" class="mr-2 size-4 animate-spin" />Save</Button></DialogFooter></form></DialogContent></Dialog>

    <Dialog :open="deleteTarget !== null" @update:open="handleDeleteOpenChange"><DialogContent><DialogHeader><DialogTitle>Delete chat?</DialogTitle><DialogDescription>This will permanently delete this conversation and its messages. This action cannot be undone.</DialogDescription></DialogHeader><p v-if="deleteTarget" class="truncate rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-[#172B67]">{{ deleteTarget.title }}</p><Alert v-if="deleteError" variant="destructive"><AlertCircle class="size-4" /><AlertDescription>{{ deleteError }}</AlertDescription></Alert><DialogFooter><Button type="button" variant="outline" :disabled="deleteLoading" @click="closeDeleteDialog">Cancel</Button><Button type="button" variant="destructive" :disabled="deleteLoading" @click="confirmDeleteConversation"><LoaderCircle v-if="deleteLoading" class="mr-2 size-4 animate-spin" />Delete chat</Button></DialogFooter></DialogContent></Dialog>

    <Dialog :open="shareTarget !== null" @update:open="handleShareOpenChange"><DialogContent><DialogHeader><DialogTitle>Share chat</DialogTitle><DialogDescription>This link opens the conversation for its owner after they sign in. It does not make the conversation public or grant access to anyone else.</DialogDescription></DialogHeader><div v-if="shareTarget" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Private conversation</p><p class="mt-1 truncate text-sm font-semibold text-[#172B67]">{{ shareTarget.title }}</p></div><DialogFooter><Button type="button" variant="outline" @click="shareTarget = null">Close</Button><Button type="button" :disabled="!shareTarget" @click="shareTarget && copyConversationLink(shareTarget, true)"><CopyIcon class="mr-2 size-4" />Copy link</Button></DialogFooter></DialogContent></Dialog>

    <div v-if="toastMessage" class="fixed inset-x-5 bottom-5 z-110 rounded-lg border px-4 py-3 text-sm shadow-lg sm:left-auto sm:w-80" :class="toastIsError ? 'border-red-200 bg-white text-red-700' : 'border-slate-200 bg-white text-slate-700'" :role="toastIsError ? 'alert' : 'status'">{{ toastMessage }}</div>
  </div>
</template>
