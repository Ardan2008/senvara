<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import axios from "axios";
import {
  AlertCircle,
  ChevronLeft,
  ChevronRight,
  CircleCheck,
  CircleOff,
  Eye,
  EyeOff,
  Info,
  LoaderCircle,
  Pencil,
  Plus,
  Power,
  RefreshCw,
  Search,
  ShieldCheck,
  Trash2,
  UsersRound,
  X,
} from "lucide-vue-next";

import {
  createPlatformAdmin,
  deletePlatformAdmin,
  getPlatformAdmin,
  getPlatformAdmins,
  updatePlatformAdmin,
  updatePlatformAdminStatus,
} from "@/services/platformAdmins";

import type {
  PlatformAdminAccount,
  PlatformAdminFilters,
  PlatformAdminPagination,
  PlatformAdminStatus,
  PlatformAdminSummary,
} from "@/types/platformAdmin";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { useNotification } from "@/composables/useNotification";

type PageState = "loading" | "ready" | "unavailable" | "error";
type StatusSelection = "all" | PlatformAdminStatus;
type ConfirmActionType = "activate" | "deactivate" | "delete";

type CreateAdminErrors = {
  name?: string;
  email?: string;
  password?: string;
  password_confirmation?: string;
  notes?: string;
};

type EditAdminErrors = {
  name?: string;
  email?: string;
  notes?: string;
};

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const notify = useNotification();

// Administrator list state
const admins = ref<PlatformAdminAccount[]>([]);
const summary = ref<PlatformAdminSummary | null>(null);
const pagination = ref<PlatformAdminPagination | null>(null);
const state = ref<PageState>("loading");
const errorMessage = ref("");
const searchInput = ref("");
const appliedSearch = ref("");
const selectedStatus = ref<StatusSelection>("all");
const isLoading = ref(false);

let requestVersion = 0;

// Dialog state
const isCreateDialogOpen = ref(false);
const isEditDialogOpen = ref(false);
const isViewDialogOpen = ref(false);
const isViewLoading = ref(false);
const viewError = ref("");

let viewRequestVersion = 0;

const selectedAdmin = ref<PlatformAdminAccount | null>(null);

// Create Admin state
const isCreating = ref(false);

const createForm = ref({
  name: "",
  email: "",
  password: "",
  password_confirmation: "",
  notes: "",
});

const createErrors = ref<CreateAdminErrors>({});
const createFeedback = ref("");
const showPassword = ref(false);
const showConfirmPassword = ref(false);

// Edit Admin state
const editForm = ref({
  name: "",
  email: "",
  notes: "",
});

const editErrors = ref<EditAdminErrors>({});
const editFeedback = ref("");
const editFeedbackType = ref<"error" | "success">("error");
const isUpdating = ref(false);

// Confirmation dialog state
const isConfirmDialogOpen = ref(false);
const confirmAction = ref<ConfirmActionType>("deactivate");
const confirmTarget = ref<PlatformAdminAccount | null>(null);
const confirmError = ref("");
const isConfirming = ref(false);

const hasFilters = computed(
  () => appliedSearch.value.length > 0 || selectedStatus.value !== "all",
);

const isOutOfRange = computed(
  () =>
    state.value === "ready" &&
    admins.value.length === 0 &&
    (pagination.value?.total ?? 0) > 0,
);

const isEmpty = computed(
  () =>
    state.value === "ready" &&
    admins.value.length === 0 &&
    pagination.value?.total === 0,
);

const emptyTitle = computed(() =>
  hasFilters.value
    ? "No matching administrators"
    : "No platform administrators yet",
);

const emptyDescription = computed(() =>
  hasFilters.value
    ? "Try a different name, email address, or status filter."
    : "Create a Platform Admin account to manage platform operations.",
);

const dataBadgeLabel = computed(() => {
  if (state.value === "ready") return "Connected";
  if (state.value === "loading") return "Loading";
  if (state.value === "error") return "Service error";

  return "Not connected";
});

const summaryMetrics = computed(() => [
  {
    label: "Total administrators",
    value:
      state.value === "ready" && summary.value
        ? summary.value.total_admins.toLocaleString("en-US")
        : "--",
    description: stateDescription("All Platform Admin accounts"),
    icon: UsersRound,
  },
  {
    label: "Active administrators",
    value:
      state.value === "ready" && summary.value
        ? summary.value.active_admins.toLocaleString("en-US")
        : "--",
    description: stateDescription("Allowed to access the platform"),
    icon: CircleCheck,
  },
  {
    label: "Inactive administrators",
    value:
      state.value === "ready" && summary.value
        ? summary.value.inactive_admins.toLocaleString("en-US")
        : "--",
    description: stateDescription("Restricted from signing in"),
    icon: CircleOff,
  },
]);

const confirmTitle = computed(() => {
  if (confirmAction.value === "delete") {
    return "Delete administrator account?";
  }

  if (confirmAction.value === "activate") {
    return "Activate administrator account?";
  }

  return "Deactivate administrator account?";
});

const confirmDescription = computed(() => {
  const name = confirmTarget.value?.name ?? "this administrator";

  if (confirmAction.value === "delete") {
    return `This will permanently remove ${name} from Platform Admin access.`;
  }

  if (confirmAction.value === "activate") {
    return `${name} will be marked Active and permitted to use the platform workspace again.`;
  }

  return `${name} will be marked Inactive and must not be allowed to sign in until reactivated.`;
});

function stateDescription(readyText: string): string {
  if (state.value === "loading") return "Loading...";
  if (state.value === "error") return "Temporarily unavailable";
  if (state.value === "unavailable") return "Not connected yet";

  return readyText;
}

function isUnavailableError(error: unknown): boolean {
  return (
    axios.isAxiosError(error) &&
    [404, 405, 501].includes(error.response?.status ?? 0)
  );
}

function formatCreatedAt(value: string): string {
  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return "Date unavailable";
  }

  return new Intl.DateTimeFormat("en-US", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "Asia/Jakarta",
  }).format(date);
}

function statusClasses(status: PlatformAdminStatus): string {
  return status === "active"
    ? "border-emerald-200 bg-emerald-50 text-emerald-700"
    : "border-slate-200 bg-slate-100 text-slate-700";
}

function filtersForPage(page: number): PlatformAdminFilters {
  const filters: PlatformAdminFilters = {
    page,
    per_page: 15,
  };

  if (appliedSearch.value) {
    filters.search = appliedSearch.value;
  }

  if (selectedStatus.value !== "all") {
    filters.status = selectedStatus.value;
  }

  return filters;
}

