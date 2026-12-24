import api from '@/services/api'
import type {
  ApprovalRequest,
  ApprovalActionType,
  ApprovalRequestListEnvelope,
  ApprovalRequestResponseEnvelope,
  ApprovalRequestStatus,
} from '@/types/approval'

export async function getApprovalRequests(params: {
  page?: number
  per_page?: number
  status?: ApprovalRequestStatus | ''
  action_type?: ApprovalActionType | ''
}) {
  const response = await api.get<ApprovalRequestListEnvelope>('/approval-requests', {
    params: Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '')),
  })
  return response.data.data
}

export async function getApprovalRequest(id: number): Promise<ApprovalRequest> {
  const response = await api.get<ApprovalRequestResponseEnvelope>(`/approval-requests/${id}`)
  return response.data.data
}

export async function approveApprovalRequest(id: number): Promise<ApprovalRequest> {
  const response = await api.post<ApprovalRequestResponseEnvelope>(`/approval-requests/${id}/approve`)
  return response.data.data
}

export async function rejectApprovalRequest(id: number): Promise<ApprovalRequest> {
  const response = await api.post<ApprovalRequestResponseEnvelope>(`/approval-requests/${id}/reject`)
  return response.data.data
}
