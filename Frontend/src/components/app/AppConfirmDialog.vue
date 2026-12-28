<script setup lang="ts">
import { onMounted, onUnmounted, watch } from "vue"
import { Button } from "@/components/ui/button"
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog"
import { useConfirmationHost } from "@/composables/useConfirm"

const { activeConfirmation, resolve, register } = useConfirmationHost()
let unregister: (() => void) | undefined

onMounted(() => {
  unregister = register()
})
watch(
  activeConfirmation,
  (value) => {
    console.log("ACTIVE CONFIRMATION BERUBAH:", value)
  },
  { immediate: true }
)
onUnmounted(() => unregister?.())

function handleChoiceArrow(event: KeyboardEvent) {
  if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return

  const choice = event.key === "ArrowLeft" ? "[data-confirm-cancel]" : "[data-confirm-action]"
  const content = event.currentTarget
  if (!(content instanceof HTMLElement) || !(event.target instanceof HTMLElement) || !content.contains(event.target)) return

  event.preventDefault()
  content.querySelector<HTMLButtonElement>(choice)?.focus()
}
</script>

<template>
  <AlertDialog :open="activeConfirmation !== null" @update:open="(open) => !open && resolve(false)">
    <AlertDialogContent
      class=" z-[100] gap-5"
      @keydown="handleChoiceArrow"
    >
      <div class="space-y-2">
        <AlertDialogTitle>{{ activeConfirmation?.title }}</AlertDialogTitle>
        <AlertDialogDescription>{{ activeConfirmation?.description }}</AlertDialogDescription>
      </div>

      <div v-if="activeConfirmation?.summary" class="rounded-md border border-[#D8E5F2] bg-[#F0F8FF] px-3 py-2.5 text-sm text-[#172B67]">
        <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-[#2457B8]">Summary</p>
        <p class="whitespace-pre-line">{{ activeConfirmation.summary }}</p>
      </div>

      <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <AlertDialogCancel type="button" data-confirm-cancel @click="resolve(false)">
          {{ activeConfirmation?.cancelLabel }}
        </AlertDialogCancel>
        <Button
          type="button"
          :variant="activeConfirmation?.variant === 'destructive' ? 'destructive' : 'default'"
          data-confirm-action
          @click="resolve(true)"
        >
          {{ activeConfirmation?.confirmLabel }}
        </Button>
      </div>
    </AlertDialogContent>
  </AlertDialog>
</template>
