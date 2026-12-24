import { computed, ref } from "vue";
import { defineStore } from "pinia";
import axios from "axios";

import api from "@/services/api";
import type {
  AuthResponse,
  AuthUser,
  LoginCredentials,
  ProfileResponse,
  RegisterCredentials,
} from "@/types/auth";

const TOKEN_KEY = "senvara_access_token";

export const useAuthStore = defineStore("auth", () => {
  const token = ref<string | null>(sessionStorage.getItem(TOKEN_KEY));

  const user = ref<AuthUser | null>(null);
  const isLoading = ref(false);

  // A stored token is not considered authenticated until validated.
  const isSessionValidated = ref(false);

  const isAuthenticated = computed(() =>
    Boolean(token.value && isSessionValidated.value),
  );

  function setAuth(data: AuthResponse) {
    token.value = data.access_token;
    user.value = data.user;
    isSessionValidated.value = true;

    sessionStorage.setItem(TOKEN_KEY, data.access_token);
  }

  function clearAuth() {
    token.value = null;
    user.value = null;
    isSessionValidated.value = false;

    sessionStorage.removeItem(TOKEN_KEY);
  }

  async function register(credentials: RegisterCredentials) {
    isLoading.value = true;

    try {
      const response = await api.post<AuthResponse>(
        "/auth/register",
        credentials,
      );

      const data = response.data;

      if (!data.access_token || !data.user) {
        throw new Error(
          "An account with this email may already exist.",
        );
      }

      // Registration does not automatically authenticate the user.
      // The user must sign in manually after creating an account.
      return data.user;
    } finally {
      isLoading.value = false;
    }
  }

  async function login(credentials: LoginCredentials) {
    isLoading.value = true;

    try {
      const response = await api.post<AuthResponse>(
        "/auth/login",
        credentials,
      );

      setAuth(response.data);

      return response.data.user;
    } finally {
      isLoading.value = false;
    }
  }

  async function fetchProfile() {
    if (!token.value) {
      clearAuth();
      return null;
    }

    // Require successful validation before granting access.
    isSessionValidated.value = false;
    user.value = null;

    try {
      const response = await api.get<ProfileResponse>(
        "/auth/profile",
      );

      user.value = response.data.user;
      isSessionValidated.value = true;

      return response.data.user;
    } catch (error) {
      if (
        axios.isAxiosError(error) &&
        error.response?.status === 401
      ) {
        clearAuth();
      }

      // Keep the stored token for temporary network/server failures.
      // It remains unauthenticated until profile validation succeeds.
      throw error;
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await api.post("/auth/logout");
      }
    } finally {
      clearAuth();
    }
  }

  return {
    token,
    user,
    isLoading,
    isAuthenticated,
    isSessionValidated,
    register,
    login,
    fetchProfile,
    logout,
    clearAuth,
  };
});
