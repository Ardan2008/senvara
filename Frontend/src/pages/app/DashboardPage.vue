<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import {
  Banknote,
  ChartNoAxesCombined,
  Package,
  ReceiptText,
  ShoppingCart,
  TrendingUp,
  Wallet,
  AlertCircle,
  RefreshCw,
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

const selectedPeriod = ref<DashboardPeriod>("7days");
const dashboard = ref<DashboardData | null>(null);
const isLoading = ref(true);
const errorMessage = ref("");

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

function formatDate(date: string, options?: Intl.DateTimeFormatOptions) {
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
    },
    {
      label: "Transactions",
      value: summary.total_transactions.toLocaleString("en-US"),
      description: "Completed transactions",
      icon: ShoppingCart,
      iconClass: "bg-cyan-50 text-cyan-600",
    },
    {
      label: "Gross Profit",
      value: formatCurrency(summary.gross_profit),
      description: "Profit before expenses",
      icon: TrendingUp,
      iconClass: "bg-green-50 text-green-600",
    },
    {
      label: "Total Expenses",
      value: formatCurrency(summary.total_expenses),
      description: "Business expenses recorded",
      icon: ReceiptText,
      iconClass: "bg-orange-50 text-orange-600",
    },
    {
      label: "Estimated Net Profit",
      value: formatCurrency(summary.estimated_net_profit),
      description: "Gross profit minus expenses",
      icon: Wallet,
      iconClass: "bg-indigo-50 text-indigo-600",
    },
  ];
});

const dailySalesChart = computed(() => {
  if (!dashboard.value) return [];

  const { start_date, end_date } = dashboard.value.period;

  const salesMap = new Map(
    dashboard.value.daily_sales.map((sale) => [
      sale.date,
      Number(sale.total_sales),
    ]),
  );

  const dates: { date: string; total: number }[] = [];

  const current = new Date(`${start_date}T00:00:00`);
  const end = new Date(`${end_date}T00:00:00`);

  while (current <= end) {
    const date = [
      current.getFullYear(),
      String(current.getMonth() + 1).padStart(2, "0"),
      String(current.getDate()).padStart(2, "0"),
    ].join("-");

    dates.push({
      date,
      total: salesMap.get(date) ?? 0,
    });

    current.setDate(current.getDate() + 1);
  }

  return dates;
});

const maxDailySales = computed(() => {
  return Math.max(...dailySalesChart.value.map((item) => item.total), 0);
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
      icon: BoxesIcon,
      color: "text-red-600",
      background: "bg-red-50",
    },
  ];
});

function getBarHeight(value: number) {
  if (maxDailySales.value === 0) return "4%";

  return `${Math.max((value / maxDailySales.value) * 100, 4)}%`;
}

