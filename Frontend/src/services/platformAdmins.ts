import api from '@/services/api'
import { platformResponseData } from '@/services/platformApi'

import type {
  CreatePlatformAdminPayload,
  PaginatedPlatformAdmins,
  PlatformAdminAccount,
  PlatformAdminFilters,
  PlatformAdminStatus,
  UpdatePlatformAdminPayload,
} from '@/types/platformAdmin'

/**
 * Platform Admin Management API endpoints.
 *
 * All requests use the shared authenticated API client.
 * No mock data is returned by this service.
 */
export const PLATFORM_ADMIN_ENDPOINTS = {
  base: '/platform/admins',
  detail: (id: number) => `/platform/admins/${id}`,
  status: (id: number) => `/platform/admins/${id}/status`,
} as const

/**
 * Response validation helpers.
 */
function isRecord(
  value: unknown,
): value is Record<string, unknown> {
  return (
    typeof value === 'object'
    && value !== null
    && !Array.isArray(value)
  )
}

function isPositiveInteger(
  value: unknown,
): value is number {
  return (
    typeof value === 'number'
    && Number.isSafeInteger(value)
    && value > 0
  )
}

function isNonNegativeInteger(
  value: unknown,
): value is number {
  return (
    typeof value === 'number'
    && Number.isSafeInteger(value)
    && value >= 0
  )
}

function isIso8601WithOffset(
  value: unknown,
): value is string {
  if (typeof value !== 'string') return false

  const match =
    /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(Z|([+-])(\d{2}):(\d{2}))$/.exec(
      value,
    )

  if (!match) return false

  return Number.isFinite(Date.parse(value))
}

/**
 * Account Information is optional.
 *
 * Accepted values:
 * - string
 * - null
 * - undefined (field not returned by the API)
 */
function isValidAdminNotes(
  value: unknown,
): value is string | null | undefined {
  return (
    value === undefined
    || value === null
    || typeof value === 'string'
  )
}

/**
 * Validate a Platform Admin account returned by the API.
 */
function isPlatformAdminAccount(
  value: unknown,
): value is PlatformAdminAccount {
  if (!isRecord(value)) return false

  return (
    isPositiveInteger(value.id)
    && typeof value.name === 'string'
    && value.name.trim().length > 0
    && typeof value.email === 'string'
    && value.email.trim().length > 0
    && value.role === 'platform_admin'
    && (
      value.status === 'active'
      || value.status === 'inactive'
    )
    && isValidAdminNotes(value.notes)
    && isIso8601WithOffset(value.created_at)
  )
}

/**
 * Adapt and validate the paginated admin list response.
 */
export function adaptPaginatedPlatformAdmins(
  value: unknown,
): PaginatedPlatformAdmins | null {
  if (
    !isRecord(value)
    || !Array.isArray(value.items)
    || !isRecord(value.pagination)
  ) {
    return null
  }

  const summarySource = isRecord(value.summary)
    ? value.summary
    : null

  const pagination = value.pagination

  if (
    !summarySource
    || !isNonNegativeInteger(summarySource.total_admins)
    || !isNonNegativeInteger(summarySource.active_admins)
    || !isNonNegativeInteger(summarySource.inactive_admins)
    || summarySource.total_admins
      !== summarySource.active_admins
        + summarySource.inactive_admins
    || !isPositiveInteger(pagination.current_page)
    || !isPositiveInteger(pagination.per_page)
    || pagination.per_page > 100
    || !isPositiveInteger(pagination.last_page)
    || !isNonNegativeInteger(pagination.total)
    || pagination.last_page !== Math.max(
      1,
      Math.ceil(
        pagination.total / pagination.per_page,
      ),
    )
    || value.items.length > pagination.per_page
  ) {
    return null
  }

  const items: PlatformAdminAccount[] = []

  for (const item of value.items) {
    if (!isPlatformAdminAccount(item)) {
      return null
    }

    items.push(item)
  }

  return {
    items,

    summary: {
      total_admins: summarySource.total_admins,
      active_admins: summarySource.active_admins,
      inactive_admins: summarySource.inactive_admins,
    },

    pagination: {
      current_page: pagination.current_page,
      per_page: pagination.per_page,
      last_page: pagination.last_page,
      total: pagination.total,
    },
  }
}

/**
 * Validate a single account response.
 */
function parsePlatformAdmin(
  value: unknown,
): PlatformAdminAccount {
  const data = platformResponseData(value)

  if (!isPlatformAdminAccount(data)) {
    throw new TypeError(
      'Invalid platform admin response.',
    )
  }

  return data
}

/**
 * Get paginated Platform Admin accounts.
 */
export async function getPlatformAdmins(
  filters: PlatformAdminFilters = {},
): Promise<PaginatedPlatformAdmins> {
  const response = await api.get<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.base,
    {
      params: filters,
    },
  )

  const result = adaptPaginatedPlatformAdmins(
    platformResponseData(response.data),
  )

  if (!result) {
    throw new TypeError(
      'Invalid platform admins response.',
    )
  }

  return result
}

/**
 * Get a single Platform Admin account.
 */
export async function getPlatformAdmin(
  id: number,
): Promise<PlatformAdminAccount> {
  const response = await api.get<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.detail(id),
  )

  return parsePlatformAdmin(response.data)
}

/**
 * Create a new Platform Admin account.
 *
 * The role is assigned by the backend.
 */
export async function createPlatformAdmin(
  payload: CreatePlatformAdminPayload,
): Promise<PlatformAdminAccount> {
  const response = await api.post<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.base,
    payload,
  )

  return parsePlatformAdmin(response.data)
}

/**
 * Update a Platform Admin profile.
 *
 * Notes may be null to clear Account Information.
 */
export async function updatePlatformAdmin(
  id: number,
  payload: UpdatePlatformAdminPayload,
): Promise<PlatformAdminAccount> {
  const response = await api.put<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.detail(id),
    payload,
  )

  return parsePlatformAdmin(response.data)
}

/**
 * Activate or deactivate a Platform Admin account.
 */
export async function updatePlatformAdminStatus(
  id: number,
  status: PlatformAdminStatus,
): Promise<PlatformAdminAccount> {
  const response = await api.patch<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.status(id),
    {
      status,
    },
  )

  return parsePlatformAdmin(response.data)
}

/**
 * Delete a Platform Admin account.
 */
export async function deletePlatformAdmin(
  id: number,
): Promise<void> {
  await api.delete<unknown>(
    PLATFORM_ADMIN_ENDPOINTS.detail(id),
  )
}