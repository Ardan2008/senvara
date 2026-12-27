<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import axios from 'axios'
import {
  AlertCircle,
  Building2,
  ChevronLeft,
  ChevronRight,
  Eye,
  LoaderCircle,
  Power,
  RefreshCw,
  Search,
  X,
} from 'lucide-vue-next'

import type { PlatformPresentationRole } from '@/components/platform/platformPresentation'
import {
  getPlatformBusinessAccounts,
  getPlatformBusinessAccountDetails,
  updatePlatformBusinessAccountStatus,
} from '@/services/platformBusinessAccounts'

import type {
  BusinessAccount,
  BusinessAccountDetail,
  BusinessAccountFilters,
  BusinessAccountStatus,
  PaginatedBusinessAccounts,
} from '@/types/platformBusinessAccount'

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'

import { useNotification } from '@/composables/useNotification'

type PageState = 'loading' | 'ready' | 'unavailable' | 'error'
type StatusSelection = 'all' | BusinessAccountStatus

const authStore = useAuthStore()

const role = computed<PlatformPresentationRole>(() => {
  return authStore.user?.role === 'platform_owner'
    ? 'platform_owner'
    : 'platform_admin'
})

const isAdmin = computed(() => role.value === 'platform_admin')

const pageDescription = computed(() => isAdmin.value
  ? 'View Business Owner account information and business activity summaries.'
  : 'Manage Business Owner account status and review business account information.')

const notify = useNotification()

const accounts = ref<BusinessAccount[]>([])
const pagination = ref<PaginatedBusinessAccounts['pagination'] | null>(null)
const state = ref<PageState>('loading')
const errorMessage = ref('')
const searchInput = ref('')
const appliedSearch = ref('')
const selectedStatus = ref<StatusSelection>('all')
const isLoading = ref(false)

const selectedAccount = ref<BusinessAccountDetail | null>(null)
const isDetailOpen = ref(false)
const isDetailLoading = ref(false)
const detailError = ref('')

const pendingAccount = ref<BusinessAccount | null>(null)
const isStatusDialogOpen = ref(false)
const isUpdatingStatus = ref(false)

let requestVersion = 0
let detailRequestVersion = 0

const hasFilters = computed(() => (
  appliedSearch.value.length > 0 || selectedStatus.value !== 'all'
))

const isOutOfRange = computed(() => (
  state.value === 'ready'
  && accounts.value.length === 0
  && (pagination.value?.total ?? 0) > 0
))

const isEmpty = computed(() => (
  state.value === 'ready'
  && accounts.value.length === 0
  && pagination.value?.total === 0
))

const emptyTitle = computed(() => (
  hasFilters.value ? 'No matching business accounts' : 'No business accounts yet'
))

const emptyDescription = computed(() => hasFilters.value
  ? 'Try a different name or status filter.'
  : 'Business Owner accounts will appear here when available.')

const dataBadgeLabel = computed(() => {
  if (state.value === 'ready') return 'Account metadata'
  if (state.value === 'loading') return 'Loading'
  if (state.value === 'error') return 'Service error'
  return 'Not connected'
})

const nextStatus = computed<BusinessAccountStatus>(() => (
  pendingAccount.value?.status === 'active' ? 'inactive' : 'active'
))

const statusActionLabel = computed(() => (
  nextStatus.value === 'active' ? 'Activate' : 'Deactivate'
))

const statusDialogTitle = computed(() => (
  nextStatus.value === 'active'
    ? 'Activate business account?'
    : 'Deactivate business account?'
))

const statusDialogDescription = computed(() => {
  if (!pendingAccount.value) return ''

  return nextStatus.value === 'inactive'
    ? `Are you sure you want to deactivate ${pendingAccount.value.display_name}? The account will no longer be able to log in.`
    : `Are you sure you want to reactivate ${pendingAccount.value.display_name}?`
})

function formatRegisteredAt(value: string): string {
  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return 'Registration date unavailable'
  }

  return new Intl.DateTimeFormat('en-US', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  }).format(date)
}

