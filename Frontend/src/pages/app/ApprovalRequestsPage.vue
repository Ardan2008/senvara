<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { useRoute, useRouter } from 'vue-router'
import { AlertCircle, ClipboardCheck, LoaderCircle, RefreshCw, SlidersHorizontal } from 'lucide-vue-next'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { activeConfirmation } from '@/composables/useConfirm'
import ApprovalRequestActions from '@/components/features/approval/ApprovalRequestActions.vue'
import { getApprovalRequest, getApprovalRequests } from '@/services/approvalRequests'
import type { ApprovalActionType, ApprovalRequest, ApprovalRequestStatus } from '@/types/approval'

const requests = ref<ApprovalRequest[]>([])
const statusFilter = ref<ApprovalRequestStatus | ''>('')
const actionFilter = ref<ApprovalActionType | ''>('')
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(false)
const errorMessage = ref('')
const selected = ref<ApprovalRequest | null>(null)
const detailsLoading = ref(false)
const detailsError = ref('')
const route = useRoute()
const router = useRouter()
const confirmationActive = computed(() => activeConfirmation.value !== null)
let requestVersion = 0

const hasFilters = computed(() => statusFilter.value !== '' || actionFilter.value !== '')

function formatValue(request: ApprovalRequest, value: string) {
  const number = Number(value)
  if (!Number.isFinite(number)) return value
  if (request.action_type === 'stock_adjustment') return `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(number)} units`
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(number)
}

function formatDate(value: string) {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(date)
}

function statusStyle(status: ApprovalRequestStatus) {
  return {
    pending: 'border-amber-200 bg-amber-50 text-amber-800',
    approved: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    rejected: 'border-red-200 bg-red-50 text-red-800',
  }[status]
}

function apiError(error: unknown) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return ''
    if (error.response?.status === 429) return 'Too many requests. Wait a moment and try again.'
    if (error.response?.status && error.response.status >= 500) return 'The server could not load approval requests. Please try again.'
  }
  return 'Unable to load approval requests. Check your connection and try again.'
}

async function loadRequests() {
  const version = ++requestVersion
  loading.value = true
  errorMessage.value = ''
  try {
    const result = await getApprovalRequests({
      page: page.value,
      per_page: 20,
      status: statusFilter.value,
      action_type: actionFilter.value,
    })
    if (version !== requestVersion) return
    requests.value = result.data
    page.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    if (version !== requestVersion) return
    errorMessage.value = apiError(error)
    requests.value = []
  } finally {
    if (version === requestVersion) loading.value = false
  }
}

async function loadRequestDetails(id: number) {
  selected.value = null
  detailsLoading.value = true
  detailsError.value = ''
  try {
    selected.value = await getApprovalRequest(id)
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 404) {
      detailsError.value = 'This approval request is unavailable or no longer exists.'
    } else {
      detailsError.value = apiError(error)
    }
  } finally {
    detailsLoading.value = false
  }
}

async function openDetails(request: ApprovalRequest) {
  detailsError.value = ''
  await router.replace({
    path: '/app/approval-requests',
    query: { ...route.query, request: String(request.id) },
  })
}

async function handleDetailsOpenChange(open: boolean) {
  if (open) return
  if (confirmationActive.value) return
  selected.value = null
  detailsError.value = ''
  if (route.query.request !== undefined) {
    const query = { ...route.query }
    delete query.request
    await router.replace({ path: '/app/approval-requests', query })
  }
}

function onRequestUpdated(updated: ApprovalRequest) {
  const index = requests.value.findIndex(request => request.id === updated.id)
  if (index >= 0) {
    const matchesStatus = statusFilter.value === '' || statusFilter.value === updated.status
    const matchesAction = actionFilter.value === '' || actionFilter.value === updated.action_type
    if (matchesStatus && matchesAction) {
      requests.value[index] = updated
    } else {
      requests.value.splice(index, 1)
      total.value = Math.max(0, total.value - 1)
      if (requests.value.length === 0 && page.value > 1) {
        page.value -= 1
        void loadRequests()
      }
    }
  }
  if (selected.value?.id === updated.id) selected.value = updated
}

