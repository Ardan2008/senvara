export interface Category {
  id: number
  user_id: number
  name: string
  description: string | null
  is_active: boolean
  products_count?: number
  created_at: string
  updated_at: string
}

export interface CategoryPayload {
  name: string
  description: string | null
  is_active: boolean
}

export interface CategoryListResponse {
  status: string
  message: string
  data: Category[]
}

export interface CategoryResponse {
  status: string
  message: string
  data: Category
}

export interface CategoryDeleteResponse {
  status: string
  message: string
}