async function fetchDashboard() {
  isLoading.value = true;
  errorMessage.value = "";

  try {
    const response = await api.get<DashboardResponse>("/dashboard", {
      params: {
        period: selectedPeriod.value,
      },
    });

    dashboard.value = response.data.data;
  } catch (error) {
    dashboard.value = null;

    if (axios.isAxiosError(error)) {
      if (error.response?.status === 401) {
        errorMessage.value = "Your session has expired. Please sign in again.";
      } else {
        errorMessage.value =
          error.response?.data?.message ||
          "Unable to load dashboard data. Please try again.";
      }
    } else {
      errorMessage.value = "An unexpected error occurred. Please try again.";
    }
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

<script lang="ts">
import { PackageX } from "lucide-vue-next";

const BoxesIcon = PackageX;
</script>

<template>
  <div class="space-y-6">
    <!-- Page Introduction -->
    <section
      class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
    >
      <div>
        <h2 class="text-xl font-bold tracking-tight text-[#172B67]">
          Business Overview
        </h2>
        <p class="mt-1 text-sm text-muted-foreground">
          Monitor your business performance and stay on top of your operations.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Button
          v-for="period in periods"
          :key="period.value"
          size="sm"
          :variant="selectedPeriod === period.value ? 'default' : 'outline'"
          :disabled="isLoading"
          class="rounded-lg"
          @click="changePeriod(period.value)"
        >
          {{ period.label }}
        </Button>

        <Button
          variant="outline"
          size="icon"
          class="size-9"
          :disabled="isLoading"
          aria-label="Refresh dashboard"
          @click="fetchDashboard"
        >
          <RefreshCw class="size-4" :class="{ 'animate-spin': isLoading }" />
        </Button>
      </div>
    </section>

    <!-- Error State -->
    <Alert
      v-if="errorMessage"
      variant="destructive"
      class="border-red-200 bg-red-50"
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
          class="w-fit border-red-200"
          @click="fetchDashboard"
        >
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading State -->
    <section v-if="isLoading" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
      <Card v-for="item in 5" :key="item" class="border-border shadow-sm">
        <CardContent class="space-y-4 p-5">
          <div class="h-4 w-24 animate-pulse rounded bg-slate-100" />
          <div class="h-8 w-32 animate-pulse rounded bg-slate-100" />
          <div class="h-3 w-36 animate-pulse rounded bg-slate-100" />
        </CardContent>
      </Card>
    </section>

    <!-- Dashboard Content -->
    <template v-else-if="dashboard">
      <!-- Summary Cards -->
      <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <Card
          v-for="item in summaryCards"
          :key="item.label"
          class="border-border bg-white shadow-sm transition-shadow hover:shadow-md"
        >
          <CardContent class="p-5">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-sm font-medium text-muted-foreground">
                  {{ item.label }}
                </p>

                <p
                  class="mt-3 wrap-break-words text-xl font-bold tracking-tight text-[#172B67]"
                >
                  {{ item.value }}
                </p>
              </div>

              <div
                class="flex size-10 shrink-0 items-center justify-center rounded-xl"
                :class="item.iconClass"
              >
                <component :is="item.icon" class="size-5" />
              </div>
            </div>

            <p class="mt-3 text-xs text-muted-foreground">
              {{ item.description }}
            </p>
          </CardContent>
        </Card>
      </section>

      <!-- Sales Chart and Top Products -->
      <section class="grid gap-6 xl:grid-cols-3">
        <!-- Daily Sales -->
        <Card class="border-border bg-white shadow-sm xl:col-span-2">
          <CardHeader class="flex flex-row items-center justify-between gap-3">
            <div>
              <CardTitle class="text-base font-bold text-[#172B67]">
                Sales Performance
              </CardTitle>
              <p class="mt-1 text-xs text-muted-foreground">
                Daily revenue during the selected period.
              </p>
            </div>

            <Badge variant="secondary" class="shrink-0">
              {{ periods.find((item) => item.value === selectedPeriod)?.label }}
            </Badge>
          </CardHeader>

          <CardContent>
            <div
              v-if="maxDailySales === 0"
              class="flex h-55 items-center justify-center rounded-xl bg-slate-50"
            >
              <div class="text-center">
                <ChartNoAxesCombined class="mx-auto size-9 text-slate-300" />
                <p class="mt-3 text-sm font-medium text-slate-500">
                  No sales data available
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                  Sales activity will appear here.
                </p>
              </div>
            </div>

            <div v-else class="overflow-x-auto pb-2">
              <div
                class="flex h-55 min-w-0 items-end gap-2 border-b border-slate-100 px-1 sm:gap-3"
                :class="selectedPeriod === '30days' ? 'min-w-162.5' : ''"
              >
                <div
                  v-for="item in dailySalesChart"
                  :key="item.date"
                  class="group flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
                >
                  <div
                    class="relative flex h-full w-full items-end justify-center"
                  >
                    <div
                      class="w-full max-w-8 rounded-t-md bg-[#2457B8] transition-all duration-300 group-hover:bg-[#16A6E0]"
                      :style="{ height: getBarHeight(item.total) }"
                      :title="`${formatDate(item.date)}: ${formatCurrency(item.total)}`"
                    />
                  </div>

                  <span
                    class="whitespace-nowrap text-[10px] text-muted-foreground"
                  >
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
            </div>
          </CardContent>
        </Card>

        <!-- Top Products -->
        <Card class="border-border bg-white shadow-sm">
          <CardHeader>
            <CardTitle class="text-base font-bold text-[#172B67]">
              Top Products
            </CardTitle>
            <p class="text-xs text-muted-foreground">
              Best-selling products by quantity.
            </p>
          </CardHeader>

          <CardContent>
            <div
              v-if="dashboard.top_products.length === 0"
              class="flex h-45 flex-col items-center justify-center text-center"
            >
              <Package class="size-9 text-slate-300" />
              <p class="mt-3 text-sm font-medium text-slate-500">
                No products sold yet
              </p>
            </div>

            <div v-else class="space-y-4">
              <div
                v-for="(product, index) in dashboard.top_products"
                :key="`${product.product_name}-${index}`"
                class="flex items-center gap-3"
              >
                <div
                  class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#F0F8FF] text-xs font-bold text-[#2457B8]"
                >
                  {{ index + 1 }}
                </div>

                <div class="min-w-0 flex-1">
                  <p class="truncate text-sm font-semibold text-[#172B67]">
                    {{ product.product_name }}
                  </p>
                  <p class="mt-1 text-xs text-muted-foreground">
                    {{ product.total_quantity.toLocaleString("en-US") }} units
                    sold
                  </p>
                </div>

                <p class="shrink-0 text-xs font-semibold text-slate-600">
                  {{ formatCurrency(product.total_sales) }}
                </p>
              </div>
            </div>
          </CardContent>
        </Card>
      </section>

      <!-- Inventory Overview -->
      <section>
        <div class="mb-4">
          <h3 class="text-base font-bold text-[#172B67]">Inventory Overview</h3>
          <p class="mt-1 text-xs text-muted-foreground">
            Keep track of your product availability.
          </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
          <Card
            v-for="item in inventoryItems"
            :key="item.label"
            class="border-border bg-white shadow-sm"
          >
            <CardContent class="flex items-center gap-4 p-5">
              <div
                class="flex size-12 shrink-0 items-center justify-center rounded-xl"
                :class="item.background"
              >
                <component :is="item.icon" class="size-6" :class="item.color" />
              </div>

              <div class="min-w-0">
                <p class="text-2xl font-bold text-[#172B67]">
                  {{ item.value.toLocaleString("en-US") }}
                </p>
                <p class="text-sm font-semibold text-slate-700">
                  {{ item.label }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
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
