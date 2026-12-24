<script setup lang="ts">
import { computed } from 'vue'
import type { AIToolName } from '@/types/ai'

const props = defineProps<{
  toolUsed: AIToolName
  data: Record<string, unknown>
}>()

type DisplayRow = { id: string; cells: string[] }
type Metric = { label: string; value: string }

const titles: Record<AIToolName, string> = {
  get_sales_summary: 'Sales summary',
  get_top_products: 'Top-selling products',
  calculate_profit: 'Profit summary',
  generate_promotion_idea: 'Product information',
  get_low_stock_products: 'Low-stock products',
  get_expense_summary: 'Expense summary',
  render_business_chart: 'Business chart',
  propose_product_adjustment: 'Product Adjustment Proposal',
}

function asRecord(value: unknown): Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
    ? value as Record<string, unknown>
    : {}
}

function asRows(value: unknown): Record<string, unknown>[] {
  return Array.isArray(value) ? value.map(asRecord) : []
}

function money(value: unknown): string {
  const amount = typeof value === 'number' || typeof value === 'string' ? Number(value) : Number.NaN
  if (!Number.isFinite(amount)) return '—'
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 2,
  }).format(amount)
}

function number(value: unknown): string {
  const amount = typeof value === 'number' || typeof value === 'string' ? Number(value) : Number.NaN
  return Number.isFinite(amount) ? new Intl.NumberFormat('en-US').format(amount) : '—'
}

function date(value: unknown): string {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return ''
  const parsed = new Date(`${value}T12:00:00`)
  return Number.isNaN(parsed.getTime())
    ? ''
    : new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).format(parsed)
}

const rangeLabel = computed(() => {
  const start = date(props.data.start_date)
  const end = date(props.data.end_date)
  if (start && end) return start === end ? start : `${start} – ${end}`
  const period = props.data.period
  if (period === 'today') return 'Today'
  if (period === '7days') return 'Last 7 days'
  if (period === '30days') return 'Last 30 days'
  return ''
})

const metrics = computed<Metric[]>(() => {
  const data = props.data
  switch (props.toolUsed) {
    case 'get_sales_summary':
      return [
        { label: 'Transactions', value: number(data.total_transactions) },
        { label: 'Sales', value: money(data.total_sales) },
        { label: 'Gross profit', value: money(data.gross_profit) },
      ]
    case 'calculate_profit':
      return [
        { label: 'Sales', value: money(data.total_sales) },
        { label: 'Product costs', value: money(data.total_cost) },
        { label: 'Gross profit', value: money(data.gross_profit) },
        { label: 'Recorded expenses', value: money(data.total_expenses) },
        { label: 'Estimated net profit', value: money(data.estimated_net_profit) },
      ]
    case 'get_expense_summary':
      return [
        { label: 'Transactions', value: number(data.total_transactions) },
        { label: 'Total expenses', value: money(data.total_expenses) },
      ]
    default:
      return []
  }
})

const table = computed<{ headers: string[]; rows: DisplayRow[] }>(() => {
  if (props.toolUsed === 'get_top_products') {
    return {
      headers: ['Product', 'SKU', 'Units sold', 'Sales'],
      rows: asRows(props.data.products).map((product, index) => ({
        id: `${String(product.product_name ?? 'product')}-${index}`,
        cells: [String(product.product_name ?? 'Unnamed product'), String(product.sku ?? '—'), number(product.total_quantity), money(product.total_sales)],
      })),
    }
  }
  if (props.toolUsed === 'get_low_stock_products') {
    return {
      headers: ['Product', 'SKU', 'Available', 'Minimum'],
      rows: asRows(props.data.products).map((product, index) => ({
        id: `${String(product.name ?? 'product')}-${index}`,
        cells: [String(product.name ?? 'Unnamed product'), String(product.sku ?? '—'), `${number(product.stock)}${product.unit ? ` ${String(product.unit)}` : ''}`, `${number(product.minimum_stock)}${product.unit ? ` ${String(product.unit)}` : ''}`],
      })),
    }
  }
  if (props.toolUsed === 'generate_promotion_idea') {
    return {
      headers: ['Product', 'SKU', 'Selling price', 'Available stock'],
      rows: asRows(props.data.products).map((product, index) => ({
        id: `${String(product.name ?? 'product')}-${index}`,
        cells: [String(product.name ?? 'Unnamed product'), String(product.sku ?? '—'), money(product.selling_price), `${number(product.stock)}${product.unit ? ` ${String(product.unit)}` : ''}`],
      })),
    }
  }
  if (props.toolUsed === 'get_expense_summary') {
    return {
      headers: ['Category', 'Transactions', 'Amount'],
      rows: asRows(props.data.categories).map((category, index) => ({
        id: `${String(category.category ?? 'category')}-${index}`,
        cells: [String(category.category ?? 'Uncategorized'), number(category.total_transactions), money(category.total_amount)],
      })),
    }
  }
  return { headers: [], rows: [] }
})

