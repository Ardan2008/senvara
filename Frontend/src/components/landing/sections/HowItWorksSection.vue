<script setup lang="ts">
import {
  UserPlus,
  ClipboardList,
  ChartNoAxesCombined,
  Sparkles,
  ArrowRight,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
} from '@/components/ui/card'

const steps = [
  {
    number: '01',
    title: 'Set Up Your Business',
    description:
      'Create your account and configure your business information to get started with SENVARA.',
    icon: UserPlus,
    label: 'Get Started',
  },
  {
    number: '02',
    title: 'Manage Daily Operations',
    description:
      'Organize products, record sales transactions, and keep track of your business expenses.',
    icon: ClipboardList,
    label: 'Manage Operations',
  },
  {
    number: '03',
    title: 'Monitor Performance',
    description:
      'Review your business dashboard to understand revenue, expenses, profit, and inventory.',
    icon: ChartNoAxesCombined,
    label: 'Track Performance',
  },
  {
    number: '04',
    title: 'Make Smarter Decisions',
    description:
      'Explore AI-powered insights and use business data to support better decisions.',
    icon: Sparkles,
    label: 'Discover Insights',
  },
]
</script>

<template>
  <section
    id="how-it-works"
    class="relative overflow-hidden bg-brand-ice/60 py-24 sm:py-28"
  >
    <!-- Background Decoration -->
    <div
      class="pointer-events-none absolute -right-40 top-10 size-96 rounded-full bg-brand-cyan/10 blur-3xl"
    />

    <div class="relative mx-auto max-w-7xl px-6 lg:px-8">
      <!-- Section Heading -->
      <div class="mx-auto max-w-2xl text-center">
        <Badge
          variant="outline"
          class="border-brand-cyan/20 bg-white px-4 py-2 text-xs font-semibold tracking-wide text-brand-blue"
        >
          SIMPLE WORKFLOW
        </Badge>

        <h2
          class="mt-6 text-3xl font-extrabold tracking-tight text-brand-navy sm:text-4xl lg:text-5xl"
        >
          How
          <span class="text-brand-blue">SENVARA Works</span>
        </h2>

        <p class="mt-6 text-base leading-8 text-slate-600 sm:text-lg">
          A straightforward process to help you manage your business,
          understand your performance, and make informed decisions.
        </p>
      </div>

      <!-- Steps -->
      <div class="relative mt-20 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <!-- Desktop Connector -->
        <div
          class="pointer-events-none absolute left-[12%] right-[12%] top-8 hidden border-t-2 border-dashed border-brand-cyan/30 lg:block"
        />

        <Card
          v-for="step in steps"
          :key="step.number"
          class="group relative border-transparent bg-transparent py-0 shadow-none transition-all duration-300 hover:-translate-y-1"
        >
          <CardContent class="p-0">
            <!-- Step Icon -->
            <div
              class="relative z-10 flex size-16 items-center justify-center rounded-2xl border border-brand-cyan/20 bg-white text-brand-blue shadow-lg shadow-brand-navy/5 transition-all duration-300 group-hover:bg-brand-blue group-hover:text-white"
            >
              <component :is="step.icon" class="size-7" />
            </div>

            <!-- Step Number -->
            <Badge
              variant="outline"
              class="mt-7 border-transparent bg-brand-cyan/10 px-3 py-1 text-xs font-bold tracking-[0.15em] text-brand-blue"
            >
              STEP {{ step.number }}
            </Badge>

            <!-- Step Content -->
            <h3 class="mt-4 text-lg font-bold text-brand-navy">
              {{ step.title }}
            </h3>

            <p class="mt-3 text-sm leading-7 text-slate-600">
              {{ step.description }}
            </p>

            <!-- Step Label -->
            <div class="mt-6 inline-flex items-center gap-2 text-xs font-semibold text-brand-blue">
              {{ step.label }}
              <ArrowRight
                class="size-3.5 transition-transform duration-300 group-hover:translate-x-1"
              />
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Bottom Note -->
      <Card class="mt-16 rounded-2xl border-brand-cyan/20 bg-white py-0 shadow-sm">
        <CardContent class="p-6 text-center sm:p-8">
          <p class="text-sm leading-7 text-slate-600 sm:text-base">
            Built to simplify everyday business management.
            <span class="font-semibold text-brand-navy">
              Start with what you need and grow with confidence.
            </span>
          </p>
        </CardContent>
      </Card>
    </div>
  </section>
</template>
