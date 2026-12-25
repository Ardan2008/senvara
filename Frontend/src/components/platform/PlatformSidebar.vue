<script setup lang="ts">
import { computed, withDefaults } from "vue"
import { RouterLink, useRoute } from "vue-router"

import { Badge } from "@/components/ui/badge"
import { PLATFORM_PRESENTATION, type PlatformPresentationRole } from "@/components/platform/platformPresentation"

const props = withDefaults(defineProps<{
  role?: PlatformPresentationRole
}>(), {
  role: "platform_owner",
})

const route = useRoute()
const presentation = computed(() => PLATFORM_PRESENTATION[props.role])

function isActive(path: string): boolean {
  return route.path === path || route.path.startsWith(`${path}/`)
}
</script>

<template>
  <aside class="flex h-full min-h-0 w-65 flex-col overflow-hidden border-r border-border bg-white">
    <div class="flex h-19 shrink-0 items-center border-b border-border px-6">
      <span class="text-[23px] font-extrabold tracking-[-1.2px] text-[#172B67]">SENVARA</span>
    </div>

    <div class="shrink-0 px-6 pb-2 pt-5">
      <p class="text-xs font-semibold uppercase tracking-[1.2px] text-[#2457B8]">{{ presentation.sectionLabel }}</p>
    </div>

    <nav :aria-label="`${presentation.roleLabel} navigation`" class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 py-3">
      <template v-for="item in presentation.navigation" :key="item.label">
        <RouterLink
          v-if="item.to"
          :to="item.to"
          :aria-current="isActive(item.to) ? 'page' : undefined"
          class="flex h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
          :class="
            isActive(item.to)
              ? 'bg-[#2457B8] font-semibold text-white shadow-sm shadow-blue-900/15 ring-1 ring-inset ring-[#16A6E0]/35'
              : 'text-slate-600 hover:bg-[#F0F8FF] hover:text-[#2457B8]'
          "
        >
          <component
            :is="item.icon"
            class="size-4.75 shrink-0"
            :stroke-width="2"
            aria-hidden="true"
          />
          <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
        </RouterLink>
        <div
          v-else
          aria-disabled="true"
          :aria-label="`${item.label}, not registered`"
          class="flex h-11 w-full items-center gap-3 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-3 text-left text-sm font-medium text-slate-500"
        >
          <component
            :is="item.icon"
            class="size-4.75 shrink-0"
            :stroke-width="2"
            aria-hidden="true"
          />
          <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
          <Badge variant="outline" class="border-slate-200 bg-white px-1.5 py-0 text-[10px] font-medium text-slate-500">
            Planned
          </Badge>
        </div>
      </template>
    </nav>

    <div class="shrink-0 border-t border-border bg-[#F8FBFF] p-4">
      <p class="text-xs leading-5 text-slate-600">{{ presentation.navigationNote }}</p>
    </div>
  </aside>
</template>
