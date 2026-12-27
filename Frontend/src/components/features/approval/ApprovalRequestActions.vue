<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  Check,
  LoaderCircle,
  ShieldCheck,
  X,
  RefreshCw,
  CheckCircle2,
  XCircle,
} from 'lucide-vue-next'

import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { useApprovalRequestSync } from '@/composables/useApprovalRequestSync'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'
import {
  approveApprovalRequest,
  getApprovalRequest,
  rejectApprovalRequest,
} from '@/services/approvalRequests'
import type { ApprovalRequest } from '@/types/approval'

const props = defineProps<{
  request: ApprovalRequest
  refreshOnMount?: boolean
}>()

const emit = defineEmits<{
  updated: [request: ApprovalRequest]
  'decision-completed': []
}>()

const current = ref<ApprovalRequest>({ ...props.request })

const { confirm } = useConfirm()
const notify = useNotification()
const approvalSync = useApprovalRequestSync()

const confirming = ref(false)
const actionPending = ref<'approve' | 'reject' | null>(null)
const loading = ref(false)
const refreshing = ref(false)
const errorMessage = ref('')

const statusConfig = {
  pending: {
    label: 'Pending',
    class: 'border-amber-200 bg-amber-50 text-amber-700',
    dot: 'bg-amber-500',
    icon: ShieldCheck,
  },
  approved: {
    label: 'Approved',
    class: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    dot: 'bg-emerald-500',
    icon: CheckCircle2,
  },
  rejected: {
    label: 'Rejected',
    class: 'border-red-200 bg-red-50 text-red-700',
    dot: 'bg-red-500',
    icon: XCircle,
  },
}

const statusClass = computed(() =>
  statusConfig[current.value.status]?.class ??
  'border-slate-200 bg-slate-50 text-slate-600',
)

const statusLabel = computed(() =>
  statusConfig[current.value.status]?.label ?? current.value.status,
)

const actionLabel = computed(() =>
  current.value.action_type === 'price_adjustment'
    ? 'Price adjustment'
    : 'Stock adjustment',
)

const nextActionText = computed(() =>
  current.value.action_type === 'price_adjustment'
    ? `${formatCurrency(current.value.current_value)} to ${formatCurrency(current.value.proposed_value)}`
    : `${formatQuantity(current.value.current_value)} to ${formatQuantity(current.value.proposed_value)}`,
)

function formatCurrency(value: string | number) {
  const numeric = Number(value)

  if (!Number.isFinite(numeric)) return String(value)

  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 2,
  }).format(numeric)
}

function formatQuantity(value: string | number) {
  const numeric = Number(value)

  return Number.isFinite(numeric)
    ? `${new Intl.NumberFormat('en-US', {
        maximumFractionDigits: 0,
      }).format(numeric)} units`
    : `${value} units`
}

function errorText(error: unknown) {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status

    if (status === 401) return ''
    if (status === 403) return 'You do not have permission to decide this request.'
    if (status === 409) {
      return 'This request was already finalized or the product changed. The latest status has been refreshed.'
    }
    if (status === 422) {
      return 'The request could not be validated. Review the details and refresh the request.'
    }
    if (status === 404) return 'This approval request is no longer available.'
    if (status === 429) return 'Too many requests. Wait a moment and try again.'
    if (status && status >= 500) {
      return 'The server could not process this request. Please try again.'
    }
  }

  return 'Unable to reach the server. Check your connection and try again.'
}

async function refresh() {
  const requestId = current.value?.id

  if (!requestId) {
    errorMessage.value = 'Approval request ID is unavailable.'
    return
  }

  if (refreshing.value || loading.value) return

  refreshing.value = true
  errorMessage.value = ''

  try {
    current.value = await getApprovalRequest(requestId)

    approvalSync.publish(current.value)
    emit('updated', current.value)
  } catch (error) {
    errorMessage.value = errorText(error)
  } finally {
    refreshing.value = false
  }
}

