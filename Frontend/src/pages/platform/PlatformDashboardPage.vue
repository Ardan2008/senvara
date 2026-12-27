<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import {
  Activity,
  Banknote,
  Bot,
  Building2,
  CircleCheck,
  CircleOff,
  Lightbulb,
  LoaderCircle,
  Package,
  RefreshCw,
  ShieldCheck,
  ShoppingCart,
  Users,
} from 'lucide-vue-next'

import { useAuthStore } from '@/stores/auth'
import type { PlatformPresentationRole } from '@/components/platform/platformPresentation'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'

import { useNotification } from '@/composables/useNotification'
import PlatformMonitoringCharts from '@/components/platform/PlatformMonitoringCharts.vue'
import { getPlatformMonitoringStatistics } from '@/services/platformMonitoring'

import type {
  PlatformMonitoringStatistics,
  PlatformStatisticsState,
} from '@/types/platformMonitoring'

const authStore = useAuthStore()
const notify = useNotification()

const role = computed<PlatformPresentationRole>(() => (
  authStore.user?.role === 'platform_owner'
    ? 'platform_owner'
    : 'platform_admin'
))

const isAdmin = computed(() => role.value === 'platform_admin')

const statistics = ref<PlatformMonitoringStatistics | null>(null)
const state = ref<PlatformStatisticsState>('unavailable')
const isLoading = ref(false)

let requestVersion = 0

const pageTitle = computed(() => (
  isAdmin.value ? 'Platform Monitoring' : 'Dashboard'
))

const pageDescription = computed(() => (
  isAdmin.value
    ? 'Monitor platform-wide business activity and AI usage with read-only access.'
    : 'Review business accounts, platform activity, and AI usage across SENVARA.'
))

const badgeLabel = computed(() => {
  if (state.value === 'ready') {
    return isAdmin.value ? 'Read-only access' : 'Platform overview'
  }

  if (state.value === 'loading') return 'Loading'
  if (state.value === 'error') return 'Service error'

  return 'Not connected'
})

const metricGroups = computed(() => {
  if (!statistics.value) return []

  const data = statistics.value

  return [
    {
      title: 'Business Accounts',
      description: 'Business Owner account status across the platform.',
      metrics: [
        {
          label: 'Total accounts',
          value: data.business_accounts.total,
          description: 'All registered Business Owner accounts',
          icon: Users,
          accent: 'blue',
        },
        {
          label: 'Active accounts',
          value: data.business_accounts.active,
          description: 'Accounts with Active status',
          icon: CircleCheck,
          accent: 'emerald',
        },
        {
          label: 'Inactive accounts',
          value: data.business_accounts.inactive,
          description: 'Accounts with Inactive status',
          icon: CircleOff,
          accent: 'rose',
        },
      ],
    },
    {
      title: 'Platform Overview',
      description: 'Aggregated operational records across all businesses.',
      metrics: [
        {
          label: 'Total products',
          value: data.platform_overview.total_products,
          description: 'Products registered by all businesses',
          icon: Package,
          accent: 'blue',
        },
        {
          label: 'Total sales',
          value: data.platform_overview.total_sales,
          description: 'Recorded sales transactions',
          icon: ShoppingCart,
          accent: 'cyan',
        },
      ],
    },
    {
      title: 'Business Activity',
      description: 'Aggregated business activity during the last seven days.',
      metrics: [
        {
          label: 'Total transactions',
          value: data.business_activity.total_transactions,
          description: 'Transactions recorded in the last 7 days',
          icon: Activity,
          accent: 'blue',
        },
        {
          label: 'Total revenue',
          value: data.business_activity.total_revenue,
          description: 'Revenue generated in the last 7 days',
          icon: Banknote,
          accent: 'cyan',
          isMoney: true,
        },
      ],
    },
    {
      title: 'AI Usage Overview',
      description: 'AI adoption and request outcomes during the last seven days.',
      metrics: [
        {
          label: 'Total requests',
          value: data.ai_usage.total_requests,
          description: 'AI requests across all businesses',
          icon: Bot,
          accent: 'blue',
        },
        {
          label: 'Successful requests',
          value: data.ai_usage.successful_requests,
          description: 'Successfully processed AI requests',
          icon: CircleCheck,
          accent: 'emerald',
        },
        {
          label: 'Failed requests',
          value: data.ai_usage.failed_requests,
          description: 'AI requests that failed',
          icon: CircleOff,
          accent: 'rose',
        },
        {
          label: 'Active businesses',
          value: data.ai_usage.active_businesses,
          description: 'Businesses that used AI during this period',
          icon: Building2,
          accent: 'cyan',
        },
        {
          label: 'Recommendations generated',
          value: data.ai_usage.recommendations_generated,
          description: 'Recommendations created during this period',
          icon: Lightbulb,
          accent: 'blue',
        },
      ],
    },
  ]
})

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-US').format(value)
}

