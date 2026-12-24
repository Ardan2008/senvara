<script setup lang="ts">
import {
  LayoutDashboard,
  Package,
  ShoppingCart,
  Wallet,
  Boxes,
  Sparkles,
  ArrowUpRight,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
  CardFooter,
} from '@/components/ui/card'

const features = [
  {
    title: 'Business Dashboard',
    description:
      'Get a clear overview of your business performance, revenue, expenses, and key metrics in one place.',
    icon: LayoutDashboard,
    accent: 'bg-blue-50 text-brand-blue',
  },
  {
    title: 'Product Management',
    description:
      'Organize your products, manage categories, and keep your product information up to date.',
    icon: Package,
    accent: 'bg-cyan-50 text-brand-cyan',
  },
  {
    title: 'Sales Management',
    description:
      'Record transactions, track sales activity, and monitor your business revenue with ease.',
    icon: ShoppingCart,
    accent: 'bg-indigo-50 text-indigo-600',
  },
  {
    title: 'Expense Tracking',
    description:
      'Keep track of operational expenses and understand where your business money goes.',
    icon: Wallet,
    accent: 'bg-emerald-50 text-emerald-600',
  },
  {
    title: 'Inventory Monitoring',
    description:
      'Monitor stock levels, identify low-stock products, and maintain better inventory control.',
    icon: Boxes,
    accent: 'bg-amber-50 text-amber-600',
  },
  {
    title: 'AI Business Assistant',
    description:
      'Explore business data, calculate performance, and discover useful insights through AI assistance.',
    icon: Sparkles,
    accent: 'bg-sky-50 text-sky-600',
    featured: true,
  },
]
</script>

<template>
  <section id="features" class="relative bg-white py-24 sm:py-28">
    <div class="mx-auto max-w-7xl px-6 lg:px-8">
      <!-- Section Heading -->
      <div class="mx-auto max-w-2xl text-center">
        <Badge
          variant="outline"
          class="border-brand-cyan/20 bg-brand-cyan/10 px-4 py-2 text-xs font-semibold tracking-wide text-brand-blue"
        >
          POWERFUL FEATURES
        </Badge>

        <h2
          class="mt-6 text-3xl font-extrabold tracking-tight text-brand-navy sm:text-4xl lg:text-5xl"
        >
          Everything You Need to
          <span class="text-brand-blue">Manage Your Business</span>
        </h2>

        <p class="mt-6 text-base leading-8 text-slate-600 sm:text-lg">
          From daily operations to business insights, SENVARA brings your
          essential business tools together in one simple platform.
        </p>
      </div>

      <!-- Features Grid -->
      <div class="mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <Card
          v-for="feature in features"
          :key="feature.title"
          class="group relative flex flex-col overflow-hidden rounded-2xl border p-7 shadow-none transition-all duration-300 hover:-translate-y-1 hover:shadow-xl"
          :class="
            feature.featured
              ? 'border-brand-cyan/30 bg-brand-ice/70 shadow-md shadow-brand-cyan/5'
              : 'border-slate-200 bg-white hover:border-brand-cyan/30'
          "
        >
          <!-- Featured Label -->
          <Badge
            v-if="feature.featured"
            variant="outline"
            class="absolute right-5 top-5 border-brand-cyan/20 bg-brand-cyan/10 text-[10px] font-bold tracking-wide text-brand-blue"
          >
            AI POWERED
          </Badge>

          <CardContent class="flex flex-1 flex-col p-0">
            <!-- Icon -->
            <div
              class="flex size-12 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-110"
              :class="feature.accent"
            >
              <component :is="feature.icon" class="size-6" />
            </div>

            <!-- Content -->
            <h3 class="mt-6 text-lg font-bold text-brand-navy">
              {{ feature.title }}
            </h3>

            <p class="mt-3 flex-1 text-sm leading-7 text-slate-600">
              {{ feature.description }}
            </p>
          </CardContent>

          <!-- Card Footer -->
          <CardFooter
            class="mt-6 flex items-center gap-2 p-0 text-xs font-semibold text-brand-blue transition-all duration-300 group-hover:gap-3"
          >
            <span>Explore capability</span>
            <ArrowUpRight class="size-4" />
          </CardFooter>
        </Card>
      </div>

      <!-- Bottom Supporting Text -->
      <div class="mt-14 text-center">
        <p class="text-sm text-slate-500">
          One platform.
          <span class="font-semibold text-brand-navy">
            More control over your business.
          </span>
        </p>
      </div>
    </div>
  </section>
</template>
