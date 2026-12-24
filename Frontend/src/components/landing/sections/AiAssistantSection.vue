<script setup lang="ts">
import {
  Sparkles,
  Send,
  TrendingUp,
  Package,
  Lightbulb,
  ArrowRight,
  Bot,
  UserRound,
} from 'lucide-vue-next'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

const suggestions = [
  {
    label: 'Analyze my sales',
    icon: TrendingUp,
  },
  {
    label: 'Check low stock',
    icon: Package,
  },
  {
    label: 'Calculate my profit',
    icon: Lightbulb,
  },
]
</script>

<template>
  <section
    id="ai-assistant"
    class="relative overflow-hidden bg-white py-24 sm:py-28"
  >
    <!-- Background Decoration -->
    <div
      class="pointer-events-none absolute -left-40 top-20 size-96 rounded-full bg-brand-cyan/10 blur-3xl"
    />

    <div
      class="pointer-events-none absolute -right-40 bottom-0 size-96 rounded-full bg-brand-blue/5 blur-3xl"
    />

    <div
      class="relative mx-auto grid max-w-7xl items-center gap-16 px-6 lg:grid-cols-2 lg:gap-20 lg:px-8"
    >
      <!-- Content -->
      <div class="relative z-10">
        <Badge
          variant="outline"
          class="gap-2 border-brand-cyan/20 bg-brand-cyan/10 px-4 py-2 text-xs font-semibold tracking-wide text-brand-blue"
        >
          <Sparkles class="size-3.5" />
          AI-POWERED ASSISTANCE
        </Badge>

        <h2
          class="mt-6 text-3xl font-extrabold leading-tight tracking-tight text-brand-navy sm:text-4xl lg:text-5xl"
        >
          Your Business Data.
          <span class="block text-brand-blue">
            Smarter Decisions.
          </span>
        </h2>

        <p class="mt-6 max-w-xl text-base leading-8 text-slate-600 sm:text-lg">
          Meet your AI business assistant. Ask questions about your business,
          understand performance, and discover useful insights through
          natural conversations.
        </p>

        <!-- AI Capabilities -->
        <div class="mt-9 space-y-5">
          <div class="flex gap-4">
            <div
              class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-cyan/10 text-brand-blue"
            >
              <TrendingUp class="size-5" />
            </div>

            <div>
              <h3 class="font-bold text-brand-navy">
                Understand Business Performance
              </h3>
              <p class="mt-1 text-sm leading-6 text-slate-600">
                Explore sales, expenses, and profit summaries using your
                recorded business data.
              </p>
            </div>
          </div>

          <div class="flex gap-4">
            <div
              class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-cyan/10 text-brand-blue"
            >
              <Package class="size-5" />
            </div>

            <div>
              <h3 class="font-bold text-brand-navy">
                Monitor Inventory
              </h3>
              <p class="mt-1 text-sm leading-6 text-slate-600">
                Identify low-stock products and get a clearer view of
                inventory conditions.
              </p>
            </div>
          </div>

          <div class="flex gap-4">
            <div
              class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-cyan/10 text-brand-blue"
            >
              <Lightbulb class="size-5" />
            </div>

            <div>
              <h3 class="font-bold text-brand-navy">
                Discover Useful Insights
              </h3>
              <p class="mt-1 text-sm leading-6 text-slate-600">
                Explore promotion ideas and business recommendations
                supported by available data.
              </p>
            </div>
          </div>
        </div>

        <!-- CTA -->
        <div class="mt-10">
          <Button
            as-child
            class="h-auto gap-2 bg-brand-blue px-6 py-3 text-sm font-semibold text-white shadow-md shadow-brand-blue/20 transition-all hover:-translate-y-0.5 hover:bg-brand-navy"
          >
            <RouterLink to="/register">
              Explore SENVARA
              <ArrowRight class="size-4" />
            </RouterLink>
          </Button>
        </div>
      </div>

      <!-- AI Conversation Preview -->
      <div class="relative mx-auto w-full max-w-xl">
        <div
          class="pointer-events-none absolute -inset-6 -z-10 rounded-full bg-brand-cyan/15 blur-3xl"
        />

        <Card
          class="overflow-hidden rounded-2xl border-slate-200 bg-white py-0 shadow-2xl shadow-brand-navy/10"
        >
          <!-- Header -->
          <CardHeader
            class="flex flex-row items-center justify-between border-b border-border px-5 py-4"
          >
            <div class="flex items-center gap-3">
              <div
                class="flex size-10 items-center justify-center rounded-xl bg-brand-blue text-white"
              >
                <Sparkles class="size-5" />
              </div>

              <div>
                <CardTitle class="text-sm font-bold text-brand-navy">
                  SENVARA AI Assistant
                </CardTitle>
                <p class="mt-1 text-xs text-slate-500">
                  Business intelligence assistant
                </p>
              </div>
            </div>

            <Badge
              variant="outline"
              class="border-emerald-200 bg-emerald-50 text-[10px] font-semibold text-emerald-700"
            >
              AI Assistant
            </Badge>
          </CardHeader>

          <CardContent class="space-y-6 p-5 sm:p-6">
            <!-- User Message -->
            <div class="flex justify-end gap-3">
              <div
                class="max-w-[85%] rounded-2xl rounded-tr-sm bg-brand-blue px-4 py-3 text-sm leading-6 text-white"
              >
                Can you help me understand my business performance?
              </div>

              <div
                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-ice text-brand-blue"
              >
                <UserRound class="size-4" />
              </div>
            </div>

            <!-- AI Response -->
            <div class="flex items-start gap-3">
              <div
                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-cyan/10 text-brand-blue"
              >
                <Bot class="size-4" />
              </div>

              <div class="min-w-0 flex-1 space-y-3">
                <div
                  class="rounded-2xl rounded-tl-sm border border-slate-200 bg-slate-50 px-4 py-3"
                >
                  <p class="text-sm leading-7 text-slate-700">
                    Absolutely! I can help you explore your sales, expenses,
                    profit, and inventory data.
                  </p>

                  <p class="mt-2 text-sm leading-7 text-slate-700">
                    You can start by reviewing your sales performance or
                    identifying products that need restocking.
                  </p>
                </div>

                <!-- Insight Card -->
                <Card
                  class="rounded-xl border-brand-cyan/20 bg-brand-ice/60 py-0 shadow-none"
                >
                  <CardContent class="p-4">
                    <div class="flex items-center gap-2">
                      <Lightbulb class="size-4 text-brand-blue" />
                      <p class="text-xs font-bold text-brand-navy">
                        Suggested Analysis
                      </p>
                    </div>

                    <div class="mt-3 space-y-2">
                      <div
                        v-for="suggestion in suggestions"
                        :key="suggestion.label"
                        class="flex items-center gap-2 rounded-lg border border-white bg-white px-3 py-2.5"
                      >
                        <component
                          :is="suggestion.icon"
                          class="size-4 text-brand-blue"
                        />
                        <span class="text-xs font-medium text-slate-600">
                          {{ suggestion.label }}
                        </span>
                      </div>
                    </div>
                  </CardContent>
                </Card>
              </div>
            </div>

            <!-- Input Illustration -->
            <div
              class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3"
            >
              <span class="flex-1 text-xs text-slate-400">
                Ask about your business...
              </span>

              <div
                class="flex size-9 items-center justify-center rounded-lg bg-brand-blue text-white"
              >
                <Send class="size-4" />
              </div>
            </div>

            <p class="text-center text-[10px] leading-5 text-slate-400">
              Illustrative conversation preview. Actual insights depend on
              available business data.
            </p>
          </CardContent>
        </Card>
      </div>
    </div>
  </section>
</template>
