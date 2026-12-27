<script setup lang="ts">
import { ref } from 'vue'
import { RouterView } from 'vue-router'

import AppSidebar from '@/components/app/AppSidebar.vue'
import AppHeader from '@/components/app/AppHeader.vue'

import {
  Sheet,
  SheetContent,
  SheetTitle,
} from '@/components/ui/sheet'

const isSidebarCollapsed = ref(false)
const isMobileSidebarOpen = ref(false)

function toggleSidebar() {
  isSidebarCollapsed.value = !isSidebarCollapsed.value
}

function toggleMobileSidebar() {
  isMobileSidebarOpen.value = !isMobileSidebarOpen.value
}
</script>

<template>
  <div class="flex h-dvh min-h-0 overflow-hidden bg-[#F7F9FC]">

    <!-- Desktop Sidebar -->
    <aside class="hidden h-full min-h-0 shrink-0 lg:block">
      <AppSidebar
        :collapsed="isSidebarCollapsed"
        @toggle="toggleSidebar"
      />
    </aside>

    <!-- Mobile Navigation -->
    <Sheet v-model:open="isMobileSidebarOpen">
      <SheetContent
        side="left"
        class="w-70 max-w-[85vw] border-r border-slate-200/80 bg-white p-0 shadow-2xl"
      >
        <SheetTitle class="sr-only">
          Main navigation
        </SheetTitle>

        <AppSidebar
          :collapsed="false"
          :show-collapse-control="false"
          @toggle="toggleMobileSidebar"
        />
      </SheetContent>
    </Sheet>

    <!-- Main Application -->
    <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">

      <!-- Header -->
      <div class="relative z-20 shrink-0">
        <AppHeader @toggle-mobile-sidebar="toggleMobileSidebar" />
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
