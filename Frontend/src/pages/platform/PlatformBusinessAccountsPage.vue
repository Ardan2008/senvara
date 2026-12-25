<script setup lang="ts">
import { computed, onMounted, ref, watch, withDefaults } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  Building2,
  ChevronLeft,
  ChevronRight,
  LoaderCircle,
  RefreshCw,
  Search,
  X,
} from 'lucide-vue-next'

import type { PlatformPresentationRole } from '@/components/platform/platformPresentation'
import { getPlatformBusinessAccounts } from '@/services/platformBusinessAccounts'
import type {
  BusinessAccount,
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
import { useNotification } from '@/composables/useNotification'

type PageState = 'loading' | 'ready' | 'unavailable' | 'error'
type StatusSelection = 'all' | BusinessAccountStatus

const props = withDefaults(defineProps<{
  role?: PlatformPresentationRole
}>(), {
  role: 'platform_owner',
})

const isAdmin = computed(() => props.role === 'platform_admin')
const pageDescription = computed(() => isAdmin.value
  ? 'Read-only account metadata for Business Owners. No account actions are available.'
  : 'View read-only account metadata for Business Owners.')

const notify = useNotification()
const accounts = ref<BusinessAccount[]>([])
const pagination = ref<PaginatedBusinessAccounts['pagination'] | null>(null)
const state = ref<PageState>('loading')
const errorMessage = ref('')
const searchInput = ref('')
const appliedSearch = ref('')
const selectedStatus = ref<StatusSelection>('all')
const isLoading = ref(false)
let requestVersion = 0

const hasFilters = computed(() => appliedSearch.value.length > 0 || selectedStatus.value !== 'all')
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
const emptyTitle = computed(() => hasFilters.value ? 'No matching business accounts' : 'No business accounts yet')
const emptyDescription = computed(() => hasFilters.value
  ? 'Try a different name or status filter.'
  : 'Business Owner accounts will appear here when available.')
const dataBadgeLabel = computed(() => {
  if (state.value === 'ready') return 'Account metadata'
  if (state.value === 'loading') return 'Loading'
  if (state.value === 'error') return 'Service error'
  return 'Not connected'
})

function formatRegisteredAt(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Registration date unavailable'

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
  const filters: BusinessAccountFilters = { page, per_page: 15 }
  if (appliedSearch.value) filters.search = appliedSearch.value
  if (selectedStatus.value !== 'all') filters.status = selectedStatus.value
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

    if (axios.isAxiosError(error) && [404, 501].includes(error.response?.status ?? 0)) {
      state.value = 'unavailable'
      errorMessage.value = 'Business Accounts data is not available yet because its platform API endpoint is not connected.'
    } else {
      state.value = 'error'
      errorMessage.value = 'Business Accounts could not be loaded. Please try again.'
      notify.error('Business Accounts could not be loaded.', {
        dedupeKey: 'platform-business-accounts-load',
        description: 'Please try again.',
      })
    }
  } finally {
    if (version === requestVersion) isLoading.value = false
  }
}

function submitSearch(): void {
  appliedSearch.value = searchInput.value.trim()
  void loadAccounts(1)
}

function clearFilters(): void {
  searchInput.value = ''
  appliedSearch.value = ''
  selectedStatus.value = 'all'
  void loadAccounts(1)
}

function changePage(page: number): void {
  if (!pagination.value || isLoading.value || page < 1 || page > pagination.value.last_page) return
  void loadAccounts(page)
}

watch(selectedStatus, (status, previousStatus) => {
  if (status !== previousStatus) void loadAccounts(1)
})

onMounted(() => {
  void loadAccounts(1)
})
</script>

