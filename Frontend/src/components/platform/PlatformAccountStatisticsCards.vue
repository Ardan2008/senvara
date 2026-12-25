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
  props.state === 'loading' || props.state === 'error'
    ? props.state
    : props.statistics
      ? 'ready'
      : props.state
))

const metrics = [
  {
    label: 'Business accounts',
    key: 'total_business_accounts' as const,
    icon: Building2,
    readyDescription: 'All Business Owner accounts',
  },
  {
    label: 'Active accounts',
    key: 'active_business_accounts' as const,
    icon: CircleCheck,
    readyDescription: 'Accounts with Active status',
  },
  {
    label: 'Inactive accounts',
    key: 'inactive_business_accounts' as const,
    icon: CircleOff,
    readyDescription: 'Accounts with Inactive status',
  },
]

function valueFor(key: keyof PlatformBusinessAccountStatistics): string {
  if (currentState.value !== 'ready' || !props.statistics) return '—'

  return props.statistics[key].toLocaleString('en-US')
}

function descriptionForState(readyDescription: string): string {
  if (currentState.value === 'loading') return 'Loading…'
  if (currentState.value === 'error') return 'Temporarily unavailable'
  if (currentState.value === 'unavailable') return 'Not connected yet'

  return readyDescription
}
</script>

<template>
  <div
    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
    :aria-busy="currentState === 'loading'"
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
        <p class="text-xs leading-5 text-slate-600">{{ descriptionForState(metric.readyDescription) }}</p>
      </CardContent>
    </Card>
  </div>

  <p v-if="currentState === 'loading'" role="status" class="mt-4 flex items-center gap-2 text-sm text-slate-600">
    <span class="size-2 animate-pulse rounded-full bg-[#16A6E0] motion-reduce:animate-none" aria-hidden="true" />
    Loading platform account statistics...
  </p>
  <p
    v-else-if="currentState === 'error'"
    role="alert"
    class="mt-4 rounded-xl border border-[#F2C8D0] bg-[#FFF7F8] px-4 py-3 text-sm leading-5 text-[#8F1230]"
  >
    Platform account statistics are temporarily unavailable. Please try again later.
  </p>
  <p
    v-else-if="currentState === 'unavailable'"
    role="status"
    class="mt-4 rounded-xl border border-[#DCE9FA] bg-white px-4 py-3 text-sm leading-5 text-slate-600"
  >
    Platform account data is not connected yet. These cards will show aggregate totals when the protected platform data source is available.
  </p>
</template>
