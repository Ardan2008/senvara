<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import {
  ArrowLeft,
  ArrowRight,
  Eye,
  EyeOff,
  LoaderCircle,
  LockKeyhole,
  Sparkles,
} from "lucide-vue-next";
import axios from "axios";
import gsap from "gsap";

import { useAuthStore } from "@/stores/auth";
import { useNotification } from "@/composables/useNotification";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Alert, AlertDescription } from "@/components/ui/alert";

const authStore = useAuthStore();
const notify = useNotification();
const route = useRoute();
const router = useRouter();

const pageRef = ref<HTMLElement | null>(null);
let animationContext: gsap.Context | null = null;

const email = ref("");
const password = ref("");
const showPassword = ref(false);

const feedback = ref(
  route.query.registered === "1"
    ? "Your account has been created successfully. Please sign in."
    : "",
);

const feedbackType = ref<"success" | "error">(
  route.query.registered === "1" ? "success" : "error",
);

onMounted(() => {
  if (!pageRef.value) return;

  animationContext = gsap.context(() => {
    const media = gsap.matchMedia();

    media.add("(prefers-reduced-motion: no-preference)", () => {
      const timeline = gsap.timeline({
        defaults: {
          ease: "power3.out",
        },
      });

      timeline
        .fromTo(
          '[data-gsap="form-panel"]',
          { autoAlpha: 0, y: 18 },
          { autoAlpha: 1, y: 0, duration: 0.7 },
        )
        .fromTo(
          '[data-gsap="form-header"]',
          { autoAlpha: 0, y: 12 },
          { autoAlpha: 1, y: 0, duration: 0.55 },
          "-=0.38",
        )
        .fromTo(
          '[data-gsap="form-content"]',
          { autoAlpha: 0, y: 14 },
          { autoAlpha: 1, y: 0, duration: 0.6 },
          "-=0.3",
        )
        .fromTo(
          '[data-gsap="visual-panel"]',
          { autoAlpha: 0 },
          { autoAlpha: 1, duration: 0.8 },
          "-=0.55",
        )
        .fromTo(
          '[data-gsap="visual-image"]',
          { scale: 1.045 },
          { scale: 1, duration: 1.4, ease: "power2.out" },
          "<",
        )
        .fromTo(
          '[data-gsap="visual-badge"]',
          { autoAlpha: 0, y: -10 },
          { autoAlpha: 1, y: 0, duration: 0.5 },
          "-=0.75",
        )
        .fromTo(
          '[data-gsap="visual-copy"]',
          { autoAlpha: 0, y: 20 },
          { autoAlpha: 1, y: 0, duration: 0.65 },
          "-=0.35",
        )
        .fromTo(
          '[data-gsap="visual-card"]',
          { autoAlpha: 0, y: 12 },
          {
            autoAlpha: 1,
            y: 0,
            duration: 0.5,
            stagger: 0.12,
          },
          "-=0.3",
        );

      return () => timeline.kill();
    });
  }, pageRef.value);
});

onBeforeUnmount(() => {
  animationContext?.revert();
  animationContext = null;
});

function getRedirectDestination(): string {
  const redirect = route.query.redirect;

  if (
    typeof redirect === "string" &&
    redirect.startsWith("/") &&
    !redirect.startsWith("//") &&
    !redirect.includes("\\")
  ) {
    const resolvedRoute = router.resolve(redirect);

    if (
      resolvedRoute.matched.length > 0 &&
      resolvedRoute.path !== "/login" &&
      resolvedRoute.path !== "/register"
    ) {
      return redirect;
    }
  }

  return "/app/dashboard";
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const response = error.response;

    if (response?.status === 401) {
      return "Invalid email address or password.";
    }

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

      return "Please check your login details.";
    }

    if (response?.status === 429) {
      return "Too many login attempts. Please try again later.";
    }

    if (!response) {
      return "Unable to connect to the server. Please try again.";
    }

    return "Sign in could not be completed. Please try again.";
  }

  return "Sign in could not be completed. Please try again.";
}

