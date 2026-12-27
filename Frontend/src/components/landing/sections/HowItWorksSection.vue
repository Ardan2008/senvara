<script setup lang="ts">
import { ref } from 'vue'
import {
  UserPlus,
  ClipboardList,
  ChartNoAxesCombined,
  Sparkles,
  ArrowRight,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { useGsapSection } from '@/composables/useGsapSection'
import gsap from 'gsap'

const sectionRef = ref<HTMLElement | null>(null)

const steps = [
  {
    number: '01',
    title: 'Set Up Your Business',
    description: 'Create your account and add your business information to get started.',
    icon: UserPlus,
  },
  {
    number: '02',
    title: 'Manage Operations',
    description: 'Organize products, record transactions, and manage daily expenses.',
    icon: ClipboardList,
  },
  {
    number: '03',
    title: 'Monitor Performance',
    description: 'Review your revenue, expenses, profit, and inventory overview.',
    icon: ChartNoAxesCombined,
  },
  {
    number: '04',
    title: 'Make Better Decisions',
    description: 'Use AI-powered assistance to explore insights from your business data.',
    icon: Sparkles,
  },
]

useGsapSection(sectionRef, (element) => {
  const heading = element.querySelector('.steps-heading')
  const description = element.querySelector('.steps-description')

  const cards = gsap.utils.toArray<HTMLElement>('.step-card', element)
  const icons = gsap.utils.toArray<HTMLElement>('.step-icon', element)

  const line = element.querySelector('.steps-line')
  const bottom = element.querySelector('.steps-bottom')

  gsap.set([heading, description, bottom], {
    opacity: 0,
    y: 35,
  })

  gsap.set(cards, {
    opacity: 0,
    y: 80,
    rotateX: 18,
    scale: 0.92,
    transformPerspective: 1000,
    transformOrigin: 'center bottom',
  })

  gsap.set(icons, {
    rotateY: -90,
    scale: 0.7,
  })

  gsap.set(line, {
    scaleX: 0,
    transformOrigin: 'left center',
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
    .to(line, {
      scaleX: 1,
      duration: 1.3,
      ease: 'power3.inOut',
    }, '-=0.2')
    .to(cards, {
      opacity: 1,
      y: 0,
      rotateX: 0,
      scale: 1,
      duration: 1,
      stagger: 0.18,
      ease: 'back.out(1.3)',
    }, '-=0.8')
    .to(icons, {
      rotateY: 0,
      scale: 1,
      duration: 0.8,
      stagger: 0.18,
      ease: 'back.out(1.8)',
    }, '<0.2')
    .to(bottom, {
      opacity: 1,
      y: 0,
      duration: 0.8,
      ease: 'power3.out',
    }, '-=0.3')
})
</script>

<template>
  <section
    id="how-it-works"
    ref="sectionRef"
    class="relative overflow-hidden bg-[#F5FAFE] py-24 sm:py-28"
  >
    <div class="mx-auto max-w-7xl px-5 sm:px-6 lg:px-8">
      <div class="steps-heading mx-auto max-w-2xl text-center">
        <Badge
          variant="outline"
          class="border-brand-cyan/20 bg-white px-3 py-1.5 text-[10px] font-bold tracking-[0.16em] text-brand-blue"
        >
          HOW IT WORKS
        </Badge>

        <h2 class="mt-6 text-3xl font-extrabold tracking-tight text-brand-navy sm:text-4xl">
          From Daily Tasks to
          <span class="text-brand-blue">Better Decisions.</span>
        </h2>
      </div>

      <p class="steps-description mx-auto mt-5 max-w-2xl text-center text-sm leading-7 text-slate-500 sm:text-base">
        Getting started with organized business management is simple.
        Follow four practical steps with SENVARA.
      </p>

      <div
        class="steps-grid relative mt-16 grid gap-10 sm:grid-cols-2 lg:grid-cols-4 lg:gap-7"
      >
        <!-- Animated connecting line -->
        <div
          class="steps-line pointer-events-none absolute z-0 hidden border-t-2 border-brand-blue lg:block"
        />

        <article
          v-for="step in steps"
          :key="step.number"
          class="step-card relative z-10"
        >
          <div class="flex items-center gap-4 lg:block">
            <div
              class="step-icon relative z-10 flex size-14 shrink-0 items-center justify-center rounded-2xl border border-brand-cyan/20 bg-white text-brand-blue shadow-[0_10px_30px_-15px_rgba(36,87,184,0.35)]"
            >
              <component :is="step.icon" class="size-6" />
            </div>

            <span class="text-[11px] font-bold tracking-[0.16em] text-brand-cyan lg:mt-6 lg:block">
              STEP {{ step.number }}
            </span>
          </div>

          <h3 class="mt-5 text-lg font-bold text-brand-navy">
            {{ step.title }}
          </h3>

          <p class="mt-3 max-w-xs text-sm leading-7 text-slate-500">
            {{ step.description }}
          </p>

          <div
            v-if="step.number !== '04'"
            class="mt-5 hidden items-center gap-2 text-[11px] font-semibold text-brand-blue lg:flex"
          >
            Continue
            <ArrowRight class="size-3.5" />
          </div>
        </article>
      </div>

      <div class="steps-bottom mt-16 flex flex-col items-center justify-between gap-4 rounded-2xl border border-white bg-white/80 p-6 shadow-sm sm:flex-row sm:px-8">
        <div>
          <p class="text-sm font-bold text-brand-navy">
            A simpler way to manage your business.
          </p>

          <p class="mt-1 text-xs text-slate-500">
            Start with the essentials and grow at your own pace.
          </p>
        </div>

        <RouterLink
          to="/register"
          class="inline-flex items-center gap-2 text-xs font-bold text-brand-blue transition-colors hover:text-brand-navy"
        >
          Get started with SENVARA
          <ArrowRight class="size-4" />
        </RouterLink>
      </div>
    </div>
  </section>
</template>

<style scoped>
.steps-grid {
  --step-icon-size: 3.5rem;
  --step-column-gap: 1.75rem;
}

/* Dashed guide line: right edge of Step 01 to left edge of Step 04 */
@media (min-width: 1024px) {
  .steps-grid::before {
    content: '';
    position: absolute;
    z-index: 0;
    top: 1.75rem;
    left: var(--step-icon-size);
    right: calc(
      (100% - (3 * var(--step-column-gap))) / 4
    );
    border-top: 1px dashed rgb(22 166 224 / 40%);
    pointer-events: none;
  }

  /* Animated solid line uses exactly the same boundaries */
  .steps-grid .steps-line {
    top: 1.75rem;
    left: var(--step-icon-size);
    right: calc(
      (100% - (3 * var(--step-column-gap))) / 4
    );
  }
}
</style>