async function loadAdmins(page = 1): Promise<void> {
  const version = ++requestVersion;

  isLoading.value = true;
  state.value = "loading";
  errorMessage.value = "";

  try {
    const result = await getPlatformAdmins(filtersForPage(page));

    if (version !== requestVersion) return;

    admins.value = result.items;
    summary.value = result.summary;
    pagination.value = result.pagination;
    state.value = "ready";
  } catch (error) {
    if (version !== requestVersion) return;

    admins.value = [];
    summary.value = null;
    pagination.value = null;

    if (isUnavailableError(error)) {
      state.value = "unavailable";
      errorMessage.value =
        "Admin Management backend endpoints (/api/platform/admins) are not available.";
    } else {
      state.value = "error";
      errorMessage.value =
        "Administrator accounts could not be loaded. Please try again.";

      notify.error("Administrator accounts could not be loaded.", {
        dedupeKey: "platform-admins-load",
        description: "Please try again.",
      });
    }
  } finally {
    if (version === requestVersion) {
      isLoading.value = false;
    }
  }
}

function submitSearch(): void {
  appliedSearch.value = searchInput.value.trim();
  void loadAdmins(1);
}

function clearFilters(): void {
  searchInput.value = "";
  appliedSearch.value = "";
  selectedStatus.value = "all";

  void loadAdmins(1);
}

function changePage(page: number): void {
  if (
    !pagination.value ||
    isLoading.value ||
    page < 1 ||
    page > pagination.value.last_page
  ) {
    return;
  }

  void loadAdmins(page);
}

// Create Admin
function resetCreateForm(): void {
  createForm.value = {
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    notes: "",
  };

  createErrors.value = {};
  createFeedback.value = "";
  showPassword.value = false;
  showConfirmPassword.value = false;
}

function openCreateDialog(): void {
  resetCreateForm();
  isCreateDialogOpen.value = true;
}

function validateAdminForm(form: {
  name: string;
  email: string;
}): {
  name?: string;
  email?: string;
} {
  const errors: {
    name?: string;
    email?: string;
  } = {};

  const trimmedName = form.name.trim();
  const trimmedEmail = form.email.trim();

  if (!trimmedName) {
    errors.name = "Full name is required.";
  } else if (trimmedName.length > 100) {
    errors.name = "Full name must be 100 characters or fewer.";
  }

  if (!trimmedEmail) {
    errors.email = "Email address is required.";
  } else if (!EMAIL_PATTERN.test(trimmedEmail)) {
    errors.email = "Please enter a valid email address.";
  } else if (trimmedEmail.length > 255) {
    errors.email = "Email address must be 255 characters or fewer.";
  }

  return errors;
}

function firstValidationMessage(value: unknown): string | undefined {
  if (Array.isArray(value) && typeof value[0] === "string") {
    return value[0];
  }

  return undefined;
}

function getValidationErrors(
  error: unknown,
): Record<string, unknown> {
  if (
    !axios.isAxiosError(error) ||
    error.response?.status !== 422
  ) {
    return {};
  }

  const errors = error.response.data?.errors;

  if (!errors || typeof errors !== "object") {
    return {};
  }

  return errors as Record<string, unknown>;
}

function extractCreateValidationErrors(
  error: unknown,
): CreateAdminErrors {
  const record = getValidationErrors(error);

  return {
    name: firstValidationMessage(record.name),
    email: firstValidationMessage(record.email),
    password: firstValidationMessage(record.password),
    password_confirmation: firstValidationMessage(
      record.password_confirmation,
    ),
    notes: firstValidationMessage(record.notes),
  };
}

async function handleCreateSubmit(): Promise<void> {
  if (isCreating.value) return;

  createFeedback.value = "";
  createErrors.value = validateAdminForm(createForm.value);

  const form = createForm.value;

  if (!form.password) {
    createErrors.value.password =
      "Temporary password is required.";
  } else if (form.password.length < 8) {
    createErrors.value.password =
      "Temporary password must be at least 8 characters.";
  } else if (form.password.length > 72) {
    createErrors.value.password =
      "Temporary password must be 72 characters or fewer.";
  }

  if (!form.password_confirmation) {
    createErrors.value.password_confirmation =
      "Please confirm the temporary password.";
  } else if (form.password !== form.password_confirmation) {
    createErrors.value.password_confirmation =
      "Passwords do not match.";
  }

  if (form.notes.trim().length > 500) {
    createErrors.value.notes =
      "Account information must be 500 characters or fewer.";
  }

  if (Object.keys(createErrors.value).length > 0) {
    createFeedback.value =
      "Please fix the highlighted fields before continuing.";

    return;
  }

  isCreating.value = true;

  try {
    await createPlatformAdmin({
      name: form.name.trim(),
      email: form.email.trim().toLowerCase(),
      password: form.password,
      password_confirmation: form.password_confirmation,
      ...(form.notes.trim()
        ? { notes: form.notes.trim() }
        : {}),
    });

    isCreateDialogOpen.value = false;

    notify.success("Platform Admin account created successfully.");

    await loadAdmins(1);
  } catch (error) {
    if (
      axios.isAxiosError(error) &&
      error.response?.status === 422
    ) {
      createErrors.value = extractCreateValidationErrors(error);

      createFeedback.value =
        "Please check the highlighted fields and try again.";
    } else {
      createFeedback.value =
        "The administrator account could not be created. Please try again.";
    }
  } finally {
    isCreating.value = false;
  }
}

// Edit Admin
function extractServerValidationErrors(
  error: unknown,
): EditAdminErrors {
  const record = getValidationErrors(error);

  return {
    name: firstValidationMessage(record.name),
    email: firstValidationMessage(record.email),
    notes: firstValidationMessage(record.notes),
  };
}

async function openViewDialog(
  admin: PlatformAdminAccount,
): Promise<void> {
  const version = ++viewRequestVersion;

  selectedAdmin.value = null;
  viewError.value = "";
  isViewLoading.value = true;
  isViewDialogOpen.value = true;

  try {
    const freshAdmin = await getPlatformAdmin(admin.id);

    if (version !== viewRequestVersion) return;

    selectedAdmin.value = freshAdmin;
  } catch (error) {
    if (version !== viewRequestVersion) return;

    if (isUnavailableError(error)) {
      viewError.value =
        "Unable to load administrator details: the backend endpoint is not available.";
    } else {
      viewError.value =
        "Administrator details could not be loaded. Please try again.";
    }
  } finally {
    if (version === viewRequestVersion) {
      isViewLoading.value = false;
    }
  }
}

