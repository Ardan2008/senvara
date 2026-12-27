<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  CalendarDays,
  ChevronLeft,
  ChevronRight,
  Eye,
  LoaderCircle,
  Pencil,
  Plus,
  ReceiptText,
  RefreshCw,
  Search,
  Trash2,
  X,
  Wallet,
  SlidersHorizontal,
  CreditCard,
  FileImage,
} from 'lucide-vue-next'

import {
  createExpense,
  deleteExpense,
  getExpense,
  getExpenses,
  updateExpense,
} from '@/services/expenses'

import type { Expense, ExpensePayload } from '@/types/expense'

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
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

const expenses = ref<Expense[]>([])
const { confirm } = useConfirm()
const notify = useNotification()

const search = ref('')
const categoryFilter = ref('')
const startDate = ref('')
const endDate = ref('')

const currentPage = ref(1)
const lastPage = ref(1)
const totalExpenses = ref(0)

const isLoading = ref(false)
const listError = ref('')
let fetchVersion = 0

const formOpen = ref(false)
const editingId = ref<number | null>(null)
const isSaving = ref(false)
const isConfirming = ref(false)
const formError = ref('')

const form = reactive({
  name: '',
  category: '',
  description: '',
  amount: '',
  expense_date: new Date().toISOString().slice(0, 10),
  payment_method: '',
  receipt_image: '',
})

const formValid = computed(() =>
  form.name.trim().length > 0 &&
  form.name.trim().length <= 150 &&
  form.category.trim().length > 0 &&
  form.category.trim().length <= 100 &&
  Number.isFinite(Number(form.amount)) &&
  Number(form.amount) > 0 &&
  /^\d+(\.\d{1,2})?$/.test(form.amount) &&
  Boolean(form.expense_date) &&
  form.description.length <= 16000 &&
  form.payment_method.length <= 50 &&
  form.receipt_image.length <= 255
)

const detailOpen = ref(false)
const detail = ref<Expense | null>(null)
const detailLoading = ref(false)
const detailError = ref('')
let detailVersion = 0

const isDeleting = ref(false)
const pendingDeleteId = ref<number | null>(null)

const hasFilters = computed(() =>
  Boolean(
    search.value.trim() ||
    categoryFilter.value.trim() ||
    startDate.value ||
    endDate.value
  )
)

function money(value: string | number) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 2,
  }).format(Number(value) || 0)
}

function formatDate(value: string) {
  const date = new Date(`${value.slice(0, 10)}T00:00:00`)

  return Number.isNaN(date.getTime())
    ? 'Unavailable'
    : new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
      }).format(date)
}

function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data
    const errors = data?.errors as Record<string, string[]> | undefined
    const first = errors ? Object.values(errors).flat()[0] : undefined

    if (error.response?.status === 401) return ''
    if (error.response?.status === 404) {
      return 'This expense could not be found. Refresh the list and try again.'
    }
    if (error.response?.status === 422) {
      return first || 'Please review the expense details and try again.'
    }

    return fallback
  }

  return 'An unexpected error occurred. Please try again.'
}

async function fetchExpenses(page = 1) {
  const version = ++fetchVersion

  isLoading.value = true
  listError.value = ''

  try {
    const result = await getExpenses({
      page,
      per_page: 15,
      ...(search.value.trim()
        ? { search: search.value.trim() }
        : {}),
      ...(categoryFilter.value.trim()
        ? { category: categoryFilter.value.trim() }
        : {}),
      ...(startDate.value
        ? { start_date: startDate.value }
        : {}),
      ...(endDate.value
        ? { end_date: endDate.value }
        : {}),
    })

    if (version !== fetchVersion) return

    expenses.value = result.data.data
    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalExpenses.value = result.data.total
  } catch (error) {
    if (version !== fetchVersion) return

    listError.value = errorText(
      error,
      'Unable to load expenses. Please try again.'
    )

    expenses.value = []
    totalExpenses.value = 0
    currentPage.value = 1
    lastPage.value = 1
  } finally {
    if (version === fetchVersion) {
      isLoading.value = false
    }
  }
}

function clearFilters() {
  search.value = ''
  categoryFilter.value = ''
  startDate.value = ''
  endDate.value = ''

  fetchExpenses(1)
}

