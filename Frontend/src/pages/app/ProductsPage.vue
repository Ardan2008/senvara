
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  Boxes,
  ChevronLeft,
  ChevronRight,
  Eye,
  LoaderCircle,
  Package,
  Pencil,
  Plus,
  RefreshCw,
  Search,
  Tag,
  Trash2,
  X,
} from 'lucide-vue-next'

import {
  deleteProduct,
  getProducts,
} from '@/services/products'

import type { Product, ProductFilters } from '@/types/product'

import ProductFormDialog from '@/components/features/products/ProductFormDialog.vue'
import ProductDetailsDialog from '@/components/features/products/ProductDetailDialog.vue'

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'

type StatusFilter = 'all' | 'active' | 'inactive'

const products = ref<Product[]>([])
const { confirm } = useConfirm()
const notify = useNotification()

const searchQuery = ref('')
const selectedStatus = ref<StatusFilter>('all')

const isCreateDialogOpen = ref(false)
const isEditDialogOpen = ref(false)
const isDetailsDialogOpen = ref(false)

const selectedProductId = ref<number | null>(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalProducts = ref(0)
const perPage = 15

const isLoading = ref(false)
const isDeleting = ref(false)
const pendingDeleteId = ref<number | null>(null)

const errorMessage = ref('')
let fetchVersion = 0

const statusOptions: { label: string; value: StatusFilter }[] = [
  { label: 'All', value: 'all' },
  { label: 'Active', value: 'active' },
  { label: 'Inactive', value: 'inactive' },
]

const paginationStart = computed(() => {
  if (totalProducts.value === 0) return 0
  return (currentPage.value - 1) * perPage + 1
})

const paginationEnd = computed(() => {
  return Math.min(currentPage.value * perPage, totalProducts.value)
})

function formatCurrency(value: string | number): string {
  const amount = Number(value)

  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number.isFinite(amount) ? amount : 0)
}

function getStockStatus(product: Product) {
  if (product.stock === 0) {
    return {
      label: 'Out of Stock',
      class: 'border-red-200 bg-red-50 text-red-700',
      dot: 'bg-red-500',
    }
  }

  if (product.stock <= product.minimum_stock) {
    return {
      label: 'Low Stock',
      class: 'border-amber-200 bg-amber-50 text-amber-700',
      dot: 'bg-amber-500',
    }
  }

  return {
    label: 'In Stock',
    class: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    dot: 'bg-emerald-500',
  }
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return ''
    return 'Unable to load products. Please try again.'
  }

  return 'An unexpected error occurred. Please try again.'
}

async function fetchProducts(page = 1): Promise<void> {
  const requestVersion = ++fetchVersion

  isLoading.value = true
  errorMessage.value = ''

  const filters: ProductFilters = {
    page,
    per_page: perPage,
  }

  const search = searchQuery.value.trim()

  if (search) filters.search = search

  if (selectedStatus.value === 'active') {
    filters.is_active = 1
  } else if (selectedStatus.value === 'inactive') {
    filters.is_active = 0
  }

  try {
    const response = await getProducts(filters)

    if (requestVersion !== fetchVersion) return

    products.value = response.data.data
    currentPage.value = response.data.current_page
    lastPage.value = response.data.last_page
    totalProducts.value = response.data.total
  } catch (error) {
    if (requestVersion !== fetchVersion) return

    errorMessage.value = getErrorMessage(error)
    products.value = []
    totalProducts.value = 0
    currentPage.value = 1
    lastPage.value = 1
  } finally {
    if (requestVersion === fetchVersion) {
      isLoading.value = false
    }
  }
}

function handleSearch(): void {
  fetchProducts(1)
}

function handleStatusChange(status: StatusFilter): void {
  if (selectedStatus.value === status) return

  selectedStatus.value = status
  fetchProducts(1)
}

function clearFilters(): void {
  searchQuery.value = ''
  selectedStatus.value = 'all'
  fetchProducts(1)
}

