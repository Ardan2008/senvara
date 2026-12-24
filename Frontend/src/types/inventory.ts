import type { Product } from '@/types/product'

export type InventoryStatus = 'in_stock' | 'low_stock' | 'out_of_stock'
export type InventoryView = 'all' | InventoryStatus

export interface InventoryProduct extends Product {
  inventory_status?: InventoryStatus
}

export interface InventorySummary {
  total_products: number
  total_stock: number
  in_stock: number
  low_stock: number
  out_of_stock: number
}

export interface InventorySummaryResponse {
  status: string
  message: string
  data: InventorySummary
}

export interface InventoryPagination {
  current_page: number
  data: InventoryProduct[]
  last_page: number
  per_page: number
  total: number
}

export interface InventoryListResponse {
  status: string
  message: string
  data: InventoryPagination
}

export interface InventoryFilters {
  search?: string
  status?: InventoryStatus
  per_page?: number
  page?: number
}
