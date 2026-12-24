import type { PlatformBusinessAccountStatistics } from '@/types/platformMonitoring'

function isNonNegativeInteger(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
}

export function adaptPlatformBusinessAccountStatistics(
  value: unknown,
): PlatformBusinessAccountStatistics | null {
  if (typeof value !== 'object' || value === null) return null

  const statistics = value as Record<string, unknown>
  const total = statistics.total_business_accounts
  const active = statistics.active_business_accounts
  const inactive = statistics.inactive_business_accounts

  if (
    !isNonNegativeInteger(total)
    || !isNonNegativeInteger(active)
    || !isNonNegativeInteger(inactive)
    || total !== active + inactive
  ) {
    return null
  }

  return {
    total_business_accounts: total,
    active_business_accounts: active,
    inactive_business_accounts: inactive,
  }
}
