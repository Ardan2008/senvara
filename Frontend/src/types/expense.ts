export interface Expense {
  id: number
  user_id: number
  name: string
  category: string
  description: string | null
  amount: string
  expense_date: string
  payment_method: string | null
  receipt_image: string | null
  created_at: string
  updated_at: string
}

export interface ExpenseFilters {
  search?: string
  category?: string
  start_date?: string
  end_date?: string
  per_page?: number
  page?: number
}

export interface ExpensePagination {
  current_page: number
  data: Expense[]
  last_page: number
  per_page: number
  total: number
}

export interface ExpenseListResponse {
  status: string
  message: string
  data: ExpensePagination
}

export interface ExpenseResponse {
  status: string
  message: string
  data: Expense
}

export interface ExpensePayload {
  name: string
  category: string
  description?: string | null
  amount: string
  expense_date: string
  payment_method?: string | null
  receipt_image?: string | null
}

export type ExpenseUpdatePayload = Partial<ExpensePayload>
