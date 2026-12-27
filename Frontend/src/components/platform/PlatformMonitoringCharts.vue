<script setup lang="ts">
import { computed, ref, type Ref } from "vue";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import type { PlatformMonitoringStatistics } from "@/types/platformMonitoring";

const props = defineProps<{
  statistics: PlatformMonitoringStatistics;
}>();

const activity = computed(() => props.statistics.business_activity);
const aiUsage = computed(() => props.statistics.ai_usage);

type TooltipData = {
  title: string;
  value: string;
  detail?: string;
  x: number;
  y: number;
};

const activeTransactionTooltip = ref<TooltipData | null>(null);
const activeRevenueTooltip = ref<TooltipData | null>(null);

function showTooltip(
  tooltipState: Ref<TooltipData | null>,
  event: MouseEvent | FocusEvent,
  title: string,
  value: string,
  detail?: string,
) {
  const target = event.currentTarget as SVGElement | HTMLElement;
  const wrapper = target.closest("[data-chart-wrapper]") as HTMLElement | null;

  if (!wrapper) return;

  const wrapperRect = wrapper.getBoundingClientRect();
  const targetRect = target.getBoundingClientRect();

  const isMouseEvent = event instanceof MouseEvent;

  const pointerX = isMouseEvent
    ? event.clientX - wrapperRect.left
    : targetRect.left + targetRect.width / 2 - wrapperRect.left;

  const pointerY = isMouseEvent
    ? event.clientY - wrapperRect.top
    : targetRect.top - wrapperRect.top;

  const tooltipWidth = 180;

  tooltipState.value = {
    title,
    value,
    detail,
    x: Math.max(
      tooltipWidth / 2 + 8,
      Math.min(pointerX, wrapperRect.width - tooltipWidth / 2 - 8),
    ),
    y: Math.max(82, pointerY - 12),
  };
}

// Khusus Daily Transactions
function showTransactionTooltip(
  event: MouseEvent | FocusEvent,
  title: string,
  value: string,
  detail?: string,
) {
  showTooltip(activeTransactionTooltip, event, title, value, detail);
}

function hideTransactionTooltip() {
  activeTransactionTooltip.value = null;
}

// Khusus Daily Revenue
function showRevenueTooltip(
  event: MouseEvent | FocusEvent,
  title: string,
  value: string,
  detail?: string,
) {
  showTooltip(activeRevenueTooltip, event, title, value, detail);
}

function hideRevenueTooltip() {
  activeRevenueTooltip.value = null;
}

const transactionMaximum = computed(() =>
  Math.max(1, ...activity.value.daily_transactions.map((item) => item.total)),
);

const revenueMaximum = computed(() =>
  Math.max(
    1,
    ...activity.value.daily_revenue.map((item) => Number(item.total)),
  ),
);

const transactionBars = computed(() => {
  const chartWidth = 560;
  const chartHeight = 140;
  const step =
    chartWidth / Math.max(activity.value.daily_transactions.length, 1);
  const barWidth = Math.min(42, step * 0.55);

  return activity.value.daily_transactions.map((item, index) => {
    const height = (item.total / transactionMaximum.value) * chartHeight;

    return {
      ...item,
      x: 40 + index * step + (step - barWidth) / 2,
      y: 170 - height,
      width: barWidth,
      height: Math.max(height, item.total > 0 ? 2 : 0),
      labelX: 40 + index * step + step / 2,
    };
  });
});

const revenuePoints = computed(() => {
  const rows = activity.value.daily_revenue;
  const chartWidth = 560;
  const chartHeight = 140;

  return rows.map((item, index) => {
    const amount = Number(item.total);
    const x =
      rows.length === 1 ? 320 : 40 + (index / (rows.length - 1)) * chartWidth;

    const y = 170 - (amount / revenueMaximum.value) * chartHeight;

    return {
      ...item,
      x,
      y,
    };
  });
});

const revenuePath = computed(() =>
  revenuePoints.value
    .map((point, index) => `${index === 0 ? "M" : "L"} ${point.x} ${point.y}`)
    .join(" "),
);

const revenueAreaPath = computed(() => {
  if (!revenuePoints.value.length) return "";

  const first = revenuePoints.value[0];
  const last = revenuePoints.value[revenuePoints.value.length - 1];

  return `${revenuePath.value} L ${last.x} 170 L ${first.x} 170 Z`;
});

