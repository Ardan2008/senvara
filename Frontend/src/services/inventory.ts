import api from '@/services/api'
import type { InventoryFilters, InventoryListResponse, InventorySummary, InventorySummaryResponse } from '@/types/inventory'

export async function getInventory(filters: InventoryFilters = {}) {
  const response = await api.get<InventoryListResponse>('/inventory', { params: filters })
  return response.data
}

export async function getInventorySummary(): Promise<InventorySummary> {
  const response = await api.get<InventorySummaryResponse>('/inventory/summary')
  return response.data.data
}

export async function getLowStockProducts(params: { per_page?: number; page?: number } = {}) {
  const response = await api.get<InventoryListResponse>('/inventory/low-stock', { params })
  return response.data
}

export async function getOutOfStockProducts(params: { per_page?: number; page?: number } = {}) {
  const response = await api.get<InventoryListResponse>('/inventory/out-of-stock', { params })
  return response.data
}
