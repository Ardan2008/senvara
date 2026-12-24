<script setup lang="ts">
import {
  Activity,
  Building2,
  ClipboardList,
  LayoutDashboard,
  Shield,
} from "lucide-vue-next"

const navigation = [
  { label: "Dashboard", icon: LayoutDashboard, current: true },
  { label: "Platform Monitoring", icon: Activity, current: false },
  { label: "Business Accounts", icon: Building2, current: false },
  { label: "Admin Management", icon: Shield, current: false },
  { label: "Audit History", icon: ClipboardList, current: false },
]
</script>

<template>
  <aside class="flex h-full min-h-0 w-65 flex-col overflow-hidden border-r border-border bg-white">
    <div class="flex h-19 shrink-0 items-center border-b border-border px-6">
      <span class="text-[23px] font-extrabold tracking-[-1.2px] text-[#172B67]">SENVARA</span>
    </div>

    <div class="shrink-0 px-6 pb-2 pt-5">
      <p class="text-xs font-semibold uppercase tracking-[1.2px] text-[#2457B8]">Platform workspace</p>
    </div>

    <nav aria-label="Platform navigation" class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 py-3">
      <template v-for="item in navigation" :key="item.label">
        <div
          v-if="item.current"
          aria-current="page"
          class="flex h-11 items-center gap-3 rounded-xl bg-[#2457B8] px-3 text-sm font-medium text-white shadow-sm shadow-blue-900/15"
        >
          <component :is="item.icon" class="size-4.75 shrink-0" :stroke-width="2" aria-hidden="true" />
          <span>{{ item.label }}</span>
        </div>
        <button
          v-else
          type="button"
          disabled
          :aria-label="`${item.label}, not available yet`"
          class="flex h-11 w-full cursor-not-allowed items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-slate-400"
        >
          <component :is="item.icon" class="size-4.75 shrink-0" :stroke-width="2" aria-hidden="true" />
          <span>{{ item.label }}</span>
        </button>
      </template>
    </nav>

    <div class="shrink-0 border-t border-border p-4">
      <p class="text-xs font-medium text-slate-500">Platform account access will be connected in a later phase.</p>
    </div>
  </aside>
</template>
