export type BusinessAccountStatus = 'active' | 'inactive'

export interface BusinessAccount {
  id: number
  display_name: string
  registered_at: string
  status: BusinessAccountStatus
}

export interface BusinessAccountDetail extends BusinessAccount {
  email: string
  total_products: number
  total_sales: number
}

export interface BusinessAccountPagination {
  current_page: number
  per_page: number
  last_page: number
  total: number
}

export interface PaginatedBusinessAccounts {
  items: BusinessAccount[]
  pagination: BusinessAccountPagination
}

export interface BusinessAccountFilters {
  search?: string
  status?: BusinessAccountStatus
  page?: number
  per_page?: number
}