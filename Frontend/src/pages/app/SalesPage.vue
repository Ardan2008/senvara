<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { AlertCircle, ChevronLeft, ChevronRight, Eye, LoaderCircle, Plus, RefreshCw, Search, ShoppingCart, Trash2, X } from 'lucide-vue-next'
import { createSale, getSale, getSales } from '@/services/sales'
import { getProducts } from '@/services/products'
import type { Product } from '@/types/product'
import type { Sale, SalePayload } from '@/types/sale'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'

const sales = ref<Sale[]>([])
const { confirm } = useConfirm()
const notify = useNotification()
const search = ref('')
const currentPage = ref(1)
const lastPage = ref(1)
const totalSales = ref(0)
const isLoading = ref(false)
const errorMessage = ref('')
let fetchVersion = 0

const createOpen = ref(false)
const products = ref<Product[]>([])
const productsLoading = ref(false)
const selected = ref<Array<{ product: Product; quantity: number }>>([])
const productChoice = ref('')
const discount = ref('0')
const notes = ref('')
const createError = ref('')
const isSaving = ref(false)
const isConfirming = ref(false)
const detailOpen = ref(false)
const detail = ref<Sale | null>(null)
const detailLoading = ref(false)
const detailError = ref('')
let detailVersion = 0

const subtotalCents = computed(() => selected.value.reduce((sum, row) => sum + Math.round(Number(row.product.selling_price) * 100) * row.quantity, 0))
const discountCents = computed(() => Math.round((Number(discount.value) || 0) * 100))
const totalCents = computed(() => Math.max(0, subtotalCents.value - discountCents.value))
const formValid = computed(() => selected.value.length > 0 && selected.value.every(row => Number.isInteger(row.quantity) && row.quantity > 0 && row.quantity <= row.product.stock) && Number.isFinite(Number(discount.value)) && discountCents.value >= 0 && discountCents.value <= subtotalCents.value && notes.value.length <= 1000)

