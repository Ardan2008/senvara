<script setup lang="ts">
import { computed, onMounted, ref, withDefaults } from "vue"
import axios from "axios"
import { Activity, LoaderCircle, RefreshCw } from "lucide-vue-next"

import PlatformAccountStatisticsCards from "@/components/platform/PlatformAccountStatisticsCards.vue"
import type { PlatformPresentationRole } from "@/components/platform/platformPresentation"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { useNotification } from "@/composables/useNotification"
import { getPlatformBusinessAccountStatistics } from "@/services/platformMonitoring"
import type { PlatformBusinessAccountStatistics, PlatformStatisticsState } from "@/types/platformMonitoring"

const props = withDefaults(defineProps<{
  role?: PlatformPresentationRole
}>(), {
  role: "platform_owner",
})

const notify = useNotification()
const statistics = ref<PlatformBusinessAccountStatistics | null>(null)
const state = ref<PlatformStatisticsState>("unavailable")
const isLoading = ref(false)
let requestVersion = 0

const isAdmin = computed(() => props.role === "platform_admin")
const eyebrowLabel = computed(() => isAdmin.value ? "Read-only monitoring" : "Platform overview")
const pageTitle = computed(() => isAdmin.value ? "Platform Monitoring" : "Dashboard")
const pageDescription = computed(() => isAdmin.value
  ? "Read-only aggregate Business Owner account statistics. No business operational records are displayed."
  : "Aggregate Business Owner account status and platform activity overview.")

const badgeLabel = computed(() => {
  if (state.value === "ready") return "Aggregate summary"
  if (state.value === "loading") return "Loading"
  if (state.value === "error") return "Service error"
  return "Not connected"
})

async function loadStatistics(): Promise<void> {
  const version = ++requestVersion
  isLoading.value = true
  state.value = "loading"

  try {
    const result = await getPlatformBusinessAccountStatistics()
    if (version !== requestVersion) return

    statistics.value = result
    state.value = "ready"
  } catch (error) {
    if (version !== requestVersion) return

    statistics.value = null

    if (axios.isAxiosError(error) && [404, 501].includes(error.response?.status ?? 0)) {
      state.value = "unavailable"
    } else {
      state.value = "error"
      notify.error("Platform statistics could not be loaded.", {
        dedupeKey: "platform-statistics-load",
        description: "Please try again.",
      })
    }
  } finally {
    if (version === requestVersion) isLoading.value = false
  }
}

onMounted(() => {
  void loadStatistics()
})
</script>

<template>
  <section class="space-y-6 sm:space-y-8" aria-labelledby="platform-dashboard-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <p class="mb-2 text-xs font-bold uppercase tracking-[1.4px] text-[#16A6E0]">{{ eyebrowLabel }}</p>
        <h1 id="platform-dashboard-title" class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-3xl">
          {{ pageTitle }}
        </h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
          {{ pageDescription }}
        </p>
      </div>
      <div class="flex items-center gap-2">
        <Badge variant="secondary" class="w-fit border border-[#DCE9FA] bg-white text-[#2457B8]">
          {{ badgeLabel }}
        </Badge>
        <Button
          type="button"
          variant="outline"
          size="sm"
          class="focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
          :disabled="isLoading"
          @click="loadStatistics"
        >
          <LoaderCircle v-if="isLoading" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
          <RefreshCw v-else class="size-4" aria-hidden="true" />
          Refresh
        </Button>
      </div>
    </div>

    <PlatformAccountStatisticsCards
      :statistics="statistics"
      :state="state"
    />

    <Card class="border-[#D8E5F2]">
      <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-3">
        <div>
          <CardTitle class="flex items-center gap-2 text-lg text-[#172B67]">
            <Activity class="size-5 text-[#16A6E0]" aria-hidden="true" />
            Platform activity
          </CardTitle>
          <CardDescription class="mt-2">A high-level view of platform events.</CardDescription>
        </div>
        <Badge variant="outline">Deferred</Badge>
      </CardHeader>
      <CardContent>
        <div class="flex min-h-36 flex-col items-center justify-center rounded-xl border border-dashed border-[#CBDCEC] bg-[#F8FBFF] px-5 py-8 text-center">
          <div class="mb-3 flex size-10 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]">
            <Activity class="size-5" aria-hidden="true" />
          </div>
          <p class="text-sm font-semibold text-[#172B67]">Platform activity is not connected yet</p>
          <p class="mt-1 max-w-lg text-xs leading-5 text-slate-500">
            No platform-wide activity source is available yet. Activity information will appear here when one is connected.
          </p>
        </div>
      </CardContent>
    </Card>
  </section>
</template>
