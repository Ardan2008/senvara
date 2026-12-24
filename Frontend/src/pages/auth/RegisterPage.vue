<script setup lang="ts">
import { computed, ref } from "vue";
import { RouterLink, useRouter } from "vue-router";
import {
  ArrowLeft,
  ArrowRight,
  Eye,
  EyeOff,
  LoaderCircle,
  LockKeyhole,
  Mail,
  UserRound,
  Sparkles,
  CheckCircle2,
} from "lucide-vue-next";
import axios from "axios";

import { useAuthStore } from "@/stores/auth";
import { useNotification } from "@/composables/useNotification";

import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Alert, AlertDescription } from "@/components/ui/alert";

const authStore = useAuthStore();
const notify = useNotification();
const router = useRouter();

const name = ref("");
const email = ref("");
const password = ref("");
const passwordConfirmation = ref("");

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

const feedback = ref("");
const feedbackType = ref<"success" | "error">("error");

const passwordsMatch = computed(
  () =>
    !passwordConfirmation.value ||
    password.value === passwordConfirmation.value,
);

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const response = error.response;

    if (response?.status === 422) {
      const errors = response.data?.errors;

      if (errors && typeof errors === "object") {
        const firstError = Object.values(errors)
          .flat()
          .find((message) => typeof message === "string");

        if (firstError) {
          return firstError;
        }
      }

      return "Please check your registration details.";
    }

    if (response?.status === 429) {
      return "Too many registration attempts. Please try again later.";
    }

    if (!response) {
      return "Unable to connect to the server. Please try again.";
    }

    return "Account creation could not be completed. Please try again.";
  }

  if (
    error instanceof Error &&
    error.message === "An account with this email may already exist."
  ) {
    return "An account with this email may already exist.";
  }

  return "Account creation could not be completed. Please try again.";
}

async function handleSubmit() {
  if (authStore.isLoading) return;

  feedback.value = "";

  if (password.value.length < 8) {
    feedbackType.value = "error";
    feedback.value = "Password must contain at least 8 characters.";
    return;
  }

  if (password.value !== passwordConfirmation.value) {
    feedbackType.value = "error";
    feedback.value = "Password confirmation does not match.";
    return;
  }

  try {
    await authStore.register({
      name: name.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });

    password.value = "";
    passwordConfirmation.value = "";

    // Redirect to login after successful registration.
    await router.replace({
      name: "login",
      query: {
        registered: "1",
      },
    });
  } catch (error) {
    const message = getErrorMessage(error);
    const status = axios.isAxiosError(error)
      ? error.response?.status
      : undefined;

    if (
      status === 422 ||
      status === 429 ||
      (error instanceof Error &&
        error.message === "An account with this email may already exist.")
    ) {
      feedbackType.value = "error";
      feedback.value = message;
    } else {
      notify.error(message, { dedupeKey: "registration-request-error" });
    }
  }
}
</script>

