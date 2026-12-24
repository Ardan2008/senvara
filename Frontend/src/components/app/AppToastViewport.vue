<script setup lang="ts">
import { computed, onMounted, onUnmounted } from "vue"
import { CheckCircle2, Info, LoaderCircle, TriangleAlert, X } from "@lucide/vue"
import { Button } from "@/components/ui/button"
import { notificationState, notify, registerNotificationHost, type NotificationMessage } from "@/composables/useNotification"

const notifications = notificationState
let unregister: (() => void) | undefined

onMounted(() => {
  unregister = registerNotificationHost()
})

onUnmounted(() => unregister?.())

const iconByType = {
  success: CheckCircle2,
  error: TriangleAlert,
  warning: TriangleAlert,
  info: Info,
  loading: LoaderCircle,
}

const styleByType = {
  success: "border-emerald-200",
  error: "border-red-200",
  warning: "border-amber-200",
  info: "border-sky-200",
  loading: "border-[#D8E5F2]",
}

function iconFor(notification: NotificationMessage) {
  return iconByType[notification.type]
}

function isLoading(notification: NotificationMessage) {
  return notification.type === "loading"
}

const hasNotifications = computed(() => notifications.value.length > 0)
</script>

<template>
  <ol
    v-if="hasNotifications"
    aria-label="Notifications"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-[100] flex max-h-[min(50dvh,32rem)] flex-col gap-2 overflow-y-auto p-4 sm:inset-x-auto sm:right-0 sm:w-full sm:max-w-sm"
  >
    <li
      v-for="notification in notifications"
      :key="notification.id"
      :role="notification.type === 'error' ? 'alert' : 'status'"
      :aria-live="notification.type === 'error' ? 'assertive' : 'polite'"
      class="pointer-events-auto flex items-start gap-3 rounded-lg border bg-white p-4 text-[#172B67] shadow-lg motion-reduce:transition-none"
      :class="styleByType[notification.type]"
    >
      <component
        :is="iconFor(notification)"
        class="mt-0.5 size-5 shrink-0 text-[#2457B8]"
        :class="{ 'animate-spin motion-reduce:animate-none': isLoading(notification), 'text-[#C81035]': notification.type === 'error' }"
        aria-hidden="true"
      />
      <div class="min-w-0 flex-1">
        <p class="text-sm font-medium">{{ notification.message }}</p>
        <p v-if="notification.description" class="mt-1 text-sm text-slate-600">{{ notification.description }}</p>
      </div>
      <Button
        variant="ghost"
        size="icon-sm"
        class="-mr-1 -mt-1 shrink-0"
        :aria-label="`Dismiss notification: ${notification.message}`"
        @click="notify.dismiss(notification.id)"
      >
        <X aria-hidden="true" />
      </Button>
    </li>
  </ol>
</template>

