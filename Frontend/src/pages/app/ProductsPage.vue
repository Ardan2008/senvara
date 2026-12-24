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

import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

type StatusFilter = 'all' | 'active' | 'inactive'

const products = ref<Product[]>([])
const searchQuery = ref('')
const selectedStatus = ref<StatusFilter>('all')

const isCreateDialogOpen = ref(false)
const isEditDialogOpen = ref(false)
const isDetailsDialogOpen = ref(false)
const isDeleteDialogOpen = ref(false)

const selectedProductId = ref<number | null>(null)
const selectedProduct = ref<Product | null>(null)

const currentPage = ref(1)
const lastPage = ref(1)
const totalProducts = ref(0)
const perPage = 15

const isLoading = ref(false)
const isDeleting = ref(false)

const errorMessage = ref('')
const deleteErrorMessage = ref('')
let fetchVersion = 0

const deleteProductName = computed(
  () => selectedProduct.value?.name || 'this product',
)

function formatCurrency(value: string): string {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value))
}

function getStockStatus(product: Product): {
  label: string
  class: string
} {
  if (product.stock === 0) {
    return {
      label: 'Out of Stock',
      class: 'bg-red-50 text-red-700 border-red-200',
    }
  }

  if (product.stock <= product.minimum_stock) {
    return {
      label: 'Low Stock',
      class: 'bg-amber-50 text-amber-700 border-amber-200',
    }
  }

  return {
    label: 'In Stock',
    class: 'bg-green-50 text-green-700 border-green-200',
  }
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) {
      return 'Your session has expired. Please sign in again.'
    }

    return (
      error.response?.data?.message ||
      'Unable to load products. Please try again.'
    )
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

  if (search) {
    filters.search = search
  }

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
    if (requestVersion === fetchVersion) isLoading.value = false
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
  if (page < 1 || page > lastPage.value || isLoading.value) {
    return
  }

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

function openDeleteDialog(product: Product): void {
  selectedProduct.value = product
  deleteErrorMessage.value = ''
  isDeleteDialogOpen.value = true
}

async function handleProductDeleted(): Promise<void> {
  if (!selectedProduct.value || isDeleting.value) {
    return
  }

  isDeleting.value = true
  deleteErrorMessage.value = ''

  try {
    await deleteProduct(selectedProduct.value.id)

    isDeleteDialogOpen.value = false
    selectedProduct.value = null

    const nextPage =
      products.value.length === 1 && currentPage.value > 1
        ? currentPage.value - 1
        : currentPage.value

    await fetchProducts(nextPage)
  } catch (error) {
    if (axios.isAxiosError(error)) {
      if (error.response?.status === 401) {
        deleteErrorMessage.value =
          'Your session has expired. Please sign in again.'
      } else if (error.response?.status === 404) {
        deleteErrorMessage.value =
          'This product could not be found. It may have already been deleted.'
      } else {
        deleteErrorMessage.value =
          error.response?.data?.message ||
          'Unable to delete this product. Please try again.'
      }
    } else {
      deleteErrorMessage.value =
        'An unexpected error occurred. Please try again.'
    }
  } finally {
    isDeleting.value = false
  }
}

