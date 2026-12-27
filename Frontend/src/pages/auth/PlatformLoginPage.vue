<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import {
  ArrowLeft,
  ArrowRight,
  Eye,
  EyeOff,
  LayoutDashboard,
  LoaderCircle,
  LockKeyhole,
  Mail,
  UsersRound,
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
const feedback = ref("");
const feedbackType = ref<"success" | "error">("error");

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
          { autoAlpha: 0, x: -16 },
          { autoAlpha: 1, x: 0, duration: 0.7 },
        )
        .fromTo(
          '[data-gsap="form-header"]',
          { autoAlpha: 0, y: 12 },
          { autoAlpha: 1, y: 0, duration: 0.5 },
          "-=0.35",
        )
        .fromTo(
          '[data-gsap="form-content"]',
          { autoAlpha: 0, y: 14 },
          { autoAlpha: 1, y: 0, duration: 0.6 },
          "-=0.25",
        )
        .fromTo(
          '[data-gsap="visual-panel"]',
          { autoAlpha: 0 },
          { autoAlpha: 1, duration: 0.8 },
          "-=0.5",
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
          "-=0.8",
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
    redirect.startsWith("/platform") &&
    !redirect.startsWith("//") &&
    !redirect.includes("\\")
  ) {
    const resolvedRoute = router.resolve(redirect);

    if (
      resolvedRoute.matched.length > 0 &&
      resolvedRoute.path !== "/platform/login"
    ) {
      return redirect;
    }
  }

  return "/platform/dashboard";
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const response = error.response;

    if (response?.status === 401) {
      return "Invalid email address or password.";
    }

    if (response?.status === 403) {
      return "This account cannot access the platform workspace.";
    }

    if (response?.status === 422) {
      const errors = response.data?.errors;

      if (errors && typeof errors === "object") {
        const firstError = Object.values(errors)
          .flat()
          .find((message) => typeof message === "string");

        if (firstError) return firstError;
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
    const user = await authStore.login({
      email: email.value,
      password: password.value,
    });

    if (
      user.role !== "platform_owner" &&
      user.role !== "platform_admin"
    ) {
      await authStore.logout().catch(() => authStore.clearAuth());

      feedbackType.value = "error";
      feedback.value =
        "This account cannot access the platform workspace.";

      return;
    }

    password.value = "";
    await router.replace(getRedirectDestination());
  } catch (error) {
    feedbackType.value = "error";

    const message = getErrorMessage(error);
    const status = axios.isAxiosError(error)
      ? error.response?.status
      : undefined;

    if (
      status === 401 ||
      status === 403 ||
      status === 422 ||
      status === 429
    ) {
      feedback.value = message;
    } else {
      notify.error(message, {
        dedupeKey: "platform-login-request-error",
      });
    }
  }
}
</script>

