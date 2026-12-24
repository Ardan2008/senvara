export type ApprovalActionType = 'price_adjustment' | 'stock_adjustment'
export type ApprovalRequestStatus = 'pending' | 'approved' | 'rejected'

export interface ApprovalRequest {
  id: number
  user_id: number
  product_id: number | null
  source_recommendation_id: number | null
  source_conversation_id: number | null
  source_message_id: number | null
  product_name: string
  action_type: ApprovalActionType
  target_field: string
  current_value: string
  proposed_value: string
  reason: string
  status: ApprovalRequestStatus
  decision_note: string | null
  approved_at: string | null
  rejected_at: string | null
  created_at: string
  updated_at: string
  product?: { id: number; name: string; sku: string } | null
}

export interface ApprovalProposalPayload {
  status: 'created' | 'existing'
  request_id: number
  action_type: ApprovalActionType
  product_id: number
  product_name: string
  current_value: string
  proposed_value: string
  reason: string
  request_status: ApprovalRequestStatus
  created_at: string
  requires_owner_approval: boolean
  product_changed: boolean | null
}

export interface ApprovalRequestPage {
  current_page: number
  data: ApprovalRequest[]
  last_page: number
  per_page: number
  total: number
}

interface ApprovalRequestResponse {
  status: string
  message: string
  data: ApprovalRequest
}

interface ApprovalRequestListResponse {
  status: string
  message: string
  data: ApprovalRequestPage
}

export type ApprovalRequestResponseEnvelope = ApprovalRequestResponse
export type ApprovalRequestListEnvelope = ApprovalRequestListResponse
