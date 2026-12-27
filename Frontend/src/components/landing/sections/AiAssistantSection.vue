<script setup lang="ts">
import { ref } from 'vue'
import {
  Sparkles,
  Send,
  TrendingUp,
  Package,
  Lightbulb,
  ArrowRight,
  Bot,
  UserRound,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { RouterLink } from 'vue-router'
import { useGsapSection } from '@/composables/useGsapSection'
import gsap from 'gsap'

const sectionRef = ref<HTMLElement | null>(null)

const suggestions = [
  { label: 'Analyze my sales', icon: TrendingUp },
  { label: 'Check low stock', icon: Package },
  { label: 'Calculate my profit', icon: Lightbulb },
]

useGsapSection(sectionRef, (element) => {
  const heading = element.querySelector('.ai-heading')
  const description = element.querySelector('.ai-description')
  const items = gsap.utils.toArray<HTMLElement>('.ai-benefit', element)

  const showcase = element.querySelector('.ai-showcase')
  const showcaseWrap = element.querySelector('.ai-showcase-wrap')

  const messages = gsap.utils.toArray<HTMLElement>('.ai-message', element)
  const suggestionsList = element.querySelector('.ai-suggestions')
  const input = element.querySelector('.ai-input')

  gsap.set([heading, description], {
    opacity: 0,
    y: 35,
  })

  gsap.set(items, {
    opacity: 0,
    x: -35,
  })

  gsap.set(showcase, {
    opacity: 0,
    y: 100,
    rotateX: 12,
    rotateY: -15,
    scale: 0.88,
    transformPerspective: 1400,
  })

  gsap.set(messages, {
    opacity: 0,
    y: 25,
    scale: 0.95,
  })

  gsap.set([suggestionsList, input], {
    opacity: 0,
    y: 20,
  })

  const timeline = gsap.timeline({
    scrollTrigger: {
      trigger: element,
      start: 'top 72%',
      toggleActions: 'play none none none',
    },
  })

  timeline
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
    }, '-=0.45')
    .to(items, {
      opacity: 1,
      x: 0,
      duration: 0.7,
      stagger: 0.15,
      ease: 'power3.out',
    }, '-=0.3')
    .to(showcase, {
      opacity: 1,
      y: 0,
      rotateX: 0,
      rotateY: 0,
      scale: 1,
      duration: 1.4,
      ease: 'power4.out',
    }, '-=1')
    .to(messages, {
      opacity: 1,
      y: 0,
      scale: 1,
      duration: 0.7,
      stagger: 0.2,
      ease: 'back.out(1.5)',
    }, '-=0.6')
    .to(suggestionsList, {
      opacity: 1,
      y: 0,
      duration: 0.6,
      ease: 'power3.out',
    }, '-=0.3')
    .to(input, {
      opacity: 1,
      y: 0,
      duration: 0.6,
      ease: 'power3.out',
    }, '-=0.3')

  // Parallax menggunakan wrapper agar tidak bertabrakan
  // dengan transform entrance pada .ai-showcase.
  gsap.to(showcaseWrap, {
    y: -18,
    rotateY: 2,
    ease: 'none',
    scrollTrigger: {
      trigger: element,
      start: 'top bottom',
      end: 'bottom top',
      scrub: 2,
      invalidateOnRefresh: true,
    },
  })
})
</script>