const toolMaximum = computed(() =>
  Math.max(1, ...aiUsage.value.tools.map((item) => item.total)),
);

const toolBars = computed(() =>
  aiUsage.value.tools.map((item) => ({
    ...item,
    label: toolLabels[item.tool] ?? item.tool,
    width: `${(item.total / toolMaximum.value) * 100}%`,
    percentage:
      aiUsage.value.total_requests > 0
        ? (item.total / aiUsage.value.total_requests) * 100
        : 0,
  })),
);

const toolLabels: Record<string, string> = {
  get_sales_summary: "Sales Summary",
  get_top_products: "Top Products",
  calculate_profit: "Profit Calculation",
  generate_promotion_idea: "Promotion Ideas",
  get_low_stock_products: "Low Stock Products",
  get_expense_summary: "Expense Summary",
  render_business_chart: "Business Charts",
};

function formatNumber(value: number): string {
  return new Intl.NumberFormat("en-US").format(value);
}

function formatMoney(value: string | number): string {
  const amount = Number(value);

  if (!Number.isFinite(amount)) return "IDR unavailable";

  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 2,
  }).format(amount);
}

function formatDate(value: string): string {
  const date = new Date(`${value}T12:00:00`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
  }).format(date);
}

function formatPercentage(value: number): string {
  return `${value.toFixed(1)}%`;
}
</script>

