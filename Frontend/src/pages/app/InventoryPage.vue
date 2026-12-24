<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { AlertCircle, AlertTriangle, Boxes, ChevronLeft, ChevronRight, LoaderCircle, Package, RefreshCw, Search, X } from 'lucide-vue-next'
import { getInventory, getInventorySummary, getLowStockProducts, getOutOfStockProducts } from '@/services/inventory'
import type { InventoryProduct, InventoryStatus, InventorySummary, InventoryView } from '@/types/inventory'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'

const summary = ref<InventorySummary | null>(null)
const summaryLoading = ref(false)
const summaryError = ref('')
let summaryVersion = 0

const products = ref<InventoryProduct[]>([])
const search = ref('')
const view = ref<InventoryView>('all')
const currentPage = ref(1)
const lastPage = ref(1)
const totalProducts = ref(0)
const isLoading = ref(false)
const listError = ref('')
let listVersion = 0

const activeTitle = computed(() => ({ all: 'All Inventory', in_stock: 'In Stock', low_stock: 'Low Stock', out_of_stock: 'Out of Stock' })[view.value])
const hasFilters = computed(() => Boolean(search.value || view.value !== 'all'))
const statusTabs = [
  { value: 'all', label: 'All Inventory' },
  { value: 'in_stock', label: 'In Stock' },
  { value: 'low_stock', label: 'Low Stock' },
  { value: 'out_of_stock', label: 'Out of Stock' },
] as const

