<script setup lang="ts">
import { onBeforeUnmount, onMounted, nextTick, ref } from 'vue'
import { ArrowUpRight, Sparkles } from 'lucide-vue-next'
import { gsap } from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'

const footerRef = ref<HTMLElement | null>(null)

const currentYear = new Date().getFullYear()

const navigation = [
  { label: 'Features', href: '#features' },
  { label: 'How It Works', href: '#how-it-works' },
  { label: 'AI Assistant', href: '#ai-assistant' },
  { label: 'About', href: '#about' },
]

let animationContext: gsap.Context | null = null

gsap.registerPlugin(ScrollTrigger)

onMounted(async () => {
  await nextTick()

  if (!footerRef.value) return

  animationContext = gsap.context(() => {
    const footer = footerRef.value
    if (!footer) return

    const brand = footer.querySelector('.footer-brand')
    const columns = gsap.utils.toArray<HTMLElement>('.footer-column', footer)
    const bottom = footer.querySelector('.footer-bottom')
    const divider = footer.querySelector('.footer-divider')

    gsap.set(brand, {
      opacity: 0,
      y: 35,
    })

    gsap.set(columns, {
      opacity: 0,
      y: 45,
      rotateX: 8,
      transformPerspective: 1000,
      transformOrigin: 'center bottom',
    })

    gsap.set(divider, {
      scaleX: 0,
      transformOrigin: 'left center',
    })

    gsap.set(bottom, {
      opacity: 0,
      y: 20,
    })

    const timeline = gsap.timeline({
      scrollTrigger: {
        trigger: footer,
        start: 'top 90%',
        toggleActions: 'play none none none',
      },
    })

    timeline
      .to(brand, {
        opacity: 1,
        y: 0,
        duration: 0.8,
        ease: 'power3.out',
      })
      .to(columns, {
        opacity: 1,
        y: 0,
        rotateX: 0,
        duration: 0.8,
        stagger: 0.16,
        ease: 'power3.out',
      }, '-=0.45')
      .to(divider, {
        scaleX: 1,
        duration: 0.9,
        ease: 'power3.inOut',
      }, '-=0.2')
      .to(bottom, {
        opacity: 1,
        y: 0,
        duration: 0.7,
        ease: 'power3.out',
      }, '-=0.35')
  }, footerRef.value)
})

onBeforeUnmount(() => {
  animationContext?.revert()
  animationContext = null
})
</script>

<template>
  <footer
    ref="footerRef"
    class="relative overflow-hidden border-t border-slate-100 bg-white"
  >
    <!-- Subtle ambient background -->
    <div class="pointer-events-none absolute -right-40 -top-40 size-96 rounded-full bg-brand-cyan/[0.04] blur-3xl" />

    <div class="relative mx-auto max-w-7xl px-5 py-12 sm:px-6 sm:py-14 lg:px-8">
      <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr]">
        <!-- Brand -->
        <div class="footer-brand">
          <RouterLink
            to="/"
            class="group inline-flex items-center gap-2"
          >
            <span class="flex size-9 items-center justify-center rounded-lg bg-brand-navy text-white shadow-sm transition-all duration-300 group-hover:-translate-y-1 group-hover:bg-brand-blue group-hover:shadow-lg group-hover:shadow-brand-blue/20">
              <Sparkles class="size-4 transition-transform duration-500 group-hover:rotate-12" />
            </span>

            <span class="text-xl font-extrabold tracking-tight text-brand-navy">
              SENVARA
            </span>
          </RouterLink>

          <p class="mt-4 max-w-sm text-xs leading-7 text-slate-500">
            An AI-powered business management platform that helps
            UMKM owners organize operations, understand performance,
            and make smarter business decisions.
          </p>
        </div>

        <!-- Explore -->
        <div class="footer-column">
          <h3 class="text-xs font-bold text-brand-navy">
            Explore
          </h3>

          <ul class="mt-4 space-y-3">
            <li
              v-for="item in navigation"
              :key="item.label"
            >
              <a
                :href="item.href"
                class="group inline-flex items-center gap-1 text-xs text-slate-500 transition-colors duration-300 hover:text-brand-blue"
              >
                {{ item.label }}

                <ArrowUpRight class="size-3 -translate-y-0.5 opacity-0 transition-all duration-300 group-hover:translate-x-0.5 group-hover:opacity-100" />
              </a>
            </li>
          </ul>
        </div>

        <!-- Account -->
        <div class="footer-column">
          <h3 class="text-xs font-bold text-brand-navy">
            Your Account
          </h3>

          <ul class="mt-4 space-y-3">
            <li>
              <RouterLink
                to="/login"
                class="group inline-flex items-center gap-1 text-xs text-slate-500 transition-colors duration-300 hover:text-brand-blue"
              >
                Sign In

                <ArrowUpRight class="size-3 -translate-y-0.5 transition-transform duration-300 group-hover:translate-x-0.5" />
              </RouterLink>
            </li>

            <li>
              <RouterLink
                to="/register"
                class="group inline-flex items-center gap-1 text-xs text-slate-500 transition-colors duration-300 hover:text-brand-blue"
              >
                Create Account

                <ArrowUpRight class="size-3 -translate-y-0.5 transition-transform duration-300 group-hover:translate-x-0.5" />
              </RouterLink>
            </li>
          </ul>
        </div>
      </div>

      <!-- Bottom -->
      <div class="mt-10">
        <div class="footer-divider h-px w-full bg-slate-100" />

        <div class="footer-bottom mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <p class="text-[10px] text-slate-400">
            © {{ currentYear }} SENVARA. All rights reserved.
          </p>

          <p class="text-[10px] text-slate-400">
            Built to help businesses move forward.
          </p>
        </div>
      </div>
    </div>
  </footer>
</template>
