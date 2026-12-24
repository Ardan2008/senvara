import api from '@/services/api'
import { PLATFORM_API_ENDPOINTS, platformResponseData } from '@/services/platformApi'

import type {
  BusinessAccountFilters,
  PaginatedBusinessAccounts,
} from '@/types/platformBusinessAccount'

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function hasExactKeys(value: Record<string, unknown>, keys: string[]): boolean {
  const actualKeys = Object.keys(value).sort()
  const expectedKeys = [...keys].sort()

  return actualKeys.length === expectedKeys.length
    && actualKeys.every((key, index) => key === expectedKeys[index])
}

function isPositiveInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

function isNonNegativeInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
}

function isIso8601WithOffset(value: unknown): value is string {
  if (typeof value !== 'string') return false

  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(Z|([+-])(\d{2}):(\d{2}))$/.exec(value)
  if (!match) return false

  const [, yearText, monthText, dayText, hourText, minuteText, secondText, , , offsetHourText, offsetMinuteText] = match
  const year = Number(yearText)
  const month = Number(monthText)
  const day = Number(dayText)
  const hour = Number(hourText)
  const minute = Number(minuteText)
  const second = Number(secondText)
  const offsetHour = offsetHourText === undefined ? 0 : Number(offsetHourText)
  const offsetMinute = offsetMinuteText === undefined ? 0 : Number(offsetMinuteText)
  const calendarDate = new Date(Date.UTC(year, month - 1, day))

  return calendarDate.getUTCFullYear() === year
    && calendarDate.getUTCMonth() === month - 1
    && calendarDate.getUTCDate() === day
    && hour <= 23
    && minute <= 59
    && second <= 59
    && offsetHour <= 23
    && offsetMinute <= 59
    && Number.isFinite(Date.parse(value))
}

export function adaptPaginatedBusinessAccounts(value: unknown): PaginatedBusinessAccounts | null {
  if (!isRecord(value) || !hasExactKeys(value, ['items', 'pagination'])) return null
  if (!Array.isArray(value.items) || !isRecord(value.pagination)) return null
  if (!hasExactKeys(value.pagination, ['current_page', 'per_page', 'last_page', 'total'])) return null

  const pagination = value.pagination
  const { current_page: currentPage, per_page: perPage, last_page: lastPage, total } = pagination

  if (
    !isPositiveInteger(currentPage)
    || !isPositiveInteger(perPage)
    || perPage > 100
    || !isPositiveInteger(lastPage)
    || !isNonNegativeInteger(total)
    || lastPage !== Math.max(1, Math.ceil(total / perPage))
    || value.items.length > perPage
  ) {
    return null
  }

  const expectedItemCount = currentPage > lastPage
    ? 0
    : Math.min(perPage, Math.max(0, total - ((currentPage - 1) * perPage)))

  if (value.items.length !== expectedItemCount) return null

  const items: PaginatedBusinessAccounts['items'] = []

  for (const item of value.items) {
    if (
      !isRecord(item)
      || !hasExactKeys(item, ['id', 'display_name', 'registered_at', 'status'])
      || !isPositiveInteger(item.id)
      || typeof item.display_name !== 'string'
      || item.display_name.trim().length === 0
      || !isIso8601WithOffset(item.registered_at)
      || (item.status !== 'active' && item.status !== 'inactive')
    ) {
      return null
    }

    items.push({
      id: item.id,
      display_name: item.display_name,
      registered_at: item.registered_at,
      status: item.status,
    })
  }

  return {
    items,
    pagination: {
      current_page: currentPage,
      per_page: perPage,
      last_page: lastPage,
      total,
    },
  }
}

/** Calls a proposed endpoint that is not currently implemented by the backend. */
export async function getPlatformBusinessAccounts(
  filters: BusinessAccountFilters = {},
): Promise<PaginatedBusinessAccounts> {
  const response = await api.get<unknown>(PLATFORM_API_ENDPOINTS.businessAccounts, {
    params: filters,
  })
  const result = adaptPaginatedBusinessAccounts(platformResponseData(response.data))

  if (!result) throw new TypeError('Invalid platform business accounts response.')

  return result
}