function statusClasses(status: BusinessAccountStatus): string {
  return status === 'active'
    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
    : 'border-slate-200 bg-slate-100 text-slate-700'
}

function filtersForPage(page: number): BusinessAccountFilters {
  const filters: BusinessAccountFilters = {
    page,
    per_page: 15,
  }

  if (appliedSearch.value) {
    filters.search = appliedSearch.value
  }

  if (selectedStatus.value !== 'all') {
    filters.status = selectedStatus.value
  }

  return filters
}

async function loadAccounts(page = 1): Promise<void> {
  const version = ++requestVersion

  isLoading.value = true
  state.value = 'loading'
  errorMessage.value = ''

  try {
    const result = await getPlatformBusinessAccounts(filtersForPage(page))

    if (version !== requestVersion) return

    accounts.value = result.items
    pagination.value = result.pagination
    state.value = 'ready'
  } catch (error) {
    if (version !== requestVersion) return

    accounts.value = []
    pagination.value = null

    if (
      axios.isAxiosError(error)
      && [404, 501].includes(error.response?.status ?? 0)
    ) {
      state.value = 'unavailable'
      errorMessage.value = 'Business Accounts data is currently unavailable.'
    } else {
      state.value = 'error'
      errorMessage.value = 'Business Accounts could not be loaded. Please try again.'

      notify.error('Business Accounts could not be loaded.', {
        dedupeKey: 'platform-business-accounts-load',
        description: 'Please try again.',
      })
    }
  } finally {
    if (version === requestVersion) {
      isLoading.value = false
    }
  }
}

function submitSearch(): void {
  appliedSearch.value = searchInput.value.trim()
  void loadAccounts(1)
}

function clearFilters(): void {
  const statusWillChange = selectedStatus.value !== 'all'

  searchInput.value = ''
  appliedSearch.value = ''
  selectedStatus.value = 'all'

  if (!statusWillChange) {
    void loadAccounts(1)
  }
}

function changePage(page: number): void {
  if (
    !pagination.value
    || isLoading.value
    || page < 1
    || page > pagination.value.last_page
  ) {
    return
  }

  void loadAccounts(page)
}

async function openAccountDetails(account: BusinessAccount): Promise<void> {
  const version = ++detailRequestVersion

  isDetailOpen.value = true
  isDetailLoading.value = true
  detailError.value = ''
  selectedAccount.value = null

  try {
    const result = await getPlatformBusinessAccountDetails(account.id)

    if (version !== detailRequestVersion) return

    selectedAccount.value = result
  } catch {
    if (version !== detailRequestVersion) return

    detailError.value = 'Business account details could not be loaded. Please try again.'

    notify.error('Unable to load business account details.', {
      dedupeKey: 'platform-business-account-detail',
      description: 'Please try again.',
    })
  } finally {
    if (version === detailRequestVersion) {
      isDetailLoading.value = false
    }
  }
}

function openStatusConfirmation(account: BusinessAccount): void {
  if (isAdmin.value || isUpdatingStatus.value) return

  pendingAccount.value = account
  isStatusDialogOpen.value = true
}

function closeStatusConfirmation(): void {
  if (isUpdatingStatus.value) return

  isStatusDialogOpen.value = false
  pendingAccount.value = null
}

async function confirmStatusChange(): Promise<void> {
  const account = pendingAccount.value

  if (!account || isAdmin.value || isUpdatingStatus.value) return

  const targetStatus: BusinessAccountStatus = (
    account.status === 'active' ? 'inactive' : 'active'
  )

  isUpdatingStatus.value = true

  try {
    const updatedAccount = await updatePlatformBusinessAccountStatus(
      account.id,
      targetStatus,
    )

    accounts.value = accounts.value.map((item) => (
      item.id === updatedAccount.id
        ? {
            ...item,
            status: updatedAccount.status,
            display_name: updatedAccount.display_name,
            registered_at: updatedAccount.registered_at,
          }
        : item
    ))

    if (selectedAccount.value?.id === updatedAccount.id) {
      selectedAccount.value = updatedAccount
    }

    isStatusDialogOpen.value = false
    pendingAccount.value = null

    notify.success(
      targetStatus === 'active'
        ? 'Business account activated successfully.'
        : 'Business account deactivated successfully.',
    )

    await loadAccounts(pagination.value?.current_page ?? 1)
  } catch (error) {
    if (
      axios.isAxiosError(error)
      && error.response?.status === 404
    ) {
      notify.error('Business account could not be found.', {
        description: 'The account may have been changed or removed.',
      })
    } else {
      notify.error('Business account status could not be updated.', {
        description: 'Please try again.',
      })
    }
  } finally {
    isUpdatingStatus.value = false
  }
}

