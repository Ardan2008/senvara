<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { AlertCircle, Check, LoaderCircle, ShieldCheck, X } from 'lucide-vue-next'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { useApprovalRequestSync } from '@/composables/useApprovalRequestSync'
import { approveApprovalRequest, getApprovalRequest, rejectApprovalRequest } from '@/services/approvalRequests'
import type { ApprovalRequest } from '@/types/approval'

const props = defineProps<{ request: ApprovalRequest; refreshOnMount?: boolean }>()
const emit = defineEmits<{ updated: [request: ApprovalRequest] }>()

const current = ref<ApprovalRequest>({ ...props.request })
const confirmationAction = ref<'approve' | 'reject' | null>(null)
const loading = ref(false)
const refreshing = ref(false)
const errorMessage = ref('')
const approvalSync = useApprovalRequestSync()

watch(() => props.request, value => {
  current.value = { ...(approvalSync.latest(value.id) ?? value) }
}, { deep: true })
watch(() => approvalSync.latestById.get(props.request.id), value => {
  if (value) current.value = { ...value }
})
onMounted(() => {
  if (props.refreshOnMount) void refresh()
})

const statusClass = computed(() => ({
  pending: 'border-amber-200 bg-amber-50 text-amber-800',
  approved: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  rejected: 'border-red-200 bg-red-50 text-red-800',
}[current.value.status]))
const actionLabel = computed(() => current.value.action_type === 'price_adjustment' ? 'Price adjustment' : 'Stock adjustment')
const nextActionText = computed(() => current.value.action_type === 'price_adjustment'
  ? `${formatCurrency(current.value.current_value)} to ${formatCurrency(current.value.proposed_value)}`
  : `${formatQuantity(current.value.current_value)} to ${formatQuantity(current.value.proposed_value)}`)

function formatCurrency(value: string | number) {
  const numeric = Number(value)
  if (!Number.isFinite(numeric)) return String(value)
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(numeric)
}

function formatQuantity(value: string | number) {
  const numeric = Number(value)
  return Number.isFinite(numeric) ? `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(numeric)} units` : `${value} units`
}

function errorText(error: unknown) {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status
    if (status === 401) return 'Your session may have expired. Sign in again and retry.'
    if (status === 409) return 'This request was already finalized or the product changed. The latest status has been refreshed.'
    if (status === 422) return 'The request could not be validated. Review the details and refresh the request.'
    if (status === 429) return 'Too many requests. Wait a moment and try again.'
    if (status && status >= 500) return 'The server could not process this request. Please try again.'
  }
  return 'Unable to reach the server. Check your connection and try again.'
}

async function refresh() {
  refreshing.value = true
  try {
    current.value = await getApprovalRequest(current.value.id)
    approvalSync.publish(current.value)
    emit('updated', current.value)
  } catch (error) {
    errorMessage.value = errorText(error)
  } finally {
    refreshing.value = false
  }
}

async function openConfirmation(action: 'approve' | 'reject') {
  if (loading.value || current.value.status !== 'pending') return
  errorMessage.value = ''
  refreshing.value = true
  try {
    current.value = await getApprovalRequest(current.value.id)
    approvalSync.publish(current.value)
    emit('updated', current.value)
    if (current.value.status !== 'pending') {
      errorMessage.value = 'This request has already been finalized.'
      return
    }
    confirmationAction.value = action
  } catch (error) {
    errorMessage.value = errorText(error)
  } finally {
    refreshing.value = false
  }
}

async function confirmAction() {
  const action = confirmationAction.value
  if (!action || loading.value || current.value.status !== 'pending') return
  loading.value = true
  errorMessage.value = ''
  try {
    current.value = action === 'approve'
      ? await approveApprovalRequest(current.value.id)
      : await rejectApprovalRequest(current.value.id)
    approvalSync.publish(current.value)
    emit('updated', current.value)
    confirmationAction.value = null
  } catch (error) {
    errorMessage.value = errorText(error)
    try {
      current.value = await getApprovalRequest(current.value.id)
      approvalSync.publish(current.value)
      emit('updated', current.value)
      if (current.value.status !== 'pending') confirmationAction.value = null
    } catch {
      // Preserve the action error if refreshing the request also fails.
    }
  } finally {
    loading.value = false
  }
}

function closeConfirmation(open: boolean) {
  if (!open && !loading.value) confirmationAction.value = null
}

function replaceRequest(request: ApprovalRequest) {
  current.value = request
  approvalSync.publish(request)
  emit('updated', request)
}

defineExpose({ replaceRequest, refresh })
</script>

<template>
  <div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
      <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold capitalize" :class="statusClass">{{ current.status }}</span>
      <span class="text-xs font-medium text-slate-500">{{ actionLabel }}</span>
      <span v-if="refreshing" class="inline-flex items-center gap-1 text-xs text-slate-400" role="status"><LoaderCircle class="size-3 animate-spin" />Refreshing</span>
    </div>

    <Alert v-if="errorMessage" variant="destructive"><AlertCircle class="size-4" /><AlertDescription>{{ errorMessage }}</AlertDescription></Alert>

    <div v-if="current.status === 'pending'" class="rounded-lg border border-amber-200 bg-amber-50/70 px-3 py-2.5 text-sm text-amber-900">
      <p class="flex items-center gap-2 font-semibold"><ShieldCheck class="size-4 shrink-0" />Pending owner approval</p>
      <p class="mt-1 text-xs leading-5 text-amber-800">No product changes have been applied.</p>
    </div>

    <div v-if="current.status === 'pending'" class="flex flex-wrap gap-2">
      <Button type="button" size="sm" class="gap-2 bg-emerald-700 hover:bg-emerald-800" :disabled="loading || refreshing" @click.stop="openConfirmation('approve')"><Check class="size-4" />Approve action</Button>
      <Button type="button" variant="outline" size="sm" class="gap-2 border-red-200 text-red-700 hover:bg-red-50" :disabled="loading || refreshing" @click.stop="openConfirmation('reject')"><X class="size-4" />Reject request</Button>
    </div>

    <Dialog :open="confirmationAction !== null" @update:open="closeConfirmation">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{{ confirmationAction === 'approve' ? 'Approve this action?' : 'Reject this request?' }}</DialogTitle>
          <DialogDescription v-if="confirmationAction === 'approve'">Approval will apply the exact proposed change to the product.</DialogDescription>
          <DialogDescription v-else>Rejecting this request will leave product data unchanged.</DialogDescription>
        </DialogHeader>
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
          <p class="font-semibold text-[#172B67]">{{ current.product_name }}</p>
          <p class="mt-1 text-slate-600">{{ actionLabel }}: {{ nextActionText }}</p>
          <p class="mt-2 break-words text-xs leading-5 text-slate-500">{{ current.reason }}</p>
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" :disabled="loading" @click.stop="closeConfirmation(false)">Cancel</Button>
          <Button type="button" :variant="confirmationAction === 'reject' ? 'destructive' : 'default'" :disabled="loading" @click.stop="confirmAction"><LoaderCircle v-if="loading" class="mr-2 size-4 animate-spin" />{{ confirmationAction === 'approve' ? 'Confirm approval' : 'Confirm rejection' }}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
