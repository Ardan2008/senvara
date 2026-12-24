<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Clock3, Copy, Ellipsis, MessageSquareText, PanelRightClose, PanelRightOpen, Pin, PinOff, Search, SquarePen, Trash2, Type } from 'lucide-vue-next'
import type { AIConversationSummary } from '@/types/ai'
import { Button } from '@/components/ui/button'

const props = withDefaults(defineProps<{
  expanded: boolean
  conversations: AIConversationSummary[]
  activeConversationId: number | null
  isLoading?: boolean
  errorMessage?: string
}>(), {
  isLoading: false,
  errorMessage: '',
})

const emit = defineEmits<{
  toggle: []
  newChat: []
  search: []
  select: [id: number]
  pin: [conversation: AIConversationSummary]
  rename: [conversation: AIConversationSummary]
  share: [conversation: AIConversationSummary]
  copyLink: [conversation: AIConversationSummary]
  delete: [conversation: AIConversationSummary]
}>()

const openMenuId = ref<number | null>(null)
const menuPosition = ref({ top: 0, left: 0, width: 208 })
const menuElement = ref<HTMLElement | null>(null)
const menuTrigger = ref<HTMLElement | null>(null)
const pinnedConversations = computed(() => props.conversations.filter(conversation => conversation.is_pinned))
const recentConversations = computed(() => props.conversations.filter(conversation => !conversation.is_pinned))
const conversationById = computed(() => new Map(props.conversations.map(conversation => [conversation.id, conversation])))

function formatUpdatedAt(value: string) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' }).format(date)
}

function closeMenu(restoreFocus = false) {
  const trigger = menuTrigger.value
  openMenuId.value = null
  menuElement.value = null
  menuTrigger.value = null
  if (restoreFocus) void nextTick(() => trigger?.focus())
}

async function openMenu(event: MouseEvent, id: number) {
  event.preventDefault()
  event.stopPropagation()
  if (openMenuId.value === id) {
    closeMenu(true)
    return
  }
  const trigger = event.currentTarget as HTMLElement
  const rect = trigger.getBoundingClientRect()
  const menuWidth = Math.min(208, Math.max(0, window.innerWidth - 16))
  const menuHeight = Math.min(224, Math.max(0, window.innerHeight - 16))
  menuPosition.value = {
    top: Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - menuHeight - 8)),
    left: Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8)),
    width: menuWidth,
  }
  openMenuId.value = id
  menuTrigger.value = trigger
  await nextTick()
  menuElement.value?.querySelector<HTMLElement>('[role="menuitem"]')?.focus()
}

function selectMenuAction(action: 'pin' | 'rename' | 'share' | 'copy' | 'delete') {
  const conversation = conversationById.value.get(openMenuId.value ?? -1)
  closeMenu(action === 'pin' || action === 'copy')
  if (!conversation) return
  if (action === 'pin') emit('pin', conversation)
  if (action === 'rename') emit('rename', conversation)
  if (action === 'share') emit('share', conversation)
  if (action === 'copy') emit('copyLink', conversation)
  if (action === 'delete') emit('delete', conversation)
}

function handleMenuKeydown(event: KeyboardEvent) {
  const items = [...(menuElement.value?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? [])]
  const currentIndex = items.indexOf(document.activeElement as HTMLElement)
  if (event.key === 'Escape') {
    event.preventDefault()
    closeMenu(true)
    return
  }
  if (event.key === 'Tab') {
    closeMenu()
    return
  }
  if (!items.length) return
  let nextIndex = currentIndex
  if (event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % items.length
  else if (event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + items.length) % items.length
  else if (event.key === 'Home') nextIndex = 0
  else if (event.key === 'End') nextIndex = items.length - 1
  else return
  event.preventDefault()
  items[nextIndex]?.focus()
}

function onDocumentPointerDown(event: PointerEvent) {
  const target = event.target as Node
  if (menuElement.value?.contains(target) || menuTrigger.value?.contains(target)) return
  closeMenu()
}

function onWindowResize() { closeMenu() }

onMounted(() => {
  document.addEventListener('pointerdown', onDocumentPointerDown)
  window.addEventListener('resize', onWindowResize)
  window.addEventListener('scroll', onWindowResize, true)
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onDocumentPointerDown)
  window.removeEventListener('resize', onWindowResize)
  window.removeEventListener('scroll', onWindowResize, true)
})
</script>

