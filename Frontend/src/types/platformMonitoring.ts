export interface PlatformBusinessAccountStatistics {
  total_business_accounts: number
  active_business_accounts: number
  inactive_business_accounts: number
}

export type PlatformStatisticsState = 'loading' | 'unavailable' | 'error' | 'ready'
