
<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue";
import { useRouter } from "vue-router";
import axios from "axios";
import {
  Camera,
  CalendarDays,
  LoaderCircle,
  LockKeyhole,
  Trash2,
  UserRound,
  ShieldCheck,
  Mail,
  CheckCircle2,
  ArrowRight,
} from "lucide-vue-next";

import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useAuthStore } from "@/stores/auth";
import {
  changePassword,
  removeProfilePhoto,
  updateProfile,
} from "@/services/profile";

const authStore = useAuthStore();
const router = useRouter();

const fullName = ref(authStore.user?.name ?? "");
const selectedPhoto = ref<File | null>(null);
const previewUrl = ref<string | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

const currentPassword = ref("");
const newPassword = ref("");
const passwordConfirmation = ref("");

const isSaving = ref(false);
const isRemovingPhoto = ref(false);
const isChangingPassword = ref(false);

const profileError = ref("");
const profileSuccess = ref("");
const passwordError = ref("");

const canChangePassword = computed(() =>
  authStore.user?.role === "platform_admin" ||
  authStore.user?.role === "business_owner",
);

const roleLabel = computed(() => {
  switch (authStore.user?.role) {
    case "platform_owner":
      return "Platform Owner";
    case "platform_admin":
      return "Platform Admin";
    case "business_owner":
      return "Business Owner";
    default:
      return "Account";
  }
});

const initials = computed(() =>
  (authStore.user?.name ?? "U")
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join(""),
);

const avatarUrl = computed(() =>
  previewUrl.value ?? authStore.user?.profile_photo_url ?? null,
);

const memberSince = computed(() => {
  const value = authStore.user?.created_at;
  if (!value) return "Unavailable";

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "Unavailable";

  return new Intl.DateTimeFormat("en-US", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(date);
});

const isBusy = computed(() =>
  isSaving.value || isRemovingPhoto.value || isChangingPassword.value,
);

function errorMessage(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as {
      message?: string;
      errors?: Record<string, string[]>;
    } | undefined;

    if (data?.errors) {
      const first = Object.values(data.errors).flat()[0];
      if (first) return first;
    }

    return data?.message || fallback;
  }

  return fallback;
}

function clearPhotoSelection() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value);
  }

  previewUrl.value = null;
  selectedPhoto.value = null;

  if (fileInput.value) {
    fileInput.value.value = "";
  }
}

function selectPhoto(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];

  if (!file) return;

  profileError.value = "";
  profileSuccess.value = "";

  const allowedTypes = [
    "image/jpeg",
    "image/png",
    "image/webp",
  ];

  if (!allowedTypes.includes(file.type)) {
    profileError.value = "Please select a JPG, PNG, or WebP image.";
    input.value = "";
    return;
  }

  if (file.size > 2 * 1024 * 1024) {
    profileError.value = "The profile photo must not exceed 2 MB.";
    input.value = "";
    return;
  }

  clearPhotoSelection();
  selectedPhoto.value = file;
  previewUrl.value = URL.createObjectURL(file);
}

async function saveProfile() {
  if (isBusy.value) return;

  profileError.value = "";
  profileSuccess.value = "";

  const name = fullName.value.trim();

  if (!name || name.length > 100) {
    profileError.value = "Enter a full name of up to 100 characters.";
    return;
  }

  const data = new FormData();
  data.append("name", name);

  if (selectedPhoto.value) {
    data.append("profile_photo", selectedPhoto.value);
  }

  isSaving.value = true;

  try {
    const response = await updateProfile(data);
    authStore.updateUser(response.user);
    fullName.value = response.user.name;
    clearPhotoSelection();
    profileSuccess.value = "Profile updated successfully.";
  } catch (error) {
    profileError.value = errorMessage(error, "Unable to update your profile.");
  } finally {
    isSaving.value = false;
  }
}

