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
  <div class="flex h-dvh min-h-0 overflow-hidden bg-[#F0F8FF]">
    <!-- Desktop Sidebar -->
    <div class="hidden h-full min-h-0 shrink-0 lg:block">
      <AppSidebar
        :collapsed="isSidebarCollapsed"
        @toggle="toggleSidebar"
      />
    </div>

    <!-- Mobile Sidebar -->
    <Sheet v-model:open="isMobileSidebarOpen">
      <SheetContent
        side="left"
        class="w-70 max-w-[85vw] border-r-0 p-0"
      >
        <SheetTitle class="sr-only">Main navigation</SheetTitle>
        <AppSidebar
          :collapsed="false"
          :show-collapse-control="false"
          @toggle="toggleMobileSidebar"
        />
      </SheetContent>
    </Sheet>

    <!-- Main Application Area -->
    <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
      <AppHeader @toggle-mobile-sidebar="toggleMobileSidebar" />

      <main class="min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6 lg:p-8">
        <div class="mx-auto w-full max-w-[1600px]">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>
