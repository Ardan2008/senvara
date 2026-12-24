<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import {
  AlertCircle,
  Eye,
  FolderOpen,
  LoaderCircle,
  Pencil,
  Plus,
  RefreshCw,
  Search,
  Tag,
  Trash2,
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

import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

type StatusFilter = "all" | "active" | "inactive";

const categories = ref<Category[]>([]);
const searchQuery = ref("");
const selectedStatus = ref<StatusFilter>("all");

const isCreateDialogOpen = ref(false);
const isEditDialogOpen = ref(false);
const isDetailsDialogOpen = ref(false);
const isDeleteDialogOpen = ref(false);

const selectedCategoryId = ref<number | null>(null);
const selectedCategory = ref<Category | null>(null);

const isLoading = ref(false);
const isDeleting = ref(false);

const errorMessage = ref("");
const deleteErrorMessage = ref("");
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
      return "Your session has expired. Please sign in again.";
    }

    return (
      error.response?.data?.message ||
      "Unable to load categories. Please try again."
    );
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
    if (requestVersion === fetchVersion) isLoading.value = false;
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

function openDeleteDialog(category: Category): void {
  selectedCategory.value = category;
  deleteErrorMessage.value = "";
  isDeleteDialogOpen.value = true;
}

async function handleCategoryDeleted(): Promise<void> {
  if (!selectedCategory.value || isDeleting.value) {
    return;
  }

  isDeleting.value = true;
  deleteErrorMessage.value = "";

  try {
    await deleteCategory(selectedCategory.value.id);

    isDeleteDialogOpen.value = false;
    selectedCategory.value = null;

    await fetchCategories();
  } catch (error) {
    if (axios.isAxiosError(error)) {
      if (error.response?.status === 401) {
        deleteErrorMessage.value =
          "Your session has expired. Please sign in again.";
      } else if (error.response?.status === 404) {
        deleteErrorMessage.value =
          "This category could not be found. Please refresh the category list.";
      } else {
        deleteErrorMessage.value =
          error.response?.data?.message ||
          "Unable to delete category. Please try again.";
      }
    } else {
      deleteErrorMessage.value =
        "An unexpected error occurred. Please try again.";
    }
  } finally {
    isDeleting.value = false;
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
    <!-- Page Introduction -->
    <div
      class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
    >
      <div>
        <h2 class="text-2xl font-bold tracking-tight text-[#172B67]">
          Categories
        </h2>

        <p class="mt-1 text-sm text-slate-500">
          Organize your products into categories.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <Button class="gap-2" @click="isCreateDialogOpen = true">
          <Plus class="size-4" />
          Add Category
        </Button>

        <Button
          variant="outline"
          class="gap-2"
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

    <!-- Create Category Dialog -->
    <CategoryFormDialog
      v-model:open="isCreateDialogOpen"
      mode="create"
      @saved="handleCategoryCreated"
    />

    <!-- Edit Category Dialog -->
    <CategoryFormDialog
      v-model:open="isEditDialogOpen"
      mode="edit"
      :category-id="selectedCategory?.id ?? null"
      @saved="handleCategoryUpdated"
    />

    <!-- Category Details Dialog -->
    <CategoryDetailsDialog
      v-model:open="isDetailsDialogOpen"
      :category-id="selectedCategoryId"
    />

    <!-- Delete Confirmation Dialog -->
    <Dialog
      :open="isDeleteDialogOpen"
      @update:open="
        (value) => {
          if (!isDeleting) {
            isDeleteDialogOpen = value;

            if (!value) {
              deleteErrorMessage = '';
              selectedCategory = null;
            }
          }
        }
      "
    >
      <DialogContent class="sm:max-w-105">
        <DialogHeader>
          <DialogTitle class="text-xl text-[#172B67]">
            Delete Category
          </DialogTitle>

          <DialogDescription>
            Are you sure you want to delete this category?
          </DialogDescription>
        </DialogHeader>

        <div
          v-if="selectedCategory"
          class="rounded-lg border border-red-100 bg-red-50 p-4"
        >
          <p class="font-semibold text-[#172B67]">
            {{ selectedCategory.name }}
          </p>

          <p class="mt-1 text-sm text-slate-600">
            {{
              (selectedCategory.products_count ?? 0).toLocaleString("en-US")
            }}
            associated products
          </p>
        </div>

        <Alert v-if="deleteErrorMessage" variant="destructive">
          <AlertDescription>
            {{ deleteErrorMessage }}
          </AlertDescription>
        </Alert>

        <p class="text-sm leading-relaxed text-slate-500">
          This action cannot be undone. If this category is still associated
          with products, the server may reject the deletion.
        </p>

        <DialogFooter>
          <Button
            variant="outline"
            :disabled="isDeleting"
            @click="isDeleteDialogOpen = false"
          >
            Cancel
          </Button>

          <Button
            variant="destructive"
            class="gap-2"
            :disabled="isDeleting || !selectedCategory"
            @click="handleCategoryDeleted"
          >
            <LoaderCircle
              v-if="isDeleting"
              class="size-4 animate-spin"
            />

            {{ isDeleting ? "Deleting..." : "Delete Category" }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Summary -->
    <div class="grid gap-4 sm:grid-cols-3">
      <Card class="border-blue-100 shadow-sm">
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]"
          >
            <FolderOpen class="size-5" />
          </div>

          <div>
            <p class="text-sm text-slate-500">Total Categories</p>
            <p class="text-2xl font-bold text-[#172B67]">
              {{ totalCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>

      <Card class="border-green-100 shadow-sm">
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-green-50 text-green-600"
          >
            <Tag class="size-5" />
          </div>

          <div>
            <p class="text-sm text-slate-500">Active Categories</p>
            <p class="text-2xl font-bold text-[#172B67]">
              {{ activeCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>

      <Card class="border-slate-200 shadow-sm">
        <CardContent class="flex items-center gap-4 p-5">
          <div
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600"
          >
            <FolderOpen class="size-5" />
          </div>

          <div>
            <p class="text-sm text-slate-500">Inactive Categories</p>
            <p class="text-2xl font-bold text-[#172B67]">
              {{ inactiveCategories.toLocaleString("en-US") }}
            </p>
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Search and Filters -->
    <Card class="border-slate-200 shadow-sm">
      <CardContent class="space-y-4 p-5">
        <div class="relative">
          <Search
            class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400"
          />

          <Input
            v-model="searchQuery"
            placeholder="Search category name or description..."
            class="pl-9"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <span class="mr-1 text-sm font-medium text-slate-500">
            Status:
          </span>

          <Button
            size="sm"
            :variant="selectedStatus === 'all' ? 'default' : 'outline'"
            @click="selectedStatus = 'all'"
          >
            All Statuses
          </Button>

          <Button
            size="sm"
            :variant="selectedStatus === 'active' ? 'default' : 'outline'"
            @click="selectedStatus = 'active'"
          >
            Active
          </Button>

          <Button
            size="sm"
            :variant="selectedStatus === 'inactive' ? 'default' : 'outline'"
            @click="selectedStatus = 'inactive'"
          >
            Inactive
          </Button>
        </div>
      </CardContent>
    </Card>

    <!-- Error State -->
    <Alert v-if="errorMessage" variant="destructive">
      <AlertCircle class="size-4" />

      <AlertTitle>Unable to Load Categories</AlertTitle>

      <AlertDescription
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <span>{{ errorMessage }}</span>

        <Button
          size="sm"
          variant="outline"
          class="shrink-0"
          @click="fetchCategories"
        >
          Try Again
        </Button>
      </AlertDescription>
    </Alert>

    <!-- Loading State -->
    <div v-if="isLoading" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <Card
        v-for="item in 6"
        :key="item"
        class="animate-pulse border-slate-200"
      >
        <CardContent class="space-y-4 p-5">
          <div class="flex items-center justify-between">
            <div class="size-11 rounded-xl bg-slate-200" />
            <div class="h-5 w-16 rounded bg-slate-200" />
          </div>

          <div class="h-5 w-2/3 rounded bg-slate-200" />
          <div class="h-4 w-full rounded bg-slate-100" />
          <div class="h-4 w-1/2 rounded bg-slate-100" />
        </CardContent>
      </Card>
    </div>

    <!-- Empty State -->
    <Card
      v-else-if="!errorMessage && filteredCategories.length === 0"
      class="border-dashed border-slate-300 shadow-none"
    >
      <CardContent class="flex flex-col items-center px-6 py-16 text-center">
        <div
          class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]"
        >
          <FolderOpen class="size-8" />
        </div>

        <h3 class="text-lg font-semibold text-[#172B67]">
          {{ categories.length === 0 ? "No Categories Yet" : "No Categories Found" }}
        </h3>

        <p class="mt-2 max-w-sm text-sm text-slate-500">
          {{
            categories.length === 0
              ? "Create your first category to organize your products."
              : "No categories match your search or selected status filter."
          }}
        </p>

        <Button
          v-if="categories.length === 0 && !searchQuery && selectedStatus === 'all'"
          class="mt-5 gap-2"
          @click="isCreateDialogOpen = true"
        >
          <Plus class="size-4" />
          Create Your First Category
        </Button>

        <Button
          v-else
          class="mt-5"
          variant="outline"
          @click="clearFilters"
        >
          Clear Filters
        </Button>
      </CardContent>
    </Card>

    <!-- Category List -->
    <template v-else-if="!errorMessage">
      <div class="flex items-center justify-between">
        <h3 class="font-semibold text-[#172B67]">
          Category List
        </h3>

        <p class="text-sm text-slate-500">
          {{ filteredCategories.length }} categories
        </p>
      </div>

      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Card
          v-for="category in filteredCategories"
          :key="category.id"
          class="border-slate-200 shadow-sm transition-shadow hover:shadow-md"
        >
          <CardHeader class="space-y-3 pb-3">
            <div class="flex items-start justify-between gap-3">
              <div
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]"
              >
                <Tag class="size-5" />
              </div>

              <Badge
                :variant="category.is_active ? 'default' : 'secondary'"
              >
                {{ category.is_active ? "Active" : "Inactive" }}
              </Badge>
            </div>

            <div>
              <CardTitle class="truncate text-base text-[#172B67]">
                {{ category.name }}
              </CardTitle>

              <p class="mt-1 line-clamp-2 min-h-9 text-sm text-slate-500">
                {{ category.description || "No description provided." }}
              </p>
            </div>
          </CardHeader>

          <CardContent class="space-y-4">
            <div
              class="flex items-center justify-between border-t border-slate-100 pt-3"
            >
              <div>
                <p class="text-xs text-slate-500">
                  Products
                </p>

                <p class="mt-1 font-semibold text-[#172B67]">
                  {{ (category.products_count ?? 0).toLocaleString("en-US") }}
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
                variant="outline"
                size="sm"
                class="gap-1.5"
                @click="openCategoryDetails(category.id)"
              >
                <Eye class="size-4" />
                Details
              </Button>

              <Button
                variant="outline"
                size="sm"
                class="gap-1.5"
                @click="openEditDialog(category)"
              >
                <Pencil class="size-4" />
                Edit
              </Button>

              <Button
                variant="outline"
                size="sm"
                class="gap-1.5 border-red-200 text-[#C81035] hover:bg-red-50 hover:text-[#C81035]"
                @click="openDeleteDialog(category)"
              >
                <Trash2 class="size-4" />
                Delete
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    </template>
  </div>
</template>
