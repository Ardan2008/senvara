<script setup lang="ts">
import { ref, watch } from "vue";
import axios from "axios";
import { LoaderCircle, Package, RefreshCw } from "lucide-vue-next";

import { getProduct } from "@/services/products";
import type { Product } from "@/types/product";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

const props = defineProps<{
  open: boolean;
  productId: number | null;
}>();

const emit = defineEmits<{
  "update:open": [value: boolean];
}>();

const product = ref<Product | null>(null);
const isLoading = ref(false);
const errorMessage = ref("");

let requestVersion = 0;

function formatCurrency(value: string): string {
  const amount = Number(value);

  if (!Number.isFinite(amount)) {
    return "Unavailable";
  }

  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
  }).format(amount);
}

function formatDate(value: string): string {
  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return "Unavailable";
  }

  return new Intl.DateTimeFormat("en-US", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(date);
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) {
      return "";
    }

    if (error.response?.status === 404) {
      return "This product could not be found. It may have been removed.";
    }

    return "Unable to load product details. Please try again.";
  }

  return "An unexpected error occurred. Please try again.";
}

async function loadProduct(): Promise<void> {
  const productId = props.productId;
  const currentRequest = ++requestVersion;

  if (!productId) {
    product.value = null;
    errorMessage.value = "No product was selected.";
    isLoading.value = false;
    return;
  }

  isLoading.value = true;
  errorMessage.value = "";
  product.value = null;

  try {
    const result = await getProduct(productId);

    if (currentRequest !== requestVersion) {
      return;
    }

    product.value = result;
  } catch (error) {
    if (currentRequest !== requestVersion) {
      return;
    }

    errorMessage.value = getErrorMessage(error);
  } finally {
    if (currentRequest === requestVersion) {
      isLoading.value = false;
    }
  }
}

