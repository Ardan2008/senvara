<script setup lang="ts">
import { computed } from 'vue'
import { ChevronRight } from 'lucide-vue-next'
import { RouterLink } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

withDefaults(
  defineProps<{
    roleLabel?: string
    title?: string
    description?: string
  }>(),
  {
    roleLabel: 'Platform Owner',
    title: 'Platform workspace',
    description: 'Platform overview',
  },
)

const authStore = useAuthStore()

const accountName = computed(() => authStore.user?.name || 'Platform User')

const accountRole = computed(() => {
  switch (authStore.user?.role) {
    case 'platform_owner':
      return 'Platform Owner'
    case 'platform_admin':
      return 'Platform Admin'
    default:
      return 'Platform User'
  }
})

const accountInitial = computed(() =>
  accountName.value.trim().charAt(0).toUpperCase(),
)

const accountPhoto = computed(() => authStore.user?.profile_photo_url ?? null)
</script>

<template>
  <header
    class="relative z-20 flex min-h-19 shrink-0 items-center justify-between gap-3 border-b border-[#E9EEF5] bg-white/95 px-4 py-3 backdrop-blur-xl sm:px-6 lg:px-8"
  >
    <!-- Workspace information -->
    <div class="flex min-w-0 items-center gap-3">
      <slot name="navigation-toggle" />

      <span
        class="shrink-0 text-[21px] font-extrabold tracking-[-1.2px] text-[#172B67] lg:hidden"
      >
        SENVARA
      </span>

      <span
        class="hidden h-8 w-px bg-[#E5ECF5] lg:hidden"
        aria-hidden="true"
      />

      <div class="min-w-0">
        <p class="truncate text-[10px] font-bold uppercase tracking-[1.5px] text-[#16A6E0]">
          {{ roleLabel }}
        </p>

        <h1 class="mt-0.5 truncate text-[15px] font-semibold tracking-tight text-[#172B67] sm:text-base">
          {{ title }}
        </h1>

        <p
          v-if="description"
          class="mt-0.5 hidden truncate text-xs text-slate-500 sm:block"
        >
          {{ description }}
        </p>
      </div>
    </div>

    <!-- Profile -->
    <RouterLink
      :to="{ name: 'platform.profile' }"
      aria-label="Open my profile"
      class="group flex shrink-0 items-center gap-2.5 rounded-xl border border-transparent py-1.5 pl-2 pr-1.5 transition-all duration-200 hover:border-[#E5ECF5] hover:bg-[#F8FAFD] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] focus-visible:ring-offset-2 sm:gap-3 sm:pl-3 sm:pr-2"
    >
      <div class="hidden min-w-0 text-right sm:block">
        <p class="max-w-45 truncate text-[13px] font-semibold text-[#172B67]">
          {{ accountName }}
        </p>

        <p class="mt-0.5 text-[11px] font-medium text-slate-500">
          {{ accountRole }}
        </p>
      </div>

      <div class="relative size-10 shrink-0 rounded-full bg-[#E8F1FF] p-0.5 ring-1 ring-[#DCE8F7] transition-all duration-200 group-hover:ring-[#A9C5EB]">
        <div class="flex size-full items-center justify-center overflow-hidden rounded-full bg-[#E8F1FF] text-sm font-bold text-[#2457B8]">
          <img
            v-if="accountPhoto"
            :src="accountPhoto"
            alt="Profile photo"
            class="size-full object-cover"
          />

          <span v-else>
            {{ accountInitial }}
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