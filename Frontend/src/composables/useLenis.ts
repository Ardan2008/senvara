import { onBeforeUnmount, onMounted, ref } from 'vue'

import Lenis from 'lenis'
import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'

gsap.registerPlugin(ScrollTrigger)

export function useLenis() {
  let lenis: Lenis | null = null
  let tickerCallback: ((time: number) => void) | null = null

  const showBackToTop = ref(false)

  function handleScroll() {
    showBackToTop.value = window.scrollY > 550
  }

  function scrollToTop() {
    if (lenis) {
      lenis.scrollTo(0, {
        duration: 2.2,
        easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
      })

      return
    }

    window.scrollTo({
      top: 0,
      behavior: 'smooth',
    })
  }

  function scrollToSection(target: string) {
    if (!lenis) {
      document.querySelector(target)?.scrollIntoView({
        behavior: 'smooth',
      })

      return
    }

    lenis.scrollTo(target, {
      duration: 1.4,
      offset: -20,
    })
  }

  onMounted(() => {
    const prefersReducedMotion = window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches

    window.addEventListener('scroll', handleScroll, {
      passive: true,
    })

    handleScroll()

    if (prefersReducedMotion) return

    lenis = new Lenis({
      duration: 1.1,
      smoothWheel: true,
      wheelMultiplier: 0.9,
      touchMultiplier: 1,
      anchors: {
        offset: -20,
      },
    })

    lenis.on('scroll', ScrollTrigger.update)

    tickerCallback = (time: number) => {
      lenis?.raf(time * 1000)
    }

    gsap.ticker.add(tickerCallback)
    gsap.ticker.lagSmoothing(0)

    requestAnimationFrame(() => {
      ScrollTrigger.refresh()
    })
  })

  onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll)

    if (tickerCallback) {
      gsap.ticker.remove(tickerCallback)
      tickerCallback = null
    }

    lenis?.destroy()
    lenis = null

    gsap.ticker.lagSmoothing(500, 33)
  })

  return {
    showBackToTop,
    scrollToTop,
    scrollToSection,
  }
}