const emptyMessage = computed(() => {
  if (props.toolUsed === 'get_top_products' && table.value.rows.length === 0) return 'No product sales were recorded for this period.'
  if (props.toolUsed === 'get_low_stock_products' && table.value.rows.length === 0) return 'There are no low-stock products in the returned results.'
  if (props.toolUsed === 'generate_promotion_idea' && table.value.rows.length === 0) return 'No product information was returned.'
  if (props.toolUsed === 'get_expense_summary' && table.value.rows.length === 0) return 'No expenses were recorded for this period.'
  return ''
})

const profitNote = computed(() => props.toolUsed === 'calculate_profit' && typeof props.data.note === 'string' ? props.data.note : '')

const copyText = computed(() => [
  titles[props.toolUsed],
  rangeLabel.value,
  ...metrics.value.map((metric: Metric) => `${metric.label}: ${metric.value}`),
  ...(table.value.headers.length
    ? [table.value.headers.join(' | '), ...table.value.rows.map((row: DisplayRow) => row.cells.join(' | '))]
    : []),
  emptyMessage.value,
  profitNote.value,
].filter(Boolean).join('\n'))

defineExpose({ copyText })
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-blue-100 bg-white" :aria-label="titles[toolUsed]">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-blue-100 bg-[#F6FAFF] px-3 py-2.5">
      <h4 class="text-xs font-semibold text-[#2457B8]">{{ titles[toolUsed] }}</h4>
      <span v-if="rangeLabel" class="text-xs text-slate-500">{{ rangeLabel }}</span>
    </header>
    <div v-if="metrics.length" class="grid gap-2 p-3 sm:grid-cols-2" :class="metrics.length === 3 ? 'lg:grid-cols-3' : ''">
      <div v-for="metric in metrics" :key="metric.label" class="min-w-0 rounded-lg bg-slate-50 px-3 py-2.5">
        <p class="text-[11px] font-medium text-slate-500">{{ metric.label }}</p>
        <p class="mt-1 wrap-break-word text-sm font-semibold text-[#172B67]">{{ metric.value }}</p>
      </div>
    </div>
    <p v-if="profitNote" class="px-3 pb-3 text-xs leading-5 text-slate-500">{{ profitNote }}</p>
    <p v-if="emptyMessage" class="px-3 py-4 text-sm text-slate-500">{{ emptyMessage }}</p>
    <div v-else-if="table.headers.length" class="overflow-x-auto">
      <table class="w-full min-w-136 border-collapse text-left text-xs">
        <thead><tr class="border-b border-slate-100 text-slate-500"><th v-for="header in table.headers" :key="header" scope="col" class="px-3 py-2 font-medium">{{ header }}</th></tr></thead>
        <tbody><tr v-for="row in table.rows" :key="row.id" class="border-b border-slate-50 last:border-0"><td v-for="(cell, index) in row.cells" :key="`${row.id}-${index}`" class="max-w-56 px-3 py-2.5 text-slate-700" :class="index === 0 ? 'font-medium text-[#172B67]' : ''">{{ cell }}</td></tr></tbody>
      </table>
    </div>
  </section>
</template>
