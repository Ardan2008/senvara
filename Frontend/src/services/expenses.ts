import api from '@/services/api'
import type { Expense, ExpenseFilters, ExpenseListResponse, ExpensePayload, ExpenseResponse, ExpenseUpdatePayload } from '@/types/expense'

export async function getExpenses(filters: ExpenseFilters = {}) {
  const response = await api.get<ExpenseListResponse>('/expenses', { params: filters })
  return response.data
}

export async function getExpense(id: number): Promise<Expense> {
  const response = await api.get<ExpenseResponse>(`/expenses/${id}`)
  return response.data.data
}

export async function createExpense(payload: ExpensePayload): Promise<Expense> {
  const response = await api.post<ExpenseResponse>('/expenses', payload)
  return response.data.data
}

export async function updateExpense(id: number, payload: ExpenseUpdatePayload): Promise<Expense> {
  const response = await api.put<ExpenseResponse>(`/expenses/${id}`, payload)
  return response.data.data
}

export async function deleteExpense(id: number): Promise<void> {
  await api.delete(`/expenses/${id}`)
}
