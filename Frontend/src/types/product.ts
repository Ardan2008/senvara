export interface ProductCategory {
  id: number
  name: string
}

export interface Product {
  id: number
  user_id: number
  category_id: number | null
  name: string
  sku: string
  description: string | null
  cost_price: string
  selling_price: string
  stock: number
  minimum_stock: number
  unit: string
  image: string | null
  is_active: boolean
  category: ProductCategory | null
  created_at: string
  updated_at: string
}

export interface ProductFilters {
  search?: string
  category_id?: number | null
  is_active?: 0 | 1
  per_page?: number
  page?: number
}

export interface PaginationLink {
  url: string | null
  label: string
  active: boolean
}

export interface ProductPagination {
  current_page: number
  data: Product[]
  first_page_url: string
  from: number | null
  last_page: number
  last_page_url: string
  links: PaginationLink[]
  next_page_url: string | null
  path: string
  per_page: number
  prev_page_url: string | null
  to: number | null
  total: number
}

export interface ProductListResponse {
  status: string
  message: string
  data: ProductPagination
}

export interface ProductResponse {
  status: string
  message: string
  data: Product
}

export interface NextSkuResponse {
  status: string
  message: string
  data: {
    sku: string
  }
}

export interface ProductPayload {
  category_id?: number | null
  name: string
  sku: string
  description?: string | null
  cost_price: string
  selling_price: string
  stock?: number
  minimum_stock?: number
  unit: string
  image?: string | null
  is_active?: boolean
}
