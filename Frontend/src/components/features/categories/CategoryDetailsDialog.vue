<script setup lang="ts">
import { ref, watch } from "vue";
import axios from "axios";
import {
  CalendarDays,
  LoaderCircle,
  Package,
  RefreshCw,
  Tag,
} from "lucide-vue-next";

import { getCategory } from "@/services/categories";
import type { Category } from "@/types/category";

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
  categoryId: number | null;
}>();

const emit = defineEmits<{
  "update:open": [value: boolean];
}>();

const category = ref<Category | null>(null);
const isLoading = ref(false);
const errorMessage = ref("");

let requestVersion = 0;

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
    if (error.response?.status === 401) return "";
    if (error.response?.status === 404) {
      return "This category could not be found.";
    }

    return "Unable to load category details. Please try again.";
  }

  return "An unexpected error occurred. Please try again.";
}

async function loadCategory(): Promise<void> {
  const categoryId = props.categoryId;
  const currentRequest = ++requestVersion;

  if (!categoryId) {
    category.value = null;
    errorMessage.value = "No category was selected.";
    isLoading.value = false;
    return;
  }

  isLoading.value = true;
  errorMessage.value = "";
  category.value = null;

  try {
    const result = await getCategory(categoryId);

    if (currentRequest !== requestVersion) return;

    category.value = result;
  } catch (error) {
    if (currentRequest !== requestVersion) return;

    errorMessage.value = getErrorMessage(error);
  } finally {
    if (currentRequest === requestVersion) {
      isLoading.value = false;
    }
  }
}

watch(
  () => [props.open, props.categoryId] as const,
  ([open]) => {
    if (open) {
      loadCategory();
      return;
    }

    requestVersion++;
    category.value = null;
    errorMessage.value = "";
    isLoading.value = false;
  },
);
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent
      class="flex max-h-[90vh] flex-col gap-0 overflow-hidden border-slate-200 p-0 shadow-2xl sm:max-w-125"
    >
      <!-- Fixed Header -->
      <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5">
        <div class="flex items-center gap-3">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]"
          >
            <Tag class="size-5" />
          </div>

          <div class="min-w-0">
            <DialogTitle class="text-lg font-semibold text-[#172B67]">
              Category Details
            </DialogTitle>

            <DialogDescription class="mt-1 text-sm">
              View category information and associated product count.
            </DialogDescription>
          </div>
        </div>
      </DialogHeader>

      <!-- Scrollable Content -->
      <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
        <!-- Loading -->
        <div
          v-if="isLoading"
          class="flex min-h-64 flex-col items-center justify-center gap-3 text-sm text-slate-500"
        >
          <LoaderCircle class="size-7 animate-spin text-[#2457B8]" />
          Loading category details...
        </div>

        <!-- Error -->
        <div v-else-if="errorMessage" class="p-6">
          <div class="space-y-4 rounded-xl border border-red-200 bg-red-50 p-4">
            <p class="text-sm leading-relaxed text-red-700">
              {{ errorMessage }}
            </p>

            <Button
              size="sm"
              variant="outline"
              class="gap-2"
              @click="loadCategory"
            >
              <RefreshCw class="size-4" />
              Try Again
            </Button>
          </div>
        </div>

        <!-- Category Details -->
        <div v-else-if="category" class="space-y-6 p-6">
          <!-- Category Identity -->
          <div class="flex items-start gap-4">
            <div
              class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]"
            >
              <Tag class="size-7" />
            </div>

            <div class="min-w-0 flex-1">
              <h3 class="break-words text-lg font-semibold text-[#172B67]">
                {{ category.name }}
              </h3>

              <p class="mt-1 text-sm text-slate-500">
                Category ID: #{{ category.id }}
              </p>

              <Badge
                class="mt-3"
                :variant="category.is_active ? 'default' : 'secondary'"
              >
                {{ category.is_active ? "Active" : "Inactive" }}
              </Badge>
            </div>
          </div>

          <!-- Description -->
          <div class="space-y-2">
            <h4 class="text-sm font-semibold text-[#172B67]">
              Description
            </h4>

            <p
              class="min-h-20 whitespace-pre-wrap break-words rounded-xl border border-slate-100 bg-slate-50/80 p-4 text-sm leading-relaxed text-slate-600"
            >
              {{ category.description || "No description provided." }}
            </p>
          </div>

          <!-- Product Count -->
          <Card class="border-blue-100 bg-blue-50/40 shadow-none">
            <CardContent class="flex items-center gap-4 p-4">
              <div
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white text-[#2457B8] shadow-sm"
              >
                <Package class="size-5" />
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500">
                  Products in this Category
                </p>

                <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
                  {{ (category.products_count ?? 0).toLocaleString("en-US") }}
                </p>
              </div>
            </CardContent>
          </Card>

          <!-- Metadata -->
          <div class="space-y-4 border-t border-slate-100 pt-5">
            <h4 class="text-sm font-semibold text-[#172B67]">
              Information
            </h4>

            <div class="flex items-start gap-3">
              <CalendarDays class="mt-0.5 size-4 shrink-0 text-slate-400" />

              <div>
                <p class="text-xs text-slate-500">Created</p>
                <p class="mt-1 text-sm font-medium text-slate-700">
                  {{ formatDate(category.created_at) }}
                </p>
              </div>
            </div>

            <div class="flex items-start gap-3">
              <CalendarDays class="mt-0.5 size-4 shrink-0 text-slate-400" />

              <div>
                <p class="text-xs text-slate-500">Last updated</p>
                <p class="mt-1 text-sm font-medium text-slate-700">
                  {{ formatDate(category.updated_at) }}
                </p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Fixed Footer -->
      <DialogFooter
        class="shrink-0 border-t border-slate-100 bg-white px-6 py-4"
      >
        <Button
          variant="outline"
          class="min-w-24"
          @click="emit('update:open', false)"
        >
          Close
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>