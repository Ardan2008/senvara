<script setup lang="ts">
import { Badge } from "@/components/ui/badge"

withDefaults(defineProps<{
  roleLabel?: string
  title?: string
  description?: string
  badgeLabel?: string
  showBadge?: boolean
}>(), {
  roleLabel: "Platform Owner",
  title: "Platform workspace",
  description: "Platform overview",
  badgeLabel: "Platform preview",
  showBadge: true,
})
</script>

<template>
  <header class="flex min-h-19 shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-border bg-white px-4 py-3 sm:flex-nowrap sm:px-6 lg:px-8">
    <div class="flex min-w-0 items-center gap-2 sm:gap-3">
      <slot name="navigation-toggle" />

      <span class="shrink-0 text-lg font-extrabold tracking-[-1px] text-[#172B67] lg:hidden">
        SENVARA
      </span>
      <span class="hidden h-6 w-px bg-[#DCE9FA] sm:block lg:hidden" aria-hidden="true" />

      <div class="min-w-0">
        <p class="truncate text-[11px] font-bold uppercase tracking-[1.2px] text-[#16A6E0]">
          {{ roleLabel }}
        </p>
        <p class="truncate text-sm font-semibold text-[#172B67] sm:text-base">
          {{ title }}
        </p>
        <p v-if="description" class="hidden truncate text-xs text-muted-foreground sm:block">
          {{ description }}
        </p>
      </div>
    </div>

    <Badge
      v-if="showBadge"
      variant="secondary"
      class="shrink-0 justify-self-end rounded-full border border-[#DCE9FA] bg-[#E8F1FF] px-2.5 py-1.5 text-center text-[11px] font-semibold leading-tight text-[#2457B8] sm:px-3 sm:text-xs sm:whitespace-nowrap"
    >
      {{ badgeLabel }}
    </Badge>
  </header>
</template>
