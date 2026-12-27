<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import {
  AlertCircle,
  CheckCircle2,
  Eye,
  FolderOpen,
  LoaderCircle,
  Pencil,
  Plus,
  RefreshCw,
  Search,
  Tag,
  Trash2,
  XCircle,
} from "lucide-vue-next";

import {
  deleteCategory,
  getCategories,
} from "@/services/categories";

import type { Category } from "@/types/category";

import CategoryFormDialog from "@/components/features/categories/CategoryFormDialog.vue";
import CategoryDetailsDialog from "@/components/features/categories/CategoryDetailsDialog.vue";

import {
  Alert,
  AlertDescription,
  AlertTitle,
} from "@/components/ui/alert";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { useConfirm } from "@/composables/useConfirm";
import { useNotification } from "@/composables/useNotification";

type StatusFilter = "all" | "active" | "inactive";

const categories = ref<Category[]>([]);
const { confirm } = useConfirm();
const notify = useNotification();

const searchQuery = ref("");
const selectedStatus = ref<StatusFilter>("all");

const isCreateDialogOpen = ref(false);
const isEditDialogOpen = ref(false);
const isDetailsDialogOpen = ref(false);

const selectedCategoryId = ref<number | null>(null);
const selectedCategory = ref<Category | null>(null);

const isLoading = ref(false);
const isDeleting = ref(false);
const pendingDeleteId = ref<number | null>(null);

const errorMessage = ref("");
let fetchVersion = 0;

const totalCategories = computed(() => categories.value.length);

const activeCategories = computed(
  () => categories.value.filter((category) => category.is_active).length,
);

const inactiveCategories = computed(
  () => categories.value.filter((category) => !category.is_active).length,
);

const filteredCategories = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();

  return categories.value.filter((category) => {
    const matchesSearch =
      !query ||
      category.name.toLowerCase().includes(query) ||
      (category.description || "").toLowerCase().includes(query);

    const matchesStatus =
      selectedStatus.value === "all" ||
      (selectedStatus.value === "active" && category.is_active) ||
      (selectedStatus.value === "inactive" && !category.is_active);

    return matchesSearch && matchesStatus;
  });
});

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) {
      return "";
    }

    return "Unable to load categories. Please try again.";
  }

  return "An unexpected error occurred. Please try again.";
}

async function fetchCategories(): Promise<void> {
  const requestVersion = ++fetchVersion;

  isLoading.value = true;
  errorMessage.value = "";

  try {
    const result = await getCategories();

    if (requestVersion !== fetchVersion) return;

    categories.value = result;
  } catch (error) {
    if (requestVersion !== fetchVersion) return;

    errorMessage.value = getErrorMessage(error);
    categories.value = [];
  } finally {
    if (requestVersion === fetchVersion) {
      isLoading.value = false;
    }
  }
}

function clearFilters(): void {
  searchQuery.value = "";
  selectedStatus.value = "all";
}

function handleCategoryCreated(): void {
  searchQuery.value = "";
  selectedStatus.value = "all";
  fetchCategories();
}

function handleCategoryUpdated(): void {
  fetchCategories();
}

function openCategoryDetails(categoryId: number): void {
  selectedCategoryId.value = categoryId;
  isDetailsDialogOpen.value = true;
}

function openEditDialog(category: Category): void {
  selectedCategory.value = category;
  isEditDialogOpen.value = true;
}

async function openDeleteDialog(category: Category): Promise<void> {
  if (pendingDeleteId.value !== null || isDeleting.value) return;

  pendingDeleteId.value = category.id;

  try {
    const confirmed = await confirm({
      title: "Delete this category?",
      description:
        "This action cannot be undone. If products are still assigned to this category, the server may reject deletion.",
      confirmLabel: "Delete category",
      cancelLabel: "Cancel",
      variant: "destructive",
      summary: [
        `Category: ${category.name}`,
        `Associated products: ${(category.products_count ?? 0).toLocaleString("en-US")}`,
      ].join("\n"),
    });

    if (!confirmed) return;

    isDeleting.value = true;

    await deleteCategory(category.id);

    notify.success("Category deleted successfully.");

    await fetchCategories();
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return;
    }

    if (axios.isAxiosError(error) && error.response?.status === 404) {
      notify.error(
        "This category could not be found. Refresh the category list and try again.",
      );
    } else if (
      axios.isAxiosError(error) &&
      (error.response?.status === 409 || error.response?.status === 422)
    ) {
      notify.error(
        "This category may still be assigned to products. Move those products to another category and try again.",
      );
    } else {
      notify.error(
        "Unable to delete the category. Please try again.",
      );
    }
  } finally {
    isDeleting.value = false;
    pendingDeleteId.value = null;
  }
}

function formatDate(value: string): string {
  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return "Unavailable";
  }

  return new Intl.DateTimeFormat("en-US", {
    dateStyle: "medium",
  }).format(date);
}

onMounted(() => {
  fetchCategories();
});
</script>