<template>
  <main class="grid min-h-screen bg-background lg:grid-cols-2">
    <!-- Brand Panel -->
    <section
      class="relative hidden overflow-hidden bg-brand-navy px-12 py-12 lg:flex lg:flex-col lg:justify-between xl:px-20"
    >
      <div
        class="pointer-events-none absolute -right-40 top-20 size-120 rounded-full bg-brand-cyan/20 blur-3xl"
      />
      <div
        class="pointer-events-none absolute -bottom-48 -left-40 size-120 rounded-full bg-brand-blue/30 blur-3xl"
      />

      <RouterLink to="/" class="relative inline-flex w-fit">
        <span class="text-3xl font-extrabold tracking-tight text-white">
          SENVARA
        </span>
      </RouterLink>

      <div class="relative max-w-xl py-16">
        <div
          class="mb-7 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-4 py-2 text-sm font-medium text-cyan-100"
        >
          <Sparkles class="size-4 text-brand-cyan" />
          Start Your Journey
        </div>

        <h1
          class="text-4xl font-extrabold leading-tight tracking-tight text-white xl:text-5xl"
        >
          Build a Smarter Way to
          <span class="text-brand-cyan">Run Your Business.</span>
        </h1>

        <p class="mt-6 max-w-lg text-base leading-8 text-blue-100/75">
          Create your SENVARA account and bring your business operations,
          insights, and AI assistance together.
        </p>

        <div class="mt-12 space-y-5">
          <div class="flex items-center gap-4">
            <div
              class="flex size-10 items-center justify-center rounded-xl bg-white/10 text-brand-cyan"
            >
              <CheckCircle2 class="size-5" />
            </div>
            <p class="text-sm font-medium text-blue-100/90">
              Organize your daily business activities.
            </p>
          </div>

          <div class="flex items-center gap-4">
            <div
              class="flex size-10 items-center justify-center rounded-xl bg-white/10 text-brand-cyan"
            >
              <Sparkles class="size-5" />
            </div>
            <p class="text-sm font-medium text-blue-100/90">
              Discover insights with AI assistance.
            </p>
          </div>
        </div>
      </div>

      <p class="relative text-xs text-blue-100/50">
        © {{ new Date().getFullYear() }} SENVARA. All rights reserved.
      </p>
    </section>

    <!-- Register Form -->
    <section
      class="flex min-h-screen items-center justify-center px-6 py-12 sm:px-10"
    >
      <div class="w-full max-w-md">
        <RouterLink
          to="/"
          class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition-colors hover:text-brand-blue"
        >
          <ArrowLeft class="size-4" />
          Back to Home
        </RouterLink>

        <!-- Mobile Brand -->
        <RouterLink to="/" class="mb-8 inline-flex lg:hidden">
          <span class="text-2xl font-extrabold tracking-tight text-brand-navy">
            SENVARA
          </span>
        </RouterLink>

        <div class="mb-7">
          <p class="text-sm font-semibold text-brand-blue">GET STARTED</p>

          <h2
            class="mt-3 text-3xl font-extrabold tracking-tight text-brand-navy"
          >
            Create your account
          </h2>

          <p class="mt-3 text-sm leading-6 text-slate-500">
            Set up your account to start managing your business with SENVARA.
          </p>
        </div>

        <Card class="border-slate-200 bg-white shadow-sm">
          <CardHeader class="space-y-1 pb-5">
            <CardTitle class="text-lg text-brand-navy">
              Create Account
            </CardTitle>

            <CardDescription>
              Enter your details to get started.
            </CardDescription>
          </CardHeader>

          <CardContent>
            <form class="space-y-5" @submit.prevent="handleSubmit">
              <!-- Full Name -->
              <div class="space-y-2">
                <Label for="name" class="text-sm font-semibold text-slate-700">
                  Full Name
                </Label>

                <div class="relative">
                  <UserRound
                    class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                  />

                  <Input
                    id="name"
                    v-model.trim="name"
                    type="text"
                    placeholder="Enter your full name"
                    autocomplete="name"
                    required
                    class="h-12 pl-10"
                  />
                </div>
              </div>

              <!-- Email -->
              <div class="space-y-2">
                <Label for="email" class="text-sm font-semibold text-slate-700">
                  Email Address
                </Label>

                <div class="relative">
                  <Mail
                    class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                  />

                  <Input
                    id="email"
                    v-model.trim="email"
                    type="email"
                    placeholder="you@example.com"
                    autocomplete="email"
                    required
                    class="h-12 pl-10"
                  />
                </div>
              </div>

              <!-- Password -->
              <div class="space-y-2">
                <Label
                  for="password"
                  class="text-sm font-semibold text-slate-700"
                >
                  Password
                </Label>

                <div class="relative">
                  <LockKeyhole
                    class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                  />

                  <Input
                    id="password"
                    v-model="password"
                    :type="showPassword ? 'text' : 'password'"
                    placeholder="Create a password"
                    autocomplete="new-password"
                    minlength="8"
                    required
                    class="h-12 pl-10 pr-12"
                  />

                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="
                      showPassword ? 'Hide password' : 'Show password'
                    "
                    class="absolute right-1 top-1/2 size-9 -translate-y-1/2 text-slate-400 hover:text-brand-blue"
                    @click="showPassword = !showPassword"
                  >
                    <EyeOff v-if="showPassword" class="size-4" />
                    <Eye v-else class="size-4" />
                  </Button>
                </div>

                <p class="text-xs text-slate-400">Use at least 8 characters.</p>
              </div>

              <!-- Confirm Password -->
              <div class="space-y-2">
                <Label
                  for="password-confirmation"
                  class="text-sm font-semibold text-slate-700"
                >
                  Confirm Password
                </Label>

                <div class="relative">
                  <LockKeyhole
                    class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                  />

                  <Input
                    id="password-confirmation"
                    v-model="passwordConfirmation"
                    :type="showPasswordConfirmation ? 'text' : 'password'"
                    placeholder="Re-enter your password"
                    autocomplete="new-password"
                    required
                    :aria-invalid="!passwordsMatch"
                    class="h-12 pl-10 pr-12"
                  />

                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="
                      showPasswordConfirmation
                        ? 'Hide password'
                        : 'Show password'
                    "
                    class="absolute right-1 top-1/2 size-9 -translate-y-1/2 text-slate-400 hover:text-brand-blue"
                    @click="
                      showPasswordConfirmation = !showPasswordConfirmation
                    "
                  >
                    <EyeOff v-if="showPasswordConfirmation" class="size-4" />
                    <Eye v-else class="size-4" />
                  </Button>
                </div>

                <p
                  v-if="!passwordsMatch"
                  class="text-xs font-medium text-destructive"
                >
                  Passwords do not match.
                </p>
              </div>

              <!-- Feedback -->
              <Alert
                v-if="feedback"
                :class="
                  feedbackType === 'success'
                    ? 'border-brand-blue/20 bg-brand-ice text-brand-blue'
                    : 'border-destructive/30 bg-destructive/5 text-destructive'
                "
                :role="feedbackType === 'error' ? 'alert' : 'status'"
              >
                <AlertDescription>
                  {{ feedback }}
                </AlertDescription>
              </Alert>

              <!-- Submit -->
              <Button
                type="submit"
                :disabled="authStore.isLoading"
                :aria-busy="authStore.isLoading"
                class="h-12 w-full gap-2 bg-brand-blue font-semibold text-white shadow-sm transition-all hover:bg-brand-navy"
              >
                <LoaderCircle
                  v-if="authStore.isLoading"
                  class="size-4 animate-spin motion-reduce:animate-none"
                  aria-hidden="true"
                />
                <ArrowRight v-else class="size-4" aria-hidden="true" />

                <span>
                  {{
                    authStore.isLoading ? "Creating account…" : "Create Account"
                  }}
                </span>
              </Button>
            </form>

            <div class="my-6 border-t border-slate-100" />

            <p class="text-center text-sm text-slate-500">
              Already have an account?
              <RouterLink
                to="/login"
                class="font-semibold text-brand-blue transition-colors hover:text-brand-navy"
              >
                Sign In
              </RouterLink>
            </p>
          </CardContent>
        </Card>
      </div>
    </section>
  </main>
</template>
