
<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue'
import { ArrowUp } from 'lucide-vue-next'

import { useLenis } from '@/composables/useLenis'

import HomeNavbar from '@/components/landing/layout/HomeNavbar.vue'

import HeroSection from '@/components/landing/sections/HeroSection.vue'
import FeaturesSection from '@/components/landing/sections/FeaturesSection.vue'
import HowItWorksSection from '@/components/landing/sections/HowItWorksSection.vue'
import AiAssistantSection from '@/components/landing/sections/AiAssistantSection.vue'
import AboutSection from '@/components/landing/sections/AboutSection.vue'
import CtaSection from '@/components/landing/sections/CtaSection.vue'

import HomeFooter from '@/components/landing/layout/HomeFooter.vue'

const { showBackToTop, scrollToTop } = useLenis()

const sectionIds = [
  'features',
  'how-it-works',
  'ai-assistant',
  'about',
  'cta',
] as const

let sectionObserver: IntersectionObserver | null = null
let scrollHandler: (() => void) | null = null
let lastScrollY = 0

function updateHash(id: string | null) {
  const currentHash = window.location.hash.replace(/^#/, '')

  if ((id ?? '') === currentHash) return

  const nextUrl = new URL(window.location.href)

  if (id) {
    nextUrl.hash = id
  } else {
    nextUrl.hash = ''
  }

  window.history.replaceState(
    window.history.state,
    '',
    `${nextUrl.pathname}${nextUrl.search}${nextUrl.hash}`,
  )
}

function getSectionElements() {
  return sectionIds
    .map((id) => document.getElementById(id))
    .filter((element): element is HTMLElement => element !== null)
}

function handleScrollDirection() {
  const currentScrollY = window.scrollY
  const scrollingUp = currentScrollY < lastScrollY

  const featuresSection = document.getElementById('features')

  if (featuresSection && scrollingUp) {
    const markerPosition = window.innerHeight * 0.35
    const featuresTop = featuresSection.getBoundingClientRect().top

    // Kembali ke Hero: hapus hash dari URL.
    if (featuresTop > markerPosition) {
      updateHash(null)
    }
  }

  // Fallback ketika pengguna kembali tepat ke bagian paling atas.
  if (currentScrollY <= 5) {
    updateHash(null)
  }

  lastScrollY = currentScrollY
}

onMounted(() => {
  // Selalu reset hash saat halaman pertama kali dimuat atau di-refresh.
  updateHash(null)

  lastScrollY = window.scrollY

  const sections = getSectionElements()

  if (!sections.length) return

  // Deteksi section yang sedang melewati area fokus viewport.
  sectionObserver = new IntersectionObserver(
    (entries) => {
      const visibleSections = entries
        .filter((entry) => entry.isIntersecting)
        .map((entry) => entry.target as HTMLElement)

      if (!visibleSections.length) return

      const markerPosition = window.innerHeight * 0.35

      const activeSection = visibleSections
        .map((section) => ({
          section,
          distance: Math.abs(
            section.getBoundingClientRect().top - markerPosition,
          ),
        }))
        .sort((a, b) => a.distance - b.distance)[0]

      if (activeSection) {
        updateHash(activeSection.section.id)
      }
    },
    {
      root: null,
      rootMargin: '-35% 0px -55% 0px',
      threshold: 0,
    },
  )

  sections.forEach((section) => {
    sectionObserver?.observe(section)
  })

  // Menghapus hash ketika pengguna kembali ke area Hero.
  scrollHandler = handleScrollDirection

  window.addEventListener('scroll', scrollHandler, {
    passive: true,
  })
})

onBeforeUnmount(() => {
  sectionObserver?.disconnect()
  sectionObserver = null

  if (scrollHandler) {
    window.removeEventListener('scroll', scrollHandler)
    scrollHandler = null
  }
})
</script>

<template>
  <main class="relative min-h-screen overflow-x-clip bg-background">
    <HomeNavbar />

    <HeroSection />
    <FeaturesSection />
    <HowItWorksSection />
    <AiAssistantSection />
    <AboutSection />
    <CtaSection />

    <HomeFooter />

    <!-- Liquid Glass Back to Top -->
    <Transition
      enter-active-class="transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
      enter-from-class="translate-y-4 scale-75 opacity-0"
      enter-to-class="translate-y-0 scale-100 opacity-100"
      leave-active-class="transition-all duration-300 ease-in"
      leave-from-class="translate-y-0 scale-100 opacity-100"
      leave-to-class="translate-y-4 scale-90 opacity-0"
    >
      <button
        v-if="showBackToTop"
        type="button"
        aria-label="Back to top"
        title="Back to top"
        class="back-to-top group fixed bottom-6 right-6 z-50 flex size-11.5 items-center justify-center rounded-full border border-white/70 text-[#172B67] outline-none sm:bottom-7 sm:right-7 sm:size-12.5"
        @click="scrollToTop"
      >
        <!-- Glass background -->
        <span class="glass-base absolute inset-0 rounded-full" aria-hidden="true" />

        <!-- Rising liquid -->
        <span
          class="liquid-container absolute inset-0 overflow-hidden rounded-full"
          aria-hidden="true"
        >
          <span class="liquid-fill absolute inset-x-0 bottom-0" />
          <span class="liquid-wave liquid-wave-one absolute" />
          <span class="liquid-wave liquid-wave-two absolute" />
          <span class="liquid-highlight absolute" />
        </span>

        <!-- Glass reflection -->
        <span
          class="glass-shine pointer-events-none absolute inset-0 rounded-full"
          aria-hidden="true"
        />

        <!-- Arrow -->
        <span class="arrow-icon relative z-10 flex items-center justify-center">
          <ArrowUp :size="20" :stroke-width="2.1" />
        </span>

        <!-- Ambient glow -->
        <span
          class="ambient-glow pointer-events-none absolute -inset-2 -z-10 rounded-full"
        />
      </button>
    </Transition>
  </main>
</template>

<style scoped>
.back-to-top {
  isolation: isolate;
  background: rgba(255, 255, 255, 0.38);
  backdrop-filter: blur(22px) saturate(180%);
  -webkit-backdrop-filter: blur(22px) saturate(180%);

  box-shadow:
    0 2px 8px rgba(23, 43, 103, 0.05),
    0 6px 18px rgba(23, 43, 103, 0.07),
    inset 0 1px 1px rgba(255, 255, 255, 0.85);

  transition:
    transform 500ms cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 500ms cubic-bezier(0.22, 1, 0.36, 1),
    border-color 400ms ease;
}

/* Glass surface */
.glass-base {
  z-index: -1;
  background: linear-gradient(
    145deg,
    rgba(255, 255, 255, 0.82),
    rgba(255, 255, 255, 0.32) 55%,
    rgba(235, 244, 255, 0.45)
  );
}

/* Liquid wrapper */
.liquid-container {
  z-index: 0;
  clip-path: circle(50% at 50% 50%);
}

/* Liquid body */
.liquid-fill {
  height: 0%;
  background: linear-gradient(
    180deg,
    rgba(54, 190, 239, 0.92) 0%,
    rgba(22, 166, 224, 0.96) 40%,
    rgba(36, 87, 184, 0.98) 100%
  );

  border-radius: 48% 52% 0 0 / 12% 15% 0 0;

  transition:
    height 750ms cubic-bezier(0.22, 1, 0.36, 1),
    border-radius 750ms cubic-bezier(0.22, 1, 0.36, 1);
}

/* Animated liquid surface */
.liquid-wave {
  width: 180%;
  height: 38px;
  left: -40%;
  top: 100%;
  border-radius: 42%;
  opacity: 0;

  background: rgba(70, 202, 244, 0.85);

  transform: rotate(0deg);

  transition:
    top 750ms cubic-bezier(0.22, 1, 0.36, 1),
    opacity 350ms ease;
}

.liquid-wave-one {
  background: rgba(90, 211, 248, 0.9);
}

.liquid-wave-two {
  background: rgba(22, 166, 224, 0.7);
}

/* Liquid reflection */
.liquid-highlight {
  width: 35%;
  height: 12px;
  top: 100%;
  left: 30%;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.45);
  filter: blur(7px);
  opacity: 0;

  transition:
    top 650ms cubic-bezier(0.22, 1, 0.36, 1),
    opacity 400ms ease;
}

