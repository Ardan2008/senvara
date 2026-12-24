<template>
  <RouterView v-if="!authStore.isRestoringSession" />
  <main
    v-else
    class="flex min-h-dvh items-center justify-center bg-[#F0F8FF] px-6"
    aria-busy="true"
  >
    <div role="status" aria-live="polite" class="flex flex-col items-center gap-5 text-center">
      <span class="text-3xl font-extrabold tracking-[-1.2px] text-[#172B67]">SENVARA</span>
      <LoaderCircle class="size-7 animate-spin text-[#16A6E0] motion-reduce:animate-none" aria-hidden="true" />
      <p class="text-sm font-medium text-[#2457B8]">Loading your workspace…</p>
    </div>
  </main>
  <AppConfirmDialog />
  <AppToastViewport />
</template>

<script setup lang="ts">
import { LoaderCircle } from "lucide-vue-next"
import AppConfirmDialog from "@/components/app/AppConfirmDialog.vue"
import AppToastViewport from "@/components/app/AppToastViewport.vue"
import { useAuthStore } from "@/stores/auth"

const authStore = useAuthStore()
</script>