function formatCount(value: number) { return Number(value || 0).toLocaleString('en-US') }
function getStatus(product: InventoryProduct): InventoryStatus {
  if (product.stock === 0) return 'out_of_stock'
  return product.stock <= product.minimum_stock ? 'low_stock' : 'in_stock'
}
function statusLabel(product: InventoryProduct) {
  const status = product.inventory_status || getStatus(product)
  return status === 'out_of_stock' ? 'Out of Stock' : status === 'low_stock' ? 'Low Stock' : 'In Stock'
}
function statusClass(product: InventoryProduct) {
  const status = product.inventory_status || getStatus(product)
  return status === 'out_of_stock' ? 'border-red-200 bg-red-50 text-red-700' : status === 'low_stock' ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-green-200 bg-green-50 text-green-700'
}
function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return 'Your session has expired. Please sign in again.'
    return error.response?.data?.message || fallback
  }
  return 'An unexpected error occurred. Please try again.'
}
async function fetchSummary() {
  const version = ++summaryVersion
  summaryLoading.value = true
  summaryError.value = ''
  try {
    const result = await getInventorySummary()
    if (version === summaryVersion) summary.value = result
  } catch (error) {
    if (version === summaryVersion) summaryError.value = errorText(error, 'Unable to load inventory summary. Please try again.')
  } finally { if (version === summaryVersion) summaryLoading.value = false }
}
async function fetchInventory(page = 1) {
  const version = ++listVersion
  isLoading.value = true
  listError.value = ''
  try {
    const params = { page, per_page: 15 }
    let result
    if (view.value === 'low_stock' && !search.value.trim()) result = await getLowStockProducts(params)
    else if (view.value === 'out_of_stock' && !search.value.trim()) result = await getOutOfStockProducts(params)
    else result = await getInventory({ ...params, ...(search.value.trim() ? { search: search.value.trim() } : {}), ...(view.value !== 'all' ? { status: view.value } : {}) })
    if (version !== listVersion) return
    products.value = result.data.data.map(product => ({ ...product, inventory_status: product.inventory_status || getStatus(product) }))
    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalProducts.value = result.data.total
  } catch (error) {
    if (version !== listVersion) return
    listError.value = errorText(error, 'Unable to load inventory. Please try again.')
    products.value = []
    currentPage.value = 1
    lastPage.value = 1
    totalProducts.value = 0
  } finally { if (version === listVersion) isLoading.value = false }
}
function setView(next: InventoryView) {
  if (view.value === next) return
  view.value = next
  fetchInventory(1)
}
function clearFilters() {
  search.value = ''
  view.value = 'all'
  fetchInventory(1)
}
function refresh() {
  fetchSummary()
  fetchInventory(currentPage.value)
}
onMounted(() => { fetchSummary(); fetchInventory() })
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><h2 class="text-2xl font-bold tracking-tight text-[#172B67]">Inventory</h2><p class="mt-1 text-sm text-slate-500">Monitor stock levels across your active products.</p></div><Button variant="outline" class="gap-2" :disabled="isLoading || summaryLoading" @click="refresh"><RefreshCw class="size-4" :class="{ 'animate-spin': isLoading || summaryLoading }" /> Refresh</Button></div>

    <Alert v-if="summaryError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load inventory overview</AlertTitle><AlertDescription>{{ summaryError }}</AlertDescription></Alert>
    <div v-if="summaryLoading && !summary" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5"><Card v-for="item in 5" :key="item"><CardContent class="flex h-25 items-center justify-center text-sm text-slate-500"><LoaderCircle class="mr-2 size-4 animate-spin" /> Loading summary</CardContent></Card></div>
    <div v-else-if="summary" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
      <Card><CardContent class="flex items-center gap-3 p-4"><span class="rounded-xl bg-blue-50 p-3 text-blue-600"><Package class="size-5" /></span><div><p class="text-xs text-slate-500">Total Products</p><p class="text-xl font-bold text-[#172B67]">{{ formatCount(summary.total_products) }}</p></div></CardContent></Card>
      <Card><CardContent class="flex items-center gap-3 p-4"><span class="rounded-xl bg-cyan-50 p-3 text-cyan-600"><Boxes class="size-5" /></span><div><p class="text-xs text-slate-500">Total Stock Units</p><p class="text-xl font-bold text-[#172B67]">{{ formatCount(summary.total_stock) }}</p></div></CardContent></Card>
      <Card class="cursor-pointer transition-shadow hover:shadow-sm" @click="setView('in_stock')"><CardContent class="flex items-center gap-3 p-4"><span class="rounded-xl bg-green-50 p-3 text-green-600"><Package class="size-5" /></span><div><p class="text-xs text-slate-500">In Stock</p><p class="text-xl font-bold text-[#172B67]">{{ formatCount(summary.in_stock) }}</p></div></CardContent></Card>
      <Card class="cursor-pointer transition-shadow hover:shadow-sm" @click="setView('low_stock')"><CardContent class="flex items-center gap-3 p-4"><span class="rounded-xl bg-amber-50 p-3 text-amber-600"><AlertTriangle class="size-5" /></span><div><p class="text-xs text-slate-500">Low Stock</p><p class="text-xl font-bold text-[#172B67]">{{ formatCount(summary.low_stock) }}</p></div></CardContent></Card>
      <Card class="cursor-pointer transition-shadow hover:shadow-sm" @click="setView('out_of_stock')"><CardContent class="flex items-center gap-3 p-4"><span class="rounded-xl bg-red-50 p-3 text-red-600"><AlertCircle class="size-5" /></span><div><p class="text-xs text-slate-500">Out of Stock</p><p class="text-xl font-bold text-[#172B67]">{{ formatCount(summary.out_of_stock) }}</p></div></CardContent></Card>
    </div>

    <Card><CardContent class="space-y-4 p-4">
      <div class="flex flex-wrap gap-2" role="group" aria-label="Inventory status filter"><Button v-for="tab in statusTabs" :key="tab.value" size="sm" :variant="view === tab.value ? 'default' : 'outline'" :aria-pressed="view === tab.value" @click="setView(tab.value)">{{ tab.label }}</Button></div>
      <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="fetchInventory(1)"><div class="relative flex-1"><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><Input v-model="search" class="pl-9" placeholder="Search product name or SKU" aria-label="Search product name or SKU" /></div><Button type="submit" variant="outline" :disabled="isLoading">Search</Button><Button v-if="hasFilters" type="button" variant="ghost" @click="clearFilters"><X class="mr-1 size-4" /> Clear Filters</Button></form>
    </CardContent></Card>

    <div class="flex items-center justify-between"><h3 class="font-semibold text-[#172B67]">{{ activeTitle }}</h3><p class="text-sm text-slate-500">{{ totalProducts.toLocaleString('en-US') }} products</p></div>
    <Alert v-if="listError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load inventory</AlertTitle><AlertDescription>{{ listError }}</AlertDescription></Alert>
    <div v-else-if="isLoading" class="flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white py-16 text-sm text-slate-500"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading inventory...</div>
    <div v-else-if="products.length === 0" class="rounded-xl border border-dashed border-slate-200 bg-white px-6 py-16 text-center"><Boxes class="mx-auto size-9 text-slate-300" /><h3 class="mt-3 font-semibold text-[#172B67]">No products found</h3><p class="mt-1 text-sm text-slate-500">{{ search ? 'Try another search or clear your filters.' : view === 'low_stock' ? 'There are no low-stock products.' : view === 'out_of_stock' ? 'There are no out-of-stock products.' : 'Active product inventory will appear here.' }}</p></div>
    <template v-else><div class="grid gap-3"> <Card v-for="product in products" :key="product.id" class="transition-shadow hover:shadow-sm"><CardContent class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:p-5"><div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><p class="font-semibold text-[#172B67]">{{ product.name }}</p><Badge variant="outline" :class="statusClass(product)">{{ statusLabel(product) }}</Badge></div><p class="mt-1 text-sm text-slate-500">SKU: {{ product.sku }}<span v-if="product.category"> · {{ product.category.name }}</span></p></div><div class="grid grid-cols-3 gap-3 text-left sm:min-w-80"><div><p class="text-xs text-slate-500">Current Stock</p><p class="font-semibold text-[#172B67]">{{ product.stock.toLocaleString('en-US') }} <span class="text-xs font-normal text-slate-500">{{ product.unit }}</span></p></div><div><p class="text-xs text-slate-500">Minimum Stock</p><p class="font-medium">{{ product.minimum_stock.toLocaleString('en-US') }} {{ product.unit }}</p></div><div><p class="text-xs text-slate-500">Category</p><p class="truncate font-medium">{{ product.category?.name || 'Uncategorized' }}</p></div></div></CardContent></Card></div>
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between"><p class="text-sm text-slate-500">Page {{ currentPage }} of {{ lastPage }} · {{ totalProducts.toLocaleString('en-US') }} products</p><div class="flex gap-2"><Button variant="outline" size="sm" :disabled="currentPage <= 1 || isLoading" @click="fetchInventory(currentPage - 1)"><ChevronLeft class="mr-1 size-4" /> Previous</Button><Button variant="outline" size="sm" :disabled="currentPage >= lastPage || isLoading" @click="fetchInventory(currentPage + 1)">Next <ChevronRight class="ml-1 size-4" /></Button></div></div>
    </template>
    <p class="text-xs text-slate-400">Inventory includes active products. Stock adjustments are not available through the current inventory API.</p>
  </div>
</template>
