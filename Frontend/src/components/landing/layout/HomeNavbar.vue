<script setup lang="ts">
import { Menu, ArrowRight } from 'lucide-vue-next'

import { Button } from '@/components/ui/button'
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from '@/components/ui/sheet'

const navigation = [
  { label: 'Features', href: '#features' },
  { label: 'How It Works', href: '#how-it-works' },
  { label: 'AI Assistant', href: '#ai-assistant' },
  { label: 'About', href: '#about' },
]
</script>

<template>
  <header class="sticky top-0 z-50 border-b border-border/70 bg-white/90 backdrop-blur-xl">
    <nav
      class="mx-auto flex h-20 max-w-7xl items-center justify-between px-6 lg:px-8"
      aria-label="Main navigation"
    >
      <!-- Brand -->
      <RouterLink to="/" class="shrink-0">
        <span class="text-2xl font-extrabold tracking-tight text-brand-navy">
          SENVARA
        </span>
      </RouterLink>

      <!-- Desktop Navigation -->
      <div class="hidden items-center gap-9 md:flex">
        <a
          v-for="item in navigation"
          :key="item.label"
          :href="item.href"
          class="text-sm font-medium text-slate-600 transition-colors duration-200 hover:text-brand-blue"
        >
          {{ item.label }}
        </a>
      </div>

      <!-- Desktop Actions -->
      <div class="hidden items-center gap-5 sm:flex">
        <RouterLink
          to="/login"
          class="text-sm font-semibold text-brand-navy transition-colors hover:text-brand-blue"
        >
          Sign In
        </RouterLink>

        <Button
          as-child
          class="gap-2 bg-brand-blue px-5 text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-brand-navy hover:shadow-md"
        >
          <RouterLink to="/register">
            Get Started
            <ArrowRight class="size-4" />
          </RouterLink>
        </Button>
      </div>

      <!-- Mobile Navigation -->
      <div class="sm:hidden">
        <Sheet>
          <SheetTrigger as-child>
            <Button
              variant="outline"
              size="icon"
              class="border-border text-brand-navy hover:bg-brand-ice"
              aria-label="Open navigation menu"
            >
              <Menu class="size-5" />
            </Button>
          </SheetTrigger>

          <SheetContent side="right" class="flex w-[85%] flex-col sm:max-w-sm">
            <SheetHeader class="border-b border-border pb-5 text-left">
              <SheetTitle class="text-xl font-extrabold tracking-tight text-brand-navy">
                SENVARA
              </SheetTitle>
              <SheetDescription>
                Business management, made smarter.
              </SheetDescription>
            </SheetHeader>

            <div class="flex flex-1 flex-col gap-2 py-6">
              <SheetClose
                v-for="item in navigation"
                :key="item.label"
                as-child
              >
                <a
                  :href="item.href"
                  class="rounded-lg px-3 py-3 text-sm font-medium text-slate-600 transition-colors hover:bg-brand-ice hover:text-brand-blue"
                >
                  {{ item.label }}
                </a>
              </SheetClose>
            </div>

            <div class="grid grid-cols-2 gap-3 border-t border-border pt-5">
              <SheetClose as-child>
                <Button
                  as-child
                  variant="outline"
                  class="w-full border-border text-brand-navy hover:bg-brand-ice"
                >
                  <RouterLink to="/login">
                    Sign In
                  </RouterLink>
                </Button>
              </SheetClose>

              <SheetClose as-child>
                <Button
                  as-child
                  class="w-full gap-2 bg-brand-blue text-white hover:bg-brand-navy"
                >
                  <RouterLink to="/register">
                    Get Started
                    <ArrowRight class="size-4" />
                  </RouterLink>
                </Button>
              </SheetClose>
            </div>
          </SheetContent>
        </Sheet>
      </div>
    </nav>
  </header>
</template>
