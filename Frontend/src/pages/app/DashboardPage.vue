<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import {
  AlertCircle,
  Banknote,
  ChartNoAxesCombined,
  Package,
  PackageX,
  ReceiptText,
  RefreshCw,
  ShoppingCart,
  TrendingUp,
  Wallet,
} from "lucide-vue-next";

import api from "@/services/api";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";

type DashboardPeriod = "today" | "7days" | "30days";

interface DashboardPeriodInfo {
  filter: DashboardPeriod;
  start_date: string;
  end_date: string;
}

interface DashboardSummary {
  total_sales: number | string;
  total_transactions: number;
  gross_profit: number | string;
  total_expenses: number | string;
  estimated_net_profit: number | string;
}

interface DailySale {
  date: string;
  total_transactions: number;
  total_sales: number | string;
}

interface TopProduct {
  product_name: string;
  total_quantity: number;
  total_sales: number | string;
}

interface DashboardInventory {
  total_products: number;
  low_stock: number;
  out_of_stock: number;
}

interface DashboardData {
  period: DashboardPeriodInfo;
  summary: DashboardSummary;
  daily_sales: DailySale[];
  top_products: TopProduct[];
  inventory: DashboardInventory;
}

interface DashboardResponse {
  status: string;
  message: string;
  data: DashboardData;
}

interface SalesTooltip {
  date: string;
  sales: string;
  transactions: string;
  x: number;
  y: number;
}

const selectedPeriod = ref<DashboardPeriod>("7days");
const dashboard = ref<DashboardData | null>(null);
const isLoading = ref(true);
const errorMessage = ref("");

const activeSalesTooltip = ref<SalesTooltip | null>(null);

const periods: { label: string; value: DashboardPeriod }[] = [
  { label: "Today", value: "today" },
  { label: "7 Days", value: "7days" },
  { label: "30 Days", value: "30days" },
];

const currencyFormatter = new Intl.NumberFormat("en-US", {
  style: "currency",
  currency: "IDR",
  maximumFractionDigits: 0,
});

function formatCurrency(value: number | string | null | undefined) {
  const amount = Number(value ?? 0);

  return currencyFormatter.format(Number.isFinite(amount) ? amount : 0);
}

function formatNumber(value: number | string | null | undefined) {
  const amount = Number(value ?? 0);

  return new Intl.NumberFormat("en-US").format(
    Number.isFinite(amount) ? amount : 0,
  );
}

function formatDate(
  date: string,
  options?: Intl.DateTimeFormatOptions,
) {
  const parsedDate = new Date(`${date}T00:00:00`);

  if (Number.isNaN(parsedDate.getTime())) {
    return date;
  }

  return new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    ...options,
  }).format(parsedDate);
}

const summaryCards = computed(() => {
  if (!dashboard.value) return [];

  const summary = dashboard.value.summary;

  return [
    {
      label: "Total Sales",
      value: formatCurrency(summary.total_sales),
      description: "Total revenue generated",
      icon: Banknote,
      iconClass: "bg-blue-50 text-blue-600",
      accent: "blue",
    },
    {
      label: "Transactions",
      value: formatNumber(summary.total_transactions),
      description: "Completed transactions",
      icon: ShoppingCart,
      iconClass: "bg-cyan-50 text-cyan-600",
      accent: "cyan",
    },
    {
      label: "Gross Profit",
      value: formatCurrency(summary.gross_profit),
      description: "Profit before expenses",
      icon: TrendingUp,
      iconClass: "bg-emerald-50 text-emerald-600",
      accent: "green",
    },
    {
      label: "Total Expenses",
      value: formatCurrency(summary.total_expenses),
      description: "Business expenses recorded",
      icon: ReceiptText,
      iconClass: "bg-orange-50 text-orange-600",
      accent: "orange",
    },
    {
      label: "Estimated Net Profit",
      value: formatCurrency(summary.estimated_net_profit),
      description: "Gross profit minus expenses",
      icon: Wallet,
      iconClass: "bg-indigo-50 text-indigo-600",
      accent: "indigo",
    },
  ];
});

