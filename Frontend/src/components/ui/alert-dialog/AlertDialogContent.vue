<script setup lang="ts">
import type { AlertDialogContentEmits, AlertDialogContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogContent, useForwardExpose, useForwardPropsEmits } from "reka-ui"
import AlertDialogOverlay from "./AlertDialogOverlay.vue"
import AlertDialogPortal from "./AlertDialogPortal.vue"

defineOptions({ inheritAttrs: false })
const props = defineProps<AlertDialogContentProps & { class?: HTMLAttributes["class"] }>()
const emits = defineEmits<AlertDialogContentEmits>()
const forwarded = useForwardPropsEmits(reactiveOmit(props, "class"), emits)
useForwardExpose()
</script>

<template>
  <AlertDialogPortal>
    <AlertDialogOverlay />
    <AlertDialogContent
      data-slot="alert-dialog-content"
      v-bind="{ ...$attrs, ...forwarded }"
      :class="cn('fixed left-1/2 top-1/2 z-50 grid max-h-[min(90dvh,48rem)] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 overflow-y-auto rounded-lg border bg-background p-5 text-foreground shadow-lg outline-none sm:p-6 motion-reduce:animate-none', props.class)"
    >
      <slot />
    </AlertDialogContent>
  </AlertDialogPortal>
</template>
