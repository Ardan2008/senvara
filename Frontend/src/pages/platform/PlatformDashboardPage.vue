<script setup lang="ts">
import { Activity, Building2, CircleCheck, CircleOff } from "lucide-vue-next"
import { Badge } from "@/components/ui/badge"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"

const metrics = [
  { label: "Business accounts", icon: Building2 },
  { label: "Active accounts", icon: CircleCheck },
  { label: "Inactive accounts", icon: CircleOff },
]
</script>

<template>
  <section class="space-y-6 sm:space-y-8" aria-labelledby="platform-dashboard-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <p class="mb-2 text-xs font-bold uppercase tracking-[1.4px] text-[#16A6E0]">Platform overview</p>
        <h1 id="platform-dashboard-title" class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-3xl">
          Dashboard
        </h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
          A starting point for platform-wide account and activity monitoring.
        </p>
      </div>
      <Badge variant="secondary" class="w-fit border border-[#DCE9FA] bg-white text-[#2457B8]">
        Placeholder overview
      </Badge>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <Card v-for="metric in metrics" :key="metric.label" class="gap-4 border-[#D8E5F2] py-5">
        <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-3 px-5">
          <div>
            <CardDescription>{{ metric.label }}</CardDescription>
            <CardTitle class="mt-3 text-3xl font-bold text-[#172B67]" aria-label="Not available">—</CardTitle>
          </div>
          <div class="flex size-10 items-center justify-center rounded-xl bg-[#E8F1FF] text-[#2457B8]">
            <component :is="metric.icon" class="size-5" aria-hidden="true" />
          </div>
        </CardHeader>
        <CardContent class="px-5">
          <p class="text-xs text-slate-500">Awaiting the platform data API</p>
        </CardContent>
      </Card>
    </div>

    <Card class="border-[#D8E5F2]">
      <CardHeader class="flex grid-cols-[1fr_auto] items-start gap-3">
        <div>
          <CardTitle class="flex items-center gap-2 text-lg text-[#172B67]">
            <Activity class="size-5 text-[#16A6E0]" aria-hidden="true" />
            Platform activity
          </CardTitle>
          <CardDescription class="mt-2">A high-level view of platform events.</CardDescription>
        </div>
        <Badge variant="outline">No live data</Badge>
      </CardHeader>
      <CardContent>
        <div class="flex min-h-36 flex-col items-center justify-center rounded-xl border border-dashed border-[#CBDCEC] bg-[#F8FBFF] px-5 py-8 text-center">
          <div class="mb-3 flex size-10 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]">
            <Activity class="size-5" aria-hidden="true" />
          </div>
          <p class="text-sm font-semibold text-[#172B67]">Platform activity is not connected yet</p>
          <p class="mt-1 max-w-lg text-xs leading-5 text-slate-500">
            Activity information will appear here when platform monitoring data is available.
          </p>
        </div>
      </CardContent>
    </Card>
  </section>
</template>