const dailySalesChart = computed(() => {
  if (!dashboard.value) return [];

  const { start_date, end_date } = dashboard.value.period;

  const salesMap = new Map(
    dashboard.value.daily_sales.map((sale) => [
      sale.date,
      {
        total: Number(sale.total_sales),
        transactions: sale.total_transactions,
      },
    ]),
  );

  const dates: {
    date: string;
    total: number;
    transactions: number;
  }[] = [];

  const current = new Date(`${start_date}T00:00:00`);
  const end = new Date(`${end_date}T00:00:00`);

  while (current <= end) {
    const date = [
      current.getFullYear(),
      String(current.getMonth() + 1).padStart(2, "0"),
      String(current.getDate()).padStart(2, "0"),
    ].join("-");

    const sale = salesMap.get(date);

    dates.push({
      date,
      total: sale?.total ?? 0,
      transactions: sale?.transactions ?? 0,
    });

    current.setDate(current.getDate() + 1);
  }

  return dates;
});

const maxDailySales = computed(() => {
  return Math.max(
    ...dailySalesChart.value.map((item) => item.total),
    0,
  );
});

const totalChartSales = computed(() => {
  return dailySalesChart.value.reduce(
    (total, item) => total + item.total,
    0,
  );
});

const inventoryItems = computed(() => {
  if (!dashboard.value) return [];

  const inventory = dashboard.value.inventory;

  return [
    {
      label: "Total Products",
      value: inventory.total_products,
      description: "Products registered",
      icon: Package,
      color: "text-blue-600",
      background: "bg-blue-50",
    },
    {
      label: "Low Stock",
      value: inventory.low_stock,
      description: "Need restocking",
      icon: AlertCircle,
      color: "text-orange-600",
      background: "bg-orange-50",
    },
    {
      label: "Out of Stock",
      value: inventory.out_of_stock,
      description: "Currently unavailable",
      icon: PackageX,
      color: "text-red-600",
      background: "bg-red-50",
    },
  ];
});

function getBarHeight(value: number) {
  if (maxDailySales.value === 0) return "4%";

  return `${Math.max((value / maxDailySales.value) * 100, 3)}%`;
}

function showSalesTooltip(event: MouseEvent | FocusEvent, item: {
  date: string;
  total: number;
  transactions: number;
}) {
  const target = event.currentTarget as HTMLElement;
  const wrapper = target.closest("[data-sales-chart]") as HTMLElement | null;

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

  const tooltipWidth = 190;

  activeSalesTooltip.value = {
    date: formatDate(item.date, {
      month: "short",
      day: "numeric",
      year: "numeric",
    }),
    sales: formatCurrency(item.total),
    transactions: formatNumber(item.transactions),
    x: Math.max(
      tooltipWidth / 2 + 8,
      Math.min(
        pointerX,
        wrapperRect.width - tooltipWidth / 2 - 8,
      ),
    ),
    y: Math.max(65, pointerY - 10),
  };
}

function hideSalesTooltip() {
  activeSalesTooltip.value = null;
}

async function fetchDashboard() {
  isLoading.value = true;
  errorMessage.value = "";
  activeSalesTooltip.value = null;

  try {
    const response = await api.get<DashboardResponse>("/dashboard", {
      params: {
        period: selectedPeriod.value,
      },
    });

    dashboard.value = response.data.data;
  } catch (error) {
    dashboard.value = null;

    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return;
    }

    errorMessage.value =
      "Unable to load dashboard data. Please try again.";
  } finally {
    isLoading.value = false;
  }
}

async function changePeriod(period: DashboardPeriod) {
  if (selectedPeriod.value === period) return;

  selectedPeriod.value = period;

  await fetchDashboard();
}

onMounted(() => {
  fetchDashboard();
});
</script>

