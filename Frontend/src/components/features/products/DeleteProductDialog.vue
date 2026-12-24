<script setup lang="ts">
import { ref, watch } from 'vue'
import axios from 'axios'
import { AlertTriangle, LoaderCircle, Trash2 } from 'lucide-vue-next'

import { deleteProduct } from '@/services/products'

import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

const props = defineProps<{
  open: boolean
  productId: number | null
  productName: string
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  deleted: []
}>()

const isDeleting = ref(false)
const errorMessage = ref('')

watch(
  () => props.open,
  (open) => {
    if (open) errorMessage.value = ''
  },
)

async function handleDelete(): Promise<void> {
  if (!props.productId || isDeleting.value) return

  isDeleting.value = true
  errorMessage.value = ''

  try {
    await deleteProduct(props.productId)
    emit('update:open', false)
    emit('deleted')
  } catch (error) {
    if (axios.isAxiosError(error)) {
      errorMessage.value = error.response?.data?.message || 'Unable to delete product.'
    } else {
      errorMessage.value = 'An unexpected error occurred.'
    }
  } finally {
    isDeleting.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="sm:max-w-110">
      <DialogHeader>
        <div class="mb-2 flex size-11 items-center justify-center rounded-xl bg-red-50 text-red-600">
          <AlertTriangle class="size-5" />
        </div>

        <DialogTitle class="text-lg text-[#172B67]">
          Delete Product
        </DialogTitle>

        <DialogDescription>
          Are you sure you want to delete
          <span class="font-semibold text-slate-800">{{ productName }}</span>?
          This action cannot be undone.
        </DialogDescription>
      </DialogHeader>

      <div
        v-if="errorMessage"
        class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
      >
        {{ errorMessage }}
      </div>

      <DialogFooter class="gap-2">
        <Button
          variant="outline"
          :disabled="isDeleting"
          @click="emit('update:open', false)"
        >
          Cancel
        </Button>

        <Button
          variant="destructive"
          class="gap-2"
          :disabled="isDeleting"
          @click="handleDelete"
        >
          <LoaderCircle v-if="isDeleting" class="size-4 animate-spin" />
          <Trash2 v-else class="size-4" />
          {{ isDeleting ? 'Deleting...' : 'Delete Product' }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
