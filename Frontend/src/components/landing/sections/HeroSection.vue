<script setup lang="ts">
import { ArrowRight, ArrowUpRight, Sparkles } from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

const metrics = [
  {
    label: 'Total Revenue',
    value: 'Rp 12.5M',
    description: 'Business performance',
    icon: ArrowUpRight,
    color: 'text-success',
  },
  {
    label: 'Total Products',
    value: '248',
    description: 'Inventory overview',
    icon: ArrowUpRight,
    color: 'text-brand-blue',
  },
]
</script>

<template>
  <section class="relative isolate overflow-hidden">
    <!-- Background Decoration -->
    <div
      class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_top_right,rgba(22,166,224,0.13),transparent_55%)]"
    />

    <div
      class="mx-auto grid min-h-170 max-w-7xl items-center gap-16 px-6 py-20 lg:grid-cols-2 lg:gap-12 lg:px-8 lg:py-24"
    >
      <!-- Hero Content -->
      <div class="relative z-10 max-w-2xl">
        <Badge
          variant="outline"
          class="mb-7 gap-2 border-brand-cyan/20 bg-brand-cyan/10 px-4 py-2 text-xs font-semibold tracking-wide text-brand-blue"
        >
          <span class="relative flex size-2">
            <span
              class="absolute inline-flex size-full animate-ping rounded-full bg-brand-cyan opacity-50"
            />
            <span class="relative inline-flex size-2 rounded-full bg-brand-cyan" />
          </span>
          SMARTER BUSINESS MANAGEMENT
        </Badge>

        <h1
          class="text-4xl font-extrabold leading-[1.12] tracking-tight text-brand-navy sm:text-5xl lg:text-6xl"
        >
          Run Your Business.
          <span class="mt-2 block text-brand-blue">
            Grow With Intelligence.
          </span>
        </h1>

        <p class="mt-7 max-w-xl text-base leading-8 text-slate-600 sm:text-lg">
          Manage sales, track inventory, monitor finances, and discover
          smarter business opportunities with the power of AI.
        </p>

        <!-- Call To Action -->
        <div class="mt-9 flex flex-col gap-4 sm:flex-row">
          <Button
            as-child
            size="lg"
            class="h-auto gap-2 bg-brand-blue px-7 py-3.5 text-sm font-semibold text-white shadow-lg shadow-brand-blue/20 transition-all duration-200 hover:-translate-y-0.5 hover:bg-brand-navy hover:shadow-xl"
          >
            <RouterLink to="/register">
              Start Managing Your Business
              <ArrowRight class="size-4" />
            </RouterLink>
          </Button>

          <Button
            as-child
            variant="outline"
            size="lg"
            class="h-auto border-border bg-white px-7 py-3.5 text-sm font-semibold text-brand-navy transition-colors hover:border-brand-blue hover:bg-brand-ice"
          >
            <a href="#features">
              Explore Features
            </a>
          </Button>
        </div>

        <!-- Supporting Points -->
        <div class="mt-10 flex flex-wrap items-center gap-x-7 gap-y-3 text-sm text-slate-500">
          <span class="inline-flex items-center gap-2">
            <span class="font-bold text-success">✓</span>
            All-in-one business platform
          </span>

          <span class="inline-flex items-center gap-2">
            <span class="font-bold text-success">✓</span>
            AI-powered insights
          </span>
        </div>
      </div>

      <!-- Dashboard Preview -->
      <div class="relative mx-auto w-full max-w-xl lg:ml-auto">
        <!-- Glow -->
        <div
          class="pointer-events-none absolute -inset-8 -z-10 rounded-full bg-brand-cyan/15 blur-3xl"
        />

        <Card
          class="overflow-hidden rounded-2xl border-slate-200/80 bg-white py-0 shadow-2xl shadow-brand-navy/10"
        >
          <!-- Dashboard Header -->
          <CardHeader class="flex flex-row items-center justify-between gap-3 border-b border-border px-5 py-4">
            <div class="space-y-1">
              <p class="text-[11px] font-semibold tracking-wider text-slate-400">
                BUSINESS OVERVIEW
              </p>
              <CardTitle class="text-sm font-bold text-brand-navy">
                Your Business Dashboard
              </CardTitle>
            </div>

            <Badge
              variant="outline"
              class="shrink-0 border-brand-cyan/20 bg-brand-cyan/10 text-[11px] font-semibold text-brand-blue"
            >
              Preview
            </Badge>
          </CardHeader>

          <CardContent class="p-5">
            <!-- Metrics -->
            <div class="grid grid-cols-2 gap-3">
              <Card
                v-for="metric in metrics"
                :key="metric.label"
                class="rounded-xl border-slate-100 bg-brand-ice/70 py-0 shadow-none"
              >
                <CardContent class="p-4">
                  <p class="text-xs font-medium text-slate-500">
                    {{ metric.label }}
                  </p>

                  <p class="mt-3 text-xl font-bold tracking-tight text-brand-navy sm:text-2xl">
                    {{ metric.value }}
                  </p>

                  <div class="mt-2 flex items-center gap-1.5">
                    <component
                      :is="metric.icon"
                      class="size-3.5"
                      :class="metric.color"
                    />
                    <span class="text-[11px] font-medium text-slate-500">
                      {{ metric.description }}
                    </span>
                  </div>
                </CardContent>
              </Card>
            </div>

            <!-- Sales Chart -->
            <Card class="mt-5 rounded-xl border-slate-100 py-0 shadow-none">
              <CardContent class="p-4">
                <div class="flex items-center justify-between">
                  <div>
                    <p class="text-sm font-bold text-brand-navy">
                      Sales Performance
                    </p>
                    <p class="mt-1 text-xs text-slate-400">
                      Business activity overview
                    </p>
                  </div>

                  <Badge
                    variant="outline"
                    class="border-transparent bg-brand-cyan/10 text-xs font-semibold text-brand-blue"
                  >
                    This Month
                  </Badge>
                </div>

                <!-- Chart Bars -->
                <div class="relative mt-7 flex h-36 items-end gap-3">
                  <div class="absolute inset-x-0 top-0 flex h-full flex-col justify-between">
                    <div class="border-t border-dashed border-slate-200" />
                    <div class="border-t border-dashed border-slate-200" />
                    <div class="border-t border-dashed border-slate-200" />
                    <div class="border-t border-dashed border-slate-200" />
                  </div>

                  <div class="relative flex h-full flex-1 items-end gap-3">
                    <div class="h-[35%] flex-1 rounded-t-md bg-brand-cyan/30" />
                    <div class="h-[55%] flex-1 rounded-t-md bg-brand-cyan/40" />
                    <div class="h-[45%] flex-1 rounded-t-md bg-brand-cyan/50" />
                    <div class="h-[75%] flex-1 rounded-t-md bg-brand-blue/70" />
                    <div class="h-[60%] flex-1 rounded-t-md bg-brand-cyan/60" />
                    <div class="h-[90%] flex-1 rounded-t-md bg-brand-blue" />
                    <div class="h-[70%] flex-1 rounded-t-md bg-brand-cyan/70" />
                  </div>
                </div>

                <div class="mt-3 flex justify-between text-[10px] text-slate-400">
                  <span>Week 1</span>
                  <span>Week 2</span>
                  <span>Week 3</span>
                  <span>Week 4</span>
                </div>
              </CardContent>
            </Card>
          </CardContent>

          <!-- AI Insight -->
          <CardFooter class="mx-5 mb-5 flex flex-col items-stretch rounded-xl border border-brand-cyan/20 bg-brand-cyan/5 p-4">
            <div class="flex items-center gap-2">
              <div class="flex size-7 items-center justify-center rounded-lg bg-brand-cyan/10">
                <Sparkles class="size-4 text-brand-blue" />
              </div>

              <p class="text-sm font-bold text-brand-navy">
                AI Business Insights
              </p>

              <Badge
                variant="outline"
                class="ml-auto border-brand-cyan/20 bg-brand-cyan/10 text-[10px] font-semibold text-brand-blue"
              >
                AI Powered
              </Badge>
            </div>

            <p class="mt-2 text-xs leading-6 text-slate-600">
              Understand your business performance and make more informed
              decisions with AI-powered insights.
            </p>
          </CardFooter>
        </Card>

        <!-- Decorative Accent -->
        <div
          class="pointer-events-none absolute -right-4 top-16 -z-10 size-24 rounded-2xl border border-brand-cyan/20 bg-brand-cyan/5"
        />

        <div
          class="pointer-events-none absolute -bottom-5 -left-5 -z-10 size-20 rounded-full bg-brand-red/10 blur-2xl"
        />
      </div>
    </div>
  </section>
</template>