<template>
  <div class="dashboard-page space-y-7">

    <!-- PAGE HEADER -->
    <section class="dashboard-header">
      <div class="min-w-0">
        <div class="flex items-center gap-2">
          <span class="header-indicator" />
          <span class="text-[11px] font-bold uppercase tracking-[0.16em] text-[#2457B8]">
            Business Analytics
          </span>
        </div>

        <h2 class="mt-2 text-2xl font-bold tracking-tight text-[#172B67]">
          Business Overview
        </h2>

        <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-slate-500">
          Monitor your business performance and stay on top of your operations.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="period-switcher">
          <Button
            v-for="period in periods"
            :key="period.value"
            size="sm"
            :variant="selectedPeriod === period.value ? 'default' : 'ghost'"
            :disabled="isLoading"
            class="period-button"
            :class="{ 'period-button-active': selectedPeriod === period.value }"
            @click="changePeriod(period.value)"
          >
            {{ period.label }}
          </Button>
        </div>

        <Button
          variant="outline"
          size="icon"
          class="refresh-button"
          :disabled="isLoading"
          aria-label="Refresh dashboard"
          @click="fetchDashboard"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
        </Button>
      </div>
    </section>

    <!-- ERROR STATE -->
    <Alert
      v-if="errorMessage"
      variant="destructive"
      class="dashboard-alert border-red-200 bg-red-50"
    >
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to Load Dashboard</AlertTitle>
      <AlertDescription
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <span>{{ errorMessage }}</span>

        <Button
          size="sm"
          variant="outline"
          class="w-fit border-red-200 bg-white"
          @click="fetchDashboard"
        >
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- LOADING STATE -->
    <section
      v-if="isLoading"
      class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
    >
      <Card
        v-for="item in 5"
        :key="item"
        class="dashboard-card"
      >
        <CardContent class="space-y-4 p-5">
          <div class="h-3.5 w-24 animate-pulse rounded bg-slate-100" />
          <div class="h-8 w-32 animate-pulse rounded bg-slate-100" />
          <div class="h-3 w-36 animate-pulse rounded bg-slate-100" />
        </CardContent>
      </Card>
    </section>

    <!-- DASHBOARD CONTENT -->
    <template v-else-if="dashboard">

      <!-- SUMMARY CARDS -->
      <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <Card
          v-for="item in summaryCards"
          :key="item.label"
          class="dashboard-card summary-card"
        >
          <CardContent class="p-5">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-[13px] font-medium text-slate-500">
                  {{ item.label }}
                </p>

                <p class="summary-value mt-3 text-xl font-bold tracking-tight text-[#172B67]">
                  {{ item.value }}
                </p>
              </div>

              <div
                class="summary-icon"
                :class="item.iconClass"
              >
                <component :is="item.icon" class="size-[19px]" />
              </div>
            </div>

            <div class="mt-4 flex items-center gap-2">
              <span class="size-1.5 rounded-full bg-slate-300" />
              <p class="text-[11px] text-slate-400">
                {{ item.description }}
              </p>
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- ANALYTICS -->
      <section class="grid min-w-0 gap-5 xl:grid-cols-3">

        <!-- SALES PERFORMANCE -->
        <Card class="dashboard-card analytics-card min-w-0 xl:col-span-2">
          <CardHeader class="space-y-4 pb-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <div class="flex items-center gap-2">
                  <div class="section-icon bg-blue-50 text-[#2457B8]">
                    <ChartNoAxesCombined class="size-[18px]" />
                  </div>

                  <CardTitle class="text-base font-bold text-[#172B67]">
                    Sales Performance
                  </CardTitle>
                </div>

                <p class="mt-2 text-xs leading-relaxed text-slate-500">
                  Daily revenue during the selected period.
                </p>
              </div>

              <Badge
                variant="secondary"
                class="period-badge"
              >
                {{ periods.find((item) => item.value === selectedPeriod)?.label }}
              </Badge>
            </div>

            <div class="analytics-summary">
              <div>
                <p class="text-[11px] font-medium text-slate-500">
                  Total sales in this period
                </p>
                <p class="mt-1 text-xl font-bold tracking-tight text-[#172B67]">
                  {{ formatCurrency(totalChartSales) }}
                </p>
              </div>

              <div class="analytics-summary-icon">
                <TrendingUp class="size-[18px]" />
              </div>
            </div>
          </CardHeader>

          <CardContent class="pt-3">
            <div
              v-if="maxDailySales === 0"
              class="flex h-55 items-center justify-center rounded-xl bg-slate-50/80"
            >
              <div class="text-center">
                <div class="empty-chart-icon">
                  <ChartNoAxesCombined class="size-6" />
                </div>

                <p class="mt-3 text-sm font-semibold text-slate-600">
                  No sales data available
                </p>

                <p class="mt-1 text-xs text-slate-400">
                  Sales activity will appear here.
                </p>
              </div>
            </div>

            <div v-else class="sales-chart-scroll">
              <div
                data-sales-chart
                class="sales-chart-wrapper"
                :class="{
                  'sales-chart-wide': selectedPeriod === '30days',
                }"
                @mouseleave="hideSalesTooltip"
              >
                <!-- Chart grid -->
                <div class="sales-chart-grid">
                  <div class="chart-grid-line chart-grid-top" />
                  <div class="chart-grid-line chart-grid-middle" />
                  <div class="chart-grid-line chart-grid-bottom" />
                </div>

                <!-- Bars -->
                <div class="sales-bars">
                  <div
                    v-for="item in dailySalesChart"
                    :key="item.date"
                    class="sales-bar-column"
                  >
                    <div class="sales-bar-area">
                      <div
                        class="sales-bar"
                        :class="{
                          'sales-bar-active': activeSalesTooltip?.date === formatDate(item.date, {
                            month: 'short',
                            day: 'numeric',
                            year: 'numeric',
                          }),
                        }"
                        :style="{ height: getBarHeight(item.total) }"
                        tabindex="0"
                        role="img"
                        :aria-label="`${formatDate(item.date)}: ${formatCurrency(item.total)}, ${formatNumber(item.transactions)} transactions`"
                        @mouseenter="showSalesTooltip($event, item)"
                        @mousemove="showSalesTooltip($event, item)"
                        @mouseleave="hideSalesTooltip"
                        @focus="showSalesTooltip($event, item)"
                        @blur="hideSalesTooltip"
                      />
                    </div>

                    <span class="sales-date-label">
                      {{
                        selectedPeriod === "30days"
                          ? new Date(`${item.date}T00:00:00`).getDate()
                          : formatDate(item.date, {
                              month: undefined,
                              day: "numeric",
                            })
                      }}
                    </span>
                  </div>
                </div>

                <!-- Glass tooltip -->
                <Transition name="sales-tooltip">
                  <div
                    v-if="activeSalesTooltip"
                    class="sales-tooltip"
                    :style="{
                      left: `${activeSalesTooltip.x}px`,
                      top: `${activeSalesTooltip.y}px`,
                    }"
                  >
                    <p class="sales-tooltip-date">
                      {{ activeSalesTooltip.date }}
                    </p>

                    <p class="sales-tooltip-value">
                      {{ activeSalesTooltip.sales }}
                    </p>

                    <div class="sales-tooltip-divider" />

                    <div class="flex items-center justify-between gap-4">
                      <span class="sales-tooltip-label">
                        Transactions
                      </span>

                      <span class="sales-tooltip-count">
                        {{ activeSalesTooltip.transactions }}
                      </span>
                    </div>
                  </div>
                </Transition>
              </div>
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
              <div class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-[#2457B8]" />
                <span class="text-[11px] font-medium text-slate-500">
                  Daily sales
                </span>
              </div>

              <span class="text-[11px] text-slate-400">
                {{ dailySalesChart.length }} days displayed
              </span>
            </div>
          </CardContent>
        </Card>

        <!-- TOP PRODUCTS -->
        <Card class="dashboard-card min-w-0">
          <CardHeader class="space-y-2">
            <div class="flex items-center gap-2">
              <div class="section-icon bg-cyan-50 text-[#16A6E0]">
                <Package class="size-[18px]" />
              </div>

              <CardTitle class="text-base font-bold text-[#172B67]">
                Top Products
              </CardTitle>
            </div>

            <p class="text-xs text-slate-500">
              Best-selling products by quantity.
            </p>
          </CardHeader>

          <CardContent>
            <div
              v-if="dashboard.top_products.length === 0"
              class="flex h-45 flex-col items-center justify-center text-center"
            >
              <div class="empty-chart-icon">
                <Package class="size-6" />
              </div>

              <p class="mt-3 text-sm font-semibold text-slate-600">
                No products sold yet
              </p>

              <p class="mt-1 text-xs text-slate-400">
                Your best-selling products will appear here.
              </p>
            </div>

            <div v-else class="space-y-1">
              <div
                v-for="(product, index) in dashboard.top_products"
                :key="`${product.product_name}-${index}`"
                class="product-row"
              >
                <div class="product-rank">
                  {{ index + 1 }}
                </div>

                <div class="min-w-0 flex-1">
                  <p class="truncate text-[13px] font-semibold text-[#172B67]">
                    {{ product.product_name }}
                  </p>

                  <p class="mt-1 text-[11px] text-slate-400">
                    {{ formatNumber(product.total_quantity) }} units sold
                  </p>
                </div>

                <p class="shrink-0 text-right text-xs font-bold tabular-nums text-slate-600">
                  {{ formatCurrency(product.total_sales) }}
                </p>
              </div>
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- INVENTORY OVERVIEW -->
      <section>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <div class="section-icon bg-indigo-50 text-indigo-600">
                <Package class="size-[18px]" />
              </div>

              <h3 class="text-base font-bold text-[#172B67]">
                Inventory Overview
              </h3>
            </div>

            <p class="mt-2 text-xs text-slate-500">
              Keep track of your product availability.
            </p>
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
          <Card
            v-for="item in inventoryItems"
            :key="item.label"
            class="dashboard-card inventory-card"
          >
            <CardContent class="flex items-center gap-4 p-5">
              <div
                class="inventory-icon"
                :class="item.background"
              >
                <component
                  :is="item.icon"
                  class="size-[21px]"
                  :class="item.color"
                />
              </div>

              <div class="min-w-0">
                <p class="text-2xl font-bold tracking-tight text-[#172B67]">
                  {{ formatNumber(item.value) }}
                </p>

                <p class="mt-0.5 text-[13px] font-semibold text-slate-700">
                  {{ item.label }}
                </p>

                <p class="mt-1 text-[11px] text-slate-400">
                  {{ item.description }}
                </p>
              </div>
            </CardContent>
          </Card>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.dashboard-page {
  min-width: 0;
}

.dashboard-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
}

