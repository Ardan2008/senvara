
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { LoaderCircle, Plus, Save } from 'lucide-vue-next'

import {
  createProduct,
  getProduct,
  updateProduct,
} from '@/services/products'
import { getCategories } from '@/services/categories'

import type { Category } from '@/types/category'
import type { Product, ProductPayload } from '@/types/product'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Switch } from '@/components/ui/switch'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'

import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

const props = defineProps<{
  open: boolean
  mode: 'create' | 'edit'
  productId?: number | null
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  saved: []
}>()

const { confirm } = useConfirm()
const notify = useNotification()

const categories = ref<Category[]>([])
const isLoading = ref(false)
const isSubmitting = ref(false)
const isConfirming = ref(false)
const errorMessage = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
let requestVersion = 0

const form = ref({
  name: '',
  sku: '',
  category_id: 'none',
  description: '',
  cost_price: '',
  selling_price: '',
  stock: '0',
  minimum_stock: '0',
  unit: 'pcs',
  is_active: true,
})

const dialogTitle = computed(() =>
  props.mode === 'create' ? 'Create Product' : 'Edit Product',
)

const dialogDescription = computed(() =>
  props.mode === 'create'
    ? 'Add a new product to your business inventory.'
    : 'Update your product information and inventory details.',
)

function resetForm(): void {
  form.value = {
    name: '',
    sku: '',
    category_id: 'none',
    description: '',
    cost_price: '',
    selling_price: '',
    stock: '0',
    minimum_stock: '0',
    unit: 'pcs',
    is_active: true,
  }

  errorMessage.value = ''
  fieldErrors.value = {}
}

function getFieldError(field: string): string {
  return fieldErrors.value[field]?.[0] || ''
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 422) {
      const errors = error.response.data?.errors

      if (errors && typeof errors === 'object') {
        fieldErrors.value = errors
        return 'Please review the highlighted fields.'
      }
    }

    if (error.response?.status === 401) {
      return ''
    }

    return 'Unable to load product information. Please try again.'
  }

  return 'An unexpected error occurred. Please try again.'
}

async function loadCategories(): Promise<void> {
  try {
    const data = await getCategories()
    categories.value = data.filter(category => category.is_active)
  } catch {
    categories.value = []
    errorMessage.value = 'Unable to load categories. You can still save this product without a category.'
  }
}

function fillForm(product: Product): void {
  if (product.category && !categories.value.some(category => category.id === product.category_id)) {
    categories.value.push({
      id: product.category.id,
      user_id: product.user_id,
      name: `${product.category.name} (Inactive)`,
      description: null,
      is_active: false,
      created_at: product.created_at,
      updated_at: product.updated_at,
    })
  }
  form.value = {
    name: product.name,
    sku: product.sku,
    category_id: product.category_id
      ? String(product.category_id)
      : 'none',
    description: product.description || '',
    cost_price: String(product.cost_price),
    selling_price: String(product.selling_price),
    stock: String(product.stock),
    minimum_stock: String(product.minimum_stock),
    unit: product.unit,
    is_active: product.is_active,
  }
}

async function loadProduct(): Promise<void> {
  const currentRequest = requestVersion
  if (!props.productId) {
    errorMessage.value = 'Product ID is missing.'
    return
  }

  isLoading.value = true

  try {
    const product = await getProduct(props.productId)
    if (currentRequest !== requestVersion) return
    fillForm(product)
  } catch (error) {
    if (currentRequest !== requestVersion) return
    errorMessage.value = getErrorMessage(error)
  } finally {
    if (currentRequest === requestVersion) isLoading.value = false
  }
}

