<script setup lang="ts">
import type { AlertDialogTitleProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogTitle, useForwardProps } from "reka-ui"

const props = defineProps<AlertDialogTitleProps & { class?: HTMLAttributes["class"] }>()
const forwarded = useForwardProps(reactiveOmit(props, "class"))
</script>

<template>
  <AlertDialogTitle data-slot="alert-dialog-title" v-bind="forwarded" :class="cn('text-lg font-semibold leading-none text-[#172B67]', props.class)">
    <slot />
  </AlertDialogTitle>
</template>
