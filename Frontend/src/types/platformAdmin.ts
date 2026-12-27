export type PlatformAdminStatus = 'active' | 'inactive'

export interface PlatformAdminAccount {
  id: number
  name: string
  email: string
  role: 'platform_admin'
  status: PlatformAdminStatus
  notes?: string | null
  created_at: string
}

export interface PlatformAdminSummary {
  total_admins: number
  active_admins: number
  inactive_admins: number
}

export interface PlatformAdminPagination {
  current_page: number
  per_page: number
  last_page: number
  total: number
}

export interface PaginatedPlatformAdmins {
  items: PlatformAdminAccount[]
  summary: PlatformAdminSummary
  pagination: PlatformAdminPagination
}

export interface PlatformAdminFilters {
  search?: string
  status?: PlatformAdminStatus
  page?: number
  per_page?: number
}

export interface CreatePlatformAdminPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  notes?: string | null
}

export interface UpdatePlatformAdminPayload {
  name: string
  email: string
  notes?: string | null
}