function handlePageChange(page: number): void {
  if (page < 1 || page > lastPage.value || isLoading.value) return
  fetchProducts(page)
}

function refreshProducts(): void {
  fetchProducts(currentPage.value)
}

function handleProductCreated(): void {
  searchQuery.value = ''
  selectedStatus.value = 'all'
  fetchProducts(1)
}

function handleProductUpdated(): void {
  fetchProducts(currentPage.value)
}

function openProductDetails(productId: number): void {
  selectedProductId.value = productId
  isDetailsDialogOpen.value = true
}

function openEditDialog(product: Product): void {
  selectedProductId.value = product.id
  isEditDialogOpen.value = true
}

async function openDeleteDialog(product: Product): Promise<void> {
  if (pendingDeleteId.value !== null || isDeleting.value) return

  pendingDeleteId.value = product.id

  try {
    const confirmed = await confirm({
      title: 'Delete this product?',
      description:
        'This will remove the product from your workspace. This action cannot be undone.',
      confirmLabel: 'Delete product',
      cancelLabel: 'Cancel',
      variant: 'destructive',
      summary: [
        `Product: ${product.name}`,
        `SKU: ${product.sku}`,
        `Category: ${product.category?.name || 'Uncategorized'}`,
        `Selling price: ${formatCurrency(product.selling_price)}`,
        `Current stock: ${product.stock.toLocaleString('en-US')} ${product.unit}`,
      ].join('\n'),
    })

    if (!confirmed) return

    isDeleting.value = true

    await deleteProduct(product.id)

    notify.success('Product deleted successfully.')

    const nextPage =
      products.value.length === 1 && currentPage.value > 1
        ? currentPage.value - 1
        : currentPage.value

    await fetchProducts(nextPage)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) return

    if (axios.isAxiosError(error) && error.response?.status === 404) {
      notify.error(
        'This product could not be found. It may already have been deleted.',
      )
    } else {
      notify.error('Unable to delete this product. Please try again.')
    }
  } finally {
    isDeleting.value = false
    pendingDeleteId.value = null
  }
}

onMounted(() => {
  fetchProducts()
})
</script>

