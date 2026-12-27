export interface PlatformBusinessAccountStatistics {
  total_business_accounts: number
  active_business_accounts: number
  inactive_business_accounts: number
  total_products?: number
  total_sales?: number
}

export interface PlatformBusinessAccountSummary {
  total: number
  active: number
  inactive: number
}

export interface PlatformOverviewStatistics {
  total_products: number
  total_sales: number
}

export interface PlatformDailyTransaction {
  date: string
  total: number
}

export interface PlatformDailyRevenue {
  date: string
  total: string
}

export interface PlatformBusinessActivityStatistics {
  period: 'last_7_days'
  total_transactions: number
  total_revenue: string
  daily_transactions: PlatformDailyTransaction[]
  daily_revenue: PlatformDailyRevenue[]
}

export type PlatformAITool =
  | 'get_sales_summary'
  | 'get_top_products'
  | 'calculate_profit'
  | 'generate_promotion_idea'
  | 'get_low_stock_products'
  | 'get_expense_summary'
  | 'render_business_chart'

export interface PlatformAIToolUsage {
  tool: PlatformAITool
  total: number
}

export interface PlatformAIUsageStatistics {
  period: 'last_7_days'
  total_requests: number
  successful_requests: number
  failed_requests: number
  active_businesses: number
  recommendations_generated: number
  tools: PlatformAIToolUsage[]
}

export interface PlatformMonitoringStatistics {
  business_accounts: PlatformBusinessAccountSummary
  business_activity: PlatformBusinessActivityStatistics
  platform_overview: PlatformOverviewStatistics
  ai_usage: PlatformAIUsageStatistics
}

export type PlatformStatisticsState =
  | 'loading'
  | 'unavailable'
  | 'error'
  | 'ready'
