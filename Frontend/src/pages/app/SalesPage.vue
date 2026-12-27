<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  CalendarDays,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Eye,
  FileText,
  LoaderCircle,
  Plus,
  RefreshCw,
  Search,
  ShoppingCart,
  Trash2,
  X,
  Package,
  ReceiptText,
  Tag,
} from 'lucide-vue-next'

import { createSale, getSale, getSales } from '@/services/sales'
import { getProducts } from '@/services/products'
import type { Product } from '@/types/product'
import type { Sale, SalePayload } from '@/types/sale'

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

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

const subtotalCents = computed(() =>
  selected.value.reduce(
    (sum, row) =>
      sum +
      Math.round(Number(row.product.selling_price) * 100) *
        row.quantity,
    0,
  ),
)

const discountCents = computed(() =>
  Math.round((Number(discount.value) || 0) * 100),
)

const totalCents = computed(() =>
  Math.max(0, subtotalCents.value - discountCents.value),
)

const formValid = computed(() =>
  selected.value.length > 0 &&
  selected.value.every(
    row =>
      Number.isInteger(row.quantity) &&
      row.quantity > 0 &&
      row.quantity <= row.product.stock,
  ) &&
  Number.isFinite(Number(discount.value)) &&
  discountCents.value >= 0 &&
  discountCents.value <= subtotalCents.value &&
  notes.value.length <= 1000,
)

function money(value: string | number) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 2,
  }).format(Number(value) || 0)
}

function formatDate(value: string) {
  const date = new Date(value)

  return Number.isNaN(date.getTime())
    ? 'Unavailable'
    : new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
      }).format(date)
}

function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data
    const errors = data?.errors as Record<string, string[]> | undefined
    const first = errors ? Object.values(errors).flat()[0] : undefined

    if (error.response?.status === 401) return ''
    if (error.response?.status === 422) {
      return first || 'Please review the sale details and try again.'
    }

    return fallback
  }

  return 'An unexpected error occurred. Please try again.'
}

async function fetchSales(page = 1) {
  const version = ++fetchVersion

  isLoading.value = true
  errorMessage.value = ''

  try {
    const result = await getSales({
      page,
      per_page: 15,
      ...(search.value.trim()
        ? { search: search.value.trim() }
        : {}),
    })

    if (version !== fetchVersion) return

    sales.value = result.data.data
    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalSales.value = result.data.total
  } catch (error) {
    if (version !== fetchVersion) return

    errorMessage.value = errorText(
      error,
      'Unable to load sales. Please try again.',
    )

    sales.value = []
    totalSales.value = 0
  } finally {
    if (version === fetchVersion) {
      isLoading.value = false
    }
  }
}

function clearSearch() {
  search.value = ''
  void fetchSales(1)
}

async function openCreate() {
  createOpen.value = true
  selected.value = []
  productChoice.value = ''
  discount.value = '0'
  notes.value = ''
  createError.value = ''

  productsLoading.value = true

  try {
    const response = await getProducts({
      is_active: 1,
      per_page: 100,
    })

    products.value = response.data.data.filter(
      product => product.stock > 0,
    )
  } catch (error) {
    createError.value = errorText(
      error,
      'Unable to load products. Please try again.',
    )
  } finally {
    productsLoading.value = false
  }
}

function addProduct() {
  const product = products.value.find(
    item => item.id === Number(productChoice.value),
  )

  if (
    !product ||
    selected.value.some(row => row.product.id === product.id)
  ) return

  selected.value.push({
    product,
    quantity: 1,
  })

  productChoice.value = ''
}

function removeProduct(id: number) {
  selected.value = selected.value.filter(
    row => row.product.id !== id,
  )
}

