
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import {
  LayoutDashboard,
  Package,
  Tags,
  ShoppingCart,
  ReceiptText,
  Boxes,
  Sparkles,
  Lightbulb,
  ClipboardCheck,
  LoaderCircle,
  LogOut,
  PanelLeftClose,
  PanelLeftOpen,
} from 'lucide-vue-next'

import { Button } from '@/components/ui/button'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'
import { useAuthStore } from '@/stores/auth'

withDefaults(defineProps<{
  collapsed: boolean
  showCollapseControl?: boolean
}>(), {
  showCollapseControl: true,
})

const emit = defineEmits<{
  toggle: []
}>()

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const { confirm } = useConfirm()
const notify = useNotification()

const isLoggingOut = ref(false)

const navigation = [
  {
    label: 'Dashboard',
    path: '/app/dashboard',
    icon: LayoutDashboard,
  },
  {
    label: 'Products',
    path: '/app/products',
    icon: Package,
  },
  {
    label: 'Categories',
    path: '/app/categories',
    icon: Tags,
  },
  {
    label: 'Sales',
    path: '/app/sales',
    icon: ShoppingCart,
  },
  {
    label: 'Expenses',
    path: '/app/expenses',
    icon: ReceiptText,
  },
  {
    label: 'Inventory',
    path: '/app/inventory',
    icon: Boxes,
  },
  {
    label: 'AI Assistant',
    path: '/app/ai-assistant',
    icon: Sparkles,
  },
  {
    label: 'Recommendations',
    path: '/app/recommendations',
    icon: Lightbulb,
  },
  {
    label: 'Approval Requests',
    path: '/app/approval-requests',
    icon: ClipboardCheck,
  },
]

const loggingOut = computed(() => {
  return isLoggingOut.value || authStore.isLoggingOut
})

function isActive(path: string) {
  return route.path === path || route.path.startsWith(`${path}/`)
}

async function handleLogout() {
  if (loggingOut.value) return

  const confirmed = await confirm({
    title: 'Log out of SENVARA?',
    description: 'You will need to sign in again to access your workspace.',
    confirmLabel: 'Log out',
    cancelLabel: 'Cancel',
  })

  if (!confirmed || loggingOut.value) return

  isLoggingOut.value = true

  const loadingId = notify.loading('Signing out…', {
    dedupeKey: 'logout-in-progress',
  })

  let serverLogoutSucceeded = false

  try {
    await authStore.logout()
    serverLogoutSucceeded = true
  } catch {
    authStore.clearAuth()
  }

  try {
    notify.dismiss(loadingId)

    await router.replace({ name: 'login' })

    if (serverLogoutSucceeded) {
      notify.success('You have been logged out.', {
        dedupeKey: 'logout-complete',
      })
    } else {
      notify.warning(
        'You have been signed out on this device, but the server could not confirm logout.',
        {
          dedupeKey: 'logout-server-unavailable',
        },
      )
    }
  } finally {
    notify.dismiss(loadingId)
    isLoggingOut.value = false
  }
}
</script>

<template>
  <aside
    class="flex h-full min-h-0 flex-col overflow-hidden border-r border-[#E9EEF5] bg-white transition-[width] duration-300 ease-in-out"
    :class="collapsed ? 'w-19' : 'w-65'"
  >
    <!-- Brand -->
    <div
      class="flex h-19 shrink-0 items-center border-b border-[#E9EEF5]"
      :class="
        collapsed
          ? 'justify-center px-3'
          : showCollapseControl
            ? 'justify-between px-6'
            : 'justify-start px-6'
      "
    >
      <RouterLink
        v-if="!collapsed"
        to="/"
        class="rounded-sm text-[23px] font-extrabold tracking-[-1.4px] text-[#172B67] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
      >
        SENVARA
      </RouterLink>

      <Button
        v-if="showCollapseControl"
        variant="ghost"
        size="icon"
        class="size-9 shrink-0 rounded-xl text-slate-500 transition-colors hover:bg-[#F0F5FC] hover:text-[#2457B8] focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
        :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        @click="emit('toggle')"
      >
        <PanelLeftOpen
          v-if="collapsed"
          class="size-4.5"
          aria-hidden="true"
        />

        <PanelLeftClose
          v-else
          class="size-4.5"
          aria-hidden="true"
        />
      </Button>
    </div>

    <!-- Navigation -->
    <nav
      aria-label="Main navigation"
      class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 py-6"
    >
      <p
        v-if="!collapsed"
        class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[1.5px] text-[#8A9AB2]"
      >
        Main Menu
      </p>

      <RouterLink
        v-for="item in navigation"
        :key="item.path"
        :to="item.path"
        :title="collapsed ? item.label : undefined"
        :aria-label="collapsed ? item.label : undefined"
        :aria-current="isActive(item.path) ? 'page' : undefined"
        class="group relative flex h-11 items-center gap-3 rounded-xl px-3 text-[13px] font-medium transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
        :class="
          isActive(item.path)
            ? 'bg-[#EDF4FF] font-semibold text-[#2457B8]'
            : 'text-slate-600 hover:bg-[#F6F9FD] hover:text-[#2457B8]'
        "
      >
        <span
          v-if="isActive(item.path)"
          class="absolute bottom-2 left-0 top-2 w-0.75 rounded-r-full bg-[#2457B8]"
          aria-hidden="true"
        />

        <component
          :is="item.icon"
          class="size-4.75 shrink-0 transition-colors duration-200"
          :class="
            isActive(item.path)
              ? 'text-[#2457B8]'
              : 'text-slate-400 group-hover:text-[#2457B8]'
          "
          :stroke-width="1.9"
          aria-hidden="true"
        />

        <span v-if="!collapsed" class="min-w-0 flex-1 truncate">
          {{ item.label }}
        </span>
      </RouterLink>
    </nav>

    <!-- Sidebar Footer -->
    <div class="shrink-0 border-t border-[#E9EEF5] bg-white p-3">
      <Button
        variant="ghost"
        class="h-10 w-full justify-start gap-3 rounded-xl px-3 text-[13px] font-semibold text-slate-500 transition-all duration-200 hover:bg-rose-50 hover:text-[#C81035] focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
        :class="collapsed ? 'justify-center px-0' : ''"
        :title="collapsed ? 'Sign Out' : undefined"
        :aria-label="
          collapsed
            ? loggingOut
              ? 'Signing out'
              : 'Sign Out'
            : undefined
        "
        :disabled="loggingOut"
        :aria-busy="loggingOut"
        @click="handleLogout"
      >
        <LoaderCircle
          v-if="loggingOut"
          class="size-4.75 shrink-0 animate-spin motion-reduce:animate-none"
          aria-hidden="true"
        />

        <LogOut
          v-else
          class="size-4.75 shrink-0"
          :stroke-width="1.9"
          aria-hidden="true"
        />

        <span v-if="!collapsed">
          {{ loggingOut ? 'Signing out...' : 'Sign Out' }}
        </span>
      </Button>
    </div>
  </aside>
</template>
