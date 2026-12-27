<script setup lang="ts">
import { ref } from 'vue'
import {
  LayoutDashboard,
  Package,
  ShoppingCart,
  Wallet,
  Boxes,
  Sparkles,
  ArrowUpRight,
  TrendingUp,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { useGsapSection } from '@/composables/useGsapSection'
import gsap from 'gsap'

const sectionRef = ref<HTMLElement | null>(null)

const features = [
  {
    number: '01',
    title: 'Product Management',
    description: 'Keep product details, categories, and pricing organized in one place.',
    icon: Package,
  },
  {
    number: '02',
    title: 'Sales Management',
    description: 'Record transactions and follow your sales performance with ease.',
    icon: ShoppingCart,
  },
  {
    number: '03',
    title: 'Expense Tracking',
    description: 'Understand your operational costs and keep your spending under control.',
    icon: Wallet,
  },
  {
    number: '04',
    title: 'Inventory Monitoring',
    description: 'Track stock availability and identify products that need restocking.',
    icon: Boxes,
  },
]

useGsapSection(sectionRef, (element) => {
  const main = element.querySelector('.feature-main')
  const mainWrap = element.querySelector('.feature-main-wrap')

  const dashboard = element.querySelector('.feature-dashboard')
  const dashboardWrap = element.querySelector('.feature-dashboard-wrap')

  const heading = element.querySelector('.feature-heading')
  const description = element.querySelector('.feature-description')

  const cards = gsap.utils.toArray<HTMLElement>('.feature-card', element)
  const bars = gsap.utils.toArray<HTMLElement>('.feature-chart-bar', element)

  gsap.set([heading, description], {
    opacity: 0,
    y: 35,
  })

  gsap.set(main, {
    opacity: 0,
    y: 100,
    rotateX: 8,
    transformPerspective: 1200,
  })

  gsap.set(dashboard, {
    opacity: 0,
    x: 70,
    rotateY: -14,
    rotateX: 5,
    transformPerspective: 1200,
  })

  gsap.set(cards, {
    opacity: 0,
    y: 70,
    rotateX: 12,
    transformPerspective: 1000,
    transformOrigin: 'center bottom',
  })

  gsap.set(bars, {
    scaleY: 0,
    transformOrigin: 'bottom',
  })

  const intro = gsap.timeline({
    scrollTrigger: {
      trigger: element,
      start: 'top 75%',
      toggleActions: 'play reverse play reverse',
    },
  })

  intro
    .to(heading, {
      opacity: 1,
      y: 0,
      duration: 0.8,
      ease: 'power3.out',
    })
    .to(description, {
      opacity: 1,
      y: 0,
      duration: 0.7,
      ease: 'power3.out',
    }, '-=0.5')
    .to(main, {
      opacity: 1,
      y: 0,
      rotateX: 0,
      duration: 1.2,
      ease: 'power4.out',
    }, '-=0.3')
    .to(dashboard, {
      opacity: 1,
      x: 0,
      rotateY: 0,
      rotateX: 0,
      duration: 1.3,
      ease: 'power4.out',
    }, '-=0.9')
    .to(bars, {
      scaleY: 1,
      duration: 0.8,
      stagger: 0.07,
      ease: 'elastic.out(1, 0.7)',
    }, '-=0.6')

  // Parallax pada wrapper, bukan pada elemen entrance.
  gsap.to(mainWrap, {
    y: -18,
    rotateY: 1.5,
    ease: 'none',
    scrollTrigger: {
      trigger: main,
      start: 'top bottom',
      end: 'bottom top',
      scrub: 1.5,
      invalidateOnRefresh: true,
    },
  })

  gsap.to(dashboardWrap, {
    y: -25,
    rotateY: 2,
    ease: 'none',
    scrollTrigger: {
      trigger: main,
      start: 'top bottom',
      end: 'bottom top',
      scrub: 2,
      invalidateOnRefresh: true,
    },
  })

  const cardsTimeline = gsap.timeline({
    scrollTrigger: {
      trigger: cards[0]?.parentElement,
      start: 'top 82%',
      toggleActions: 'play none none none',
    },
  })

  cardsTimeline.to(cards, {
    opacity: 1,
    y: 0,
    rotateX: 0,
    duration: 0.9,
    stagger: {
      each: 0.12,
      from: 'start',
    },
    ease: 'power3.out',
  })
})
</script>

<template>
  <section
    id="features"
    ref="sectionRef"
    class="relative overflow-hidden bg-white py-24 sm:py-32"
  >
    <div class="mx-auto max-w-7xl px-5 sm:px-6 lg:px-8">
      <div class="feature-heading mx-auto max-w-2xl text-center">
        <Badge
          variant="outline"
          class="border-brand-cyan/20 bg-brand-cyan/5 px-3 py-1.5 text-[10px] font-bold tracking-[0.16em] text-brand-blue"
        >
          WHAT SENVARA OFFERS
        </Badge>

        <h2 class="mt-6 text-3xl font-extrabold leading-tight tracking-tight text-brand-navy sm:text-4xl lg:text-5xl">
          Everything Your Business Needs.
          <span class="block text-brand-blue">All in One Place.</span>
        </h2>
      </div>

      <p class="feature-description mx-auto mt-5 max-w-2xl text-center text-sm leading-7 text-slate-500 sm:text-base">
        From managing everyday activities to understanding your business
        performance, keep everything connected with SENVARA.
      </p>

      <div class="feature-main-wrap">
        <div class="feature-main mt-16 grid overflow-hidden rounded-3xl border border-slate-100 bg-[#F5FAFE] lg:grid-cols-2">
          <div class="flex flex-col justify-center p-7 sm:p-10 lg:p-14">
            <div class="flex size-12 items-center justify-center rounded-2xl bg-white text-brand-blue shadow-sm">
              <LayoutDashboard class="size-6" />
            </div>

            <p class="mt-8 text-[10px] font-bold tracking-[0.18em] text-brand-cyan">
              YOUR BUSINESS AT A GLANCE
            </p>

            <h3 class="mt-3 text-2xl font-extrabold leading-tight text-brand-navy sm:text-3xl">
              A clearer view of your business performance.
            </h3>

            <p class="mt-4 max-w-md text-sm leading-7 text-slate-500">
              Understand how your business is performing with organized
              information about revenue, expenses, profit, and daily activity.
            </p>

            <div class="mt-7 flex items-center gap-2 text-xs font-bold text-brand-blue">
              <TrendingUp class="size-4" />
              Better visibility. Better control.
            </div>
          </div>

          <div class="relative flex min-h-75 items-center justify-center overflow-hidden p-5 sm:p-8">
            <div class="absolute inset-0 bg-linear-to-br from-brand-cyan/10 via-transparent to-brand-blue/10" />

            <div class="feature-dashboard-wrap relative w-full max-w-md">
              <div class="feature-dashboard relative w-full max-w-md rounded-2xl border border-white bg-white p-4 shadow-xl shadow-brand-navy/10 sm:p-6">
                <div class="flex items-center justify-between">
                  <div>
                    <p class="text-[9px] font-semibold tracking-wider text-slate-400">BUSINESS OVERVIEW</p>
                    <p class="mt-1 text-sm font-bold text-brand-navy">Performance Summary</p>
                  </div>
                  <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[9px] font-semibold text-emerald-700">
                    Overview
                  </span>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3">
                  <div class="rounded-xl bg-brand-ice/70 p-3">
                    <p class="text-[10px] text-slate-400">Total Revenue</p>
                    <p class="mt-2 text-lg font-extrabold text-brand-navy">Rp 12.5M</p>
                    <p class="mt-1 text-[9px] font-semibold text-emerald-600">+12.8% this month</p>
                  </div>

                  <div class="rounded-xl bg-brand-ice/70 p-3">
                    <p class="text-[10px] text-slate-400">Total Products</p>
                    <p class="mt-2 text-lg font-extrabold text-brand-navy">248</p>
                    <p class="mt-1 text-[9px] font-semibold text-brand-blue">Inventory overview</p>
                  </div>
                </div>

                <div class="mt-4 rounded-xl border border-slate-100 p-4">
                  <div class="flex items-center justify-between">
                    <p class="text-xs font-bold text-brand-navy">Sales Activity</p>
                    <ArrowUpRight class="size-4 text-emerald-600" />
                  </div>

                  <div class="mt-5 flex h-24 items-end gap-2">
                    <div
                      v-for="(height, index) in [35, 55, 42, 72, 60, 88, 67, 95]"
                      :key="index"
                      class="feature-chart-bar flex-1 rounded-t-sm bg-brand-cyan/50"
                      :style="{ height: `${height}%` }"
                    />
                  </div>

                  <div class="mt-3 flex justify-between text-[9px] text-slate-400">
                    <span>Week 1</span>
                    <span>Week 2</span>
                    <span>Week 3</span>
                    <span>Week 4</span>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </div>
      </div>

      <div class="mt-10 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
        <article
          v-for="feature in features"
          :key="feature.number"
          class="feature-card group border-b border-slate-100 py-7 first:pt-0 sm:px-4 sm:first:pt-7 lg:px-6"
        >
          <div class="flex items-center justify-between">
            <div class="flex size-10 items-center justify-center rounded-xl bg-brand-ice text-brand-blue transition-all duration-300 group-hover:-translate-y-1 group-hover:bg-brand-blue group-hover:text-white">
              <component :is="feature.icon" class="size-5" />
            </div>

            <span class="text-[10px] font-semibold tracking-widest text-slate-300">
              {{ feature.number }}
            </span>
          </div>

          <h3 class="mt-5 text-base font-bold text-brand-navy">
            {{ feature.title }}
          </h3>

          <p class="mt-2 text-sm leading-7 text-slate-500">
            {{ feature.description }}
          </p>
        </article>

        <article class="feature-card border-b border-slate-100 py-7 sm:px-4 lg:px-6">
          <div class="flex size-10 items-center justify-center rounded-xl bg-brand-blue text-white">
            <Sparkles class="size-5" />
          </div>

          <p class="mt-5 text-[10px] font-bold tracking-[0.15em] text-brand-cyan">
            INTELLIGENT ASSISTANCE
          </p>

          <h3 class="mt-2 text-base font-bold text-brand-navy">
            AI Business Assistant
          </h3>

          <p class="mt-2 text-sm leading-7 text-slate-500">
            Explore your business data and discover useful insights through AI assistance.
          </p>
        </article>
      </div>
    </div>
  </section>
</template>
