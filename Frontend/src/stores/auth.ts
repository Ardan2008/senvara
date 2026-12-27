import { computed, ref } from "vue";
import { defineStore } from "pinia";
import axios from "axios";

import api, { resetSessionExpirationHandling } from "@/services/api";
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
  const isLoggingOut = ref(false);

  // A stored token is not considered authenticated until validated.
  const isSessionValidated = ref(false);
  const isRestoringSession = ref(Boolean(token.value));

  const isAuthenticated = computed(() =>
    Boolean(token.value && isSessionValidated.value),
  );

  function setAuth(data: AuthResponse) {
    token.value = data.access_token;
    user.value = data.user;
    isSessionValidated.value = true;

    sessionStorage.setItem(TOKEN_KEY, data.access_token);
    resetSessionExpirationHandling();
  }

  function updateUser(updatedUser: AuthUser) {
    if (!user.value || user.value.id !== updatedUser.id) {
      return;
    }

    user.value = {
      ...user.value,
      ...updatedUser,
    };
  }

  function clearAuth() {
    token.value = null;
    user.value = null;
    isSessionValidated.value = false;

    sessionStorage.removeItem(TOKEN_KEY);
  }

  async function register(credentials: RegisterCredentials) {
    if (isLoading.value) {
      throw new Error("An authentication request is already in progress.");
    }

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
    if (isLoading.value) {
      throw new Error("An authentication request is already in progress.");
    }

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

  function finishSessionRestoration() {
    isRestoringSession.value = false;
  }

  let logoutRequest: Promise<void> | null = null;

  function logout() {
    if (logoutRequest) return logoutRequest;

    isLoggingOut.value = true;
    const request = Promise.resolve().then(async () => {
      try {
        if (token.value) {
          await api.post("/auth/logout");
        }
      } finally {
        clearAuth();
        isLoggingOut.value = false;
        logoutRequest = null;
      }
    });

    logoutRequest = request;
    return request;
  }

  return {
    token,
    user,
    isLoading,
    isLoggingOut,
    isAuthenticated,
    isSessionValidated,
    isRestoringSession,
    register,
    login,
    fetchProfile,
    finishSessionRestoration,
    updateUser,
    logout,
    clearAuth,
  };
});
