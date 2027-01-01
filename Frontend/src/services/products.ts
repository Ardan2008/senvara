import api from '@/services/api'

import type {
  NextSkuResponse,
  Product,
  ProductFilters,
  ProductListResponse,
  ProductPayload,
  ProductResponse,
} from '@/types/product'

export type ProductUpdatePayload = Partial<ProductPayload>

export async function getProducts(
  filters: ProductFilters = {},
): Promise<ProductListResponse> {
  const response = await api.get<ProductListResponse>('/products', {
    params: filters,
  })

  return response.data
}

export async function getProduct(
  id: number,
): Promise<Product> {
  const response = await api.get<ProductResponse>(`/products/${id}`)

  return response.data.data
}

export async function getNextProductSku(
  name: string,
  signal?: AbortSignal,
): Promise<string> {
  const response = await api.get<NextSkuResponse>('/products/next-sku', {
    params: { name },
    signal,
  })

  return response.data.data.sku
}

export async function createProduct(
  payload: ProductPayload,
): Promise<Product> {
  const response = await api.post<ProductResponse>(
    '/products',
    payload,
  )

  return response.data.data
}

export async function updateProduct(
  id: number,
  payload: ProductUpdatePayload,
): Promise<Product> {
  const response = await api.put<ProductResponse>(
    `/products/${id}`,
    payload,
  )

  return response.data.data
}

export async function deleteProduct(
  id: number,
): Promise<void> {
  await api.delete(`/products/${id}`)
}