function validateForm(): boolean {
  fieldErrors.value = {}
  errorMessage.value = ''

  const errors: Record<string, string[]> = {}
  const moneyPattern = /^\d{1,13}(\.\d{1,2})?$/
  const maxStock = 4294967295

  if (!form.value.name.trim()) {
    errors.name = ['Product name is required.']
  }

  if (!form.value.sku.trim()) {
    errors.sku = ['SKU is required.']
  }

  for (const field of ['cost_price', 'selling_price'] as const) {
    const value = form.value[field]

    if (!value.trim()) {
      errors[field] = ['This field is required.']
    } else if (!moneyPattern.test(value) || !Number.isFinite(Number(value))) {
      errors[field] = ['Enter a valid amount with up to 2 decimal places.']
    } else if (Number(value) > 9999999999999.99) {
      errors[field] = ['The amount exceeds the allowed limit.']
    }
  }

  if (!form.value.unit.trim()) {
    errors.unit = ['Unit is required.']
  }

  for (const field of ['stock', 'minimum_stock'] as const) {
    const value = form.value[field]

    if (!/^\d+$/.test(value) || Number(value) > maxStock) {
      errors[field] = ['Enter a valid stock quantity.']
    }
  }

  fieldErrors.value = errors

  if (Object.keys(errors).length > 0) {
    errorMessage.value = 'Please review the highlighted fields.'
    return false
  }

  return true
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || isConfirming.value || isLoading.value || !validateForm()) {
    return
  }

  if (props.mode === 'edit' && !props.productId) {
    errorMessage.value = 'Product ID is missing.'
    return
  }

  const payload: ProductPayload = {
    name: form.value.name.trim(),
    sku: form.value.sku.trim(),
    category_id: form.value.category_id === 'none'
      ? null
      : Number(form.value.category_id),
    description: form.value.description.trim() || null,
    cost_price: form.value.cost_price,
    selling_price: form.value.selling_price,
    stock: Number(form.value.stock),
    minimum_stock: Number(form.value.minimum_stock),
    unit: form.value.unit.trim(),
    is_active: form.value.is_active,
  }

  isConfirming.value = true
  let confirmed = false

  try {
    confirmed = await confirm({
      title: props.mode === 'create' ? 'Create this product?' : 'Save product changes?',
      description: props.mode === 'create'
        ? 'Review the product details before adding it to your inventory.'
        : 'Apply these changes to the product record?',
      confirmLabel: props.mode === 'create' ? 'Create product' : 'Save changes',
      cancelLabel: 'Cancel',
      summary: [
        `Product: ${payload.name}`,
        `SKU: ${payload.sku}`,
        `Category: ${categories.value.find(category => category.id === payload.category_id)?.name ?? 'Uncategorized'}`,
        `Cost price: IDR ${Number(payload.cost_price).toLocaleString('en-US')}`,
        `Selling price: IDR ${Number(payload.selling_price).toLocaleString('en-US')}`,
        `Stock: ${Number(payload.stock).toLocaleString('en-US')} ${payload.unit}`,
      ].join('\n'),
    })
  } finally {
    isConfirming.value = false
  }

  if (!confirmed) return

  isSubmitting.value = true

  try {
    if (props.mode === 'create') {
      await createProduct(payload)
    } else if (props.productId) {
      await updateProduct(props.productId, payload)
    } else {
      throw new Error('Product ID is missing.')
    }

    notify.success(props.mode === 'create' ? 'Product created successfully.' : 'Product updated successfully.')
    emit('update:open', false)
    emit('saved')
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 422) {
      errorMessage.value = getErrorMessage(error)
    } else if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error('Unable to save the product. Please try again.')
    }
  } finally {
    isSubmitting.value = false
  }
}

watch(
  () => [props.open, props.mode, props.productId] as const,
  async ([open]) => {
    if (!open) {
      requestVersion++
      isLoading.value = false
      return
    }

    const currentRequest = ++requestVersion
    resetForm()
    await loadCategories()

    if (currentRequest !== requestVersion) return

    if (props.mode === 'edit') {
      await loadProduct()
    }
  },
)
</script>

