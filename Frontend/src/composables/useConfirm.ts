import { computed, nextTick, readonly, shallowRef } from "vue"

export interface ConfirmOptions {
  title: string
  description: string
  confirmLabel?: string
  cancelLabel?: string
  variant?: "default" | "destructive"
  summary?: string
}

export interface ActiveConfirmation extends Required<Omit<ConfirmOptions, "summary">> {
  summary?: string
  id: number
}

interface ConfirmationRequest {
  id: number
  options: ActiveConfirmation
  resolve: (confirmed: boolean) => void
}

let nextId = 0
let hostMounted = false
let hostWasUnmounted = false
let dialogClosing = false
const activeRequest = shallowRef<ConfirmationRequest | null>(null)
const queuedRequests: ConfirmationRequest[] = []

export const activeConfirmation = computed(() => activeRequest.value?.options ?? null)

function advanceQueue() {
  if (hostMounted && !dialogClosing && !activeRequest.value) {
    activeRequest.value = queuedRequests.shift() ?? null
  }
}

function settle(request: ConfirmationRequest, confirmed: boolean) {
  request.resolve(confirmed)
}

export function confirm(options: ConfirmOptions): Promise<boolean> {
  return new Promise((resolve) => {
    if (!hostMounted && hostWasUnmounted) {
      resolve(false)
      return
    }

    const id = ++nextId
    const request: ConfirmationRequest = {
      id,
      options: {
        id,
        title: options.title,
        description: options.description,
        confirmLabel: options.confirmLabel ?? "Confirm",
        cancelLabel: options.cancelLabel ?? "Cancel",
        variant: options.variant ?? "default",
        summary: options.summary,
      },
      resolve,
    }

    queuedRequests.push(request)
    advanceQueue()
  })
}

export function resolveActiveConfirmation(confirmed: boolean) {
  const request = activeRequest.value
  if (!request) return

  activeRequest.value = null
  settle(request, confirmed)
  dialogClosing = true
  void nextTick(() => {
    dialogClosing = false
    advanceQueue()
  })
}

export function registerConfirmationHost() {
  hostMounted = true
  hostWasUnmounted = false
  advanceQueue()

  return () => {
    if (!hostMounted) return
    hostMounted = false
    hostWasUnmounted = true
    dialogClosing = false

    const pending = [activeRequest.value, ...queuedRequests].filter((request): request is ConfirmationRequest => request !== null)
    activeRequest.value = null
    queuedRequests.length = 0
    pending.forEach(request => settle(request, false))
  }
}

export function useConfirm() {
  return { confirm }
}

export function useActiveConfirmation() {
  return readonly(activeConfirmation)
}

export function useConfirmationHost() {
  return { activeConfirmation: useActiveConfirmation(), resolve: resolveActiveConfirmation, register: registerConfirmationHost }
}
