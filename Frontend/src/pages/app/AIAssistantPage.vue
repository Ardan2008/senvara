<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import axios from 'axios'
import { useRoute, useRouter } from 'vue-router'
import { AlertCircle, Bot, Check, Clock3, Copy as CopyIcon, Info, LoaderCircle, Menu, Pencil, Plus, RotateCw, Search, Send, ShieldCheck, Sparkles, UserRound } from 'lucide-vue-next'
import ConversationSidebar from '@/components/features/ai/ConversationSidebar.vue'
import AIResponseRenderer from '@/components/features/ai/AIResponseRenderer.vue'
import AIApprovalProposalCard from '@/components/features/approval/AIApprovalProposalCard.vue'
import { sendAIMessage, editAIMessage, getAIConversations, getAIConversation, searchAIConversations, setAIConversationPinned, renameAIConversation, deleteAIConversation } from '@/services/ai'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'
import type { AIChatData, AIChatRequestError, AIChartPayload, AIConversationMessage, AIConversationSummary, AIMessageEditPayload, AIToolName } from '@/types/ai'
import type { ApprovalProposalPayload } from '@/types/approval'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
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
const { confirm } = useConfirm()
const notify = useNotification()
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
const deleteConfirmPending = ref(false)
const shareTarget = ref<AIConversationSummary | null>(null)
const pinningIds = reactive(new Set<number>())
const editingMessageId = ref<string | null>(null)
const editingDraft = ref('')
const editError = ref('')
const editPending = ref(false)
const isConfirmingEdit = ref(false)
const editRequestId = ref<string | null>(null)
const lastEditAttemptFingerprint = ref<string | null>(null)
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
const canSend = computed(() => draft.value.trim().length > 0 && !isCurrentThreadPending.value && !editingMessageId.value)
const canSendEditedMessage = computed(() => {
  const original = editingMessage.value?.text
  const updated = editingDraft.value.trim()
  return Boolean(original !== undefined && updated && updated !== original && !editPending.value && !isConfirmingEdit.value && !isCurrentThreadPending.value)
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
watch(draft, () => {
  void nextTick(resizeComposerTextarea)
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
    const requestError = error as typeof error & AIChatRequestError
    if (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT') {
      return `The assistant request timed out after 75 seconds. You can retry this message. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    if (error.response?.status === 401) return ''
    if (error.response?.status === 429) return 'The assistant is receiving too many requests. Please wait a moment and retry.'
    if (error.response?.status === 413) return 'The AI service could not process this prompt. Try shortening it or starting a new chat, then try again.'
    if (error.response?.status === 503) {
      return `The assistant could not complete this request. Please retry. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    if (!error.response) {
      return `Unable to reach the AI assistant. Check your connection and retry. Request ID: ${requestError.requestId || 'unavailable'}.`
    }
    return 'The assistant could not answer right now. Please try again.'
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
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    conversationsError.value = 'Unable to load recent conversations.'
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
  if (!message) return
  if (isError) notify.error(message)
  else notify.success(message)
}

function apiErrorMessage(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return ''
    if (error.response?.status === 429) return 'Too many requests. Wait a moment and try again.'
    if (error.response?.status && error.response.status >= 500) return 'The server could not complete this request. Please try again.'
  }
  return fallback
}

async function toggleConversationPin(conversation: AIConversationSummary) {
  if (pinningIds.has(conversation.id)) return
  pinningIds.add(conversation.id)
  try {
    const updated = await setAIConversationPinned(conversation.id, !conversation.is_pinned)
    updateConversationInLists({ ...conversation, ...updated })
    showToast(updated.is_pinned ? 'Chat pinned.' : 'Chat unpinned.')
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
  void confirmDeleteConversation()
}

async function confirmDeleteConversation() {
  const target = deleteTarget.value
  if (!target || deleteLoading.value || deleteConfirmPending.value) return
  deleteConfirmPending.value = true
  let confirmed = false
  try {
    confirmed = await confirm({
      title: 'Delete chat?',
      description: 'This permanently deletes the conversation and its messages. This action cannot be undone.',
      confirmLabel: 'Delete chat',
      cancelLabel: 'Cancel',
      variant: 'destructive',
      summary: `Conversation: ${target.title}`,
    })
  } finally {
    deleteConfirmPending.value = false
  }
  if (!confirmed) {
    deleteTarget.value = null
    return
  }

  deleteLoading.value = true
  const loadingNotificationId = `ai-chat-delete-${target.id}`
  notify.loading('Deleting chat...', { id: loadingNotificationId })
  try {
    await deleteAIConversation(target.id)
    notify.dismiss(loadingNotificationId)
    removeConversationFromLists(target.id)
    deleteTarget.value = null
    showToast('Chat deleted.')
  } catch (error) {
    notify.dismiss(loadingNotificationId)
    showToast(apiErrorMessage(error, 'Unable to delete this chat. Please try again.'), true)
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
      if (axios.isAxiosError(error) && error.response?.status === 401) return
      conversationError.value = 'Unable to load this conversation.'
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

function resizeComposerTextarea() {
  const textarea = document.getElementById('ai-message') as HTMLTextAreaElement | null
  if (!textarea) return
  textarea.style.height = 'auto'
  textarea.style.height = `${textarea.scrollHeight}px`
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
  if (editPending.value || isConfirmingEdit.value) return
  editingMessageId.value = null
  editingDraft.value = ''
  editError.value = ''
  editRequestId.value = null
  lastEditAttemptFingerprint.value = null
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

async function confirmDiscardLaterTurns(message: ChatMessage, editedText: string) {
  if (isConfirmingEdit.value || editPending.value) return
  isConfirmingEdit.value = true
  let confirmed = false
  try {
    confirmed = await confirm({
      title: 'Replace later conversation history?',
      description: 'Sending this edit will replace the selected message and remove every later turn in this conversation. If generation fails, your saved conversation will remain unchanged.',
      confirmLabel: 'Send and replace later turns',
      cancelLabel: 'Cancel',
      variant: 'destructive',
      summary: `Edited message: ${editedText}`,
    })
  } finally {
    isConfirmingEdit.value = false
  }
  if (confirmed && editingMessage.value?.id === message.id) await sendEditedMessage(true)
}

async function sendEditedMessage(discardSubsequent = false) {
  const message = editingMessage.value
  const threadKey = activeThreadKey.value
  const conversationId = activeConversationId.value
  const editedText = editingDraft.value.trim()
  if (
    !message || message.databaseId === undefined || !threadKey || conversationId === null ||
    editPending.value || isConfirmingEdit.value || isCurrentThreadPending.value || !editRequestId.value ||
    !editedText || editedText === message.text
  ) return

  if (hasSubsequentTurns(message) && !discardSubsequent) {
    await confirmDiscardLaterTurns(message, editedText)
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
  let requiresDiscardConfirmation = false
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
    await refreshConversations()
  } catch (error) {
    Object.assign(assistantMessage, assistantBeforeEdit)
    const status = axios.isAxiosError(error) ? error.response?.status : undefined
    const responseData = axios.isAxiosError(error) ? error.response?.data?.data : undefined
    if (status === 409 && responseData?.confirmation_required === true) {
      requiresDiscardConfirmation = true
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
  if (requiresDiscardConfirmation) await confirmDiscardLaterTurns(message, editedText)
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
  if (text.length === 0) return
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
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    searchError.value = 'Unable to search conversations.'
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
  <div class="flex h-[calc(100dvh-6.75rem)] min-h-0 min-w-0 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_8px_30px_-18px_rgba(15,23,42,0.18)] sm:h-[calc(100dvh-7.75rem)] lg:h-[calc(100dvh-8.75rem)]">
    <section class="flex min-h-0 min-w-0 flex-1 flex-col bg-white" aria-label="AI Assistant chat">
      <!-- Header -->
      <header class="relative z-10 flex min-h-17 shrink-0 items-center justify-between gap-3 border-b border-slate-100 bg-white/95 px-4 backdrop-blur-xl sm:px-6">
        <div class="flex min-w-0 items-center gap-3">
          <div class="relative flex size-10 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-[#2457B8] to-[#172B67] text-white shadow-sm shadow-blue-900/15">
            <Sparkles class="size-5" />
            <span class="absolute -bottom-0.5 -right-0.5 size-2.5 rounded-full border-2 border-white bg-emerald-500" />
          </div>

          <div class="min-w-0">
            <div class="flex items-center gap-1.5">
              <h2 class="truncate text-[15px] font-bold tracking-tight text-[#172B67] sm:text-base">
                AI Assistant
              </h2>

              <Popover>
                <PopoverTrigger as-child>
                  <button
                    type="button"
                    aria-label="About AI Assistant"
                    title="About AI Assistant"
                    class="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-blue-50 hover:text-[#2457B8] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]"
                  >
                    <Info class="size-3.5" />
                  </button>
                </PopoverTrigger>

                <PopoverContent
                  align="start"
                  class="w-[min(19rem,calc(100vw-2rem))] rounded-xl border-slate-200 bg-white p-4 text-sm text-slate-600 shadow-xl"
                >
                  <p class="font-semibold text-[#172B67]">
                    How the AI assistant works
                  </p>
                  <p class="mt-2 text-xs leading-5 text-slate-500">
                    Your AI business assistant analyzes business data using business tools and can prepare price or stock change proposals. A proposal is saved as a pending approval request and does not update the product. Product changes are applied only after you review and approve the request.
                  </p>
                </PopoverContent>
              </Popover>
            </div>

            <p class="truncate text-[11px] text-slate-400 sm:text-xs">
              Your intelligent business companion
            </p>
          </div>
        </div>

        <div class="flex shrink-0 items-center gap-1.5 xl:hidden">
          <Button
            variant="ghost"
            size="icon"
            aria-label="Search chats"
            title="Search chats"
            class="size-9 rounded-xl text-slate-500 hover:bg-blue-50 hover:text-[#2457B8]"
            @click="openSearch"
          >
            <Search class="size-4" />
          </Button>

          <Button
            variant="outline"
            size="icon"
            aria-label="New chat"
            title="New chat"
            class="size-9 rounded-xl border-slate-200 text-[#2457B8] hover:border-blue-200 hover:bg-blue-50"
            @click="startNewChat"
          >
            <Plus class="size-4" />
          </Button>

          <Button
            variant="ghost"
            size="icon"
            aria-label="Open conversation history"
            title="Open conversation history"
            class="size-9 rounded-xl text-slate-500 hover:bg-blue-50 hover:text-[#2457B8]"
            @click="mobileHistoryOpen = true"
          >
            <Menu class="size-4" />
          </Button>
        </div>
      </header>

      <!-- Business proposal notice -->
      <Alert
        v-if="showReadOnlyBanner"
        class="mx-4 mt-4 w-auto shrink-0 rounded-xl border-blue-100 bg-blue-50/60 py-3 sm:mx-6"
      >
        <ShieldCheck class="size-4 text-[#2457B8]" />
        <AlertTitle class="text-xs font-semibold text-[#172B67]">
          Business analysis and change proposals
        </AlertTitle>
        <AlertDescription class="text-xs leading-5 text-slate-600">
          The assistant can analyze business data and prepare price or stock change proposals. Proposals are saved as pending approval requests; products change only after you review and approve a request.
        </AlertDescription>
      </Alert>

      <!-- Conversation -->
      <div
        ref="conversationElement"
        class="min-h-0 min-w-0 flex-1 overflow-y-auto scroll-smooth px-4 py-6 sm:px-7 sm:py-8"
        role="log"
        aria-live="polite"
        aria-label="Conversation"
      >
        <!-- Welcome screen -->
        <div
          v-if="(!activeThreadKey || activeThreadKey.startsWith('draft:')) && !currentMessages.length"
          class="flex min-h-full flex-col items-center justify-center py-8 text-center"
        >
          <div class="relative">
            <div class="flex size-17 items-center justify-center rounded-[22px] bg-linear-to-br from-blue-50 to-indigo-100 text-[#2457B8] shadow-sm shadow-blue-900/5">
              <Sparkles class="size-8" />
            </div>
            <span class="absolute -right-1 -top-1 flex size-5 items-center justify-center rounded-full border-[3px] border-white bg-emerald-500">
              <span class="size-1.5 rounded-full bg-white" />
            </span>
          </div>

          <p class="mt-6 text-[10px] font-bold uppercase tracking-[0.2em] text-[#2457B8]">
            SENVARA Intelligence
          </p>

          <h3 class="mt-2 text-xl font-bold tracking-tight text-[#172B67] sm:text-2xl">
            What would you like to know?
          </h3>

          <p class="mt-2 max-w-md text-sm leading-6 text-slate-500">
            Get insights from your business data, understand your performance, and discover your next opportunity.
          </p>

          <div class="mt-8 grid w-full max-w-2xl grid-cols-1 gap-2.5 sm:grid-cols-2">
            <button
              v-for="(example, index) in examples"
              :key="example.prompt"
              type="button"
              class="group flex min-h-16.5 min-w-0 items-center gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3 text-left transition-all duration-200 hover:-translate-y-0.5 hover:border-blue-200 hover:bg-blue-50/40 hover:shadow-[0_5px_18px_-12px_rgba(36,87,184,0.35)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]"
              @click="sendMessage(example.prompt)"
            >
              <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-[#2457B8] transition-colors group-hover:bg-blue-100">
                <Search v-if="index === 0" class="size-4" />
                <Sparkles v-else-if="index === 1" class="size-4" />
                <CheckCircle2 v-else-if="index === 2" class="size-4" />
                <ShieldCheck v-else-if="index === 3" class="size-4" />
                <Clock3 v-else-if="index === 4" class="size-4" />
                <Bot v-else class="size-4" />
              </span>

              <span class="min-w-0 flex-1">
                <span class="block text-xs font-semibold leading-5 text-slate-700 transition-colors group-hover:text-[#172B67]">
                  {{ example.label }}
                </span>
              </span>

              <span class="shrink-0 text-slate-300 transition-all group-hover:translate-x-0.5 group-hover:text-[#2457B8]">
                <Plus class="size-4" />
              </span>
            </button>
          </div>

          <div class="mt-7 flex items-center gap-2 text-[11px] text-slate-400">
            <ShieldCheck class="size-3.5 text-emerald-600" />
            Your business data stays within your account
          </div>
        </div>

        <!-- Loading conversation -->
        <div
          v-else-if="isCurrentConversationLoading"
          class="flex min-h-full flex-col items-center justify-center gap-3 text-sm text-slate-500"
          role="status"
        >
          <div class="flex size-11 items-center justify-center rounded-xl bg-blue-50">
            <LoaderCircle class="size-5 animate-spin text-[#2457B8]" />
          </div>
          <p class="font-medium">Loading conversation...</p>
          <p class="text-xs text-slate-400">Getting your chat history ready</p>
        </div>

        <!-- Conversation error -->
        <Alert
          v-else-if="conversationError"
          variant="destructive"
          class="mx-auto max-w-xl rounded-xl"
        >
          <AlertCircle class="size-4" />
          <AlertTitle>Unable to load conversation</AlertTitle>
          <AlertDescription>{{ conversationError }}</AlertDescription>
        </Alert>

        <!-- Empty conversation -->
        <div
          v-else-if="currentMessages.length === 0"
          class="flex min-h-full flex-col items-center justify-center py-12 text-center"
        >
          <div class="flex size-12 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]">
            <Sparkles class="size-6" />
          </div>
          <h3 class="mt-4 text-sm font-semibold text-[#172B67]">
            Start a new conversation
          </h3>
          <p class="mt-1 max-w-xs text-xs leading-5 text-slate-500">
            Send a message to begin. This chat is saved after your first message.
          </p>
        </div>

        <!-- Messages -->
        <div v-else class="mx-auto max-w-3xl space-y-7">
          <div
            v-for="message in currentMessages"
            :key="message.id"
            class="group flex items-start gap-3 sm:gap-3.5"
            :class="message.role === 'owner' ? 'justify-end' : 'justify-start'"
          >
            <!-- Assistant avatar -->
            <span
              v-if="message.role === 'assistant'"
              class="mt-1 flex size-8 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-blue-50 to-indigo-100 text-[#2457B8]"
            >
              <Bot class="size-4" />
            </span>

            <div class="min-w-0 max-w-[88%] space-y-1.5 sm:max-w-[80%]">
              <!-- Message bubble -->
              <div
                class="rounded-2xl px-4 py-3.5 text-sm leading-6"
                :class="message.role === 'owner'
                  ? 'rounded-tr-md bg-[#2457B8] text-white shadow-sm shadow-blue-900/10'
                  : 'rounded-tl-md border border-slate-200/80 bg-slate-50/80 text-slate-700'"
              >
                <!-- Edit message -->
                <div
                  v-if="message.role === 'owner' && editingMessageId === message.id"
                  class="min-w-[min(72vw,20rem)] space-y-3"
                >
                  <Textarea
                    v-model="editingDraft"
                    data-ai-edit-textarea
                    aria-label="Edit message"
                    class="max-h-[60vh] min-h-22 resize-none rounded-xl border-white/30 bg-white text-slate-900 focus-visible:ring-white/70"
                    @input="resizeEditingTextarea"
                    @keydown="onEditKeydown"
                  />

                  <p
                    v-if="editError"
                    class="whitespace-pre-wrap text-xs leading-5 text-red-100"
                    role="alert"
                  >
                    {{ editError }}
                  </p>

                  <div class="flex justify-end gap-2">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      class="min-h-9 rounded-lg text-white hover:bg-white/15 hover:text-white"
                      :disabled="editPending"
                      @click="cancelMessageEdit"
                    >
                      Cancel
                    </Button>

                    <Button
                      type="button"
                      size="sm"
                      class="min-h-9 rounded-lg bg-white px-3 text-[#172B67] hover:bg-blue-50"
                      :disabled="!canSendEditedMessage"
                      @click="sendEditedMessage()"
                    >
                      <LoaderCircle
                        v-if="editPending"
                        class="mr-2 size-3.5 animate-spin"
                      />
                      Send
                    </Button>
                  </div>
                </div>

                <!-- Owner message -->
                <p
                  v-else-if="message.role === 'owner'"
                  class="whitespace-pre-wrap wrap-break-word"
                >
                  {{ message.text }}
                </p>

                <!-- Assistant loading -->
                <div
                  v-else-if="message.state === 'loading'"
                  class="flex items-center gap-3 py-1 text-slate-500"
                >
                  <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-blue-50">
                    <Sparkles class="size-3.5 text-[#2457B8]" />
                  </span>
                  <span class="text-xs font-medium">
                    Reviewing the available business data...
                  </span>
                  <span class="ml-auto flex gap-1">
                    <span class="size-1.5 animate-pulse rounded-full bg-blue-300" />
                    <span class="size-1.5 animate-pulse rounded-full bg-blue-400 [animation-delay:150ms]" />
                    <span class="size-1.5 animate-pulse rounded-full bg-blue-500 [animation-delay:300ms]" />
                  </span>
                </div>

                <!-- Assistant error -->
                <p
                  v-else-if="message.state === 'error'"
                  class="whitespace-pre-wrap text-red-700"
                >
                  {{ message.error }}
                </p>

                <!-- Assistant response -->
                <div v-else class="min-w-0">
                  <AIResponseRenderer
                    :content="message.text"
                    :tool-used="message.toolUsed"
                    :tool-data="message.toolData"
                    :charts="message.charts"
                    :conversation-id="activeConversationId"
                    :message-id="message.databaseId"
                  />

                  <AIApprovalProposalCard
                    v-if="message.approvalProposal"
                    :proposal="message.approvalProposal"
                  />
                </div>
              </div>

              <!-- Owner message actions -->
              <div
                v-if="message.role === 'owner' && editingMessageId !== message.id"
                class="flex h-8 justify-end gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100"
              >
                <Button
                  v-if="canEditMessage(message)"
                  type="button"
                  variant="ghost"
                  size="icon"
                  class="size-8 rounded-lg text-slate-400 hover:bg-blue-50 hover:text-[#2457B8]"
                  aria-label="Edit message"
                  title="Edit message"
                  :disabled="editPending || isCurrentThreadPending"
                  @click="startMessageEdit(message)"
                >
                  <Pencil class="size-3.5" />
                </Button>

                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  class="size-8 rounded-lg text-slate-400 hover:bg-blue-50 hover:text-[#2457B8]"
                  :aria-label="copiedMessageId === message.id ? 'Copied' : 'Copy message'"
                  :title="copiedMessageId === message.id ? 'Copied' : 'Copy message'"
                  @click="copyUserMessage(message)"
                >
                  <Check
                    v-if="copiedMessageId === message.id"
                    class="size-3.5 text-emerald-600"
                  />
                  <CopyIcon v-else class="size-3.5" />
                </Button>
              </div>

              <!-- Retry -->
              <div
                v-if="message.role === 'assistant' && message.state === 'error'"
                class="pl-1 pt-1"
              >
                <Button
                  variant="outline"
                  size="sm"
                  class="h-8 gap-2 rounded-lg border-slate-200 text-xs text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                  :disabled="isCurrentThreadPending"
                  @click="retryMessage(message)"
                >
                  <RotateCw class="size-3.5" />
                  Retry response
                </Button>
              </div>
            </div>

            <!-- Owner avatar -->
            <span
              v-if="message.role === 'owner'"
              class="mt-1 flex size-8 shrink-0 items-center justify-center rounded-xl bg-[#2457B8] text-white shadow-sm shadow-blue-900/10"
            >
              <UserRound class="size-4" />
            </span>
          </div>
        </div>
      </div>

      <!-- Composer -->
      <div class="relative z-10 shrink-0 border-t border-slate-100 bg-white px-3 pb-3 pt-3 sm:px-6 sm:pb-4">
        <form
          class="mx-auto w-full max-w-3xl"
          @submit.prevent="sendMessage()"
        >
          <div class="flex items-end gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-[0_4px_20px_-12px_rgba(15,23,42,0.2)] transition-all focus-within:border-blue-300 focus-within:shadow-[0_5px_24px_-12px_rgba(36,87,184,0.3)]">
            <label class="sr-only" for="ai-message">
              Message
            </label>

            <Textarea
              id="ai-message"
              v-model="draft"
              rows="1"
              class="max-h-36 min-h-10 min-w-0 flex-1 resize-none overflow-y-auto border-0 bg-transparent px-2 py-2.5 text-sm shadow-none focus-visible:ring-0 focus-visible:ring-offset-0"
              placeholder="Message your AI assistant..."
              @keydown="handleKeydown"
            />

            <Button
              type="submit"
              size="icon"
              class="size-10 shrink-0 rounded-xl bg-[#2457B8] text-white shadow-sm shadow-blue-900/15 transition-all hover:bg-[#1d489c] disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none"
              :disabled="!canSend"
              aria-label="Send message"
            >
              <LoaderCircle
                v-if="isCurrentThreadPending"
                class="size-4 animate-spin"
              />
              <Send v-else class="size-4" />
            </Button>
          </div>

          <div class="mx-auto mt-2 flex w-full flex-wrap items-center justify-between gap-x-3 gap-y-1 px-1">
            <span class="text-[10px] text-slate-400 sm:text-[11px]">
              Enter to send · Shift+Enter for a new line
            </span>
            <span class="flex items-center gap-1 text-[10px] text-slate-400 sm:text-[11px]">
              <ShieldCheck class="size-3 text-emerald-600" />
              AI-powered business insights
            </span>
          </div>
        </form>
      </div>
    </section>

    <!-- Desktop conversation sidebar -->
    <div class="hidden h-full min-h-0 shrink-0 xl:block">
      <ConversationSidebar
        :expanded="sidebarExpanded"
        :conversations="conversations"
        :active-conversation-id="activeConversationId"
        :is-loading="conversationsLoading"
        :error-message="conversationsError"
        @toggle="sidebarExpanded = !sidebarExpanded"
        @new-chat="startNewChat"
        @search="openSearch"
        @select="onSidebarSelect"
        @pin="toggleConversationPin"
        @rename="openRenameDialog"
        @share="openShareDialog"
        @copy-link="copyConversationLink"
        @delete="openDeleteDialog"
      />
    </div>

    <!-- Mobile history -->
    <Sheet v-model:open="mobileHistoryOpen">
      <SheetContent
        side="right"
        class="w-[min(22rem,88vw)] max-w-none border-l border-slate-200 bg-white p-0"
      >
        <SheetTitle class="sr-only">
          Conversation history
        </SheetTitle>

        <ConversationSidebar
          expanded
          :conversations="conversations"
          :active-conversation-id="activeConversationId"
          :is-loading="conversationsLoading"
          :error-message="conversationsError"
          @toggle="mobileHistoryOpen = false"
          @new-chat="startNewChat"
          @search="openSearch"
          @select="onSidebarSelect"
          @pin="toggleConversationPin"
          @rename="openRenameDialog"
          @share="openShareDialog"
          @copy-link="copyConversationLink"
          @delete="openDeleteDialog"
        />
      </SheetContent>
    </Sheet>

    <!-- Search chats -->
    <Dialog
      v-model:open="searchOpen"
      @update:open="handleSearchOpenChange"
    >
      <DialogContent class="flex max-h-[85vh] flex-col overflow-hidden rounded-2xl border-slate-200 p-0 shadow-2xl sm:max-w-xl">
        <DialogHeader class="px-5 pb-1 pt-5">
          <DialogTitle class="text-base font-bold text-[#172B67]">
            Search conversations
          </DialogTitle>
          <DialogDescription class="text-xs text-slate-500">
            Find a previous chat by its title or message.
          </DialogDescription>
        </DialogHeader>

        <div class="relative px-5 py-2">
          <Search class="absolute left-8 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input
            v-model="searchQuery"
            class="h-11 rounded-xl border-slate-200 bg-slate-50 pl-9 text-sm focus-visible:bg-white"
            placeholder="Search your conversations..."
            aria-label="Search your conversations"
            autofocus
          />
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-3">
          <div class="flex items-center justify-between px-2 py-2">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
              {{ searchQuery.trim() ? 'Search results' : 'Recent chats' }}
            </p>
            <span
              v-if="!searchLoading && searchResults.length"
              class="text-[10px] text-slate-400"
            >
              {{ searchResults.length }} conversations
            </span>
          </div>

          <div
            v-if="searchLoading"
            class="flex flex-col items-center justify-center gap-2 py-10 text-sm text-slate-500"
          >
            <LoaderCircle class="size-5 animate-spin text-[#2457B8]" />
            <span class="text-xs">Searching conversations...</span>
          </div>

          <Alert
            v-else-if="searchError"
            variant="destructive"
            class="mx-2 rounded-xl"
          >
            <AlertCircle class="size-4" />
            <AlertTitle>Search failed</AlertTitle>
            <AlertDescription>{{ searchError }}</AlertDescription>
          </Alert>

          <div
            v-else-if="searchResults.length === 0"
            class="flex flex-col items-center justify-center py-10 text-center"
          >
            <div class="flex size-10 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
              <Search class="size-4" />
            </div>
            <p class="mt-3 text-sm font-medium text-slate-600">
              {{ searchQuery.trim() ? 'No conversations found' : 'No conversations yet' }}
            </p>
            <p class="mt-1 text-xs text-slate-400">
              Try another search term.
            </p>
          </div>

          <div v-else class="space-y-1">
            <Button
              v-for="conversation in searchResults"
              :key="conversation.id"
              variant="ghost"
              class="h-auto w-full justify-start gap-3 rounded-xl px-3 py-3 text-left hover:bg-blue-50/70"
              @click="chooseSearchResult(conversation.id)"
            >
              <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#2457B8]">
                <Clock3 class="size-4" />
              </span>
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold text-[#172B67]">
                  {{ conversation.title }}
                </span>
                <span class="mt-1 block text-[11px] text-slate-400">
                  Updated {{ formatUpdatedAt(conversation.updated_at) }}
                </span>
              </span>
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>

    <!-- Rename chat -->
    <Dialog
      :open="renameTarget !== null"
      @update:open="handleRenameOpenChange"
    >
      <DialogContent class="rounded-2xl border-slate-200 shadow-2xl sm:max-w-md">
        <DialogHeader>
          <DialogTitle class="text-base font-bold text-[#172B67]">
            Rename conversation
          </DialogTitle>
          <DialogDescription class="text-xs leading-5 text-slate-500">
            Give this conversation a name that is easy to recognize.
          </DialogDescription>
        </DialogHeader>

        <form class="space-y-4" @submit.prevent="saveConversationRename">
          <div class="space-y-2">
            <label class="text-xs font-semibold text-slate-600">
              Conversation name
            </label>
            <Input
              v-model="renameTitle"
              maxlength="100"
              aria-label="Chat name"
              autofocus
              class="h-10 rounded-xl border-slate-200"
            />
            <p class="text-right text-[11px] text-slate-400">
              {{ renameTitle.trim().length }}/100
            </p>
          </div>

          <Alert v-if="renameError" variant="destructive" class="rounded-xl">
            <AlertCircle class="size-4" />
            <AlertDescription>{{ renameError }}</AlertDescription>
          </Alert>

          <DialogFooter class="gap-2 sm:gap-2">
            <Button
              type="button"
              variant="outline"
              class="rounded-xl"
              :disabled="renameLoading"
              @click="closeRenameDialog"
            >
              Cancel
            </Button>
            <Button
              type="submit"
              class="rounded-xl bg-[#2457B8] hover:bg-[#1d489c]"
              :disabled="!canSaveRename"
            >
              <LoaderCircle
                v-if="renameLoading"
                class="mr-2 size-4 animate-spin"
              />
              Save changes
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <!-- Share chat -->
    <Dialog
      :open="shareTarget !== null"
      @update:open="handleShareOpenChange"
    >
      <DialogContent class="rounded-2xl border-slate-200 shadow-2xl sm:max-w-md">
        <DialogHeader>
          <div class="mb-1 flex size-10 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
            <CopyIcon class="size-5" />
          </div>
          <DialogTitle class="text-base font-bold text-[#172B67]">
            Share conversation
          </DialogTitle>
          <DialogDescription class="text-xs leading-5 text-slate-500">
            This link opens the conversation for its owner after they sign in. It does not make the conversation public or grant access to anyone else.
          </DialogDescription>
        </DialogHeader>

        <div
          v-if="shareTarget"
          class="rounded-xl border border-blue-100 bg-blue-50/50 p-3.5"
        >
          <div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-[#2457B8]">
            <ShieldCheck class="size-3.5" />
            Private conversation
          </div>
          <p class="mt-2 truncate text-sm font-semibold text-[#172B67]">
            {{ shareTarget.title }}
          </p>
        </div>

        <DialogFooter class="gap-2 sm:gap-2">
          <Button
            type="button"
            variant="outline"
            class="rounded-xl"
            @click="shareTarget = null"
          >
            Close
          </Button>
          <Button
            type="button"
            class="rounded-xl bg-[#2457B8] hover:bg-[#1d489c]"
            :disabled="!shareTarget"
            @click="shareTarget && copyConversationLink(shareTarget, true)"
          >
            <CopyIcon class="mr-2 size-4" />
            Copy private link
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
