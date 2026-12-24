<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import type { AIChartPayload } from '@/types/ai'

const SalesTrendChart = defineAsyncComponent(() => import('./SalesTrendChart.vue'))
const RevenueExpensesChart = defineAsyncComponent(() => import('./RevenueExpensesChart.vue'))
const TopProductsChart = defineAsyncComponent(() => import('./TopProductsChart.vue'))

const props = defineProps<{ charts?: unknown[] }>()
const periodNames = ['today', '7days', '30days']
const datePattern = /^\d{4}-\d{2}-\d{2}$/
const moneyPattern = /^-?\d{1,13}(?:\.\d{1,2})?$/

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

function validBase(value: Record<string, unknown>, title: string): boolean {
  return value.title === title
    && typeof value.period === 'string' && periodNames.includes(value.period)
    && typeof value.start_date === 'string' && datePattern.test(value.start_date)
    && typeof value.end_date === 'string' && datePattern.test(value.end_date)
    && typeof value.has_data === 'boolean'
    && Array.isArray(value.data)
}

function validChart(value: unknown): AIChartPayload | null {
  if (!isRecord(value)) return null

  if (value.type === 'sales_trend' && validBase(value, 'Sales Trend') && value.currency === 'IDR') {
    const rows = value.data as unknown[]
    if (rows.length > 31 || !rows.every((row) => isRecord(row)
      && typeof row.date === 'string' && datePattern.test(row.date)
      && typeof row.revenue === 'string' && moneyPattern.test(row.revenue))) return null
    return value as unknown as AIChartPayload
  }

  if (value.type === 'revenue_vs_expenses' && validBase(value, 'Revenue vs. Expenses') && value.currency === 'IDR') {
    const rows = value.data as unknown[]
    if (rows.length > 31 || !rows.every((row) => isRecord(row)
      && typeof row.date === 'string' && datePattern.test(row.date)
      && typeof row.revenue === 'string' && moneyPattern.test(row.revenue)
      && typeof row.expenses === 'string' && moneyPattern.test(row.expenses))) return null
    return value as unknown as AIChartPayload
  }

  if (value.type === 'top_products' && validBase(value, 'Top Products')) {
    const rows = value.data as unknown[]
    if (rows.length > 10 || !rows.every((row) => isRecord(row)
      && typeof row.product_name === 'string' && row.product_name.length <= 255
      && Number.isSafeInteger(row.quantity_sold) && Number(row.quantity_sold) >= 0)) return null
    return value as unknown as AIChartPayload
  }

  return null
}

const validCharts = computed(() => (Array.isArray(props.charts) ? props.charts : [])
  .map(validChart)
  .filter((chart): chart is AIChartPayload => chart !== null))
</script>

<template>
  <div v-if="validCharts.length" class="min-w-0 space-y-3" aria-label="Business charts">
    <template v-for="(chart, index) in validCharts" :key="`${chart.type}-${chart.start_date}-${index}`">
      <SalesTrendChart v-if="chart.type === 'sales_trend'" :chart="chart" />
      <RevenueExpensesChart v-else-if="chart.type === 'revenue_vs_expenses'" :chart="chart" />
      <TopProductsChart v-else :chart="chart" />
    </template>
  </div>
</template>