function openEditDialog(admin: PlatformAdminAccount): void {
  selectedAdmin.value = admin;

  editForm.value = {
    name: admin.name,
    email: admin.email,
    notes: admin.notes ?? "",
  };

  editErrors.value = {};
  editFeedback.value = "";
  editFeedbackType.value = "error";
  isEditDialogOpen.value = true;
}

async function handleEditSubmit(): Promise<void> {
  if (!selectedAdmin.value || isUpdating.value) return;

  editFeedback.value = "";
  editErrors.value = validateAdminForm(editForm.value);

  if (editForm.value.notes.trim().length > 500) {
    editErrors.value.notes =
      "Account information must be 500 characters or fewer.";
  }

  if (Object.keys(editErrors.value).length > 0) {
    editFeedbackType.value = "error";
    editFeedback.value =
      "Please fix the highlighted fields before saving.";

    return;
  }

  isUpdating.value = true;

  try {
    await updatePlatformAdmin(selectedAdmin.value.id, {
      name: editForm.value.name.trim(),
      email: editForm.value.email.trim().toLowerCase(),
      notes: editForm.value.notes.trim() || null,
    });

    editFeedbackType.value = "success";
    editFeedback.value =
      "Administrator profile updated successfully.";

    isEditDialogOpen.value = false;

    notify.success("Administrator profile updated.");

    await loadAdmins(pagination.value?.current_page ?? 1);
  } catch (error) {
    editFeedbackType.value = "error";

    if (isUnavailableError(error)) {
      editFeedback.value =
        "Unable to update administrator: the backend endpoint is not available.";
    } else if (
      axios.isAxiosError(error) &&
      error.response?.status === 422
    ) {
      editErrors.value = extractServerValidationErrors(error);

      editFeedback.value =
        "Please check the administrator details and try again.";
    } else {
      editFeedback.value =
        "The administrator profile could not be updated. Please try again.";
    }
  } finally {
    isUpdating.value = false;
  }
}

// Activate / Deactivate / Delete Admin
function openConfirmDialog(
  admin: PlatformAdminAccount,
  action: ConfirmActionType,
): void {
  confirmTarget.value = admin;
  confirmAction.value = action;
  confirmError.value = "";
  isConfirmDialogOpen.value = true;
}

async function executeConfirmedAction(): Promise<void> {
  if (!confirmTarget.value || isConfirming.value) return;

  isConfirming.value = true;
  confirmError.value = "";

  try {
    if (confirmAction.value === "delete") {
      await deletePlatformAdmin(confirmTarget.value.id);

      notify.success("Administrator account deleted.");
    } else {
      const nextStatus: PlatformAdminStatus =
        confirmAction.value === "activate"
          ? "active"
          : "inactive";

      await updatePlatformAdminStatus(
        confirmTarget.value.id,
        nextStatus,
      );

      notify.success(`Administrator marked as ${nextStatus}.`);
    }

    isConfirmDialogOpen.value = false;

    await loadAdmins(pagination.value?.current_page ?? 1);
  } catch (error) {
    if (isUnavailableError(error)) {
      confirmError.value =
        "This action cannot be completed because the backend endpoint is not available.";
    } else {
      confirmError.value =
        "The requested action could not be completed. Please try again.";
    }
  } finally {
    isConfirming.value = false;
  }
}

watch(selectedStatus, (status, previousStatus) => {
  if (status !== previousStatus) {
    void loadAdmins(1);
  }
});

watch(isCreateDialogOpen, (open) => {
  if (!open) {
    resetCreateForm();
  }
});

onMounted(() => {
  void loadAdmins(1);
});
</script>

