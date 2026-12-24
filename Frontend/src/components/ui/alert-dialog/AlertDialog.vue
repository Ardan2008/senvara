<script setup lang="ts">
import type { AlertDialogProps } from "reka-ui"
import { AlertDialogRoot } from "reka-ui"

defineProps<AlertDialogProps>()
const emit = defineEmits<{ "update:open": [value: boolean] }>()
</script>

<template>
  <AlertDialogRoot v-bind="$props" @update:open="emit('update:open', $event)">
    <slot />
  </AlertDialogRoot>
</template>