async function submitSale() {
  if (isConfirming.value || isSaving.value) return

  createError.value = ''

  if (!formValid.value) {
    createError.value =
      'Please review the selected products, quantities, discount, and notes.'
    return
  }

  const payload: SalePayload = {
    items: selected.value.map(row => ({
      product_id: row.product.id,
      quantity: row.quantity,
    })),
    discount: discount.value || '0',
    ...(notes.value.trim()
      ? { notes: notes.value.trim() }
      : {}),
  }

  isConfirming.value = true

  let confirmed = false

  try {
    const selectedSummary = selected.value.map(row =>
      `${row.product.name} (${row.product.sku}) × ${row.quantity} — ${money(
        Math.round(Number(row.product.selling_price) * 100) *
          row.quantity /
          100,
      )}`,
    )

    confirmed = await confirm({
      title: 'Record this sale?',
      description:
        'Confirming records the sale and deducts stock for the selected products.',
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

    notify.success(
      'Sale recorded successfully. Stock levels have been updated.',
    )

    await fetchSales(1)
  } catch (error) {
    if (
      axios.isAxiosError(error) &&
      error.response?.status === 401
    ) return

    if (
      axios.isAxiosError(error) &&
      error.response?.status === 422
    ) {
      createError.value = errorText(
        error,
        'Unable to create this sale. Please try again.',
      )
    } else {
      notify.error('Unable to create this sale. Please try again.')
    }
  } finally {
    isSaving.value = false
  }
}

async function openDetails(id: number) {
  const version = ++detailVersion

  detailOpen.value = true
  detail.value = null
  detailError.value = ''
  detailLoading.value = true

  try {
    const result = await getSale(id)

    if (version === detailVersion) {
      detail.value = result
    }
  } catch (error) {
    if (version === detailVersion) {
      detailError.value = errorText(
        error,
        'Unable to load sale details. Please try again.',
      )
    }
  } finally {
    if (version === detailVersion) {
      detailLoading.value = false
    }
  }
}

onMounted(() => {
  void fetchSales()
})
</script>

<template>
  <div class="space-y-6 pb-6">
    <!-- Page Header -->
    <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <div class="flex items-center gap-2">
          <span class="flex size-9 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
            <ShoppingCart class="size-[18px]" />
          </span>

          <div>
            <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
              Sales
            </h2>
            <p class="mt-0.5 text-sm text-slate-500">
              Manage transactions and monitor your sales activity.
            </p>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap gap-2">
        <Button
          class="h-10 gap-2 bg-[#2457B8] px-4 shadow-sm shadow-blue-900/10 hover:bg-[#1D489A]"
          @click="openCreate"
        >
          <Plus class="size-4" />
          New Sale
        </Button>

        <Button
          variant="outline"
          class="h-10 gap-2 border-slate-200 bg-white px-4"
          :disabled="isLoading"
          @click="fetchSales(currentPage)"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
          Refresh
        </Button>
      </div>
    </header>

    <!-- Search -->
    <Card class="overflow-hidden rounded-2xl border-slate-200/80 shadow-sm shadow-slate-900/[0.02]">
      <CardContent class="p-4 sm:p-5">
        <form
          class="flex flex-col gap-3 sm:flex-row"
          @submit.prevent="fetchSales(1)"
        >
          <div class="relative flex-1">
            <Search class="absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />

            <Input
              v-model="search"
              class="h-11 rounded-xl border-slate-200 bg-slate-50/70 pl-10 pr-10 transition-colors focus-visible:bg-white"
              placeholder="Search by invoice number..."
              aria-label="Search invoice number"
            />

            <button
              v-if="search"
              type="button"
              aria-label="Clear search"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 transition-colors hover:text-slate-700"
              @click="clearSearch"
            >
              <X class="size-4" />
            </button>
          </div>

          <div class="flex gap-2">
            <Button
              type="submit"
              variant="outline"
              class="h-11 rounded-xl border-slate-200 px-5"
              :disabled="isLoading"
            >
              Search
            </Button>

            <Button
              v-if="search"
              type="button"
              variant="ghost"
              class="h-11 rounded-xl text-slate-500"
              @click="clearSearch"
            >
              Clear
            </Button>
          </div>
        </form>

        <div class="mt-3 flex items-center gap-2 text-xs text-slate-400">
          <ReceiptText class="size-3.5" />
          <span>
            {{ totalSales.toLocaleString('en-US') }}
            {{ totalSales === 1 ? 'transaction' : 'transactions' }} found
          </span>
        </div>
      </CardContent>
    </Card>

    <!-- Error -->
    <Alert v-if="errorMessage" variant="destructive" class="rounded-xl">
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to load sales</AlertTitle>
      <AlertDescription class="flex flex-wrap items-center justify-between gap-3">
        {{ errorMessage }}
        <Button
          type="button"
          variant="outline"
          size="sm"
          @click="fetchSales(currentPage)"
        >
          Try again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading -->
    <section
      v-else-if="isLoading"
      class="grid gap-3"
      aria-label="Loading sales"
      aria-busy="true"
    >
      <div
        v-for="n in 4"
        :key="n"
        class="animate-pulse rounded-2xl border border-slate-200 bg-white p-5"
      >
        <div class="flex items-center justify-between">
          <div class="h-4 w-36 rounded bg-slate-100" />
          <div class="h-5 w-20 rounded-full bg-slate-100" />
        </div>
        <div class="mt-4 h-3 w-48 rounded bg-slate-100" />
        <div class="mt-5 h-8 w-32 rounded bg-slate-100" />
      </div>
    </section>

    <!-- Empty -->
    <section
      v-else-if="sales.length === 0"
      class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center"
    >
      <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-slate-50 text-slate-400">
        <ShoppingCart class="size-6" />
      </div>

      <h3 class="mt-4 font-semibold text-[#172B67]">
        No sales found
      </h3>

      <p class="mx-auto mt-1 max-w-sm text-sm leading-6 text-slate-500">
        {{
          search
            ? 'Try another invoice number or clear your search.'
            : 'Your sales transactions will appear here once a sale has been recorded.'
        }}
      </p>

      <Button
        v-if="search"
        variant="outline"
        size="sm"
        class="mt-4 rounded-lg"
        @click="clearSearch"
      >
        Clear search
      </Button>
    </section>

    <!-- Sales List -->
    <template v-else>
      <section class="space-y-3">
        <article
          v-for="sale in sales"
          :key="sale.id"
          class="group rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-900/[0.02] transition-all duration-200 hover:border-blue-200 hover:shadow-md hover:shadow-blue-900/[0.04] sm:p-5"
        >
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex min-w-0 items-start gap-3">
              <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#EDF3FF] text-[#2457B8] transition-colors group-hover:bg-[#E3EDFF]">
                <ReceiptText class="size-5" />
              </div>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <h3 class="truncate font-semibold text-[#172B67]">
                    {{ sale.invoice_number }}
                  </h3>

                  <Badge
                    variant="outline"
                    class="rounded-full border-blue-100 bg-blue-50/70 text-[11px] font-medium text-[#2457B8]"
                  >
                    {{ sale.items_count ?? '—' }}
                    {{ sale.items_count === 1 ? 'item' : 'items' }}
                  </Badge>
                </div>

                <p class="mt-1.5 flex items-center gap-1.5 text-xs text-slate-500">
                  <CalendarDays class="size-3.5" />
                  {{ formatDate(sale.sold_at) }}
                </p>
              </div>
            </div>

            <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3 sm:justify-end sm:border-0 sm:pt-0">
              <div class="sm:text-right">
                <p class="text-xs font-medium text-slate-400">
                  Transaction total
                </p>
                <p class="mt-0.5 text-lg font-bold tracking-tight text-[#172B67]">
                  {{ money(sale.total) }}
                </p>
              </div>

              <Button
                variant="outline"
                size="sm"
                class="h-9 shrink-0 gap-2 rounded-lg border-slate-200 px-3 text-slate-600 transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                @click="openDetails(sale.id)"
              >
                <Eye class="size-4" />
                Details
              </Button>
            </div>
          </div>
        </article>
      </section>

      <!-- Pagination -->
      <footer class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">
          Showing page
          <span class="font-semibold text-slate-700">{{ currentPage }}</span>
          of
          <span class="font-semibold text-slate-700">{{ lastPage }}</span>
          <span class="mx-1 text-slate-300">·</span>
          {{ totalSales.toLocaleString('en-US') }} transactions
        </p>

        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            class="h-9 gap-1.5 rounded-lg border-slate-200"
            :disabled="currentPage <= 1 || isLoading"
            @click="fetchSales(currentPage - 1)"
          >
            <ChevronLeft class="size-4" />
            Previous
          </Button>

          <Button
            variant="outline"
            size="sm"
            class="h-9 gap-1.5 rounded-lg border-slate-200"
            :disabled="currentPage >= lastPage || isLoading"
            @click="fetchSales(currentPage + 1)"
          >
            Next
            <ChevronRight class="size-4" />
          </Button>
        </div>
      </footer>
    </template>

    <!-- Create Sale Dialog -->
    <Dialog
      :open="createOpen"
      @update:open="!isSaving && !isConfirming && (createOpen = $event)"
    >
      <DialogContent class="flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-2xl p-0 sm:max-w-2xl">
        <DialogHeader class="shrink-0 border-b border-slate-100 px-5 py-5 sm:px-6">
          <div class="flex items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
              <ShoppingCart class="size-5" />
            </div>

            <div class="min-w-0">
              <DialogTitle class="text-lg font-bold text-[#172B67]">
                New Sale
              </DialogTitle>
              <DialogDescription class="mt-1 text-xs leading-5">
                Select products and quantities to create a transaction.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-5 sm:px-6">
          <Alert v-if="createError" variant="destructive" class="rounded-xl">
            <AlertCircle class="size-4" />
            <AlertTitle>Sale could not be completed</AlertTitle>
            <AlertDescription>{{ createError }}</AlertDescription>
          </Alert>

          <!-- Product Selector -->
          <section class="space-y-2">
            <div class="flex items-center justify-between">
              <label
                for="sale-product"
                class="text-sm font-semibold text-slate-700"
              >
                Add product
              </label>

              <span class="text-xs text-slate-400">
                {{ products.length }} available
              </span>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
              <select
                id="sale-product"
                v-model="productChoice"
                class="h-11 min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-sm text-slate-700 outline-none transition-colors focus:border-[#2457B8] focus:bg-white focus:ring-2 focus:ring-blue-100"
                :disabled="productsLoading || products.length === 0"
              >
                <option value="">
                  {{
                    productsLoading
                      ? 'Loading products...'
                      : products.length
                        ? 'Choose a product'
                        : 'No products in stock'
                  }}
                </option>

                <option
                  v-for="product in products"
                  :key="product.id"
                  :value="String(product.id)"
                >
                  {{ product.name }} · {{ product.stock }}
                  {{ product.unit }} available ·
                  {{ money(product.selling_price) }}
                </option>
              </select>

              <Button
                type="button"
                variant="outline"
                class="h-11 shrink-0 gap-2 rounded-xl border-blue-200 px-5 text-[#2457B8] hover:bg-blue-50"
                :disabled="!productChoice"
                @click="addProduct"
              >
                <Plus class="size-4" />
                Add product
              </Button>
            </div>
          </section>

          <!-- Selected Products -->
          <section class="space-y-3">
            <div class="flex items-center justify-between">
              <h3 class="text-sm font-semibold text-slate-700">
                Selected products
              </h3>

              <Badge
                variant="outline"
                class="rounded-full border-slate-200 bg-slate-50 text-slate-600"
              >
                {{ selected.length }} selected
              </Badge>
            </div>

            <div
              v-if="selected.length"
              class="space-y-2"
            >
              <div
                v-for="row in selected"
                :key="row.product.id"
                class="rounded-xl border border-slate-200 bg-white p-3.5 transition-colors hover:border-blue-100"
              >
                <div class="flex items-start gap-3">
                  <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500">
                    <Package class="size-4" />
                  </div>

                  <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-[#172B67]">
                      {{ row.product.name }}
                    </p>

                    <p class="mt-0.5 text-xs text-slate-500">
                      {{ row.product.sku }}
                    </p>

                    <p class="mt-2 text-xs text-slate-500">
                      {{ money(row.product.selling_price) }} each
                      <span class="mx-1 text-slate-300">·</span>
                      {{ row.product.stock }} in stock
                    </p>
                  </div>

                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8 shrink-0 rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                    :aria-label="`Remove ${row.product.name}`"
                    @click="removeProduct(row.product.id)"
                  >
                    <Trash2 class="size-4" />
                  </Button>
                </div>

                <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                  <div>
                    <p class="text-[11px] text-slate-400">Item subtotal</p>
                    <p class="mt-0.5 text-sm font-semibold text-slate-700">
                      {{ money(Number(row.product.selling_price) * row.quantity) }}
                    </p>
                  </div>

                  <div class="flex items-center gap-2">
                    <label
                      :for="`sale-quantity-${row.product.id}`"
                      class="text-xs font-medium text-slate-500"
                    >
                      Qty
                    </label>

                    <Input
                      :id="`sale-quantity-${row.product.id}`"
                      v-model.number="row.quantity"
                      type="number"
                      min="1"
                      :max="row.product.stock"
                      :aria-label="`Quantity for ${row.product.name}`"
                      class="h-9 w-[76px] rounded-lg text-center"
                    />
                  </div>
                </div>
              </div>
            </div>

            <div
              v-else
              class="rounded-xl border border-dashed border-slate-200 bg-slate-50/60 px-4 py-8 text-center"
            >
              <Package class="mx-auto size-7 text-slate-300" />
              <p class="mt-2 text-sm font-medium text-slate-600">
                No products selected
              </p>
              <p class="mt-1 text-xs text-slate-400">
                Choose a product above to get started.
              </p>
            </div>
          </section>

          <!-- Discount and Notes -->
          <section class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-1.5">
              <label
                for="sale-discount"
                class="flex items-center gap-1.5 text-sm font-semibold text-slate-700"
              >
                <Tag class="size-3.5 text-slate-400" />
                Discount (IDR)
              </label>

              <Input
                id="sale-discount"
                v-model="discount"
                type="number"
                min="0"
                step="0.01"
                :max="subtotalCents / 100"
                class="h-11 rounded-xl"
              />

              <p class="text-[11px] text-slate-400">
                Cannot exceed the subtotal.
              </p>
            </div>

            <div class="space-y-1.5">
              <label
                for="sale-notes"
                class="flex items-center gap-1.5 text-sm font-semibold text-slate-700"
              >
                <FileText class="size-3.5 text-slate-400" />
                Notes
                <span class="font-normal text-slate-400">(optional)</span>
              </label>

              <Input
                id="sale-notes"
                v-model="notes"
                maxlength="1000"
                placeholder="Add a note..."
                class="h-11 rounded-xl"
              />

              <p class="text-[11px] text-slate-400">
                {{ notes.length }}/1000 characters
              </p>
            </div>
          </section>

          <!-- Summary -->
          <section class="overflow-hidden rounded-xl border border-blue-100 bg-[#F5F8FF]">
            <div class="flex items-center gap-2 border-b border-blue-100/80 px-4 py-3">
              <ReceiptText class="size-4 text-[#2457B8]" />
              <h3 class="text-sm font-semibold text-[#172B67]">
                Order summary
              </h3>
            </div>

            <div class="space-y-2.5 px-4 py-4 text-sm">
              <div class="flex justify-between text-slate-600">
                <span>Subtotal</span>
                <span class="font-medium text-slate-700">
                  {{ money(subtotalCents / 100) }}
                </span>
              </div>

              <div class="flex justify-between text-slate-600">
                <span>Discount</span>
                <span class="font-medium text-slate-700">
                  −{{ money(discountCents / 100) }}
                </span>
              </div>

              <div class="my-2 border-t border-blue-100" />

              <div class="flex items-center justify-between gap-3">
                <span class="font-semibold text-[#172B67]">
                  Total
                </span>

                <span class="text-xl font-bold tracking-tight text-[#2457B8]">
                  {{ money(totalCents / 100) }}
                </span>
              </div>
            </div>
          </section>
        </div>

        <DialogFooter class="shrink-0 flex-col-reverse gap-2 border-t border-slate-100 bg-white px-5 py-4 sm:flex-row sm:px-6">
          <Button
            type="button"
            variant="outline"
            class="h-10 rounded-xl"
            :disabled="isSaving || isConfirming"
            @click="createOpen = false"
          >
            Cancel
          </Button>

          <Button
            type="button"
            class="h-10 gap-2 rounded-xl bg-[#2457B8] px-5 hover:bg-[#1D489A]"
            :disabled="!formValid || isSaving || productsLoading"
            :aria-busy="isSaving"
            @click="submitSale"
          >
            <LoaderCircle
              v-if="isSaving"
              class="size-4 animate-spin motion-reduce:animate-none"
            />
            <CheckCircle2 v-else class="size-4" />

            {{ isSaving ? 'Saving...' : 'Save Sale' }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Sale Details Dialog -->
    <Dialog v-model:open="detailOpen">
      <DialogContent class="flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-2xl p-0 sm:max-w-2xl">
        <DialogHeader class="shrink-0 border-b border-slate-100 px-5 py-5 sm:px-6">
          <div class="flex items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
              <ReceiptText class="size-5" />
            </div>

            <div>
              <DialogTitle class="text-lg font-bold text-[#172B67]">
                Sale Details
              </DialogTitle>
              <DialogDescription class="mt-1 text-xs">
                Transaction and product snapshot information.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6">
          <div
            v-if="detailLoading"
            class="flex flex-col items-center justify-center py-16 text-sm text-slate-500"
          >
            <LoaderCircle class="size-7 animate-spin text-[#2457B8]" />
            <p class="mt-3">Loading sale details...</p>
          </div>

          <Alert
            v-else-if="detailError"
            variant="destructive"
            class="rounded-xl"
          >
            <AlertCircle class="size-4" />
            <AlertTitle>Unable to load sale details</AlertTitle>
            <AlertDescription>{{ detailError }}</AlertDescription>
          </Alert>

          <div
            v-else-if="detail"
            class="space-y-5"
          >
            <!-- Transaction Information -->
            <section class="grid gap-3 sm:grid-cols-2">
              <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                <p class="text-xs text-slate-400">Invoice number</p>
                <p class="mt-1 break-all text-sm font-semibold text-[#172B67]">
                  {{ detail.invoice_number }}
                </p>
              </div>

              <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                <p class="text-xs text-slate-400">Transaction date</p>
                <p class="mt-1 text-sm font-medium text-slate-700">
                  {{ formatDate(detail.sold_at) }}
                </p>
              </div>

              <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                <p class="text-xs text-slate-400">Subtotal</p>
                <p class="mt-1 text-sm font-semibold text-slate-700">
                  {{ money(detail.subtotal) }}
                </p>
              </div>

              <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                <p class="text-xs text-slate-400">Discount</p>
                <p class="mt-1 text-sm font-semibold text-slate-700">
                  {{ money(detail.discount) }}
                </p>
              </div>
            </section>

            <!-- Product Table -->
            <section class="space-y-3">
              <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-[#172B67]">
                  Purchased products
                </h3>

                <Badge
                  variant="outline"
                  class="rounded-full border-slate-200 bg-slate-50 text-slate-600"
                >
                  {{ detail.items?.length ?? 0 }} items
                </Badge>
              </div>

              <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full min-w-[600px] text-left text-sm">
                  <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                      <th class="px-4 py-3">Product</th>
                      <th class="px-4 py-3">Qty</th>
                      <th class="px-4 py-3">Price</th>
                      <th class="px-4 py-3">Subtotal</th>
                      <th class="px-4 py-3">Discount</th>
                    </tr>
                  </thead>

                  <tbody>
                    <tr
                      v-for="item in detail.items || []"
                      :key="item.id"
                      class="border-t border-slate-100 transition-colors hover:bg-slate-50/70"
                    >
                      <td class="px-4 py-3">
                        <p class="font-medium text-[#172B67]">
                          {{ item.product_name }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-400">
                          {{ item.sku }}
                        </p>
                      </td>

                      <td class="px-4 py-3 text-slate-600">
                        {{ item.quantity }}
                      </td>

                      <td class="px-4 py-3 text-slate-600">
                        {{ money(item.selling_price) }}
                      </td>

                      <td class="px-4 py-3 font-medium text-slate-700">
                        {{ money(item.subtotal) }}
                      </td>

                      <td class="px-4 py-3 text-slate-600">
                        {{ money(item.discount_amount) }}
                      </td>
                    </tr>

                    <tr v-if="!detail.items?.length">
                      <td
                        colspan="5"
                        class="px-4 py-8 text-center text-sm text-slate-400"
                      >
                        No product details available.
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <!-- Financial Summary -->
            <section class="space-y-3 rounded-xl border border-blue-100 bg-[#F5F8FF] p-4">
              <div class="flex items-center justify-between">
                <span class="text-base font-semibold text-[#172B67]">
                  Total
                </span>
                <span class="text-xl font-bold text-[#2457B8]">
                  {{ money(detail.total) }}
                </span>
              </div>

              <template
                v-if="detail.total_cost !== undefined || detail.gross_profit !== undefined"
              >
                <div class="border-t border-blue-100" />

                <div
                  v-if="detail.total_cost !== undefined"
                  class="flex justify-between text-sm text-slate-600"
                >
                  <span>Total cost</span>
                  <span class="font-medium text-slate-700">
                    {{ money(detail.total_cost) }}
                  </span>
                </div>

                <div
                  v-if="detail.gross_profit !== undefined"
                  class="flex justify-between text-sm"
                >
                  <span class="text-slate-600">Gross profit</span>
                  <span class="font-semibold text-emerald-700">
                    {{ money(detail.gross_profit) }}
                  </span>
                </div>
              </template>
            </section>

            <!-- Notes -->
            <section
              v-if="detail.notes"
              class="rounded-xl border border-slate-200 p-4"
            >
              <div class="flex items-center gap-2">
                <FileText class="size-4 text-slate-400" />
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                  Notes
                </p>
              </div>

              <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-slate-700">
                {{ detail.notes }}
              </p>
            </section>
          </div>
        </div>

        <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-5 py-4 sm:px-6">
          <Button
            variant="outline"
            class="h-10 min-w-24 rounded-xl"
            @click="detailOpen = false"
          >
            Close
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
