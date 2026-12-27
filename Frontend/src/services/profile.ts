import api from "@/services/api";
import type {
  ChangePasswordPayload,
  ProfileResponse,
} from "@/types/auth";

export async function updateProfile(
  formData: FormData,
): Promise<ProfileResponse> {
  // Laravel receives multipart form data through method spoofing.
  formData.set("_method", "PUT");

  const response = await api.post<ProfileResponse>(
    "/auth/profile",
    formData,
  );

  return response.data;
}

export async function removeProfilePhoto(): Promise<ProfileResponse> {
  const response = await api.delete<ProfileResponse>(
    "/auth/profile/photo",
  );

  return response.data;
}

export async function changePassword(
  credentials: ChangePasswordPayload,
): Promise<{ status: string; message: string }> {
  const response = await api.put<{
    status: string;
    message: string;
  }>(
    "/auth/password",
    credentials,
  );

  return response.data;
}

export async function getProfile(): Promise<ProfileResponse> {
  const response = await api.get<ProfileResponse>(
    "/auth/profile",
  );

  return response.data;
}
