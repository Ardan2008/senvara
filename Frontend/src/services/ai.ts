import api from '@/services/api'
import axios from 'axios'
import type { AIChatPayload, AIChatRequestError, AIChatResponse, AIChatResult, AIConversation, AIConversationDeleteResponse, AIConversationListResponse, AIConversationResponse, AIConversationUpdateResponse, AIMessageEditPayload } from '@/types/ai'

export const AI_CHAT_TIMEOUT_MS = 75_000

export async function getAIConversations(page = 1, perPage = 30) {
  const response = await api.get<AIConversationListResponse>('/ai/conversations', {
    params: { page, per_page: perPage },
  })
  return response.data.data
}

export async function searchAIConversations(query: string, page = 1, perPage = 30) {
  const response = await api.get<AIConversationListResponse>('/ai/conversations/search', {
    params: { query, page, per_page: perPage },
  })
  return response.data.data
}

export async function getAIConversation(id: number): Promise<AIConversation> {
  const response = await api.get<AIConversationResponse>(`/ai/conversations/${id}`)
  return response.data.data
}

export async function setAIConversationPinned(id: number, isPinned: boolean) {
  const response = await api.patch<AIConversationUpdateResponse>(`/ai/conversations/${id}/pin`, { is_pinned: isPinned })
  return response.data.data
}

export async function renameAIConversation(id: number, title: string) {
  const response = await api.patch<AIConversationUpdateResponse>(`/ai/conversations/${id}`, { title })
  return response.data.data
}

export async function deleteAIConversation(id: number) {
  const response = await api.delete<AIConversationDeleteResponse>(`/ai/conversations/${id}`)
  return response.data.data
}

function createRequestId(): string {
  return globalThis.crypto.randomUUID()
}

function logRequestDiagnostics(
  requestId: string,
  startedAt: number,
  outcome: 'succeeded' | 'failed',
  error?: unknown,
) {
  if (!import.meta.env.DEV) return

  console.debug('[AI chat request]', {
    requestId,
    durationMs: Math.round(performance.now() - startedAt),
    outcome,
    errorCode: axios.isAxiosError(error) ? error.code : undefined,
    httpStatus: axios.isAxiosError(error) ? error.response?.status : undefined,
  })
}

export async function sendAIMessage(payload: AIChatPayload): Promise<AIChatResult> {
  const requestId = createRequestId()
  const startedAt = performance.now()

  try {
    const response = await api.post<AIChatResponse>('/ai/chat', payload, {
      timeout: AI_CHAT_TIMEOUT_MS,
      headers: { 'X-Request-ID': requestId },
    })
    const durationMs = Math.round(performance.now() - startedAt)

    logRequestDiagnostics(requestId, startedAt, 'succeeded')

    return { data: response.data.data, requestId, durationMs }
  } catch (error) {
    logRequestDiagnostics(requestId, startedAt, 'failed', error)
    if (axios.isAxiosError(error)) {
      const requestError = error as typeof error & AIChatRequestError
      requestError.requestId = requestId
      requestError.durationMs = Math.round(performance.now() - startedAt)
      requestError.status = error.response?.status
    }
    throw error
  }
}

export async function editAIMessage(
  conversationId: number,
  messageId: number,
  payload: AIMessageEditPayload,
): Promise<AIChatResult> {
  const requestId = createRequestId()
  const startedAt = performance.now()

  try {
    const response = await api.post<AIChatResponse>(
      `/ai/conversations/${conversationId}/messages/${messageId}/edit`,
      payload,
      { timeout: AI_CHAT_TIMEOUT_MS, headers: { 'X-Request-ID': requestId } },
    )
    const durationMs = Math.round(performance.now() - startedAt)
    logRequestDiagnostics(requestId, startedAt, 'succeeded')

    return { data: response.data.data, requestId, durationMs }
  } catch (error) {
    logRequestDiagnostics(requestId, startedAt, 'failed', error)
    if (axios.isAxiosError(error)) {
      const requestError = error as typeof error & AIChatRequestError
      requestError.requestId = requestId
      requestError.durationMs = Math.round(performance.now() - startedAt)
      requestError.status = error.response?.status
    }
    throw error
  }
}

export async function downloadAIReport(conversationId: number, messageId: number, format: 'pdf' | 'xlsx') {
  const response = await api.get<Blob>(
    `/ai/conversations/${conversationId}/messages/${messageId}/export/${format}`,
    { responseType: 'blob' },
  )
  const disposition = response.headers['content-disposition']
  const filename = typeof disposition === 'string'
    ? disposition.match(/filename="?([^";]+)"?/i)?.[1]
    : undefined

  return { blob: response.data, filename }
}