.header-indicator {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #16a6e0;
  box-shadow: 0 0 0 4px rgba(22, 166, 224, 0.1);
}

.period-switcher {
  display: flex;
  align-items: center;
  gap: 3px;
  padding: 4px;
  border: 1px solid #e6edf6;
  border-radius: 11px;
  background: #f8faff;
}

.period-button {
  height: 32px;
  padding-inline: 12px;
  border-radius: 8px;
  color: #64748b;
  font-size: 12px;
  font-weight: 600;
}

.period-button-active {
  background: #2457b8 !important;
  color: white !important;
  box-shadow: 0 2px 6px rgba(36, 87, 184, 0.2);
}

.refresh-button {
  width: 36px;
  height: 36px;
  border-color: #e2eaf4;
  border-radius: 10px;
  background: white;
  color: #526987;
  transition:
    border-color 160ms ease,
    background 160ms ease,
    color 160ms ease;
}

.refresh-button:hover {
  border-color: #c9d9ee;
  background: #f5f9ff;
  color: #2457b8;
}

.dashboard-card {
  min-width: 0;
  border: 1px solid #e5ebf3;
  border-radius: 15px;
  background: rgba(255, 255, 255, 0.97);
  box-shadow: 0 2px 8px rgba(23, 43, 103, 0.025);
  transition:
    border-color 180ms ease,
    box-shadow 180ms ease,
    transform 180ms ease;
}

