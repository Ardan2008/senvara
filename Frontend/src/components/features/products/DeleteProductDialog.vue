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
      errorMessage.value = 'Unable to delete product. Please try again.'
    } else {
      errorMessage.value = 'An unexpected error occurred.'
    }
  } finally {
    isDeleting.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="!isDeleting && emit('update:open', $event)">
    <DialogContent class="border border-slate-200/80 bg-white p-0 shadow-2xl shadow-slate-900/10 sm:max-w-110">
      <div class="px-6 pt-6">
        <DialogHeader class="space-y-4">
          <div class="flex size-12 items-center justify-center rounded-2xl border border-red-100 bg-red-50 text-red-600">
            <AlertTriangle class="size-6" />
          </div>

          <div class="space-y-1.5">
            <DialogTitle class="text-lg font-semibold tracking-tight text-[#172B67]">
              Delete Product
            </DialogTitle>

            <DialogDescription class="text-sm leading-relaxed text-slate-500">
              Are you sure you want to delete this product? This action cannot be undone.
            </DialogDescription>
          </div>
        </DialogHeader>

        <!-- Product being deleted -->
        <div class="mt-5 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5">
          <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-slate-500 shadow-sm ring-1 ring-slate-200/80">
            <Trash2 class="size-4" />
          </div>

          <div class="min-w-0 flex-1">
            <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">
              Selected Product
            </p>
            <p class="mt-0.5 truncate text-sm font-semibold text-slate-800">
              {{ productName || 'Unnamed product' }}
            </p>
          </div>
        </div>

        <!-- Error -->
        <div
          v-if="errorMessage"
          class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-relaxed text-red-700"
        >
          {{ errorMessage }}
        </div>
      </div>

      <DialogFooter class="mt-6 gap-2 border-t border-slate-100 bg-slate-50/60 px-6 py-4">
        <Button
          variant="outline"
          class="h-10 rounded-xl border-slate-200 bg-white px-5"
          :disabled="isDeleting"
          @click="emit('update:open', false)"
        >
          Cancel
        </Button>

        <Button
          variant="destructive"
          class="h-10 gap-2 rounded-xl px-5 shadow-sm shadow-red-900/10 transition-all hover:bg-red-700 hover:shadow-md"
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
