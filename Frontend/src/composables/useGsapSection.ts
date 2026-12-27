import {
  onBeforeUnmount,
  onMounted,
  nextTick,
  type Ref,
} from 'vue'

import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'

gsap.registerPlugin(ScrollTrigger)

export function useGsapSection(
  root: Ref<HTMLElement | null>,
  animation: (element: HTMLElement) => void,
) {
  let context: gsap.Context | null = null
  let isDisposed = false

  onMounted(async () => {
    isDisposed = false

    await nextTick()

    if (isDisposed || !root.value) return

    context?.revert()

    context = gsap.context(() => {
      animation(root.value!)
    }, root.value)

    ScrollTrigger.refresh()
  })

  onBeforeUnmount(() => {
    isDisposed = true

    context?.revert()
    context = null
  })
}
