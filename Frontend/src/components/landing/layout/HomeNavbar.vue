
<script setup lang="ts">
import { onBeforeUnmount, onMounted, nextTick, ref } from 'vue'
import {
  ArrowRight,
  ArrowUpRight,
  Bot,
  Info,
  LayoutGrid,
  Menu,
  Sparkles,
  Workflow,
} from 'lucide-vue-next'
import { gsap } from 'gsap'

import { Button } from '@/components/ui/button'

import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from '@/components/ui/sheet'

const navbarRef = ref<HTMLElement | null>(null)

const navigation = [
  {
    label: 'Features',
    href: '#features',
    number: '01',
    icon: LayoutGrid,
    description: 'Explore what SENVARA can do',
  },
  {
    label: 'How It Works',
    href: '#how-it-works',
    number: '02',
    icon: Workflow,
    description: 'A simpler way to manage business',
  },
  {
    label: 'AI Assistant',
    href: '#ai-assistant',
    number: '03',
    icon: Bot,
    description: 'Meet your intelligent assistant',
  },
  {
    label: 'About',
    href: '#about',
    number: '04',
    icon: Info,
    description: 'Get to know SENVARA',
  },
]

let animationContext: gsap.Context | null = null

onMounted(async () => {
  await nextTick()

  if (!navbarRef.value) return

  animationContext = gsap.context(() => {
    const navbar = navbarRef.value
    if (!navbar) return

    const logo = navbar.querySelector('.navbar-logo')
    const links = gsap.utils.toArray('.navbar-link', navbar)
    const actions = navbar.querySelector('.navbar-actions')
    const mobileMenu = navbar.querySelector('.navbar-mobile')

    gsap.set(navbar, {
      y: -35,
      opacity: 0,
      filter: 'blur(8px)',
    })

    gsap.set([logo, links, actions, mobileMenu], {
      opacity: 0,
      y: -12,
    })

    const timeline = gsap.timeline({
      defaults: {
        ease: 'power3.out',
      },
    })

    timeline
      .to(navbar, {
        y: 0,
        opacity: 1,
        filter: 'blur(0px)',
        duration: 0.85,
      })
      .to(
        logo,
        {
          opacity: 1,
          y: 0,
          duration: 0.65,
        },
        '-=0.45',
      )
      .to(
        links,
        {
          opacity: 1,
          y: 0,
          duration: 0.55,
          stagger: 0.09,
        },
        '-=0.35',
      )
      .to(
        [actions, mobileMenu],
        {
          opacity: 1,
          y: 0,
          duration: 0.6,
        },
        '-=0.35',
      )
  }, navbarRef.value)
})

onBeforeUnmount(() => {
  animationContext?.revert()
  animationContext = null
})
</script>

