<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { Menu } from 'lucide-vue-next'

import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const emit = defineEmits<{
  toggleMobileSidebar: []
}>()

const route = useRoute()
const authStore = useAuthStore()

const pageInformation: Record<string, { title: string; description: string }> = {
  '/app/dashboard': {
    title: 'Dashboard',
    description: 'Overview of your business performance.',
  },
  '/app/products': {
    title: 'Products',
    description: 'Manage your products and pricing.',
  },
  '/app/categories': {
    title: 'Categories',
    description: 'Organize your products into categories.',
  },
  '/app/sales': {
    title: 'Sales',
    description: 'Track and manage your business sales.',
  },
  '/app/expenses': {
    title: 'Expenses',
    description: 'Monitor and manage your business expenses.',
  },
  '/app/inventory': {
    title: 'Inventory',
    description: 'Monitor your stock levels and inventory.',
  },
  '/app/ai-assistant': {
    title: 'AI Assistant',
    description: 'Get insights and assistance for your business.',
  },
  '/app/recommendations': {
    title: 'Business Recommendations',
    description: 'Review evidence-based suggestions from your business data.',
  },
  '/app/approval-requests': {
    title: 'Approval Requests',
    description: 'Review proposed product price and stock changes.',
  },
}

const currentPage = computed(() => {
  return (
    pageInformation[route.path] ?? {
      title: 'SENVARA',
      description: 'Manage your business with confidence.',
    }
  )
})

const ownerName = computed(
  () => authStore.user?.name || 'Business Owner',
)

const ownerInitial = computed(
  () => ownerName.value.charAt(0).toUpperCase(),
)
</script>

<template>
  <header
    class="flex h-19 shrink-0 items-center justify-between border-b border-border bg-white px-4 sm:px-6 lg:px-8"
  >
    <!-- Page Information -->
    <div class="flex min-w-0 items-center gap-3">
      <Button
        variant="ghost"
        size="icon"
        class="shrink-0 text-slate-600 hover:bg-[#F0F8FF] hover:text-[#2457B8] lg:hidden"
        aria-label="Open navigation menu"
        @click="emit('toggleMobileSidebar')"
      >
        <Menu class="size-5" />
      </Button>

      <div class="min-w-0">
        <h1
          class="truncate text-lg font-bold tracking-tight text-[#172B67] sm:text-xl"
        >
          {{ currentPage.title }}
        </h1>

        <p class="hidden truncate text-xs text-muted-foreground sm:block">
          {{ currentPage.description }}
        </p>
      </div>
    </div>

    <!-- Owner Information -->
    <div class="ml-4 flex shrink-0 items-center gap-3">
      <div class="hidden text-right sm:block">
        <p class="text-sm font-semibold text-[#172B67]">
          {{ ownerName }}
        </p>
        <p class="text-xs text-muted-foreground">
          Business Owner
        </p>
      </div>

      <div
        class="flex size-10 items-center justify-center rounded-full border border-[#DCE9FA] bg-[#E8F1FF] text-sm font-bold text-[#2457B8]"
        aria-label="Owner profile"
      >
        {{ ownerInitial }}
      </div>
    </div>
  </header>
</template>
