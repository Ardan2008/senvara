<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  AlertTriangle,
  Boxes,
  ChevronLeft,
  ChevronRight,
  LoaderCircle,
  Package,
  RefreshCw,
  Search,
  X,
  CheckCircle2,
  Layers3,
  SlidersHorizontal,
} from 'lucide-vue-next'

import {
  getInventory,
  getInventorySummary,
  getLowStockProducts,
  getOutOfStockProducts,
} from '@/services/inventory'

import type {
  InventoryProduct,
  InventoryStatus,
  InventorySummary,
  InventoryView,
} from '@/types/inventory'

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

const activeTitle = computed(() => ({
  all: 'All Inventory',
  in_stock: 'In Stock',
  low_stock: 'Low Stock',
  out_of_stock: 'Out of Stock',
})[view.value])

const hasFilters = computed(() =>
  Boolean(search.value.trim() || view.value !== 'all')
)

const statusTabs = [
  { value: 'all', label: 'All Inventory', icon: Boxes },
  { value: 'in_stock', label: 'In Stock', icon: CheckCircle2 },
  { value: 'low_stock', label: 'Low Stock', icon: AlertTriangle },
  { value: 'out_of_stock', label: 'Out of Stock', icon: AlertCircle },
] as const

const summaryCards = computed(() => {
  if (!summary.value) return []

  return [
    {
      label: 'Total Products',
      value: summary.value.total_products,
      icon: Package,
      iconClass: 'bg-blue-50 text-[#2457B8]',
      description: 'Active products',
      view: null,
    },
    {
      label: 'Total Stock Units',
      value: summary.value.total_stock,
      icon: Layers3,
      iconClass: 'bg-cyan-50 text-cyan-600',
      description: 'Units available',
      view: null,
    },
    {
      label: 'In Stock',
      value: summary.value.in_stock,
      icon: CheckCircle2,
      iconClass: 'bg-green-50 text-green-600',
      description: 'Healthy stock levels',
      view: 'in_stock' as InventoryView,
    },
    {
      label: 'Low Stock',
      value: summary.value.low_stock,
      icon: AlertTriangle,
      iconClass: 'bg-amber-50 text-amber-600',
      description: 'Needs restocking',
      view: 'low_stock' as InventoryView,
    },
    {
      label: 'Out of Stock',
      value: summary.value.out_of_stock,
      icon: AlertCircle,
      iconClass: 'bg-red-50 text-red-600',
      description: 'No stock available',
      view: 'out_of_stock' as InventoryView,
    },
  ]
})

function formatCount(value: number) {
  return Number(value || 0).toLocaleString('en-US')
}

function getStatus(product: InventoryProduct): InventoryStatus {
  if (product.stock === 0) return 'out_of_stock'

  return product.stock <= product.minimum_stock
    ? 'low_stock'
    : 'in_stock'
}

function statusLabel(product: InventoryProduct) {
  const status = product.inventory_status || getStatus(product)

  return status === 'out_of_stock'
    ? 'Out of Stock'
    : status === 'low_stock'
      ? 'Low Stock'
      : 'In Stock'
}

function statusClass(product: InventoryProduct) {
  const status = product.inventory_status || getStatus(product)

  return status === 'out_of_stock'
    ? 'border-red-200 bg-red-50 text-red-700'
    : status === 'low_stock'
      ? 'border-amber-200 bg-amber-50 text-amber-700'
      : 'border-green-200 bg-green-50 text-green-700'
}

function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return ''
    return fallback
  }

  return 'An unexpected error occurred. Please try again.'
}

async function fetchSummary() {
  const version = ++summaryVersion

  summaryLoading.value = true
  summaryError.value = ''

  try {
    const result = await getInventorySummary()

    if (version === summaryVersion) {
      summary.value = result
    }
  } catch (error) {
    if (version === summaryVersion) {
      summaryError.value = errorText(
        error,
        'Unable to load inventory summary. Please try again.'
      )
    }
  } finally {
    if (version === summaryVersion) {
      summaryLoading.value = false
    }
  }
}

