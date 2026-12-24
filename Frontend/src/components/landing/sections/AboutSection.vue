<script setup lang="ts">
import {
  Target,
  Workflow,
  BrainCircuit,
  ShieldCheck,
  Sparkles,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
} from '@/components/ui/card'

const values = [
  {
    title: 'Simple by Design',
    description:
      'Keep everyday business activities organized through a clear and approachable experience.',
    icon: Workflow,
    accent: 'bg-blue-50 text-brand-blue',
  },
  {
    title: 'Data-Informed Decisions',
    description:
      'Make business performance easier to understand with accessible sales, expense, and inventory information.',
    icon: BrainCircuit,
    accent: 'bg-cyan-50 text-brand-cyan',
  },
  {
    title: 'Owner-Focused',
    description:
      'Bring essential business management capabilities together in one platform for business owners.',
    icon: ShieldCheck,
    accent: 'bg-indigo-50 text-indigo-600',
  },
]
</script>

<template>
  <section
    id="about"
    class="relative overflow-hidden bg-white py-24 sm:py-28"
  >
    <!-- Background Decoration -->
    <div
      class="pointer-events-none absolute -left-40 bottom-0 size-96 rounded-full bg-brand-cyan/10 blur-3xl"
    />

    <div class="relative mx-auto max-w-7xl px-6 lg:px-8">
      <div class="grid items-center gap-16 lg:grid-cols-2 lg:gap-20">
        <!-- About Content -->
        <div>
          <Badge
            variant="outline"
            class="gap-2 border-brand-cyan/20 bg-brand-cyan/10 px-4 py-2 text-xs font-semibold tracking-wide text-brand-blue"
          >
            <Sparkles class="size-3.5" />
            ABOUT SENVARA
          </Badge>

          <h2
            class="mt-6 text-3xl font-extrabold leading-tight tracking-tight text-brand-navy sm:text-4xl lg:text-5xl"
          >
            Helping Business Owners
            <span class="text-brand-blue">
              Move Forward.
            </span>
          </h2>

          <p class="mt-6 text-base leading-8 text-slate-600 sm:text-lg">
            SENVARA is an AI-powered business management platform designed
            to help UMKM owners organize daily operations, understand
            business performance, and make more informed decisions.
          </p>

          <p class="mt-4 text-sm leading-7 text-slate-600 sm:text-base">
            By bringing essential business tools and AI assistance
            together, SENVARA aims to make business management more
            accessible, organized, and practical.
          </p>

          <div class="mt-9 flex items-start gap-4">
            <div
              class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-cyan/10 text-brand-blue"
            >
              <Target class="size-5" />
            </div>

            <div>
              <h3 class="font-bold text-brand-navy">
                Our Mission
              </h3>
              <p class="mt-1 text-sm leading-7 text-slate-600">
                Make smarter business management accessible to
                business owners through useful technology and
                practical AI assistance.
              </p>
            </div>
          </div>
        </div>

        <!-- Values -->
        <div class="relative">
          <div
            class="pointer-events-none absolute -inset-5 -z-10 rounded-3xl bg-brand-ice/80 blur-xl"
          />

          <div class="space-y-4">
            <Card
              v-for="(value, index) in values"
              :key="value.title"
              class="group rounded-2xl border-slate-200 bg-white py-0 shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-brand-cyan/30 hover:shadow-lg"
            >
              <CardContent class="flex gap-5 p-5 sm:p-6">
                <div
                  class="flex size-12 shrink-0 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-110"
                  :class="value.accent"
                >
                  <component :is="value.icon" class="size-6" />
                </div>

                <div class="min-w-0">
                  <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-bold text-brand-navy">
                      {{ value.title }}
                    </h3>

                    <Badge
                      v-if="index === 0"
                      variant="outline"
                      class="border-brand-cyan/20 bg-brand-cyan/10 text-[9px] font-semibold text-brand-blue"
                    >
                      OUR APPROACH
                    </Badge>
                  </div>

                  <p class="mt-2 text-sm leading-7 text-slate-600">
                    {{ value.description }}
                  </p>
                </div>
              </CardContent>
            </Card>
          </div>

          <!-- Supporting Statement -->
          <div class="mt-6 rounded-2xl bg-brand-navy p-6 sm:p-7">
            <div class="flex items-center gap-2">
              <Sparkles class="size-5 text-brand-cyan" />
              <span class="text-sm font-bold text-white">
                Built for Better Business Management
              </span>
            </div>

            <p class="mt-3 text-sm leading-7 text-blue-100/80">
              Less time navigating scattered information.
              More clarity to focus on growing your business.
            </p>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
