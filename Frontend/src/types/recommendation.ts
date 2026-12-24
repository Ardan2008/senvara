export type RecommendationStatus = 'pending' | 'reviewed' | 'dismissed'
export type RecommendationPriority = 'low' | 'medium' | 'high'
export type RecommendationType =
  | 'low_stock'
  | 'top_products'
  | 'sales_performance'
  | 'profit_review'
  | 'expense_management'
  | 'promotion_opportunity'

export interface BusinessRecommendation {
  id: number
  user_id: number
  source_conversation_id: number | null
  source_message_id: number | null
  recommendation_type: RecommendationType
  title: string
  description: string
  reasoning: string
  priority: RecommendationPriority
  status: RecommendationStatus
  supporting_data: Record<string, unknown>
  data_snapshot_at: string
  reviewed_at: string | null
  dismissed_at: string | null
  created_at: string
  updated_at: string
}

export interface RecommendationPage {
  current_page: number
  data: BusinessRecommendation[]
  last_page: number
  per_page: number
  total: number
}

export interface RecommendationListResponse {
  status: string
  message: string
  data: RecommendationPage
}

export interface RecommendationResponse {
  status: string
  message: string
  data: BusinessRecommendation
}

export interface RecommendationGenerateResponse {
  status: string
  message: string
  data: { created_count: number }
}