<template>
  <div class="grid min-w-0 gap-6 xl:grid-cols-2">
    <!-- DAILY TRANSACTIONS -->
    <Card class="chart-card min-w-0">
      <CardHeader class="space-y-2 pb-3">
        <div class="flex items-start justify-between gap-3">
          <div class="space-y-1.5">
            <CardTitle class="text-xl font-bold tracking-tight text-[#172B67]">
              Daily Transactions
            </CardTitle>

            <CardDescription class="text-sm leading-relaxed text-slate-500">
              Transaction volume across all businesses
            </CardDescription>
          </div>

          <div class="chart-icon bg-blue-50 text-[#2457B8]">
            <svg viewBox="0 0 24 24" fill="none" class="size-5">
              <path
                d="M4 19V10M10 19V5M16 19v-7M22 19V8"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
              />
            </svg>
          </div>
        </div>

        <div class="flex items-center gap-2 pt-1">
          <span class="size-2 rounded-full bg-[#2457B8]" />
          <span class="text-xs font-medium text-slate-500"> Last 7 days </span>
        </div>
      </CardHeader>

      <CardContent>
        <div
          v-if="transactionBars.every((item) => item.total === 0)"
          class="flex min-h-56 items-center justify-center rounded-xl bg-slate-50 text-sm text-slate-500"
        >
          No transaction activity recorded during this period.
        </div>

        <div v-else class="min-w-0">
          <div
            data-chart-wrapper
            class="chart-wrapper"
            @mouseleave="hideTransactionTooltip"
          >
            <svg
              viewBox="0 0 640 215"
              class="h-auto w-full overflow-visible"
              role="img"
              aria-label="Daily transaction volume bar chart for the last seven days"
            >
              <defs>
                <linearGradient
                  id="transactionGradient"
                  x1="0"
                  y1="0"
                  x2="0"
                  y2="1"
                >
                  <stop offset="0%" stop-color="#3985E8" />
                  <stop offset="100%" stop-color="#2457B8" />
                </linearGradient>
              </defs>

              <g stroke="#E8EEF6" stroke-width="1" stroke-dasharray="4 5">
                <line x1="40" y1="30" x2="600" y2="30" />
                <line x1="40" y1="100" x2="600" y2="100" />
                <line x1="40" y1="170" x2="600" y2="170" />
              </g>

              <g v-for="bar in transactionBars" :key="bar.date">
                <rect
                  :x="bar.x"
                  :y="bar.y"
                  :width="bar.width"
                  :height="bar.height"
                  rx="6"
                  fill="url(#transactionGradient)"
                  class="chart-bar cursor-pointer"
                  tabindex="0"
                  role="img"
                  :aria-label="`${formatDate(bar.date)}: ${formatNumber(bar.total)} transactions`"
                  @mouseenter="
                    showTransactionTooltip(
                      $event,
                      formatDate(bar.date),
                      `${formatNumber(bar.total)} transactions`,
                      'Daily transaction volume',
                    )
                  "
                  @mousemove="
                    showTransactionTooltip(
                      $event,
                      formatDate(bar.date),
                      `${formatNumber(bar.total)} transactions`,
                      'Daily transaction volume',
                    )
                  "
                  @mouseleave="hideTransactionTooltip"
                  @focus="
                    showTransactionTooltip(
                      $event,
                      formatDate(bar.date),
                      `${formatNumber(bar.total)} transactions`,
                      'Daily transaction volume',
                    )
                  "
                  @blur="hideTransactionTooltip"
                />
              </g>

              <g v-for="bar in transactionBars" :key="`label-${bar.date}`">
                <text
                  :x="bar.labelX"
                  y="198"
                  text-anchor="middle"
                  class="fill-slate-500"
                  font-size="12"
                  font-weight="500"
                >
                  {{ formatDate(bar.date).split(",")[0] }}
                </text>
              </g>
            </svg>

            <!-- Transaction tooltip -->
            <Transition name="tooltip">
              <div
                v-if="activeTransactionTooltip"
                class="chart-tooltip"
                :style="{
                  left: `${activeTransactionTooltip.x}px`,
                  top: `${activeTransactionTooltip.y}px`,
                }"
              >
                <p class="tooltip-title">
                  {{ activeTransactionTooltip.title }}
                </p>

                <p class="tooltip-value">
                  {{ activeTransactionTooltip.value }}
                </p>

                <p class="tooltip-detail">
                  {{ activeTransactionTooltip.detail }}
                </p>
              </div>
            </Transition>
          </div>

          <div class="chart-total">
            <div>
              <p class="text-xs font-medium text-slate-500">
                Total transactions
              </p>
              <p class="mt-1 text-xl font-bold tabular-nums text-[#172B67]">
                {{ formatNumber(activity.total_transactions) }}
              </p>
            </div>

            <div class="chart-total-icon text-[#2457B8]">
              <svg viewBox="0 0 24 24" fill="none" class="size-5">
                <path
                  d="M5 12h14M13 6l6 6-6 6"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
            </div>
          </div>
        </div>

        <details class="data-details">
          <summary>View transaction data</summary>

          <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr>
                  <th>Date</th>
                  <th class="text-right">Transactions</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="item in activity.daily_transactions"
                  :key="item.date"
                >
                  <td>{{ formatDate(item.date) }}</td>
                  <td class="text-right font-semibold tabular-nums">
                    {{ formatNumber(item.total) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </details>
      </CardContent>
    </Card>

    <!-- DAILY REVENUE -->
    <Card class="chart-card min-w-0">
      <CardHeader class="space-y-2 pb-3">
        <div class="flex items-start justify-between gap-3">
          <div class="space-y-1.5">
            <CardTitle class="text-xl font-bold tracking-tight text-[#172B67]">
              Daily Revenue
            </CardTitle>

            <CardDescription class="text-sm leading-relaxed text-slate-500">
              Revenue generated across all businesses
            </CardDescription>
          </div>

          <div class="chart-icon bg-cyan-50 text-[#16A6E0]">
            <svg viewBox="0 0 24 24" fill="none" class="size-5">
              <path
                d="M4 17l5-5 4 3 7-8M15 7h5v5"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
          </div>
        </div>

        <div class="flex items-center gap-2 pt-1">
          <span class="size-2 rounded-full bg-[#16A6E0]" />
          <span class="text-xs font-medium text-slate-500"> Last 7 days </span>
        </div>
      </CardHeader>

      <CardContent>
        <div
          v-if="revenuePoints.every((item) => Number(item.total) === 0)"
          class="flex min-h-56 items-center justify-center rounded-xl bg-slate-50 text-sm text-slate-500"
        >
          No revenue activity recorded during this period.
        </div>

        <div v-else class="min-w-0">
          <div
            data-chart-wrapper
            class="chart-wrapper"
            @mouseleave="hideRevenueTooltip"
          >
            <svg
              viewBox="0 0 640 215"
              class="h-auto w-full overflow-visible"
              role="img"
              aria-label="Daily platform revenue line chart for the last seven days"
            >
              <defs>
                <linearGradient
                  id="revenueAreaGradient"
                  x1="0"
                  y1="0"
                  x2="0"
                  y2="1"
                >
                  <stop offset="0%" stop-color="#16A6E0" stop-opacity=".22" />
                  <stop offset="100%" stop-color="#16A6E0" stop-opacity="0" />
                </linearGradient>
              </defs>

              <g stroke="#E8EEF6" stroke-width="1" stroke-dasharray="4 5">
                <line x1="40" y1="30" x2="600" y2="30" />
                <line x1="40" y1="100" x2="600" y2="100" />
                <line x1="40" y1="170" x2="600" y2="170" />
              </g>

              <path :d="revenueAreaPath" fill="url(#revenueAreaGradient)" />

              <path
                :d="revenuePath"
                fill="none"
                stroke="#2457B8"
                stroke-width="3.5"
                stroke-linecap="round"
                stroke-linejoin="round"
              />

              <g v-for="point in revenuePoints" :key="point.date">
                <circle
                  :cx="point.x"
                  :cy="point.y"
                  r="13"
                  fill="#16A6E0"
                  opacity="0"
                  class="chart-point"
                  tabindex="0"
                  role="img"
                  :aria-label="`${formatDate(point.date)}: ${formatMoney(point.total)}`"
                  @mouseenter="
                    showRevenueTooltip(
                      $event,
                      formatDate(point.date),
                      formatMoney(point.total),
                      'Daily revenue',
                    )
                  "
                  @mousemove="
                    showRevenueTooltip(
                      $event,
                      formatDate(point.date),
                      formatMoney(point.total),
                      'Daily revenue',
                    )
                  "
                  @mouseleave="hideRevenueTooltip"
                  @focus="
                    showRevenueTooltip(
                      $event,
                      formatDate(point.date),
                      formatMoney(point.total),
                      'Daily revenue',
                    )
                  "
                  @blur="hideRevenueTooltip"
                />
              </g>

              <g v-for="point in revenuePoints" :key="`label-${point.date}`">
                <text
                  :x="point.x"
                  y="198"
                  text-anchor="middle"
                  class="fill-slate-500"
                  font-size="12"
                  font-weight="500"
                >
                  {{ formatDate(point.date).split(",")[0] }}
                </text>
              </g>
            </svg>

            <!-- Revenue tooltip -->
            <Transition name="tooltip">
              <div
                v-if="activeRevenueTooltip"
                class="chart-tooltip"
                :style="{
                  left: `${activeRevenueTooltip.x}px`,
                  top: `${activeRevenueTooltip.y}px`,
                }"
              >
                <p class="tooltip-title">
                  {{ activeRevenueTooltip.title }}
                </p>

                <p class="tooltip-value">
                  {{ activeRevenueTooltip.value }}
                </p>

                <p class="tooltip-detail">
                  {{ activeRevenueTooltip.detail }}
                </p>
              </div>
            </Transition>
          </div>

          <div class="chart-total">
            <div>
              <p class="text-xs font-medium text-slate-500">Total revenue</p>
              <p class="mt-1 text-xl font-bold text-[#172B67]">
                {{ formatMoney(activity.total_revenue) }}
              </p>
            </div>

            <div class="chart-total-icon text-[#16A6E0]">
              <svg viewBox="0 0 24 24" fill="none" class="size-5">
                <path
                  d="M12 3v18m5-14H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
            </div>
          </div>
        </div>

        <details class="data-details">
          <summary>View revenue data</summary>

          <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr>
                  <th>Date</th>
                  <th class="text-right">Revenue</th>
                </tr>
              </thead>

              <tbody>
                <tr v-for="item in activity.daily_revenue" :key="item.date">
                  <td>{{ formatDate(item.date) }}</td>
                  <td class="text-right font-semibold tabular-nums">
                    {{ formatMoney(item.total) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </details>
      </CardContent>
    </Card>

    <!-- AI TOOL USAGE -->
    <Card class="chart-card min-w-0 xl:col-span-2">
      <CardHeader class="space-y-2 pb-3">
        <div class="flex items-start justify-between gap-3">
          <div class="space-y-1.5">
            <CardTitle class="text-xl font-bold tracking-tight text-[#172B67]">
              AI Tool Usage
            </CardTitle>

            <CardDescription class="text-sm leading-relaxed text-slate-500">
              Distribution of AI tools used across businesses
            </CardDescription>
          </div>

          <div class="chart-icon bg-blue-50 text-[#2457B8]">
            <svg viewBox="0 0 24 24" fill="none" class="size-5">
              <path
                d="M12 3l1.9 5.8L20 11l-6.1 2.2L12 19l-2-5.8L4 11l6-2.2L12 3z"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linejoin="round"
              />
              <path
                d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8L19 16z"
                fill="currentColor"
              />
            </svg>
          </div>
        </div>

        <div class="flex items-center gap-2 pt-1">
          <span class="size-2 rounded-full bg-[#2457B8]" />
          <span class="text-xs font-medium text-slate-500"> Last 7 days </span>
        </div>
      </CardHeader>

      <CardContent>
        <div
          v-if="aiUsage.total_requests === 0"
          class="flex min-h-36 items-center justify-center rounded-xl bg-slate-50 text-sm text-slate-500"
        >
          No AI requests recorded during this period.
        </div>

        <div v-else class="grid gap-8 lg:grid-cols-[1.3fr_0.7fr]">
          <!-- Tool distribution -->
          <div class="space-y-6">
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-base font-semibold text-[#172B67]">
                  Tool distribution
                </p>
                <p class="mt-1 text-sm text-slate-500">Usage by AI feature</p>
              </div>

              <span
                class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#2457B8]"
              >
                {{ toolBars.length }} tools
              </span>
            </div>

            <div
              v-for="tool in toolBars"
              :key="tool.tool"
              class="group space-y-2"
            >
              <div class="flex items-center justify-between gap-3">
                <span class="text-sm font-semibold text-slate-700">
                  {{ tool.label }}
                </span>

                <div class="flex shrink-0 items-center gap-2">
                  <span class="text-sm font-bold tabular-nums text-[#172B67]">
                    {{ formatNumber(tool.total) }}
                  </span>

                  <span
                    class="min-w-12 text-right text-xs font-medium tabular-nums text-slate-400"
                  >
                    {{ formatPercentage(tool.percentage) }}
                  </span>
                </div>
              </div>

              <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                <div
                  class="ai-progress h-full rounded-full"
                  :style="{ width: tool.width }"
                />
              </div>
            </div>
          </div>

          <!-- AI activity summary -->
          <div
            class="rounded-2xl border border-[#DCE9FA] bg-linear-to-br from-[#F8FBFF] to-[#F0F7FF] p-5 sm:p-6"
          >
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-base font-bold text-[#172B67]">
                  AI activity summary
                </p>
                <p class="mt-1 text-sm text-slate-500">Platform performance</p>
              </div>

              <div class="chart-icon bg-white text-[#2457B8] shadow-sm">
                <svg viewBox="0 0 24 24" fill="none" class="size-5">
                  <path
                    d="M4 19V5m0 14h16M8 15l3-4 3 2 5-7"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  />
                </svg>
              </div>
            </div>

            <div class="mt-6">
              <p
                class="text-xs font-semibold uppercase tracking-wider text-slate-500"
              >
                Total AI requests
              </p>

              <p class="mt-1 text-3xl font-bold tracking-tight text-[#172B67]">
                {{ formatNumber(aiUsage.total_requests) }}
              </p>
            </div>

            <div class="my-5 h-px bg-[#DCE9FA]" />

            <div class="space-y-4">
              <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                  <span class="size-2.5 rounded-full bg-emerald-500" />
                  <span class="text-sm font-medium text-slate-600">
                    Successful requests
                  </span>
                </div>

                <span class="text-sm font-bold tabular-nums text-emerald-700">
                  {{ formatNumber(aiUsage.successful_requests) }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                  <span class="size-2.5 rounded-full bg-rose-500" />
                  <span class="text-sm font-medium text-slate-600">
                    Failed requests
                  </span>
                </div>

                <span class="text-sm font-bold tabular-nums text-rose-700">
                  {{ formatNumber(aiUsage.failed_requests) }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                  <span class="size-2.5 rounded-full bg-[#2457B8]" />
                  <span class="text-sm font-medium text-slate-600">
                    Active businesses
                  </span>
                </div>

                <span class="text-sm font-bold tabular-nums text-[#172B67]">
                  {{ formatNumber(aiUsage.active_businesses) }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                  <span class="size-2.5 rounded-full bg-[#16A6E0]" />
                  <span class="text-sm font-medium text-slate-600">
                    Recommendations generated
                  </span>
                </div>

                <span class="text-sm font-bold tabular-nums text-[#172B67]">
                  {{ formatNumber(aiUsage.recommendations_generated) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  </div>
</template>

<style scoped>
.chart-card {
  border: 1px solid #e1eaf5;
  border-radius: 18px;
  background: rgba(255, 255, 255, 0.96);
  box-shadow: 0 3px 12px rgba(23, 43, 103, 0.035);
  transition:
    border-color 180ms ease,
    box-shadow 180ms ease,
    transform 180ms ease;
}

.chart-card:hover {
  border-color: #cfdef1;
  box-shadow: 0 9px 28px rgba(23, 43, 103, 0.065);
}

.chart-icon {
  display: flex;
  width: 42px;
  height: 42px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 13px;
}

.chart-wrapper {
  position: relative;
  width: 100%;
  min-width: 0;
}

.chart-bar {
  transform-box: fill-box;
  transform-origin: center bottom;
  transition:
    opacity 160ms ease,
    filter 160ms ease,
    transform 160ms ease;
}

.chart-bar:hover,
.chart-bar:focus {
  filter: brightness(1.13) drop-shadow(0 3px 5px rgba(36, 87, 184, 0.22));
  outline: none;
}

.chart-point {
  transition: filter 160ms ease;
  cursor: pointer;
}

.chart-point:hover,
.chart-point:focus {
  filter: drop-shadow(0 2px 5px rgba(22, 166, 224, 0.4));
  outline: none;
}

/* Compact Apple-inspired glass tooltip */
.chart-tooltip {
  position: absolute;
  z-index: 20;
  width: max-content;
  min-width: 138px;
  max-width: 190px;
  padding: 9px 12px;
  border: 1px solid rgba(255, 255, 255, 0.78);
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.76);
  box-shadow:
    0 8px 24px rgba(23, 43, 103, 0.11),
    0 2px 6px rgba(23, 43, 103, 0.045),
    inset 0 1px 0 rgba(255, 255, 255, 0.9);
  pointer-events: none;
  transform: translate(-50%, -100%);
  backdrop-filter: blur(20px) saturate(180%);
  -webkit-backdrop-filter: blur(20px) saturate(180%);
}

.tooltip-title {
  color: #64748b;
  font-size: 10px;
  font-weight: 600;
  letter-spacing: 0.01em;
}

.tooltip-value {
  margin-top: 3px;
  color: #172b67;
  font-size: 15px;
  font-weight: 750;
  line-height: 1.35;
  letter-spacing: -0.025em;
  overflow-wrap: anywhere;
}

.tooltip-detail {
  margin-top: 3px;
  color: #8492a8;
  font-size: 10px;
  font-weight: 500;
  line-height: 1.4;
}

/* Tooltip entrance */
.tooltip-enter-active,
.tooltip-leave-active {
  transition:
    opacity 140ms ease,
    transform 140ms ease;
}

.tooltip-enter-from,
.tooltip-leave-to {
  opacity: 0;
  transform: translate(-50%, calc(-100% + 4px)) scale(0.97);
}

.chart-total {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 12px;
  padding: 15px 17px;
  border: 1px solid #e3edf9;
  border-radius: 13px;
  background: #f5f9ff;
}

.chart-total-icon {
  display: flex;
  width: 38px;
  height: 38px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 11px;
  background: white;
}

.data-details {
  margin-top: 15px;
  padding: 11px 13px;
  border: 1px solid #e8edf4;
  border-radius: 10px;
  color: #64748b;
  font-size: 13px;
}

.data-details summary {
  cursor: pointer;
  color: #2457b8;
  font-weight: 600;
  transition: color 150ms ease;
}

.data-details summary:hover {
  color: #172b67;
}

.data-details table th {
  padding: 9px 8px;
  border-bottom: 1px solid #e8edf4;
  color: #64748b;
  font-size: 12px;
  font-weight: 600;
}

.data-details table td {
  padding: 10px 8px;
  border-bottom: 1px solid #f0f3f8;
  color: #475569;
}

.ai-progress {
  background: linear-gradient(90deg, #2457b8 0%, #16a6e0 100%);
  box-shadow: 0 1px 4px rgba(36, 87, 184, 0.15);
  transition:
    width 350ms ease,
    filter 180ms ease;
}

.group:hover .ai-progress {
  filter: brightness(1.12);
}

@media (max-width: 640px) {
  .chart-card {
    border-radius: 15px;
  }

  .chart-icon {
    width: 37px;
    height: 37px;
    border-radius: 11px;
  }

  .chart-total {
    padding: 12px 13px;
  }

  .chart-tooltip {
    min-width: 130px;
    max-width: 170px;
    padding: 8px 10px;
  }

  .tooltip-value {
    font-size: 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .chart-card,
  .chart-bar,
  .chart-point,
  .ai-progress,
  .tooltip-enter-active,
  .tooltip-leave-active {
    transition: none;
  }
}
</style>
