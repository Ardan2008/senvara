<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import { AlertCircle, ChevronLeft, ChevronRight, Eye, LoaderCircle, Pencil, Plus, ReceiptText, RefreshCw, Search, Trash2, X } from 'lucide-vue-next'
import { createExpense, deleteExpense, getExpense, getExpenses, updateExpense } from '@/services/expenses'
import type { Expense, ExpensePayload } from '@/types/expense'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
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
const form = reactive({ name: '', category: '', description: '', amount: '', expense_date: new Date().toISOString().slice(0, 10), payment_method: '', receipt_image: '' })
const formValid = computed(() => form.name.trim().length > 0 && form.name.trim().length <= 150 && form.category.trim().length > 0 && form.category.trim().length <= 100 && Number.isFinite(Number(form.amount)) && Number(form.amount) > 0 && /^\d+(\.\d{1,2})?$/.test(form.amount) && Boolean(form.expense_date) && form.description.length <= 16000 && form.payment_method.length <= 50 && form.receipt_image.length <= 255)

const detailOpen = ref(false)
const detail = ref<Expense | null>(null)
const detailLoading = ref(false)
const detailError = ref('')
let detailVersion = 0
const isDeleting = ref(false)
const pendingDeleteId = ref<number | null>(null)

function money(value: string | number) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value) || 0)
}
function formatDate(value: string) {
  const date = new Date(`${value.slice(0, 10)}T00:00:00`)
  return Number.isNaN(date.getTime()) ? 'Unavailable' : new Intl.DateTimeFormat('en-US', { dateStyle: 'medium' }).format(date)
}
function errorText(error: unknown, fallback: string) {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data
    const errors = data?.errors as Record<string, string[]> | undefined
    const first = errors ? Object.values(errors).flat()[0] : undefined
    if (error.response?.status === 401) return ''
    if (error.response?.status === 404) return 'This expense could not be found. Refresh the list and try again.'
    if (error.response?.status === 422) return first || 'Please review the expense details and try again.'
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
      ...(search.value.trim() ? { search: search.value.trim() } : {}),
      ...(categoryFilter.value.trim() ? { category: categoryFilter.value.trim() } : {}),
      ...(startDate.value ? { start_date: startDate.value } : {}),
      ...(endDate.value ? { end_date: endDate.value } : {}),
    })
    if (version !== fetchVersion) return
    expenses.value = result.data.data
    currentPage.value = result.data.current_page
    lastPage.value = result.data.last_page
    totalExpenses.value = result.data.total
  } catch (error) {
    if (version !== fetchVersion) return
    listError.value = errorText(error, 'Unable to load expenses. Please try again.')
    expenses.value = []
    totalExpenses.value = 0
    currentPage.value = 1
    lastPage.value = 1
  } finally { if (version === fetchVersion) isLoading.value = false }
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
  form.amount = expense.amount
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
    if (isEdit && editingId.value !== null) await updateExpense(editingId.value, payload)
    else await createExpense(payload)
    notify.success(isEdit ? 'Expense updated successfully.' : 'Expense added successfully.')
    formOpen.value = false
    await fetchExpenses(isEdit ? currentPage.value : 1)
    if (detail.value && editingId.value === detail.value.id) await loadDetail(detail.value.id)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    if (axios.isAxiosError(error) && error.response?.status === 422) {
      formError.value = errorText(error, 'Please review the expense details and try again.')
    } else {
      notify.error(`Unable to ${isEdit ? 'save' : 'add'} this expense. Please try again.`)
    }
  } finally { isSaving.value = false }
}
async function loadDetail(id: number) {
  const version = ++detailVersion
  detail.value = null
  detailError.value = ''
  detailLoading.value = true
  try {
    const result = await getExpense(id)
    if (version === detailVersion) detail.value = result
  } catch (error) {
    if (version === detailVersion) detailError.value = errorText(error, 'Unable to load expense details. Please try again.')
  } finally { if (version === detailVersion) detailLoading.value = false }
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
      description: 'This will permanently delete the expense record. This action cannot be undone.',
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
    const page = expenses.value.length === 1 && currentPage.value > 1 ? currentPage.value - 1 : currentPage.value
    await fetchExpenses(page)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    notify.error(errorText(error, 'Unable to delete this expense. Please try again.'))
  } finally {
    isDeleting.value = false
    pendingDeleteId.value = null
  }
}
onMounted(() => { fetchExpenses() })
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div><h2 class="text-2xl font-bold tracking-tight text-[#172B67]">Expenses</h2><p class="mt-1 text-sm text-slate-500">Track and manage your business expenses.</p></div>
      <div class="flex flex-wrap gap-2"><Button class="gap-2" @click="openCreate"><Plus class="size-4" /> Add Expense</Button><Button variant="outline" class="gap-2" :disabled="isLoading" @click="fetchExpenses(currentPage)"><RefreshCw class="size-4" :class="{ 'animate-spin': isLoading }" /> Refresh</Button></div>
    </div>
    <Card><CardContent class="p-4"><form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="fetchExpenses(1)">
      <div class="relative lg:col-span-2"><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><Input v-model="search" class="pl-9" placeholder="Search expense name" aria-label="Search expense name" /></div>
      <Input v-model="categoryFilter" placeholder="Category" aria-label="Filter by category" />
      <Input v-model="startDate" type="date" aria-label="Start date" />
      <Input v-model="endDate" type="date" aria-label="End date" />
      <div class="flex gap-2 sm:col-span-2 lg:col-span-5"><Button type="submit" variant="outline" :disabled="isLoading">Apply Filters</Button><Button type="button" variant="ghost" @click="clearFilters"><X class="mr-1 size-4" /> Clear Filters</Button></div>
    </form></CardContent></Card>

    <Alert v-if="listError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load expenses</AlertTitle><AlertDescription>{{ listError }}</AlertDescription></Alert>
    <div v-else-if="isLoading" class="flex items-center justify-center rounded-xl border border-dashed border-slate-200 bg-white py-16 text-sm text-slate-500"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading expenses...</div>
    <div v-else-if="expenses.length === 0" class="rounded-xl border border-dashed border-slate-200 bg-white px-6 py-16 text-center"><ReceiptText class="mx-auto size-9 text-slate-300" /><h3 class="mt-3 font-semibold text-[#172B67]">No expenses found</h3><p class="mt-1 text-sm text-slate-500">{{ search || categoryFilter || startDate || endDate ? 'Try adjusting or clearing your filters.' : 'Your expense records will appear here.' }}</p></div>
    <template v-else>
      <div class="grid gap-3"><Card v-for="expense in expenses" :key="expense.id" class="transition-shadow hover:shadow-sm"><CardContent class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
        <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><p class="font-semibold text-[#172B67]">{{ expense.name }}</p><Badge variant="outline">{{ expense.category }}</Badge></div><p class="mt-1 line-clamp-2 text-sm text-slate-500">{{ expense.description || 'No description' }}</p><p class="mt-1 text-xs text-slate-500">{{ formatDate(expense.expense_date) }}<span v-if="expense.payment_method"> · {{ expense.payment_method }}</span></p></div>
        <div class="flex items-center justify-between gap-3 sm:justify-end"><p class="font-bold text-[#172B67]">{{ money(expense.amount) }}</p><div class="flex gap-1"><Button type="button" variant="outline" size="icon" :aria-label="`View ${expense.name}`" @click="openDetails(expense)"><Eye class="size-4" /></Button><Button type="button" variant="outline" size="icon" :aria-label="`Edit ${expense.name}`" @click="openEdit(expense)"><Pencil class="size-4" /></Button><Button type="button" variant="outline" size="icon" class="border-red-200 text-red-600 hover:bg-red-50" :aria-label="isDeleting && pendingDeleteId === expense.id ? `Deleting ${expense.name}` : `Delete ${expense.name}`" :aria-busy="isDeleting && pendingDeleteId === expense.id" :disabled="isDeleting" @click="confirmDelete(expense)"><LoaderCircle v-if="isDeleting && pendingDeleteId === expense.id" class="size-4 animate-spin motion-reduce:animate-none" /><Trash2 v-else class="size-4" /></Button></div></div>
      </CardContent></Card></div>
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-5 sm:flex-row sm:items-center sm:justify-between"><p class="text-sm text-slate-500">Page {{ currentPage }} of {{ lastPage }} · {{ totalExpenses.toLocaleString('en-US') }} expenses</p><div class="flex gap-2"><Button variant="outline" size="sm" :disabled="currentPage <= 1 || isLoading" @click="fetchExpenses(currentPage - 1)"><ChevronLeft class="mr-1 size-4" /> Previous</Button><Button variant="outline" size="sm" :disabled="currentPage >= lastPage || isLoading" @click="fetchExpenses(currentPage + 1)">Next <ChevronRight class="ml-1 size-4" /></Button></div></div>
    </template>

    <Dialog :open="formOpen" @update:open="!isSaving && !isConfirming && (formOpen = $event)"><DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl"><DialogHeader><DialogTitle>{{ editingId === null ? 'Add Expense' : 'Edit Expense' }}</DialogTitle><DialogDescription>{{ editingId === null ? 'Enter the expense details.' : 'Update the expense details.' }}</DialogDescription></DialogHeader>
      <Alert v-if="formError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to save expense</AlertTitle><AlertDescription>{{ formError }}</AlertDescription></Alert>
      <form id="expense-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="submitForm">
        <div><label for="expense-name" class="mb-1.5 block text-sm font-medium">Name</label><Input id="expense-name" v-model="form.name" maxlength="150" required /></div>
        <div><label for="expense-category" class="mb-1.5 block text-sm font-medium">Category</label><Input id="expense-category" v-model="form.category" maxlength="100" placeholder="e.g. Supplies" required /></div>
        <div><label for="expense-amount" class="mb-1.5 block text-sm font-medium">Amount (IDR)</label><Input id="expense-amount" v-model="form.amount" type="number" min="0.01" step="0.01" required /></div>
        <div><label for="expense-date" class="mb-1.5 block text-sm font-medium">Date</label><Input id="expense-date" v-model="form.expense_date" type="date" required /></div>
        <div><label for="expense-payment" class="mb-1.5 block text-sm font-medium">Payment method (optional)</label><Input id="expense-payment" v-model="form.payment_method" maxlength="50" /></div>
        <div><label for="expense-receipt" class="mb-1.5 block text-sm font-medium">Receipt reference (optional)</label><Input id="expense-receipt" v-model="form.receipt_image" maxlength="255" placeholder="Receipt URL or reference" /></div>
        <div class="sm:col-span-2"><label for="expense-description" class="mb-1.5 block text-sm font-medium">Description (optional)</label><Textarea id="expense-description" v-model="form.description" maxlength="16000" /></div>
      </form><DialogFooter><Button type="button" variant="outline" :disabled="isSaving || isConfirming" @click="formOpen = false">Cancel</Button><Button type="submit" form="expense-form" :disabled="!formValid || isSaving" :aria-busy="isSaving"><LoaderCircle v-if="isSaving" class="mr-2 size-4 animate-spin motion-reduce:animate-none" />{{ isSaving ? 'Saving...' : 'Save Expense' }}</Button></DialogFooter>
    </DialogContent></Dialog>

    <Dialog v-model:open="detailOpen"><DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg"><DialogHeader><DialogTitle>Expense Details</DialogTitle><DialogDescription>Expense information returned by the API.</DialogDescription></DialogHeader>
      <div v-if="detailLoading" class="flex justify-center py-12 text-sm text-slate-500"><LoaderCircle class="mr-2 size-5 animate-spin" /> Loading expense...</div>
      <Alert v-else-if="detailError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load expense</AlertTitle><AlertDescription>{{ detailError }}</AlertDescription></Alert>
      <div v-else-if="detail" class="space-y-3"><div class="rounded-lg bg-slate-50 p-4"><p class="text-xs text-slate-500">Name</p><p class="font-semibold text-[#172B67]">{{ detail.name }}</p></div><div class="grid gap-3 sm:grid-cols-2"><div class="rounded-lg border p-3"><p class="text-xs text-slate-500">Category</p><p class="font-medium">{{ detail.category }}</p></div><div class="rounded-lg border p-3"><p class="text-xs text-slate-500">Amount</p><p class="font-semibold text-[#172B67]">{{ money(detail.amount) }}</p></div><div class="rounded-lg border p-3"><p class="text-xs text-slate-500">Expense date</p><p class="font-medium">{{ formatDate(detail.expense_date) }}</p></div><div v-if="detail.payment_method" class="rounded-lg border p-3"><p class="text-xs text-slate-500">Payment method</p><p class="font-medium">{{ detail.payment_method }}</p></div></div><div v-if="detail.description" class="rounded-lg border p-4"><p class="text-xs font-semibold uppercase text-slate-500">Description</p><p class="mt-1 whitespace-pre-wrap text-sm">{{ detail.description }}</p></div><div v-if="detail.receipt_image" class="rounded-lg border p-4"><p class="text-xs font-semibold uppercase text-slate-500">Receipt reference</p><p class="mt-1 break-all text-sm">{{ detail.receipt_image }}</p></div><div class="text-xs text-slate-400">Created {{ formatDate(detail.created_at) }} · Updated {{ formatDate(detail.updated_at) }}</div></div>
      <DialogFooter><Button v-if="detail" variant="outline" class="gap-2" @click="editFromDetails"><Pencil class="size-4" /> Edit</Button><Button variant="outline" @click="detailOpen = false">Close</Button></DialogFooter>
    </DialogContent></Dialog>

  </div>
</template>