/* Glass shine */
.glass-shine {
  z-index: 2;
  border: 1px solid rgba(255, 255, 255, 0.55);

  background: linear-gradient(
    145deg,
    rgba(255, 255, 255, 0.4),
    transparent 48%,
    rgba(255, 255, 255, 0.06)
  );

  box-shadow:
    inset 0 1px 2px rgba(255, 255, 255, 0.8),
    inset 0 -1px 2px rgba(255, 255, 255, 0.2);
}

/* Arrow */
.arrow-icon {
  z-index: 3;

  transition:
    color 450ms ease,
    transform 550ms cubic-bezier(0.22, 1, 0.36, 1);
}

/* Ambient glow */
.ambient-glow {
  background: rgba(22, 166, 224, 0);
  filter: blur(18px);
  opacity: 0;

  transition:
    opacity 500ms ease,
    background 500ms ease;
}

/* Hover interactions */
@media (hover: hover) and (pointer: fine) {
  .back-to-top:hover {
    transform: translateY(-5px) scale(1.07);
    border-color: rgba(255, 255, 255, 0.95);

    box-shadow:
      0 6px 16px rgba(23, 43, 103, 0.08),
      0 12px 28px rgba(22, 166, 224, 0.13),
      inset 0 1px 2px rgba(255, 255, 255, 0.95);
  }

  .back-to-top:hover .liquid-fill {
    height: 100%;
    border-radius: 35% 65% 0 0 / 8% 12% 0 0;
  }

  .back-to-top:hover .liquid-wave {
    opacity: 1;
    top: -12px;
  }

  .back-to-top:hover .liquid-wave-one {
    animation: wave-motion 3s linear infinite;
  }

  .back-to-top:hover .liquid-wave-two {
    animation: wave-motion 4s linear infinite reverse;
    top: -17px;
  }

  .back-to-top:hover .liquid-highlight {
    top: 20%;
    opacity: 1;
  }

  .back-to-top:hover .arrow-icon {
    color: #ffffff;
    transform: translateY(-3px) scale(1.08);
  }

  .back-to-top:hover .ambient-glow {
    background: rgba(22, 166, 224, 0.35);
    opacity: 1;
  }
}

/* Press feedback */
.back-to-top:active {
  transform: translateY(-1px) scale(0.94);

  box-shadow:
    0 2px 6px rgba(23, 43, 103, 0.06),
    inset 0 1px 2px rgba(255, 255, 255, 0.8);

  transition-duration: 120ms;
}

/* Wave movement */
@keyframes wave-motion {
  0% {
    transform: translateX(0) rotate(0deg);
  }

  50% {
    transform: translateX(8%) rotate(180deg);
  }

  100% {
    transform: translateX(0) rotate(360deg);
  }
}

/* Keyboard accessibility */
.back-to-top:focus-visible {
  outline: 3px solid rgba(22, 166, 224, 0.5);
  outline-offset: 5px;
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .back-to-top,
  .back-to-top *,
  .back-to-top::before,
  .back-to-top::after {
    animation: none !important;
    transition: none !important;
  }

  .back-to-top:hover {
    transform: none;
  }
}
</style>
