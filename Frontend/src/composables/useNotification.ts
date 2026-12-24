import { readonly, shallowRef } from "vue"

export type NotificationType = "success" | "error" | "warning" | "info" | "loading"

export interface NotificationOptions {
  /** Reusing an ID updates the existing notification instead of adding a duplicate. */
  id?: string
  /** Use a stable event key to suppress duplicate feedback for the same event. */
  dedupeKey?: string
  /** Errors are persistent when an action is required. */
  persistent?: boolean
  description?: string
}

export interface NotificationMessage {
  id: string
  type: NotificationType
  message: string
  description?: string
}

const durations: Record<NotificationType, number> = {
  success: 3000,
  info: 3000,
  warning: 5000,
  error: 6000,
  loading: 0,
}

let nextId = 0
let hostCount = 0
const notifications = shallowRef<NotificationMessage[]>([])
const timers = new Map<string, ReturnType<typeof setTimeout>>()

function clearTimer(id: string) {
  const timer = timers.get(id)
  if (timer !== undefined) clearTimeout(timer)
  timers.delete(id)
}

export function dismissNotification(id: string) {
  clearTimer(id)
  notifications.value = notifications.value.filter(notification => notification.id !== id)
}

function show(type: NotificationType, message: string, options: NotificationOptions = {}) {
  const id = options.id ?? options.dedupeKey ?? `senvara-notification-${++nextId}`
  clearTimer(id)

  const item: NotificationMessage = { id, type, message, description: options.description }
  const existingIndex = notifications.value.findIndex(notification => notification.id === id)
  if (existingIndex >= 0) {
    notifications.value = notifications.value.map(notification => notification.id === id ? item : notification)
  }
  else {
    notifications.value = [...notifications.value, item]
  }

  const duration = type === "error" && options.persistent ? 0 : durations[type]
  if (duration > 0) {
    timers.set(id, setTimeout(() => dismissNotification(id), duration))
  }

  return id
}

export const notificationState = readonly(notifications)

export const notify = {
  success: (message: string, options?: NotificationOptions) => show("success", message, options),
  error: (message: string, options?: NotificationOptions) => show("error", message, options),
  warning: (message: string, options?: NotificationOptions) => show("warning", message, options),
  info: (message: string, options?: NotificationOptions) => show("info", message, options),
  loading: (message: string, options?: NotificationOptions) => show("loading", message, options),
  dismiss: dismissNotification,
}

export function registerNotificationHost() {
  hostCount += 1
  let registered = true

  return () => {
    if (!registered) return
    registered = false
    hostCount = Math.max(0, hostCount - 1)

    if (hostCount === 0) {
      for (const id of timers.keys()) clearTimer(id)
      notifications.value = []
    }
  }
}

export function useNotification() {
  return notify
}
