<script setup lang="ts">
import { computed } from 'vue'
import { Building2, CircleCheck, CircleOff } from 'lucide-vue-next'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import type { PlatformBusinessAccountStatistics, PlatformStatisticsState } from '@/types/platformMonitoring'

const props = withDefaults(defineProps<{
  statistics?: PlatformBusinessAccountStatistics | null
  state?: PlatformStatisticsState
}>(), {
  statistics: null,
  state: 'unavailable',
})

const currentState = computed<PlatformStatisticsState>(() => (
  props.statistics ? 'ready' : props.state
))

const metrics = [
  { label: 'Business accounts', key: 'total_business_accounts' as const, icon: Building2 },
  { label: 'Active accounts', key: 'active_business_accounts' as const, icon: CircleCheck },
  { label: 'Inactive accounts', key: 'inactive_business_accounts' as const, icon: CircleOff },
]

function valueFor(key: keyof PlatformBusinessAccountStatistics): string {
  if (currentState.value === 'loading') return 'Loading…'
  if (currentState.value !== 'ready' || !props.statistics) return '—'

  return props.statistics[key].toLocaleString('en-US')
}

function descriptionForState(): string {
  if (currentState.value === 'loading') return 'Loading aggregate data…'
  if (currentState.value === 'error') return 'Statistics could not be loaded.'
  if (currentState.value === 'unavailable') return 'Awaiting the platform data API'

  return 'Business account total'
}
</script>

<template>
  <div
    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
    :aria-busy="currentState === 'loading'"
    aria-live="polite"
  >
    <Card v-for="metric in metrics" :key="metric.key" class="gap-4 border-[#D8E5F2] py-5">
      <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-3 px-5">
        <div>
          <CardDescription>{{ metric.label }}</CardDescription>
          <CardTitle class="mt-3 text-3xl font-bold text-[#172B67]">
            {{ valueFor(metric.key) }}
          </CardTitle>
        </div>
        <div class="flex size-10 items-center justify-center rounded-xl bg-[#E8F1FF] text-[#2457B8]">
          <component :is="metric.icon" class="size-5" aria-hidden="true" />
        </div>
      </CardHeader>
      <CardContent class="px-5">
        <p class="text-xs text-slate-500">{{ descriptionForState() }}</p>
      </CardContent>
    </Card>
  </div>

  <p v-if="currentState === 'loading'" role="status" class="sr-only">
    Loading platform account statistics.
  </p>
  <p
    v-else-if="currentState === 'error'"
    role="alert"
    class="rounded-xl border border-[#F2C8D0] bg-[#FFF7F8] px-4 py-3 text-sm text-[#8F1230]"
  >
    Platform account statistics are temporarily unavailable. Please try again later.
  </p>
  <p
    v-else-if="currentState === 'unavailable'"
    role="status"
    class="rounded-xl border border-[#DCE9FA] bg-white px-4 py-3 text-sm text-slate-600"
  >
    Aggregate account statistics will appear here when the platform data API is available.
  </p>
</template>