<template>
  <div class="space-y-6 pb-6">
    <!-- Header -->
    <section class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <div class="flex items-center gap-2">
          <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
            Products
          </h2>
          <Badge variant="secondary" class="rounded-md font-medium">
            {{ totalProducts.toLocaleString('en-US') }} items
          </Badge>
        </div>

        <p class="mt-1.5 text-sm text-slate-500">
          Manage your product catalog, pricing, and inventory.
        </p>
      </div>

      <div class="flex items-center gap-2">
        <Button
          variant="outline"
          size="icon"
          class="size-10 rounded-xl border-slate-200 bg-white text-slate-600 transition-all hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
          :disabled="isLoading"
          aria-label="Refresh products"
          @click="refreshProducts"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
        </Button>

        <Button
          class="h-10 gap-2 rounded-xl bg-[#2457B8] px-4 shadow-sm shadow-blue-900/10 transition-all hover:bg-[#1D489B] hover:shadow-md"
          @click="isCreateDialogOpen = true"
        >
          <Plus class="size-4" />
          Add Product
        </Button>
      </div>
    </section>

    <!-- Dialogs -->
    <ProductFormDialog
      v-model:open="isCreateDialogOpen"
      mode="create"
      @saved="handleProductCreated"
    />

    <ProductFormDialog
      v-model:open="isEditDialogOpen"
      mode="edit"
      :product-id="selectedProductId"
      @saved="handleProductUpdated"
    />

    <ProductDetailsDialog
      v-model:open="isDetailsDialogOpen"
      :product-id="selectedProductId"
    />

    <!-- Overview -->
    <Card class="overflow-hidden rounded-2xl border-slate-200/80 bg-white shadow-sm">
      <CardContent class="relative flex items-center justify-between gap-4 p-5 sm:p-6">
        <div class="pointer-events-none absolute -right-10 -top-16 size-44 rounded-full bg-blue-50/80 blur-3xl" />

        <div class="relative flex items-center gap-4">
          <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-[#F0F6FF] text-[#2457B8] ring-1 ring-blue-100/80">
            <Package class="size-6" />
          </div>

          <div>
            <p class="text-sm font-medium text-slate-500">
              Total Products
            </p>
            <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
              {{ totalProducts.toLocaleString('en-US') }}
            </p>
          </div>
        </div>

        <div class="relative hidden text-right sm:block">
          <p class="text-xs font-medium text-slate-400">
            Current inventory catalog
          </p>
          <p class="mt-1 text-sm font-semibold text-slate-600">
            Product Management
          </p>
        </div>
      </CardContent>
    </Card>

    <!-- Search and Filters -->
    <Card class="rounded-2xl border-slate-200/80 bg-white shadow-sm">
      <CardContent class="space-y-4 p-4 sm:p-5">
        <form
          class="flex flex-col gap-3 sm:flex-row"
          @submit.prevent="handleSearch"
        >
          <div class="group relative flex-1">
            <Search
              class="absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400 transition-colors group-focus-within:text-[#2457B8]"
            />

            <Input
              v-model="searchQuery"
              placeholder="Search product name or SKU..."
              aria-label="Search products"
              class="h-10 rounded-xl border-slate-200 bg-slate-50/70 pl-10 pr-10 transition-all placeholder:text-slate-400 focus-visible:border-blue-300 focus-visible:bg-white focus-visible:ring-2 focus-visible:ring-blue-100"
            />

            <button
              v-if="searchQuery"
              type="button"
              aria-label="Clear search"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 transition-colors hover:text-slate-700"
              @click="searchQuery = ''"
            >
              <X class="size-4" />
            </button>
          </div>

          <Button
            type="submit"
            class="h-10 gap-2 rounded-xl px-5"
            :disabled="isLoading"
          >
            <Search class="size-4" />
            Search
          </Button>
        </form>

        <div class="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex flex-wrap items-center gap-2">
            <span class="mr-1 text-xs font-semibold uppercase tracking-wider text-slate-400">
              Status
            </span>

            <div class="inline-flex rounded-xl bg-slate-100/80 p-1">
              <button
                v-for="status in statusOptions"
                :key="status.value"
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-all duration-200"
                :class="
                  selectedStatus === status.value
                    ? 'bg-white text-[#2457B8] shadow-sm ring-1 ring-slate-200/70'
                    : 'text-slate-500 hover:text-slate-800'
                "
                :aria-pressed="selectedStatus === status.value"
                @click="handleStatusChange(status.value)"
              >
                {{ status.label }}
              </button>
            </div>
          </div>

          <button
            v-if="searchQuery || selectedStatus !== 'all'"
            type="button"
            class="flex w-fit items-center gap-1.5 text-xs font-semibold text-[#2457B8] transition-colors hover:text-[#172B67]"
            @click="clearFilters"
          >
            <X class="size-3.5" />
            Clear filters
          </button>
        </div>
      </CardContent>
    </Card>

    <!-- Error -->
    <Alert
      v-if="errorMessage"
      variant="destructive"
      class="rounded-xl border-red-200 bg-red-50"
    >
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to Load Products</AlertTitle>
      <AlertDescription class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <span>{{ errorMessage }}</span>
        <Button
          size="sm"
          variant="outline"
          class="w-fit border-red-200 bg-white"
          @click="refreshProducts"
        >
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading -->
    <section
      v-if="isLoading"
      class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
    >
      <Card
        v-for="item in 6"
        :key="item"
        class="overflow-hidden rounded-2xl border-slate-200/80"
      >
        <CardContent class="space-y-5 p-5">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
              <div class="size-11 animate-pulse rounded-xl bg-slate-100" />
              <div class="space-y-2">
                <div class="h-3.5 w-28 animate-pulse rounded bg-slate-100" />
                <div class="h-3 w-20 animate-pulse rounded bg-slate-100" />
              </div>
            </div>
            <div class="h-5 w-14 animate-pulse rounded-full bg-slate-100" />
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div class="h-16 animate-pulse rounded-xl bg-slate-50" />
            <div class="h-16 animate-pulse rounded-xl bg-slate-50" />
          </div>

          <div class="h-14 animate-pulse rounded-xl bg-slate-50" />
          <div class="h-9 animate-pulse rounded-lg bg-slate-100" />
        </CardContent>
      </Card>
    </section>

    <!-- Empty -->
    <Card
      v-else-if="!errorMessage && products.length === 0"
      class="rounded-2xl border-dashed border-slate-300 bg-white shadow-none"
    >
      <CardContent class="flex flex-col items-center px-6 py-16 text-center">
        <div class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-[#F0F6FF] text-[#2457B8] ring-1 ring-blue-100">
          <Boxes class="size-8" />
        </div>

        <h3 class="text-lg font-bold text-[#172B67]">
          No Products Found
        </h3>

        <p class="mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
          No products match your search or selected filters. Try adjusting your filters.
        </p>

        <Button
          class="mt-5 rounded-xl"
          variant="outline"
          @click="clearFilters"
        >
          Clear Filters
        </Button>
      </CardContent>
    </Card>

    <!-- Product List -->
    <template v-else-if="!errorMessage">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-base font-bold text-[#172B67]">
            Product Catalog
          </h3>
          <p class="mt-1 text-xs text-slate-400">
            Your registered products and inventory details.
          </p>
        </div>

        <p class="text-xs font-medium text-slate-500">
          Showing {{ products.length }} of {{ totalProducts.toLocaleString('en-US') }} products
        </p>
      </div>

      <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Card
          v-for="product in products"
          :key="product.id"
          class="group relative overflow-hidden rounded-2xl border-slate-200/80 bg-white shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-blue-200 hover:shadow-[0_12px_32px_-16px_rgba(36,87,184,0.25)]"
        >
          <!-- Subtle hover accent -->
          <div class="absolute inset-x-0 top-0 h-0.5 origin-left scale-x-0 bg-gradient-to-r from-[#2457B8] to-[#16A6E0] transition-transform duration-300 group-hover:scale-x-100" />

          <CardHeader class="space-y-3 pb-3 pt-5">
            <div class="flex items-start justify-between gap-3">
              <div class="flex min-w-0 items-center gap-3">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-500 ring-1 ring-slate-100 transition-all duration-300 group-hover:bg-[#F0F6FF] group-hover:text-[#2457B8] group-hover:ring-blue-100">
                  <Package class="size-5" />
                </div>

                <div class="min-w-0">
                  <CardTitle class="truncate text-[15px] font-bold text-[#172B67]">
                    {{ product.name }}
                  </CardTitle>
                  <p class="mt-1 truncate text-xs text-slate-400">
                    SKU: {{ product.sku }}
                  </p>
                </div>
              </div>

              <Badge
                :variant="product.is_active ? 'default' : 'secondary'"
                class="shrink-0 rounded-md text-[10px] font-semibold"
              >
                {{ product.is_active ? 'Active' : 'Inactive' }}
              </Badge>
            </div>

            <div class="flex min-w-0 items-center gap-2 text-xs text-slate-500">
              <Tag class="size-3.5 shrink-0 text-slate-400" />
              <span class="truncate">
                {{ product.category?.name || 'Uncategorized' }}
              </span>
            </div>
          </CardHeader>

          <CardContent class="space-y-4">
            <!-- Pricing -->
            <div class="grid grid-cols-2 gap-2.5">
              <div class="rounded-xl border border-blue-100/80 bg-[#F6F9FF] p-3 transition-colors group-hover:bg-[#F1F6FF]">
                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                  Selling Price
                </p>
                <p class="mt-1.5 break-words text-sm font-bold text-[#2457B8]">
                  {{ formatCurrency(product.selling_price) }}
                </p>
              </div>

              <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-3">
                <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                  Cost Price
                </p>
                <p class="mt-1.5 break-words text-sm font-bold text-slate-700">
                  {{ formatCurrency(product.cost_price) }}
                </p>
              </div>
            </div>

            <!-- Stock -->
            <div class="rounded-xl border border-slate-100 p-3.5">
              <div class="flex items-center justify-between gap-2">
                <div>
                  <p class="text-xs font-medium text-slate-400">
                    Available Stock
                  </p>
                  <p class="mt-1 text-lg font-bold tracking-tight text-[#172B67]">
                    {{ product.stock.toLocaleString('en-US') }}
                    <span class="text-xs font-medium text-slate-400">
                      {{ product.unit }}
                    </span>
                  </p>
                </div>

                <Badge
                  variant="outline"
                  class="gap-1.5 rounded-lg px-2 py-1 text-[10px] font-semibold"
                  :class="getStockStatus(product).class"
                >
                  <span
                    class="size-1.5 rounded-full"
                    :class="getStockStatus(product).dot"
                  />
                  {{ getStockStatus(product).label }}
                </Badge>
              </div>

              <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2.5 text-[11px]">
                <span class="text-slate-400">Minimum stock</span>
                <span class="font-semibold text-slate-600">
                  {{ product.minimum_stock.toLocaleString('en-US') }}
                  {{ product.unit }}
                </span>
              </div>
            </div>

            <!-- Actions -->
            <div class="grid grid-cols-[1fr_1fr_auto] gap-2 border-t border-slate-100 pt-3">
              <Button
                variant="outline"
                size="sm"
                class="h-9 gap-1.5 rounded-lg border-slate-200 text-xs font-semibold text-slate-600 transition-all hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                @click="openProductDetails(product.id)"
              >
                <Eye class="size-3.5" />
                Details
              </Button>

              <Button
                variant="outline"
                size="sm"
                class="h-9 gap-1.5 rounded-lg border-slate-200 text-xs font-semibold text-slate-600 transition-all hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                @click="openEditDialog(product)"
              >
                <Pencil class="size-3.5" />
                Edit
              </Button>

              <Button
                type="button"
                variant="outline"
                size="icon"
                class="size-9 rounded-lg border-slate-200 text-slate-400 transition-all hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                :disabled="isDeleting"
                :aria-label="`Delete ${product.name}`"
                :aria-busy="isDeleting && pendingDeleteId === product.id"
                @click="openDeleteDialog(product)"
              >
                <LoaderCircle
                  v-if="isDeleting && pendingDeleteId === product.id"
                  class="size-4 animate-spin motion-reduce:animate-none"
                />
                <Trash2 v-else class="size-4" />
              </Button>
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- Pagination -->
      <section
        v-if="lastPage > 1"
        class="flex flex-col gap-4 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-xs text-slate-500">
          Showing
          <span class="font-semibold text-slate-700">
            {{ paginationStart }}–{{ paginationEnd }}
          </span>
          of
          <span class="font-semibold text-slate-700">
            {{ totalProducts.toLocaleString('en-US') }}
          </span>
          products
        </p>

        <div class="flex items-center gap-2">
          <Button
            variant="outline"
            size="sm"
            class="h-9 gap-1 rounded-lg border-slate-200"
            :disabled="currentPage <= 1 || isLoading"
            @click="handlePageChange(currentPage - 1)"
          >
            <ChevronLeft class="size-4" />
            Previous
          </Button>

          <span class="min-w-20 text-center text-xs font-semibold text-slate-600">
            {{ currentPage }} / {{ lastPage }}
          </span>

          <Button
            variant="outline"
            size="sm"
            class="h-9 gap-1 rounded-lg border-slate-200"
            :disabled="currentPage >= lastPage || isLoading"
            @click="handlePageChange(currentPage + 1)"
          >
            Next
            <ChevronRight class="size-4" />
          </Button>
        </div>
      </section>
    </template>
  </div>
</template>