function money(value: string | number) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value) || 0)
}
function formatDate(value: string) {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? 'Unavailable' : new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}
function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data
    const errors = data?.errors as Record<string, string[]> | undefined
    const first = errors ? Object.values(errors).flat()[0] : undefined
    if (error.response?.status === 401) return ''
    if (error.response?.status === 422) return first || 'Please review the sale details and try again.'
    return fallback
  }
  return 'An unexpected error occurred. Please try again.'
}
async function fetchSales(page = 1) {
  const version = ++fetchVersion
  isLoading.value = true
  errorMessage.value = ''
  try {
    const result = await getSales({ page, per_page: 15, ...(search.value.trim() ? { search: search.value.trim() } : {}) })
    if (version !== fetchVersion) return
    sales.value = result.data.data
    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalSales.value = result.data.total
  } catch (error) {
    if (version !== fetchVersion) return
    errorMessage.value = errorText(error, 'Unable to load sales. Please try again.')
    sales.value = []
    totalSales.value = 0
  } finally {
    if (version === fetchVersion) isLoading.value = false
  }
}
function clearSearch() { search.value = ''; fetchSales(1) }
async function openCreate() {
  createOpen.value = true
  selected.value = []
  productChoice.value = ''
  discount.value = '0'
  notes.value = ''
  createError.value = ''
  productsLoading.value = true
  try {
    const response = await getProducts({ is_active: 1, per_page: 100 })
    products.value = response.data.data.filter(product => product.stock > 0)
  } catch (error) {
    createError.value = errorText(error, 'Unable to load products. Please try again.')
  } finally { productsLoading.value = false }
}
function addProduct() {
  const product = products.value.find(item => item.id === Number(productChoice.value))
  if (!product || selected.value.some(row => row.product.id === product.id)) return
  selected.value.push({ product, quantity: 1 })
  productChoice.value = ''
}
function removeProduct(id: number) { selected.value = selected.value.filter(row => row.product.id !== id) }
async function submitSale() {
  if (isConfirming.value || isSaving.value) return
  createError.value = ''

  if (!formValid.value) {
    createError.value = 'Please review the selected products, quantities, discount, and notes.'
    return
  }

  const payload: SalePayload = {
    items: selected.value.map(row => ({ product_id: row.product.id, quantity: row.quantity })),
    discount: discount.value || '0',
    ...(notes.value.trim() ? { notes: notes.value.trim() } : {}),
  }

  isConfirming.value = true
  let confirmed = false

  try {
    const selectedSummary = selected.value.map(row =>
      `${row.product.name} (${row.product.sku}) × ${row.quantity} — ${money(Math.round(Number(row.product.selling_price) * 100) * row.quantity / 100)}`,
    )
    confirmed = await confirm({
      title: 'Record this sale?',
      description: 'Confirming records the sale and deducts stock for the selected products.',
      confirmLabel: 'Record sale',
      cancelLabel: 'Cancel',
      summary: [
        ...selectedSummary,
        `Subtotal: ${money(subtotalCents.value / 100)}`,
        `Discount: ${money(discountCents.value / 100)}`,
        `Final total: ${money(totalCents.value / 100)}`,
      ].join('\n'),
    })
  } finally {
    isConfirming.value = false
  }

  if (!confirmed) return

  isSaving.value = true
  try {
    await createSale(payload)
    createOpen.value = false
    notify.success('Sale recorded successfully. Stock levels have been updated.')
    await fetchSales(1)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    if (axios.isAxiosError(error) && error.response?.status === 422) {
      createError.value = errorText(error, 'Unable to create this sale. Please try again.')
    } else {
      notify.error('Unable to create this sale. Please try again.')
    }
  } finally { isSaving.value = false }
}
async function openDetails(id: number) {
  const version = ++detailVersion
  detailOpen.value = true
  detail.value = null
  detailError.value = ''
  detailLoading.value = true
  try {
    const result = await getSale(id)
    if (version === detailVersion) detail.value = result
  } catch (error) {
    if (version === detailVersion) detailError.value = errorText(error, 'Unable to load sale details. Please try again.')
  } finally { if (version === detailVersion) detailLoading.value = false }
}
onMounted(() => { fetchSales() })
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div><h2 class="text-2xl font-bold tracking-tight text-[#172B67]">Sales</h2><p class="mt-1 text-sm text-slate-500">Review transactions and record a new sale.</p></div>
      <div class="flex gap-2">
        <Button class="gap-2" @click="openCreate"><Plus class="size-4" /> New Sale</Button>
        <Button variant="outline" class="gap-2" :disabled="isLoading" @click="fetchSales(currentPage)"><RefreshCw class="size-4" :class="{ 'animate-spin': isLoading }" /> Refresh</Button>
      </div>
    </div>

    <Card><CardContent class="p-4">
      <form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="fetchSales(1)">
        <div class="relative flex-1"><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><Input v-model="search" class="pl-9" placeholder="Search invoice number" aria-label="Search invoice number" /></div>
        <Button type="submit" variant="outline" :disabled="isLoading">Search</Button>
        <Button v-if="search" type="button" variant="ghost" @click="clearSearch"><X class="mr-1 size-4" /> Clear</Button>
      </form>
    </CardContent></Card>

    <Alert v-if="errorMessage" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load sales</AlertTitle><AlertDescription>{{ errorMessage }}</AlertDescription></Alert>
    <div v-else-if="isLoading" class="flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white py-16 text-sm text-slate-500"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading sales...</div>
    <div v-else-if="sales.length === 0" class="rounded-xl border border-dashed border-slate-200 bg-white px-6 py-16 text-center"><ShoppingCart class="mx-auto size-9 text-slate-300" /><h3 class="mt-3 font-semibold text-[#172B67]">No sales found</h3><p class="mt-1 text-sm text-slate-500">{{ search ? 'Try another invoice number or clear your search.' : 'Your sales transactions will appear here.' }}</p></div>
    <template v-else>
      <div class="grid gap-3">
        <Card v-for="sale in sales" :key="sale.id" class="transition-shadow hover:shadow-sm"><CardContent class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
          <div class="min-w-0"><p class="font-semibold text-[#172B67]">{{ sale.invoice_number }}</p><p class="mt-1 text-sm text-slate-500">{{ formatDate(sale.sold_at) }}</p><Badge variant="outline" class="mt-2">{{ sale.items_count ?? '—' }} items</Badge></div>
          <div class="flex items-center justify-between gap-4 sm:justify-end"><div class="text-right"><p class="text-xs text-slate-500">Total</p><p class="font-bold text-[#172B67]">{{ money(sale.total) }}</p></div><Button variant="outline" size="sm" class="gap-2" @click="openDetails(sale.id)"><Eye class="size-4" /> Details</Button></div>
        </CardContent></Card>
      </div>
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between"><p class="text-sm text-slate-500">Page {{ currentPage }} of {{ lastPage }} · {{ totalSales.toLocaleString('en-US') }} transactions</p><div class="flex gap-2"><Button variant="outline" size="sm" :disabled="currentPage <= 1 || isLoading" @click="fetchSales(currentPage - 1)"><ChevronLeft class="mr-1 size-4" /> Previous</Button><Button variant="outline" size="sm" :disabled="currentPage >= lastPage || isLoading" @click="fetchSales(currentPage + 1)">Next <ChevronRight class="ml-1 size-4" /></Button></div></div>
    </template>

    <Dialog :open="createOpen" @update:open="!isSaving && !isConfirming && (createOpen = $event)"><DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl"><DialogHeader><DialogTitle>New Sale</DialogTitle><DialogDescription>Select products and quantities. Prices are confirmed by the server when the sale is saved.</DialogDescription></DialogHeader>
      <Alert v-if="createError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Sale could not be completed</AlertTitle><AlertDescription>{{ createError }}</AlertDescription></Alert>
      <div class="space-y-4">
        <div><label for="sale-product" class="mb-1.5 block text-sm font-medium text-slate-700">Add product</label><div class="flex gap-2"><select id="sale-product" v-model="productChoice" class="h-10 min-w-0 flex-1 rounded-md border border-input bg-background px-3 text-sm" :disabled="productsLoading || products.length === 0"><option value="">{{ productsLoading ? 'Loading products...' : products.length ? 'Choose a product' : 'No products in stock' }}</option><option v-for="product in products" :key="product.id" :value="String(product.id)">{{ product.name }} · {{ product.stock }} {{ product.unit }} available · {{ money(product.selling_price) }}</option></select><Button type="button" variant="outline" :disabled="!productChoice" @click="addProduct">Add</Button></div></div>
        <div v-if="selected.length" class="space-y-2"><div v-for="row in selected" :key="row.product.id" class="grid grid-cols-[minmax(0,1fr)_82px_32px] items-center gap-2 rounded-lg border border-slate-200 p-3"><div class="min-w-0"><p class="truncate text-sm font-semibold text-[#172B67]">{{ row.product.name }}</p><p class="text-xs text-slate-500">{{ row.product.sku }} · {{ money(row.product.selling_price) }} each · {{ row.product.stock }} in stock</p><p class="mt-1 text-xs font-medium text-slate-600">Subtotal: {{ money(Number(row.product.selling_price) * row.quantity) }}</p></div><Input v-model.number="row.quantity" type="number" min="1" :max="row.product.stock" :aria-label="`Quantity for ${row.product.name}`" /><Button type="button" variant="ghost" size="icon" :aria-label="`Remove ${row.product.name}`" @click="removeProduct(row.product.id)"><Trash2 class="size-4 text-red-600" /></Button></div></div>
        <p v-else class="rounded-lg bg-slate-50 p-4 text-center text-sm text-slate-500">Add at least one product to this sale.</p>
        <div class="grid gap-3 sm:grid-cols-2"><div><label for="sale-discount" class="mb-1.5 block text-sm font-medium text-slate-700">Discount (IDR)</label><Input id="sale-discount" v-model="discount" type="number" min="0" step="0.01" :max="subtotalCents / 100" /></div><div><label for="sale-notes" class="mb-1.5 block text-sm font-medium text-slate-700">Notes (optional)</label><Input id="sale-notes" v-model="notes" maxlength="1000" placeholder="Add a note" /></div></div>
        <div class="space-y-1 rounded-lg bg-[#F0F8FF] p-4 text-sm"><div class="flex justify-between text-slate-600"><span>Subtotal</span><span>{{ money(subtotalCents / 100) }}</span></div><div class="flex justify-between text-slate-600"><span>Discount</span><span>−{{ money(discountCents / 100) }}</span></div><div class="flex justify-between border-t border-blue-100 pt-2 text-base font-bold text-[#172B67]"><span>Total</span><span>{{ money(totalCents / 100) }}</span></div></div>
      </div><DialogFooter><Button type="button" variant="outline" :disabled="isSaving || isConfirming" @click="createOpen = false">Cancel</Button><Button type="button" :disabled="!formValid || isSaving || productsLoading" :aria-busy="isSaving" @click="submitSale"><LoaderCircle v-if="isSaving" class="mr-2 size-4 animate-spin motion-reduce:animate-none" />{{ isSaving ? 'Saving...' : 'Save Sale' }}</Button></DialogFooter>
    </DialogContent></Dialog>

    <Dialog v-model:open="detailOpen"><DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl"><DialogHeader><DialogTitle>Sale Details</DialogTitle><DialogDescription>Transaction and product snapshot information returned by the sales API.</DialogDescription></DialogHeader>
      <div v-if="detailLoading" class="flex justify-center py-12 text-sm text-slate-500"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading sale details...</div>
      <Alert v-else-if="detailError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load sale details</AlertTitle><AlertDescription>{{ detailError }}</AlertDescription></Alert>
      <div v-else-if="detail" class="space-y-4"><div class="grid gap-3 rounded-lg bg-slate-50 p-4 sm:grid-cols-2"><div><p class="text-xs text-slate-500">Invoice</p><p class="font-semibold text-[#172B67]">{{ detail.invoice_number }}</p></div><div><p class="text-xs text-slate-500">Transaction date</p><p class="font-medium">{{ formatDate(detail.sold_at) }}</p></div><div><p class="text-xs text-slate-500">Subtotal</p><p class="font-medium">{{ money(detail.subtotal) }}</p></div><div><p class="text-xs text-slate-500">Discount</p><p class="font-medium">{{ money(detail.discount) }}</p></div></div>
        <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="w-full min-w-[520px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="p-3">Product</th><th class="p-3">Qty</th><th class="p-3">Price</th><th class="p-3">Subtotal</th><th class="p-3">Discount</th></tr></thead><tbody><tr v-for="item in detail.items || []" :key="item.id" class="border-t border-slate-100"><td class="p-3"><p class="font-medium text-[#172B67]">{{ item.product_name }}</p><p class="text-xs text-slate-500">{{ item.sku }}</p></td><td class="p-3">{{ item.quantity }}</td><td class="p-3">{{ money(item.selling_price) }}</td><td class="p-3">{{ money(item.subtotal) }}</td><td class="p-3">{{ money(item.discount_amount) }}</td></tr></tbody></table></div>
        <div class="space-y-2 rounded-lg bg-[#F0F8FF] p-4 text-sm"><div class="flex justify-between text-lg font-bold text-[#172B67]"><span>Total</span><span>{{ money(detail.total) }}</span></div><template v-if="detail.total_cost !== undefined || detail.gross_profit !== undefined"><div v-if="detail.total_cost !== undefined" class="flex justify-between text-slate-600"><span>Total cost</span><span>{{ money(detail.total_cost) }}</span></div><div v-if="detail.gross_profit !== undefined" class="flex justify-between text-slate-600"><span>Gross profit</span><span>{{ money(detail.gross_profit) }}</span></div></template></div>
        <div v-if="detail.notes" class="rounded-lg border border-slate-200 p-4"><p class="text-xs font-semibold uppercase text-slate-500">Notes</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ detail.notes }}</p></div>
      </div><DialogFooter><Button variant="outline" @click="detailOpen = false">Close</Button></DialogFooter>
    </DialogContent></Dialog>
  </div>
</template>
