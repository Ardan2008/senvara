import api from '@/services/api'
import type {
  RecommendationGenerateResponse,
  RecommendationListResponse,
  RecommendationResponse,
  RecommendationPriority,
  RecommendationStatus,
  RecommendationType,
} from '@/types/recommendation'

export async function getRecommendations(params: {
  page?: number
  per_page?: number
  status?: RecommendationStatus | ''
  priority?: RecommendationPriority | ''
  type?: RecommendationType | ''
}) {
  const response = await api.get<RecommendationListResponse>('/recommendations', {
    params: Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '')),
  })
  return response.data.data
}

export async function generateRecommendations() {
  const response = await api.post<RecommendationGenerateResponse>('/recommendations/generate')
  return response.data
}

export async function markRecommendationReviewed(id: number) {
  const response = await api.patch<RecommendationResponse>(`/recommendations/${id}/review`)
  return response.data.data
}

export async function dismissRecommendation(id: number) {
  const response = await api.patch<RecommendationResponse>(`/recommendations/${id}/dismiss`)
  return response.data.data
}
