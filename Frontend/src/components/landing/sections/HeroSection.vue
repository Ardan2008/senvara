
<script setup lang="ts">
import {
  onBeforeUnmount,
  onMounted,
  nextTick,
  ref,
} from "vue";
import { gsap } from "gsap";
import { ScrollTrigger } from "gsap/ScrollTrigger";

import {
  ArrowRight,
  ArrowUpRight,
  Sparkles,
  TrendingUp,
  Package,
  ShoppingCart,
  Wallet,
} from "lucide-vue-next";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

const previewRef = ref<HTMLElement | null>(null);
const glassFrameRef = ref<HTMLElement | null>(null);
const dashboardSurfaceRef = ref<HTMLElement | null>(null);
const glowRef = ref<HTMLElement | null>(null);

let animationContext: gsap.Context | null = null;
let matchMedia: ReturnType<typeof gsap.matchMedia> | null = null;

const metrics = [
  {
    label: "Total Revenue",
    value: "Rp 12.5M",
    change: "+12.8%",
    icon: Wallet,
    color: "text-emerald-600",
  },
  {
    label: "Total Products",
    value: "248",
    change: "Inventory",
    icon: Package,
    color: "text-brand-blue",
  },
  {
    label: "Total Sales",
    value: "1,284",
    change: "+8.4%",
    icon: ShoppingCart,
    color: "text-brand-cyan",
  },
];

const chartBars = [35, 52, 43, 68, 56, 88, 72, 95, 66, 82, 59, 90];

const activities = [
  {
    label: "Product sales",
    amount: "+ Rp 850.000",
    time: "Today, 10:42 AM",
  },
  {
    label: "New transaction",
    amount: "+ Rp 425.000",
    time: "Today, 09:18 AM",
  },
  {
    label: "Inventory update",
    amount: "12 products",
    time: "Yesterday",
  },
];

