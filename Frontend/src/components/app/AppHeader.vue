<script setup lang="ts">
import { computed } from 'vue'
import { ChevronRight, Menu } from 'lucide-vue-next'
import { RouterLink, useRoute } from 'vue-router'

import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/stores/auth'

const emit = defineEmits<{
  toggleMobileSidebar: []
}>()

const route = useRoute()
const authStore = useAuthStore()

const pageInformation: Record<
  string,
  { title: string; description: string }
> = {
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
  '/app/profile': {
    title: 'My Profile',
    description: 'Manage your account information and profile photo.',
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

const ownerName = computed(() => {
  return authStore.user?.name?.trim() || 'Business Owner'
})

const ownerInitial = computed(() => {
  return ownerName.value.charAt(0).toUpperCase()
})

const ownerPhoto = computed(() => {
  return authStore.user?.profile_photo_url || null
})

const isProfileActive = computed(() => {
  return route.name === 'app.profile'
})
</script>

<template>
  <header
    class="relative z-20 flex min-h-19 shrink-0 items-center justify-between gap-3 border-b border-[#E9EEF5] bg-white/95 px-4 py-3 backdrop-blur-xl sm:px-6 lg:px-8"
  >
    <!-- Page Information -->
    <div class="flex min-w-0 items-center gap-3">
      <Button
        variant="ghost"
        size="icon"
        class="size-9 shrink-0 rounded-xl text-slate-500 transition-colors hover:bg-[#F0F5FC] hover:text-[#2457B8] focus-visible:ring-2 focus-visible:ring-[#16A6E0] lg:hidden"
        aria-label="Open navigation menu"
        @click="emit('toggleMobileSidebar')"
      >
        <Menu class="size-5" aria-hidden="true" />
      </Button>

      <div class="min-w-0">
        <h1
          class="truncate text-[16px] font-bold tracking-tight text-[#172B67] sm:text-lg"
        >
          {{ currentPage.title }}
        </h1>

        <p
          class="mt-0.5 hidden truncate text-xs text-slate-500 sm:block"
        >
          {{ currentPage.description }}
        </p>
      </div>
    </div>

    <!-- Profile -->
    <RouterLink
      :to="{ name: 'app.profile' }"
      aria-label="Open my profile"
      class="group ml-2 flex shrink-0 items-center gap-2.5 rounded-xl border border-transparent py-1.5 pl-2 pr-1.5 transition-all duration-200 hover:border-[#E5ECF5] hover:bg-[#F8FAFD] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] focus-visible:ring-offset-2 sm:gap-3 sm:pl-3 sm:pr-2"
      :class="isProfileActive ? 'border-[#DCE9FA] bg-[#F3F7FD]' : ''"
    >
      <div class="hidden min-w-0 text-right sm:block">
        <p class="max-w-45 truncate text-[13px] font-semibold text-[#172B67]">
          {{ ownerName }}
        </p>

        <p class="mt-0.5 text-[11px] font-medium text-slate-500">
          Business Owner
        </p>
      </div>

      <!-- Avatar -->
      <div
        class="size-10 shrink-0 rounded-full bg-[#E8F1FF] p-0.5 ring-1 ring-[#DCE8F7] transition-all duration-200 group-hover:ring-[#A9C5EB]"
        :class="isProfileActive ? 'ring-2 ring-[#16A6E0]/40' : ''"
      >
        <div class="flex size-full items-center justify-center overflow-hidden rounded-full bg-[#E8F1FF] text-sm font-bold text-[#2457B8]">
          <img
            v-if="ownerPhoto"
            :src="ownerPhoto"
            alt=""
            class="size-full object-cover"
          />

          <span v-else aria-hidden="true">
            {{ ownerInitial }}
          </span>
        </div>
      </div>

      <ChevronRight
        class="hidden size-4 text-slate-400 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-[#2457B8] sm:block"
        aria-hidden="true"
      />
    </RouterLink>
  </header>
</template>
