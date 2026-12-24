export interface SaleItem {
  id: number
  product_id: number
  product_name: string
  sku: string
  cost_price: string
  selling_price: string
  quantity: number
  subtotal: string
  discount_amount: string
  total_cost: string
  gross_profit: string
  created_at?: string
  updated_at?: string
}

export interface Sale {
  id: number
  invoice_number: string
  sold_at: string
  subtotal: string
  discount: string
  total: string
  total_cost?: string
  gross_profit?: string
  payment_method?: string | null
  notes?: string | null
  items_count?: number
  items?: SaleItem[]
  created_at?: string
  updated_at?: string
}

export interface SalePagination {
  current_page: number
  data: Sale[]
  last_page: number
  per_page: number
  total: number
}

export interface SaleListResponse {
  status: string
  message: string
  data: SalePagination
}

export interface SaleResponse {
  status: string
  message: string
  data: Sale
}

export interface SalePayload {
  items: Array<{ product_id: number; quantity: number }>
  discount?: string
  sold_at?: string
  notes?: string
}
