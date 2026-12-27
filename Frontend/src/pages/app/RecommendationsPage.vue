<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import {
  AlertCircle,
  Check,
  ChevronLeft,
  ChevronRight,
  CircleHelp,
  Lightbulb,
  LoaderCircle,
  RefreshCw,
  Sparkles,
  X,
} from 'lucide-vue-next'
import { RouterLink } from 'vue-router'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  dismissRecommendation,
  generateRecommendations,
  getRecommendations,
  markRecommendationReviewed,
} from '@/services/recommendations'
import type {
  BusinessRecommendation,
  RecommendationPriority,
  RecommendationStatus,
  RecommendationType,
} from '@/types/recommendation'
import { useConfirm } from '@/composables/useConfirm'
import { useNotification } from '@/composables/useNotification'

const recommendations = ref<BusinessRecommendation[]>([])
const { confirm } = useConfirm()
const notify = useNotification()

const statusFilter = ref('all')
const priorityFilter = ref('all')
const typeFilter = ref('all')

const page = ref(1)
const lastPage = ref(1)
const total = ref(0)

const loading = ref(false)
const generating = ref(false)
const actionId = ref<number | null>(null)
const activeAction = ref<'review' | 'dismiss' | 'generate' | null>(null)
const isConfirming = ref(false)
const errorMessage = ref('')

let loadVersion = 0

const hasFilters = computed(() =>
  statusFilter.value !== 'all' ||
  priorityFilter.value !== 'all' ||
  typeFilter.value !== 'all',
)

const typeLabels: Record<RecommendationType, string> = {
  low_stock: 'Low stock',
  top_products: 'Top products',
  sales_performance: 'Sales performance',
  profit_review: 'Profit review',
  expense_management: 'Expense management',
  promotion_opportunity: 'Promotional opportunity',
}

const fieldLabels: Record<string, string> = {
  period: 'Period',
  start_date: 'Start date',
  end_date: 'End date',
  total_transactions: 'Transactions',
  total_sales: 'Sales',
  gross_profit: 'Gross profit',
  total_cost: 'Product costs',
  total_expenses: 'Expenses',
  estimated_net_profit: 'Estimated net profit',
  total: 'Products found',
  product_name: 'Product',
  name: 'Product',
  sku: 'SKU',
  total_quantity: 'Units sold',
  quantity_sold: 'Units sold',
  stock: 'Available stock',
  minimum_stock: 'Minimum stock',
  unit: 'Unit',
  category: 'Category',
  total_amount: 'Amount',
  date: 'Date',
  revenue: 'Revenue',
  expenses: 'Expenses',
}

function formatMoney(value: string) {
  const match = value.match(/^(-?)(\d+)(?:\.(\d{1,2}))?$/)

  if (!match) return value

  const [, sign, whole, fraction = ''] = match
  const formattedFraction = fraction.replace(/0+$/, '')

  return `IDR ${sign}${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${formattedFraction ? `.${formattedFraction}` : ''}`
}

function formatValue(key: string, value: unknown): string {
  if (typeof value === 'string') {
    return [
      'total_sales',
      'gross_profit',
      'total_cost',
      'total_expenses',
      'estimated_net_profit',
      'total_amount',
      'revenue',
      'expenses',
    ].includes(key)
      ? formatMoney(value)
      : value
  }

  if (typeof value === 'number') {
    return new Intl.NumberFormat('en-US').format(value)
  }

  return value === null || value === undefined ? '—' : String(value)
}

function supportingEntries(data: Record<string, unknown>) {
  return Object.entries(data)
    .filter(([key]) =>
      key !== 'products' &&
      key !== 'categories' &&
      key !== 'data',
    )
    .map(([key, value]) => ({
      label: fieldLabels[key] || 'Business detail',
      value: formatValue(key, value),
    }))
}

function supportingGroups(data: Record<string, unknown>) {
  const key = Array.isArray(data.products)
    ? 'products'
    : Array.isArray(data.categories)
      ? 'categories'
      : Array.isArray(data.data)
        ? 'data'
        : null

  if (!key) return []

  const rows = data[key] as unknown[]

  return rows
    .slice(0, 20)
    .filter(
      (row): row is Record<string, unknown> =>
        row !== null &&
        typeof row === 'object' &&
        !Array.isArray(row),
    )
    .map(row => ({
      title:
        typeof row.product_name === 'string'
          ? row.product_name
          : typeof row.name === 'string'
            ? row.name
            : typeof row.category === 'string'
              ? row.category
              : typeof row.date === 'string'
                ? row.date
                : 'Business detail',
      details: Object.entries(row)
        .filter(([field]) =>
          !['product_name', 'name', 'category', 'date'].includes(field),
        )
        .map(([field, value]) =>
          `${fieldLabels[field] || 'Detail'}: ${formatValue(field, value)}`,
        ),
    }))
}