async function handleRemovePhoto() {
  if (isBusy.value) return;

  profileError.value = "";
  profileSuccess.value = "";

  if (selectedPhoto.value) {
    clearPhotoSelection();
    return;
  }

  isRemovingPhoto.value = true;

  try {
    const response = await removeProfilePhoto();
    authStore.updateUser(response.user);
    profileSuccess.value = "Profile photo removed.";
  } catch (error) {
    profileError.value = errorMessage(error, "Unable to remove your profile photo.");
  } finally {
    isRemovingPhoto.value = false;
  }
}

async function handleChangePassword() {
  if (isBusy.value || !canChangePassword.value) return;

  passwordError.value = "";

  if (newPassword.value.length < 8) {
    passwordError.value = "The new password must contain at least 8 characters.";
    return;
  }

  if (newPassword.value !== passwordConfirmation.value) {
    passwordError.value = "The password confirmation does not match.";
    return;
  }

  isChangingPassword.value = true;

  try {
    await changePassword({
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: passwordConfirmation.value,
    });

    const loginName = authStore.user?.role === "platform_admin"
      ? "platform.login"
      : "login";

    currentPassword.value = "";
    newPassword.value = "";
    passwordConfirmation.value = "";

    authStore.clearAuth();
    await router.replace({ name: loginName });
  } catch (error) {
    passwordError.value = errorMessage(error, "Unable to change your password.");
  } finally {
    isChangingPassword.value = false;
  }
}

onBeforeUnmount(clearPhotoSelection);
</script>

