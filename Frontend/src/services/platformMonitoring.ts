import api from '@/services/api'
import {
  PLATFORM_API_ENDPOINTS,
  platformResponseData,
} from '@/services/platformApi'

import type {
  PlatformAIUsageStatistics,
  PlatformAITool,
  PlatformAIToolUsage,
  PlatformBusinessAccountStatistics,
  PlatformBusinessAccountSummary,
  PlatformBusinessActivityStatistics,
  PlatformDailyRevenue,
  PlatformDailyTransaction,
  PlatformMonitoringStatistics,
  PlatformOverviewStatistics,
} from '@/types/platformMonitoring'

const AI_TOOLS: PlatformAITool[] = [
  'get_sales_summary',
  'get_top_products',
  'calculate_profit',
  'generate_promotion_idea',
  'get_low_stock_products',
  'get_expense_summary',
  'render_business_chart',
]

function isRecord(value: unknown): value is Record<string, unknown> {
  return (
    typeof value === 'object'
    && value !== null
    && !Array.isArray(value)
  )
}

function isNonNegativeInteger(value: unknown): value is number {
  return (
    typeof value === 'number'
    && Number.isSafeInteger(value)
    && value >= 0
  )
}

function isMoney(value: unknown): value is string {
  return (
    typeof value === 'string'
    && /^\d+\.\d{2}$/.test(value)
  )
}

function isDate(value: unknown): value is string {
  if (typeof value !== 'string') return false

  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false

  const date = new Date(`${value}T00:00:00.000Z`)

  return (
    !Number.isNaN(date.getTime())
    && date.toISOString().slice(0, 10) === value
  )
}

function isPlatformAITool(value: unknown): value is PlatformAITool {
  return (
    typeof value === 'string'
    && AI_TOOLS.includes(value as PlatformAITool)
  )
}

function adaptBusinessAccounts(
  value: unknown,
): PlatformBusinessAccountSummary | null {
  if (!isRecord(value)) return null

  const { total, active, inactive } = value

  if (
    !isNonNegativeInteger(total)
    || !isNonNegativeInteger(active)
    || !isNonNegativeInteger(inactive)
    || total !== active + inactive
  ) {
    return null
  }

  return { total, active, inactive }
}

function adaptPlatformOverview(
  value: unknown,
): PlatformOverviewStatistics | null {
  if (!isRecord(value)) return null

  const { total_products, total_sales } = value

  if (
    !isNonNegativeInteger(total_products)
    || !isNonNegativeInteger(total_sales)
  ) {
    return null
  }

  return { total_products, total_sales }
}

function adaptDailyTransactions(
  value: unknown,
): PlatformDailyTransaction[] | null {
  if (!Array.isArray(value) || value.length !== 7) return null

  const result: PlatformDailyTransaction[] = []

  for (const item of value) {
    if (
      !isRecord(item)
      || !isDate(item.date)
      || !isNonNegativeInteger(item.total)
    ) {
      return null
    }

    result.push({
      date: item.date,
      total: item.total,
    })
  }

  return result
}

function adaptDailyRevenue(
  value: unknown,
): PlatformDailyRevenue[] | null {
  if (!Array.isArray(value) || value.length !== 7) return null

  const result: PlatformDailyRevenue[] = []

  for (const item of value) {
    if (
      !isRecord(item)
      || !isDate(item.date)
      || !isMoney(item.total)
    ) {
      return null
    }

    result.push({
      date: item.date,
      total: item.total,
    })
  }

  return result
}

