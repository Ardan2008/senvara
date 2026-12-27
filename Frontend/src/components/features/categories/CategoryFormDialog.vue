<script setup lang="ts">
import { reactive, ref, watch } from "vue";
import axios from "axios";
import { LoaderCircle, Tag } from "lucide-vue-next";

import {
  createCategory,
  getCategory,
  updateCategory,
} from "@/services/categories";

import type { CategoryPayload } from "@/types/category";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import { useConfirm } from "@/composables/useConfirm";
import { useNotification } from "@/composables/useNotification";

const props = withDefaults(
  defineProps<{
    open: boolean;
    mode?: "create" | "edit";
    categoryId?: number | null;
  }>(),
  {
    mode: "create",
    categoryId: null,
  },
);

const emit = defineEmits<{
  "update:open": [value: boolean];
  saved: [];
}>();

const { confirm } = useConfirm();
const notify = useNotification();

const form = reactive({
  name: "",
  description: "",
  is_active: true,
});

const isLoading = ref(false);
const isSubmitting = ref(false);
const isConfirming = ref(false);
const errorMessage = ref("");
const fieldErrors = ref<Record<string, string[]>>({});

let requestVersion = 0;

const isEditMode = () => props.mode === "edit";

function resetForm(): void {
  form.name = "";
  form.description = "";
  form.is_active = true;

  errorMessage.value = "";
  fieldErrors.value = {};
}

function getFieldError(field: string): string {
  return fieldErrors.value[field]?.[0] || "";
}

function getErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) return "";

    if (error.response?.status === 404) {
      return "This category could not be found.";
    }

    if (error.response?.status === 422) {
      const errors = error.response.data?.errors;

      if (errors && typeof errors === "object") {
        fieldErrors.value = errors;
      }

      return "Please review the highlighted fields.";
    }

    return "Unable to load category information. Please try again.";
  }

  return "An unexpected error occurred. Please try again.";
}

async function loadCategory(): Promise<void> {
  const categoryId = props.categoryId;
  const currentRequest = ++requestVersion;

  resetForm();

  if (!categoryId) {
    errorMessage.value = "No category was selected.";
    return;
  }

  isLoading.value = true;

  try {
    const category = await getCategory(categoryId);

    if (currentRequest !== requestVersion) return;

    form.name = category.name;
    form.description = category.description || "";
    form.is_active = category.is_active;
  } catch (error) {
    if (currentRequest !== requestVersion) return;

    errorMessage.value = getErrorMessage(error);
  } finally {
    if (currentRequest === requestVersion) {
      isLoading.value = false;
    }
  }
}

async function handleSubmit(): Promise<void> {
  if (isLoading.value || isSubmitting.value || isConfirming.value) {
    return;
  }

  errorMessage.value = "";
  fieldErrors.value = {};

  const name = form.name.trim();

  if (!name) {
    fieldErrors.value = {
      name: ["The category name is required."],
    };
    return;
  }

  if (isEditMode() && !props.categoryId) {
    errorMessage.value = "No category was selected.";
    return;
  }

  const payload: CategoryPayload = {
    name,
    description: form.description.trim() || null,
    is_active: form.is_active,
  };

  isConfirming.value = true;
  let confirmed = false;

  try {
    confirmed = await confirm({
      title: isEditMode() ? "Save category changes?" : "Create this category?",
      description: isEditMode()
        ? "Apply these changes to the category?"
        : "Add this category to organize your products?",
      confirmLabel: isEditMode() ? "Save changes" : "Create category",
      cancelLabel: "Cancel",
      summary: [
        `Category: ${payload.name}`,
        `Status: ${payload.is_active ? "Active" : "Inactive"}`,
        ...(payload.description
          ? [
              `Description: ${
                payload.description.length > 120
                  ? `${payload.description.slice(0, 117)}…`
                  : payload.description
              }`,
            ]
          : []),
      ].join("\n"),
    });
  } finally {
    isConfirming.value = false;
  }

  if (!confirmed) return;

  isSubmitting.value = true;

  try {
    if (isEditMode()) {
      await updateCategory(props.categoryId!, payload);
    } else {
      await createCategory(payload);
    }

    notify.success(
      isEditMode()
        ? "Category updated successfully."
        : "Category created successfully.",
    );

    emit("update:open", false);
    emit("saved");
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 422) {
      errorMessage.value = getErrorMessage(error);
    } else if (
      !(axios.isAxiosError(error) && error.response?.status === 401)
    ) {
      notify.error(
        `Unable to ${isEditMode() ? "save" : "create"} the category. Please try again.`,
      );
    }
  } finally {
    isSubmitting.value = false;
  }
}