<template>
  <main
    ref="pageRef"
    class="grid h-dvh w-full grid-cols-1 overflow-hidden bg-background lg:grid-cols-[42%_58%]"
  >
    <!-- LEFT: PLATFORM LOGIN -->
    <section
      data-gsap="form-panel"
      class="relative flex h-dvh min-h-0 flex-col justify-center overflow-hidden bg-white px-6 py-5 sm:px-10 lg:px-12 lg:py-6 xl:px-20"
    >
      <div
        data-gsap="form-content"
        class="mx-auto flex w-full max-w-110 flex-col justify-center"
      >
        <!-- BACK TO HOME -->
        <div data-gsap="form-header" class="mb-5">
          <RouterLink
            to="/"
            class="group inline-flex items-center gap-2.5 rounded-full border border-white/80 bg-white/65 px-4 py-2.5 text-sm font-medium text-slate-600 shadow-[0_3px_15px_rgba(30,64,120,0.07)] backdrop-blur-xl transition-all duration-300 hover:-translate-y-0.5 hover:border-brand-blue/20 hover:bg-brand-ice hover:text-brand-blue hover:shadow-[0_6px_20px_rgba(37,99,235,0.10)]"
          >
            <ArrowLeft
              class="size-4 transition-transform duration-300 group-hover:-translate-x-0.5"
            />
            Back to Home
          </RouterLink>
        </div>

        <!-- BRAND -->
        <RouterLink
          to="/"
          class="mb-8 inline-flex w-fit items-center gap-3"
        >
          <span
            class="flex size-10 items-center justify-center rounded-xl bg-brand-blue text-white shadow-md shadow-brand-blue/20"
          >
            <Sparkles class="size-5" />
          </span>

          <span
            class="text-xl font-extrabold tracking-tight text-brand-navy"
          >
            SENVARA
          </span>
        </RouterLink>

        <!-- HEADING -->
        <div class="mb-6">
          <p
            class="mb-2.5 text-xs font-bold tracking-[0.2em] text-brand-blue sm:text-sm"
          >
            PLATFORM WORKSPACE
          </p>

          <h1
            class="text-3xl font-extrabold leading-[1.2] tracking-tight text-brand-navy sm:text-[35px]"
          >
            Platform sign in
          </h1>

          <p
            class="mt-3 max-w-md text-sm leading-6 text-slate-500 sm:text-base"
          >
            Access the SENVARA platform management workspace and oversee
            your business ecosystem from one place.
          </p>
        </div>

        <!-- LOGIN FORM -->
        <form
          class="space-y-4"
          @submit.prevent="handleSubmit"
        >
          <!-- EMAIL -->
          <div class="space-y-2">
            <Label
              for="platform-email"
              class="text-sm font-semibold text-slate-700"
            >
              Email address
            </Label>

            <div class="relative">
              <Mail
                class="pointer-events-none absolute left-4 top-1/2 size-4.5 -translate-y-1/2 text-slate-400"
              />

              <Input
                id="platform-email"
                v-model.trim="email"
                type="email"
                placeholder="name@company.com"
                autocomplete="username"
                required
                class="h-11 rounded-lg border-slate-200 bg-white pl-11 text-sm text-brand-navy shadow-none transition-all placeholder:text-slate-400 focus-visible:border-brand-blue focus-visible:ring-4 focus-visible:ring-brand-blue/10"
              />
            </div>
          </div>

          <!-- PASSWORD -->
          <div class="space-y-2">
            <Label
              for="platform-password"
              class="text-sm font-semibold text-slate-700"
            >
              Password
            </Label>

            <div class="relative">
              <LockKeyhole
                class="pointer-events-none absolute left-4 top-1/2 size-4.5 -translate-y-1/2 text-slate-400"
              />

              <Input
                id="platform-password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                placeholder="Enter your password"
                autocomplete="current-password"
                required
                class="h-11 rounded-lg border-slate-200 bg-white pl-11 pr-12 text-sm text-brand-navy shadow-none transition-all placeholder:text-slate-400 focus-visible:border-brand-blue focus-visible:ring-4 focus-visible:ring-brand-blue/10"
              />

              <Button
                type="button"
                variant="ghost"
                size="icon"
                :aria-label="
                  showPassword ? 'Hide password' : 'Show password'
                "
                class="absolute right-1.5 top-1/2 size-9 -translate-y-1/2 text-slate-400 transition-colors hover:bg-brand-ice hover:text-brand-blue"
                @click="showPassword = !showPassword"
              >
                <EyeOff
                  v-if="showPassword"
                  class="size-4.5"
                />

                <Eye
                  v-else
                  class="size-4.5"
                />
              </Button>
            </div>
          </div>

          <!-- FEEDBACK -->
          <Alert
            v-if="feedback"
            :class="
              feedbackType === 'error'
                ? 'border-destructive/30 bg-destructive/5 text-destructive'
                : 'border-brand-blue/20 bg-brand-ice text-brand-blue'
            "
            :role="feedbackType === 'error' ? 'alert' : 'status'"
          >
            <AlertDescription class="text-sm leading-5">
              {{ feedback }}
            </AlertDescription>
          </Alert>

          <!-- SUBMIT -->
          <Button
            type="submit"
            :disabled="authStore.isLoading"
            :aria-busy="authStore.isLoading"
            class="group h-11 w-full gap-3 rounded-lg bg-brand-blue text-sm font-bold text-white shadow-md shadow-brand-blue/15 transition-all duration-300 hover:-translate-y-0.5 hover:bg-brand-navy hover:shadow-lg hover:shadow-brand-blue/20 disabled:translate-y-0"
          >
            <LoaderCircle
              v-if="authStore.isLoading"
              class="size-4 animate-spin motion-reduce:animate-none"
              aria-hidden="true"
            />

            <span>
              {{ authStore.isLoading ? "Signing in..." : "Sign in to SENVARA" }}
            </span>

            <ArrowRight
              v-if="!authStore.isLoading"
              class="size-4.5 transition-transform duration-300 group-hover:translate-x-1"
              aria-hidden="true"
            />
          </Button>
        </form>

        <!-- RESTRICTED WORKSPACE -->
        <div class="mt-5 border-t border-slate-100 pt-4">
          <div class="flex items-start gap-3">
            <span
              class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-ice text-brand-blue"
            >
              <UsersRound class="size-4.5" />
            </span>

            <div class="space-y-1">
              <p class="text-sm font-semibold text-brand-navy">
                Restricted workspace
              </p>

              <p class="text-xs leading-5 text-slate-500 sm:text-[13px]">
                Only authorized Platform Owner and Platform Admin accounts
                can access this workspace.
              </p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- RIGHT: BRAND VISUAL -->
    <section
      data-gsap="visual-panel"
      class="relative hidden h-dvh min-h-0 overflow-hidden bg-brand-navy lg:block"
    >
      <!-- BACKGROUND IMAGE -->
      <img
        data-gsap="visual-image"
        src="https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1800&q=90"
        alt="Team collaborating in a modern business workspace"
        class="absolute inset-0 size-full object-cover"
      />

      <!-- BRAND OVERLAY -->
      <div
        class="absolute inset-0 bg-linear-to-b from-brand-navy/15 via-brand-navy/35 to-brand-navy/90"
      />

      <div
        class="pointer-events-none absolute -right-32 -top-32 size-96 rounded-full bg-brand-cyan/20 blur-[100px]"
      />

      <div
        class="pointer-events-none absolute -bottom-40 -left-32 size-96 rounded-full bg-brand-blue/35 blur-[100px]"
      />

      <!-- TOP BADGE -->
      <div
        data-gsap="visual-badge"
        class="absolute left-8 top-7 xl:left-12 xl:top-9"
      >
        <div
          class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-brand-navy/30 px-4 py-2.5 text-[11px] font-bold tracking-wide text-white shadow-lg backdrop-blur-xl"
        >
          <span class="size-2 rounded-full bg-brand-cyan" />
          PLATFORM MANAGEMENT
        </div>
      </div>

      <!-- BOTTOM CONTENT -->
      <div
        data-gsap="visual-copy"
        class="absolute inset-x-0 bottom-0 px-8 pb-9 pt-28 xl:px-14 xl:pb-12"
      >
        <div class="max-w-2xl">
          <p
            class="mb-4 text-xs font-bold tracking-[0.2em] text-brand-cyan sm:text-sm"
          >
            ONE CENTRALIZED WORKSPACE
          </p>

          <h2
            class="font-serif text-4xl italic leading-[1.2] tracking-tight text-white xl:text-[52px]"
          >
            A clearer view of your entire business ecosystem.
          </h2>

          <p
            class="mt-4 max-w-lg text-sm leading-7 text-blue-50/80 sm:text-base"
          >
            Monitor platform performance, manage business accounts,
            and keep everything under control with SENVARA.
          </p>

          <!-- GLASS FEATURE CARDS -->
          <div class="mt-7 flex flex-wrap gap-3">
            <div
              data-gsap="visual-card"
              class="flex items-center gap-3 rounded-xl border border-white/20 bg-brand-navy/30 px-4 py-3 backdrop-blur-xl"
            >
              <span
                class="flex size-9 items-center justify-center rounded-lg bg-white/10 text-brand-cyan"
              >
                <LayoutDashboard class="size-4.5" />
              </span>

              <span class="text-xs font-semibold leading-5 text-white">
                Platform performance
                <br />
                monitoring
              </span>
            </div>

            <div
              data-gsap="visual-card"
              class="flex items-center gap-3 rounded-xl border border-white/20 bg-brand-navy/30 px-4 py-3 backdrop-blur-xl"
            >
              <span
                class="flex size-9 items-center justify-center rounded-lg bg-white/10 text-brand-cyan"
              >
                <UsersRound class="size-4.5" />
              </span>

              <span class="text-xs font-semibold leading-5 text-white">
                Business account
                <br />
                management
              </span>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>
</template>