watch(selectedStatus, (status, previousStatus) => {
  if (status !== previousStatus) {
    void loadAccounts(1)
  }
})

onMounted(() => {
  void loadAccounts(1)
})
</script>


<template>
  <section class="space-y-6 sm:space-y-7" aria-labelledby="business-accounts-title">
    <!-- Page heading -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="min-w-0">
        <div class="mb-2 flex items-center gap-2">
          <span class="size-1.5 rounded-full bg-[#16A6E0]" />
          <p class="text-[11px] font-bold uppercase tracking-[1.6px] text-[#2457B8]">
            Platform Directory
          </p>
        </div>

        <h1
          id="business-accounts-title"
          class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-[28px]"
        >
          Business Accounts
        </h1>

        <p class="mt-1.5 max-w-2xl text-sm leading-6 text-slate-500">
          {{ pageDescription }}
        </p>
      </div>

      <div class="flex shrink-0 items-center gap-2">
        <Badge
          v-if="isAdmin"
          variant="outline"
          class="rounded-full border-blue-200 bg-blue-50 px-3 py-1 text-[11px] font-semibold text-blue-700"
        >
          Read-only access
        </Badge>

        <Badge
          variant="outline"
          class="rounded-full border-slate-200 bg-white px-3 py-1 text-[11px] font-medium text-slate-600"
        >
          <span
            class="mr-1.5 size-1.5 rounded-full"
            :class="{
              'bg-emerald-500': state === 'ready',
              'bg-amber-400': state === 'loading',
              'bg-red-500': state === 'error',
              'bg-slate-400': state === 'unavailable',
            }"
          />
          {{ dataBadgeLabel }}
        </Badge>
      </div>
    </div>

    <!-- Search and filters -->
    <Card class="overflow-hidden rounded-xl border-slate-200/80 shadow-sm shadow-slate-200/30">
      <CardHeader class="space-y-1 px-5 pb-4 pt-5 sm:px-6">
        <CardTitle class="text-base font-semibold tracking-tight text-[#172B67]">
          Find business accounts
        </CardTitle>

        <CardDescription class="text-xs leading-5 text-slate-500">
          Search by business name or narrow down the results by account status.
        </CardDescription>
      </CardHeader>

      <CardContent class="px-5 pb-5 sm:px-6">
        <form
          class="grid gap-2.5 sm:grid-cols-[minmax(0,1fr)_190px_auto_auto]"
          role="search"
          @submit.prevent="submitSearch"
        >
          <div class="relative min-w-0">
            <Search
              class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400"
              aria-hidden="true"
            />

            <Input
              v-model="searchInput"
              class="h-10 rounded-lg border-slate-200 bg-slate-50/50 pl-10 text-sm shadow-none transition-colors placeholder:text-slate-400 focus-visible:border-[#8CB8E8] focus-visible:bg-white focus-visible:ring-2 focus-visible:ring-[#2457B8]/10"
              placeholder="Search business name..."
              aria-label="Search business accounts by name"
              maxlength="100"
            />
          </div>

          <Select v-model="selectedStatus">
            <SelectTrigger
              class="h-10 w-full rounded-lg border-slate-200 bg-slate-50/50 text-sm shadow-none focus:ring-2 focus:ring-[#2457B8]/10"
              aria-label="Filter business accounts by status"
            >
              <SelectValue placeholder="All statuses" />
            </SelectTrigger>

            <SelectContent>
              <SelectItem value="all">All statuses</SelectItem>
              <SelectItem value="active">Active</SelectItem>
              <SelectItem value="inactive">Inactive</SelectItem>
            </SelectContent>
          </Select>

          <Button
            type="submit"
            class="h-10 rounded-lg bg-[#2457B8] px-4 text-sm font-medium text-white shadow-sm shadow-blue-900/10 transition-all hover:bg-[#1B438F] focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
            :disabled="isLoading"
          >
            <LoaderCircle
              v-if="isLoading"
              class="size-4 animate-spin"
              aria-hidden="true"
            />
            <Search v-else class="size-4" aria-hidden="true" />
            Search
          </Button>

          <Button
            v-if="hasFilters || searchInput"
            type="button"
            variant="outline"
            class="h-10 rounded-lg border-slate-200 px-3 text-sm text-slate-600 hover:bg-slate-50 hover:text-slate-900"
            :disabled="isLoading"
            @click="clearFilters"
          >
            <X class="size-4" aria-hidden="true" />
            Clear
          </Button>
        </form>
      </CardContent>
    </Card>

    <!-- Business accounts -->
    <Card class="overflow-hidden rounded-xl border-slate-200/80 shadow-sm shadow-slate-200/30">
      <CardHeader
        class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
      >
        <div class="flex min-w-0 items-center gap-3">
          <div class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-blue-100 bg-blue-50 text-[#2457B8]">
            <Building2 class="size-[18px]" aria-hidden="true" />
          </div>

          <div class="min-w-0">
            <CardTitle class="text-base font-semibold tracking-tight text-[#172B67]">
              Business Owners
            </CardTitle>

            <CardDescription class="mt-0.5 text-xs">
              Account information and business activity.
            </CardDescription>
          </div>
        </div>

        <Button
          type="button"
          variant="outline"
          size="sm"
          class="h-9 w-fit rounded-lg border-slate-200 px-3 text-xs font-medium text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
          :disabled="isLoading"
          @click="loadAccounts(pagination?.current_page ?? 1)"
        >
          <RefreshCw
            class="size-3.5"
            :class="isLoading && 'animate-spin'"
            aria-hidden="true"
          />
          Refresh
        </Button>
      </CardHeader>

      <CardContent class="p-0">
        <!-- Loading -->
        <div
          v-if="state === 'loading'"
          class="flex min-h-64 flex-col items-center justify-center gap-3 px-5 text-center"
          role="status"
          aria-live="polite"
        >
          <div class="flex size-11 items-center justify-center rounded-full bg-blue-50">
            <LoaderCircle class="size-5 animate-spin text-[#2457B8]" aria-hidden="true" />
          </div>

          <div>
            <p class="text-sm font-semibold text-slate-700">
              Loading business accounts
            </p>
            <p class="mt-1 text-xs text-slate-400">
              Please wait while we retrieve the data.
            </p>
          </div>
        </div>

        <!-- Unavailable -->
        <Alert
          v-else-if="state === 'unavailable'"
          class="m-5 rounded-xl border-blue-100 bg-blue-50/50 text-[#172B67] sm:m-6"
        >
          <Building2 class="size-4 text-[#2457B8]" aria-hidden="true" />

          <AlertTitle class="text-sm font-semibold">
            Business account data is unavailable
          </AlertTitle>

          <AlertDescription class="mt-1 text-xs leading-5 text-slate-600">
            {{ errorMessage }}
          </AlertDescription>
        </Alert>

        <!-- Error -->
        <Alert
          v-else-if="state === 'error'"
          variant="destructive"
          class="m-5 rounded-xl sm:m-6"
        >
          <AlertCircle class="size-4" aria-hidden="true" />

          <AlertTitle class="text-sm font-semibold">
            Unable to load business accounts
          </AlertTitle>

          <AlertDescription class="flex flex-col items-start gap-3 text-xs leading-5">
            <span>{{ errorMessage }}</span>

            <Button
              type="button"
              variant="outline"
              size="sm"
              class="h-8 rounded-lg"
              @click="loadAccounts(pagination?.current_page ?? 1)"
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
          <div class="mb-4 flex size-12 items-center justify-center rounded-2xl border border-blue-100 bg-blue-50 text-[#2457B8]">
            <Building2 class="size-5" aria-hidden="true" />
          </div>

          <h2 class="text-sm font-semibold text-[#172B67]">
            No accounts on this page
          </h2>

          <p class="mt-1.5 max-w-sm text-xs leading-5 text-slate-500">
            Business accounts exist, but none are available on the current page.
            Return to page 1 to continue browsing.
          </p>

          <Button
            type="button"
            variant="outline"
            size="sm"
            class="mt-4 h-9 rounded-lg border-slate-200 text-xs"
            :disabled="isLoading"
            @click="loadAccounts(1)"
          >
            Return to page 1
          </Button>
        </div>

        <!-- Empty -->
        <div
          v-else-if="isEmpty"
          class="flex min-h-64 flex-col items-center justify-center px-5 py-12 text-center"
        >
          <div class="mb-4 flex size-12 items-center justify-center rounded-2xl border border-blue-100 bg-blue-50 text-[#2457B8]">
            <Building2 class="size-5" aria-hidden="true" />
          </div>

          <h2 class="text-sm font-semibold text-[#172B67]">
            {{ emptyTitle }}
          </h2>

          <p class="mt-1.5 max-w-sm text-xs leading-5 text-slate-500">
            {{ emptyDescription }}
          </p>

          <Button
            v-if="hasFilters"
            type="button"
            variant="outline"
            size="sm"
            class="mt-4 h-9 rounded-lg border-slate-200 text-xs"
            @click="clearFilters"
          >
            <X class="size-3.5" />
            Clear filters
          </Button>
        </div>

        <!-- Account records -->
        <template v-else>
          <!-- Mobile cards -->
          <div class="divide-y divide-slate-100 md:hidden">
            <article
              v-for="account in accounts"
              :key="account.id"
              class="space-y-3.5 px-4 py-4 transition-colors hover:bg-slate-50/60"
            >
              <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                  <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#2457B8]">
                    <Building2 class="size-4" aria-hidden="true" />
                  </div>

                  <div class="min-w-0">
                    <h2 class="wrap-break-word text-sm font-semibold leading-5 text-[#172B67]">
                      {{ account.display_name }}
                    </h2>

                    <p class="mt-1 text-[11px] text-slate-400">
                      ID #{{ account.id }}
                    </p>
                  </div>
                </div>

                <Badge
                  variant="outline"
                  class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-semibold capitalize"
                  :class="statusClasses(account.status)"
                >
                  <span
                    class="mr-1.5 size-1.5 rounded-full"
                    :class="account.status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'"
                  />
                  {{ account.status }}
                </Badge>
              </div>

              <div class="flex items-center justify-between gap-3 text-xs">
                <span class="text-slate-400">Registration date</span>
                <span class="text-right font-medium text-slate-600">
                  {{ formatRegisteredAt(account.registered_at) }}
                </span>
              </div>

              <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  class="h-8 rounded-lg border-slate-200 px-3 text-xs font-medium text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                  @click="openAccountDetails(account)"
                >
                  <Eye class="size-3.5" aria-hidden="true" />
                  View details
                </Button>

                <Button
                  v-if="!isAdmin"
                  type="button"
                  size="sm"
                  variant="outline"
                  class="h-8 rounded-lg border-slate-200 px-3 text-xs font-medium text-slate-600"
                  :disabled="isUpdatingStatus"
                  @click="openStatusConfirmation(account)"
                >
                  <Power class="size-3.5" aria-hidden="true" />
                  {{ account.status === 'active' ? 'Deactivate' : 'Activate' }}
                </Button>
              </div>
            </article>
          </div>

          <!-- Desktop table -->
          <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-212.5 text-left text-sm">
              <thead class="border-b border-slate-100 bg-slate-50/70">
                <tr>
                  <th scope="col" class="px-6 py-3.5 text-[10px] font-bold uppercase tracking-[1px] text-slate-400">
                    Business name
                  </th>

                  <th scope="col" class="px-6 py-3.5 text-[10px] font-bold uppercase tracking-[1px] text-slate-400">
                    Registration date
                  </th>

                  <th scope="col" class="px-6 py-3.5 text-[10px] font-bold uppercase tracking-[1px] text-slate-400">
                    Status
                  </th>

                  <th scope="col" class="px-6 py-3.5 text-right text-[10px] font-bold uppercase tracking-[1px] text-slate-400">
                    Actions
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-slate-100">
                <tr
                  v-for="account in accounts"
                  :key="account.id"
                  class="group transition-colors hover:bg-blue-50/30"
                >
                  <th scope="row" class="px-6 py-4 font-normal">
                    <div class="flex min-w-0 items-center gap-3">
                      <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 transition-colors group-hover:bg-blue-100 group-hover:text-[#2457B8]">
                        <Building2 class="size-4" aria-hidden="true" />
                      </div>

                      <div class="min-w-0">
                        <p class="wrap-break-word text-sm font-semibold text-[#172B67]">
                          {{ account.display_name }}
                        </p>
                        <p class="mt-0.5 text-[11px] text-slate-400">
                          Account ID #{{ account.id }}
                        </p>
                      </div>
                    </div>
                  </th>

                  <td class="px-6 py-4 text-xs font-medium text-slate-500">
                    {{ formatRegisteredAt(account.registered_at) }}
                  </td>

                  <td class="px-6 py-4">
                    <Badge
                      variant="outline"
                      class="rounded-full px-2.5 py-1 text-[10px] font-semibold capitalize"
                      :class="statusClasses(account.status)"
                    >
                      <span
                        class="mr-1.5 size-1.5 rounded-full"
                        :class="account.status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'"
                      />
                      {{ account.status }}
                    </Badge>
                  </td>

                  <td class="px-6 py-4">
                    <div class="flex items-center justify-end gap-1.5">
                      <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        class="size-8 rounded-lg text-slate-500 hover:bg-blue-50 hover:text-[#2457B8]"
                        title="View account details"
                        aria-label="View account details"
                        @click="openAccountDetails(account)"
                      >
                        <Eye class="size-4" aria-hidden="true" />
                      </Button>

                      <Button
                        v-if="!isAdmin"
                        type="button"
                        size="icon"
                        variant="ghost"
                        class="size-8 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-[#172B67]"
                        :title="account.status === 'active' ? 'Deactivate account' : 'Activate account'"
                        :aria-label="account.status === 'active' ? 'Deactivate account' : 'Activate account'"
                        :disabled="isUpdatingStatus"
                        @click="openStatusConfirmation(account)"
                      >
                        <Power class="size-4" aria-hidden="true" />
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
            class="flex flex-col gap-3 border-t border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
          >
            <p class="text-xs text-slate-500" aria-live="polite">
              Showing
              <span class="font-semibold text-slate-700">{{ accounts.length }}</span>
              of
              <span class="font-semibold text-slate-700">{{ pagination.total }}</span>
              accounts
              <span class="mx-1 text-slate-300">·</span>
              Page {{ pagination.current_page }} of {{ pagination.last_page }}
            </p>

            <div
              v-if="pagination.last_page > 1"
              class="flex items-center gap-2"
            >
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-8 rounded-lg border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50"
                :disabled="isLoading || pagination.current_page <= 1"
                aria-label="Previous page"
                @click="changePage(pagination.current_page - 1)"
              >
                <ChevronLeft class="size-3.5" aria-hidden="true" />
                Previous
              </Button>

              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-8 rounded-lg border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50"
                :disabled="isLoading || pagination.current_page >= pagination.last_page"
                aria-label="Next page"
                @click="changePage(pagination.current_page + 1)"
              >
                Next
                <ChevronRight class="size-3.5" aria-hidden="true" />
              </Button>
            </div>
          </div>
        </template>
      </CardContent>
    </Card>

    <!-- Business Account Details Dialog -->
    <Dialog v-model:open="isDetailOpen">
      <DialogContent
        class="flex max-h-[90dvh] flex-col gap-0 overflow-hidden rounded-2xl border-slate-200 p-0 shadow-2xl sm:max-w-lg"
      >
        <!-- Fixed header -->
        <DialogHeader class="shrink-0 border-b border-slate-100 px-5 py-5 text-left sm:px-6">
          <div class="flex items-center gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-blue-100 bg-blue-50 text-[#2457B8]">
              <Building2 class="size-[18px]" aria-hidden="true" />
            </div>

            <div class="min-w-0">
              <DialogTitle class="text-base font-bold tracking-tight text-[#172B67]">
                Business Account Details
              </DialogTitle>

              <DialogDescription class="mt-1 text-xs leading-5 text-slate-500">
                Business Owner account information and activity summary.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <!-- Scrollable content -->
        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
          <!-- Detail loading -->
          <div
            v-if="isDetailLoading"
            class="flex min-h-48 flex-col items-center justify-center gap-3"
            role="status"
            aria-live="polite"
          >
            <LoaderCircle class="size-7 animate-spin text-[#2457B8]" aria-hidden="true" />
            <p class="text-xs font-medium text-slate-500">
              Loading account details...
            </p>
          </div>

          <!-- Detail error -->
          <Alert
            v-else-if="detailError"
            variant="destructive"
            class="rounded-xl"
          >
            <AlertCircle class="size-4" aria-hidden="true" />

            <AlertTitle class="text-sm font-semibold">
              Unable to load account details
            </AlertTitle>

            <AlertDescription class="text-xs leading-5">
              {{ detailError }}
            </AlertDescription>
          </Alert>

          <!-- Detail content -->
          <div
            v-else-if="selectedAccount"
            class="space-y-5"
          >
            <!-- Account identity -->
            <div class="rounded-xl border border-blue-100/80 bg-gradient-to-br from-blue-50/80 to-white p-4">
              <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                  <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-[#2457B8] shadow-sm ring-1 ring-blue-100">
                    <Building2 class="size-[18px]" aria-hidden="true" />
                  </div>

                  <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-[1px] text-slate-400">
                      Business name
                    </p>

                    <h3 class="mt-1 wrap-break-word text-base font-bold leading-6 text-[#172B67]">
                      {{ selectedAccount.display_name }}
                    </h3>

                    <p class="mt-1 text-[11px] text-slate-400">
                      Account ID #{{ selectedAccount.id }}
                    </p>
                  </div>
                </div>

                <Badge
                  variant="outline"
                  class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-semibold capitalize"
                  :class="statusClasses(selectedAccount.status)"
                >
                  <span
                    class="mr-1.5 size-1.5 rounded-full"
                    :class="selectedAccount.status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'"
                  />
                  {{ selectedAccount.status }}
                </Badge>
              </div>
            </div>

            <!-- Account information -->
            <div class="space-y-3">
              <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-[1px] text-[#172B67]">
                  Account Information
                </h3>
                <span class="h-px flex-1 bg-slate-100 ml-3" />
              </div>

              <div class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 rounded-xl border border-slate-200/80 bg-white p-3.5">
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                    Email address
                  </p>

                  <p class="mt-2 break-all text-xs font-medium leading-5 text-slate-700">
                    {{ selectedAccount.email }}
                  </p>
                </div>

                <div class="min-w-0 rounded-xl border border-slate-200/80 bg-white p-3.5">
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                    Registration date
                  </p>

                  <p class="mt-2 text-xs font-medium leading-5 text-slate-700">
                    {{ formatRegisteredAt(selectedAccount.registered_at) }}
                  </p>
                </div>
              </div>
            </div>

            <!-- Business activity -->
            <div class="space-y-3">
              <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-[1px] text-[#172B67]">
                  Business Activity
                </h3>
                <span class="h-px flex-1 bg-slate-100 ml-3" />
              </div>

              <div class="grid grid-cols-2 gap-3">
                <div class="rounded-xl border border-slate-200/80 bg-white p-4">
                  <div class="flex size-8 items-center justify-center rounded-lg bg-blue-50 text-[#2457B8]">
                    <Building2 class="size-4" aria-hidden="true" />
                  </div>

                  <p class="mt-3 text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                    Total Products
                  </p>

                  <p class="mt-1 text-2xl font-bold tabular-nums tracking-tight text-[#172B67]">
                    {{ selectedAccount.total_products.toLocaleString('en-US') }}
                  </p>
                </div>

                <div class="rounded-xl border border-slate-200/80 bg-white p-4">
                  <div class="flex size-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                    <Power class="size-4" aria-hidden="true" />
                  </div>

                  <p class="mt-3 text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                    Total Sales
                  </p>

                  <p class="mt-1 text-2xl font-bold tabular-nums tracking-tight text-[#172B67]">
                    {{ selectedAccount.total_sales.toLocaleString('en-US') }}
                  </p>
                </div>
              </div>
            </div>

            <!-- Owner-only status action -->
            <div
              v-if="!isAdmin"
              class="border-t border-slate-100 pt-4"
            >
              <p class="mb-3 text-xs leading-5 text-slate-500">
                You can change this account's access status from here.
              </p>

              <Button
                type="button"
                variant="outline"
                class="h-10 w-full rounded-lg border-slate-200 text-xs font-semibold text-slate-700 hover:border-blue-200 hover:bg-blue-50 hover:text-[#2457B8]"
                :disabled="isUpdatingStatus"
                @click="openStatusConfirmation({
                  id: selectedAccount.id,
                  display_name: selectedAccount.display_name,
                  registered_at: selectedAccount.registered_at,
                  status: selectedAccount.status,
                })"
              >
                <Power class="size-4" aria-hidden="true" />

                {{ selectedAccount.status === 'active' ? 'Deactivate Account' : 'Activate Account' }}
              </Button>
            </div>
          </div>
        </div>

        <!-- Fixed footer -->
        <DialogFooter class="shrink-0 border-t border-slate-100 bg-white px-5 py-4 sm:px-6">
          <Button
            type="button"
            variant="outline"
            class="h-9 w-full rounded-lg border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 sm:w-auto"
            @click="isDetailOpen = false"
          >
            Close
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <!-- Account Status Confirmation Dialog -->
    <AlertDialog v-model:open="isStatusDialogOpen">
      <AlertDialogContent class="gap-0 overflow-hidden rounded-2xl border-slate-200 p-0 shadow-2xl sm:max-w-md">
        <div class="p-5 sm:p-6">
          <div class="flex items-start gap-3.5">
            <div
              class="flex size-10 shrink-0 items-center justify-center rounded-xl"
              :class="nextStatus === 'inactive'
                ? 'bg-amber-50 text-amber-600'
                : 'bg-emerald-50 text-emerald-600'"
            >
              <Power class="size-[18px]" aria-hidden="true" />
            </div>

            <div class="min-w-0 pt-0.5">
              <AlertDialogTitle class="text-base font-bold tracking-tight text-[#172B67]">
                {{ statusDialogTitle }}
              </AlertDialogTitle>

              <AlertDialogDescription class="mt-2 text-xs leading-6 text-slate-500">
                {{ statusDialogDescription }}
              </AlertDialogDescription>
            </div>
          </div>
        </div>

        <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
          <AlertDialogCancel
            class="mt-0 h-9 rounded-lg border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 hover:bg-slate-50"
            :disabled="isUpdatingStatus"
            @click="closeStatusConfirmation"
          >
            Cancel
          </AlertDialogCancel>

          <Button
            type="button"
            class="h-9 rounded-lg px-4 text-xs font-semibold text-white shadow-sm transition-colors"
            :class="nextStatus === 'inactive'
              ? 'bg-amber-600 hover:bg-amber-700'
              : 'bg-emerald-600 hover:bg-emerald-700'"
            :disabled="isUpdatingStatus"
            @click="confirmStatusChange"
          >
            <LoaderCircle
              v-if="isUpdatingStatus"
              class="size-3.5 animate-spin"
              aria-hidden="true"
            />

            <Power v-else class="size-3.5" aria-hidden="true" />

            {{ isUpdatingStatus ? 'Processing...' : statusActionLabel }}
          </Button>
        </div>
      </AlertDialogContent>
    </AlertDialog>
  </section>
</template>
