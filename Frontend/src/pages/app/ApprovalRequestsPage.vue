<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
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
  ClipboardCheck,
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

const props = withDefaults(
  defineProps<{
    request?: ApprovalRequest
    refreshOnMount?: boolean
  }>(),
  {
    request: undefined,
    refreshOnMount: false,
  },
)

const emit = defineEmits<{
  updated: [request: ApprovalRequest]
  'decision-completed': []
}>()

const route = useRoute()

const { confirm } = useConfirm()
const notify = useNotification()
const approvalSync = useApprovalRequestSync()

const current = ref<ApprovalRequest | null>(
  props.request ? { ...props.request } : null,
)

const confirming = ref(false)
const actionPending = ref<'approve' | 'reject' | null>(null)
const loading = ref(false)
const refreshing = ref(false)
const errorMessage = ref('')
const initialized = ref(false)

// Prevent older requests from overwriting newer selections.
let refreshVersion = 0

const requestId = computed<number | null>(() => {
  const propId = props.request?.id

  if (propId !== undefined && propId !== null) {
    const parsedPropId = Number(propId)

    if (Number.isInteger(parsedPropId) && parsedPropId > 0) {
      return parsedPropId
    }
  }

  const queryId = route.query.request
  const parsedId = Number(
    Array.isArray(queryId) ? queryId[0] : queryId,
  )

  return Number.isInteger(parsedId) && parsedId > 0
    ? parsedId
    : null
})

const statusConfig = {
  pending: {
    label: 'Pending',
    class: 'border-amber-200 bg-amber-50 text-amber-700',
    dot: 'bg-amber-500',
  },
  approved: {
    label: 'Approved',
    class: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    dot: 'bg-emerald-500',
  },
  rejected: {
    label: 'Rejected',
    class: 'border-red-200 bg-red-50 text-red-700',
    dot: 'bg-red-500',
  },
}

const statusClass = computed(() => {
  if (!current.value) {
    return 'border-slate-200 bg-slate-50 text-slate-600'
  }

  return (
    statusConfig[current.value.status]?.class ??
    'border-slate-200 bg-slate-50 text-slate-600'
  )
})

const statusLabel = computed(() => {
  if (!current.value) return ''

  return (
    statusConfig[current.value.status]?.label ??
    current.value.status
  )
})

const actionLabel = computed(() => {
  if (!current.value) return ''

  return current.value.action_type === 'price_adjustment'
    ? 'Price adjustment'
    : 'Stock adjustment'
})

const nextActionText = computed(() => {
  if (!current.value) return ''

  return current.value.action_type === 'price_adjustment'
    ? `${formatCurrency(current.value.current_value)} to ${formatCurrency(current.value.proposed_value)}`
    : `${formatQuantity(current.value.current_value)} to ${formatQuantity(current.value.proposed_value)}`
})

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

    if (status === 403) {
      return 'You do not have permission to decide this request.'
    }

    if (status === 409) {
      return 'This request was already finalized or the product changed. The latest status has been refreshed.'
    }

    if (status === 422) {
      return 'The request could not be validated. Review the details and refresh the request.'
    }

    if (status === 404) {
      return 'This approval request is no longer available.'
    }

    if (status === 429) {
      return 'Too many requests. Wait a moment and try again.'
    }

    if (status && status >= 500) {
      return 'The server could not process this request. Please try again.'
    }
  }

  return 'Unable to reach the server. Check your connection and try again.'
}

async function refresh() {
  const id = requestId.value

  if (!id || refreshing.value || loading.value) return

  const version = ++refreshVersion

  refreshing.value = true
  errorMessage.value = ''

  try {
    const updated = await getApprovalRequest(id)

    // Ignore responses belonging to an older selection.
    if (
      version !== refreshVersion ||
      requestId.value !== id
    ) {
      return
    }

    current.value = updated

    approvalSync.publish(updated)
    emit('updated', updated)
  } catch (error) {
    if (version === refreshVersion) {
      errorMessage.value = errorText(error)
    }
  } finally {
    if (version === refreshVersion) {
      refreshing.value = false
      initialized.value = true
    }
  }
}

async function openConfirmation(action: 'approve' | 'reject') {
  const selected = current.value

  if (
    !selected ||
    loading.value ||
    refreshing.value ||
    confirming.value ||
    selected.status !== 'pending'
  ) {
    return
  }

  errorMessage.value = ''
  refreshing.value = true

  let requestLoaded = false

  try {
    const updated = await getApprovalRequest(selected.id)

    // Ensure the user is still viewing the same request.
    if (current.value?.id !== selected.id) return

    current.value = updated
    requestLoaded = true

    approvalSync.publish(updated)
    emit('updated', updated)

    if (updated.status !== 'pending') {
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
    !current.value ||
    current.value.id !== selected.id ||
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
        `Product: ${selected.product_name}`,
        `Action: ${actionLabel.value}`,
        `Change: ${nextActionText.value}`,
        `Reason: ${selected.reason}`,
      ].join(' · '),
    })
  } finally {
    confirming.value = false
  }

  if (confirmed && current.value?.id === selected.id) {
    await confirmAction(action)
  }
}