<template>
  <div class="mx-auto w-full max-w-5xl space-y-7 pb-8">

    <!-- Page Heading -->
    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <div class="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-[#2457B8]">
          <span class="size-1.5 rounded-full bg-[#2457B8]" />
          Account Settings
        </div>

        <h1 class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-3xl">
          My Profile
        </h1>

        <p class="mt-1.5 text-sm text-slate-500">
          Manage your personal information and account security.
        </p>
      </div>

      <div class="flex items-center gap-2 self-start rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700 sm:self-auto">
        <ShieldCheck class="size-3.5" />
        Active Account
      </div>
    </div>

    <!-- Profile Overview -->
    <Card class="overflow-hidden gap-0 rounded-2xl border-slate-200/80 bg-white p-0 shadow-sm">
      <div class="relative overflow-hidden border-b border-slate-100 bg-linear-to-r from-[#F5F8FF] via-[#F8FAFF] to-white px-5 py-6 sm:px-7">
        <div class="pointer-events-none absolute -right-12 -top-24 size-64 rounded-full border-35 border-[#2457B8]/[0.035]" />
        <div class="pointer-events-none absolute -right-2 -top-16 size-40 rounded-full border-20 border-[#2457B8]/[0.035]" />

        <div class="relative flex flex-col gap-5 sm:flex-row sm:items-center">
          <div class="relative w-fit shrink-0">
            <div class="flex size-24 items-center justify-center overflow-hidden rounded-full border-4 border-white bg-[#E8F1FF] text-3xl font-bold text-[#2457B8] shadow-md ring-1 ring-slate-200/70">
              <img
                v-if="avatarUrl"
                :src="avatarUrl"
                alt="Profile photo"
                class="size-full object-cover"
              />
              <span v-else>{{ initials }}</span>
            </div>

            <div class="absolute bottom-0 right-0 flex size-7 items-center justify-center rounded-full border-[3px] border-white bg-emerald-500 text-white">
              <CheckCircle2 class="size-3.5" />
            </div>
          </div>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="truncate text-xl font-bold tracking-tight text-[#172B67] sm:text-2xl">
                {{ authStore.user?.name || "User" }}
              </h2>
              <span class="rounded-full border border-[#DCE8FF] bg-white/80 px-2.5 py-1 text-[11px] font-semibold text-[#2457B8]">
                {{ roleLabel }}
              </span>
            </div>

            <p class="mt-1 flex items-center gap-2 text-sm text-slate-500">
              <Mail class="size-3.5 shrink-0" />
              <span class="truncate">{{ authStore.user?.email }}</span>
            </p>

            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-500">
              <span class="inline-flex items-center gap-1.5">
                <CalendarDays class="size-3.5" />
                Member since {{ memberSince }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- Personal Information -->
      <div class="p-5 sm:p-7">
        <div class="mb-6 flex items-start gap-3">
          <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#EEF4FF] text-[#2457B8]">
            <UserRound class="size-5" />
          </div>

          <div>
            <h3 class="font-semibold text-[#172B67]">Personal Information</h3>
            <p class="mt-0.5 text-xs text-slate-500">
              Update your name and profile photo.
            </p>
          </div>
        </div>

        <form class="space-y-6" @submit.prevent="saveProfile">
          <!-- Photo Upload -->
          <div class="flex flex-col gap-4 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
              <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white text-slate-500 shadow-sm ring-1 ring-slate-200">
                <Camera class="size-5" />
              </div>

              <div>
                <p class="text-sm font-semibold text-slate-700">
                  Profile Photo
                </p>
                <p class="mt-0.5 text-xs text-slate-500">
                  JPG, PNG or WebP · Maximum 2 MB
                </p>
              </div>
            </div>

            <input
              ref="fileInput"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              class="hidden"
              :disabled="isBusy"
              @change="selectPhoto"
            />

            <div class="flex flex-wrap gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-9 border-slate-200 bg-white text-slate-700 hover:border-[#2457B8] hover:bg-[#F5F8FF] hover:text-[#2457B8]"
                :disabled="isBusy"
                @click="fileInput?.click()"
              >
                <Camera class="size-4" />
                Change Photo
              </Button>

              <Button
                v-if="avatarUrl"
                type="button"
                variant="ghost"
                size="sm"
                class="h-9 text-slate-500 hover:bg-red-50 hover:text-red-600"
                :disabled="isBusy"
                @click="handleRemovePhoto"
              >
                <Trash2 class="size-4" />
                {{ selectedPhoto ? "Cancel" : "Remove" }}
              </Button>
            </div>
          </div>

          <!-- Form Fields -->
          <div class="grid gap-x-5 gap-y-5 sm:grid-cols-2">
            <div class="space-y-2">
              <Label for="profile-name" class="text-xs font-semibold text-slate-600">
                Full Name
              </Label>
              <Input
                id="profile-name"
                v-model="fullName"
                required
                maxlength="100"
                :disabled="isBusy"
                class="h-10 border-slate-200 bg-white shadow-none transition-colors focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
                placeholder="Enter your full name"
              />
            </div>

            <div class="space-y-2">
              <Label for="profile-email" class="text-xs font-semibold text-slate-600">
                Email Address
              </Label>
              <Input
                id="profile-email"
                :model-value="authStore.user?.email ?? ''"
                readonly
                class="h-10 border-slate-200 bg-slate-50 text-slate-500 shadow-none"
              />
              <p class="text-[11px] text-slate-400">
                Your email address cannot be changed here.
              </p>
            </div>

            <div class="space-y-2">
              <Label class="text-xs font-semibold text-slate-600">
                Account Role
              </Label>
              <div class="flex h-10 items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-3 text-sm text-slate-600">
                <ShieldCheck class="size-4 text-[#2457B8]" />
                {{ roleLabel }}
              </div>
            </div>

            <div class="space-y-2">
              <Label class="text-xs font-semibold text-slate-600">
                Member Since
              </Label>
              <div class="flex h-10 items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-3 text-sm text-slate-600">
                <CalendarDays class="size-4 text-[#2457B8]" />
                {{ memberSince }}
              </div>
            </div>
          </div>

          <!-- Feedback -->
          <div
            v-if="profileError"
            role="alert"
            class="flex items-start gap-2.5 rounded-lg border border-red-100 bg-red-50 px-3.5 py-3 text-sm text-red-700"
          >
            <span class="mt-0.5 size-1.5 shrink-0 rounded-full bg-red-500" />
            {{ profileError }}
          </div>

          <div
            v-if="profileSuccess"
            role="status"
            class="flex items-start gap-2.5 rounded-lg border border-emerald-100 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-700"
          >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
            {{ profileSuccess }}
          </div>

          <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-slate-400">
              Make sure your information is up to date.
            </p>

            <Button
              type="submit"
              :disabled="isBusy"
              class="h-10 bg-[#2457B8] px-5 font-medium text-white shadow-sm shadow-[#2457B8]/15 transition-all hover:bg-[#172B67] hover:shadow-md disabled:opacity-60"
            >
              <LoaderCircle v-if="isSaving" class="size-4 animate-spin" />
              <span>{{ isSaving ? "Saving Changes..." : "Save Changes" }}</span>
              <ArrowRight v-if="!isSaving" class="size-4" />
            </Button>
          </div>
        </form>
      </div>
    </Card>

    <!-- Change Password -->
    <Card
      v-if="canChangePassword"
      class="gap-0 rounded-2xl border-slate-200/80 bg-white p-5 shadow-sm sm:p-7"
    >
      <div class="mb-6 flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#EEF4FF] text-[#2457B8]">
          <LockKeyhole class="size-5" />
        </div>

        <div class="min-w-0 flex-1">
          <h3 class="font-semibold text-[#172B67]">Change Password</h3>
          <p class="mt-0.5 text-xs text-slate-500">
            Keep your account secure with a strong password.
          </p>
        </div>

        <span class="hidden items-center gap-1.5 rounded-full bg-slate-50 px-2.5 py-1 text-[10px] font-medium text-slate-500 sm:inline-flex">
          <LockKeyhole class="size-3" />
          Security
        </span>
      </div>

      <div class="mb-6 flex items-start gap-3 rounded-lg border border-blue-100 bg-blue-50/70 p-3.5">
        <ShieldCheck class="mt-0.5 size-4 shrink-0 text-[#2457B8]" />
        <p class="text-xs leading-relaxed text-slate-600">
          For your security, you will be signed out and asked to log in again after changing your password.
        </p>
      </div>

      <form class="space-y-5" @submit.prevent="handleChangePassword">
        <div class="space-y-2">
          <Label for="current-password" class="text-xs font-semibold text-slate-600">
            Current Password
          </Label>
          <Input
            id="current-password"
            v-model="currentPassword"
            type="password"
            autocomplete="current-password"
            required
            maxlength="128"
            :disabled="isBusy"
            class="h-10 border-slate-200 shadow-none focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
            placeholder="Enter your current password"
          />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
          <div class="space-y-2">
            <Label for="new-password" class="text-xs font-semibold text-slate-600">
              New Password
            </Label>
            <Input
              id="new-password"
              v-model="newPassword"
              type="password"
              autocomplete="new-password"
              required
              minlength="8"
              maxlength="128"
              :disabled="isBusy"
              class="h-10 border-slate-200 shadow-none focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
              placeholder="Minimum 8 characters"
            />
            <p class="text-[11px] text-slate-400">
              Use at least 8 characters.
            </p>
          </div>

          <div class="space-y-2">
            <Label for="confirm-password" class="text-xs font-semibold text-slate-600">
              Confirm New Password
            </Label>
            <Input
              id="confirm-password"
              v-model="passwordConfirmation"
              type="password"
              autocomplete="new-password"
              required
              :disabled="isBusy"
              class="h-10 border-slate-200 shadow-none focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/15"
              placeholder="Re-enter your new password"
            />
          </div>
        </div>

        <div
          v-if="passwordError"
          role="alert"
          class="flex items-start gap-2.5 rounded-lg border border-red-100 bg-red-50 px-3.5 py-3 text-sm text-red-700"
        >
          <span class="mt-0.5 size-1.5 shrink-0 rounded-full bg-red-500" />
          {{ passwordError }}
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5">
          <Button
            type="submit"
            variant="outline"
            :disabled="isBusy"
            class="h-10 border-slate-200 px-5 font-medium text-[#2457B8] transition-colors hover:border-[#2457B8] hover:bg-[#F5F8FF] hover:text-[#172B67]"
          >
            <LoaderCircle v-if="isChangingPassword" class="size-4 animate-spin" />
            <LockKeyhole v-else class="size-4" />
            {{ isChangingPassword ? "Updating Password..." : "Update Password" }}
          </Button>
        </div>
      </form>
    </Card>

  </div>
</template>