async function openConfirmation(action: 'approve' | 'reject') {
  if (
    loading.value ||
    refreshing.value ||
    confirming.value ||
    !current.value?.id ||
    current.value.status !== 'pending'
  ) {
    return
  }

  errorMessage.value = ''
  refreshing.value = true

  let requestLoaded = false

  try {
    const latestRequest = await getApprovalRequest(current.value.id)

    current.value = latestRequest
    requestLoaded = true

    approvalSync.publish(latestRequest)
    emit('updated', latestRequest)

    if (latestRequest.status !== 'pending') {
      errorMessage.value = 'This request has already been finalized.'
      return
    }
  } catch (error) {
    errorMessage.value = errorText(error)
  } finally {
    refreshing.value = false
  }

  if (
    !requestLoaded ||
    current.value.status !== 'pending' ||
    errorMessage.value
  ) {
    return
  }

  confirming.value = true

  let confirmed = false

  try {
    confirmed = await confirm({
      title: action === 'approve'
        ? 'Approve this action?'
        : 'Reject this request?',

      description: action === 'approve'
        ? 'Approval applies the exact proposed change to the product.'
        : 'Rejecting this request leaves product data unchanged.',

      confirmLabel: action === 'approve'
        ? 'Confirm approval'
        : 'Confirm rejection',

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

  if (confirmed) {
    await confirmAction(action)
  }
}

async function confirmAction(action: 'approve' | 'reject') {
  if (
    loading.value ||
    !current.value?.id ||
    current.value.status !== 'pending'
  ) {
    return
  }

  loading.value = true
  actionPending.value = action
  errorMessage.value = ''

  try {
    const updated = action === 'approve'
      ? await approveApprovalRequest(current.value.id)
      : await rejectApprovalRequest(current.value.id)

    current.value = updated
    approvalSync.publish(updated)

    notify.success(
      action === 'approve'
        ? 'Approval recorded successfully.'
        : 'Request rejected successfully.',
    )

    try {
      const latestRequest = await getApprovalRequest(updated.id)

      current.value = latestRequest
      approvalSync.publish(latestRequest)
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
      const latestRequest = await getApprovalRequest(current.value.id)

      current.value = latestRequest
      approvalSync.publish(latestRequest)
      emit('updated', latestRequest)
    } catch {
      // Keep the local request unchanged when refresh also fails.
    }
  } finally {
    loading.value = false
    actionPending.value = null
  }
}

function replaceRequest(request: ApprovalRequest) {
  if (!request?.id) return

  current.value = request
  approvalSync.publish(request)
  emit('updated', request)
}

/**
 * Synchronize when the parent provides a new request.
 * Guard against an unavailable request object.
 */
watch(
  () => props.request,
  value => {
    if (!value?.id) return

    const synced = approvalSync.latest(value.id)

    current.value = {
      ...(synced ?? value),
    }
  },
  { deep: true },
)

/**
 * Watch synchronization updates safely.
 * Optional chaining prevents reading id from an undefined request.
 */
watch(
  () => {
    const requestId = props.request?.id

    return requestId
      ? approvalSync.latestById.get(requestId)
      : undefined
  },
  value => {
    if (!value?.id) return

    current.value = { ...value }
  },
)

onMounted(() => {
  if (props.refreshOnMount && current.value?.id) {
    void refresh()
  }
})

defineExpose({
  replaceRequest,
  refresh,
})
</script>

<template>
  <div class="space-y-3.5">
    <!-- Status -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <span
          class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold"
          :class="statusClass"
        >
          <span
            class="size-1.5 rounded-full"
            :class="statusConfig[current.status]?.dot ?? 'bg-slate-400'"
          />
          {{ statusLabel }}
        </span>

        <span class="text-xs font-medium text-slate-500">
          {{ actionLabel }}
        </span>
      </div>

      <Button
        v-if="current.status !== 'pending'"
        type="button"
        variant="ghost"
        size="sm"
        class="h-8 gap-1.5 px-2 text-xs text-slate-500 hover:bg-slate-100 hover:text-[#2457B8]"
        :disabled="refreshing || loading"
        @click="refresh"
      >
        <RefreshCw
          class="size-3.5"
          :class="refreshing ? 'animate-spin' : ''"
        />
        Refresh status
      </Button>

      <span
        v-else-if="refreshing"
        class="inline-flex items-center gap-1.5 text-xs text-slate-400"
        role="status"
      >
        <LoaderCircle class="size-3 animate-spin" />
        Checking latest status
      </span>
    </div>

    <!-- Error -->
    <Alert v-if="errorMessage" variant="destructive">
      <AlertCircle class="size-4" />
      <AlertDescription class="flex flex-wrap items-center justify-between gap-2">
        {{ errorMessage }}

        <Button
          type="button"
          variant="outline"
          size="sm"
          class="shrink-0"
          :disabled="refreshing"
          @click="refresh"
        >
          Retry
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Pending state -->
    <div
      v-if="current.status === 'pending'"
      class="rounded-xl border border-amber-200 bg-amber-50/60 p-3.5"
    >
      <div class="flex items-start gap-2.5">
        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white text-amber-700 shadow-sm">
          <ShieldCheck class="size-4" />
        </div>

        <div class="min-w-0">
          <p class="text-sm font-semibold text-amber-900">
            Pending owner approval
          </p>

          <p class="mt-1 text-xs leading-5 text-amber-800">
            This proposed change has not been applied to the product.
            Review the request before making a decision.
          </p>
        </div>
      </div>
    </div>

    <!-- Decision actions -->
    <div
      v-if="current.status === 'pending'"
      class="flex flex-col gap-2 sm:flex-row"
    >
      <Button
        type="button"
        size="sm"
        class="h-9 gap-2 bg-emerald-700 px-4 text-white shadow-sm transition-colors hover:bg-emerald-800"
        :disabled="loading || refreshing || confirming"
        :aria-busy="actionPending === 'approve'"
        @click.stop="openConfirmation('approve')"
      >
        <LoaderCircle
          v-if="actionPending === 'approve'"
          class="size-4 animate-spin motion-reduce:animate-none"
        />
        <Check v-else class="size-4" />
        Approve action
      </Button>

      <Button
        type="button"
        variant="outline"
        size="sm"
        class="h-9 gap-2 border-red-200 px-4 text-red-700 transition-colors hover:border-red-300 hover:bg-red-50"
        :disabled="loading || refreshing || confirming"
        :aria-busy="actionPending === 'reject'"
        @click.stop="openConfirmation('reject')"
      >
        <LoaderCircle
          v-if="actionPending === 'reject'"
          class="size-4 animate-spin motion-reduce:animate-none"
        />
        <X v-else class="size-4" />
        Reject request
      </Button>
    </div>

    <!-- Finalized state -->
    <div
      v-else
      class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3"
    >
      <div
        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white shadow-sm"
        :class="current.status === 'approved' ? 'text-emerald-700' : 'text-red-700'"
      >
        <CheckCircle2
          v-if="current.status === 'approved'"
          class="size-4"
        />
        <XCircle
          v-else-if="current.status === 'rejected'"
          class="size-4"
        />
      </div>

      <div>
        <p class="text-sm font-semibold text-slate-800">
          {{
            current.status === 'approved'
              ? 'Request approved'
              : 'Request rejected'
          }}
        </p>

        <p class="mt-0.5 text-xs leading-5 text-slate-500">
          {{
            current.status === 'approved'
              ? 'The approval decision has been recorded.'
              : 'This request has been rejected. No proposed product changes were applied.'
          }}
        </p>
      </div>
    </div>
  </div>
</template>