<template>
  <div class="space-y-6">

    <!-- Page Header -->
    <div
      class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
    >
      <div>
        <div class="flex items-center gap-2">
          <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
            Categories
          </h2>

          <Badge
            variant="secondary"
            class="border border-blue-100 bg-blue-50 text-[#2457B8]"
          >
            {{ totalCategories.toLocaleString("en-US") }}
          </Badge>
        </div>

        <p class="mt-1 text-sm text-slate-500">
          Organize and manage your product categories.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Button
          class="gap-2 shadow-sm"
          @click="isCreateDialogOpen = true"
        >
          <Plus class="size-4" />
          Add Category
        </Button>

        <Button
          type="button"
          variant="outline"
          class="gap-2 border-slate-200 bg-white"
          :disabled="isLoading"
          @click="fetchCategories"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': isLoading }"
          />
          Refresh
        </Button>
      </div>
    </div>

    <!-- Dialogs -->
    <CategoryFormDialog
      v-model:open="isCreateDialogOpen"
      mode="create"
      @saved="handleCategoryCreated"
    />

    <CategoryFormDialog
      v-model:open="isEditDialogOpen"
      mode="edit"
      :category-id="selectedCategory?.id ?? null"
      @saved="handleCategoryUpdated"
    />

    <CategoryDetailsDialog
      v-model:open="isDetailsDialogOpen"
      :category-id="selectedCategoryId"
    />

    <!-- Statistics -->
    <div class="grid gap-4 sm:grid-cols-3">

      <!-- Total -->
      <Card
        class="border-slate-200 shadow-sm transition-shadow hover:shadow-md"
      >
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]"
          >
            <FolderOpen class="size-5" />
          </div>

          <div class="min-w-0">
            <p class="text-sm font-medium text-slate-500">
              Total Categories
            </p>

            <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
              {{ totalCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>

      <!-- Active -->
      <Card
        class="border-slate-200 shadow-sm transition-shadow hover:shadow-md"
      >
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600"
          >
            <CheckCircle2 class="size-5" />
          </div>

          <div class="min-w-0">
            <p class="text-sm font-medium text-slate-500">
              Active Categories
            </p>

            <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
              {{ activeCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>

      <!-- Inactive -->
      <Card
        class="border-slate-200 shadow-sm transition-shadow hover:shadow-md"
      >
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500"
          >
            <XCircle class="size-5" />
          </div>

          <div class="min-w-0">
            <p class="text-sm font-medium text-slate-500">
              Inactive Categories
            </p>

            <p class="mt-1 text-2xl font-bold tracking-tight text-[#172B67]">
              {{ inactiveCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>

    </div>

    <!-- Search and Filters -->
    <Card class="border-slate-200 shadow-sm">
      <CardContent class="space-y-4 p-5">

        <!-- Search -->
        <div class="relative">
          <Search
            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400"
          />

          <Input
            v-model="searchQuery"
            placeholder="Search category name or description..."
            aria-label="Search categories"
            class="h-10 border-slate-200 bg-slate-50/50 pl-9 transition-colors focus-visible:bg-white"
          />
        </div>

        <!-- Status Filter -->
        <div
          class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
          <div class="flex flex-wrap items-center gap-2">
            <span class="mr-1 text-sm font-medium text-slate-500">
              Status
            </span>

            <Button
              type="button"
              size="sm"
              :variant="selectedStatus === 'all' ? 'default' : 'outline'"
              :class="
                selectedStatus !== 'all'
                  ? 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                  : ''
              "
              @click="selectedStatus = 'all'"
            >
              All Statuses
            </Button>

            <Button
              type="button"
              size="sm"
              :variant="selectedStatus === 'active' ? 'default' : 'outline'"
              :class="
                selectedStatus !== 'active'
                  ? 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                  : ''
              "
              @click="selectedStatus = 'active'"
            >
              Active
            </Button>

            <Button
              type="button"
              size="sm"
              :variant="selectedStatus === 'inactive' ? 'default' : 'outline'"
              :class="
                selectedStatus !== 'inactive'
                  ? 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                  : ''
              "
              @click="selectedStatus = 'inactive'"
            >
              Inactive
            </Button>
          </div>

          <Button
            v-if="searchQuery || selectedStatus !== 'all'"
            type="button"
            variant="ghost"
            size="sm"
            class="self-start text-slate-500 hover:text-[#2457B8] sm:self-auto"
            @click="clearFilters"
          >
            Clear filters
          </Button>
        </div>
      </CardContent>
    </Card>

    <!-- Error State -->
    <Alert v-if="errorMessage" variant="destructive">
      <AlertCircle class="size-4" />

      <AlertTitle>
        Unable to Load Categories
      </AlertTitle>

      <AlertDescription
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <span>{{ errorMessage }}</span>

        <Button
          type="button"
          size="sm"
          variant="outline"
          class="shrink-0"
          @click="fetchCategories"
        >
          <RefreshCw class="mr-2 size-4" />
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading State -->
    <div
      v-else-if="isLoading"
      class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
    >
      <Card
        v-for="item in 6"
        :key="item"
        class="border-slate-200 shadow-sm"
      >
        <CardContent class="space-y-4 p-5">
          <div class="flex items-center justify-between">
            <div class="size-11 animate-pulse rounded-xl bg-slate-100" />
            <div class="h-5 w-16 animate-pulse rounded-full bg-slate-100" />
          </div>

          <div class="space-y-2">
            <div class="h-5 w-2/3 animate-pulse rounded bg-slate-100" />
            <div class="h-4 w-full animate-pulse rounded bg-slate-100" />
            <div class="h-4 w-1/2 animate-pulse rounded bg-slate-100" />
          </div>

          <div class="border-t border-slate-100 pt-3">
            <div class="h-4 w-1/3 animate-pulse rounded bg-slate-100" />
          </div>

          <div class="grid grid-cols-3 gap-2">
            <div
              v-for="button in 3"
              :key="button"
              class="h-9 animate-pulse rounded-md bg-slate-100"
            />
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Empty State -->
    <Card
      v-else-if="filteredCategories.length === 0"
      class="border-dashed border-slate-300 shadow-none"
    >
      <CardContent class="flex flex-col items-center px-6 py-16 text-center">
        <div
          class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]"
        >
          <FolderOpen class="size-8" />
        </div>

        <h3 class="text-lg font-semibold text-[#172B67]">
          {{
            categories.length === 0
              ? "No Categories Yet"
              : "No Categories Found"
          }}
        </h3>

        <p class="mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
          {{
            categories.length === 0
              ? "Create your first category to organize your products."
              : "No categories match your search or selected status filter."
          }}
        </p>

        <Button
          v-if="categories.length === 0"
          class="mt-5 gap-2"
          @click="isCreateDialogOpen = true"
        >
          <Plus class="size-4" />
          Create Your First Category
        </Button>

        <Button
          v-else
          type="button"
          class="mt-5"
          variant="outline"
          @click="clearFilters"
        >
          Clear Filters
        </Button>
      </CardContent>
    </Card>

    <!-- Category List -->
    <template v-else>
      <!-- List Heading -->
      <div class="flex items-center justify-between">
        <div>
          <h3 class="font-semibold text-[#172B67]">
            Category List
          </h3>

          <p class="mt-0.5 text-xs text-slate-500">
            Manage your product categories.
          </p>
        </div>

        <Badge
          variant="secondary"
          class="border border-slate-200 bg-slate-50 font-medium text-slate-600"
        >
          {{ filteredCategories.length.toLocaleString("en-US") }} Categories
        </Badge>
      </div>

      <!-- Category Cards -->
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Card
          v-for="category in filteredCategories"
          :key="category.id"
          class="group overflow-hidden border-slate-200 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-blue-200 hover:shadow-md"
        >
          <CardHeader class="space-y-4 pb-3">
            <div class="flex items-start justify-between gap-3">
              <div
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8] transition-colors group-hover:bg-blue-100"
              >
                <Tag class="size-5" />
              </div>

              <Badge
                :variant="category.is_active ? 'default' : 'secondary'"
              >
                {{ category.is_active ? "Active" : "Inactive" }}
              </Badge>
            </div>

            <div class="min-w-0">
              <CardTitle class="truncate text-base font-semibold text-[#172B67]">
                {{ category.name }}
              </CardTitle>

              <p class="mt-1 line-clamp-2 min-h-10 text-sm leading-relaxed text-slate-500">
                {{ category.description || "No description provided." }}
              </p>
            </div>
          </CardHeader>

          <CardContent class="space-y-4">
            <!-- Category Information -->
            <div
              class="flex items-center justify-between border-t border-slate-100 pt-3"
            >
              <div>
                <p class="text-xs text-slate-500">
                  Products
                </p>

                <p class="mt-1 text-sm font-semibold text-[#172B67]">
                  {{
                    (category.products_count ?? 0).toLocaleString("en-US")
                  }}
                </p>
              </div>

              <div class="text-right">
                <p class="text-xs text-slate-500">
                  Created
                </p>

                <p class="mt-1 text-xs font-medium text-slate-600">
                  {{ formatDate(category.created_at) }}
                </p>
              </div>
            </div>

            <!-- Category Actions -->
            <div class="grid grid-cols-3 gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="gap-1.5 px-2"
                @click="openCategoryDetails(category.id)"
              >
                <Eye class="size-4" />
                Details
              </Button>

              <Button
                type="button"
                variant="outline"
                size="sm"
                class="gap-1.5 px-2"
                @click="openEditDialog(category)"
              >
                <Pencil class="size-4" />
                Edit
              </Button>

              <Button
                type="button"
                variant="outline"
                size="sm"
                class="gap-1.5 border-red-200 px-2 text-[#C81035] hover:bg-red-50 hover:text-[#C81035]"
                :disabled="isDeleting"
                :aria-busy="isDeleting && pendingDeleteId === category.id"
                @click="openDeleteDialog(category)"
              >
                <LoaderCircle
                  v-if="isDeleting && pendingDeleteId === category.id"
                  class="size-4 animate-spin motion-reduce:animate-none"
                />

                <Trash2 v-else class="size-4" />

                <span class="truncate">
                  {{
                    isDeleting && pendingDeleteId === category.id
                      ? "Deleting…"
                      : "Delete"
                  }}
                </span>
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    </template>
  </div>
</template>
