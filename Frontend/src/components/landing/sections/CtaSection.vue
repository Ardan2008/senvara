<script setup lang="ts">
import {
  ArrowRight,
  Sparkles,
  CheckCircle2,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
</script>

<template>
  <section class="relative overflow-hidden bg-white px-6 py-20 sm:py-24 lg:px-8">
    <div class="mx-auto max-w-7xl">
      <div
        class="relative isolate overflow-hidden rounded-[2rem] bg-brand-navy px-6 py-16 text-center shadow-xl shadow-brand-navy/10 sm:px-12 sm:py-20 lg:px-20"
      >
        <!-- Background Decorations -->
        <div
          class="pointer-events-none absolute -right-24 -top-32 size-96 rounded-full bg-brand-cyan/20 blur-3xl"
        />
        <div
          class="pointer-events-none absolute -bottom-40 -left-24 size-96 rounded-full bg-brand-blue/30 blur-3xl"
        />

        <div class="relative mx-auto max-w-3xl">
          <Badge
            variant="outline"
            class="gap-2 border-white/20 bg-white/10 px-4 py-2 text-xs font-semibold tracking-wide text-cyan-100"
          >
            <Sparkles class="size-3.5" />
            START YOUR JOURNEY
          </Badge>

          <h2
            class="mt-7 text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl lg:text-5xl"
          >
            Ready to Manage Your Business
            <span class="text-brand-cyan">Smarter?</span>
          </h2>

          <p class="mx-auto mt-6 max-w-2xl text-sm leading-8 text-blue-100/80 sm:text-base">
            Bring your business operations, performance insights,
            and AI assistance together with SENVARA.
            Take the next step toward more organized business management.
          </p>

          <div class="mt-9 flex flex-col items-center justify-center gap-4 sm:flex-row">
            <Button
              as-child
              size="lg"
              class="h-12 w-full gap-2 bg-white px-7 font-bold text-brand-navy shadow-lg transition-all duration-200 hover:-translate-y-0.5 hover:bg-cyan-50 hover:shadow-xl sm:w-auto"
            >
              <RouterLink to="/register">
                Get Started
                <ArrowRight class="size-4" />
              </RouterLink>
            </Button>

            <Button
              as-child
              size="lg"
              variant="outline"
              class="h-12 w-full border-white/30 bg-white/5 px-7 font-semibold text-white transition-colors hover:bg-white/10 hover:text-white sm:w-auto"
            >
              <a href="#features">
                Explore Features
              </a>
            </Button>
          </div>

          <div class="mt-9 flex flex-wrap items-center justify-center gap-x-6 gap-y-3">
            <div class="flex items-center gap-2 text-xs font-medium text-blue-100/80">
              <CheckCircle2 class="size-4 text-brand-cyan" />
              Business Management
            </div>

            <div class="flex items-center gap-2 text-xs font-medium text-blue-100/80">
              <CheckCircle2 class="size-4 text-brand-cyan" />
              AI-Powered Insights
            </div>

            <div class="flex items-center gap-2 text-xs font-medium text-blue-100/80">
              <CheckCircle2 class="size-4 text-brand-cyan" />
              Owner-Focused Platform
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