function adaptBusinessActivity(
  value: unknown,
): PlatformBusinessActivityStatistics | null {
  if (
    !isRecord(value)
    || value.period !== 'last_7_days'
    || !isNonNegativeInteger(value.total_transactions)
    || !isMoney(value.total_revenue)
  ) {
    return null
  }

  const dailyTransactions = adaptDailyTransactions(
    value.daily_transactions,
  )

  const dailyRevenue = adaptDailyRevenue(value.daily_revenue)

  if (!dailyTransactions || !dailyRevenue) return null

  const transactionTotal = dailyTransactions.reduce(
    (sum, item) => sum + item.total,
    0,
  )

  if (transactionTotal !== value.total_transactions) return null

  if (
    dailyTransactions.some(
      (item, index) => item.date !== dailyRevenue[index]?.date,
    )
  ) {
    return null
  }

  return {
    period: 'last_7_days',
    total_transactions: value.total_transactions,
    total_revenue: value.total_revenue,
    daily_transactions: dailyTransactions,
    daily_revenue: dailyRevenue,
  }
}

function adaptAIToolUsage(
  value: unknown,
): PlatformAIToolUsage[] | null {
  if (!Array.isArray(value) || value.length !== AI_TOOLS.length) {
    return null
  }

  const result: PlatformAIToolUsage[] = []
  const seen = new Set<PlatformAITool>()

  for (const item of value) {
    if (
      !isRecord(item)
      || !isPlatformAITool(item.tool)
      || !isNonNegativeInteger(item.total)
      || seen.has(item.tool)
    ) {
      return null
    }

    seen.add(item.tool)

    result.push({
      tool: item.tool,
      total: item.total,
    })
  }

  if (seen.size !== AI_TOOLS.length) return null

  return result
}

function adaptAIUsage(
  value: unknown,
): PlatformAIUsageStatistics | null {
  if (
    !isRecord(value)
    || value.period !== 'last_7_days'
    || !isNonNegativeInteger(value.total_requests)
    || !isNonNegativeInteger(value.successful_requests)
    || !isNonNegativeInteger(value.failed_requests)
    || !isNonNegativeInteger(value.active_businesses)
    || !isNonNegativeInteger(value.recommendations_generated)
    || value.successful_requests + value.failed_requests
      > value.total_requests
  ) {
    return null
  }

  const tools = adaptAIToolUsage(value.tools)

  if (!tools) return null

  return {
    period: 'last_7_days',
    total_requests: value.total_requests,
    successful_requests: value.successful_requests,
    failed_requests: value.failed_requests,
    active_businesses: value.active_businesses,
    recommendations_generated: value.recommendations_generated,
    tools,
  }
}

export function adaptPlatformMonitoringStatistics(
  value: unknown,
): PlatformMonitoringStatistics | null {
  if (!isRecord(value)) return null

  const businessAccounts = adaptBusinessAccounts(
    value.business_accounts,
  )

  const businessActivity = adaptBusinessActivity(
    value.business_activity,
  )

  const platformOverview = adaptPlatformOverview(
    value.platform_overview,
  )

  const aiUsage = adaptAIUsage(value.ai_usage)

  if (
    !businessAccounts
    || !businessActivity
    || !platformOverview
    || !aiUsage
  ) {
    return null
  }

  return {
    business_accounts: businessAccounts,
    business_activity: businessActivity,
    platform_overview: platformOverview,
    ai_usage: aiUsage,
  }
}

export async function getPlatformMonitoringStatistics(): Promise<PlatformMonitoringStatistics> {
  const response = await api.get<unknown>(
    PLATFORM_API_ENDPOINTS.statistics,
  )

  const statistics = adaptPlatformMonitoringStatistics(
    platformResponseData(response.data),
  )

  if (!statistics) {
    throw new TypeError('Invalid platform monitoring statistics response.')
  }

  return statistics
}

/**
 * Temporary adapter for the existing dashboard.
 * Remove after PlatformDashboardPage uses the complete monitoring response.
 */
export async function getPlatformBusinessAccountStatistics(): Promise<PlatformBusinessAccountStatistics> {
  const statistics = await getPlatformMonitoringStatistics()

  return {
    total_business_accounts: statistics.business_accounts.total,
    active_business_accounts: statistics.business_accounts.active,
    inactive_business_accounts: statistics.business_accounts.inactive,
    total_products: statistics.platform_overview.total_products,
    total_sales: statistics.platform_overview.total_sales,
  }
}