onMounted(async () => {
  await nextTick();

  if (
    !previewRef.value ||
    !glassFrameRef.value ||
    !dashboardSurfaceRef.value ||
    !glowRef.value
  ) {
    return;
  }

  gsap.registerPlugin(ScrollTrigger);

  animationContext = gsap.context(() => {
    matchMedia = gsap.matchMedia();

    const preview = previewRef.value!;
    const frame = glassFrameRef.value!;
    const dashboard = dashboardSurfaceRef.value!;
    const glow = glowRef.value!;

    const metricCards = gsap.utils.toArray<HTMLElement>(
      ".preview-metric",
      preview,
    );

    const chartBarsElements = gsap.utils.toArray<HTMLElement>(
      ".preview-chart-bar",
      preview,
    );

    const activityItems = gsap.utils.toArray<HTMLElement>(
      ".preview-activity",
      preview,
    );

    const insight = preview.querySelector<HTMLElement>(
      ".preview-insight",
    );

    const topbar = preview.querySelector<HTMLElement>(
      ".preview-topbar",
    );

    // DESKTOP: Premium pinned showcase.
    matchMedia.add(
      "(min-width: 1024px) and (prefers-reduced-motion: no-preference)",
      () => {
        // Initial perspective state.
        gsap.set(frame, {
          transformPerspective: 1400,
          transformOrigin: "center center",
          y: 55,
          scale: 0.93,
          rotateX: 8,
        });

        gsap.set(dashboard, {
          autoAlpha: 0,
          y: 65,
          rotateX: -5,
          transformOrigin: "center top",
        });

        gsap.set(metricCards, {
          autoAlpha: 0,
          y: 24,
        });

        gsap.set(chartBarsElements, {
          scaleY: 0.15,
          transformOrigin: "bottom center",
        });

        gsap.set(activityItems, {
          autoAlpha: 0,
          x: 20,
        });

        if (insight) {
          gsap.set(insight, {
            autoAlpha: 0,
            y: 20,
          });
        }

        gsap.set(glow, {
          opacity: 0.2,
          scale: 0.8,
        });

        const timeline = gsap.timeline({
          defaults: {
            ease: "none",
          },
          scrollTrigger: {
            trigger: preview,
            start: "top 15%",
            end: "+=150%",
            scrub: 1,
            pin: true,
            pinSpacing: true,
            anticipatePin: 1,
            invalidateOnRefresh: true,
          },
        });

        // Phase 1: Dashboard cinematic entrance.
        timeline.to(
          frame,
          {
            y: 0,
            scale: 1,
            rotateX: 0,
            duration: 1.2,
          },
          0,
        );

        timeline.to(
          dashboard,
          {
            autoAlpha: 1,
            y: 0,
            rotateX: 0,
            duration: 1,
          },
          0.1,
        );

        timeline.to(
          glow,
          {
            opacity: 0.9,
            scale: 1.15,
            duration: 1.4,
          },
          0,
        );

        // Phase 2: Dashboard elements reveal progressively.
        timeline.to(
          metricCards,
          {
            autoAlpha: 1,
            y: 0,
            stagger: 0.12,
            duration: 0.7,
          },
          0.65,
        );

        timeline.to(
          chartBarsElements,
          {
            scaleY: 1,
            stagger: 0.045,
            duration: 0.9,
          },
          0.95,
        );

        timeline.to(
          activityItems,
          {
            autoAlpha: 1,
            x: 0,
            stagger: 0.12,
            duration: 0.7,
          },
          1.1,
        );

        if (insight) {
          timeline.to(
            insight,
            {
              autoAlpha: 1,
              y: 0,
              duration: 0.65,
            },
            1.45,
          );
        }

        // Phase 3: Subtle floating depth while scrolling.
        timeline.to(
          frame,
          {
            scale: 1.025,
            y: -10,
            rotateY: -1.5,
            duration: 1,
          },
          1.9,
        );

        timeline.to(
          glow,
          {
            opacity: 1,
            scale: 1.3,
            duration: 1,
          },
          1.9,
        );

        // Slight highlight movement on the dashboard header.
        if (topbar) {
          timeline.to(
            topbar,
            {
              borderColor: "rgba(22, 166, 224, 0.22)",
              duration: 0.6,
            },
            2.1,
          );
        }

        return () => {
          timeline.scrollTrigger?.kill();
          timeline.kill();
        };
      },
    );

    // TABLET / MOBILE: Reveal animation without pinning.
    matchMedia.add(
      "(max-width: 1023px) and (prefers-reduced-motion: no-preference)",
      () => {
        gsap.set(frame, {
          y: 45,
          scale: 0.95,
        });

        gsap.set(dashboard, {
          autoAlpha: 0,
          y: 45,
        });

        gsap.set(metricCards, {
          autoAlpha: 0,
          y: 18,
        });

        gsap.set(chartBarsElements, {
          scaleY: 0.2,
          transformOrigin: "bottom center",
        });

        gsap.set(activityItems, {
          autoAlpha: 0,
          x: 12,
        });

        if (insight) {
          gsap.set(insight, {
            autoAlpha: 0,
            y: 15,
          });
        }

        const timeline = gsap.timeline({
          scrollTrigger: {
            trigger: preview,
            start: "top 80%",
            end: "top 25%",
            scrub: 0.8,
            invalidateOnRefresh: true,
          },
        });

        timeline.to(
          frame,
          {
            y: 0,
            scale: 1,
            duration: 1,
          },
          0,
        );

        timeline.to(
          dashboard,
          {
            autoAlpha: 1,
            y: 0,
            duration: 0.9,
          },
          0,
        );

        timeline.to(
          glow,
          {
            opacity: 0.8,
            scale: 1.1,
            duration: 1,
          },
          0,
        );

        timeline.to(
          metricCards,
          {
            autoAlpha: 1,
            y: 0,
            stagger: 0.1,
            duration: 0.7,
          },
          0.5,
        );

        timeline.to(
          chartBarsElements,
          {
            scaleY: 1,
            stagger: 0.04,
            duration: 0.8,
          },
          0.8,
        );

        timeline.to(
          activityItems,
          {
            autoAlpha: 1,
            x: 0,
            stagger: 0.1,
            duration: 0.6,
          },
          1,
        );

        if (insight) {
          timeline.to(
            insight,
            {
              autoAlpha: 1,
              y: 0,
              duration: 0.6,
            },
            1.25,
          );
        }

        return () => {
          timeline.scrollTrigger?.kill();
          timeline.kill();
        };
      },
    );

    // Reduced motion: render everything in its final state.
    matchMedia.add("(prefers-reduced-motion: reduce)", () => {
      gsap.set(
        [frame, dashboard, ...metricCards, ...activityItems],
        {
          clearProps: "all",
        },
      );

      gsap.set(chartBarsElements, {
        scaleY: 1,
      });

      if (insight) {
        gsap.set(insight, {
          clearProps: "all",
        });
      }

      gsap.set(glow, {
        opacity: 0.7,
        scale: 1,
      });
    });
  }, previewRef.value);

  requestAnimationFrame(() => {
    ScrollTrigger.refresh();
  });
});