function formatDate(value: string) {
  const date = new Date(value)

  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
        timeZone: 'Asia/Jakarta',
      }).format(date)
}

function priorityClass(priority: RecommendationPriority) {
  if (priority === 'high') {
    return 'border-red-200 bg-red-50 text-red-700'
  }

  if (priority === 'medium') {
    return 'border-amber-200 bg-amber-50 text-amber-800'
  }

  return 'border-slate-200 bg-slate-50 text-slate-600'
}

function statusClass(status: RecommendationStatus) {
  if (status === 'pending') {
    return 'border-blue-200 bg-blue-50 text-blue-700'
  }

  if (status === 'reviewed') {
    return 'border-emerald-200 bg-emerald-50 text-emerald-700'
  }

  return 'border-slate-200 bg-slate-100 text-slate-600'
}

async function loadRecommendations() {
  const version = ++loadVersion

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await getRecommendations({
      page: page.value,
      per_page: 20,
      status: statusFilter.value === 'all'
        ? ''
        : statusFilter.value as RecommendationStatus,
      priority: priorityFilter.value === 'all'
        ? ''
        : priorityFilter.value as RecommendationPriority,
      type: typeFilter.value === 'all'
        ? ''
        : typeFilter.value as RecommendationType,
    })

    if (version !== loadVersion) return

    recommendations.value = result.data
    page.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    if (version !== loadVersion) return

    if (axios.isAxiosError(error) && error.response?.status === 401) return

    errorMessage.value =
      'Unable to load business recommendations. Please try again.'

    recommendations.value = []
  } finally {
    if (version === loadVersion) loading.value = false
  }
}

async function generate() {
  if (
    generating.value ||
    isConfirming.value ||
    actionId.value !== null
  ) return

  errorMessage.value = ''
  isConfirming.value = true
  activeAction.value = 'generate'

  let confirmed = false

  try {
    confirmed = await confirm({
      title: 'Generate recommendations?',
      description:
        'This creates advisory recommendations from your existing business data. It does not change products or other business records.',
      confirmLabel: 'Generate recommendations',
      cancelLabel: 'Cancel',
    })
  } finally {
    isConfirming.value = false
  }

  if (!confirmed) {
    activeAction.value = null
    return
  }

  generating.value = true

  try {
    const result = await generateRecommendations()

    notify.success(
      result.data.created_count === 1
        ? '1 recommendation generated.'
        : `${result.data.created_count} recommendations generated.`,
    )

    page.value = 1
    await loadRecommendations()
  } catch (error) {
    if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error(
        'Unable to generate recommendations. Please try again.',
      )
    }
  } finally {
    generating.value = false
    activeAction.value = null
  }
}

async function updateStatus(
  item: BusinessRecommendation,
  action: 'review' | 'dismiss',
) {
  if (
    actionId.value !== null ||
    isConfirming.value ||
    generating.value ||
    item.status !== 'pending'
  ) return

  actionId.value = item.id
  activeAction.value = action
  errorMessage.value = ''
  isConfirming.value = true

  let confirmed = false

  try {
    confirmed = await confirm({
      title: action === 'review'
        ? 'Mark recommendation as reviewed?'
        : 'Dismiss this recommendation?',
      description: action === 'review'
        ? 'This updates the recommendation status only. It does not apply the suggested business action.'
        : 'This removes the recommendation from pending review. It does not apply the suggested business action.',
      confirmLabel: action === 'review'
        ? 'Mark as reviewed'
        : 'Dismiss recommendation',
      cancelLabel: 'Cancel',
      variant: action === 'dismiss' ? 'destructive' : 'default',
      summary: [
        `Recommendation: ${item.title}`,
        `Type: ${typeLabels[item.recommendation_type]}`,
        `Suggested action: ${item.description}`,
      ].join(' · '),
    })
  } finally {
    isConfirming.value = false
  }

  if (!confirmed) {
    actionId.value = null
    activeAction.value = null
    return
  }

  try {
    if (action === 'review') {
      await markRecommendationReviewed(item.id)
    } else {
      await dismissRecommendation(item.id)
    }

    notify.success(
      action === 'review'
        ? 'Recommendation marked as reviewed.'
        : 'Recommendation dismissed.',
    )

    await loadRecommendations()
  } catch (error) {
    if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error(
        'Unable to update this recommendation. It may already have changed. Refresh and try again.',
      )
    }
  } finally {
    actionId.value = null
    activeAction.value = null
  }
}

