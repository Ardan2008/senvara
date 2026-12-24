import type { ApprovalProposalPayload } from '@/types/approval'

export type AIToolName =
  | 'get_sales_summary'
  | 'get_top_products'
  | 'calculate_profit'
  | 'generate_promotion_idea'
  | 'get_low_stock_products'
  | 'get_expense_summary'
  | 'render_business_chart'
  | 'propose_product_adjustment'

export type AIChartPayload =
  | {
    type: 'sales_trend'
    title: 'Sales Trend'
    period: 'today' | '7days' | '30days'
    start_date: string
    end_date: string
    currency: 'IDR'
    has_data: boolean
    data: Array<{ date: string; revenue: string }>
  }
  | {
    type: 'revenue_vs_expenses'
    title: 'Revenue vs. Expenses'
    period: 'today' | '7days' | '30days'
    start_date: string
    end_date: string
    currency: 'IDR'
    has_data: boolean
    data: Array<{ date: string; revenue: string; expenses: string }>
  }
  | {
    type: 'top_products'
    title: 'Top Products'
    period: 'today' | '7days' | '30days'
    start_date: string
    end_date: string
    has_data: boolean
    data: Array<{ product_name: string; quantity_sold: number }>
  }

export interface AIChatPayload {
  message: string
  conversation_id?: number
  client_message_id: string
}

export interface AIMessageEditPayload {
  message: string
  edit_request_id: string
  discard_subsequent: boolean
}

export interface AIChatData {
  answer: string
  tool_used: AIToolName | null
  tool_data: Record<string, unknown> | null
  conversation_id: number
  client_message_id: string
  user_message_id: number
  assistant_message_id: number
  charts?: AIChartPayload[]
  approval_proposal?: ApprovalProposalPayload | null
}

export interface AIChatFailureData {
  conversation_id: number | null
  client_message_id: string
  user_message_id: number | null
  confirmation_required?: boolean
}

export interface AIChatResponse {
  status: string
  message: string
  data: AIChatData
}

export interface AIChatResult {
  data: AIChatData
  requestId: string
  durationMs: number
}

export interface AIChatRequestError extends Error {
  requestId?: string
  durationMs?: number
  code?: string
  status?: number
  response?: {
    data?: {
      data?: AIChatFailureData
      message?: string
      errors?: Record<string, string[]>
    }
    status?: number
  }
}

export interface AIConversationSummary {
  id: number
  user_id: number
  title: string
  is_pinned: boolean
  created_at: string
  updated_at: string
}

export interface AIConversationUpdateResponse {
  status: string
  message: string
  data: Pick<AIConversationSummary, 'id' | 'title' | 'is_pinned' | 'updated_at'>
}

export interface AIConversationDeleteResponse {
  status: string
  message: string
  data: { id: number }
}

export interface AIConversationMessage {
  id: number
  conversation_id: number
  role: 'owner' | 'assistant'
  content: string
  client_message_id: string | null
  reply_to_id: number | null
  tool_used: AIToolName | null
  tool_data: Record<string, unknown> | null
  charts?: AIChartPayload[]
  approval_proposal?: ApprovalProposalPayload | null
  created_at: string
  updated_at: string
}

export interface AIConversation extends AIConversationSummary {
  messages: AIConversationMessage[]
}

export interface AIPagination<T> {
  current_page: number
  data: T[]
  last_page: number
  per_page: number
  total: number
}

export interface AIConversationListResponse {
  status: string
  message: string
  data: AIPagination<AIConversationSummary>
}

export interface AIConversationResponse {
  status: string
  message: string
  data: AIConversation
}
