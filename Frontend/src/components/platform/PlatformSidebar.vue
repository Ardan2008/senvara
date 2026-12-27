<script setup lang="ts">
import { computed, withDefaults } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { LoaderCircle, LogOut } from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  PLATFORM_PRESENTATION,
  type PlatformPresentationRole,
} from '@/components/platform/platformPresentation'
import { useAuthStore } from '@/stores/auth'

const props = withDefaults(defineProps<{
  role?: PlatformPresentationRole
}>(), {
  role: 'platform_owner',
})

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const presentation = computed(() => PLATFORM_PRESENTATION[props.role])

function isActive(path: string): boolean {
  return route.path === path || route.path.startsWith(`${path}/`)
}

async function handleLogout(): Promise<void> {
  if (authStore.isLoggingOut) return

  try {
    await authStore.logout()
  } finally {
    await router.replace({ name: 'platform.login' })
  }
}
</script>

<template>
  <aside
    class="flex h-full min-h-0 w-65 flex-col overflow-hidden border-r border-[#E9EEF5] bg-white"
  >
    <!-- Brand -->
    <div class="flex h-19 shrink-0 items-center border-b border-[#E9EEF5] px-6">
      <span class="text-[23px] font-extrabold tracking-[-1.4px] text-[#172B67]">
        SENVARA
      </span>
    </div>

    <!-- Section label -->
    <div class="shrink-0 px-6 pb-2 pt-6">
      <p class="text-[10px] font-bold uppercase tracking-[1.5px] text-[#8A9AB2]">
        {{ presentation.sectionLabel }}
      </p>
    </div>

    <!-- Navigation -->
    <nav
      :aria-label="`${presentation.roleLabel} navigation`"
      class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 py-3"
    >
      <template
        v-for="item in presentation.navigation"
        :key="item.label"
      >
        <RouterLink
          v-if="item.to"
          :to="item.to"
          :aria-current="isActive(item.to) ? 'page' : undefined"
          class="group relative flex h-11 items-center gap-3 rounded-xl px-3 text-[13px] font-medium transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
          :class="
            isActive(item.to)
              ? 'bg-[#EDF4FF] font-semibold text-[#2457B8]'
              : 'text-slate-600 hover:bg-[#F6F9FD] hover:text-[#2457B8]'
          "
        >
          <span
            v-if="isActive(item.to)"
            class="absolute bottom-2 left-0 top-2 w-0.75 rounded-r-full bg-[#2457B8]"
            aria-hidden="true"
          />

          <component
            :is="item.icon"
            class="size-4.5 shrink-0 transition-colors duration-200"
            :class="isActive(item.to) ? 'text-[#2457B8]' : 'text-slate-400 group-hover:text-[#2457B8]'"
            :stroke-width="1.9"
            aria-hidden="true"
          />

          <span class="min-w-0 flex-1 truncate">
            {{ item.label }}
          </span>
        </RouterLink>

        <div
          v-else
          aria-disabled="true"
          :aria-label="`${item.label}, not registered`"
          class="flex h-11 w-full items-center gap-3 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-3 text-left text-[13px] font-medium text-slate-400"
        >
          <component
            :is="item.icon"
            class="size-4.5 shrink-0 text-slate-400"
            :stroke-width="1.9"
            aria-hidden="true"
          />

          <span class="min-w-0 flex-1 truncate">
            {{ item.label }}
          </span>

          <Badge
            variant="outline"
            class="border-slate-200 bg-white px-1.5 py-0 text-[9px] font-medium text-slate-400"
          >
            Planned
          </Badge>
        </div>
      </template>
    </nav>

    <!-- Sidebar footer -->
    <div class="shrink-0 border-t border-[#E9EEF5] bg-white p-4">
      <Button
        type="button"
        variant="outline"
        size="sm"
        class="h-10 w-full justify-center gap-2 rounded-xl border-[#E5EAF1] bg-white text-[13px] font-semibold text-slate-600 shadow-none transition-all duration-200 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
        :disabled="authStore.isLoggingOut"
        @click="handleLogout"
      >
        <LoaderCircle
          v-if="authStore.isLoggingOut"
          class="size-4 animate-spin motion-reduce:animate-none"
          aria-hidden="true"
        />

        <LogOut
          v-else
          class="size-4"
          :stroke-width="1.9"
          aria-hidden="true"
        />

        <span>
          {{ authStore.isLoggingOut ? 'Signing out...' : 'Sign Out' }}
        </span>
      </Button>
    </div>
  </aside>
</template>