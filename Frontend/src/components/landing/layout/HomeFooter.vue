<script setup lang="ts">
import {
  ArrowUpRight,
  Sparkles,
} from 'lucide-vue-next'

const currentYear = new Date().getFullYear()

const navigation = [
  { label: 'Features', href: '#features' },
  { label: 'How It Works', href: '#how-it-works' },
  { label: 'AI Assistant', href: '#ai-assistant' },
  { label: 'About', href: '#about' },
]

const accountLinks = [
  { label: 'Sign In', href: '/login' },
  { label: 'Create Account', href: '/register' },
]
</script>

<template>
  <footer class="border-t border-slate-200 bg-white">
    <div class="mx-auto max-w-7xl px-6 pb-8 pt-16 lg:px-8">
      <div class="grid gap-12 sm:grid-cols-2 lg:grid-cols-4">
        <!-- Brand -->
        <div class="lg:col-span-2">
          <RouterLink to="/" class="inline-flex">
            <span class="text-2xl font-extrabold tracking-tight text-brand-navy">
              SENVARA
            </span>
          </RouterLink>

          <p class="mt-5 max-w-sm text-sm leading-7 text-slate-600">
            An AI-powered business management platform that helps
            UMKM owners organize operations, understand performance,
            and make smarter business decisions.
          </p>

          <div
            class="mt-6 inline-flex items-center gap-2 rounded-full bg-brand-ice px-4 py-2 text-xs font-semibold text-brand-blue"
          >
            <Sparkles class="size-4 text-brand-cyan" />
            Smarter Business Management
          </div>
        </div>

        <!-- Navigation -->
        <div>
          <h3 class="text-sm font-bold text-brand-navy">
            Explore
          </h3>

          <ul class="mt-5 space-y-3">
            <li v-for="item in navigation" :key="item.label">
              <a
                :href="item.href"
                class="text-sm text-slate-600 transition-colors hover:text-brand-blue"
              >
                {{ item.label }}
              </a>
            </li>
          </ul>
        </div>

        <!-- Account -->
        <div>
          <h3 class="text-sm font-bold text-brand-navy">
            Your Account
          </h3>

          <ul class="mt-5 space-y-3">
            <li v-for="item in accountLinks" :key="item.label">
              <RouterLink
                :to="item.href"
                class="inline-flex items-center gap-1 text-sm text-slate-600 transition-colors hover:text-brand-blue"
              >
                {{ item.label }}
                <ArrowUpRight class="size-3.5" />
              </RouterLink>
            </li>
          </ul>
        </div>
      </div>

      <!-- Bottom Bar -->
      <div
        class="mt-14 flex flex-col gap-4 border-t border-slate-200 pt-7 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-xs leading-6 text-slate-500">
          © {{ currentYear }} SENVARA. All rights reserved.
        </p>

        <p class="text-xs text-slate-500">
          Built to help businesses move forward.
        </p>
      </div>
    </div>
  </footer>
</template>
