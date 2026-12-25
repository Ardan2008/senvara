<script setup lang="ts">
import { computed, ref, withDefaults } from "vue"
import { RouterView } from "vue-router"
import { Menu } from "lucide-vue-next"
import PlatformHeader from "@/components/platform/PlatformHeader.vue"
import PlatformSidebar from "@/components/platform/PlatformSidebar.vue"
import { PLATFORM_PRESENTATION, type PlatformPresentationRole } from "@/components/platform/platformPresentation"
import { Button } from "@/components/ui/button"
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet"

const props = withDefaults(defineProps<{
  role?: PlatformPresentationRole
}>(), {
  role: "platform_owner",
})

const presentation = computed(() => PLATFORM_PRESENTATION[props.role])
const isMobileNavigationOpen = ref(false)
</script>

<template>
  <div class="flex h-dvh min-h-0 overflow-hidden bg-[#F0F8FF]">
    <div class="hidden h-full min-h-0 shrink-0 lg:block">
      <PlatformSidebar :role="role" />
    </div>

    <Sheet v-model:open="isMobileNavigationOpen">
      <SheetContent side="left" class="w-70 max-w-[85vw] border-r-0 p-0">
        <SheetTitle class="sr-only">{{ presentation.roleLabel }} navigation</SheetTitle>
        <PlatformSidebar :role="role" />
      </SheetContent>
    </Sheet>

    <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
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
            class="shrink-0 text-slate-600 hover:bg-[#F0F8FF] hover:text-[#2457B8] focus-visible:ring-2 focus-visible:ring-[#16A6E0] lg:hidden"
            aria-label="Open platform navigation"
            @click="isMobileNavigationOpen = true"
          >
            <Menu class="size-5" aria-hidden="true" />
          </Button>
        </template>
      </PlatformHeader>

      <main class="min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6 lg:p-8">
        <div class="mx-auto w-full max-w-[1600px]">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>