<template>
  <aside
    class="flex h-full min-h-0 shrink-0 flex-col overflow-hidden border-l border-slate-200 bg-white transition-[width] duration-200"
    :class="expanded ? 'w-[17rem]' : 'w-16'"
    aria-label="Conversation history"
  >
    <div class="flex shrink-0 items-center border-b border-slate-100" :class="expanded ? 'h-16 justify-between px-4' : 'h-24 flex-col justify-center gap-2 px-2'">
      <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#2457B8] text-lg font-extrabold text-white" aria-label="SENVARA">S</div>
      <Button v-if="expanded" variant="ghost" size="icon" aria-label="Collapse conversation sidebar" title="Collapse conversation sidebar" @click="emit('toggle')"><PanelRightClose class="size-4" /></Button>
      <Button v-else variant="ghost" size="icon" aria-label="Expand conversation sidebar" title="Expand conversation sidebar" @click="emit('toggle')"><PanelRightOpen class="size-4" /></Button>
    </div>

    <div class="shrink-0 space-y-1 border-b border-slate-100 p-2 pb-3">
      <Button v-if="expanded" variant="outline" class="h-10 w-full justify-start gap-2 border-blue-100 text-[#172B67] hover:bg-[#F0F8FF]" aria-label="New chat" @click="emit('newChat')"><SquarePen class="size-4 text-[#2457B8]" /> New chat</Button>
      <Button v-else variant="ghost" size="icon" class="size-10 self-center" title="New chat" aria-label="New chat" @click="emit('newChat')"><SquarePen class="size-4 text-[#2457B8]" /></Button>
      <Button v-if="expanded" variant="ghost" class="h-10 w-full justify-start gap-2 text-slate-600 hover:bg-slate-50" aria-label="Search chats" @click="emit('search')"><Search class="size-4" /> Search chats</Button>
      <Button v-else variant="ghost" size="icon" class="size-10 self-center" title="Search chats" aria-label="Search chats" @click="emit('search')"><Search class="size-4" /></Button>
    </div>

    <div v-if="expanded" class="flex min-h-0 flex-1 flex-col">
      <div class="min-h-0 flex-1 overflow-y-auto px-2 pb-3" aria-label="Conversation list">
        <p v-if="isLoading" class="px-3 py-4 text-xs text-slate-500" role="status">Loading conversations...</p>
        <p v-else-if="errorMessage" class="px-3 py-3 text-xs text-red-600" role="alert">{{ errorMessage }}</p>
        <p v-else-if="conversations.length === 0" class="px-3 py-6 text-sm leading-6 text-slate-500">No conversations yet. Start a new chat to begin.</p>

        <template v-else>
          <section v-if="pinnedConversations.length" aria-label="Pinned conversations">
            <h3 class="flex items-center gap-2 px-3 pb-2 pt-4 text-xs font-semibold uppercase tracking-wide text-slate-500"><Pin class="size-3.5 text-[#2457B8]" /> Pinned</h3>
            <div class="space-y-1">
              <div v-for="conversation in pinnedConversations" :key="conversation.id" class="group flex min-w-0 items-center gap-1 rounded-lg px-1 transition-colors duration-150" :class="activeConversationId === conversation.id ? 'bg-[#E8F1FF]' : 'hover:bg-slate-50'" role="group">
                <button type="button" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-md px-2 py-2.5 text-left outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]" :aria-current="activeConversationId === conversation.id ? 'page' : undefined" :aria-label="`Open conversation: ${conversation.title}`" @click="emit('select', conversation.id)">
                  <MessageSquareText class="size-4 shrink-0 text-[#2457B8]" />
                  <span class="min-w-0 flex-1"><span class="block truncate text-xs font-medium text-[#172B67]">{{ conversation.title }}</span><span class="mt-1 block text-[10px] text-slate-400">{{ formatUpdatedAt(conversation.updated_at) }}</span></span>
                  <Pin class="size-3.5 shrink-0 text-[#2457B8]" aria-hidden="true" />
                </button>
                <div class="flex shrink-0 items-center gap-0.5 transition-opacity duration-150 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:hover)]:group-focus-within:opacity-100" :class="openMenuId === conversation.id ? '!opacity-100' : ''">
                  <Button variant="ghost" size="icon" class="size-8" title="Unpin chat" aria-label="Unpin chat" @click.stop="emit('pin', conversation)"><PinOff class="size-4" /></Button>
                  <Button variant="ghost" size="icon" class="size-8" title="More chat options" :aria-label="`More options for ${conversation.title}`" aria-haspopup="menu" :aria-expanded="openMenuId === conversation.id" @click="openMenu($event, conversation.id)"><Ellipsis class="size-4" /></Button>
                </div>
              </div>
            </div>
          </section>

          <section aria-label="Recent chats">
            <h3 class="flex items-center gap-2 px-3 pb-2 pt-4 text-xs font-semibold uppercase tracking-wide text-slate-500"><Clock3 class="size-3.5" /> Recent chats</h3>
            <div v-if="recentConversations.length" class="space-y-1">
              <div v-for="conversation in recentConversations" :key="conversation.id" class="group flex min-w-0 items-center gap-1 rounded-lg px-1 transition-colors duration-150" :class="activeConversationId === conversation.id ? 'bg-[#E8F1FF]' : 'hover:bg-slate-50'" role="group">
                <button type="button" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-md px-2 py-2.5 text-left outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]" :aria-current="activeConversationId === conversation.id ? 'page' : undefined" :aria-label="`Open conversation: ${conversation.title}`" @click="emit('select', conversation.id)">
                  <MessageSquareText class="size-4 shrink-0 text-[#2457B8]" />
                  <span class="min-w-0 flex-1"><span class="block truncate text-xs font-medium text-slate-700">{{ conversation.title }}</span><span class="mt-1 block text-[10px] text-slate-400">{{ formatUpdatedAt(conversation.updated_at) }}</span></span>
                </button>
                <div class="flex shrink-0 items-center gap-0.5 transition-opacity duration-150 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:hover)]:group-focus-within:opacity-100" :class="openMenuId === conversation.id ? '!opacity-100' : ''">
                  <Button variant="ghost" size="icon" class="size-8" title="Pin chat" aria-label="Pin chat" @click.stop="emit('pin', conversation)"><Pin class="size-4" /></Button>
                  <Button variant="ghost" size="icon" class="size-8" title="More chat options" :aria-label="`More options for ${conversation.title}`" aria-haspopup="menu" :aria-expanded="openMenuId === conversation.id" @click="openMenu($event, conversation.id)"><Ellipsis class="size-4" /></Button>
                </div>
              </div>
            </div>
            <p v-else class="px-3 py-2 text-xs leading-5 text-slate-400">No other chats.</p>
          </section>
        </template>
      </div>
    </div>

    <Teleport to="body">
      <div v-if="openMenuId !== null" ref="menuElement" role="menu" aria-label="Conversation actions" class="fixed z-[100] max-h-[calc(100vh-1rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 text-slate-700 shadow-xl" :style="{ top: `${menuPosition.top}px`, left: `${menuPosition.left}px`, width: `${menuPosition.width}px` }" @keydown="handleMenuKeydown">
        <button role="menuitem" tabindex="0" class="flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none" @click="selectMenuAction('pin')"><component :is="conversationById.get(openMenuId)?.is_pinned ? PinOff : Pin" class="size-4" />{{ conversationById.get(openMenuId)?.is_pinned ? 'Unpin chat' : 'Pin chat' }}</button>
        <button role="menuitem" tabindex="-1" class="flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none" @click="selectMenuAction('rename')"><Type class="size-4" />Rename</button>
        <button role="menuitem" tabindex="-1" class="flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none" @click="selectMenuAction('share')"><MessageSquareText class="size-4" />Share</button>
        <button role="menuitem" tabindex="-1" class="flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none" @click="selectMenuAction('copy')"><Copy class="size-4" />Copy link</button>
        <div class="my-1 border-t border-slate-100" role="separator" />
        <button role="menuitem" tabindex="-1" class="flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm text-red-600 hover:bg-red-50 focus:bg-red-50 focus:outline-none" @click="selectMenuAction('delete')"><Trash2 class="size-4" />Delete</button>
      </div>
    </Teleport>
  </aside>
</template>