<template>
  <section
    id="ai-assistant"
    ref="sectionRef"
    class="overflow-hidden bg-white py-24 sm:py-32"
  >
    <div class="mx-auto grid max-w-7xl items-center gap-14 px-5 sm:px-6 lg:grid-cols-2 lg:gap-20 lg:px-8">
      <div class="ai-content">
        <Badge
          variant="outline"
          class="gap-2 border-brand-cyan/20 bg-brand-cyan/5 px-3 py-1.5 text-[10px] font-bold tracking-[0.16em] text-brand-blue"
        >
          <Sparkles class="size-3.5" />
          INTRODUCING SENVARA AI
        </Badge>

        <h2 class="ai-heading mt-6 text-3xl font-extrabold leading-tight tracking-tight text-brand-navy sm:text-4xl lg:text-5xl">
          Your Business Data.
          <span class="block text-brand-blue">A Smarter Perspective.</span>
        </h2>

        <p class="ai-description mt-5 max-w-xl text-sm leading-8 text-slate-500 sm:text-base">
          Get assistance in understanding your business performance.
          Ask questions, explore recorded data, and discover useful
          insights through natural conversations.
        </p>

        <div class="mt-9 space-y-6">
          <div class="ai-benefit flex gap-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-ice text-brand-blue">
              <TrendingUp class="size-5" />
            </div>
            <div>
              <h3 class="text-sm font-bold text-brand-navy">Understand Performance</h3>
              <p class="mt-1 text-xs leading-6 text-slate-500">
                Explore sales, expenses, and profit summaries using your recorded business data.
              </p>
            </div>
          </div>

          <div class="ai-benefit flex gap-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-ice text-brand-blue">
              <Package class="size-5" />
            </div>
            <div>
              <h3 class="text-sm font-bold text-brand-navy">Keep Track of Inventory</h3>
              <p class="mt-1 text-xs leading-6 text-slate-500">
                Identify low-stock products and get a clearer picture of inventory conditions.
              </p>
            </div>
          </div>

          <div class="ai-benefit flex gap-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-ice text-brand-blue">
              <Lightbulb class="size-5" />
            </div>
            <div>
              <h3 class="text-sm font-bold text-brand-navy">Discover Useful Ideas</h3>
              <p class="mt-1 text-xs leading-6 text-slate-500">
                Explore business recommendations and promotion ideas supported by available data.
              </p>
            </div>
          </div>
        </div>

        <Button
          as-child
          class="mt-9 h-11 gap-2 rounded-lg bg-brand-blue px-6 text-xs font-bold text-white hover:bg-brand-navy"
        >
          <RouterLink to="/register">
            Explore SENVARA
            <ArrowRight class="size-4" />
          </RouterLink>
        </Button>
      </div>

      <div class="ai-showcase-wrap relative mx-auto w-full max-w-lg">
        <div class="pointer-events-none absolute -inset-8 -z-10 rounded-full bg-brand-cyan/10 blur-3xl" />

        <div class="ai-showcase overflow-hidden rounded-2xl border border-white/80 bg-white shadow-[0_30px_90px_-30px_rgba(23,43,103,0.3)] ring-1 ring-slate-100">
          <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div class="flex items-center gap-3">
              <div class="flex size-10 items-center justify-center rounded-xl bg-brand-navy text-white shadow-lg shadow-brand-navy/20">
                <Sparkles class="size-5" />
              </div>

              <div>
                <p class="text-xs font-bold text-brand-navy">SENVARA AI</p>
                <p class="mt-1 text-[10px] text-slate-400">Business Assistant</p>
              </div>
            </div>

            <span class="flex items-center gap-1.5 text-[10px] font-semibold text-emerald-600">
              <span class="size-1.5 animate-pulse rounded-full bg-emerald-500" />
              Available
            </span>
          </div>

          <div class="space-y-6 bg-[#FCFDFE] p-5 sm:p-6">
            <div class="ai-message flex justify-end gap-2">
              <div class="max-w-[85%] rounded-2xl rounded-tr-sm bg-brand-blue px-4 py-3 text-xs leading-6 text-white shadow-lg shadow-brand-blue/10">
                Can you help me understand my business performance?
              </div>

              <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-ice text-brand-blue">
                <UserRound class="size-4" />
              </div>
            </div>

            <div class="ai-message flex items-start gap-3">
              <div class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-navy text-white">
                <Bot class="size-4" />
              </div>

              <div class="min-w-0 flex-1">
                <div class="rounded-2xl rounded-tl-sm border border-slate-100 bg-white p-4 shadow-sm">
                  <p class="text-xs leading-6 text-slate-600">
                    Absolutely! I can help you explore your sales,
                    expenses, profit, and inventory data.
                  </p>

                  <p class="mt-3 text-xs leading-6 text-slate-600">
                    You can start by reviewing your sales performance
                    or identifying products that need restocking.
                  </p>
                </div>

                <div class="ai-suggestions mt-4 rounded-xl border border-brand-cyan/20 bg-brand-ice/60 p-4">
                  <div class="flex items-center gap-2">
                    <Lightbulb class="size-4 text-brand-blue" />
                    <p class="text-xs font-bold text-brand-navy">Try asking</p>
                  </div>

                  <div class="mt-3 space-y-2">
                    <div
                      v-for="suggestion in suggestions"
                      :key="suggestion.label"
                      class="flex items-center gap-2 rounded-lg border border-white bg-white px-3 py-2.5 shadow-sm"
                    >
                      <component :is="suggestion.icon" class="size-3.5 text-brand-blue" />
                      <span class="text-[10px] font-medium text-slate-600">
                        {{ suggestion.label }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="ai-input flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
              <span class="flex-1 text-[10px] text-slate-400">
                Ask about your business...
              </span>

              <div class="flex size-8 items-center justify-center rounded-lg bg-brand-blue text-white">
                <Send class="size-3.5" />
              </div>
            </div>

            <p class="text-center text-[9px] text-slate-400">
              Illustrative conversation preview. Actual insights depend on available business data.
            </p>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
