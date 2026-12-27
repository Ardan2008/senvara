<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { Menu } from 'lucide-vue-next'

import { useAuthStore } from '@/stores/auth'

import PlatformHeader from '@/components/platform/PlatformHeader.vue'
import PlatformSidebar from '@/components/platform/PlatformSidebar.vue'

import {
  PLATFORM_PRESENTATION,
  type PlatformPresentationRole,
} from '@/components/platform/platformPresentation'

import { Button } from '@/components/ui/button'
import {
  Sheet,
  SheetContent,
  SheetTitle,
} from '@/components/ui/sheet'

const route = useRoute()
const authStore = useAuthStore()

const role = computed<PlatformPresentationRole>(() => {
  return authStore.user?.role === 'platform_owner'
    ? 'platform_owner'
    : 'platform_admin'
})

const presentation = computed(() => {
  return PLATFORM_PRESENTATION[role.value]
})

const isMobileNavigationOpen = ref(false)

watch(
  () => route.fullPath,
  () => {
    isMobileNavigationOpen.value = false
  },
)
</script>

<template>
  <div class="flex h-dvh min-h-0 overflow-hidden bg-[#F7F9FC]">

    <!-- Desktop Sidebar -->
    <aside class="hidden h-full min-h-0 shrink-0 lg:block">
      <PlatformSidebar :role="role" />
    </aside>

    <!-- Mobile Navigation -->
    <Sheet v-model:open="isMobileNavigationOpen">
      <SheetContent
        side="left"
        class="w-70 max-w-[85vw] border-r border-slate-200/80 bg-white p-0 shadow-2xl"
      >
        <SheetTitle class="sr-only">
          {{ presentation.roleLabel }} navigation
        </SheetTitle>

        <PlatformSidebar :role="role" />
      </SheetContent>
    </Sheet>

    <!-- Main Application -->
    <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">

      <!-- Header -->
      <div class="relative z-20 shrink-0">
        <PlatformHeader
          :role-label="presentation.roleLabel"
          :title="presentation.headerTitle"
          :description="presentation.headerDescription"
          :badge-label="presentation.previewBadge"
        >
          <template #navigation-toggle>
            <Button
              variant="ghost"
              size="icon"
              class="size-9 shrink-0 rounded-xl text-slate-600 transition-colors hover:bg-[#EEF4FF] hover:text-[#2457B8] focus-visible:ring-2 focus-visible:ring-[#16A6E0] lg:hidden"
              aria-label="Open platform navigation"
              @click="isMobileNavigationOpen = true"
            >
              <Menu class="size-5" aria-hidden="true" />
            </Button>
          </template>
        </PlatformHeader>
      </div>

      <!-- Page Content -->
      <main
        class="min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain scroll-smooth"
      >
        <div class="min-h-full px-4 py-5 sm:px-6 sm:py-7 lg:px-8 lg:py-8">
          <div class="mx-auto w-full max-w-[1600px]">
            <RouterView />
          </div>
        </div>
      </main>

    </div>
  </div>
</template>
