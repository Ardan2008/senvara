<script setup lang="ts">
import { computed, ref } from 'vue'
import type { AIChartPayload } from '@/types/ai'
import { formatChartDate } from './chartFormatting'

type TopProducts = Extract<AIChartPayload, { type: 'top_products' }>
const props = defineProps<{ chart: TopProducts }>()
const activeIndex = ref<number | null>(null)
const periodLabel = computed(() => props.chart.period === 'today'
  ? 'Today'
  : props.chart.period === '7days' ? 'Last 7 days' : 'Last 30 days')
const products = computed(() => {
  const maximum = Math.max(1, ...props.chart.data.map(product => product.quantity_sold))
  return props.chart.data.map(product => ({
    ...product,
    width: `${Math.max(0, Math.min(100, product.quantity_sold / maximum * 100))}%`,
  }))
})
const activeProduct = computed(() => activeIndex.value === null ? null : products.value[activeIndex.value] ?? null)

function toggleProduct(index: number) {
  activeIndex.value = activeIndex.value === index ? null : index
}
</script>

<template>
  <section class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Top products chart">
    <header class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 bg-[#F0F8FF] px-3 py-3 sm:px-4">
      <div><h4 class="text-sm font-semibold text-[#172B67]">Top Products</h4><p class="mt-0.5 text-xs text-slate-500">{{ periodLabel }} · units sold</p></div>
      <span class="text-right text-xs text-slate-500">{{ formatChartDate(chart.start_date) }} – {{ formatChartDate(chart.end_date) }}</span>
    </header>
    <p v-if="!chart.has_data || products.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">No business data available for this period.</p>
    <div v-else class="min-w-0 space-y-3 px-3 py-4 sm:px-4">
      <button v-for="(product, index) in products" :key="`${product.product_name}-${index}`" type="button" class="block w-full min-w-0 rounded-md px-2 py-1.5 text-left transition-colors hover:bg-[#F0F8FF] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]" :aria-label="`${product.product_name}: ${product.quantity_sold} units sold`" @mouseenter="activeIndex = index" @mouseleave="activeIndex = null" @focus="activeIndex = index" @blur="activeIndex = null" @click="toggleProduct(index)">
        <span class="mb-1.5 flex min-w-0 items-center justify-between gap-3 text-xs"><span class="min-w-0 flex-1 break-words font-medium text-slate-700">{{ product.product_name }}</span><span class="shrink-0 font-semibold tabular-nums text-[#172B67]">{{ new Intl.NumberFormat('en-US').format(product.quantity_sold) }}</span></span>
        <span class="block h-2 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-[#2457B8] transition-[width]" :style="{ width: product.width }" /></span>
      </button>
      <p v-if="activeProduct" class="rounded-md bg-[#F0F8FF] px-3 py-2 text-xs text-[#172B67]" role="status" aria-live="polite">{{ activeProduct.product_name }} · {{ new Intl.NumberFormat('en-US').format(activeProduct.quantity_sold) }} units sold</p>
      <details class="rounded-md border border-slate-100 px-3 py-2 text-xs">
        <summary class="cursor-pointer font-medium text-[#2457B8]">View chart data</summary>
        <div class="mt-2 max-h-48 overflow-auto"><table class="w-full text-left"><caption class="sr-only">Top products ranked by units sold</caption><thead><tr><th scope="col" class="py-1 pr-3">Product</th><th scope="col" class="py-1 text-right">Units sold</th></tr></thead><tbody><tr v-for="(product, index) in products" :key="`${product.product_name}-${index}-table`"><td class="break-words py-1 pr-3">{{ product.product_name }}</td><td class="py-1 text-right tabular-nums">{{ new Intl.NumberFormat('en-US').format(product.quantity_sold) }}</td></tr></tbody></table></div>
      </details>
    </div>
  </section>
</template>
