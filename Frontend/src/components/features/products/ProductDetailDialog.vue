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
  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
  }).format(Number(value));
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
      return "Your session has expired. Please sign in again.";
    }

    if (error.response?.status === 404) {
      return "This product could not be found. It may have been removed.";
    }

    return (
      error.response?.data?.message ||
      "Unable to load product details. Please try again."
    );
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
    <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-150">
      <DialogHeader>
        <DialogTitle class="text-xl text-[#172B67]">
          Product Details
        </DialogTitle>

        <DialogDescription>
          View complete product and inventory information.
        </DialogDescription>
      </DialogHeader>

      <!-- Loading State -->
      <div
        v-if="isLoading"
        class="flex flex-col items-center justify-center gap-3 py-12 text-sm text-slate-500"
      >
        <LoaderCircle class="size-7 animate-spin text-[#2457B8]" />
        <span>Loading product details...</span>
      </div>

      <!-- Error State -->
      <div
        v-else-if="errorMessage"
        class="space-y-4 rounded-lg border border-red-200 bg-red-50 p-4"
      >
        <p class="text-sm text-red-700">
          {{ errorMessage }}
        </p>

        <Button
          size="sm"
          variant="outline"
          class="gap-2"
          :disabled="isLoading"
          @click="loadProduct"
        >
          <RefreshCw class="size-4" />
          Try Again
        </Button>
      </div>

      <!-- Product Information -->
      <div v-else-if="product" class="space-y-5">
        <!-- Product Identity -->
        <div class="flex items-start gap-4">
          <div
            class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]"
          >
            <Package class="size-7" />
          </div>

          <div class="min-w-0 flex-1">
            <h3 class="text-lg font-semibold text-[#172B67]">
              {{ product.name }}
            </h3>

            <p class="mt-1 text-sm text-slate-500">
              SKU: {{ product.sku }}
            </p>

            <div class="mt-2 flex flex-wrap gap-2">
              <Badge :variant="product.is_active ? 'default' : 'secondary'">
                {{ product.is_active ? "Active" : "Inactive" }}
              </Badge>

              <Badge variant="outline">
                {{ product.category?.name || "Uncategorized" }}
              </Badge>
            </div>
          </div>
        </div>

        <!-- Description -->
        <div class="space-y-2">
          <h4 class="text-sm font-semibold text-[#172B67]">
            Description
          </h4>

          <p
            class="rounded-lg bg-slate-50 p-3 text-sm leading-relaxed text-slate-600"
          >
            {{ product.description || "No description provided." }}
          </p>
        </div>

        <!-- Pricing -->
        <div class="space-y-2">
          <h4 class="text-sm font-semibold text-[#172B67]">
            Pricing Information
          </h4>

          <div class="grid grid-cols-2 gap-3">
            <Card>
              <CardContent class="p-4">
                <p class="text-xs text-slate-500">Cost Price</p>

                <p class="mt-1 font-semibold text-slate-700">
                  {{ formatCurrency(product.cost_price) }}
                </p>
              </CardContent>
            </Card>

            <Card>
              <CardContent class="p-4">
                <p class="text-xs text-slate-500">Selling Price</p>

                <p class="mt-1 font-semibold text-[#172B67]">
                  {{ formatCurrency(product.selling_price) }}
                </p>
              </CardContent>
            </Card>
          </div>
        </div>

        <!-- Inventory -->
        <div class="space-y-2">
          <h4 class="text-sm font-semibold text-[#172B67]">
            Inventory Information
          </h4>

          <div class="grid grid-cols-2 gap-3">
            <Card>
              <CardContent class="p-4">
                <p class="text-xs text-slate-500">Available Stock</p>

                <p class="mt-1 text-lg font-semibold text-[#172B67]">
                  {{ product.stock.toLocaleString("en-US") }}
                  <span class="text-xs font-normal text-slate-500">
                    {{ product.unit }}
                  </span>
                </p>
              </CardContent>
            </Card>

            <Card>
              <CardContent class="p-4">
                <p class="text-xs text-slate-500">Minimum Stock</p>

                <p class="mt-1 text-lg font-semibold text-[#172B67]">
                  {{ product.minimum_stock.toLocaleString("en-US") }}
                  <span class="text-xs font-normal text-slate-500">
                    {{ product.unit }}
                  </span>
                </p>
              </CardContent>
            </Card>
          </div>
        </div>

        <!-- Metadata -->
        <div
          class="space-y-2 border-t border-slate-200 pt-4 text-xs text-slate-500"
        >
          <p>Product ID: {{ product.id }}</p>
          <p>Created: {{ formatDate(product.created_at) }}</p>
          <p>Last updated: {{ formatDate(product.updated_at) }}</p>
        </div>
      </div>

      <DialogFooter>
        <Button
          variant="outline"
          @click="emit('update:open', false)"
        >
          Close
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