.dashboard-card:hover {
  border-color: #d4e1f0;
  box-shadow: 0 7px 20px rgba(23, 43, 103, 0.055);
}

.summary-card {
  position: relative;
  overflow: hidden;
}

.summary-card::before {
  position: absolute;
  top: 0;
  left: 20px;
  width: 34px;
  height: 2px;
  border-radius: 0 0 4px 4px;
  background: #d8e7fa;
  content: "";
  transition: width 180ms ease;
}

.summary-card:hover::before {
  width: 58px;
}

.summary-icon {
  display: flex;
  width: 39px;
  height: 39px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 11px;
}

.summary-value {
  overflow-wrap: anywhere;
  font-variant-numeric: tabular-nums;
}

.analytics-card {
  overflow: visible;
}

.section-icon {
  display: flex;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
}

.period-badge {
  border: 1px solid #e3ecf8;
  background: #f5f9ff;
  color: #2457b8;
  font-size: 10px;
  font-weight: 700;
}

.analytics-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 13px 15px;
  border: 1px solid #e7eef8;
  border-radius: 12px;
  background: linear-gradient(115deg, #f8fbff 0%, #f3f8ff 100%);
}

.analytics-summary-icon {
  display: flex;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border: 1px solid #e6eef8;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.8);
  color: #2457b8;
}

.sales-chart-scroll {
  width: 100%;
  overflow-x: auto;
  overflow-y: hidden;
  padding: 4px 2px 8px;
  scrollbar-width: thin;
  scrollbar-color: #dce5f0 transparent;
}

.sales-chart-scroll::-webkit-scrollbar {
  height: 5px;
}

.sales-chart-scroll::-webkit-scrollbar-thumb {
  border-radius: 10px;
  background: #dce5f0;
}

.sales-chart-wrapper {
  position: relative;
  height: 220px;
  min-width: 0;
  isolation: isolate;
}

.sales-chart-wide {
  min-width: 680px;
}

.sales-chart-grid {
  position: absolute;
  inset: 0 0 26px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  pointer-events: none;
}

.chart-grid-line {
  width: 100%;
  border-top: 1px dashed #e8eef6;
}

.sales-bars {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: stretch;
  gap: 7px;
  padding-inline: 3px;
}

.sales-bar-column {
  position: relative;
  z-index: 1;
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  gap: 9px;
}

.sales-bar-area {
  display: flex;
  width: 100%;
  height: 194px;
  align-items: flex-end;
  justify-content: center;
}