async function confirmAction(action: 'approve' | 'reject') {
  const selected = current.value

  if (
    !selected ||
    loading.value ||
    selected.status !== 'pending'
  ) {
    return
  }

  loading.value = true
  actionPending.value = action
  errorMessage.value = ''

  const id = selected.id

  try {
    const updated = action === 'approve'
      ? await approveApprovalRequest(id)
      : await rejectApprovalRequest(id)

    current.value = updated
    approvalSync.publish(updated)

    notify.success(
      action === 'approve'
        ? 'Approval recorded successfully.'
        : 'Request rejected successfully.',
    )

    try {
      const latest = await getApprovalRequest(id)

      if (current.value?.id === id) {
        current.value = latest
        approvalSync.publish(latest)
      }
    } catch {
      // Keep the authoritative response returned by the decision endpoint.
    }

    if (current.value?.id === id) {
      emit('updated', current.value)
    }

    emit('decision-completed')
  } catch (error) {
    if (
      !(axios.isAxiosError(error) && error.response?.status === 401)
    ) {
      notify.error(errorText(error))
    }

    try {
      const latest = await getApprovalRequest(id)

      if (current.value?.id === id) {
        current.value = latest
        approvalSync.publish(latest)
        emit('updated', latest)
      }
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

  current.value = { ...request }
  errorMessage.value = ''
  initialized.value = true

  approvalSync.publish(request)
  emit('updated', request)
}

// Update when the parent supplies a different request.
watch(
  () => props.request,
  value => {
    if (!value?.id) return

    const synced = approvalSync.latest(value.id)

    current.value = {
      ...(synced ?? value),
    }

    errorMessage.value = ''
    initialized.value = true
  },
  { deep: true },
)

// Handle route query changes and request selection.
watch(
  requestId,
  (id, previousId) => {
    if (!id) {
      refreshVersion++

      if (!props.request) {
        current.value = null
      }

      refreshing.value = false
      initialized.value = true
      errorMessage.value = ''
      return
    }

    // Don't refetch if the selected request is already displayed.
    if (
      id === current.value?.id &&
      id === previousId
    ) {
      return
    }

    const synced = approvalSync.latest(id)

    if (synced) {
      current.value = { ...synced }
      initialized.value = true
      errorMessage.value = ''
    } else if (id !== current.value?.id) {
      current.value = null
      initialized.value = false
    }

    // Fetch the selected request when the ID changes.
    if (id !== previousId || !current.value) {
      void refresh()
    }
  },
)

// Listen for updates from other components.
watch(
  () => {
    const id = requestId.value

    if (!id) return undefined

    return approvalSync.latestById.get(id)
  },
  updated => {
    if (!updated) return

    current.value = { ...updated }
    initialized.value = true
  },
)

onMounted(() => {
  if (requestId.value) {
    if (props.refreshOnMount || !current.value) {
      void refresh()
    } else {
      initialized.value = true
    }
  } else {
    initialized.value = true
  }
})

defineExpose({
  replaceRequest,
  refresh,
})
</script>

<template>
  <div class="space-y-4">
    <!-- Initial loading -->
    <div
      v-if="!current && !initialized"
      class="flex min-h-36 flex-col items-center justify-center gap-3 rounded-xl border border-slate-200 bg-white p-6"
    >
      <LoaderCircle class="size-6 animate-spin text-[#2457B8]" />

      <p class="text-sm font-medium text-slate-500">
        Loading approval request...
      </p>
    </div>

    <!-- No request selected -->
    <div
      v-else-if="!current"
      class="flex min-h-48 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center"
    >
      <div class="flex size-12 items-center justify-center rounded-xl bg-slate-100 text-slate-500">
        <ClipboardCheck class="size-6" />
      </div>

      <h3 class="mt-4 text-sm font-semibold text-slate-800">
        No approval request selected
      </h3>

      <p class="mt-1 max-w-sm text-xs leading-5 text-slate-500">
        Select an approval request to view its details and manage its decision.
      </p>

      <div
        v-if="errorMessage"
        class="mt-3 flex flex-col items-center gap-2"
      >
        <p class="text-xs text-red-600" role="alert">
          {{ errorMessage }}
        </p>

        <Button
          v-if="requestId"
          type="button"
          variant="outline"
          size="sm"
          class="gap-2"
          :disabled="refreshing"
          @click="refresh"
        >
          <RefreshCw
            class="size-3.5"
            :class="refreshing ? 'animate-spin' : ''"
          />
          Try again
        </Button>
      </div>
    </div>

    <!-- Request content -->
    <template v-else>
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

          <ShieldCheck v-else class="size-4" />
        </div>

        <div>
          <p class="text-sm font-semibold text-slate-800">
            {{
              current.status === 'approved'
                ? 'Request approved'
                : current.status === 'rejected'
                  ? 'Request rejected'
                  : 'Request status updated'
            }}
          </p>

          <p class="mt-0.5 text-xs leading-5 text-slate-500">
            {{
              current.status === 'approved'
                ? 'The approval decision has been recorded.'
                : current.status === 'rejected'
                  ? 'This request has been rejected. No proposed product changes were applied.'
                  : 'The current status of this request is displayed above.'
            }}
          </p>
        </div>
      </div>
    </template>
  </div>
</template>
