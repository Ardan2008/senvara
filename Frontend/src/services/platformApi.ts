/**
 * Proposed platform API paths. These endpoints are not implemented by the
 * backend yet, so the service functions that use them are not operational.
 */
export const PLATFORM_API_ENDPOINTS = {
  statistics: '/platform/monitoring/statistics',
  businessAccounts: '/platform/business-accounts',
} as const

/** Extracts the documented success envelope without manufacturing a payload. */
export function platformResponseData(value: unknown): unknown {
  if (typeof value !== 'object' || value === null) {
    throw new TypeError('Invalid platform API response.')
  }

  const envelope = value as Record<string, unknown>

  if (envelope.status !== 'success' || !Object.hasOwn(envelope, 'data')) {
    throw new TypeError('Invalid platform API response.')
  }

  return envelope.data
}
