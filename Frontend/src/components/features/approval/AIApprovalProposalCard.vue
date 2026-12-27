<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { ArrowRight, ClipboardCheck, LoaderCircle } from 'lucide-vue-next'
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useApprovalRequestSync } from '@/composables/useApprovalRequestSync'
import { getApprovalRequest } from '@/services/approvalRequests'
import type { ApprovalProposalPayload, ApprovalRequest } from '@/types/approval'

const props = defineProps<{ proposal: ApprovalProposalPayload }>()
const emit = defineEmits<{ updated: [request: ApprovalRequest] }>()
const approvalSync = useApprovalRequestSync()
const request = ref<ApprovalRequest>({
  id: props.proposal.request_id,
  user_id: 0,
  product_id: props.proposal.product_id,
  source_recommendation_id: null,
  source_conversation_id: null,
  source_message_id: null,
  product_name: props.proposal.product_name,
  action_type: props.proposal.action_type,
  target_field: props.proposal.action_type === 'price_adjustment' ? 'selling_price' : 'stock',
  current_value: props.proposal.current_value,
  proposed_value: props.proposal.proposed_value,
  reason: props.proposal.reason,
  status: props.proposal.request_status,
  decision_note: null,
  approved_at: null,
  rejected_at: null,
  created_at: props.proposal.created_at,
  updated_at: props.proposal.created_at,
})
const refreshing = ref(false)
const errorMessage = ref('')
const statusClass = computed(() => ({
  pending: 'border-amber-200 bg-amber-50 text-amber-800',
  approved: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  rejected: 'border-red-200 bg-red-50 text-red-800',
}[request.value.status]))

function formatValue(value: string, actionType: ApprovalProposalPayload['action_type']) {
  const number = Number(value)
  if (!Number.isFinite(number)) return value
  if (actionType === 'stock_adjustment') return `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(number)} units`
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(number)
}

async function refreshRequest() {
  refreshing.value = true
  errorMessage.value = ''
  try {
    request.value = await getApprovalRequest(props.proposal.request_id)
    approvalSync.publish(request.value)
    emit('updated', request.value)
  } catch {
    errorMessage.value = 'Unable to load the latest approval status. Open Approval Requests to check this request.'
  } finally {
    refreshing.value = false
  }
}

watch(() => approvalSync.latestById.get(props.proposal.request_id), updated => {
  if (updated) request.value = { ...updated }
})

watch(() => props.proposal, proposal => {
  const synced = approvalSync.latest(proposal.request_id)
  if (synced) request.value = { ...synced }
  else void refreshRequest()
}, { deep: true })

onMounted(() => {
  const synced = approvalSync.latest(props.proposal.request_id)
  if (synced) request.value = { ...synced }
  void refreshRequest()
})
</script>

<template>
  <section class="mt-3 rounded-xl border border-blue-200 bg-white p-3 shadow-sm sm:p-4" aria-label="Approval request proposal">
    <div class="flex items-start gap-2.5">
      <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[#E8F1FF] text-[#2457B8]"><ClipboardCheck class="size-4" /></span>
      <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-sm font-semibold text-[#172B67]">Approval request</h3>
          <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold capitalize" :class="statusClass">{{ request.status }}</span>
        </div>
        <p class="mt-1 text-xs font-medium text-slate-500">
          {{ request.action_type === 'price_adjustment' ? 'Price adjustment' : 'Stock adjustment' }} · {{ request.product_name }}<span v-if="request.product?.sku"> · SKU {{ request.product.sku }}</span>
        </p>
        <div class="mt-3 grid grid-cols-1 gap-2 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-[1fr_auto_1fr] sm:items-center">
          <div><p class="text-slate-500">Current value</p><p class="mt-0.5 font-semibold text-slate-800">{{ formatValue(request.current_value, request.action_type) }}</p></div>
          <ArrowRight class="hidden size-4 text-slate-400 sm:block" />
          <div><p class="text-slate-500">Proposed value</p><p class="mt-0.5 font-semibold text-[#172B67]">{{ formatValue(request.proposed_value, request.action_type) }}</p></div>
        </div>
        <p class="mt-2 wrap-break-word text-xs leading-5 text-slate-600"><span class="font-medium text-slate-700">Reason:</span> {{ request.reason }}</p>
        <p v-if="request.status === 'pending'" class="mt-2 text-xs font-medium text-amber-800">Owner approval is required. No product changes have been applied.</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
          <Button as-child variant="outline" size="sm" class="gap-2 border-blue-200 text-[#2457B8] hover:bg-blue-50">
            <RouterLink :to="{ name: 'app.approval-requests', query: { request: String(request.id) } }"><ArrowRight class="size-4" />View approval request</RouterLink>
          </Button>
          <span v-if="refreshing" class="inline-flex items-center gap-1 text-xs text-slate-400" role="status"><LoaderCircle class="size-3 animate-spin" />Checking status</span>
        </div>
        <p v-if="errorMessage" class="mt-2 text-xs text-red-700" role="alert">{{ errorMessage }}</p>
      </div>
    </div>
  </section>
</template>