<template>
  <section
    class="space-y-7 pb-6"
    aria-labelledby="admin-management-title"
  >
    <!-- Page Header -->
    <div
      class="flex flex-col justify-between gap-5 lg:flex-row lg:items-center"
    >
      <div class="space-y-2">
        <div class="flex items-center gap-2">
          <span class="size-2 rounded-full bg-[#16A6E0]" />
          <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-[#2457B8]">
            Platform Access
          </p>
        </div>

        <div>
          <h1
            id="admin-management-title"
            class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-[30px]"
          >
            Admin Management
          </h1>

          <p class="mt-1.5 max-w-xl text-sm leading-6 text-slate-500">
            Manage administrator accounts, access permissions, and account status.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <Badge
          variant="outline"
          class="h-8 gap-1.5 rounded-full border-[#DCE9FA] bg-white px-3 text-xs font-medium text-[#2457B8]"
        >
          <span
            class="size-1.5 rounded-full"
            :class="
              state === 'ready'
                ? 'bg-emerald-500'
                : state === 'loading'
                  ? 'animate-pulse bg-amber-400'
                  : 'bg-slate-400'
            "
          />
          {{ dataBadgeLabel }}
        </Badge>

        <Button
          type="button"
          variant="outline"
          size="sm"
          class="h-9 gap-2 border-slate-200 bg-white px-3 text-slate-600 shadow-sm hover:border-[#B9CFF0] hover:bg-[#F8FBFF] hover:text-[#2457B8]"
          :disabled="isLoading"
          @click="loadAdmins(pagination?.current_page ?? 1)"
        >
          <LoaderCircle
            v-if="isLoading"
            class="size-4 animate-spin"
          />
          <RefreshCw v-else class="size-4" />
          Refresh
        </Button>

        <Button
          type="button"
          size="sm"
          class="h-9 gap-2 bg-[#2457B8] px-4 text-white shadow-sm shadow-[#2457B8]/15 transition-all hover:bg-[#172B67] hover:shadow-md"
          @click="openCreateDialog"
        >
          <Plus class="size-4" />
          Create Admin
        </Button>
      </div>
    </div>

    <!-- Summary -->
    <div
      class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
      :aria-busy="state === 'loading'"
    >
      <Card
        v-for="(metric, index) in summaryMetrics"
        :key="metric.label"
        class="group relative overflow-hidden gap-0 border-slate-200/80 bg-white py-0 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md"
      >
        <CardContent class="flex items-center justify-between gap-4 p-5">
          <div class="min-w-0">
            <p class="text-[13px] font-medium text-slate-500">
              {{ metric.label }}
            </p>

            <p class="mt-2 text-3xl font-bold tracking-tight text-[#172B67]">
              {{ metric.value }}
            </p>

            <p class="mt-1.5 text-xs leading-5 text-slate-400">
              {{ metric.description }}
            </p>
          </div>

          <div
            class="flex size-12 shrink-0 items-center justify-center rounded-2xl transition-transform duration-200 group-hover:scale-105"
            :class="
              index === 0
                ? 'bg-[#EAF1FF] text-[#2457B8]'
                : index === 1
                  ? 'bg-emerald-50 text-emerald-600'
                  : 'bg-slate-100 text-slate-500'
            "
          >
            <component
              :is="metric.icon"
              class="size-5"
              aria-hidden="true"
            />
          </div>
        </CardContent>

        <div
          class="absolute bottom-0 left-0 h-[2px] w-full opacity-0 transition-opacity group-hover:opacity-100"
          :class="
            index === 0
              ? 'bg-[#2457B8]'
              : index === 1
                ? 'bg-emerald-500'
                : 'bg-slate-400'
          "
        />
      </Card>
    </div>

    <!-- Account Policy -->
    <Alert class="rounded-xl border-[#DCE9FA] bg-[#F8FBFF] px-4 py-3 text-[#172B67]">
      <Info class="mt-0.5 size-4 text-[#2457B8]" />

      <AlertTitle class="text-sm font-semibold text-[#172B67]">
        Administrator account policy
      </AlertTitle>

      <AlertDescription
        class="mt-2 grid gap-3 text-xs leading-5 text-slate-500 sm:grid-cols-3"
      >
        <div class="flex items-start gap-2">
          <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-emerald-500" />
          <p>
            <span class="font-semibold text-emerald-700">Active</span>
            — Can access the platform workspace.
          </p>
        </div>

        <div class="flex items-start gap-2">
          <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-slate-400" />
          <p>
            <span class="font-semibold text-slate-700">Inactive</span>
            — Sign-in access is restricted.
          </p>
        </div>

        <div class="flex items-start gap-2">
          <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-[#2457B8]" />
          <p>
            <span class="font-semibold text-[#2457B8]">Reactivated</span>
            — Access is restored.
          </p>
        </div>
      </AlertDescription>
    </Alert>

    <!-- Search and Filter -->
    <Card class="gap-0 overflow-visible border-slate-200/80 bg-white py-0 shadow-sm">
      <CardContent class="p-4 sm:p-5">
        <div class="mb-4 flex flex-col gap-1">
          <h2 class="text-sm font-semibold text-[#172B67]">
            Administrator Accounts
          </h2>
          <p class="text-xs text-slate-400">
            Search and manage registered platform administrators.
          </p>
        </div>

        <form
          class="flex flex-col gap-3 lg:flex-row lg:items-center"
          role="search"
          @submit.prevent="submitSearch"
        >
          <div class="relative min-w-0 flex-1">
            <Search
              class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
            />

            <Input
              v-model="searchInput"
              class="h-10 border-slate-200 bg-slate-50/70 pl-10 text-sm shadow-none placeholder:text-slate-400 focus-visible:border-[#2457B8] focus-visible:bg-white focus-visible:ring-[#2457B8]/10"
              placeholder="Search by name or email..."
              aria-label="Search platform administrators"
              maxlength="100"
            />
          </div>

          <Select v-model="selectedStatus">
            <SelectTrigger
              class="h-10 w-full border-slate-200 bg-white text-sm shadow-none focus:ring-[#2457B8]/10 lg:w-[190px]"
              aria-label="Filter administrators by status"
            >
              <SelectValue placeholder="All statuses" />
            </SelectTrigger>

            <SelectContent>
              <SelectItem value="all">All statuses</SelectItem>
              <SelectItem value="active">Active</SelectItem>
              <SelectItem value="inactive">Inactive</SelectItem>
            </SelectContent>
          </Select>

          <div class="flex items-center gap-2">
            <Button
              type="submit"
              size="sm"
              class="h-10 flex-1 gap-2 bg-[#2457B8] px-5 text-white hover:bg-[#172B67] lg:flex-none"
              :disabled="isLoading"
            >
              <LoaderCircle v-if="isLoading" class="size-4 animate-spin" />
              <Search v-else class="size-4" />
              Search
            </Button>

            <Button
              v-if="hasFilters || searchInput"
              type="button"
              variant="outline"
              size="sm"
              class="h-10 gap-2 border-slate-200 px-3 text-slate-500 hover:bg-slate-50"
              :disabled="isLoading"
              @click="clearFilters"
            >
              <X class="size-4" />
              <span class="sm:inline">Clear</span>
            </Button>
          </div>
        </form>
      </CardContent>
    </Card>

    <!-- Administrator List -->
    <Card class="gap-0 overflow-hidden border-slate-200/80 bg-white py-0 shadow-sm">
      <CardHeader
        class="flex flex-col gap-3 border-b border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"
      >
        <div class="space-y-1">
          <CardTitle class="text-base font-semibold text-[#172B67]">
            Platform Administrators
          </CardTitle>

          <CardDescription class="text-xs">
            Manage administrator profiles and access permissions.
          </CardDescription>
        </div>

        <Badge
          variant="outline"
          class="w-fit gap-1.5 rounded-full border-[#DCE9FA] bg-[#F4F8FF] px-3 py-1 text-[11px] font-medium text-[#2457B8]"
        >
          <ShieldCheck class="size-3.5" />
          Platform Admin
        </Badge>
      </CardHeader>

      <CardContent class="p-0">
        <!-- Loading -->
        <div
          v-if="state === 'loading'"
          class="flex min-h-64 flex-col items-center justify-center gap-3 px-5 text-center"
          role="status"
          aria-live="polite"
        >
          <div class="flex size-11 items-center justify-center rounded-2xl bg-[#EAF1FF]">
            <LoaderCircle class="size-5 animate-spin text-[#2457B8]" />
          </div>

          <div>
            <p class="text-sm font-semibold text-[#172B67]">
              Loading administrators
            </p>
            <p class="mt-1 text-xs text-slate-400">
              Please wait while we retrieve the account data.
            </p>
          </div>
        </div>

        <!-- Unavailable -->
        <div
          v-else-if="state === 'unavailable'"
          class="p-4 sm:p-6"
        >
          <Alert class="border-[#DCE9FA] bg-[#F8FBFF] text-[#172B67]">
            <ShieldCheck class="size-4 text-[#2457B8]" />

            <AlertTitle>
              Admin Management API unavailable
            </AlertTitle>

            <AlertDescription class="mt-1 leading-6 text-slate-500">
              {{ errorMessage }}
            </AlertDescription>
          </Alert>
        </div>

        <!-- Error -->
        <Alert
          v-else-if="state === 'error'"
          variant="destructive"
          class="m-4 sm:m-6"
        >
          <AlertCircle class="size-4" />

          <AlertTitle>
            Unable to load administrators
          </AlertTitle>

          <AlertDescription class="flex flex-col items-start gap-3">
            <span>{{ errorMessage }}</span>

            <Button
              type="button"
              variant="outline"
              size="sm"
              @click="loadAdmins(pagination?.current_page ?? 1)"
            >
              <RefreshCw class="size-3.5" />
              Try again
            </Button>
          </AlertDescription>
        </Alert>

        <!-- Out of range -->
        <div
          v-else-if="isOutOfRange"
          class="flex min-h-64 flex-col items-center justify-center px-5 py-12 text-center"
        >
          <div class="mb-4 flex size-12 items-center justify-center rounded-2xl bg-[#EAF1FF] text-[#2457B8]">
            <UsersRound class="size-5" />
          </div>

          <h3 class="text-sm font-semibold text-[#172B67]">
            No administrators on this page
          </h3>

          <p class="mt-1.5 max-w-sm text-xs leading-5 text-slate-400">
            Administrator accounts exist, but there are no records on the current page.
          </p>

          <Button
            type="button"
            variant="outline"
            size="sm"
            class="mt-4"
            :disabled="isLoading"
            @click="loadAdmins(1)"
          >
            Return to page 1
          </Button>
        </div>

        <!-- Empty -->
        <div
          v-else-if="isEmpty"
          class="flex min-h-64 flex-col items-center justify-center px-5 py-12 text-center"
        >
          <div class="mb-4 flex size-12 items-center justify-center rounded-2xl bg-[#EAF1FF] text-[#2457B8]">
            <UsersRound class="size-5" />
          </div>

          <h3 class="text-sm font-semibold text-[#172B67]">
            {{ emptyTitle }}
          </h3>

          <p class="mt-1.5 max-w-sm text-xs leading-5 text-slate-400">
            {{ emptyDescription }}
          </p>

          <div class="mt-4 flex flex-wrap justify-center gap-2">
            <Button
              v-if="hasFilters"
              type="button"
              variant="outline"
              size="sm"
              @click="clearFilters"
            >
              Clear filters
            </Button>

            <Button
              type="button"
              size="sm"
              class="gap-1.5 bg-[#2457B8] text-white hover:bg-[#172B67]"
              @click="openCreateDialog"
            >
              <Plus class="size-4" />
              Create Admin
            </Button>
          </div>
        </div>

        <!-- Data -->
        <template v-else>
          <!-- Mobile List -->
          <div class="divide-y divide-slate-100 md:hidden">
            <article
              v-for="admin in admins"
              :key="admin.id"
              class="space-y-3.5 p-4 transition-colors hover:bg-slate-50/70"
            >
              <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#EAF1FF] text-sm font-bold text-[#2457B8]">
                  {{ admin.name.charAt(0).toUpperCase() }}
                </div>

                <div class="min-w-0 flex-1">
                  <div class="flex flex-wrap items-center gap-2">
                    <h3 class="break-words text-sm font-semibold text-[#172B67]">
                      {{ admin.name }}
                    </h3>

                    <Badge
                      variant="outline"
                      class="h-5 rounded-full px-2 text-[10px] capitalize"
                      :class="statusClasses(admin.status)"
                    >
                      {{ admin.status }}
                    </Badge>
                  </div>

                  <p class="mt-1 break-all text-xs text-slate-500">
                    {{ admin.email }}
                  </p>

                  <p class="mt-1.5 text-[11px] text-slate-400">
                    Created {{ formatCreatedAt(admin.created_at) }}
                  </p>
                </div>
              </div>

              <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  class="h-8 gap-1.5 border-slate-200 text-xs text-slate-600"
                  @click="openViewDialog(admin)"
                >
                  <Eye class="size-3.5" />
                  View
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  class="h-8 gap-1.5 border-slate-200 text-xs text-slate-600"
                  @click="openEditDialog(admin)"
                >
                  <Pencil class="size-3.5" />
                  Edit
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  class="h-8 gap-1.5 border-slate-200 text-xs text-slate-600"
                  @click="
                    openConfirmDialog(
                      admin,
                      admin.status === 'active' ? 'deactivate' : 'activate',
                    )
                  "
                >
                  <Power class="size-3.5" />
                  {{ admin.status === "active" ? "Deactivate" : "Activate" }}
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  class="h-8 gap-1.5 border-red-100 text-xs text-red-600 hover:border-red-200 hover:bg-red-50"
                  @click="openConfirmDialog(admin, 'delete')"
                >
                  <Trash2 class="size-3.5" />
                  Delete
                </Button>
              </div>
            </article>
          </div>

          <!-- Desktop Table -->
          <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[850px] text-left text-sm">
              <thead>
                <tr class="border-b border-slate-100 bg-slate-50/80">
                  <th class="px-5 py-3.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Administrator
                  </th>

                  <th class="px-5 py-3.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Email Address
                  </th>

                  <th class="px-5 py-3.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Status
                  </th>

                  <th class="px-5 py-3.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Created At
                  </th>

                  <th class="px-5 py-3.5 text-right text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    Actions
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-slate-100">
                <tr
                  v-for="admin in admins"
                  :key="admin.id"
                  class="group transition-colors hover:bg-[#F8FBFF]"
                >
                  <td class="px-5 py-4">
                    <div class="flex items-center gap-3">
                      <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#EAF1FF] text-xs font-bold text-[#2457B8]">
                        {{ admin.name.charAt(0).toUpperCase() }}
                      </div>

                      <span class="font-semibold text-[#172B67]">
                        {{ admin.name }}
                      </span>
                    </div>
                  </td>

                  <td class="px-5 py-4 text-slate-500">
                    {{ admin.email }}
                  </td>

                  <td class="px-5 py-4">
                    <Badge
                      variant="outline"
                      class="h-6 rounded-full px-2.5 text-[11px] font-medium capitalize"
                      :class="statusClasses(admin.status)"
                    >
                      <span
                        class="mr-1.5 size-1.5 rounded-full"
                        :class="
                          admin.status === 'active'
                            ? 'bg-emerald-500'
                            : 'bg-slate-400'
                        "
                      />
                      {{ admin.status }}
                    </Badge>
                  </td>

                  <td class="px-5 py-4 text-xs text-slate-500">
                    {{ formatCreatedAt(admin.created_at) }}
                  </td>

                  <td class="px-5 py-4">
                    <div class="flex items-center justify-end gap-1">
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8 rounded-lg text-slate-400 hover:bg-[#EAF1FF] hover:text-[#2457B8]"
                        aria-label="View administrator details"
                        title="View details"
                        @click="openViewDialog(admin)"
                      >
                        <Eye class="size-4" />
                      </Button>

                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8 rounded-lg text-slate-400 hover:bg-[#EAF1FF] hover:text-[#2457B8]"
                        aria-label="Edit administrator"
                        title="Edit administrator"
                        @click="openEditDialog(admin)"
                      >
                        <Pencil class="size-4" />
                      </Button>

                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8 rounded-lg text-slate-400 hover:bg-amber-50 hover:text-amber-600"
                        :aria-label="
                          admin.status === 'active'
                            ? 'Deactivate administrator'
                            : 'Activate administrator'
                        "
                        :title="
                          admin.status === 'active' ? 'Deactivate' : 'Activate'
                        "
                        @click="
                          openConfirmDialog(
                            admin,
                            admin.status === 'active' ? 'deactivate' : 'activate',
                          )
                        "
                      >
                        <Power class="size-4" />
                      </Button>

                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8 rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"
                        aria-label="Delete administrator"
                        title="Delete administrator"
                        @click="openConfirmDialog(admin, 'delete')"
                      >
                        <Trash2 class="size-4" />
                      </Button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <div
            v-if="pagination"
            class="flex flex-col gap-3 border-t border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"
          >
            <p class="text-xs text-slate-400" aria-live="polite">
              Showing page
              <span class="font-semibold text-slate-600">
                {{ pagination.current_page }}
              </span>
              of
              <span class="font-semibold text-slate-600">
                {{ pagination.last_page }}
              </span>
              <span class="mx-1 text-slate-300">·</span>
              {{ pagination.total }} administrators
            </p>

            <div class="flex items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-8 gap-1.5 border-slate-200 px-3 text-xs text-slate-600"
                :disabled="isLoading || pagination.current_page <= 1"
                @click="changePage(pagination.current_page - 1)"
              >
                <ChevronLeft class="size-3.5" />
                Previous
              </Button>

              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-8 gap-1.5 border-slate-200 px-3 text-xs text-slate-600"
                :disabled="
                  isLoading ||
                  pagination.current_page >= pagination.last_page
                "
                @click="changePage(pagination.current_page + 1)"
              >
                Next
                <ChevronRight class="size-3.5" />
              </Button>
            </div>
          </div>
        </template>
      </CardContent>
    </Card>

    <!-- Create Admin Dialog -->
    <Dialog v-model:open="isCreateDialogOpen">
      <DialogContent
        class="flex max-h-[90dvh] flex-col gap-0 overflow-hidden border-slate-200 p-0 shadow-2xl sm:max-w-lg"
        :show-close-button="!isCreating"
        @escape-key-down="isCreating && $event.preventDefault()"
        @interact-outside="isCreating && $event.preventDefault()"
      >
        <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5 pr-12">
          <div class="flex items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
              <Plus class="size-5" />
            </div>

            <div class="space-y-1">
              <DialogTitle class="text-base font-semibold text-[#172B67]">
                Create Platform Admin
              </DialogTitle>

              <DialogDescription class="text-xs">
                Add a new administrator account to the platform.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <form
          id="create-admin-form"
          class="flex min-h-0 flex-1 flex-col overflow-hidden"
          :aria-busy="isCreating"
          @submit.prevent="handleCreateSubmit"
        >
          <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-6 py-5">
            <Alert
              v-if="state === 'unavailable'"
              class="border-[#DCE9FA] bg-[#F8FBFF] text-[#172B67]"
              role="status"
            >
              <Info class="size-4 text-[#2457B8]" />
              <AlertTitle>Backend API unavailable</AlertTitle>
              <AlertDescription class="text-xs leading-5 text-slate-500">
                Admin Management endpoints are not available.
              </AlertDescription>
            </Alert>

            <div class="space-y-1.5">
              <Label for="create-admin-name" class="text-xs font-semibold text-slate-700">
                Full Name
              </Label>

              <Input
                id="create-admin-name"
                v-model="createForm.name"
                placeholder="Enter administrator full name"
                maxlength="100"
                autocomplete="name"
                :disabled="isCreating"
                :aria-invalid="Boolean(createErrors.name)"
                class="h-10 border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
              />

              <p v-if="createErrors.name" class="text-xs text-destructive">
                {{ createErrors.name }}
              </p>
            </div>

            <div class="space-y-1.5">
              <Label for="create-admin-email" class="text-xs font-semibold text-slate-700">
                Email Address
              </Label>

              <Input
                id="create-admin-email"
                v-model="createForm.email"
                type="email"
                placeholder="admin@senvara.com"
                maxlength="255"
                autocomplete="email"
                :disabled="isCreating"
                :aria-invalid="Boolean(createErrors.email)"
                class="h-10 border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
              />

              <p v-if="createErrors.email" class="text-xs text-destructive">
                {{ createErrors.email }}
              </p>
            </div>

            <div class="space-y-1.5">
              <Label for="create-admin-password" class="text-xs font-semibold text-slate-700">
                Temporary Password
              </Label>

              <div class="relative">
                <Input
                  id="create-admin-password"
                  v-model="createForm.password"
                  :type="showPassword ? 'text' : 'password'"
                  placeholder="Enter temporary password"
                  autocomplete="new-password"
                  maxlength="72"
                  class="h-10 border-slate-200 pr-10 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
                  :disabled="isCreating"
                  :aria-invalid="Boolean(createErrors.password)"
                />

                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  class="absolute right-0 top-0 size-10 text-slate-400 hover:text-[#2457B8]"
                  :disabled="isCreating"
                  :aria-label="showPassword ? 'Hide password' : 'Show password'"
                  @click="showPassword = !showPassword"
                >
                  <EyeOff v-if="showPassword" class="size-4" />
                  <Eye v-else class="size-4" />
                </Button>
              </div>

              <p v-if="createErrors.password" class="text-xs text-destructive">
                {{ createErrors.password }}
              </p>
              <p v-else class="text-[11px] text-slate-400">
                Use at least 8 characters.
              </p>
            </div>

            <div class="space-y-1.5">
              <Label for="create-admin-password-confirmation" class="text-xs font-semibold text-slate-700">
                Confirm Password
              </Label>

              <div class="relative">
                <Input
                  id="create-admin-password-confirmation"
                  v-model="createForm.password_confirmation"
                  :type="showConfirmPassword ? 'text' : 'password'"
                  placeholder="Confirm temporary password"
                  autocomplete="new-password"
                  maxlength="72"
                  class="h-10 border-slate-200 pr-10 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
                  :disabled="isCreating"
                  :aria-invalid="Boolean(createErrors.password_confirmation)"
                />

                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  class="absolute right-0 top-0 size-10 text-slate-400 hover:text-[#2457B8]"
                  :disabled="isCreating"
                  :aria-label="showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'"
                  @click="showConfirmPassword = !showConfirmPassword"
                >
                  <EyeOff v-if="showConfirmPassword" class="size-4" />
                  <Eye v-else class="size-4" />
                </Button>
              </div>

              <p v-if="createErrors.password_confirmation" class="text-xs text-destructive">
                {{ createErrors.password_confirmation }}
              </p>
            </div>

            <div class="space-y-2">
              <Label class="text-xs font-semibold text-slate-700">
                Account Role
              </Label>

              <div class="flex items-center justify-between rounded-xl border border-[#DCE9FA] bg-[#F8FBFF] px-3.5 py-3">
                <div class="flex items-center gap-2.5">
                  <div class="flex size-8 items-center justify-center rounded-lg bg-[#EAF1FF] text-[#2457B8]">
                    <ShieldCheck class="size-4" />
                  </div>

                  <div>
                    <p class="text-xs font-semibold text-[#172B67]">
                      Platform Admin
                    </p>
                    <p class="text-[10px] text-slate-400">
                      Fixed account role
                    </p>
                  </div>
                </div>

                <Badge variant="outline" class="border-[#DCE9FA] bg-white text-[10px] text-[#2457B8]">
                  Protected
                </Badge>
              </div>
            </div>

            <div class="space-y-1.5">
              <Label for="create-admin-notes" class="text-xs font-semibold text-slate-700">
                Account Information
                <span class="font-normal text-slate-400">(Optional)</span>
              </Label>

              <Textarea
                id="create-admin-notes"
                v-model="createForm.notes"
                placeholder="Department, responsibility, or onboarding notes..."
                rows="3"
                maxlength="500"
                class="resize-none border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
                :disabled="isCreating"
                :aria-invalid="Boolean(createErrors.notes)"
              />

              <p v-if="createErrors.notes" class="text-xs text-destructive">
                {{ createErrors.notes }}
              </p>
            </div>

            <Alert
              v-if="createFeedback"
              class="border-red-200 bg-red-50 text-red-700"
              role="alert"
            >
              <AlertCircle class="size-4" />
              <AlertDescription class="text-xs">
                {{ createFeedback }}
              </AlertDescription>
            </Alert>
          </div>

          <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
            <Button
              type="button"
              variant="outline"
              class="border-slate-200"
              :disabled="isCreating"
              @click="isCreateDialogOpen = false"
            >
              Cancel
            </Button>

            <Button
              type="submit"
              form="create-admin-form"
              class="gap-2 bg-[#2457B8] text-white hover:bg-[#172B67]"
              :disabled="isCreating"
            >
              <LoaderCircle v-if="isCreating" class="size-4 animate-spin" />
              <Plus v-else class="size-4" />
              {{ isCreating ? "Creating..." : "Create Admin" }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <!-- Edit Admin Dialog -->
    <Dialog v-model:open="isEditDialogOpen">
      <DialogContent
        class="flex max-h-[90dvh] flex-col gap-0 overflow-hidden border-slate-200 p-0 shadow-2xl sm:max-w-lg"
        :show-close-button="!isUpdating"
        @escape-key-down="isUpdating && $event.preventDefault()"
        @interact-outside="isUpdating && $event.preventDefault()"
      >
        <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5 pr-12">
          <div class="flex items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
              <Pencil class="size-5" />
            </div>

            <div class="space-y-1">
              <DialogTitle class="text-base font-semibold text-[#172B67]">
                Edit Administrator
              </DialogTitle>

              <DialogDescription class="text-xs">
                Update administrator profile information.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <form
          id="edit-admin-form"
          class="flex min-h-0 flex-1 flex-col overflow-hidden"
          :aria-busy="isUpdating"
          @submit.prevent="handleEditSubmit"
        >
          <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-6 py-5">
            <div class="space-y-1.5">
              <Label for="edit-admin-name" class="text-xs font-semibold text-slate-700">
                Full Name
              </Label>

              <Input
                id="edit-admin-name"
                v-model="editForm.name"
                maxlength="100"
                :disabled="isUpdating"
                :aria-invalid="Boolean(editErrors.name)"
                class="h-10 border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
              />

              <p v-if="editErrors.name" class="text-xs text-destructive">
                {{ editErrors.name }}
              </p>
            </div>

            <div class="space-y-1.5">
              <Label for="edit-admin-email" class="text-xs font-semibold text-slate-700">
                Email Address
              </Label>

              <Input
                id="edit-admin-email"
                v-model="editForm.email"
                type="email"
                maxlength="255"
                :disabled="isUpdating"
                :aria-invalid="Boolean(editErrors.email)"
                class="h-10 border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
              />

              <p v-if="editErrors.email" class="text-xs text-destructive">
                {{ editErrors.email }}
              </p>
            </div>

            <div class="space-y-2">
              <Label class="text-xs font-semibold text-slate-700">
                Account Role
              </Label>

              <div class="flex items-center gap-2.5 rounded-xl border border-[#DCE9FA] bg-[#F8FBFF] px-3.5 py-3">
                <div class="flex size-8 items-center justify-center rounded-lg bg-[#EAF1FF] text-[#2457B8]">
                  <ShieldCheck class="size-4" />
                </div>

                <div>
                  <p class="text-xs font-semibold text-[#172B67]">
                    Platform Admin
                  </p>
                  <p class="text-[10px] text-slate-400">
                    Role cannot be changed
                  </p>
                </div>
              </div>
            </div>

            <div class="space-y-1.5">
              <Label for="edit-admin-notes" class="text-xs font-semibold text-slate-700">
                Account Information
                <span class="font-normal text-slate-400">(Optional)</span>
              </Label>

              <Textarea
                id="edit-admin-notes"
                v-model="editForm.notes"
                placeholder="Department, responsibility, or onboarding notes..."
                rows="4"
                maxlength="500"
                class="resize-none border-slate-200 text-sm focus-visible:border-[#2457B8] focus-visible:ring-[#2457B8]/10"
                :disabled="isUpdating"
                :aria-invalid="Boolean(editErrors.notes)"
              />

              <p v-if="editErrors.notes" class="text-xs text-destructive">
                {{ editErrors.notes }}
              </p>
            </div>

            <Alert
              v-if="editFeedback"
              :class="
                editFeedbackType === 'error'
                  ? 'border-red-200 bg-red-50 text-red-700'
                  : 'border-emerald-200 bg-emerald-50 text-emerald-700'
              "
              :role="editFeedbackType === 'error' ? 'alert' : 'status'"
            >
              <AlertDescription class="text-xs">
                {{ editFeedback }}
              </AlertDescription>
            </Alert>
          </div>

          <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
            <Button
              type="button"
              variant="outline"
              class="border-slate-200"
              :disabled="isUpdating"
              @click="isEditDialogOpen = false"
            >
              Cancel
            </Button>

            <Button
              type="submit"
              form="edit-admin-form"
              class="gap-2 bg-[#2457B8] text-white hover:bg-[#172B67]"
              :disabled="isUpdating"
            >
              <LoaderCircle v-if="isUpdating" class="size-4 animate-spin" />
              <Pencil v-else class="size-4" />
              {{ isUpdating ? "Saving..." : "Save Changes" }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <!-- View Details Dialog -->
    <Dialog v-model:open="isViewDialogOpen">
      <DialogContent
        class="flex max-h-[90dvh] flex-col gap-0 overflow-hidden border-slate-200 p-0 shadow-2xl sm:max-w-md"
      >
        <DialogHeader class="shrink-0 border-b border-slate-100 px-6 py-5 pr-12">
          <div class="flex items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF] text-[#2457B8]">
              <Eye class="size-5" />
            </div>

            <div class="space-y-1">
              <DialogTitle class="text-base font-semibold text-[#172B67]">
                Administrator Details
              </DialogTitle>

              <DialogDescription class="text-xs">
                Read-only account information.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-6 py-5">
          <div
            v-if="isViewLoading"
            class="flex min-h-40 flex-col items-center justify-center gap-3 text-center"
            role="status"
            aria-live="polite"
          >
            <div class="flex size-10 items-center justify-center rounded-xl bg-[#EAF1FF]">
              <LoaderCircle class="size-5 animate-spin text-[#2457B8]" />
            </div>

            <p class="text-xs text-slate-500">
              Loading administrator details...
            </p>
          </div>

          <Alert v-else-if="viewError" variant="destructive">
            <AlertCircle class="size-4" />
            <AlertTitle>Unable to load details</AlertTitle>
            <AlertDescription class="text-xs leading-5">
              {{ viewError }}
            </AlertDescription>
          </Alert>

          <div v-else-if="selectedAdmin" class="space-y-5">
            <div class="flex items-center gap-3 rounded-xl border border-slate-100 bg-slate-50/70 p-4">
              <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-[#EAF1FF] text-lg font-bold text-[#2457B8]">
                {{ selectedAdmin.name.charAt(0).toUpperCase() }}
              </div>

              <div class="min-w-0 flex-1">
                <h3 class="break-words text-sm font-semibold text-[#172B67]">
                  {{ selectedAdmin.name }}
                </h3>
                <p class="mt-1 break-all text-xs text-slate-500">
                  {{ selectedAdmin.email }}
                </p>
              </div>
            </div>

            <dl class="space-y-4">
              <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-3">
                <dt class="text-xs text-slate-400">
                  Account Role
                </dt>
                <dd class="text-right text-xs font-medium text-[#172B67]">
                  Platform Admin
                </dd>
              </div>

              <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                <dt class="text-xs text-slate-400">
                  Account Status
                </dt>
                <dd>
                  <Badge
                    variant="outline"
                    class="rounded-full px-2.5 text-[10px] capitalize"
                    :class="statusClasses(selectedAdmin.status)"
                  >
                    {{ selectedAdmin.status }}
                  </Badge>
                </dd>
              </div>

              <div class="space-y-1.5 border-b border-slate-100 pb-3">
                <dt class="text-xs text-slate-400">
                  Account Information
                </dt>
                <dd class="whitespace-pre-wrap wrap-break-word text-xs leading-6 text-slate-700">
                  {{ selectedAdmin.notes || "No additional information." }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-xs text-slate-400">
                  Created At
                </dt>
                <dd class="text-right text-xs font-medium text-slate-600">
                  {{ formatCreatedAt(selectedAdmin.created_at) }}
                </dd>
              </div>
            </dl>
          </div>
        </div>

        <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
          <Button
            type="button"
            variant="outline"
            class="w-full border-slate-200 sm:w-auto"
            @click="isViewDialogOpen = false"
          >
            Close
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Confirmation Dialog -->
    <AlertDialog v-model:open="isConfirmDialogOpen">
      <AlertDialogContent class="gap-0 overflow-hidden rounded-2xl border-slate-200 p-0 shadow-2xl sm:max-w-md">
        <div class="p-6">
          <div
            class="mb-4 flex size-11 items-center justify-center rounded-xl"
            :class="
              confirmAction === 'delete'
                ? 'bg-red-50 text-red-600'
                : confirmAction === 'activate'
                  ? 'bg-emerald-50 text-emerald-600'
                  : 'bg-amber-50 text-amber-600'
            "
          >
            <Trash2 v-if="confirmAction === 'delete'" class="size-5" />
            <CircleCheck v-else-if="confirmAction === 'activate'" class="size-5" />
            <Power v-else class="size-5" />
          </div>

          <AlertDialogTitle class="text-base font-semibold text-[#172B67]">
            {{ confirmTitle }}
          </AlertDialogTitle>

          <AlertDialogDescription class="mt-2 text-sm leading-6 text-slate-500">
            {{ confirmDescription }}
          </AlertDialogDescription>

          <Alert
            v-if="confirmError"
            variant="destructive"
            class="mt-4"
          >
            <AlertDescription class="text-xs">
              {{ confirmError }}
            </AlertDescription>
          </Alert>
        </div>

        <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-4 sm:flex-row sm:justify-end">
          <AlertDialogCancel
            class="mt-0 border-slate-200 bg-white"
            :disabled="isConfirming"
          >
            Cancel
          </AlertDialogCancel>

          <AlertDialogAction
            :class="
              confirmAction === 'delete'
                ? 'bg-red-600 text-white hover:bg-red-700'
                : confirmAction === 'activate'
                  ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                  : 'bg-[#2457B8] text-white hover:bg-[#172B67]'
            "
            :disabled="isConfirming"
            @click.prevent="executeConfirmedAction"
          >
            <LoaderCircle
              v-if="isConfirming"
              class="mr-1.5 size-4 animate-spin"
            />

            {{
              confirmAction === "delete"
                ? "Delete Admin"
                : confirmAction === "activate"
                  ? "Activate"
                  : "Deactivate"
            }}
          </AlertDialogAction>
        </div>
      </AlertDialogContent>
    </AlertDialog>
  </section>
</template>
