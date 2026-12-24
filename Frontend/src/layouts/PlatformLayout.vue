<script setup lang="ts">
import { ref } from "vue"
import { RouterView } from "vue-router"
import { Menu } from "lucide-vue-next"
import PlatformSidebar from "@/components/platform/PlatformSidebar.vue"
import { Button } from "@/components/ui/button"
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet"

const isMobileNavigationOpen = ref(false)
</script>

<template>
  <div class="flex h-dvh min-h-0 overflow-hidden bg-[#F0F8FF]">
    <div class="hidden h-full min-h-0 shrink-0 lg:block">
      <PlatformSidebar />
    </div>

    <Sheet v-model:open="isMobileNavigationOpen">
      <SheetContent side="left" class="w-70 max-w-[85vw] border-r-0 p-0">
        <SheetTitle class="sr-only">Platform navigation</SheetTitle>
        <PlatformSidebar />
      </SheetContent>
    </Sheet>

    <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
      <header class="grid min-h-19 shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-border bg-white px-4 py-3 sm:flex sm:justify-between sm:px-6 lg:px-8">
        <div class="flex min-w-0 items-center gap-2 sm:gap-3">
          <Button
            variant="ghost"
            size="icon"
            class="shrink-0 text-slate-600 hover:bg-[#F0F8FF] hover:text-[#2457B8] lg:hidden"
            aria-label="Open platform navigation"
            @click="isMobileNavigationOpen = true"
          >
            <Menu class="size-5" aria-hidden="true" />
          </Button>
          <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-[#172B67] sm:text-base">Platform workspace</p>
            <p class="hidden truncate text-xs text-muted-foreground sm:block">Platform overview</p>
          </div>
        </div>
        <span class="max-w-27 justify-self-end rounded-full border border-[#DCE9FA] bg-[#E8F1FF] px-2.5 py-1.5 text-center text-[11px] font-semibold leading-tight text-[#2457B8] sm:max-w-none sm:px-3 sm:text-xs sm:whitespace-nowrap">
          Platform preview
        </span>
      </header>

      <main class="min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6 lg:p-8">
        <div class="mx-auto w-full max-w-[1600px]">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>