function resetForm() {
  form.name = ''
  form.category = ''
  form.description = ''
  form.amount = ''
  form.expense_date = new Date().toISOString().slice(0, 10)
  form.payment_method = ''
  form.receipt_image = ''
}

function openCreate() {
  editingId.value = null
  resetForm()
  formError.value = ''
  formOpen.value = true
}

function openEdit(expense: Expense) {
  editingId.value = expense.id
  form.name = expense.name
  form.category = expense.category
  form.description = expense.description || ''
  form.amount = String(expense.amount)
  form.expense_date = expense.expense_date.slice(0, 10)
  form.payment_method = expense.payment_method || ''
  form.receipt_image = expense.receipt_image || ''
  formError.value = ''
  formOpen.value = true
}

async function submitForm() {
  if (isConfirming.value || isSaving.value) return

  formError.value = ''

  if (!formValid.value) {
    formError.value = 'Please review the expense details before saving.'
    return
  }

  const payload: ExpensePayload = {
    name: form.name.trim(),
    category: form.category.trim(),
    description: form.description.trim() || null,
    amount: form.amount,
    expense_date: form.expense_date,
    payment_method: form.payment_method.trim() || null,
    receipt_image: form.receipt_image.trim() || null,
  }

  const isEdit = editingId.value !== null

  isConfirming.value = true
  let confirmed = false

  try {
    confirmed = await confirm({
      title: isEdit ? 'Save expense changes?' : 'Create this expense?',
      description: isEdit
        ? 'Apply these changes to the expense record?'
        : 'Add this expense to your business records?',
      confirmLabel: isEdit ? 'Save changes' : 'Create expense',
      cancelLabel: 'Cancel',
      summary: [
        `Expense: ${payload.name}`,
        `Category: ${payload.category}`,
        `Amount: ${money(payload.amount)}`,
        `Date: ${formatDate(payload.expense_date)}`,
        `Payment method: ${payload.payment_method || 'Not specified'}`,
      ].join('\n'),
    })
  } finally {
    isConfirming.value = false
  }

  if (!confirmed) return

  isSaving.value = true

  try {
    if (isEdit && editingId.value !== null) {
      await updateExpense(editingId.value, payload)
    } else {
      await createExpense(payload)
    }

    notify.success(
      isEdit
        ? 'Expense updated successfully.'
        : 'Expense added successfully.'
    )

    formOpen.value = false

    await fetchExpenses(isEdit ? currentPage.value : 1)

    if (detail.value && editingId.value === detail.value.id) {
      await loadDetail(detail.value.id)
    }
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 422) {
      formError.value = errorText(
        error,
        'Please review the expense details and try again.'
      )
    } else {
      notify.error(
        `Unable to ${isEdit ? 'save' : 'add'} this expense. Please try again.`
      )
    }
  } finally {
    isSaving.value = false
  }
}

async function loadDetail(id: number) {
  const version = ++detailVersion

  detail.value = null
  detailError.value = ''
  detailLoading.value = true

  try {
    const result = await getExpense(id)

    if (version === detailVersion) {
      detail.value = result
    }
  } catch (error) {
    if (version === detailVersion) {
      detailError.value = errorText(
        error,
        'Unable to load expense details. Please try again.'
      )
    }
  } finally {
    if (version === detailVersion) {
      detailLoading.value = false
    }
  }
}

async function openDetails(expense: Expense) {
  detailOpen.value = true
  await loadDetail(expense.id)
}

function editFromDetails() {
  if (!detail.value) return

  openEdit(detail.value)
  detailOpen.value = false
}

async function confirmDelete(expense: Expense) {
  if (pendingDeleteId.value !== null || isDeleting.value) return

  pendingDeleteId.value = expense.id

  try {
    const confirmed = await confirm({
      title: 'Delete this expense?',
      description:
        'This will permanently delete the expense record. This action cannot be undone.',
      confirmLabel: 'Delete expense',
      cancelLabel: 'Cancel',
      variant: 'destructive',
      summary: [
        `Expense: ${expense.name}`,
        `Category: ${expense.category}`,
        `Amount: ${money(expense.amount)}`,
        `Date: ${formatDate(expense.expense_date)}`,
        `Payment method: ${expense.payment_method || 'Not specified'}`,
      ].join('\n'),
    })

    if (!confirmed) return

    isDeleting.value = true

    await deleteExpense(expense.id)

    notify.success('Expense deleted successfully.')

    if (detail.value?.id === expense.id) {
      detailOpen.value = false
      detail.value = null
    }

    const page =
      expenses.value.length === 1 && currentPage.value > 1
        ? currentPage.value - 1
        : currentPage.value

    await fetchExpenses(page)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    notify.error(
      errorText(error, 'Unable to delete this expense. Please try again.')
    )
  } finally {
    isDeleting.value = false
    pendingDeleteId.value = null
  }
}

