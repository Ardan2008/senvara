import api from '@/services/api'
import type { Sale, SaleListResponse, SalePayload, SaleResponse } from '@/types/sale'

export async function getSales(params: { search?: string; per_page?: number; page?: number } = {}) {
  const response = await api.get<SaleListResponse>('/sales', { params })
  return response.data
}

export async function getSale(id: number): Promise<Sale> {
  const response = await api.get<SaleResponse>(`/sales/${id}`)
  return response.data.data
}

export async function createSale(payload: SalePayload): Promise<Sale> {
  const response = await api.post<SaleResponse>('/sales', payload)
  return response.data.data
}