onBeforeUnmount(() => {
  matchMedia?.revert();
  animationContext?.revert();
});
</script>

<template>
  <section class="relative isolate overflow-x-clip bg-white">
    <!-- Hero Background -->
    <div
      class="pointer-events-none absolute inset-x-0 top-0 -z-20 h-[900px] overflow-hidden"
    >
      <div
        class="absolute inset-0 bg-gradient-to-b from-[#75C9F5] via-[#C5E9FA] to-white"
      />

      <div
        class="absolute -left-32 top-28 size-[420px] rounded-full bg-white/40 blur-[100px]"
      />

      <div
        class="absolute -right-32 top-16 size-[460px] rounded-full bg-brand-cyan/20 blur-[110px]"
      />

      <div
        class="absolute left-1/2 top-52 h-64 w-[700px] -translate-x-1/2 rounded-full bg-white/30 blur-[100px]"
      />

      <div
        class="absolute left-[8%] top-24 h-20 w-64 rounded-full bg-white/30 blur-3xl"
      />

      <div
        class="absolute right-[10%] top-36 h-24 w-72 rounded-full bg-white/30 blur-3xl"
      />

      <div
        class="absolute left-[42%] top-10 h-16 w-48 rounded-full bg-white/25 blur-3xl"
      />

      <div
        class="absolute inset-x-0 bottom-0 h-[420px] bg-gradient-to-b from-transparent via-white/75 to-white"
      />
    </div>

    <div
      class="relative mx-auto max-w-7xl px-5 pb-16 pt-16 sm:px-6 sm:pt-20 lg:px-8 lg:pt-24"
    >
      <!-- Hero Heading -->
      <div class="mx-auto max-w-4xl text-center">
        <Badge
          variant="outline"
          class="gap-2 rounded-full border-white/60 bg-white/35 px-4 py-2 text-[10px] font-bold tracking-[0.16em] text-brand-navy shadow-sm backdrop-blur-md sm:text-xs"
        >
          <span class="relative flex size-2">
            <span
              class="absolute inline-flex size-full animate-ping rounded-full bg-brand-cyan opacity-50"
            />
            <span
              class="relative inline-flex size-2 rounded-full bg-brand-cyan"
            />
          </span>

          SMARTER BUSINESS MANAGEMENT
        </Badge>

        <h1
          class="mt-7 text-4xl font-extrabold leading-[1.12] tracking-tight text-brand-navy sm:text-5xl lg:text-6xl"
        >
          Manage Your Business

          <span class="block text-brand-blue">
            Smarter — Not Harder.
          </span>
        </h1>

        <p
          class="mx-auto mt-5 max-w-2xl text-sm leading-7 text-slate-700/80 sm:text-base sm:leading-8"
        >
          Manage daily operations, understand your business performance, and
          discover better opportunities with SENVARA's intelligent business
          management platform.
        </p>

        <!-- Hero Actions -->
        <div
          class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row"
        >
          <Button
            as-child
            size="lg"
            class="h-11 gap-2 rounded-lg bg-brand-navy px-6 text-sm font-semibold text-white shadow-lg shadow-brand-navy/15 transition-all duration-200 hover:-translate-y-0.5 hover:bg-brand-blue hover:shadow-xl"
          >
            <RouterLink to="/register">
              Get Started Free
              <ArrowRight class="size-4" />
            </RouterLink>
          </Button>

          <Button
            as-child
            variant="outline"
            size="lg"
            class="h-11 rounded-lg border-white/80 bg-white/60 px-6 text-sm font-semibold text-brand-navy shadow-sm backdrop-blur-md transition-all hover:border-white hover:bg-white"
          >
            <a href="#features">
              Explore Features
            </a>
          </Button>
        </div>

        <!-- Supporting Points -->
        <p class="mt-5 text-xs font-medium text-brand-navy/60">
          Business Management
          <span class="mx-2 text-brand-cyan">•</span>
          AI-Powered Insights
          <span class="mx-2 text-brand-cyan">•</span>
          Built for Business Owners
        </p>
      </div>

      <!-- Dashboard Preview -->
      <div
        ref="previewRef"
        class="relative z-10 mx-auto mt-14 w-full max-w-6xl sm:mt-16 lg:mt-20"
      >
        <!-- Ambient Background Glow -->
        <div
          ref="glowRef"
          class="pointer-events-none absolute -inset-16 -z-10 scale-95 rounded-[4rem] bg-brand-cyan/20 opacity-60 blur-[90px]"
        />

        <div
          class="pointer-events-none absolute -inset-x-12 -bottom-[60px] -z-10 h-64 rounded-full bg-brand-blue/10 blur-[90px]"
        />

        <!-- Outer Glass Container -->
        <div
          ref="glassFrameRef"
          class="relative rounded-[30px] border border-white/70 bg-white/30 p-2.5 shadow-[0_35px_100px_-20px_rgba(23,43,103,0.30),0_12px_35px_-12px_rgba(22,166,224,0.18)] backdrop-blur-xl will-change-transform sm:rounded-[36px] sm:p-3.5 lg:p-4"
        >
          <!-- Glass Highlight -->
          <div
            class="pointer-events-none absolute inset-0 rounded-[inherit] bg-gradient-to-br from-white/65 via-white/10 to-white/25"
          />

          <!-- Inner Glass Border -->
          <div
            class="pointer-events-none absolute inset-[1px] rounded-[inherit] border border-white/50"
          />

          <!-- Dashboard Surface -->
          <div
            ref="dashboardSurfaceRef"
            class="relative overflow-hidden rounded-[20px] border border-white/90 bg-white/95 shadow-[0_15px_45px_-20px_rgba(23,43,103,0.18)] will-change-transform sm:rounded-[25px]"
          >
            <!-- Dashboard Topbar -->
            <div
              class="preview-topbar flex items-center justify-between border-b border-slate-100 px-4 py-3 sm:px-6 sm:py-4"
            >
              <div class="flex items-center gap-3">
                <div
                  class="flex size-8 items-center justify-center rounded-lg bg-brand-navy text-white"
                >
                  <Sparkles class="size-4" />
                </div>

                <div>
                  <p class="text-xs font-bold text-brand-navy sm:text-sm">
                    SENVARA
                  </p>

                  <p class="text-[9px] text-slate-400 sm:text-[10px]">
                    Business Overview
                  </p>
                </div>
              </div>

              <div class="hidden items-center gap-5 sm:flex">
                <span class="text-xs font-medium text-slate-400">
                  Dashboard
                </span>

                <span class="text-xs font-medium text-slate-400">
                  Analytics
                </span>

                <span class="text-xs font-medium text-slate-400">
                  Reports
                </span>
              </div>

              <div class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-emerald-500" />

                <span class="text-[10px] font-medium text-slate-500">
                  Live Preview
                </span>
              </div>
            </div>

            <!-- Dashboard Layout -->
            <div
              class="grid min-h-[340px] grid-cols-1 sm:grid-cols-[150px_1fr] lg:grid-cols-[190px_1fr]"
            >
              <!-- Sidebar -->
              <aside
                class="hidden border-r border-slate-100 bg-slate-50/70 p-4 sm:block"
              >
                <p
                  class="mb-4 px-2 text-[9px] font-bold tracking-[0.14em] text-slate-400"
                >
                  WORKSPACE
                </p>

                <div class="space-y-1.5">
                  <div
                    class="flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-2.5 text-white"
                  >
                    <TrendingUp class="size-3.5" />
                    <span class="text-[10px] font-semibold">
                      Dashboard
                    </span>
                  </div>

                  <div
                    class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-slate-500"
                  >
                    <Package class="size-3.5" />
                    <span class="text-[10px] font-medium">
                      Products
                    </span>
                  </div>

                  <div
                    class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-slate-500"
                  >
                    <ShoppingCart class="size-3.5" />
                    <span class="text-[10px] font-medium">
                      Transactions
                    </span>
                  </div>

                  <div
                    class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-slate-500"
                  >
                    <Wallet class="size-3.5" />
                    <span class="text-[10px] font-medium">
                      Expenses
                    </span>
                  </div>
                </div>

                <div class="mt-9 border-t border-slate-200 pt-4">
                  <p
                    class="px-2 text-[9px] font-bold tracking-[0.14em] text-slate-400"
                  >
                    ASSISTANT
                  </p>

                  <div
                    class="mt-3 flex items-center gap-2 rounded-lg px-2 py-2 text-brand-blue"
                  >
                    <Sparkles class="size-3.5" />
                    <span class="text-[10px] font-medium">
                      SENVARA AI
                    </span>
                  </div>
                </div>
              </aside>

              <!-- Main Content -->
              <div class="min-w-0 p-4 sm:p-5 lg:p-7">
                <!-- Heading -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p class="text-[10px] font-medium text-slate-400">
                      OVERVIEW
                    </p>

                    <h2
                      class="mt-1 text-base font-bold text-brand-navy sm:text-lg"
                    >
                      Welcome back, Business Owner
                    </h2>

                    <p class="mt-1 text-[10px] text-slate-400 sm:text-xs">
                      Here's what's happening with your business.
                    </p>
                  </div>

                  <Badge
                    variant="outline"
                    class="border-brand-cyan/20 bg-brand-cyan/5 text-[10px] font-semibold text-brand-blue"
                  >
                    This Month
                  </Badge>
                </div>

                <!-- Metrics -->
                <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-3">
                  <Card
                    v-for="metric in metrics"
                    :key="metric.label"
                    class="preview-metric rounded-xl border-slate-100 bg-white py-0 shadow-sm"
                    :class="
                      metric.label === 'Total Sales' ? 'hidden lg:block' : ''
                    "
                  >
                    <CardContent class="p-3 sm:p-4">
                      <div class="flex items-center justify-between gap-2">
                        <p
                          class="text-[10px] font-medium text-slate-400 sm:text-xs"
                        >
                          {{ metric.label }}
                        </p>

                        <component
                          :is="metric.icon"
                          class="size-3.5 shrink-0"
                          :class="metric.color"
                        />
                      </div>

                      <p
                        class="mt-3 text-lg font-bold tracking-tight text-brand-navy sm:text-2xl"
                      >
                        {{ metric.value }}
                      </p>

                      <div class="mt-2 flex items-center gap-1">
                        <ArrowUpRight class="size-3 text-emerald-600" />

                        <span class="text-[9px] font-semibold text-emerald-600">
                          {{ metric.change }}
                        </span>
                      </div>
                    </CardContent>
                  </Card>
                </div>

                <!-- Charts and Activity -->
                <div class="mt-4 grid gap-4 lg:grid-cols-[1.6fr_1fr]">
                  <!-- Sales Chart -->
                  <Card class="rounded-xl border-slate-100 py-0 shadow-sm">
                    <CardHeader
                      class="flex flex-row items-center justify-between px-4 pb-0 pt-4"
                    >
                      <div>
                        <CardTitle
                          class="text-xs font-bold text-brand-navy sm:text-sm"
                        >
                          Sales Performance
                        </CardTitle>

                        <p class="mt-1 text-[9px] text-slate-400">
                          Revenue overview
                        </p>
                      </div>

                      <Badge
                        variant="outline"
                        class="border-transparent bg-brand-ice text-[9px] text-brand-blue"
                      >
                        Monthly
                      </Badge>
                    </CardHeader>

                    <CardContent class="px-4 pb-4 pt-5">
                      <div class="flex h-28 items-end gap-2 sm:h-36 sm:gap-3">
                        <div
                          v-for="(height, index) in chartBars"
                          :key="index"
                          class="preview-chart-bar relative flex-1 rounded-t-sm transition-colors duration-300"
                          :class="
                            index === 7
                              ? 'bg-brand-blue'
                              : 'bg-brand-cyan/35 hover:bg-brand-cyan/70'
                          "
                          :style="{ height: `${height}%` }"
                        />
                      </div>

                      <div
                        class="mt-3 flex justify-between text-[8px] text-slate-400 sm:text-[9px]"
                      >
                        <span>Week 1</span>
                        <span>Week 2</span>
                        <span>Week 3</span>
                        <span>Week 4</span>
                      </div>
                    </CardContent>
                  </Card>

                  <!-- Recent Activity -->
                  <Card class="rounded-xl border-slate-100 py-0 shadow-sm">
                    <CardHeader class="px-4 pb-2 pt-4">
                      <CardTitle
                        class="text-xs font-bold text-brand-navy sm:text-sm"
                      >
                        Recent Activity
                      </CardTitle>

                      <p class="text-[9px] text-slate-400">
                        Latest business updates
                      </p>
                    </CardHeader>

                    <CardContent class="px-4 pb-4">
                      <div
                        v-for="(activity, index) in activities"
                        :key="activity.label"
                        class="preview-activity flex items-start justify-between gap-2 py-3"
                        :class="
                          index !== activities.length - 1
                            ? 'border-b border-slate-100'
                            : ''
                        "
                      >
                        <div class="min-w-0">
                          <p class="text-[10px] font-semibold text-slate-700">
                            {{ activity.label }}
                          </p>

                          <p class="mt-1 text-[9px] text-slate-400">
                            {{ activity.time }}
                          </p>
                        </div>

                        <span
                          class="shrink-0 text-[9px] font-bold text-emerald-600"
                        >
                          {{ activity.amount }}
                        </span>
                      </div>
                    </CardContent>
                  </Card>
                </div>

                <!-- AI Insight -->
                <div
                  class="preview-insight mt-4 flex items-start gap-3 rounded-xl border border-brand-cyan/20 bg-brand-ice/70 p-3 sm:p-4"
                >
                  <div
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white text-brand-blue shadow-sm"
                  >
                    <Sparkles class="size-4" />
                  </div>

                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <p
                        class="text-[10px] font-bold text-brand-navy sm:text-xs"
                      >
                        SENVARA AI Insights
                      </p>

                      <Badge
                        class="h-4 border-0 bg-brand-cyan/10 px-1.5 text-[8px] text-brand-blue"
                      >
                        AI POWERED
                      </Badge>
                    </div>

                    <p
                      class="mt-1 text-[9px] leading-5 text-slate-500 sm:text-[10px]"
                    >
                      Get a clearer understanding of your business performance
                      and discover opportunities through your recorded data.
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Dashboard Bottom Fade -->
            <div
              class="pointer-events-none absolute inset-x-0 bottom-0 z-20 h-28 rounded-b-[20px] bg-gradient-to-b from-transparent via-white/60 to-white/95 sm:h-36 sm:rounded-b-[25px]"
            />
          </div>
        </div>

        <!-- Outer Glass Shadow Fade -->
        <div
          class="pointer-events-none absolute -inset-x-4 -bottom-16 -z-10 h-48 rounded-[50%] bg-brand-cyan/10 blur-[70px]"
        />
      </div>

      <!-- Bottom Supporting Text -->
      <div class="relative mt-10 text-center">
        <p class="text-xs font-medium text-slate-400">
          Everything your business needs, in one place.
        </p>
      </div>
    </div>
  </section>
</template>