function onDecisionCompleted() {
  void loadRequests()
}

function clearFilters() {
  statusFilter.value = ''
  actionFilter.value = ''
}

function changePage(delta: number) {
  const next = page.value + delta
  if (next < 1 || next > lastPage.value || loading.value) return
  page.value = next
  void loadRequests()
}

watch([statusFilter, actionFilter], () => {
  page.value = 1
  void loadRequests()
})
watch(() => route.query.request, value => {
  if (value === undefined) {
    detailsError.value = ''
    return
  }
  const rawId = Array.isArray(value) ? value[0] : value
  if (!rawId || !/^\d+$/.test(rawId) || !Number.isSafeInteger(Number(rawId)) || Number(rawId) < 1) {
    selected.value = null
    detailsError.value = 'This approval request link is invalid.'
    return
  }
  void loadRequestDetails(Number(rawId))
}, { immediate: true })
onMounted(() => { void loadRequests() })
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <div class="flex items-center gap-2 text-[#2457B8]"><ClipboardCheck class="size-5" /><h1 class="text-xl font-bold tracking-tight text-[#172B67]">Approval Requests</h1></div>
        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">Review proposed product price and stock changes. Pending requests do not change products until you approve them.</p>
      </div>
      <Button type="button" variant="outline" class="gap-2" :disabled="loading" @click="loadRequests"><RefreshCw class="size-4" :class="loading ? 'animate-spin' : ''" />Refresh</Button>
    </header>

    <section class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-end">
      <label class="grid gap-1.5 text-xs font-semibold text-slate-600">Status
        <select v-model="statusFilter" class="h-10 min-w-40 rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]">
          <option value="">All statuses</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
        </select>
      </label>
      <label class="grid gap-1.5 text-xs font-semibold text-slate-600">Action type
        <select v-model="actionFilter" class="h-10 min-w-48 rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8]">
          <option value="">All action types</option><option value="price_adjustment">Price adjustment</option><option value="stock_adjustment">Stock adjustment</option>
        </select>
      </label>
      <Button v-if="hasFilters" type="button" variant="ghost" class="gap-2 sm:mb-0.5" @click="clearFilters"><SlidersHorizontal class="size-4" />Clear filters</Button>
      <span class="text-xs text-slate-400 sm:ml-auto">{{ total }} {{ total === 1 ? 'request' : 'requests' }}</span>
    </section>

    <Alert v-if="errorMessage" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to load requests</AlertTitle><AlertDescription class="flex flex-wrap items-center justify-between gap-3">{{ errorMessage }}<Button type="button" variant="outline" size="sm" @click="loadRequests">Retry</Button></AlertDescription></Alert>
    <Alert v-if="route.query.request !== undefined && detailsError" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to open approval request</AlertTitle><AlertDescription>{{ detailsError }}</AlertDescription></Alert>
    <div v-if="route.query.request !== undefined && detailsLoading" class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500" role="status"><LoaderCircle class="size-4 animate-spin" />Loading approval request...</div>

    <section v-else-if="loading" class="grid gap-3" aria-label="Loading approval requests" aria-busy="true">
      <div v-for="n in 4" :key="n" class="animate-pulse rounded-xl border border-slate-200 bg-white p-4"><div class="h-4 w-44 rounded bg-slate-100" /><div class="mt-3 h-3 w-full max-w-lg rounded bg-slate-100" /><div class="mt-3 h-3 w-32 rounded bg-slate-100" /></div>
    </section>

    <section v-else-if="requests.length === 0" class="rounded-xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center">
      <ClipboardCheck class="mx-auto size-8 text-slate-300" /><h2 class="mt-3 font-semibold text-[#172B67]">{{ hasFilters ? 'No matching approval requests' : 'No approval requests yet' }}</h2><p class="mt-1 text-sm text-slate-500">{{ hasFilters ? 'Try clearing or changing the filters.' : 'AI proposals and other pending actions will appear here for your review.' }}</p><Button v-if="hasFilters" type="button" variant="outline" size="sm" class="mt-4" @click="clearFilters">Clear filters</Button>
    </section>

    <section v-else class="space-y-3">
      <article v-for="request in requests" :key="request.id" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <button type="button" class="min-w-0 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] focus-visible:ring-offset-2" :aria-label="`View request for ${request.product_name}`" @click="openDetails(request)">
            <span class="flex flex-wrap items-center gap-2"><span class="truncate font-semibold text-[#172B67]">{{ request.product_name }}</span><span class="rounded-full border px-2 py-0.5 text-[11px] font-semibold capitalize" :class="statusStyle(request.status)">{{ request.status }}</span></span>
            <span class="mt-1 block text-xs text-slate-500">{{ request.action_type === 'price_adjustment' ? 'Price adjustment' : 'Stock adjustment' }} · {{ formatDate(request.created_at) }}</span>
          </button>
          <Button type="button" variant="outline" size="sm" class="shrink-0" @click="openDetails(request)">View details</Button>
        </div>
        <div class="mt-3 grid gap-3 rounded-lg bg-slate-50 p-3 text-sm sm:grid-cols-2">
          <div><p class="text-xs text-slate-500">Current value</p><p class="mt-0.5 font-medium text-slate-800">{{ formatValue(request, request.current_value) }}</p></div>
          <div><p class="text-xs text-slate-500">Proposed value</p><p class="mt-0.5 font-semibold text-[#172B67]">{{ formatValue(request, request.proposed_value) }}</p></div>
          <p class="break-words text-xs leading-5 text-slate-600 sm:col-span-2"><span class="font-medium">Reason:</span> {{ request.reason }}</p>
        </div>
        <ApprovalRequestActions :request="request" @updated="onRequestUpdated" @decision-completed="onDecisionCompleted" />
      </article>
    </section>

    <footer v-if="!errorMessage && total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4 text-sm text-slate-500">
      <span>Page {{ page }} of {{ lastPage }}</span><div class="flex gap-2"><Button type="button" variant="outline" size="sm" :disabled="page <= 1 || loading" @click="changePage(-1)">Previous</Button><Button type="button" variant="outline" size="sm" :disabled="page >= lastPage || loading" @click="changePage(1)">Next</Button></div>
    </footer>

    <Dialog :open="selected !== null" @update:open="handleDetailsOpenChange">
      <DialogContent class="max-h-[85vh] overflow-y-auto">
        <DialogHeader><DialogTitle>Approval request details</DialogTitle><DialogDescription>Current request data from your account.</DialogDescription></DialogHeader>
        <div v-if="detailsLoading" class="flex items-center justify-center py-8 text-sm text-slate-500"><LoaderCircle class="mr-2 size-4 animate-spin" />Loading request...</div>
        <Alert v-else-if="detailsError" variant="destructive"><AlertCircle class="size-4" /><AlertDescription>{{ detailsError }}</AlertDescription></Alert>
        <div v-else-if="selected" class="space-y-3 text-sm">
          <div><p class="text-xs text-slate-500">Product</p><p class="font-semibold text-[#172B67]">{{ selected.product_name }}</p></div>
          <div><p class="text-xs text-slate-500">Action</p><p>{{ selected.action_type === 'price_adjustment' ? 'Price adjustment' : 'Stock adjustment' }}</p></div>
          <div class="grid grid-cols-2 gap-3"><div><p class="text-xs text-slate-500">Current value</p><p>{{ formatValue(selected, selected.current_value) }}</p></div><div><p class="text-xs text-slate-500">Proposed value</p><p class="font-semibold">{{ formatValue(selected, selected.proposed_value) }}</p></div></div>
          <div><p class="text-xs text-slate-500">Reason</p><p class="whitespace-pre-wrap break-words">{{ selected.reason }}</p></div>
          <div><p class="text-xs text-slate-500">Created</p><p>{{ formatDate(selected.created_at) }}</p></div>
          <ApprovalRequestActions :request="selected" @updated="onRequestUpdated" @decision-completed="onDecisionCompleted" />
        </div>
      </DialogContent>
    </Dialog>
  </div>
</template>