<template>
  <Dialog
    :open="open"
    @update:open="!isSubmitting && !isConfirming && emit('update:open', $event)"
  >
    <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-162.5">
      <DialogHeader>
        <DialogTitle class="text-xl text-[#172B67]">
          {{ dialogTitle }}
        </DialogTitle>
        <DialogDescription>
          {{ dialogDescription }}
        </DialogDescription>
      </DialogHeader>

      <div v-if="isLoading" class="flex items-center justify-center gap-2 py-12 text-sm text-slate-500">
        <LoaderCircle class="size-5 animate-spin" />
        Loading product information...
      </div>

      <form v-else class="space-y-5" @submit.prevent="handleSubmit">
        <div
          v-if="errorMessage"
          class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
        >
          {{ errorMessage }}
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div class="space-y-2">
            <Label for="product-name">Product Name *</Label>
            <Input
              id="product-name"
              v-model="form.name"
              maxlength="150"
              placeholder="e.g. Premium Coffee"
              :disabled="isSubmitting"
            />
            <p v-if="getFieldError('name')" class="text-xs text-red-600">
              {{ getFieldError('name') }}
            </p>
          </div>

          <div class="space-y-2">
            <Label for="product-sku">SKU *</Label>
            <Input
              id="product-sku"
              v-model="form.sku"
              maxlength="100"
              placeholder="e.g. COFFEE-001"
              :disabled="isSubmitting"
            />
            <p v-if="getFieldError('sku')" class="text-xs text-red-600">
              {{ getFieldError('sku') }}
            </p>
          </div>

          <div class="space-y-2 sm:col-span-2">
            <Label>Category</Label>
            <Select
              v-model="form.category_id"
              :disabled="isSubmitting"
            >
              <SelectTrigger>
                <SelectValue placeholder="Select a category (optional)" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="none">Uncategorized</SelectItem>
                <SelectItem
                  v-for="category in categories"
                  :key="category.id"
                  :value="String(category.id)"
                >
                  {{ category.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div class="space-y-2 sm:col-span-2">
            <Label for="product-description">Description</Label>
            <Textarea
              id="product-description"
              v-model="form.description"
              rows="3"
              maxlength="16000"
              placeholder="Describe your product..."
              :disabled="isSubmitting"
            />
          </div>
        </div>

        <div class="border-t border-slate-200 pt-4">
          <h3 class="mb-4 text-sm font-semibold text-[#172B67]">
            Pricing Information
          </h3>

          <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
              <Label for="product-cost">Cost Price (IDR) *</Label>
              <Input
                id="product-cost"
                v-model="form.cost_price"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                :disabled="isSubmitting"
              />
              <p v-if="getFieldError('cost_price')" class="text-xs text-red-600">
                {{ getFieldError('cost_price') }}
              </p>
            </div>

            <div class="space-y-2">
              <Label for="product-selling">Selling Price (IDR) *</Label>
              <Input
                id="product-selling"
                v-model="form.selling_price"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                :disabled="isSubmitting"
              />
              <p v-if="getFieldError('selling_price')" class="text-xs text-red-600">
                {{ getFieldError('selling_price') }}
              </p>
            </div>
          </div>
        </div>

        <div class="border-t border-slate-200 pt-4">
          <h3 class="mb-4 text-sm font-semibold text-[#172B67]">
            Inventory Information
          </h3>

          <div class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-2">
              <Label for="product-stock">Initial Stock *</Label>
              <Input
                id="product-stock"
                v-model="form.stock"
                type="number"
                min="0"
                step="1"
                :disabled="isSubmitting"
              />
              <p v-if="getFieldError('stock')" class="text-xs text-red-600">
                {{ getFieldError('stock') }}
              </p>
            </div>

            <div class="space-y-2">
              <Label for="product-minimum-stock">Minimum Stock *</Label>
              <Input
                id="product-minimum-stock"
                v-model="form.minimum_stock"
                type="number"
                min="0"
                step="1"
                :disabled="isSubmitting"
              />
              <p v-if="getFieldError('minimum_stock')" class="text-xs text-red-600">
                {{ getFieldError('minimum_stock') }}
              </p>
            </div>

            <div class="space-y-2">
              <Label for="product-unit">Unit *</Label>
              <Input
                id="product-unit"
                v-model="form.unit"
                maxlength="30"
                placeholder="pcs"
                :disabled="isSubmitting"
              />
              <p v-if="getFieldError('unit')" class="text-xs text-red-600">
                {{ getFieldError('unit') }}
              </p>
            </div>
          </div>
        </div>

        <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
          <div>
            <Label for="product-active" class="font-medium">
              Active Product
            </Label>
            <p class="mt-1 text-xs text-slate-500">
              Make this product available for business operations.
            </p>
          </div>

          <Switch
            id="product-active"
            v-model:checked="form.is_active"
            :disabled="isSubmitting"
          />
        </div>

        <DialogFooter class="gap-2">
          <Button
            type="button"
            variant="outline"
            :disabled="isSubmitting"
            @click="emit('update:open', false)"
          >
            Cancel
          </Button>

          <Button
            type="submit"
            class="gap-2"
            :disabled="isSubmitting"
            :aria-busy="isSubmitting"
          >
            <LoaderCircle v-if="isSubmitting" class="size-4 animate-spin motion-reduce:animate-none" />
            <Save v-else-if="mode === 'edit'" class="size-4" />
            <Plus v-else class="size-4" />
            {{ isSubmitting ? 'Saving...' : mode === 'create' ? 'Create Product' : 'Save Changes' }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