<template>
  <header ref="navbarRef" class="absolute inset-x-0 top-0 z-50">
    <nav
      class="mx-auto flex h-[76px] max-w-7xl items-center justify-between px-5 sm:px-6 lg:px-8"
    >
      <!-- Logo -->
      <RouterLink to="/" class="navbar-logo flex items-center gap-2">
        <span
          class="flex size-8 items-center justify-center rounded-lg bg-brand-navy text-white shadow-sm"
        >
          <Sparkles class="size-4" />
        </span>

        <span class="text-xl font-extrabold tracking-tight text-brand-navy">
          SENVARA
        </span>
      </RouterLink>

      <!-- Desktop Navigation -->
      <div class="hidden items-center gap-8 md:flex">
        <a
          v-for="item in navigation"
          :key="item.label"
          :href="item.href"
          class="navbar-link group relative text-xs font-semibold text-brand-navy/70 transition-colors duration-300 hover:text-brand-blue"
        >
          {{ item.label }}

          <span
            class="absolute -bottom-2 left-0 h-px w-0 bg-brand-blue transition-all duration-300 group-hover:w-full"
          />
        </a>
      </div>

      <!-- Desktop Actions -->
      <div class="navbar-actions hidden items-center gap-3 sm:flex">
        <RouterLink
          to="/login"
          class="text-xs font-bold text-brand-navy transition-colors duration-300 hover:text-brand-blue"
        >
          Sign In
        </RouterLink>

        <Button
          as-child
          size="sm"
          class="group h-9 gap-2 rounded-lg bg-brand-navy px-4 text-xs font-semibold text-white shadow-sm transition-all duration-300 hover:-translate-y-0.5 hover:bg-brand-blue hover:shadow-lg hover:shadow-brand-blue/20"
        >
          <RouterLink to="/register">
            Get Started
            <ArrowRight
              class="size-3.5 transition-transform duration-300 group-hover:translate-x-1"
            />
          </RouterLink>
        </Button>
      </div>

      <!-- Mobile Navigation -->
      <div class="navbar-mobile sm:hidden">
        <Sheet>
          <SheetTrigger as-child>
            <Button
              variant="outline"
              size="icon"
              class="mobile-menu-trigger size-10 rounded-xl border-white/80 bg-white/65 text-brand-navy shadow-[0_3px_14px_rgba(23,43,103,0.07)] backdrop-blur-xl transition-all duration-300 hover:border-brand-cyan/40 hover:bg-white hover:text-brand-blue active:scale-95"
              aria-label="Open navigation menu"
            >
              <Menu class="size-[19px]" />
            </Button>
          </SheetTrigger>

          <!-- Mobile Drawer -->
          <SheetContent
            side="right"
            class="mobile-navigation flex h-screen max-h-screen min-h-0 w-[88%] flex-col gap-0 overflow-x-hidden overflow-y-auto overscroll-contain border-l border-white/70 bg-[#F9FBFF] p-0 shadow-[-20px_0_60px_rgba(23,43,103,0.12)] backdrop-blur-2xl sm:h-[100dvh] sm:max-h-[100dvh] sm:max-w-[400px]"
          >
            <!-- Decorative Background -->
            <div
              class="pointer-events-none absolute -right-24 -top-20 size-72 rounded-full bg-brand-cyan/[0.09] blur-[75px]"
              aria-hidden="true"
            />

            <div
              class="pointer-events-none absolute -bottom-20 -left-24 size-64 rounded-full bg-brand-blue/[0.07] blur-[75px]"
              aria-hidden="true"
            />

            <!-- Drawer Header -->
            <SheetHeader
              class="relative shrink-0 border-b border-slate-200/70 px-6 pb-6 pt-9 text-left"
            >
              <div class="mb-7 flex items-center gap-3">
                <span
                  class="flex size-10 items-center justify-center rounded-xl bg-brand-navy text-white shadow-[0_5px_15px_rgba(23,43,103,0.2)]"
                >
                  <Sparkles class="size-[19px]" />
                </span>

                <div class="flex flex-col gap-0.5">
                  <SheetTitle
                    class="text-base font-extrabold tracking-[0.12em] text-brand-navy"
                  >
                    SENVARA
                  </SheetTitle>

                  <span
                    class="text-[10px] font-semibold tracking-[0.16em] text-slate-400"
                  >
                    BUSINESS MANAGEMENT
                  </span>
                </div>
              </div>

              <div class="space-y-2">
                <span
                  class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.2em] text-brand-blue"
                >
                  <span class="size-1.5 rounded-full bg-brand-cyan" />
                  Navigation
                </span>

                <SheetTitle
                  class="text-[27px] font-bold leading-tight tracking-tight text-brand-navy"
                >
                  Explore
                  <span class="text-brand-blue">SENVARA.</span>
                </SheetTitle>

                <SheetDescription
                  class="max-w-[270px] text-[13px] leading-relaxed text-slate-500"
                >
                  Everything you need to manage your business, all in one place.
                </SheetDescription>
              </div>
            </SheetHeader>

            <!-- Navigation Links -->
            <div class="relative shrink-0 px-5 py-7">
              <div class="mb-4 flex items-center justify-between px-1">
                <span
                  class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-400"
                >
                  Discover
                </span>

                <span class="text-[10px] font-medium text-slate-400">
                  04 Sections
                </span>
              </div>

              <div class="space-y-2">
                <SheetClose
                  v-for="item in navigation"
                  :key="item.label"
                  as-child
                >
                  <a
                    :href="item.href"
                    class="mobile-nav-item group flex items-center gap-4 rounded-2xl border border-transparent px-3.5 py-3.5 transition-all duration-300 hover:border-brand-blue/10 hover:bg-white hover:shadow-[0_5px_20px_rgba(23,43,103,0.06)] active:scale-[0.98]"
                  >
                    <span
                      class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white text-brand-blue shadow-[0_2px_10px_rgba(23,43,103,0.06)] transition-all duration-300 group-hover:bg-brand-navy group-hover:text-white group-hover:shadow-[0_5px_14px_rgba(23,43,103,0.18)]"
                    >
                      <component :is="item.icon" class="size-[19px]" />
                    </span>

                    <span class="min-w-0 flex-1">
                      <span
                        class="block text-[14px] font-bold text-brand-navy transition-colors duration-300 group-hover:text-brand-blue"
                      >
                        {{ item.label }}
                      </span>

                      <span
                        class="mt-1 block text-[11px] leading-relaxed text-slate-400"
                      >
                        {{ item.description }}
                      </span>
                    </span>

                    <span class="flex shrink-0 flex-col items-end gap-1.5">
                      <span
                        class="text-[9px] font-semibold tracking-wider text-slate-300"
                      >
                        {{ item.number }}
                      </span>

                      <ArrowUpRight
                        class="size-4 text-slate-300 transition-all duration-300 group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-brand-blue"
                      />
                    </span>
                  </a>
                </SheetClose>
              </div>
            </div>

            <!-- Bottom CTA -->
            <div
              class="relative mt-2 shrink-0 px-5 pb-[calc(1.75rem+env(safe-area-inset-bottom,0px))]"
            >
              <div
                class="relative overflow-hidden rounded-[22px] bg-brand-navy p-5 shadow-[0_12px_30px_rgba(23,43,103,0.18)]"
              >
                <!-- Decorative Elements -->
                <div
                  class="pointer-events-none absolute -right-10 -top-14 size-36 rounded-full border border-white/10"
                  aria-hidden="true"
                />

                <div
                  class="pointer-events-none absolute -right-2 -top-7 size-24 rounded-full border border-white/[0.08]"
                  aria-hidden="true"
                />

                <div
                  class="pointer-events-none absolute -bottom-12 -left-8 size-32 rounded-full bg-brand-cyan/20 blur-2xl"
                  aria-hidden="true"
                />

                <div class="relative">
                  <div class="mb-3 flex items-center gap-2">
                    <Sparkles class="size-3.5 text-brand-cyan" />

                    <span
                      class="text-[10px] font-bold uppercase tracking-[0.16em] text-white/60"
                    >
                      Get started today
                    </span>
                  </div>

                  <p class="max-w-[230px] text-lg font-bold leading-snug text-white">
                    Make your business work smarter.
                  </p>

                  <p class="mt-2 text-[11px] leading-relaxed text-white/55">
                    Bring your business operations together with SENVARA.
                  </p>

                  <SheetClose as-child>
                    <Button
                      as-child
                      class="group mt-5 h-11 w-full justify-between rounded-xl bg-white px-4 text-xs font-bold text-brand-navy shadow-sm transition-all duration-300 hover:bg-brand-ice"
                    >
                      <RouterLink to="/register">
                        Get Started

                        <span
                          class="flex size-7 items-center justify-center rounded-lg bg-brand-navy text-white transition-transform duration-300 group-hover:translate-x-0.5"
                        >
                          <ArrowRight class="size-3.5" />
                        </span>
                      </RouterLink>
                    </Button>
                  </SheetClose>
                </div>
              </div>

              <!-- Sign In -->
              <div class="mt-5 flex items-center justify-center gap-1.5">
                <span class="text-xs text-slate-400">
                  Already have an account?
                </span>

                <SheetClose as-child>
                  <RouterLink
                    to="/login"
                    class="text-xs font-bold text-brand-blue transition-colors hover:text-brand-navy"
                  >
                    Sign In
                  </RouterLink>
                </SheetClose>
              </div>

              <p
                class="mt-5 text-center text-[9px] font-medium tracking-[0.12em] text-slate-300"
              >
                © 2026 SENVARA. ALL RIGHTS RESERVED.
              </p>
            </div>
          </SheetContent>
        </Sheet>
      </div>
    </nav>
  </header>
</template>

<style scoped>
.mobile-menu-trigger,
.mobile-nav-item {
  -webkit-tap-highlight-color: transparent;
}

.mobile-navigation {
  overscroll-behavior-y: contain;
  scrollbar-width: thin;
  scrollbar-color: rgba(23, 43, 103, 0.15) transparent;
}

@media (prefers-reduced-motion: reduce) {
  .mobile-menu-trigger,
  .mobile-nav-item,
  .mobile-nav-item * {
    transition: none !important;
  }
}
</style>
