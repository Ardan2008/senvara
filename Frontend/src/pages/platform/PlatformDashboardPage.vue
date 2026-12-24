<script setup lang="ts">
import { computed } from "vue"
import { Activity } from "lucide-vue-next"
import PlatformAccountStatisticsCards from "@/components/platform/PlatformAccountStatisticsCards.vue"
import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { adaptPlatformBusinessAccountStatistics } from "@/services/platformMonitoring"
import type { PlatformBusinessAccountStatistics, PlatformStatisticsState } from "@/types/platformMonitoring"

const props = withDefaults(defineProps<{
  statistics?: PlatformBusinessAccountStatistics | null
  statisticsState?: PlatformStatisticsState
}>(), {
  statistics: null,
  statisticsState: "unavailable",
})

const statistics = computed(() => adaptPlatformBusinessAccountStatistics(props.statistics))

const statisticsState = computed<PlatformStatisticsState>(() => {
  if (props.statisticsState === "loading" || props.statisticsState === "error") {
    return props.statisticsState
  }

  return statistics.value ? "ready" : "unavailable"
})

const displayStatistics = computed(() => (
  statisticsState.value === "ready" ? statistics.value : null
))
</script>

<template>
  <section class="space-y-6 sm:space-y-8" aria-labelledby="platform-dashboard-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <p class="mb-2 text-xs font-bold uppercase tracking-[1.4px] text-[#16A6E0]">Platform overview</p>
        <h1 id="platform-dashboard-title" class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-3xl">
          Dashboard
        </h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
          Aggregate Business Owner account status and platform activity overview.
        </p>
      </div>
      <Badge variant="secondary" class="w-fit border border-[#DCE9FA] bg-white text-[#2457B8]">
        {{ statisticsState === "ready" ? "Aggregate summary" : "Presentation preview" }}
      </Badge>
    </div>

    <PlatformAccountStatisticsCards
      :statistics="displayStatistics"
      :state="statisticsState"
    />

    <Card class="border-[#D8E5F2]">
      <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-3">
        <div>
          <CardTitle class="flex items-center gap-2 text-lg text-[#172B67]">
            <Activity class="size-5 text-[#16A6E0]" aria-hidden="true" />
            Platform activity
          </CardTitle>
          <CardDescription class="mt-2">A high-level view of platform events.</CardDescription>
        </div>
        <Badge variant="outline">No live data</Badge>
      </CardHeader>
      <CardContent>
        <div class="flex min-h-36 flex-col items-center justify-center rounded-xl border border-dashed border-[#CBDCEC] bg-[#F8FBFF] px-5 py-8 text-center">
          <div class="mb-3 flex size-10 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]">
            <Activity class="size-5" aria-hidden="true" />
          </div>
          <p class="text-sm font-semibold text-[#172B67]">Platform activity is not connected yet</p>
          <p class="mt-1 max-w-lg text-xs leading-5 text-slate-500">
            No platform-wide activity source is available yet. Activity information will appear here when one is connected.
          </p>
        </div>
      </CardContent>
    </Card>
  </section>
</template>