function formatMoney(value: string | number): string {
  const amount = Number(value)

  if (!Number.isFinite(amount)) return 'IDR unavailable'

  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 2,
  }).format(amount)
}

function formatMetricValue(metric: {
  value: number | string
  isMoney?: boolean
}): string {
  if (metric.isMoney) {
    return formatMoney(metric.value)
  }

  return formatNumber(Number(metric.value))
}

async function loadStatistics(): Promise<void> {
  const version = ++requestVersion

  isLoading.value = true
  state.value = 'loading'

  try {
    const result = await getPlatformMonitoringStatistics()

    if (version !== requestVersion) return

    statistics.value = result
    state.value = 'ready'
  } catch (error) {
    if (version !== requestVersion) return

    statistics.value = null

    if (
      axios.isAxiosError(error)
      && [404, 501].includes(error.response?.status ?? 0)
    ) {
      state.value = 'unavailable'
    } else {
      state.value = 'error'

      notify.error('Platform monitoring data could not be loaded.', {
        dedupeKey: 'platform-monitoring-load',
        description: 'Please try again.',
      })
    }
  } finally {
    if (version === requestVersion) {
      isLoading.value = false
    }
  }
}

onMounted(() => {
  void loadStatistics()
})
</script>

<template>
  <section
    class="platform-dashboard relative flex min-w-0 flex-col gap-9"
    aria-labelledby="platform-dashboard-title"
  >
    <!-- Ambient background -->
    <div class="pointer-events-none absolute -right-32 top-0 -z-10 size-80 rounded-full bg-[#16A6E0]/[0.07] blur-[100px]" />
    <div class="pointer-events-none absolute -left-32 top-120 -z-10 size-80 rounded-full bg-[#2457B8]/4.5 blur-[100px]" />

    <!-- Dashboard Header -->
    <header class="dashboard-header">
      <div class="min-w-0">
        <div class="mb-3 flex items-center gap-2.5">
          <span class="relative flex size-2.5">
            <span class="absolute inline-flex size-full animate-ping rounded-full bg-[#16A6E0]/40" />
            <span class="relative inline-flex size-2.5 rounded-full bg-[#16A6E0]" />
          </span>

          <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#2457B8]">
            {{ isAdmin ? 'Platform Operations' : 'Platform Overview' }}
          </p>
        </div>

        <h1
          id="platform-dashboard-title"
          class="text-[28px] font-extrabold leading-tight tracking-tight text-[#172B67] sm:text-[32px]"
        >
          {{ pageTitle }}
        </h1>

        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500 sm:text-[15px]">
          {{ pageDescription }}
        </p>
      </div>

      <div class="flex shrink-0 flex-wrap items-center gap-3">
        <Badge
          variant="secondary"
          class="h-10 gap-2 rounded-full border border-[#DCE9FA] bg-[#EFF5FF] px-4 text-xs font-semibold text-[#2457B8]"
        >
          <span
            class="size-2 rounded-full"
            :class="{
              'bg-emerald-500': state === 'ready',
              'bg-amber-400': state === 'loading',
              'bg-rose-500': state === 'error',
              'bg-slate-400': state === 'unavailable',
            }"
          />
          {{ badgeLabel }}
        </Badge>

        <Button
          type="button"
          variant="outline"
          class="h-10 gap-2.5 rounded-full border-[#DCE9FA] bg-white px-5 text-sm font-semibold text-[#2457B8] shadow-sm transition-all hover:border-[#BBD7F8] hover:bg-[#EFF5FF] hover:shadow-md"
          :disabled="isLoading"
          @click="loadStatistics"
        >
          <LoaderCircle
            v-if="isLoading"
            class="size-4 animate-spin motion-reduce:animate-none"
            aria-hidden="true"
          />

          <RefreshCw
            v-else
            class="size-4"
            aria-hidden="true"
          />

          {{ isLoading ? 'Refreshing' : 'Refresh' }}
        </Button>
      </div>
    </header>

    <!-- Loading State -->
    <div
      v-if="state === 'loading' && !statistics"
      class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"
      role="status"
      aria-label="Loading platform monitoring data"
    >
      <div
        v-for="item in 5"
        :key="item"
        class="metric-skeleton"
      >
        <div class="mb-6 flex items-center justify-between">
          <div class="h-4 w-32 animate-pulse rounded-full bg-slate-200" />
          <div class="size-11 animate-pulse rounded-xl bg-slate-100" />
        </div>

        <div class="mb-4 h-9 w-40 animate-pulse rounded-lg bg-slate-200" />
        <div class="h-3 w-48 animate-pulse rounded-full bg-slate-100" />
      </div>
    </div>

    <!-- Error State -->
    <div
      v-else-if="state === 'error' && !statistics"
      class="state-card border-rose-100"
    >
      <div class="state-icon bg-rose-50 text-rose-500">
        <ShieldCheck class="size-7" aria-hidden="true" />
      </div>

      <h2 class="text-xl font-bold text-[#172B67]">
        Platform monitoring is temporarily unavailable
      </h2>

      <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
        The monitoring service could not return the requested data.
      </p>

      <Button
        type="button"
        variant="outline"
        class="mt-6 h-10 rounded-full border-[#DCE9FA] px-6 font-semibold text-[#2457B8] hover:bg-[#EFF5FF]"
        :disabled="isLoading"
        @click="loadStatistics"
      >
        Try again
      </Button>
    </div>

    <!-- Unavailable State -->
    <div
      v-else-if="state === 'unavailable' && !statistics"
      class="state-card"
    >
      <div class="state-icon bg-[#EFF5FF] text-[#2457B8]">
        <Activity class="size-7" aria-hidden="true" />
      </div>

      <h2 class="text-xl font-bold text-[#172B67]">
        Monitoring data is not available
      </h2>

      <p class="mt-2 text-sm text-slate-500">
        The platform monitoring endpoint is not available yet.
      </p>
    </div>

    <!-- Monitoring Content -->
    <div
      v-if="statistics"
      class="flex min-w-0 flex-col gap-10"
    >
      <!-- Metric Groups -->
      <div class="flex flex-col gap-10">
        <section
          v-for="group in metricGroups"
          :key="group.title"
          class="flex min-w-0 flex-col gap-5"
          :aria-label="group.title"
        >
          <!-- Section Heading -->
          <div class="section-heading">
            <div class="section-heading-accent" />

            <div class="min-w-0">
              <h2 class="text-xl font-bold tracking-tight text-[#172B67] sm:text-[22px]">
                {{ group.title }}
              </h2>

              <p class="mt-1 text-sm leading-5 text-slate-500">
                {{ group.description }}
              </p>
            </div>
          </div>

          <!-- Metric Cards -->
          <div class="grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:gap-5">
            <article
              v-for="metric in group.metrics"
              :key="metric.label"
              class="metric-card group"
              :class="`metric-${metric.accent}`"
            >
              <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                  <p class="text-sm font-semibold leading-5 text-slate-500">
                    {{ metric.label }}
                  </p>

                  <p class="metric-value mt-4">
                    {{ formatMetricValue(metric) }}
                  </p>
                </div>

                <div class="metric-icon">
                  <component
                    :is="metric.icon"
                    class="size-5.25"
                    aria-hidden="true"
                  />
                </div>
              </div>

              <div class="mt-5 flex items-start gap-2.5 border-t border-slate-100 pt-4">
                <span class="mt-1.75 size-1.5 shrink-0 rounded-full bg-[#16A6E0]" />

                <p class="text-[13px] leading-5 text-slate-500">
                  {{ metric.description }}
                </p>
              </div>
            </article>
          </div>
        </section>
      </div>

      <!-- Analytics Section -->
      <section
        class="flex min-w-0 flex-col gap-5"
        aria-label="Platform activity charts"
      >
        <div class="section-heading">
          <div class="section-heading-accent" />

          <div class="min-w-0">
            <h2 class="text-xl font-bold tracking-tight text-[#172B67] sm:text-[22px]">
              Platform Activity & AI Analytics
            </h2>

            <p class="mt-1 text-sm leading-5 text-slate-500">
              Daily business activity and AI tool usage over the last seven days.
            </p>
          </div>
        </div>

        <!-- Chart Container -->
        <div class="analytics-container">
          <div class="pointer-events-none absolute -right-20 -top-20 size-56 rounded-full bg-[#16A6E0]/4.5 blur-[80px]" />

          <div class="relative min-w-0">
            <PlatformMonitoringCharts :statistics="statistics" />
          </div>
        </div>
      </section>

      <!-- Refresh Indicator -->
      <div
        v-if="isLoading"
        class="flex items-center justify-center gap-2 text-sm font-medium text-[#2457B8]"
        role="status"
      >
        <LoaderCircle class="size-4 animate-spin" />
        Refreshing platform monitoring data...
      </div>
    </div>
  </section>