async function handleSubmit() {
  if (authStore.isLoading) return;

  feedback.value = "";

  try {
    await authStore.login({
      email: email.value,
      password: password.value,
    });

    password.value = "";

    await router.replace(getRedirectDestination());
  } catch (error) {
    feedbackType.value = "error";
    const message = getErrorMessage(error);
    const status = axios.isAxiosError(error)
      ? error.response?.status
      : undefined;

    if (status === 401 || status === 422 || status === 429) {
      feedback.value = message;
    } else {
      notify.error(message, { dedupeKey: "login-request-error" });
    }
  }
}
</script>

<template>
  <main
    ref="pageRef"
    class="grid min-h-svh w-full grid-cols-1 overflow-x-hidden bg-white text-brand-navy lg:grid-cols-[0.9fr_1.1fr]"
  >
    <!-- Form panel -->
    <section
      data-gsap="form-panel"
      class="relative z-10 flex min-h-svh min-w-0 flex-col px-6 py-7 sm:px-10 sm:py-9 lg:px-[clamp(44px,6.2vw,88px)] xl:px-[clamp(64px,7.2vw,112px)]"
    >
      <div
        data-gsap="form-header"
        class="flex w-full items-center justify-between gap-4"
      >
        <RouterLink
          to="/"
          class="group inline-flex items-center gap-2 rounded-full border border-brand-blue/15 bg-white/65 px-4 py-2.5 text-[13px] font-medium text-brand-navy shadow-[0_4px_18px_rgba(25,70,140,0.08)] backdrop-blur-2xl transition-all duration-200 hover:border-brand-blue/30 hover:bg-brand-ice/75 hover:shadow-[0_6px_22px_rgba(25,70,140,0.12)]"
        >
          <span class="flex size-6 items-center justify-center rounded-full bg-brand-blue/10 text-brand-blue transition-colors group-hover:bg-brand-blue group-hover:text-white">
            <ArrowLeft class="size-4" />
          </span>
          <span>Back to home</span>
        </RouterLink>

        <RouterLink to="/" class="inline-flex w-fit shrink-0 items-center gap-2.5">
          <span
            class="flex size-8 items-center justify-center rounded-[8px] bg-brand-blue text-white"
          >
            <Sparkles class="size-4.5" />
          </span>
          <span class="text-[15px] font-semibold tracking-[-0.03em] text-brand-navy">
            SENVARA
          </span>
        </RouterLink>
      </div>

      <div
        data-gsap="form-content"
        class="my-auto w-full max-w-110 py-8 lg:py-6"
      >
        <div class="mb-7">
          <p class="mb-2.5 text-[12px] font-semibold uppercase tracking-[0.18em] text-slate-500">
            Welcome back
          </p>
          <h1 class="text-[32px] font-semibold leading-[1.16] tracking-tighter text-brand-navy sm:text-[35px]">
            Sign in to your workspace.
          </h1>
          <p class="mt-3 max-w-90 text-[15px] leading-[1.55] text-slate-500">
            Access your business operations and pick up right where you left off.
          </p>
        </div>

        <Alert
          v-if="feedback"
          :class="
            feedbackType === 'error'
              ? 'mb-4 border-red-200 bg-red-50 text-red-700'
              : 'mb-4 border-brand-blue/20 bg-brand-ice text-brand-blue'
          "
          :role="feedbackType === 'error' ? 'alert' : 'status'"
        >
          <AlertDescription class="text-[13px]">
            {{ feedback }}
          </AlertDescription>
        </Alert>

        <form class="space-y-4.25" @submit.prevent="handleSubmit">
          <div class="space-y-1.5">
            <Label for="email" class="text-[13px] font-medium text-slate-700">
              Email address
            </Label>
            <Input
              id="email"
              v-model.trim="email"
              type="email"
              placeholder="name@company.com"
              autocomplete="email"
              required
              class="h-12.25 rounded-[8px] border-slate-200 bg-white px-3 text-[14px] shadow-none placeholder:text-slate-400 focus-visible:border-brand-blue focus-visible:ring-2 focus-visible:ring-brand-blue/10"
            />
          </div>

          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <Label for="password" class="text-[13px] font-medium text-slate-700">
                Password
              </Label>
            </div>
            <div class="relative">
              <Input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                placeholder="Enter your password"
                autocomplete="current-password"
                required
                class="h-12.25 rounded-[8px] border-slate-200 bg-white px-3 pr-11 text-[14px] shadow-none placeholder:text-slate-400 focus-visible:border-brand-blue focus-visible:ring-2 focus-visible:ring-brand-blue/10"
              />
              <Button
                type="button"
                variant="ghost"
                size="icon"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                class="absolute right-1 top-1/2 size-9 -translate-y-1/2 text-slate-400 hover:bg-brand-ice hover:text-brand-blue"
                @click="showPassword = !showPassword"
              >
                <EyeOff v-if="showPassword" class="size-4" />
                <Eye v-else class="size-4" />
              </Button>
            </div>
          </div>

          <Button
            type="submit"
            :disabled="authStore.isLoading"
            :aria-busy="authStore.isLoading"
            class="mt-1 h-12.5 w-full rounded-[8px] bg-brand-blue text-[14px] font-semibold text-white shadow-none transition-colors hover:bg-brand-navy"
          >
            <LoaderCircle
              v-if="authStore.isLoading"
              class="mr-2 size-4 animate-spin motion-reduce:animate-none"
              aria-hidden="true"
            />
            {{ authStore.isLoading ? "Signing in…" : "Sign in to SENVARA" }}
            <ArrowRight v-if="!authStore.isLoading" class="ml-2 size-4" />
          </Button>
        </form>

        <div class="mt-6 border-t border-slate-100 pt-5 text-center">
          <p class="text-[13px] text-slate-500">
            New to SENVARA?
            <RouterLink
              to="/register"
              class="ml-1 font-semibold text-brand-blue underline decoration-brand-blue/30 underline-offset-4 transition-colors hover:text-slate-500"
            >
              Create an account
            </RouterLink>
          </p>
        </div>
      </div>
    </section>

    <!-- Editorial image panel -->
    <aside
      data-gsap="visual-panel"
      class="relative hidden min-h-svh min-w-0 overflow-hidden lg:block"
    >
      <div class="absolute inset-0 overflow-hidden rounded-l-[30px] bg-[#d9ddd7]">
        <img
          data-gsap="visual-image"
          src="https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1800&q=88"
          alt="A collaborative team working together in a modern workspace"
          class="absolute inset-0 size-full object-cover object-center"
        />
        <div class="absolute inset-0 bg-linear-to-b from-brand-navy/5 via-brand-navy/10 to-brand-navy/75" />

        <div
          data-gsap="visual-badge"
          class="absolute left-8 top-8 rounded-full border border-white/30 bg-brand-navy/20 px-4 py-2.5 text-[12px] font-semibold tracking-wide text-white shadow-lg backdrop-blur-xl"
        >
          BUSINESS, MADE CLEARER
        </div>

        <div
          data-gsap="visual-copy"
          class="absolute inset-x-8 bottom-9 xl:inset-x-14 xl:bottom-12"
        >
          <p class="max-w-142.5 font-serif text-[clamp(27px,3vw,43px)] italic leading-[1.12] tracking-[-0.035em] text-white drop-shadow-sm">
            Make room for better decisions, and a smarter way to work.
          </p>
          <div class="mt-7 flex flex-wrap gap-3">
            <div
              data-gsap="visual-card"
              class="flex items-center gap-2 rounded-lg border border-white/20 bg-brand-navy/25 px-3.5 py-3 text-[12px] leading-[1.35] text-white shadow-lg backdrop-blur-xl"
            >
              <LockKeyhole class="size-4" />
              <span>One workspace.<br />Every operation.</span>
            </div>
            <div
              data-gsap="visual-card"
              class="flex items-center gap-2 rounded-lg border border-white/20 bg-brand-navy/25 px-3.5 py-3 text-[12px] leading-[1.35] text-white shadow-lg backdrop-blur-xl"
            >
              <Sparkles class="size-4" />
              <span>Clarity for your<br />next big move.</span>
            </div>
          </div>
        </div>
      </div>
    </aside>
  </main>
</template>