function clearFilters() {
  statusFilter.value = 'all'
  priorityFilter.value = 'all'
  typeFilter.value = 'all'
}

function changePage(delta: number) {
  const nextPage = page.value + delta

  if (
    nextPage < 1 ||
    nextPage > lastPage.value ||
    loading.value
  ) return

  page.value = nextPage
  void loadRecommendations()
}

watch(
  [statusFilter, priorityFilter, typeFilter],
  () => {
    page.value = 1
    void loadRecommendations()
  },
)

onMounted(() => {
  void loadRecommendations()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page header -->
    <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="min-w-0">
        <div class="flex items-center gap-2.5">
          <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2457B8]">
            <Lightbulb class="size-5" />
          </span>

          <div>
            <h2 class="text-xl font-bold tracking-tight text-[#172B67] sm:text-2xl">
              Business Recommendations
            </h2>
            <p class="mt-0.5 text-sm text-slate-500">
              Insights and suggestions for your business.
            </p>
          </div>
        </div>

        <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-500">
          Evidence-based suggestions from your saved business data.
          Recommendations are advisory and do not change your records.
        </p>
      </div>

      <div class="flex shrink-0 flex-wrap gap-2">
        <Button
          type="button"
          variant="outline"
          class="gap-2 border-slate-200 bg-white"
          :disabled="loading || generating"
          @click="loadRecommendations"
        >
          <RefreshCw
            class="size-4"
            :class="{ 'animate-spin': loading }"
          />
          Refresh
        </Button>

        <Button
          type="button"
          class="gap-2 bg-[#2457B8] shadow-sm shadow-blue-900/10 hover:bg-[#1f4d9f]"
          :disabled="generating || loading || isConfirming || actionId !== null"
          :aria-busy="generating"
          @click="generate"
        >
          <LoaderCircle
            v-if="generating || (isConfirming && activeAction === 'generate')"
            class="size-4 animate-spin motion-reduce:animate-none"
          />
          <Sparkles v-else class="size-4" />
          {{ generating ? 'Generating...' : 'Generate Recommendations' }}
        </Button>
      </div>
    </header>

    <!-- Advisory notice -->
    <Alert class="rounded-xl border-blue-100 bg-blue-50/60 text-slate-700">
      <CircleHelp class="size-4 text-[#2457B8]" />
      <AlertTitle class="font-semibold text-[#172B67]">
        Advisory only
      </AlertTitle>
      <AlertDescription class="text-slate-600">
        Reviewing or dismissing a recommendation does not approve or perform a business action.
      </AlertDescription>
    </Alert>

    <!-- Error state -->
    <Alert v-if="errorMessage" variant="destructive" class="rounded-xl">
      <AlertCircle class="size-4" />
      <AlertTitle>Unable to complete the request</AlertTitle>
      <AlertDescription>{{ errorMessage }}</AlertDescription>
    </Alert>

    <!-- Filters -->
    <section
      class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
      aria-label="Recommendation filters"
    >
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-sm font-semibold text-[#172B67]">
            Filter recommendations
          </h3>
          <p class="mt-0.5 text-xs text-slate-500">
            Narrow down results by status, priority, or type.
          </p>
        </div>

        <button
          v-if="hasFilters"
          type="button"
          class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition-colors hover:text-[#2457B8]"
          @click="clearFilters"
        >
          <X class="size-3.5" />
          Reset filters
        </button>
      </div>

      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <label class="grid min-w-0 gap-1.5 text-xs font-medium text-slate-600">
          Status
          <Select v-model="statusFilter">
            <SelectTrigger class="h-10 w-full">
              <SelectValue placeholder="All statuses" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All statuses</SelectItem>
              <SelectItem value="pending">Pending</SelectItem>
              <SelectItem value="reviewed">Reviewed</SelectItem>
              <SelectItem value="dismissed">Dismissed</SelectItem>
            </SelectContent>
          </Select>
        </label>

        <label class="grid min-w-0 gap-1.5 text-xs font-medium text-slate-600">
          Priority
          <Select v-model="priorityFilter">
            <SelectTrigger class="h-10 w-full">
              <SelectValue placeholder="All priorities" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All priorities</SelectItem>
              <SelectItem value="high">High</SelectItem>
              <SelectItem value="medium">Medium</SelectItem>
              <SelectItem value="low">Low</SelectItem>
            </SelectContent>
          </Select>
        </label>

        <label class="grid min-w-0 gap-1.5 text-xs font-medium text-slate-600 sm:col-span-2 lg:col-span-1">
          Recommendation type
          <Select v-model="typeFilter">
            <SelectTrigger class="h-10 w-full">
              <SelectValue placeholder="All types" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All types</SelectItem>
              <SelectItem value="low_stock">Low stock</SelectItem>
              <SelectItem value="top_products">Top products</SelectItem>
              <SelectItem value="sales_performance">Sales performance</SelectItem>
              <SelectItem value="profit_review">Profit review</SelectItem>
              <SelectItem value="expense_management">Expense management</SelectItem>
              <SelectItem value="promotion_opportunity">Promotional opportunity</SelectItem>
            </SelectContent>
          </Select>
        </label>
      </div>
    </section>

    <!-- Loading state -->
    <div
      v-if="loading && recommendations.length === 0"
      class="flex flex-col items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-16 text-center"
      role="status"
    >
      <span class="flex size-11 items-center justify-center rounded-full bg-blue-50 text-[#2457B8]">
        <LoaderCircle class="size-5 animate-spin" />
      </span>
      <p class="mt-3 text-sm font-medium text-[#172B67]">
        Loading recommendations
      </p>
      <p class="mt-1 text-xs text-slate-500">
        Please wait while we retrieve your business insights.
      </p>
    </div>

    <!-- Empty state -->
    <section
      v-else-if="!loading && !errorMessage && recommendations.length === 0"
      class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-16 text-center"
    >
      <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-blue-50 text-[#2457B8]">
        <Lightbulb class="size-6" />
      </span>

      <h3 class="mt-4 font-semibold text-[#172B67]">
        {{ hasFilters ? 'No recommendations match these filters' : 'No recommendations yet' }}
      </h3>

      <p class="mx-auto mt-1 max-w-md text-sm leading-6 text-slate-500">
        {{ hasFilters
          ? 'Try different filters or clear them to see all recommendations.'
          : 'Generate recommendations to review evidence-based findings from your business data.' }}
      </p>

      <Button
        v-if="hasFilters"
        variant="outline"
        class="mt-4 gap-2"
        @click="clearFilters"
      >
        <X class="size-4" />
        Clear filters
      </Button>
    </section>

    <!-- Recommendation list -->
    <section
      v-else
      class="space-y-4"
      aria-label="Business recommendations"
    >
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="font-semibold text-[#172B67]">
            {{ hasFilters ? 'Filtered recommendations' : 'All recommendations' }}
          </h3>
          <p class="mt-0.5 text-xs text-slate-500">
            {{ total.toLocaleString('en-US') }} results found
          </p>
        </div>

        <span
          v-if="loading"
          class="inline-flex items-center gap-1.5 text-xs text-slate-500"
        >
          <LoaderCircle class="size-3.5 animate-spin" />
          Updating...
        </span>
      </div>

      <article
        v-for="item in recommendations"
        :key="item.id"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition-shadow duration-200 hover:shadow-md"
      >
        <div class="p-4 sm:p-5">
          <!-- Card heading -->
          <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-base font-semibold leading-6 text-[#172B67]">
                  {{ item.title }}
                </h3>
              </div>

              <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span
                  class="rounded-md border px-2 py-1 text-[11px] font-semibold capitalize"
                  :class="priorityClass(item.priority)"
                >
                  {{ item.priority }} priority
                </span>

                <span class="rounded-md border border-blue-100 bg-blue-50 px-2 py-1 text-[11px] font-medium text-[#2457B8]">
                  {{ typeLabels[item.recommendation_type] }}
                </span>

                <span
                  class="rounded-md border px-2 py-1 text-[11px] font-medium capitalize"
                  :class="statusClass(item.status)"
                >
                  {{ item.status }}
                </span>
              </div>
            </div>

            <!-- Actions -->
            <div
              v-if="item.status === 'pending'"
              class="flex shrink-0 flex-wrap gap-2 sm:flex-col"
            >
              <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-9 gap-1.5 border-slate-200"
                :disabled="actionId !== null || generating"
                :aria-busy="actionId === item.id && activeAction === 'review'"
                @click="updateStatus(item, 'review')"
              >
                <LoaderCircle
                  v-if="actionId === item.id && activeAction === 'review'"
                  class="size-3.5 animate-spin motion-reduce:animate-none"
                />
                <Check v-else class="size-3.5 text-emerald-600" />
                Mark as Reviewed
              </Button>

              <Button
                type="button"
                variant="ghost"
                size="sm"
                class="h-9 gap-1.5 text-slate-500 hover:bg-red-50 hover:text-red-700"
                :disabled="actionId !== null || generating"
                :aria-busy="actionId === item.id && activeAction === 'dismiss'"
                @click="updateStatus(item, 'dismiss')"
              >
                <LoaderCircle
                  v-if="actionId === item.id && activeAction === 'dismiss'"
                  class="size-3.5 animate-spin motion-reduce:animate-none"
                />
                <X v-else class="size-3.5" />
                Dismiss
              </Button>
            </div>
          </div>

          <!-- Recommendation description -->
          <p class="mt-4 text-sm leading-6 text-slate-700">
            {{ item.description }}
          </p>

          <!-- Reasoning -->
          <div class="mt-4 rounded-lg border border-blue-100/80 bg-blue-50/50 p-3.5">
            <div class="flex items-center gap-2">
              <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-white text-[#2457B8] shadow-sm">
                <Lightbulb class="size-3.5" />
              </span>

              <p class="text-xs font-semibold text-[#172B67]">
                Why this was suggested
              </p>
            </div>

            <p class="mt-2 text-sm leading-6 text-slate-600">
              {{ item.reasoning }}
            </p>
          </div>

          <!-- Supporting data -->
          <div
            v-if="supportingEntries(item.supporting_data).length || supportingGroups(item.supporting_data).length"
            class="mt-4"
          >
            <div class="mb-2 flex items-center gap-2">
              <span class="h-4 w-1 rounded-full bg-[#2457B8]" />
              <p class="text-xs font-semibold text-[#172B67]">
                Supporting business data
              </p>
            </div>

            <dl
              v-if="supportingEntries(item.supporting_data).length"
              class="grid grid-cols-1 gap-x-5 gap-y-2 rounded-lg border border-slate-100 bg-slate-50/60 p-3 sm:grid-cols-2 lg:grid-cols-3"
            >
              <div
                v-for="(entry, index) in supportingEntries(item.supporting_data)"
                :key="`${item.id}-${index}`"
                class="min-w-0"
              >
                <dt class="text-[11px] text-slate-500">
                  {{ entry.label }}
                </dt>
                <dd class="mt-0.5 break-words text-xs font-semibold text-slate-700">
                  {{ entry.value }}
                </dd>
              </div>
            </dl>

            <div
              v-if="supportingGroups(item.supporting_data).length"
              class="mt-2 grid gap-2 sm:grid-cols-2"
            >
              <div
                v-for="(group, index) in supportingGroups(item.supporting_data)"
                :key="`${item.id}-group-${index}`"
                class="min-w-0 rounded-lg border border-slate-200 p-3"
              >
                <p class="break-words text-xs font-semibold text-[#172B67]">
                  {{ group.title }}
                </p>

                <p
                  v-for="(detail, detailIndex) in group.details"
                  :key="detailIndex"
                  class="mt-1 break-words text-xs leading-5 text-slate-600"
                >
                  {{ detail }}
                </p>
              </div>
            </div>
          </div>

          <!-- Metadata -->
          <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-100 pt-3 text-xs text-slate-500">
            <span>
              Data snapshot:
              <span class="font-medium text-slate-600">
                {{ formatDate(item.data_snapshot_at) }}
              </span>
            </span>

            <RouterLink
              v-if="item.source_conversation_id"
              :to="{
                name: 'app.ai-assistant',
                query: { conversation: String(item.source_conversation_id) },
              }"
              class="font-medium text-[#2457B8] transition-colors hover:text-[#172B67] hover:underline"
            >
              Open source conversation
            </RouterLink>
          </div>
        </div>
      </article>

      <!-- Pagination -->
      <div class="flex flex-col gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-slate-500">
          Showing page
          <span class="font-semibold text-slate-700">{{ page }}</span>
          of
          <span class="font-semibold text-slate-700">{{ lastPage }}</span>
          <span class="mx-1 text-slate-300">·</span>
          {{ total.toLocaleString('en-US') }} recommendations
        </p>

        <div class="flex gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="gap-1.5"
            :disabled="page <= 1 || loading"
            @click="changePage(-1)"
          >
            <ChevronLeft class="size-4" />
            Previous
          </Button>

          <Button
            type="button"
            variant="outline"
            size="sm"
            class="gap-1.5"
            :disabled="page >= lastPage || loading"
            @click="changePage(1)"
          >
            Next
            <ChevronRight class="size-4" />
          </Button>
        </div>
      </div>
    </section>
  </div>
</template>