<template>
  <section class="space-y-6 sm:space-y-8" aria-labelledby="business-accounts-title">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <p class="mb-2 text-xs font-bold uppercase tracking-[1.4px] text-[#16A6E0]">Platform directory</p>
        <h1 id="business-accounts-title" class="text-2xl font-bold tracking-tight text-[#172B67] sm:text-3xl">
          Business Accounts
        </h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
          {{ pageDescription }}
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <Badge
          v-if="isAdmin"
          variant="outline"
          class="w-fit border-[#DCE9FA] bg-[#E8F1FF] text-[#2457B8]"
        >
          Read-only
        </Badge>
        <Badge variant="outline" class="w-fit border-[#DCE9FA] bg-white text-[#2457B8]">{{ dataBadgeLabel }}</Badge>
      </div>
    </div>

    <Card class="border-[#D8E5F2]">
      <CardHeader class="pb-4">
        <CardTitle class="text-lg text-[#172B67]">Find business accounts</CardTitle>
        <CardDescription>Search by display name and filter by account status.</CardDescription>
      </CardHeader>
      <CardContent>
        <form class="grid gap-3 md:grid-cols-[minmax(0,1fr)_220px_auto_auto]" role="search" @submit.prevent="submitSearch">
          <div class="relative min-w-0">
            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input
              v-model="searchInput"
              class="pl-9"
              placeholder="Search business name"
              aria-label="Search business accounts by name"
              maxlength="100"
            />
          </div>
          <Select v-model="selectedStatus">
            <SelectTrigger class="w-full focus-visible:ring-2 focus-visible:ring-[#16A6E0]" aria-label="Filter business accounts by status">
              <SelectValue placeholder="All statuses" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All statuses</SelectItem>
              <SelectItem value="active">Active</SelectItem>
              <SelectItem value="inactive">Inactive</SelectItem>
            </SelectContent>
          </Select>
          <Button type="submit" class="focus-visible:ring-2 focus-visible:ring-[#16A6E0]" :disabled="isLoading">
            <LoaderCircle v-if="isLoading" class="size-4 animate-spin" aria-hidden="true" />
            <Search v-else class="size-4" aria-hidden="true" />
            Search
          </Button>
          <Button
            v-if="hasFilters || searchInput"
            type="button"
            variant="outline"
            class="focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
            :disabled="isLoading"
            @click="clearFilters"
          >
            <X class="size-4" aria-hidden="true" />
            Clear
          </Button>
        </form>
      </CardContent>
    </Card>

    <Card class="overflow-hidden border-[#D8E5F2]">
      <CardHeader class="border-b border-[#E7EEF6] bg-white sm:flex-row sm:items-center sm:justify-between">
        <div>
          <CardTitle class="text-lg text-[#172B67]">Business Owners</CardTitle>
          <CardDescription class="mt-1">Account name, registration date, and status only.</CardDescription>
        </div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          class="mt-3 w-fit focus-visible:ring-2 focus-visible:ring-[#16A6E0] sm:mt-0"
          :disabled="isLoading"
          @click="loadAccounts(pagination?.current_page ?? 1)"
        >
          <RefreshCw class="size-4" :class="isLoading && 'animate-spin'" aria-hidden="true" />
          Refresh
        </Button>
      </CardHeader>

      <CardContent class="p-0">
        <div v-if="state === 'loading'" class="flex min-h-56 flex-col items-center justify-center gap-3 px-5 text-center" role="status" aria-live="polite">
          <LoaderCircle class="size-7 animate-spin text-[#2457B8]" aria-hidden="true" />
          <p class="text-sm font-medium text-slate-600">Loading business accounts...</p>
        </div>

        <Alert v-else-if="state === 'unavailable'" class="m-4 border-[#DCE9FA] bg-[#F8FBFF] text-[#172B67] sm:m-6">
          <Building2 class="size-4 text-[#2457B8]" aria-hidden="true" />
          <AlertTitle>Business account data is unavailable</AlertTitle>
          <AlertDescription>{{ errorMessage }}</AlertDescription>
        </Alert>

        <Alert v-else-if="state === 'error'" variant="destructive" class="m-4 sm:m-6">
          <AlertCircle class="size-4" aria-hidden="true" />
          <AlertTitle>Unable to load business accounts</AlertTitle>
          <AlertDescription class="flex flex-col items-start gap-3">
            <span>{{ errorMessage }}</span>
            <Button type="button" variant="outline" size="sm" @click="loadAccounts(pagination?.current_page ?? 1)">
              Try again
            </Button>
          </AlertDescription>
        </Alert>

        <div v-else-if="isOutOfRange" class="flex min-h-56 flex-col items-center justify-center px-5 py-10 text-center">
          <div class="mb-3 flex size-11 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]">
            <Building2 class="size-5" aria-hidden="true" />
          </div>
          <h2 class="text-sm font-semibold text-[#172B67]">No accounts on this page</h2>
          <p class="mt-1 max-w-md text-sm leading-6 text-slate-500">
            Business accounts exist, but none are available on the current page. Return to page 1 to continue browsing.
          </p>
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="mt-4 focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
            :disabled="isLoading"
            @click="loadAccounts(1)"
          >
            Return to page 1
          </Button>
        </div>

        <div v-else-if="isEmpty" class="flex min-h-56 flex-col items-center justify-center px-5 py-10 text-center">
          <div class="mb-3 flex size-11 items-center justify-center rounded-full bg-[#E8F1FF] text-[#2457B8]">
            <Building2 class="size-5" aria-hidden="true" />
          </div>
          <h2 class="text-sm font-semibold text-[#172B67]">{{ emptyTitle }}</h2>
          <p class="mt-1 max-w-md text-sm leading-6 text-slate-500">{{ emptyDescription }}</p>
          <Button v-if="hasFilters" type="button" variant="outline" size="sm" class="mt-4" @click="clearFilters">
            Clear filters
          </Button>
        </div>

        <template v-else>
          <div class="divide-y divide-[#E7EEF6] md:hidden">
            <article v-for="account in accounts" :key="account.id" class="space-y-3 px-4 py-4">
              <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0">
                  <h2 class="break-words text-sm font-semibold text-[#172B67]">{{ account.display_name }}</h2>
                  <p class="mt-1 text-xs text-slate-500">Account ID {{ account.id }}</p>
                </div>
                <Badge variant="outline" class="shrink-0 capitalize" :class="statusClasses(account.status)">
                  {{ account.status }}
                </Badge>
              </div>
              <p class="text-xs text-slate-600">
                <span class="font-medium text-slate-700">Registered:</span>
                {{ formatRegisteredAt(account.registered_at) }}
              </p>
            </article>
          </div>

          <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[620px] text-left text-sm">
              <thead class="bg-[#F8FBFF] text-xs uppercase tracking-wide text-slate-500">
                <tr>
                  <th scope="col" class="px-6 py-3 font-semibold">Business name</th>
                  <th scope="col" class="px-6 py-3 font-semibold">Registration date</th>
                  <th scope="col" class="px-6 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#E7EEF6]">
                <tr v-for="account in accounts" :key="account.id" class="hover:bg-[#F8FBFF]">
                  <th scope="row" class="px-6 py-4 font-semibold text-[#172B67]">{{ account.display_name }}</th>
                  <td class="px-6 py-4 text-slate-600">{{ formatRegisteredAt(account.registered_at) }}</td>
                  <td class="px-6 py-4">
                    <Badge variant="outline" class="capitalize" :class="statusClasses(account.status)">
                      {{ account.status }}
                    </Badge>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="pagination" class="flex flex-col gap-3 border-t border-[#E7EEF6] px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p class="text-xs text-slate-500" aria-live="polite">
              Page {{ pagination.current_page }} of {{ pagination.last_page }} · {{ pagination.total }} accounts
            </p>
            <div class="flex items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
                :disabled="isLoading || pagination.current_page <= 1"
                aria-label="Previous page"
                @click="changePage(pagination.current_page - 1)"
              >
                <ChevronLeft class="size-4" aria-hidden="true" />
                Previous
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="focus-visible:ring-2 focus-visible:ring-[#16A6E0]"
                :disabled="isLoading || pagination.current_page >= pagination.last_page"
                aria-label="Next page"
                @click="changePage(pagination.current_page + 1)"
              >
                Next
                <ChevronRight class="size-4" aria-hidden="true" />
              </Button>
            </div>
          </div>
        </template>
      </CardContent>
    </Card>
  </section>
</template>
