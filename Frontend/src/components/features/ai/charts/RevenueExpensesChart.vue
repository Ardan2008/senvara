<script setup lang="ts">
import { computed, ref } from 'vue'
import type { AIChartPayload } from '@/types/ai'
import { chartMoneyNumber, formatChartDate, formatChartDateShort, formatIdrExact } from './chartFormatting'

type RevenueExpenses = Extract<AIChartPayload, { type: 'revenue_vs_expenses' }>
const props = defineProps<{ chart: RevenueExpenses }>()
const activePoint = ref<{ index: number; series: 'revenue' | 'expenses' } | null>(null)
const periodLabel = computed(() => props.chart.period === 'today'
  ? 'Today'
  : props.chart.period === '7days' ? 'Last 7 days' : 'Last 30 days')

const groups = computed(() => {
  const maximum = Math.max(1, ...props.chart.data.flatMap(row => [chartMoneyNumber(row.revenue), chartMoneyNumber(row.expenses)]))
  const step = 552 / Math.max(props.chart.data.length, 1)
  const barWidth = Math.max(2, Math.min(10, step * 0.28))

  return props.chart.data.map((row, index) => {
    const center = 52 + (index + 0.5) * step
    const revenue = chartMoneyNumber(row.revenue)
    const expenses = chartMoneyNumber(row.expenses)
    const revenueHeight = revenue / maximum * 142
    const expensesHeight = expenses / maximum * 142
    return {
      ...row,
      label: formatChartDateShort(row.date),
      showLabel: props.chart.data.length <= 8 || index === 0 || index === props.chart.data.length - 1
        || (props.chart.data.length > 14 && index % 7 === 0),
      revenueX: center - barWidth - 1,
      expensesX: center + 1,
      revenueWidth: barWidth,
      expensesWidth: barWidth,
      revenueY: 183 - revenueHeight,
      expensesY: 183 - expensesHeight,
      revenueHeight,
      expensesHeight,
      labelX: center,
    }
  })
})

const selected = computed(() => activePoint.value ? groups.value[activePoint.value.index] ?? null : null)

function togglePoint(index: number, series: 'revenue' | 'expenses') {
  if (activePoint.value?.index === index && activePoint.value.series === series) activePoint.value = null
  else activePoint.value = { index, series }
}
</script>

<template>
  <section class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Revenue versus expenses chart">
    <header class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 bg-[#F0F8FF] px-3 py-3 sm:px-4">
      <div><h4 class="text-sm font-semibold text-[#172B67]">Revenue vs. Expenses</h4><p class="mt-0.5 text-xs text-slate-500">{{ periodLabel }} · IDR</p></div>
      <span class="text-right text-xs text-slate-500">{{ formatChartDate(chart.start_date) }} – {{ formatChartDate(chart.end_date) }}</span>
      <div class="flex w-full items-center gap-4 text-xs sm:w-auto"><span class="flex items-center gap-1.5"><i class="size-2.5 rounded-sm bg-[#2457B8]" aria-hidden="true" />Revenue</span><span class="flex items-center gap-1.5"><i class="size-2.5 rounded-sm bg-[#16A6E0]" aria-hidden="true" />Expenses</span></div>
    </header>
    <p v-if="!chart.has_data || chart.data.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">No business data available for this period.</p>
    <div v-else class="min-w-0 px-2 pb-2 pt-3 sm:px-4">
      <svg viewBox="0 0 640 225" class="h-auto w-full" role="img" aria-label="Grouped daily revenue and expense bar chart. Focus or select a bar for exact values.">
        <g stroke="#E2E8F0" stroke-width="1"><line x1="46" y1="40" x2="604" y2="40" /><line x1="46" y1="88" x2="604" y2="88" /><line x1="46" y1="136" x2="604" y2="136" /><line x1="46" y1="183" x2="604" y2="183" /></g>
        <g v-for="(group, index) in groups" :key="group.date">
          <rect :x="group.revenueX" :y="group.revenueY" :width="group.revenueWidth" :height="Math.max(group.revenueHeight, 1)" rx="2" fill="#2457B8" tabindex="0" :aria-label="`${formatChartDate(group.date)} revenue: ${formatIdrExact(group.revenue)}`" @mouseenter="activePoint = { index, series: 'revenue' }" @mouseleave="activePoint = null" @focus="activePoint = { index, series: 'revenue' }" @blur="activePoint = null" @click="togglePoint(index, 'revenue')"><title>{{ formatChartDate(group.date) }} revenue: {{ formatIdrExact(group.revenue) }}</title></rect>
          <rect :x="group.expensesX" :y="group.expensesY" :width="group.expensesWidth" :height="Math.max(group.expensesHeight, 1)" rx="2" fill="#16A6E0" tabindex="0" :aria-label="`${formatChartDate(group.date)} expenses: ${formatIdrExact(group.expenses)}`" @mouseenter="activePoint = { index, series: 'expenses' }" @mouseleave="activePoint = null" @focus="activePoint = { index, series: 'expenses' }" @blur="activePoint = null" @click="togglePoint(index, 'expenses')"><title>{{ formatChartDate(group.date) }} expenses: {{ formatIdrExact(group.expenses) }}</title></rect>
          <text v-if="group.showLabel" :x="group.labelX" y="208" text-anchor="middle" class="fill-slate-500" font-size="9">{{ group.label }}</text>
        </g>
      </svg>
      <p v-if="activePoint && selected" class="mt-1 rounded-md bg-[#F0F8FF] px-3 py-2 text-xs text-[#172B67]" role="status" aria-live="polite">{{ formatChartDate(selected.date) }} · {{ activePoint.series === 'revenue' ? 'Revenue' : 'Expenses' }} · {{ formatIdrExact(activePoint.series === 'revenue' ? selected.revenue : selected.expenses) }}</p>
      <details class="mt-2 rounded-md border border-slate-100 px-3 py-2 text-xs">
        <summary class="cursor-pointer font-medium text-[#2457B8]">View chart data</summary>
        <div class="mt-2 max-h-48 overflow-auto"><table class="w-full text-left"><caption class="sr-only">Daily revenue and expenses</caption><thead><tr><th scope="col" class="py-1 pr-3">Date</th><th scope="col" class="py-1 text-right">Revenue</th><th scope="col" class="py-1 text-right">Expenses</th></tr></thead><tbody><tr v-for="row in chart.data" :key="row.date"><td class="py-1 pr-3">{{ formatChartDate(row.date) }}</td><td class="py-1 text-right">{{ formatIdrExact(row.revenue) }}</td><td class="py-1 text-right">{{ formatIdrExact(row.expenses) }}</td></tr></tbody></table></div>
      </details>
    </div>
  </section>
</template>
