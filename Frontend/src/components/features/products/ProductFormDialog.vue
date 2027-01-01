<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import { LoaderCircle, Plus, Save } from 'lucide-vue-next'

import {
  createProduct,
  getNextProductSku,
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
const isSkuManuallyEdited = ref(false)
const isGeneratingSku = ref(false)
const errorMessage = ref('')
const fieldErrors = ref<Record<string, string[]>>({})

let requestVersion = 0
let skuRequestVersion = 0
let skuDebounceTimer: ReturnType<typeof setTimeout> | null = null
let skuAbortController: AbortController | null = null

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

function clearPendingSkuLookup(): void {
  if (skuDebounceTimer !== null) {
    clearTimeout(skuDebounceTimer)
    skuDebounceTimer = null
  }

  if (skuAbortController !== null) {
    skuAbortController.abort()
    skuAbortController = null
  }

  skuRequestVersion++
  isGeneratingSku.value = false
}

function buildSkuPrefix(name: string): string {
  const ascii = name
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
    .replace(/[^A-Z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')

  return ascii.slice(0, 90).replace(/-+$/g, '')
}

function clearFieldError(field: string): void {
  if (!fieldErrors.value[field]) return

  const nextErrors = { ...fieldErrors.value }
  delete nextErrors[field]
  fieldErrors.value = nextErrors
}

function resetForm(): void {
  clearPendingSkuLookup()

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

  isSkuManuallyEdited.value = false
  errorMessage.value = ''
  fieldErrors.value = {}
}

function handleSkuManualInput(): void {
  if (props.mode === 'create') {
    isSkuManuallyEdited.value = true
    clearPendingSkuLookup()
  }

  clearFieldError('sku')
}

async function resolveAutoSku(name: string): Promise<void> {
  if (!props.open || props.mode !== 'create' || isSkuManuallyEdited.value) {
    return
  }

  const prefix = buildSkuPrefix(name)

  if (!prefix) {
    clearPendingSkuLookup()
    form.value.sku = ''
    clearFieldError('sku')
    return
  }

  clearPendingSkuLookup()

  const currentSkuRequest = ++skuRequestVersion
  const controller = new AbortController()
  skuAbortController = controller
  isGeneratingSku.value = true

  try {
    const nextSku = await getNextProductSku(name, controller.signal)

    if (
      currentSkuRequest !== skuRequestVersion ||
      !props.open ||
      props.mode !== 'create' ||
      isSkuManuallyEdited.value
    ) {
      return
    }

    form.value.sku = nextSku || `${prefix}-001`
    clearFieldError('sku')
  } catch (error) {
    if (axios.isCancel(error)) return

    if (
      currentSkuRequest !== skuRequestVersion ||
      !props.open ||
      props.mode !== 'create' ||
      isSkuManuallyEdited.value
    ) {
      return
    }

    if (!form.value.sku.trim()) {
      form.value.sku = `${prefix}-001`
    }
  } finally {
    if (currentSkuRequest === skuRequestVersion) {
      if (skuAbortController === controller) {
        skuAbortController = null
      }
      isGeneratingSku.value = false
    }
  }
}

function resetToAutoSku(): void {
  if (props.mode !== 'create' || isSubmitting.value) return

  isSkuManuallyEdited.value = false
  clearFieldError('sku')

  const prefix = buildSkuPrefix(form.value.name)

  if (!prefix) {
    form.value.sku = ''
    return
  }

  form.value.sku = `${prefix}-001`
  void resolveAutoSku(form.value.name)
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
    errorMessage.value =
      'Unable to load categories. You can still save this product without a category.'
  }
}

function fillForm(product: Product): void {
  if (
    product.category &&
    !categories.value.some(category => category.id === product.category_id)
  ) {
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
    if (currentRequest === requestVersion) {
      isLoading.value = false
    }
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
    } else if (
      !moneyPattern.test(value) ||
      !Number.isFinite(Number(value))
    ) {
      errors[field] = [
        'Enter a valid amount with up to 2 decimal places.',
      ]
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
  if (
    isSubmitting.value ||
    isConfirming.value ||
    isLoading.value
  ) {
    return
  }

  if (
    props.mode === 'create' &&
    !isSkuManuallyEdited.value &&
    (skuDebounceTimer !== null || isGeneratingSku.value)
  ) {
    await resolveAutoSku(form.value.name)
  }

  if (!validateForm()) {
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
    if (props.mode === 'create') await createProduct(payload)
    else if (props.productId) await updateProduct(props.productId, payload)
    else throw new Error('Product ID is missing.')

    notify.success(
      props.mode === 'create'
        ? 'Product created successfully.'
        : 'Product updated successfully.'
    )

    emit('update:open', false)
    emit('saved')
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 422) {
      const message = getErrorMessage(error)
      errorMessage.value = message
      notify.error(getFieldError('sku') || message)
      return
    }

    const message = `Unable to ${props.mode === 'create' ? 'create' : 'save'} the product. Please try again.`
    errorMessage.value = message
    notify.error(message)
  } finally {
    isSubmitting.value = false
  }
}

watch(
  () => form.value.name,
  (newName) => {
    if (newName.trim()) {
      clearFieldError('name')
    }

    if (
      !props.open ||
      props.mode !== 'create' ||
      isLoading.value ||
      isSkuManuallyEdited.value
    ) {
      return
    }

    const prefix = buildSkuPrefix(newName)

    if (!prefix) {
      clearPendingSkuLookup()
      form.value.sku = ''
      clearFieldError('sku')
      return
    }

    form.value.sku = `${prefix}-001`
    clearFieldError('sku')

    clearPendingSkuLookup()
    skuDebounceTimer = setTimeout(() => {
      skuDebounceTimer = null
      void resolveAutoSku(newName)
    }, 250)
  },
)

watch(
  () => [props.open, props.mode, props.productId] as const,
  async ([open]) => {
    if (!open) {
      requestVersion++
      clearPendingSkuLookup()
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

onBeforeUnmount(() => {
  clearPendingSkuLookup()
})
</script>

<template>
  <Dialog
    :open="open"
    @update:open="
      !isSubmitting &&
      !isConfirming &&
      emit('update:open', $event)
    "
  >
    <DialogContent
      class="flex max-h-[92vh] flex-col gap-0 overflow-hidden border border-slate-200/80 bg-white p-0 shadow-2xl shadow-slate-900/10 sm:max-w-162.5"
    >
      <!-- Fixed Header -->
      <DialogHeader
        class="shrink-0 border-b border-slate-100 bg-linear-to-br from-slate-50 via-white to-blue-50/50 px-6 py-5"
      >
        <div class="flex items-start gap-3">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#172B67] text-white shadow-lg shadow-blue-900/15"
          >
            <Plus v-if="mode === 'create'" class="size-5" />
            <Save v-else class="size-5" />
          </div>

          <div class="min-w-0">
            <DialogTitle
              class="text-xl font-semibold tracking-tight text-[#172B67]"
            >
              {{ dialogTitle }}
            </DialogTitle>

            <DialogDescription
              class="mt-1 text-sm leading-relaxed text-slate-500"
            >
              {{ dialogDescription }}
            </DialogDescription>
          </div>
        </div>
      </DialogHeader>

      <!-- Loading State -->
      <div
        v-if="isLoading"
        class="flex min-h-0 flex-1 flex-col items-center justify-center gap-3 overflow-y-auto py-12 text-sm text-slate-500"
      >
        <div
          class="flex size-12 items-center justify-center rounded-2xl bg-blue-50"
        >
          <LoaderCircle
            class="size-6 animate-spin text-[#2457B8] motion-reduce:animate-none"
          />
        </div>

        <span>Loading product information...</span>
      </div>

      <!-- Form -->
      <form
        v-else
        class="flex min-h-0 flex-1 flex-col overflow-hidden"
        @submit.prevent="handleSubmit"
      >
        <!-- Scrollable Form Content -->
        <div
          class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-6 py-5"
        >
          <!-- Error Message -->
          <div
            v-if="errorMessage"
            class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50/80 px-4 py-3 text-sm text-red-700"
          >
            <span class="mt-0.5 size-2 shrink-0 rounded-full bg-red-500" />
            <p>{{ errorMessage }}</p>
          </div>

          <!-- Basic Information -->
          <section class="space-y-4">
            <div class="flex items-center gap-2">
              <div
                class="flex size-8 items-center justify-center rounded-lg bg-blue-50 text-[#2457B8]"
              >
                <span class="text-xs font-bold">01</span>
              </div>

              <div>
                <h3 class="text-sm font-semibold text-slate-800">
                  Basic Information
                </h3>
                <p class="text-xs text-slate-500">
                  Product identity and classification
                </p>
              </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
              <div class="space-y-2">
                <Label
                  for="product-name"
                  class="text-xs font-semibold text-slate-700"
                >
                  Product Name <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-name"
                  v-model="form.name"
                  maxlength="150"
                  placeholder="e.g. Premium Coffee"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 bg-white transition-all focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('name')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('name') }}
                </p>
              </div>

              <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                  <Label
                    for="product-sku"
                    class="text-xs font-semibold text-slate-700"
                  >
                    SKU <span class="text-red-500">*</span>
                  </Label>

                  <button
                    v-if="mode === 'create' && isSkuManuallyEdited && buildSkuPrefix(form.name)"
                    type="button"
                    class="text-[11px] font-semibold text-[#2457B8] transition-colors hover:text-[#172B67] hover:underline disabled:pointer-events-none disabled:opacity-50"
                    :disabled="isSubmitting"
                    @click="resetToAutoSku"
                  >
                    Auto-generate
                  </button>
                </div>

                <div class="relative">
                  <Input
                    id="product-sku"
                    v-model="form.sku"
                    maxlength="100"
                    placeholder="e.g. SUSU-BUBUK-001"
                    :disabled="isSubmitting"
                    :aria-invalid="Boolean(getFieldError('sku'))"
                    class="h-10 rounded-xl border-slate-200 bg-white transition-all focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                    :class="[
                      isGeneratingSku ? 'pr-9' : '',
                      getFieldError('sku')
                        ? 'border-red-300 focus-visible:border-red-500 focus-visible:ring-red-500/15'
                        : '',
                    ]"
                    @input="handleSkuManualInput"
                  />

                  <LoaderCircle
                    v-if="isGeneratingSku"
                    class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 animate-spin text-slate-400"
                  />
                </div>

                <p
                  v-if="getFieldError('sku')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('sku') }}
                </p>
              </div>

              <div class="space-y-2 sm:col-span-2">
                <Label class="text-xs font-semibold text-slate-700">
                  Category
                </Label>

                <Select
                  v-model="form.category_id"
                  :disabled="isSubmitting"
                >
                  <SelectTrigger
                    class="h-10 rounded-xl border-slate-200 bg-white focus:ring-[#2457B8]/15"
                  >
                    <SelectValue
                      placeholder="Select a category (optional)"
                    />
                  </SelectTrigger>

                  <SelectContent>
                    <SelectItem value="none">
                      Uncategorized
                    </SelectItem>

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
                <Label
                  for="product-description"
                  class="text-xs font-semibold text-slate-700"
                >
                  Description
                  <span class="ml-1 font-normal text-slate-400">
                    (Optional)
                  </span>
                </Label>

                <Textarea
                  id="product-description"
                  v-model="form.description"
                  rows="3"
                  maxlength="16000"
                  placeholder="Write a short description about this product..."
                  :disabled="isSubmitting"
                  class="resize-y rounded-xl border-slate-200 bg-white leading-relaxed focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />
              </div>
            </div>
          </section>

          <div
            class="h-px bg-linear-to-r from-transparent via-slate-200 to-transparent"
          />

          <!-- Pricing Information -->
          <section class="space-y-4">
            <div class="flex items-center gap-2">
              <div
                class="flex size-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"
              >
                <span class="text-xs font-bold">02</span>
              </div>

              <div>
                <h3 class="text-sm font-semibold text-slate-800">
                  Pricing Information
                </h3>
                <p class="text-xs text-slate-500">
                  Set cost and selling prices
                </p>
              </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
              <div class="space-y-2">
                <Label
                  for="product-cost"
                  class="text-xs font-semibold text-slate-700"
                >
                  Cost Price (IDR) <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-cost"
                  v-model="form.cost_price"
                  type="text"
                  inputmode="decimal"
                  placeholder="0.00"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('cost_price')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('cost_price') }}
                </p>
              </div>

              <div class="space-y-2">
                <Label
                  for="product-selling"
                  class="text-xs font-semibold text-slate-700"
                >
                  Selling Price (IDR) <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-selling"
                  v-model="form.selling_price"
                  type="text"
                  inputmode="decimal"
                  placeholder="0.00"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('selling_price')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('selling_price') }}
                </p>
              </div>
            </div>
          </section>

          <div
            class="h-px bg-linear-to-r from-transparent via-slate-200 to-transparent"
          />

          <!-- Inventory Information -->
          <section class="space-y-4">
            <div class="flex items-center gap-2">
              <div
                class="flex size-8 items-center justify-center rounded-lg bg-cyan-50 text-cyan-700"
              >
                <span class="text-xs font-bold">03</span>
              </div>

              <div>
                <h3 class="text-sm font-semibold text-slate-800">
                  Inventory Information
                </h3>
                <p class="text-xs text-slate-500">
                  Manage stock levels and measurement units
                </p>
              </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
              <div class="space-y-2">
                <Label
                  for="product-stock"
                  class="text-xs font-semibold text-slate-700"
                >
                  Initial Stock <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-stock"
                  v-model="form.stock"
                  type="number"
                  min="0"
                  step="1"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('stock')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('stock') }}
                </p>
              </div>

              <div class="space-y-2">
                <Label
                  for="product-minimum-stock"
                  class="text-xs font-semibold text-slate-700"
                >
                  Minimum Stock <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-minimum-stock"
                  v-model="form.minimum_stock"
                  type="number"
                  min="0"
                  step="1"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('minimum_stock')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('minimum_stock') }}
                </p>
              </div>

              <div class="space-y-2">
                <Label
                  for="product-unit"
                  class="text-xs font-semibold text-slate-700"
                >
                  Unit <span class="text-red-500">*</span>
                </Label>

                <Input
                  id="product-unit"
                  v-model="form.unit"
                  maxlength="30"
                  placeholder="pcs"
                  :disabled="isSubmitting"
                  class="h-10 rounded-xl border-slate-200 focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                />

                <p
                  v-if="getFieldError('unit')"
                  class="text-xs text-red-600"
                >
                  {{ getFieldError('unit') }}
                </p>
              </div>
            </div>
          </section>

          <!-- Product Status -->
          <div
            class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4 transition-colors hover:border-blue-200 hover:bg-blue-50/30"
          >
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <span
                  class="size-2 rounded-full"
                  :class="
                    form.is_active ? 'bg-emerald-500' : 'bg-slate-400'
                  "
                />

                <Label
                  for="product-active"
                  class="cursor-pointer text-sm font-semibold text-slate-800"
                >
                  Active Product
                </Label>
              </div>

              <p class="mt-1 text-xs leading-relaxed text-slate-500">
                {{
                  form.is_active
                    ? 'This product is active and available for business operations.'
                    : 'This product is inactive and unavailable for normal operations.'
                }}
              </p>
            </div>

            <Switch
              id="product-active"
              v-model:checked="form.is_active"
              :disabled="isSubmitting"
            />
          </div>
        </div>

        <!-- Fixed Footer -->
        <DialogFooter
          class="shrink-0 border-t border-slate-100 bg-white px-6 py-4"
        >
          <Button
            type="button"
            variant="outline"
            class="h-10 rounded-xl border-slate-200 px-5"
            :disabled="isSubmitting || isConfirming"
            @click="emit('update:open', false)"
          >
            Cancel
          </Button>

          <Button
            type="submit"
            class="h-10 gap-2 rounded-xl bg-[#172B67] px-5 text-white shadow-md shadow-blue-900/10 transition-all hover:bg-[#2457B8] hover:shadow-lg hover:shadow-blue-900/15"
            :disabled="isSubmitting || isConfirming || isLoading"
            :aria-busy="isSubmitting"
          >
            <LoaderCircle
              v-if="isSubmitting || isConfirming"
              class="size-4 animate-spin"
            />

            <Save
              v-else-if="mode === 'edit'"
              class="size-4"
            />

            <Plus
              v-else
              class="size-4"
            />

            {{
              isConfirming
                ? 'Waiting for confirmation...'
                : isSubmitting
                  ? 'Saving...'
                  : mode === 'create'
                    ? 'Create Product'
                    : 'Save Changes'
            }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