onMounted(() => {
  fetchExpenses()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <div class="flex items-center gap-2">
          <div class="flex size-10 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
            <ReceiptText class="size-5" />
          </div>
          <div>
            <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
              Expenses
            </h2>
            <p class="mt-0.5 text-sm text-slate-500">
              Track and manage your business expenses.
            </p>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap gap-2">
        <Button
          class="gap-2 bg-[#2457B8] shadow-sm shadow-blue-900/10 hover:bg-[#1D489A]"
          @click="openCreate"
        >
          <Plus class="size-4" />
          Add Expense
        </Button>

        <Button
          variant="outline"
          class="gap-2 border-slate-200 bg-white"
          :disabled="isLoading"
          @click="fetchExpenses(currentPage)"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
          Refresh
        </Button>
      </div>
    </div>

    <!-- Filters -->
    <Card class="overflow-hidden rounded-xl border-slate-200/80 shadow-sm">
      <CardContent class="p-4 sm:p-5">
        <div class="mb-4 flex items-center gap-2">
          <div class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
            <SlidersHorizontal class="size-4" />
          </div>
          <div>
            <h3 class="text-sm font-semibold text-slate-800">
              Filter Expenses
            </h3>
            <p class="text-xs text-slate-500">
              Narrow down your expense records.
            </p>
          </div>
        </div>

        <form
          class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
          @submit.prevent="fetchExpenses(1)"
        >
          <div class="relative lg:col-span-2">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            <Input
              v-model="search"
              class="h-10 border-slate-200 bg-white pl-9 focus-visible:ring-[#2457B8]/20"
              placeholder="Search expense name..."
              aria-label="Search expense name"
            />
          </div>

          <Input
            v-model="categoryFilter"
            class="h-10 border-slate-200"
            placeholder="Category"
            aria-label="Filter by category"
          />

          <div class="relative">
            <Input
              v-model="startDate"
              type="date"
              class="h-10 border-slate-200"
              aria-label="Start date"
            />
          </div>

          <Input
            v-model="endDate"
            type="date"
            class="h-10 border-slate-200"
            aria-label="End date"
          />

          <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-5">
            <Button
              type="submit"
              variant="outline"
              class="h-9 gap-2 border-slate-200"
              :disabled="isLoading"
            >
              <Search class="size-3.5" />
              Apply Filters
            </Button>

            <Button
              v-if="hasFilters"
              type="button"
              variant="ghost"
              class="h-9 gap-2 text-slate-500 hover:text-red-600"
              @click="clearFilters"
            >
              <X class="size-3.5" />
              Clear Filters
            </Button>
          </div>
        </form>
      </CardContent>
    </Card>

    <!-- List Error -->
    <Alert
      v-if="listError"
      variant="destructive"
      class="border-red-200 bg-red-50"
    >
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to load expenses</AlertTitle>
      <AlertDescription>{{ listError }}</AlertDescription>
    </Alert>

    <!-- Loading -->
    <div
      v-else-if="isLoading"
      class="flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white py-20 text-sm text-slate-500"
    >
      <LoaderCircle class="mr-2 size-5 animate-spin text-[#2457B8]" />
      Loading expenses...
    </div>

    <!-- Empty State -->
    <div
      v-else-if="expenses.length === 0"
      class="rounded-xl border border-dashed border-slate-200 bg-white px-6 py-20 text-center"
    >
      <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]">
        <ReceiptText class="size-7" />
      </div>

      <h3 class="mt-4 font-semibold text-[#172B67]">
        No expenses found
      </h3>

      <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">
        {{
          hasFilters
            ? 'Try adjusting or clearing your filters.'
            : 'Your expense records will appear here.'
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

      <Button
        v-else
        size="sm"
        class="mt-4 gap-2 bg-[#2457B8] hover:bg-[#1D489A]"
        @click="openCreate"
      >
        <Plus class="size-4" />
        Add Expense
      </Button>
    </div>

    <!-- Expense List -->
    <template v-else>
      <div class="space-y-3">
        <Card
          v-for="expense in expenses"
          :key="expense.id"
          class="group overflow-hidden rounded-xl border-slate-200/80 shadow-sm transition-all duration-200 hover:border-blue-200 hover:shadow-md"
        >
          <CardContent class="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
            <div class="flex min-w-0 items-start gap-3">
              <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-500 transition-colors group-hover:bg-blue-50 group-hover:text-[#2457B8]">
                <Wallet class="size-5" />
              </div>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <p class="truncate font-semibold text-[#172B67]">
                    {{ expense.name }}
                  </p>

                  <Badge
                    variant="outline"
                    class="border-blue-100 bg-blue-50/70 font-medium text-[#2457B8]"
                  >
                    {{ expense.category }}
                  </Badge>
                </div>

                <p class="mt-1 line-clamp-2 text-sm text-slate-500">
                  {{ expense.description || 'No description' }}
                </p>

                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                  <span class="inline-flex items-center gap-1">
                    <CalendarDays class="size-3.5" />
                    {{ formatDate(expense.expense_date) }}
                  </span>

                  <span
                    v-if="expense.payment_method"
                    class="inline-flex items-center gap-1"
                  >
                    <CreditCard class="size-3.5" />
                    {{ expense.payment_method }}
                  </span>
                </div>
              </div>
            </div>

            <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3 sm:justify-end sm:border-0 sm:pt-0">
              <div class="sm:text-right">
                <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">
                  Expense Amount
                </p>
                <p class="mt-0.5 text-base font-bold tabular-nums text-[#172B67]">
                  {{ money(expense.amount) }}
                </p>
              </div>

              <div class="flex shrink-0 items-center gap-1.5">
                <Button
                  type="button"
                  variant="outline"
                  size="icon"
                  class="size-9 border-slate-200 text-slate-500 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                  :aria-label="`View ${expense.name}`"
                  @click="openDetails(expense)"
                >
                  <Eye class="size-4" />
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="icon"
                  class="size-9 border-slate-200 text-slate-500 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                  :aria-label="`Edit ${expense.name}`"
                  @click="openEdit(expense)"
                >
                  <Pencil class="size-4" />
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="icon"
                  class="size-9 border-red-100 text-red-500 hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                  :aria-label="isDeleting && pendingDeleteId === expense.id ? `Deleting ${expense.name}` : `Delete ${expense.name}`"
                  :aria-busy="isDeleting && pendingDeleteId === expense.id"
                  :disabled="isDeleting"
                  @click="confirmDelete(expense)"
                >
                  <LoaderCircle
                    v-if="isDeleting && pendingDeleteId === expense.id"
                    class="size-4 animate-spin motion-reduce:animate-none"
                  />
                  <Trash2 v-else class="size-4" />
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Pagination -->
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">
          Showing page
          <span class="font-semibold text-slate-700">{{ currentPage }}</span>
          of
          <span class="font-semibold text-slate-700">{{ lastPage }}</span>
          <span class="mx-1 text-slate-300">·</span>
          {{ totalExpenses.toLocaleString('en-US') }} expenses
        </p>

        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            class="gap-1.5 border-slate-200"
            :disabled="currentPage <= 1 || isLoading"
            @click="fetchExpenses(currentPage - 1)"
          >
            <ChevronLeft class="size-4" />
            Previous
          </Button>

          <Button
            variant="outline"
            size="sm"
            class="gap-1.5 border-slate-200"
            :disabled="currentPage >= lastPage || isLoading"
            @click="fetchExpenses(currentPage + 1)"
          >
            Next
            <ChevronRight class="size-4" />
          </Button>
        </div>
      </div>
    </template>

    <!-- Add / Edit Expense Dialog -->
    <Dialog
      :open="formOpen"
      @update:open="!isSaving && !isConfirming && (formOpen = $event)"
    >
      <DialogContent
        class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-xl"
      >
        <!-- Fixed Header -->
        <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5 text-left">
          <div class="flex items-center gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
              <ReceiptText class="size-5" />
            </div>

            <div class="min-w-0">
              <DialogTitle class="text-lg font-bold text-[#172B67]">
                {{ editingId === null ? 'Add Expense' : 'Edit Expense' }}
              </DialogTitle>

              <DialogDescription class="mt-1 text-sm">
                {{
                  editingId === null
                    ? 'Enter the details of your new expense.'
                    : 'Update the information of this expense.'
                }}
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <!-- Scrollable Content -->
        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-6 py-5">
          <Alert
            v-if="formError"
            variant="destructive"
            class="border-red-200 bg-red-50"
          >
            <AlertCircle class="size-4" />
            <AlertTitle>Unable to save expense</AlertTitle>
            <AlertDescription>{{ formError }}</AlertDescription>
          </Alert>

          <form
            id="expense-form"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="submitForm"
          >
            <div class="space-y-1.5">
              <label
                for="expense-name"
                class="text-sm font-medium text-slate-700"
              >
                Expense Name
                <span class="text-red-500">*</span>
              </label>

              <Input
                id="expense-name"
                v-model="form.name"
                maxlength="150"
                placeholder="e.g. Office supplies"
                required
                class="h-10"
              />
            </div>

            <div class="space-y-1.5">
              <label
                for="expense-category"
                class="text-sm font-medium text-slate-700"
              >
                Category
                <span class="text-red-500">*</span>
              </label>

              <Input
                id="expense-category"
                v-model="form.category"
                maxlength="100"
                placeholder="e.g. Supplies"
                required
                class="h-10"
              />
            </div>

            <div class="space-y-1.5">
              <label
                for="expense-amount"
                class="text-sm font-medium text-slate-700"
              >
                Amount (IDR)
                <span class="text-red-500">*</span>
              </label>

              <Input
                id="expense-amount"
                v-model="form.amount"
                type="number"
                min="0.01"
                step="0.01"
                placeholder="0.00"
                required
                class="h-10"
              />
            </div>

            <div class="space-y-1.5">
              <label
                for="expense-date"
                class="text-sm font-medium text-slate-700"
              >
                Expense Date
                <span class="text-red-500">*</span>
              </label>

              <Input
                id="expense-date"
                v-model="form.expense_date"
                type="date"
                required
                class="h-10"
              />
            </div>

            <div class="space-y-1.5">
              <label
                for="expense-payment"
                class="text-sm font-medium text-slate-700"
              >
                Payment Method
              </label>

              <Input
                id="expense-payment"
                v-model="form.payment_method"
                maxlength="50"
                placeholder="e.g. Cash, Transfer"
                class="h-10"
              />

              <p class="text-xs text-slate-400">
                Optional
              </p>
            </div>

            <div class="space-y-1.5">
              <label
                for="expense-receipt"
                class="text-sm font-medium text-slate-700"
              >
                Receipt Reference
              </label>

              <Input
                id="expense-receipt"
                v-model="form.receipt_image"
                maxlength="255"
                placeholder="Receipt URL or reference"
                class="h-10"
              />

              <p class="text-xs text-slate-400">
                Optional
              </p>
            </div>

            <div class="space-y-1.5 sm:col-span-2">
              <label
                for="expense-description"
                class="text-sm font-medium text-slate-700"
              >
                Description
              </label>

              <Textarea
                id="expense-description"
                v-model="form.description"
                maxlength="16000"
                placeholder="Add additional information about this expense..."
                class="min-h-28 resize-y"
              />

              <p class="text-right text-xs text-slate-400">
                {{ form.description.length.toLocaleString('en-US') }} / 16,000
              </p>
            </div>
          </form>
        </div>

        <!-- Fixed Footer -->
        <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
          <Button
            type="button"
            variant="outline"
            class="border-slate-200"
            :disabled="isSaving || isConfirming"
            @click="formOpen = false"
          >
            Cancel
          </Button>

          <Button
            type="submit"
            form="expense-form"
            class="gap-2 bg-[#2457B8] hover:bg-[#1D489A]"
            :disabled="!formValid || isSaving || isConfirming"
            :aria-busy="isSaving"
          >
            <LoaderCircle
              v-if="isSaving"
              class="size-4 animate-spin motion-reduce:animate-none"
            />

            <Plus v-else-if="editingId === null" class="size-4" />
            <Pencil v-else class="size-4" />

            {{
              isSaving
                ? 'Saving...'
                : editingId === null
                  ? 'Create Expense'
                  : 'Save Changes'
            }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Expense Details Dialog -->
    <Dialog v-model:open="detailOpen">
      <DialogContent
        class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg"
      >
        <!-- Fixed Header -->
        <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5 text-left">
          <div class="flex items-center gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
              <ReceiptText class="size-5" />
            </div>

            <div>
              <DialogTitle class="text-lg font-bold text-[#172B67]">
                Expense Details
              </DialogTitle>

              <DialogDescription class="mt-1 text-sm">
                Detailed information about this expense.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <!-- Scrollable Content -->
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-6 py-5">
          <div
            v-if="detailLoading"
            class="flex items-center justify-center py-16 text-sm text-slate-500"
          >
            <LoaderCircle class="mr-2 size-5 animate-spin text-[#2457B8]" />
            Loading expense...
          </div>

          <Alert
            v-else-if="detailError"
            variant="destructive"
            class="border-red-200 bg-red-50"
          >
            <AlertCircle class="size-4" />
            <AlertTitle>Unable to load expense</AlertTitle>
            <AlertDescription>{{ detailError }}</AlertDescription>
          </Alert>

          <template v-else-if="detail">
            <!-- Expense Name -->
            <div class="rounded-xl border border-blue-100 bg-gradient-to-br from-blue-50/80 to-white p-4">
              <p class="text-xs font-medium uppercase tracking-wider text-slate-500">
                Expense Name
              </p>

              <p class="mt-1.5 text-lg font-bold text-[#172B67]">
                {{ detail.name }}
              </p>

              <Badge
                variant="outline"
                class="mt-2 border-blue-100 bg-white text-[#2457B8]"
              >
                {{ detail.category }}
              </Badge>
            </div>

            <!-- Amount -->
            <div class="rounded-xl border border-slate-200 p-4">
              <p class="text-xs font-medium uppercase tracking-wider text-slate-400">
                Total Expense
              </p>

              <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
                {{ money(detail.amount) }}
              </p>
            </div>

            <!-- Information Grid -->
            <div class="grid gap-3 sm:grid-cols-2">
              <div class="rounded-lg border border-slate-200 p-3.5">
                <div class="flex items-center gap-2 text-slate-400">
                  <CalendarDays class="size-4" />
                  <p class="text-xs font-medium">Expense Date</p>
                </div>

                <p class="mt-2 text-sm font-semibold text-slate-700">
                  {{ formatDate(detail.expense_date) }}
                </p>
              </div>

              <div
                v-if="detail.payment_method"
                class="rounded-lg border border-slate-200 p-3.5"
              >
                <div class="flex items-center gap-2 text-slate-400">
                  <CreditCard class="size-4" />
                  <p class="text-xs font-medium">Payment Method</p>
                </div>

                <p class="mt-2 text-sm font-semibold text-slate-700">
                  {{ detail.payment_method }}
                </p>
              </div>
            </div>

            <!-- Description -->
            <div
              v-if="detail.description"
              class="rounded-lg border border-slate-200 p-4"
            >
              <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Description
              </p>

              <p class="mt-2 whitespace-pre-wrap text-sm leading-relaxed text-slate-600">
                {{ detail.description }}
              </p>
            </div>

            <!-- Receipt Reference -->
            <div
              v-if="detail.receipt_image"
              class="rounded-lg border border-slate-200 p-4"
            >
              <div class="flex items-center gap-2 text-slate-400">
                <FileImage class="size-4" />
                <p class="text-xs font-semibold uppercase tracking-wider">
                  Receipt Reference
                </p>
              </div>

              <p class="mt-2 break-all text-sm text-slate-600">
                {{ detail.receipt_image }}
              </p>
            </div>

            <!-- Timestamps -->
            <div class="rounded-lg bg-slate-50 px-4 py-3">
              <div class="flex flex-col gap-2 text-xs text-slate-500 sm:flex-row sm:justify-between">
                <p>
                  Created:
                  <span class="font-medium text-slate-700">
                    {{ formatDate(detail.created_at) }}
                  </span>
                </p>

                <p>
                  Updated:
                  <span class="font-medium text-slate-700">
                    {{ formatDate(detail.updated_at) }}
                  </span>
                </p>
              </div>
            </div>
          </template>
        </div>

        <!-- Fixed Footer -->
        <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
          <Button
            v-if="detail"
            variant="outline"
            class="gap-2 border-slate-200"
            @click="editFromDetails"
          >
            <Pencil class="size-4" />
            Edit
          </Button>

          <Button
            variant="outline"
            class="border-slate-200"
            @click="detailOpen = false"
          >
            Close
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
