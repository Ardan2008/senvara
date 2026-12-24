<script setup lang="ts">
import type { AlertDialogActionProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogAction, useForwardProps } from "reka-ui"
import { buttonVariants } from "@/components/ui/button"

const props = defineProps<AlertDialogActionProps & { class?: HTMLAttributes["class"] }>()
const forwarded = useForwardProps(reactiveOmit(props, "class"))
</script>

<template>
  <AlertDialogAction data-slot="alert-dialog-action" v-bind="forwarded" :class="cn(buttonVariants(), props.class)">
    <slot />
  </AlertDialogAction>
</template>
