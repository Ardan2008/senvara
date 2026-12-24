<script setup lang="ts">
import type { AlertDialogDescriptionProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogDescription, useForwardProps } from "reka-ui"

const props = defineProps<AlertDialogDescriptionProps & { class?: HTMLAttributes["class"] }>()
const forwarded = useForwardProps(reactiveOmit(props, "class"))
</script>

<template>
  <AlertDialogDescription data-slot="alert-dialog-description" v-bind="forwarded" :class="cn('text-sm leading-6 text-muted-foreground', props.class)">
    <slot />
  </AlertDialogDescription>
</template>