async function fetchInventory(page = 1) {
  const version = ++listVersion

  isLoading.value = true
  listError.value = ''

  try {
    const params = {
      page,
      per_page: 15,
    }

    let result

    if (view.value === 'low_stock' && !search.value.trim()) {
      result = await getLowStockProducts(params)
    } else if (view.value === 'out_of_stock' && !search.value.trim()) {
      result = await getOutOfStockProducts(params)
    } else {
      result = await getInventory({
        ...params,
        ...(search.value.trim()
          ? { search: search.value.trim() }
          : {}),
        ...(view.value !== 'all'
          ? { status: view.value }
          : {}),
      })
    }

    if (version !== listVersion) return

    products.value = result.data.data.map(product => ({
      ...product,
      inventory_status: product.inventory_status || getStatus(product),
    }))

    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalProducts.value = result.data.total
  } catch (error) {
    if (version !== listVersion) return

    listError.value = errorText(
      error,
      'Unable to load inventory. Please try again.'
    )

    products.value = []
    currentPage.value = 1
    lastPage.value = 1
    totalProducts.value = 0
  } finally {
    if (version === listVersion) {
      isLoading.value = false
    }
  }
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

onMounted(() => {
  fetchSummary()
  fetchInventory()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div class="flex items-center gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
          <Boxes class="size-5" />
        </div>

        <div>
          <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
            Inventory
          </h2>
          <p class="mt-0.5 text-sm text-slate-500">
            Monitor stock levels across your active products.
          </p>
        </div>
      </div>

      <Button
        variant="outline"
        class="h-10 gap-2 border-slate-200 bg-white shadow-sm"
        :disabled="isLoading || summaryLoading"
        @click="refresh"
      >
        <RefreshCw
          class="size-4"
          :class="{ 'animate-spin': isLoading || summaryLoading }"
        />
        Refresh
      </Button>
    </div>

    <!-- Summary Error -->
    <Alert
      v-if="summaryError"
      variant="destructive"
      class="border-red-200 bg-red-50"
    >
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to load inventory overview</AlertTitle>
      <AlertDescription>{{ summaryError }}</AlertDescription>
    </Alert>

    <!-- Summary Loading -->
    <div
      v-if="summaryLoading && !summary"
      class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
    >
      <Card
        v-for="item in 5"
        :key="item"
        class="rounded-xl border-slate-200"
      >
        <CardContent class="flex h-28 items-center justify-center text-sm text-slate-500">
          <LoaderCircle class="mr-2 size-4 animate-spin text-[#2457B8]" />
          Loading summary
        </CardContent>
      </Card>
    </div>

    <!-- Summary Cards -->
    <div
      v-else-if="summary"
      class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
    >
      <Card
        v-for="item in summaryCards"
        :key="item.label"
        :class="[
          'overflow-hidden rounded-xl border-slate-200/80 shadow-sm transition-all duration-200',
          item.view
            ? 'cursor-pointer hover:-translate-y-0.5 hover:border-blue-200 hover:shadow-md'
            : '',
          view === item.view && item.view
            ? 'border-blue-200 bg-blue-50/30 ring-1 ring-blue-100'
            : '',
        ]"
        @click="item.view && setView(item.view)"
      >
        <CardContent class="p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-xs font-medium text-slate-500">
                {{ item.label }}
              </p>

              <p class="mt-2 text-2xl font-bold tracking-tight text-[#172B67]">
                {{ formatCount(item.value) }}
              </p>

              <p class="mt-1 text-[11px] text-slate-400">
                {{ item.description }}
              </p>
            </div>

            <div
              class="flex size-10 shrink-0 items-center justify-center rounded-xl"
              :class="item.iconClass"
            >
              <component :is="item.icon" class="size-5" />
            </div>
          </div>

          <div
            v-if="item.view"
            class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2"
          >
            <span class="text-[11px] font-medium text-slate-400">
              View products
            </span>

            <ChevronRight class="size-3.5 text-slate-400" />
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Filters -->
    <Card class="overflow-hidden rounded-xl border-slate-200/80 shadow-sm">
      <CardContent class="space-y-4 p-4 sm:p-5">
        <div class="flex items-center gap-2">
          <div class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
            <SlidersHorizontal class="size-4" />
          </div>

          <div>
            <h3 class="text-sm font-semibold text-slate-800">
              Inventory Overview
            </h3>
            <p class="text-xs text-slate-500">
              Filter products by stock status or search by name and SKU.
            </p>
          </div>
        </div>

        <!-- Status Tabs -->
        <div
          class="flex flex-wrap gap-2"
          role="group"
          aria-label="Inventory status filter"
        >
          <Button
            v-for="tab in statusTabs"
            :key="tab.value"
            size="sm"
            :variant="view === tab.value ? 'default' : 'outline'"
            :aria-pressed="view === tab.value"
            :class="[
              'h-9 gap-2',
              view === tab.value
                ? 'bg-[#2457B8] text-white shadow-sm hover:bg-[#1D489A]'
                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
            ]"
            @click="setView(tab.value)"
          >
            <component :is="tab.icon" class="size-3.5" />
            {{ tab.label }}
          </Button>
        </div>

        <div class="h-px bg-slate-100" />

        <!-- Search -->
        <form
          class="flex flex-col gap-2 sm:flex-row"
          @submit.prevent="fetchInventory(1)"
        >
          <div class="relative flex-1">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />

            <Input
              v-model="search"
              class="h-10 border-slate-200 bg-white pl-9 focus-visible:ring-[#2457B8]/20"
              placeholder="Search product name or SKU..."
              aria-label="Search product name or SKU"
            />
          </div>

          <Button
            type="submit"
            variant="outline"
            class="h-10 gap-2 border-slate-200"
            :disabled="isLoading"
          >
            <Search class="size-4" />
            Search
          </Button>

          <Button
            v-if="hasFilters"
            type="button"
            variant="ghost"
            class="h-10 gap-2 text-slate-500 hover:text-red-600"
            @click="clearFilters"
          >
            <X class="size-4" />
            Clear Filters
          </Button>
        </form>
      </CardContent>
    </Card>

    <!-- List Header -->
    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
      <div>
        <h3 class="font-semibold text-[#172B67]">
          {{ activeTitle }}
        </h3>
        <p class="mt-0.5 text-xs text-slate-400">
          Inventory records and stock availability.
        </p>
      </div>

      <Badge
        variant="outline"
        class="w-fit border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-600"
      >
        {{ totalProducts.toLocaleString('en-US') }} products
      </Badge>
    </div>

    <!-- List Error -->
    <Alert
      v-if="listError"
      variant="destructive"
      class="border-red-200 bg-red-50"
    >
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to load inventory</AlertTitle>
      <AlertDescription>{{ listError }}</AlertDescription>
    </Alert>

    <!-- Loading -->
    <div
      v-else-if="isLoading"
      class="flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white py-20 text-sm text-slate-500"
    >
      <LoaderCircle class="mr-2 size-5 animate-spin text-[#2457B8]" />
      Loading inventory...
    </div>

    <!-- Empty State -->
    <div
      v-else-if="products.length === 0"
      class="rounded-xl border border-dashed border-slate-200 bg-white px-6 py-20 text-center"
    >
      <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
        <Boxes class="size-7" />
      </div>

      <h3 class="mt-4 font-semibold text-[#172B67]">
        No products found
      </h3>

      <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">
        {{
          search
            ? 'Try another search or clear your filters.'
            : view === 'low_stock'
              ? 'There are no low-stock products.'
              : view === 'out_of_stock'
                ? 'There are no out-of-stock products.'
                : view === 'in_stock'
                  ? 'There are no products currently in stock.'
                  : 'Active product inventory will appear here.'
        }}
      </p>

      <Button
        v-if="hasFilters"
        variant="outline"
        size="sm"
        class="mt-4 gap-2"
        @click="clearFilters"
      >
        <X class="size-3.5" />
        Clear Filters
      </Button>
    </div>

    <!-- Product List -->
    <template v-else>
      <div class="space-y-3">
        <Card
          v-for="product in products"
          :key="product.id"
          class="group overflow-hidden rounded-xl border-slate-200/80 shadow-sm transition-all duration-200 hover:border-blue-200 hover:shadow-md"
        >
          <CardContent class="grid gap-4 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:p-5">
            <!-- Product Information -->
            <div class="flex min-w-0 items-start gap-3">
              <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-500 transition-colors group-hover:bg-blue-50 group-hover:text-[#2457B8]">
                <Package class="size-5" />
              </div>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <p class="truncate font-semibold text-[#172B67]">
                    {{ product.name }}
                  </p>

                  <Badge
                    variant="outline"
                    :class="[
                      'font-medium',
                      statusClass(product),
                    ]"
                  >
                    {{ statusLabel(product) }}
                  </Badge>
                </div>

                <p class="mt-1 text-sm text-slate-500">
                  SKU:
                  <span class="font-medium text-slate-600">
                    {{ product.sku }}
                  </span>

                  <span v-if="product.category">
                    <span class="mx-1 text-slate-300">·</span>
                    {{ product.category.name }}
                  </span>
                </p>
              </div>
            </div>

            <!-- Stock Information -->
            <div class="grid grid-cols-3 gap-3 border-t border-slate-100 pt-3 sm:min-w-[340px] sm:border-0 sm:pt-0">
              <div>
                <p class="text-[11px] font-medium text-slate-400">
                  Current Stock
                </p>

                <p
                  class="mt-1 text-sm font-bold tabular-nums"
                  :class="
                    product.inventory_status === 'out_of_stock'
                      ? 'text-red-600'
                      : product.inventory_status === 'low_stock'
                        ? 'text-amber-600'
                        : 'text-[#172B67]'
                  "
                >
                  {{ product.stock.toLocaleString('en-US') }}

                  <span class="text-xs font-normal text-slate-400">
                    {{ product.unit }}
                  </span>
                </p>
              </div>

              <div>
                <p class="text-[11px] font-medium text-slate-400">
                  Minimum Stock
                </p>

                <p class="mt-1 text-sm font-semibold tabular-nums text-slate-700">
                  {{ product.minimum_stock.toLocaleString('en-US') }}

                  <span class="text-xs font-normal text-slate-400">
                    {{ product.unit }}
                  </span>
                </p>
              </div>

              <div class="min-w-0">
                <p class="text-[11px] font-medium text-slate-400">
                  Category
                </p>

                <p class="mt-1 truncate text-sm font-medium text-slate-700">
                  {{ product.category?.name || 'Uncategorized' }}
                </p>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Pagination -->
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">
          Page
          <span class="font-semibold text-slate-700">{{ currentPage }}</span>
          of
          <span class="font-semibold text-slate-700">{{ lastPage }}</span>

          <span class="mx-1 text-slate-300">·</span>

          {{ totalProducts.toLocaleString('en-US') }} products
        </p>

        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            class="gap-1.5 border-slate-200"
            :disabled="currentPage <= 1 || isLoading"
            @click="fetchInventory(currentPage - 1)"
          >
            <ChevronLeft class="size-4" />
            Previous
          </Button>

          <Button
            variant="outline"
            size="sm"
            class="gap-1.5 border-slate-200"
            :disabled="currentPage >= lastPage || isLoading"
            @click="fetchInventory(currentPage + 1)"
          >
            Next
            <ChevronRight class="size-4" />
          </Button>
        </div>
      </div>
    </template>

    <!-- Footer Note -->
    <div class="flex items-start gap-2 rounded-lg border border-slate-200/70 bg-slate-50/70 px-3.5 py-3">
      <AlertCircle class="mt-0.5 size-4 shrink-0 text-slate-400" />

      <p class="text-xs leading-relaxed text-slate-500">
        Inventory includes active products. Stock adjustments are not available through the current inventory API.
      </p>
    </div>
  </div>
</template>
