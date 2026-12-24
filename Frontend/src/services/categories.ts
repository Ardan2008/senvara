import api from "@/services/api";

import type {
  Category,
  CategoryDeleteResponse,
  CategoryListResponse,
  CategoryPayload,
  CategoryResponse,
} from "@/types/category";

export async function getCategories(): Promise<Category[]> {
  const response = await api.get<CategoryListResponse>("/categories");

  return response.data.data;
}

export async function getCategory(id: number): Promise<Category> {
  const response = await api.get<CategoryResponse>(`/categories/${id}`);

  return response.data.data;
}

export async function createCategory(
  payload: CategoryPayload,
): Promise<Category> {
  const response = await api.post<CategoryResponse>("/categories", payload);

  return response.data.data;
}

export async function updateCategory(
  id: number,
  payload: CategoryPayload,
): Promise<Category> {
  const response = await api.put<CategoryResponse>(
    `/categories/${id}`,
    payload,
  );

  return response.data.data;
}

export async function deleteCategory(id: number): Promise<void> {
  await api.delete<CategoryDeleteResponse>(`/categories/${id}`);
}