onMounted(() => {
  fetchProducts()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Introduction -->
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
          Products
        </h2>

        <p class="mt-1 text-sm text-slate-500">
          Manage your products, prices, and stock levels.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Button class="gap-2" @click="isCreateDialogOpen = true">
          <Plus class="size-4" />
          Add Product
        </Button>

        <Button
          variant="outline"
          class="gap-2"
          :disabled="isLoading"
          @click="refreshProducts"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
          Refresh
        </Button>
      </div>
    </div>

    <!-- Create Product Dialog -->
    <ProductFormDialog
      v-model:open="isCreateDialogOpen"
      mode="create"
      @saved="handleProductCreated"
    />

    <!-- Edit Product Dialog -->
    <ProductFormDialog
      v-model:open="isEditDialogOpen"
      mode="edit"
      :product-id="selectedProductId"
      @saved="handleProductUpdated"
    />

    <!-- Product Details Dialog -->
    <ProductDetailsDialog
      v-model:open="isDetailsDialogOpen"
      :product-id="selectedProductId"
    />

    <!-- Delete Confirmation Dialog -->
    <Dialog
      :open="isDeleteDialogOpen"
      @update:open="(value) => {
        if (!isDeleting) {
          isDeleteDialogOpen = value
          if (!value) deleteErrorMessage = ''
        }
      }"
    >
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle class="flex items-center gap-2 text-[#172B67]">
            <Trash2 class="size-5 text-red-600" />
            Delete Product
          </DialogTitle>

          <DialogDescription>
            Are you sure you want to delete this product?
          </DialogDescription>
        </DialogHeader>

        <div class="space-y-3">
          <div class="rounded-lg border border-red-100 bg-red-50 p-4">
            <p class="font-semibold text-red-800">
              {{ deleteProductName }}
            </p>

            <p class="mt-1 text-sm text-red-700">
              This action may permanently remove this product from your inventory.
            </p>
          </div>

          <Alert v-if="deleteErrorMessage" variant="destructive">
            <AlertCircle class="size-4" />

            <AlertTitle>Unable to Delete Product</AlertTitle>

            <AlertDescription>
              {{ deleteErrorMessage }}
            </AlertDescription>
          </Alert>
        </div>

        <DialogFooter class="gap-2">
          <Button
            type="button"
            variant="outline"
            :disabled="isDeleting"
            @click="isDeleteDialogOpen = false"
          >
            Cancel
          </Button>

          <Button
            type="button"
            variant="destructive"
            class="gap-2"
            :disabled="isDeleting"
            @click="handleProductDeleted"
          >
            <LoaderCircle
              v-if="isDeleting"
              class="size-4 animate-spin"
            />

            <Trash2 v-else class="size-4" />

            {{ isDeleting ? 'Deleting...' : 'Delete Product' }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Product Summary -->
    <Card class="border-blue-100 shadow-sm">
      <CardContent class="flex items-center gap-4 p-5">
        <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
          <Package class="size-6" />
        </div>

        <div>
          <p class="text-sm text-slate-500">
            Total Products
          </p>

          <p class="text-2xl font-bold text-[#172B67]">
            {{ totalProducts.toLocaleString('en-US') }}
          </p>
        </div>
      </CardContent>
    </Card>

    <!-- Search and Filters -->
    <Card class="border-slate-200 shadow-sm">
      <CardContent class="space-y-4 p-5">
        <form
          class="flex flex-col gap-3 sm:flex-row"
          @submit.prevent="handleSearch"
        >
          <div class="relative flex-1">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />

            <Input
              v-model="searchQuery"
              placeholder="Search by product name or SKU..."
              class="pl-9"
            />
          </div>

          <Button type="submit" class="gap-2" :disabled="isLoading">
            <Search class="size-4" />
            Search
          </Button>
        </form>

        <div class="flex flex-wrap items-center gap-2">
          <span class="mr-1 text-sm font-medium text-slate-500">
            Status:
          </span>

          <Button
            size="sm"
            :variant="selectedStatus === 'all' ? 'default' : 'outline'"
            @click="handleStatusChange('all')"
          >
            All Statuses
          </Button>

          <Button
            size="sm"
            :variant="selectedStatus === 'active' ? 'default' : 'outline'"
            @click="handleStatusChange('active')"
          >
            Active
          </Button>

          <Button
            size="sm"
            :variant="selectedStatus === 'inactive' ? 'default' : 'outline'"
            @click="handleStatusChange('inactive')"
          >
            Inactive
          </Button>
        </div>
      </CardContent>
    </Card>

    <!-- Error State -->
    <Alert v-if="errorMessage" variant="destructive">
      <AlertCircle class="size-4" />

      <AlertTitle>Unable to Load Products</AlertTitle>

      <AlertDescription class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <span>{{ errorMessage }}</span>

        <Button
          size="sm"
          variant="outline"
          class="shrink-0"
          @click="refreshProducts"
        >
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading State -->
    <div v-if="isLoading" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <Card
        v-for="item in 6"
        :key="item"
        class="animate-pulse border-slate-200"
      >
        <CardContent class="space-y-4 p-5">
          <div class="flex justify-between">
            <div class="h-5 w-32 rounded bg-slate-200" />
            <div class="h-5 w-16 rounded bg-slate-200" />
          </div>

          <div class="h-4 w-24 rounded bg-slate-100" />
          <div class="h-8 w-36 rounded bg-slate-200" />
          <div class="h-4 w-full rounded bg-slate-100" />
          <div class="h-4 w-2/3 rounded bg-slate-100" />
        </CardContent>
      </Card>
    </div>

    <!-- Empty State -->
    <Card
      v-else-if="!errorMessage && products.length === 0"
      class="border-dashed border-slate-300 shadow-none"
    >
      <CardContent class="flex flex-col items-center px-6 py-16 text-center">
        <div class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]">
          <Boxes class="size-8" />
        </div>

        <h3 class="text-lg font-semibold text-[#172B67]">
          No Products Found
        </h3>

        <p class="mt-2 max-w-sm text-sm text-slate-500">
          No products match your search or selected filters.
        </p>

        <Button class="mt-5" variant="outline" @click="clearFilters">
          Clear Filters
        </Button>
      </CardContent>
    </Card>

    <!-- Product List -->
    <template v-else-if="!errorMessage">
      <div class="flex items-center justify-between">
        <h3 class="font-semibold text-[#172B67]">
          Product List
        </h3>

        <p class="text-sm text-slate-500">
          {{ products.length }} products on this page
        </p>
      </div>

      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Card
          v-for="product in products"
          :key="product.id"
          class="border-slate-200 shadow-sm transition-shadow hover:shadow-md"
        >
          <CardHeader class="space-y-3 pb-3">
            <div class="flex items-start justify-between gap-3">
              <div class="flex min-w-0 items-center gap-3">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
                  <Package class="size-5" />
                </div>

                <div class="min-w-0">
                  <CardTitle class="truncate text-base text-[#172B67]">
                    {{ product.name }}
                  </CardTitle>

                  <p class="mt-1 text-xs text-slate-500">
                    SKU: {{ product.sku }}
                  </p>
                </div>
              </div>

              <Badge
                :variant="product.is_active ? 'default' : 'secondary'"
                class="shrink-0"
              >
                {{ product.is_active ? 'Active' : 'Inactive' }}
              </Badge>
            </div>

            <div class="flex items-center gap-2 text-xs text-slate-500">
              <Tag class="size-3.5" />
              {{ product.category?.name || 'Uncategorized' }}
            </div>
          </CardHeader>

          <CardContent class="space-y-4">
            <!-- Pricing -->
            <div class="grid grid-cols-2 gap-3">
              <div class="rounded-lg bg-slate-50 p-3">
                <p class="text-xs text-slate-500">
                  Selling Price
                </p>

                <p class="mt-1 font-semibold text-[#172B67]">
                  {{ formatCurrency(product.selling_price) }}
                </p>
              </div>

              <div class="rounded-lg bg-slate-50 p-3">
                <p class="text-xs text-slate-500">
                  Cost Price
                </p>

                <p class="mt-1 font-semibold text-slate-700">
                  {{ formatCurrency(product.cost_price) }}
                </p>
              </div>
            </div>

            <!-- Stock -->
            <div class="flex items-center justify-between border-t border-slate-100 pt-3">
              <div>
                <p class="text-xs text-slate-500">
                  Available Stock
                </p>

                <p class="mt-1 font-semibold text-[#172B67]">
                  {{ product.stock.toLocaleString('en-US') }}

                  <span class="text-xs font-normal text-slate-500">
                    {{ product.unit }}
                  </span>
                </p>
              </div>

              <Badge
                variant="outline"
                :class="getStockStatus(product).class"
              >
                {{ getStockStatus(product).label }}
              </Badge>
            </div>

            <p class="text-xs text-slate-400">
              Minimum stock:
              {{ product.minimum_stock.toLocaleString('en-US') }}
              {{ product.unit }}
            </p>

            <!-- Product Actions -->
            <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3">
              <Button
                variant="outline"
                size="sm"
                class="gap-1.5"
                @click="openProductDetails(product.id)"
              >
                <Eye class="size-4" />
                Details
              </Button>

              <Button
                variant="outline"
                size="sm"
                class="gap-1.5"
                @click="openEditDialog(product)"
              >
                <Pencil class="size-4" />
                Edit
              </Button>

              <Button
                variant="outline"
                size="sm"
                class="gap-1.5 border-red-200 text-red-600 hover:bg-red-50 hover:text-red-700"
                @click="openDeleteDialog(product)"
              >
                <Trash2 class="size-4" />
                Delete
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Pagination -->
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">
          Page {{ currentPage }} of {{ lastPage }}

          <span class="mx-1">·</span>

          {{ totalProducts.toLocaleString('en-US') }} total products
        </p>

        <div class="flex items-center gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="currentPage <= 1 || isLoading"
            @click="handlePageChange(currentPage - 1)"
          >
            <ChevronLeft class="mr-1 size-4" />
            Previous
          </Button>

          <Button
            variant="outline"
            size="sm"
            :disabled="currentPage >= lastPage || isLoading"
            @click="handlePageChange(currentPage + 1)"
          >
            Next
            <ChevronRight class="ml-1 size-4" />
          </Button>
        </div>
      </div>
    </template>
  </div>
</template>
