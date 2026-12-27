<script setup lang="ts">
import { ref } from 'vue'
import {
  Target,
  Workflow,
  BrainCircuit,
  ShieldCheck,
  Sparkles,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { useGsapSection } from '@/composables/useGsapSection'
import gsap from 'gsap'

const sectionRef = ref<HTMLElement | null>(null)

const values = [
  {
    title: 'Simple by Design',
    description: 'An approachable experience that keeps everyday business activities organized.',
    icon: Workflow,
  },
  {
    title: 'Data-Informed Decisions',
    description: 'Clearer business information to help owners understand their performance.',
    icon: BrainCircuit,
  },
  {
    title: 'Built for Business Owners',
    description: 'Essential management tools brought together in one practical platform.',
    icon: ShieldCheck,
  },
]

useGsapSection(sectionRef, (element) => {
  const label = element.querySelector('.about-label')
  const heading = element.querySelector('.about-heading')
  const paragraphs = gsap.utils.toArray<HTMLElement>('.about-paragraph', element)
  const mission = element.querySelector('.about-mission')
  const valuesList = gsap.utils.toArray<HTMLElement>('.about-value', element)

  gsap.set([label, heading, ...paragraphs, mission], {
    opacity: 0,
    y: 35,
  })

  gsap.set(valuesList, {
    opacity: 0,
    x: 60,
    rotateY: -8,
    transformPerspective: 1000,
  })

  const timeline = gsap.timeline({
    scrollTrigger: {
      trigger: element,
      start: 'top 75%',
      toggleActions: 'play none none none',
    },
  })

  timeline
    .to(label, {
      opacity: 1,
      y: 0,
      duration: 0.6,
      ease: 'power3.out',
    })
    .to(heading, {
      opacity: 1,
      y: 0,
      duration: 1,
      ease: 'power4.out',
    }, '-=0.3')
    .to(paragraphs, {
      opacity: 1,
      y: 0,
      duration: 0.8,
      stagger: 0.15,
      ease: 'power3.out',
    }, '-=0.5')
    .to(mission, {
      opacity: 1,
      y: 0,
      duration: 0.8,
      ease: 'power3.out',
    }, '-=0.3')
    .to(valuesList, {
      opacity: 1,
      x: 0,
      rotateY: 0,
      duration: 1,
      stagger: 0.18,
      ease: 'power4.out',
    }, '-=1')
})
</script>

<template>
  <section
    id="about"
    ref="sectionRef"
    class="overflow-hidden bg-[#F7FAFC] py-24 sm:py-32"
  >
    <div class="mx-auto max-w-7xl px-5 sm:px-6 lg:px-8">
      <div class="grid gap-14 lg:grid-cols-[0.9fr_1.1fr] lg:gap-24">
        <div>
          <Badge
            class="about-label gap-2 border-brand-cyan/20 bg-white px-3 py-1.5 text-[10px] font-bold tracking-[0.16em] text-brand-blue"
            variant="outline"
          >
            <Sparkles class="size-3.5" />
            ABOUT SENVARA
          </Badge>

          <h2 class="about-heading mt-6 text-3xl font-extrabold leading-tight tracking-tight text-brand-navy sm:text-4xl lg:text-5xl">
            Technology That Helps
            <span class="text-brand-blue">Businesses Grow.</span>
          </h2>

          <p class="about-paragraph mt-6 text-sm leading-8 text-slate-500 sm:text-base">
            SENVARA is an AI-powered business management platform
            designed to help UMKM owners organize daily operations,
            understand business performance, and make more informed decisions.
          </p>

          <p class="about-paragraph mt-4 text-sm leading-8 text-slate-500">
            By bringing essential business tools and AI assistance together,
            SENVARA aims to make business management more accessible,
            organized, and practical.
          </p>

          <div class="about-mission mt-9 border-l-2 border-brand-cyan pl-5">
            <div class="flex items-center gap-2 text-brand-blue">
              <Target class="size-4" />
              <span class="text-xs font-bold">OUR MISSION</span>
            </div>

            <p class="mt-3 text-sm font-medium leading-7 text-brand-navy">
              Make smarter business management accessible through
              useful technology and practical AI assistance.
            </p>
          </div>
        </div>

        <div class="divide-y divide-slate-200 border-y border-slate-200">
          <article
            v-for="(value, index) in values"
            :key="value.title"
            class="about-value group flex gap-5 py-7 sm:gap-7 sm:py-9"
          >
            <span class="pt-1 text-xs font-bold tracking-widest text-brand-cyan">
              0{{ index + 1 }}
            </span>

            <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white text-brand-blue shadow-sm transition-all duration-300 group-hover:-translate-y-1 group-hover:shadow-lg">
              <component :is="value.icon" class="size-5" />
            </div>

            <div>
              <h3 class="text-base font-bold text-brand-navy">
                {{ value.title }}
              </h3>

              <p class="mt-2 max-w-md text-sm leading-7 text-slate-500">
                {{ value.description }}
              </p>
            </div>
          </article>
        </div>
      </div>
    </div>
  </section>
</template>