</template>

<style scoped>
.platform-dashboard {
  isolation: isolate;
}

/* Header */
.dashboard-header {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 22px;
  padding: 25px;
  border: 1px solid rgba(220, 233, 250, 0.9);
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.82);
  box-shadow: 0 6px 24px rgba(23, 43, 103, 0.045);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
}

@media (min-width: 640px) {
  .dashboard-header {
    flex-direction: row;
    align-items: center;
    padding: 30px;
  }
}

/* Section heading */
.section-heading {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.section-heading-accent {
  width: 4px;
  min-width: 4px;
  height: 39px;
  border-radius: 999px;
  background: linear-gradient(180deg, #16a6e0 0%, #2457b8 100%);
}

/* Metric cards */
.metric-card {
  position: relative;
  min-width: 0;
  overflow: hidden;
  padding: 22px;
  border: 1px solid #e1eaf5;
  border-radius: 17px;
  background: rgba(255, 255, 255, 0.94);
  box-shadow: 0 3px 14px rgba(23, 43, 103, 0.035);
  transition:
    transform 200ms ease,
    border-color 200ms ease,
    box-shadow 200ms ease;
}

.metric-card::before {
  position: absolute;
  top: 0;
  right: 0;
  width: 120px;
  height: 120px;
  border-radius: 50%;
  background: var(--metric-glow, rgba(22, 166, 224, 0.07));
  content: '';
  filter: blur(38px);
  pointer-events: none;
  transition: opacity 200ms ease;
}

.metric-card:hover {
  transform: translateY(-3px);
  border-color: #cbdcf1;
  box-shadow: 0 12px 30px rgba(23, 43, 103, 0.075);
}

.metric-blue {
  --metric-glow: rgba(36, 87, 184, 0.10);
  --metric-icon-bg: #eff5ff;
  --metric-icon-color: #2457b8;
}

.metric-cyan {
  --metric-glow: rgba(22, 166, 224, 0.12);
  --metric-icon-bg: #eaf9ff;
  --metric-icon-color: #1296ca;
}

.metric-emerald {
  --metric-glow: rgba(16, 185, 129, 0.10);
  --metric-icon-bg: #ecfdf5;
  --metric-icon-color: #059669;
}

.metric-rose {
  --metric-glow: rgba(244, 63, 94, 0.09);
  --metric-icon-bg: #fff1f2;
  --metric-icon-color: #e11d48;
}

.metric-icon {
  position: relative;
  z-index: 1;
  display: flex;
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(220, 233, 250, 0.8);
  border-radius: 13px;
  background: var(--metric-icon-bg, #eff5ff);
  color: var(--metric-icon-color, #2457b8);
  transition:
    transform 200ms ease,
    box-shadow 200ms ease;
}

.metric-card:hover .metric-icon {
  transform: scale(1.06);
  box-shadow: 0 4px 12px rgba(23, 43, 103, 0.08);
}

.metric-value {
  position: relative;
  z-index: 1;
  overflow-wrap: anywhere;
  color: #172b67;
  font-size: clamp(23px, 2vw, 30px);
  font-weight: 800;
  line-height: 1.2;
  letter-spacing: -0.045em;
  font-variant-numeric: tabular-nums;
}

/* Analytics */
.analytics-container {
  position: relative;
  min-width: 0;
  overflow: hidden;
  padding: 17px;
  border: 1px solid rgba(220, 233, 250, 0.95);
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.88);
  box-shadow: 0 5px 22px rgba(23, 43, 103, 0.04);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
}

@media (min-width: 640px) {
  .analytics-container {
    padding: 24px;
  }
}

/* Loading */
.metric-skeleton {
  padding: 24px;
  border: 1px solid #e6edf6;
  border-radius: 17px;
  background: rgba(255, 255, 255, 0.8);
  box-shadow: 0 3px 14px rgba(23, 43, 103, 0.035);
}

/* Empty/error states */
.state-card {
  padding: 48px 24px;
  border: 1px solid #e1eaf5;
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.88);
  text-align: center;
  box-shadow: 0 4px 18px rgba(23, 43, 103, 0.035);
}

.state-icon {
  display: flex;
  width: 58px;
  height: 58px;
  align-items: center;
  justify-content: center;
  margin: 0 auto 20px;
  border-radius: 17px;
}

@media (max-width: 639px) {
  .dashboard-header {
    padding: 21px;
    border-radius: 17px;
  }

  .metric-card {
    padding: 19px;
    border-radius: 15px;
  }

  .metric-value {
    font-size: 25px;
  }

  .analytics-container {
    padding: 12px;
    border-radius: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .metric-card,
  .metric-icon {
    transition: none;
  }

  .metric-card:hover,
  .metric-card:hover .metric-icon {
    transform: none;
  }
}
</style>