watch(
  () => [props.open, props.mode, props.categoryId] as const,
  ([open, mode]) => {
    if (!open) {
      requestVersion++;
      isLoading.value = false;
      return;
    }

    if (mode === "edit") {
      loadCategory();
    } else {
      requestVersion++;
      resetForm();
    }
  },
);
</script>

<template>
  <Dialog
    :open="open"
    @update:open="
      !isSubmitting && !isConfirming && emit('update:open', $event)
    "
  >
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
              {{ isEditMode() ? "Edit Category" : "Create Category" }}
            </DialogTitle>

            <DialogDescription class="mt-1 text-sm">
              {{
                isEditMode()
                  ? "Update the category information."
                  : "Create a category to organize your products."
              }}
            </DialogDescription>
          </div>
        </div>
      </DialogHeader>

      <!-- Loading -->
      <div
        v-if="isLoading"
        class="flex min-h-64 flex-1 flex-col items-center justify-center gap-3 text-sm text-slate-500"
      >
        <LoaderCircle class="size-7 animate-spin text-[#2457B8]" />
        Loading category information...
      </div>

      <!-- Form -->
      <form
        v-else
        class="flex min-h-0 flex-1 flex-col"
        @submit.prevent="handleSubmit"
      >
        <!-- Scrollable Form Content -->
        <div
          class="min-h-0 flex-1 space-y-6 overflow-y-auto overscroll-contain px-6 py-5"
        >
          <Alert v-if="errorMessage" variant="destructive">
            <AlertDescription>
              {{ errorMessage }}
            </AlertDescription>
          </Alert>

          <!-- Category Name -->
          <div class="space-y-2">
            <Label for="category-name" class="text-sm font-medium text-slate-700">
              Category Name
              <span class="text-[#C81035]">*</span>
            </Label>

            <Input
              id="category-name"
              v-model="form.name"
              placeholder="e.g. Food & Beverages"
              maxlength="100"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(getFieldError('name'))"
              class="h-10"
            />

            <p v-if="getFieldError('name')" class="text-xs text-[#C81035]">
              {{ getFieldError("name") }}
            </p>

            <p class="text-xs text-slate-400">
              Maximum 100 characters.
            </p>
          </div>

          <!-- Description -->
          <div class="space-y-2">
            <Label
              for="category-description"
              class="text-sm font-medium text-slate-700"
            >
              Description
            </Label>

            <Textarea
              id="category-description"
              v-model="form.description"
              placeholder="Describe what products belong to this category..."
              rows="4"
              maxlength="16000"
              :disabled="isSubmitting"
              class="resize-y"
            />

            <p
              v-if="getFieldError('description')"
              class="text-xs text-[#C81035]"
            >
              {{ getFieldError("description") }}
            </p>
          </div>

          <!-- Status -->
          <div
            class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4"
          >
            <div class="space-y-1">
              <Label
                for="category-active"
                class="text-sm font-medium text-[#172B67]"
              >
                Active Category
              </Label>

              <p class="text-xs leading-relaxed text-slate-500">
                Active categories can be assigned to products.
              </p>
            </div>

            <Switch
              id="category-active"
              v-model:checked="form.is_active"
              :disabled="isSubmitting"
            />
          </div>
        </div>

        <!-- Fixed Footer -->
        <DialogFooter
          class="shrink-0 border-t border-slate-100 bg-white px-6 py-4"
        >
          <Button
            type="button"
            variant="outline"
            :disabled="isSubmitting || isConfirming"
            @click="emit('update:open', false)"
          >
            Cancel
          </Button>

          <Button
            type="submit"
            :disabled="isSubmitting || isConfirming || isLoading"
            :aria-busy="isSubmitting"
            class="min-w-32 gap-2"
          >
            <LoaderCircle
              v-if="isSubmitting || isConfirming"
              class="size-4 animate-spin motion-reduce:animate-none"
            />

            {{
              isConfirming
                ? "Waiting..."
                : isSubmitting
                  ? isEditMode()
                    ? "Saving..."
                    : "Creating..."
                  : isEditMode()
                    ? "Save Changes"
                    : "Create Category"
            }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>