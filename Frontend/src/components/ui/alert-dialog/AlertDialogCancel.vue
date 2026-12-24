<script setup lang="ts">
import type { AlertDialogCancelProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogCancel, useForwardProps } from "reka-ui"
import { buttonVariants } from "@/components/ui/button"

const props = defineProps<AlertDialogCancelProps & { class?: HTMLAttributes["class"] }>()
const forwarded = useForwardProps(reactiveOmit(props, "class"))
</script>

<template>
  <AlertDialogCancel data-slot="alert-dialog-cancel" v-bind="forwarded" :class="cn(buttonVariants({ variant: 'outline' }), props.class)">
    <slot />
  </AlertDialogCancel>
</template>
