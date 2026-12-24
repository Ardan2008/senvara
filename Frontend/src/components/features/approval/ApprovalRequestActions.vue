<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { AlertCircle, Check, LoaderCircle, ShieldCheck, X } from 'lucide-vue-next'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { useApprovalRequestSync } from '@/composables/useApprovalRequestSync'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'
import { approveApprovalRequest, getApprovalRequest, rejectApprovalRequest } from '@/services/approvalRequests'
import type { ApprovalRequest } from '@/types/approval'

const props = defineProps<{ request: ApprovalRequest; refreshOnMount?: boolean }>()
const emit = defineEmits<{ updated: [request: ApprovalRequest]; 'decision-completed': [] }>()

const current = ref<ApprovalRequest>({ ...props.request })
const { confirm } = useConfirm()
const notify = useNotification()
const confirming = ref(false)
const actionPending = ref<'approve' | 'reject' | null>(null)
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
    if (status === 401) return ''
    if (status === 403) return 'You do not have permission to decide this request.'
    if (status === 409) return 'This request was already finalized or the product changed. The latest status has been refreshed.'
    if (status === 422) return 'The request could not be validated. Review the details and refresh the request.'
    if (status === 404) return 'This approval request is no longer available.'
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
  if (loading.value || refreshing.value || confirming.value || current.value.status !== 'pending') return
  errorMessage.value = ''
  refreshing.value = true
  let requestLoaded = false
  try {
    current.value = await getApprovalRequest(current.value.id)
    requestLoaded = true
    approvalSync.publish(current.value)
    emit('updated', current.value)
    if (current.value.status !== 'pending') {
      errorMessage.value = 'This request has already been finalized.'
      return
    }
  } catch (error) {
    errorMessage.value = errorText(error)
  } finally {
    refreshing.value = false
  }

  if (!requestLoaded || current.value.status !== 'pending' || errorMessage.value) return
  confirming.value = true
  let confirmed = false
  try {
    confirmed = await confirm({
      title: action === 'approve' ? 'Approve this action?' : 'Reject this request?',
      description: action === 'approve'
        ? 'Approval applies the exact proposed change to the product.'
        : 'Rejecting this request leaves product data unchanged.',
      confirmLabel: action === 'approve' ? 'Confirm approval' : 'Confirm rejection',
      cancelLabel: 'Cancel',
      variant: action === 'reject' ? 'destructive' : 'default',
      summary: [
        `Product: ${current.value.product_name}`,
        `Action: ${actionLabel.value}`,
        `Change: ${nextActionText.value}`,
        `Reason: ${current.value.reason}`,
      ].join(' · '),
    })
  } finally {
    confirming.value = false
  }
  if (confirmed) await confirmAction(action)
}

async function confirmAction(action: 'approve' | 'reject') {
  if (loading.value || current.value.status !== 'pending') return
  loading.value = true
  actionPending.value = action
  errorMessage.value = ''
  try {
    const updated = action === 'approve'
      ? await approveApprovalRequest(current.value.id)
      : await rejectApprovalRequest(current.value.id)
    current.value = updated
    approvalSync.publish(updated)
    notify.success(action === 'approve' ? 'Approval recorded successfully.' : 'Request rejected successfully.')
    try {
      current.value = await getApprovalRequest(current.value.id)
      approvalSync.publish(current.value)
    } catch {
      // Keep the authoritative response returned by the decision endpoint.
    }
    emit('updated', current.value)
    emit('decision-completed')
  } catch (error) {
    if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error(errorText(error))
    }
    try {
      current.value = await getApprovalRequest(current.value.id)
      approvalSync.publish(current.value)
      emit('updated', current.value)
    } catch {
      // Keep the local request unchanged when refresh also fails.
    }
  } finally {
    loading.value = false
    actionPending.value = null
  }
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
      <Button type="button" size="sm" class="gap-2 bg-emerald-700 hover:bg-emerald-800" :disabled="loading || refreshing || confirming" :aria-busy="actionPending === 'approve'" @click.stop="openConfirmation('approve')"><LoaderCircle v-if="actionPending === 'approve'" class="size-4 animate-spin motion-reduce:animate-none" /><Check v-else class="size-4" />Approve action</Button>
      <Button type="button" variant="outline" size="sm" class="gap-2 border-red-200 text-red-700 hover:bg-red-50" :disabled="loading || refreshing || confirming" :aria-busy="actionPending === 'reject'" @click.stop="openConfirmation('reject')"><LoaderCircle v-if="actionPending === 'reject'" class="size-4 animate-spin motion-reduce:animate-none" /><X v-else class="size-4" />Reject request</Button>
    </div>
  </div>
</template>
