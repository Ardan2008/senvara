<script setup lang="ts">
import { computed } from 'vue'
import {
  Building2,
  CircleCheck,
  CircleOff,
  Package,
  ShoppingCart,
} from 'lucide-vue-next'

import type { PlatformPresentationRole } from '@/components/platform/platformPresentation'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

import type {
  PlatformBusinessAccountStatistics,
  PlatformStatisticsState,
} from '@/types/platformMonitoring'

const props = withDefaults(defineProps<{
  statistics?: PlatformBusinessAccountStatistics | null
  state?: PlatformStatisticsState
  role: PlatformPresentationRole
}>(), {
  statistics: null,
  state: 'unavailable',
})

const isAdmin = computed(() => props.role === 'platform_admin')

const currentState = computed<PlatformStatisticsState>(() => (
  props.state === 'loading' || props.state === 'error'
    ? props.state
    : props.statistics
      ? 'ready'
      : props.state
))

const accountMetrics = [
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

const ownerMetrics = [
  {
    label: 'Total products',
    key: 'total_products' as const,
    icon: Package,
    readyDescription: 'Products across all businesses',
  },
  {
    label: 'Total sales',
    key: 'total_sales' as const,
    icon: ShoppingCart,
    readyDescription: 'Recorded sales transactions',
  },
]

const metrics = computed(() => (
  isAdmin.value
    ? accountMetrics
    : [...accountMetrics, ...ownerMetrics]
))

function valueFor(
  key: keyof PlatformBusinessAccountStatistics,
): string {
  if (currentState.value !== 'ready' || !props.statistics) {
    return '--'
  }

  const value = props.statistics[key]

  if (typeof value !== 'number') return '--'

  return value.toLocaleString('en-US')
}

function descriptionForState(
  key: keyof PlatformBusinessAccountStatistics,
  readyDescription: string,
): string {
  if (currentState.value === 'loading') return 'Loading...'
  if (currentState.value === 'error') return 'Temporarily unavailable'
  if (currentState.value === 'unavailable') return 'Not connected yet'

  if (typeof props.statistics?.[key] !== 'number') {
    return 'Not connected yet'
  }

  return readyDescription
}
</script>

<template>
  <div
    class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
    :aria-busy="currentState === 'loading'"
  >
    <Card
      v-for="metric in metrics"
      :key="metric.key"
      class="group relative overflow-hidden gap-0 rounded-2xl border border-[#E5ECF5] bg-white py-0 shadow-[0_2px_10px_rgba(23,43,103,0.025)] transition-all duration-200 hover:-translate-y-0.5 hover:border-[#C9D9EE] hover:shadow-[0_10px_28px_rgba(23,43,103,0.07)]"
    >
      <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-4 px-5 pt-5 pb-4">
        <div class="min-w-0">
          <CardDescription class="text-[13px] font-medium text-slate-500">
            {{ metric.label }}
          </CardDescription>

          <CardTitle class="mt-3 text-[30px] font-bold leading-none tracking-tight text-[#172B67] tabular-nums">
            {{ valueFor(metric.key) }}
          </CardTitle>
        </div>

        <div
          class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-[#E2ECFA] bg-[#F1F6FD] text-[#2457B8] transition-colors duration-200 group-hover:border-[#CFE0F7] group-hover:bg-[#E8F1FF]"
        >
          <component
            :is="metric.icon"
            class="size-4.75"
            :stroke-width="1.8"
            aria-hidden="true"
          />
        </div>
      </CardHeader>

      <CardContent class="px-5 pb-5">
        <div class="h-px w-full bg-[#F0F3F8]" />

        <p class="mt-3 text-xs leading-5 text-slate-500">
          {{ descriptionForState(metric.key, metric.readyDescription) }}
        </p>
      </CardContent>
    </Card>
  </div>

  <p
    v-if="currentState === 'loading'"
    role="status"
    class="mt-4 flex items-center gap-2 text-sm text-slate-500"
  >
    <span
      class="size-2 animate-pulse rounded-full bg-[#16A6E0] motion-reduce:animate-none"
      aria-hidden="true"
    />
    Loading platform account statistics...
  </p>

  <p
    v-else-if="currentState === 'error'"
    role="alert"
    class="mt-4 rounded-xl border border-rose-100 bg-rose-50/70 px-4 py-3 text-sm leading-5 text-rose-700"
  >
    Platform account statistics are temporarily unavailable.
    Please try again later.
  </p>

  <p
    v-else-if="currentState === 'unavailable'"
    role="status"
    class="mt-4 rounded-xl border border-[#E5ECF5] bg-white px-4 py-3 text-sm leading-5 text-slate-500"
  >
    Platform account data is not connected yet.
    These cards will show aggregate totals when the protected
    platform data source is available.
  </p>
</template>