.sales-bar {
  width: min(100%, 31px);
  min-height: 4px;
  border-radius: 6px 6px 2px 2px;
  background: linear-gradient(180deg, #4386dc 0%, #2457b8 100%);
  box-shadow: 0 2px 5px rgba(36, 87, 184, 0.1);
  cursor: pointer;
  outline: none;
  transition:
    height 300ms ease,
    background 180ms ease,
    box-shadow 180ms ease,
    filter 180ms ease;
}

.sales-bar:hover,
.sales-bar:focus-visible,
.sales-bar-active {
  background: linear-gradient(180deg, #36b5e5 0%, #168acb 100%);
  box-shadow:
    0 0 0 3px rgba(22, 166, 224, 0.1),
    0 4px 12px rgba(22, 166, 224, 0.2);
  filter: saturate(1.1);
}

.sales-date-label {
  height: 17px;
  color: #94a3b8;
  font-size: 10px;
  font-weight: 500;
  line-height: 17px;
  white-space: nowrap;
}

/* Compact Apple-inspired glass tooltip */
.sales-tooltip {
  position: absolute;
  z-index: 10;
  width: max-content;
  min-width: 155px;
  max-width: 190px;
  padding: 10px 12px;
  border: 1px solid rgba(255, 255, 255, 0.82);
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.78);
  box-shadow:
    0 9px 26px rgba(23, 43, 103, 0.12),
    0 2px 7px rgba(23, 43, 103, 0.045),
    inset 0 1px 0 rgba(255, 255, 255, 0.9);
  pointer-events: none;
  transform: translate(-50%, -100%);
  backdrop-filter: blur(20px) saturate(180%);
  -webkit-backdrop-filter: blur(20px) saturate(180%);
}

.sales-tooltip-date {
  color: #718096;
  font-size: 10px;
  font-weight: 600;
}

.sales-tooltip-value {
  margin-top: 4px;
  color: #172b67;
  font-size: 15px;
  font-weight: 750;
  line-height: 1.35;
  letter-spacing: -0.025em;
}

.sales-tooltip-divider {
  height: 1px;
  margin-block: 8px;
  background: rgba(148, 163, 184, 0.2);
}

.sales-tooltip-label {
  color: #8794a8;
  font-size: 10px;
  font-weight: 500;
}

.sales-tooltip-count {
  color: #2457b8;
  font-size: 11px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.sales-tooltip-enter-active,
.sales-tooltip-leave-active {
  transition:
    opacity 130ms ease,
    transform 130ms ease;
}

.sales-tooltip-enter-from,
.sales-tooltip-leave-to {
  opacity: 0;
  transform: translate(-50%, calc(-100% + 4px)) scale(0.97);
}

.empty-chart-icon {
  display: flex;
  width: 42px;
  height: 42px;
  align-items: center;
  justify-content: center;
  margin-inline: auto;
  border: 1px solid #e8eef6;
  border-radius: 13px;
  background: white;
  color: #a5b4c8;
}

.product-row {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 12px 9px;
  border-bottom: 1px solid #f0f3f8;
  border-radius: 9px;
  transition: background 160ms ease;
}

.product-row:last-child {
  border-bottom-color: transparent;
}

.product-row:hover {
  background: #f8faff;
}

.product-rank {
  display: flex;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border: 1px solid #e5edf8;
  border-radius: 9px;
  background: #f4f8ff;
  color: #2457b8;
  font-size: 11px;
  font-weight: 750;
}

.inventory-card:hover {
  transform: translateY(-2px);
}

.inventory-icon {
  display: flex;
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 12px;
}

.dashboard-alert {
  border-radius: 12px;
}

@media (max-width: 640px) {
  .dashboard-header {
    align-items: flex-start;
  }

  .dashboard-header > div:last-child {
    width: 100%;
  }

  .period-switcher {
    flex: 1;
  }

  .period-button {
    flex: 1;
    padding-inline: 8px;
  }

  .sales-chart-wrapper {
    height: 205px;
  }

  .sales-bar-area {
    height: 179px;
  }

  .sales-tooltip {
    min-width: 140px;
    max-width: 170px;
    padding: 9px 10px;
  }

  .sales-tooltip-value {
    font-size: 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .dashboard-card,
  .summary-card::before,
  .sales-bar,
  .product-row,
  .inventory-card,
  .sales-tooltip-enter-active,
  .sales-tooltip-leave-active {
    transition: none;
  }
}
</style>
