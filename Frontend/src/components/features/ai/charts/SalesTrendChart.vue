<script setup lang="ts">
import { computed, ref } from 'vue'
import type { AIChartPayload } from '@/types/ai'
import { chartMoneyNumber, formatChartDate, formatChartDateShort, formatIdrExact } from './chartFormatting'

type SalesChart = Extract<AIChartPayload, { type: 'sales_trend' }>
const props = defineProps<{ chart: SalesChart }>()
const activeIndex = ref<number | null>(null)

const periodLabel = computed(() => props.chart.period === 'today'
  ? 'Today'
  : props.chart.period === '7days' ? 'Last 7 days' : 'Last 30 days')
const points = computed(() => {
  const amounts = props.chart.data.map((row) => chartMoneyNumber(row.revenue))
  const max = Math.max(1, ...amounts)
  const width = 540
  const left = 54
  return props.chart.data.map((row, index) => ({
    date: row.date,
    revenue: row.revenue,
    x: props.chart.data.length === 1 ? 324 : left + (index / (props.chart.data.length - 1)) * width,
    y: 186 - (amounts[index]! / max) * 145,
    label: formatChartDateShort(row.date),
    showLabel: index === 0 || index === props.chart.data.length - 1
      || (props.chart.data.length > 7 && index % (props.chart.data.length > 14 ? 7 : 3) === 0),
  }))
})
const linePath = computed(() => points.value.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' '))
const activePoint = computed(() => activeIndex.value === null ? null : points.value[activeIndex.value] ?? null)

function togglePoint(index: number) {
  activeIndex.value = activeIndex.value === index ? null : index
}
</script>

<template>
  <section class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Sales trend chart">
    <header class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 bg-[#F0F8FF] px-3 py-3 sm:px-4">
      <div><h4 class="text-sm font-semibold text-[#172B67]">Sales Trend</h4><p class="mt-0.5 text-xs text-slate-500">{{ periodLabel }} · IDR revenue</p></div>
      <span class="text-right text-xs text-slate-500">{{ formatChartDate(chart.start_date) }} – {{ formatChartDate(chart.end_date) }}</span>
    </header>
    <p v-if="!chart.has_data || chart.data.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">No business data available for this period.</p>
    <div v-else class="min-w-0 px-2 pb-2 pt-3 sm:px-4">
      <svg viewBox="0 0 640 230" class="h-auto w-full overflow-visible" role="img" aria-label="Daily sales revenue line chart. Focus or select a data point for its exact value.">
        <g stroke="#E2E8F0" stroke-width="1"><line x1="48" y1="40" x2="600" y2="40" /><line x1="48" y1="88" x2="600" y2="88" /><line x1="48" y1="136" x2="600" y2="136" /><line x1="48" y1="186" x2="600" y2="186" /></g>
        <path :d="linePath" fill="none" stroke="#2457B8" stroke-linecap="round" stroke-linejoin="round" stroke-width="3" />
        <g v-for="(point, index) in points" :key="point.date">
          <circle :cx="point.x" :cy="point.y" r="5" fill="#16A6E0" stroke="white" stroke-width="2" tabindex="0" :aria-label="`${formatChartDate(point.date)}: ${formatIdrExact(point.revenue)}`" @mouseenter="activeIndex = index" @mouseleave="activeIndex = null" @focus="activeIndex = index" @blur="activeIndex = null" @click="togglePoint(index)"><title>{{ formatChartDate(point.date) }}: {{ formatIdrExact(point.revenue) }}</title></circle>
          <text v-if="point.showLabel" :x="point.x" y="211" text-anchor="middle" class="fill-slate-500" font-size="10">{{ point.label }}</text>
        </g>
      </svg>
      <p v-if="activePoint" class="mt-1 rounded-md bg-[#F0F8FF] px-3 py-2 text-xs text-[#172B67]" role="status" aria-live="polite">{{ formatChartDate(activePoint.date) }} · {{ formatIdrExact(activePoint.revenue) }}</p>
      <details class="mt-2 rounded-md border border-slate-100 px-3 py-2 text-xs">
        <summary class="cursor-pointer font-medium text-[#2457B8]">View chart data</summary>
        <div class="mt-2 max-h-48 overflow-auto"><table class="w-full text-left"><caption class="sr-only">Daily sales revenue</caption><thead><tr><th scope="col" class="py-1 pr-3">Date</th><th scope="col" class="py-1 text-right">Revenue</th></tr></thead><tbody><tr v-for="row in chart.data" :key="row.date"><td class="py-1 pr-3">{{ formatChartDate(row.date) }}</td><td class="py-1 text-right">{{ formatIdrExact(row.revenue) }}</td></tr></tbody></table></div>
      </details>
    </div>
  </section>
</template>