watch(
  () => [props.open, props.productId] as const,
  ([open]) => {
    if (open) {
      loadProduct();
      return;
    }

    requestVersion++;
    product.value = null;
    errorMessage.value = "";
    isLoading.value = false;
  },
);
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent
      class="flex max-h-[92vh] flex-col gap-0 overflow-hidden border border-slate-200/80 bg-white p-0 shadow-2xl shadow-slate-900/10 sm:max-w-150"
    >
      <!-- Fixed Header -->
      <DialogHeader
        class="shrink-0 border-b border-slate-100 bg-linear-to-br from-slate-50 via-white to-blue-50/50 px-6 py-5"
      >
        <div class="flex items-center gap-3">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#172B67] text-white shadow-lg shadow-blue-900/15"
          >
            <Package class="size-5" />
          </div>

          <div class="min-w-0">
            <DialogTitle
              class="text-xl font-semibold tracking-tight text-[#172B67]"
            >
              Product Details
            </DialogTitle>

            <DialogDescription class="mt-1 text-sm text-slate-500">
              Complete product and inventory overview.
            </DialogDescription>
          </div>
        </div>
      </DialogHeader>

      <!-- Scrollable Content -->
      <div
        class="min-h-0 flex-1 overflow-y-auto overscroll-contain"
      >
        <!-- Loading -->
        <div
          v-if="isLoading"
          class="flex min-h-64 flex-col items-center justify-center gap-3 text-sm text-slate-500"
        >
          <div
            class="flex size-12 items-center justify-center rounded-2xl bg-blue-50"
          >
            <LoaderCircle
              class="size-6 animate-spin text-[#2457B8] motion-reduce:animate-none"
            />
          </div>

          <span>Loading product details...</span>
        </div>

        <!-- Error -->
        <div v-else-if="errorMessage" class="px-6 py-6">
          <div
            class="rounded-xl border border-red-200 bg-red-50/80 p-4"
          >
            <p class="text-sm leading-relaxed text-red-700">
              {{ errorMessage }}
            </p>

            <Button
              size="sm"
              variant="outline"
              class="mt-4 h-9 gap-2 rounded-lg border-red-200 bg-white text-red-700 hover:bg-red-50"
              :disabled="isLoading"
              @click="loadProduct"
            >
              <RefreshCw class="size-4" />
              Try Again
            </Button>
          </div>
        </div>

        <!-- Product Information -->
        <div v-else-if="product" class="space-y-6 px-6 py-5">
          <!-- Identity -->
          <section class="flex items-start gap-4">
            <div
              class="flex size-16 shrink-0 items-center justify-center rounded-2xl border border-blue-100 bg-linear-to-br from-blue-50 to-indigo-50 text-[#2457B8]"
            >
              <Package class="size-8" />
            </div>

            <div class="min-w-0 flex-1 pt-0.5">
              <h3
                class="break-words text-lg font-semibold tracking-tight text-[#172B67]"
              >
                {{ product.name }}
              </h3>

              <p class="mt-1 text-sm text-slate-500">
                SKU:
                <span class="font-medium text-slate-700">
                  {{ product.sku }}
                </span>
              </p>

              <div class="mt-3 flex flex-wrap items-center gap-2">
                <Badge
                  :variant="product.is_active ? 'default' : 'secondary'"
                  :class="
                    product.is_active
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50'
                      : 'border-slate-200 bg-slate-100 text-slate-600 hover:bg-slate-100'
                  "
                >
                  <span
                    class="mr-1.5 size-1.5 rounded-full"
                    :class="
                      product.is_active ? 'bg-emerald-500' : 'bg-slate-400'
                    "
                  />
                  {{ product.is_active ? "Active" : "Inactive" }}
                </Badge>

                <Badge
                  variant="outline"
                  class="border-slate-200 bg-white font-medium text-slate-600"
                >
                  {{ product.category?.name || "Uncategorized" }}
                </Badge>
              </div>
            </div>
          </section>

          <!-- Description -->
          <section class="space-y-2.5">
            <h4
              class="text-xs font-semibold uppercase tracking-wider text-slate-400"
            >
              Description
            </h4>

            <div
              class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4"
            >
              <p
                class="whitespace-pre-wrap text-sm leading-relaxed text-slate-600"
              >
                {{ product.description || "No description provided." }}
              </p>
            </div>
          </section>

          <!-- Pricing -->
          <section class="space-y-3">
            <div class="flex items-center justify-between">
              <h4 class="text-sm font-semibold text-[#172B67]">
                Pricing Information
              </h4>

              <span
                class="text-[11px] font-medium uppercase tracking-wider text-slate-400"
              >
                IDR
              </span>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <Card
                class="rounded-xl border-slate-200/80 bg-white shadow-none transition-all hover:border-slate-300 hover:shadow-sm"
              >
                <CardContent class="p-4">
                  <p class="text-xs font-medium text-slate-500">
                    Cost Price
                  </p>

                  <p
                    class="mt-2 break-words text-base font-semibold tracking-tight text-slate-700"
                  >
                    {{ formatCurrency(product.cost_price) }}
                  </p>
                </CardContent>
              </Card>

              <Card
                class="rounded-xl border-blue-100 bg-blue-50/40 shadow-none transition-all hover:border-blue-200 hover:shadow-sm"
              >
                <CardContent class="p-4">
                  <p class="text-xs font-medium text-[#2457B8]">
                    Selling Price
                  </p>

                  <p
                    class="mt-2 break-words text-base font-semibold tracking-tight text-[#172B67]"
                  >
                    {{ formatCurrency(product.selling_price) }}
                  </p>
                </CardContent>
              </Card>
            </div>
          </section>

          <!-- Inventory -->
          <section class="space-y-3">
            <h4 class="text-sm font-semibold text-[#172B67]">
              Inventory Information
            </h4>

            <div class="grid grid-cols-2 gap-3">
              <Card
                class="rounded-xl border-slate-200/80 bg-white shadow-none"
              >
                <CardContent class="p-4">
                  <p class="text-xs font-medium text-slate-500">
                    Available Stock
                  </p>

                  <div class="mt-2 flex items-baseline gap-1.5">
                    <span
                      class="text-2xl font-semibold tracking-tight text-[#172B67]"
                    >
                      {{ product.stock.toLocaleString("en-US") }}
                    </span>

                    <span class="text-xs text-slate-500">
                      {{ product.unit }}
                    </span>
                  </div>
                </CardContent>
              </Card>

              <Card
                class="rounded-xl border-slate-200/80 bg-white shadow-none"
              >
                <CardContent class="p-4">
                  <p class="text-xs font-medium text-slate-500">
                    Minimum Stock
                  </p>

                  <div class="mt-2 flex items-baseline gap-1.5">
                    <span
                      class="text-2xl font-semibold tracking-tight text-slate-700"
                    >
                      {{ product.minimum_stock.toLocaleString("en-US") }}
                    </span>

                    <span class="text-xs text-slate-500">
                      {{ product.unit }}
                    </span>
                  </div>
                </CardContent>
              </Card>
            </div>
          </section>

          <!-- Metadata -->
          <section class="space-y-3 border-t border-slate-100 pt-4">
            <h4
              class="text-xs font-semibold uppercase tracking-wider text-slate-400"
            >
              Record Information
            </h4>

            <div class="grid gap-3 sm:grid-cols-3">
              <div class="rounded-lg bg-slate-50 px-3 py-2.5">
                <p class="text-[11px] text-slate-400">Product ID</p>
                <p class="mt-1 text-xs font-semibold text-slate-700">
                  {{ product.id }}
                </p>
              </div>

              <div class="rounded-lg bg-slate-50 px-3 py-2.5">
                <p class="text-[11px] text-slate-400">Created</p>
                <p class="mt-1 text-xs font-semibold text-slate-700">
                  {{ formatDate(product.created_at) }}
                </p>
              </div>

              <div class="rounded-lg bg-slate-50 px-3 py-2.5">
                <p class="text-[11px] text-slate-400">Last Updated</p>
                <p class="mt-1 text-xs font-semibold text-slate-700">
                  {{ formatDate(product.updated_at) }}
                </p>
              </div>
            </div>
          </section>
        </div>
      </div>

      <!-- Fixed Footer -->
      <DialogFooter
        class="shrink-0 border-t border-slate-100 bg-white px-6 py-4"
      >
        <Button
          variant="outline"
          class="h-10 rounded-xl border-slate-200 px-5"
          @click="emit('update:open', false)"
        >
          Close
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
