export function formatIdrExact(value: string): string {
  if (!/^-?\d{1,13}(?:\.\d{1,2})?$/.test(value)) return 'IDR unavailable'

  const negative = value.startsWith('-')
  const unsigned = negative ? value.slice(1) : value
  const [whole = '0', fraction = ''] = unsigned.split('.')
  const groupedWhole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  const significantFraction = fraction.replace(/0+$/, '')

  return `IDR ${negative ? '-' : ''}${groupedWhole}${significantFraction ? `.${significantFraction}` : ''}`
}

export function formatChartDate(value: string): string {
  const date = new Date(`${value}T12:00:00`)
  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric' }).format(date)
}

export function formatChartDateShort(value: string): string {
  const date = new Date(`${value}T12:00:00`)
  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' }).format(date)
}

export function chartMoneyNumber(value: string): number {
  const amount = Number(value)
  return Number.isFinite(amount) ? amount : 0
}
