<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { AlertCircle, Check, CircleHelp, Lightbulb, LoaderCircle, RefreshCw, Sparkles, X } from 'lucide-vue-next'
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
import type { BusinessRecommendation, RecommendationPriority, RecommendationStatus, RecommendationType } from '@/types/recommendation'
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
const hasFilters = computed(() => statusFilter.value !== 'all' || priorityFilter.value !== 'all' || typeFilter.value !== 'all')

const typeLabels: Record<RecommendationType, string> = {
  low_stock: 'Low stock',
  top_products: 'Top products',
  sales_performance: 'Sales performance',
  profit_review: 'Profit review',
  expense_management: 'Expense management',
  promotion_opportunity: 'Promotional opportunity',
}

const fieldLabels: Record<string, string> = {
  period: 'Period', start_date: 'Start date', end_date: 'End date', total_transactions: 'Transactions',
  total_sales: 'Sales', gross_profit: 'Gross profit', total_cost: 'Product costs', total_expenses: 'Expenses',
  estimated_net_profit: 'Estimated net profit', total: 'Products found', product_name: 'Product', name: 'Product',
  sku: 'SKU', total_quantity: 'Units sold', quantity_sold: 'Units sold', stock: 'Available stock',
  minimum_stock: 'Minimum stock', unit: 'Unit', category: 'Category', total_amount: 'Amount', date: 'Date',
  revenue: 'Revenue', expenses: 'Expenses',
}

function formatMoney(value: string) {
  const match = value.match(/^(-?)(\d+)(?:\.(\d{1,2}))?$/)
  if (!match) return value
  const [, sign, whole, fraction = ''] = match
  return `IDR ${sign}${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${fraction.replace(/0+$/, '') ? `.${fraction.replace(/0+$/, '')}` : ''}`
}

function formatValue(key: string, value: unknown): string {
  if (typeof value === 'string') {
    return ['total_sales', 'gross_profit', 'total_cost', 'total_expenses', 'estimated_net_profit', 'total_amount', 'revenue', 'expenses'].includes(key)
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
    .filter(([key]) => key !== 'products' && key !== 'categories' && key !== 'data')
    .map(([key, value]) => ({ label: fieldLabels[key] || 'Business detail', value: formatValue(key, value) }))
}

function supportingGroups(data: Record<string, unknown>) {
  const key = Array.isArray(data.products) ? 'products' : Array.isArray(data.categories) ? 'categories' : Array.isArray(data.data) ? 'data' : null
  if (!key) return []
  const rows = data[key] as unknown[]
  return rows.slice(0, 20).filter((row): row is Record<string, unknown> => row !== null && typeof row === 'object' && !Array.isArray(row)).map(row => ({
    title: typeof row.product_name === 'string' ? row.product_name : typeof row.name === 'string' ? row.name : typeof row.category === 'string' ? row.category : typeof row.date === 'string' ? row.date : 'Business detail',
    details: Object.entries(row)
      .filter(([field]) => !['product_name', 'name', 'category', 'date'].includes(field))
      .map(([field, value]) => `${fieldLabels[field] || 'Detail'}: ${formatValue(field, value)}`),
  }))
}

function formatDate(value: string) {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' }).format(date)
}

async function loadRecommendations() {
  const version = ++loadVersion
  loading.value = true
  errorMessage.value = ''
  try {
    const result = await getRecommendations({
      page: page.value,
      per_page: 20,
      status: statusFilter.value === 'all' ? '' : statusFilter.value as RecommendationStatus,
      priority: priorityFilter.value === 'all' ? '' : priorityFilter.value as RecommendationPriority,
      type: typeFilter.value === 'all' ? '' : typeFilter.value as RecommendationType,
    })
    if (version !== loadVersion) return
    recommendations.value = result.data
    page.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    if (version !== loadVersion) return
    if (axios.isAxiosError(error) && error.response?.status === 401) return
    errorMessage.value = 'Unable to load business recommendations. Please try again.'
    recommendations.value = []
  } finally {
    if (version === loadVersion) loading.value = false
  }
}

async function generate() {
  if (generating.value || isConfirming.value || actionId.value !== null) return
  errorMessage.value = ''
  isConfirming.value = true
  activeAction.value = 'generate'
  let confirmed = false
  try {
    confirmed = await confirm({
      title: 'Generate recommendations?',
      description: 'This creates advisory recommendations from your existing business data. It does not change products or other business records.',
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
    notify.success(result.data.created_count === 1 ? '1 recommendation generated.' : `${result.data.created_count} recommendations generated.`)
    page.value = 1
    await loadRecommendations()
  } catch (error) {
    if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error('Unable to generate recommendations. Please try again.')
    }
  } finally {
    generating.value = false
    activeAction.value = null
  }
}

async function updateStatus(item: BusinessRecommendation, action: 'review' | 'dismiss') {
  if (actionId.value !== null || isConfirming.value || generating.value || item.status !== 'pending') return
  actionId.value = item.id
  activeAction.value = action
  errorMessage.value = ''
  isConfirming.value = true
  let confirmed = false
  try {
    confirmed = await confirm({
      title: action === 'review' ? 'Mark recommendation as reviewed?' : 'Dismiss this recommendation?',
      description: action === 'review'
        ? 'This updates the recommendation status only. It does not apply the suggested business action.'
        : 'This removes the recommendation from pending review. It does not apply the suggested business action.',
      confirmLabel: action === 'review' ? 'Mark as reviewed' : 'Dismiss recommendation',
      cancelLabel: 'Cancel',
      variant: action === 'dismiss' ? 'destructive' : 'default',
      summary: [`Recommendation: ${item.title}`, `Type: ${typeLabels[item.recommendation_type]}`, `Suggested action: ${item.description}`].join(' · '),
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
    if (action === 'review') await markRecommendationReviewed(item.id)
    else await dismissRecommendation(item.id)
    notify.success(action === 'review' ? 'Recommendation marked as reviewed.' : 'Recommendation dismissed.')
    await loadRecommendations()
  } catch (error) {
    if (!(axios.isAxiosError(error) && error.response?.status === 401)) {
      notify.error('Unable to update this recommendation. It may already have changed. Refresh and try again.')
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
  if (nextPage < 1 || nextPage > lastPage.value || loading.value) return
  page.value = nextPage
  void loadRecommendations()
}

watch([statusFilter, priorityFilter, typeFilter], () => {
  page.value = 1
  void loadRecommendations()
})
onMounted(() => { void loadRecommendations() })
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="min-w-0">
        <div class="flex items-center gap-2 text-[#2457B8]"><Lightbulb class="size-5" /><h2 class="text-xl font-bold tracking-tight text-[#172B67]">Business Recommendations</h2></div>
        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500">Evidence-based suggestions from your saved business data. Recommendations are advisory and do not change your records.</p>
      </div>
      <div class="flex shrink-0 gap-2">
        <Button type="button" variant="outline" class="gap-2" :disabled="loading || generating" @click="loadRecommendations"><RefreshCw class="size-4" :class="loading ? 'animate-spin' : ''" />Refresh</Button>
        <Button type="button" class="gap-2 bg-[#2457B8] hover:bg-[#1f4d9f]" :disabled="generating || loading || isConfirming || actionId !== null" :aria-busy="generating" @click="generate"><LoaderCircle v-if="generating || (isConfirming && activeAction === 'generate')" class="size-4 animate-spin motion-reduce:animate-none" /><Sparkles v-else class="size-4" />{{ generating ? 'Generating...' : 'Generate Recommendations' }}</Button>
      </div>
    </header>

    <Alert class="border-blue-200 bg-blue-50/70"><CircleHelp class="size-4 text-[#2457B8]" /><AlertTitle class="text-[#172B67]">Advisory only</AlertTitle><AlertDescription>Reviewing or dismissing a recommendation does not approve or perform a business action.</AlertDescription></Alert>

    <Alert v-if="errorMessage" variant="destructive"><AlertCircle class="size-4" /><AlertTitle>Unable to complete the request</AlertTitle><AlertDescription>{{ errorMessage }}</AlertDescription></Alert>

    <section class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4" aria-label="Recommendation filters">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <label class="grid min-w-0 flex-1 gap-1.5 text-xs font-medium text-slate-600">Status
          <Select v-model="statusFilter"><SelectTrigger class="w-full"><SelectValue placeholder="All statuses" /></SelectTrigger><SelectContent><SelectItem value="all">All statuses</SelectItem><SelectItem value="pending">Pending</SelectItem><SelectItem value="reviewed">Reviewed</SelectItem><SelectItem value="dismissed">Dismissed</SelectItem></SelectContent></Select>
        </label>
        <label class="grid min-w-0 flex-1 gap-1.5 text-xs font-medium text-slate-600">Priority
          <Select v-model="priorityFilter"><SelectTrigger class="w-full"><SelectValue placeholder="All priorities" /></SelectTrigger><SelectContent><SelectItem value="all">All priorities</SelectItem><SelectItem value="high">High</SelectItem><SelectItem value="medium">Medium</SelectItem><SelectItem value="low">Low</SelectItem></SelectContent></Select>
        </label>
        <label class="grid min-w-0 flex-1 gap-1.5 text-xs font-medium text-slate-600">Type
          <Select v-model="typeFilter"><SelectTrigger class="w-full"><SelectValue placeholder="All types" /></SelectTrigger><SelectContent><SelectItem value="all">All types</SelectItem><SelectItem value="low_stock">Low stock</SelectItem><SelectItem value="top_products">Top products</SelectItem><SelectItem value="sales_performance">Sales performance</SelectItem><SelectItem value="profit_review">Profit review</SelectItem><SelectItem value="expense_management">Expense management</SelectItem><SelectItem value="promotion_opportunity">Promotional opportunity</SelectItem></SelectContent></Select>
        </label>
        <Button v-if="hasFilters" type="button" variant="ghost" class="shrink-0 text-slate-500" @click="clearFilters">Clear filters</Button>
      </div>
    </section>

    <div v-if="loading && recommendations.length === 0" class="flex items-center justify-center rounded-xl border border-slate-200 bg-white py-16 text-sm text-slate-500" role="status"><LoaderCircle class="mr-2 size-5 animate-spin" />Loading recommendations...</div>
    <section v-else-if="!loading && !errorMessage && recommendations.length === 0" class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-14 text-center">
      <Lightbulb class="mx-auto size-8 text-[#2457B8]" />
      <h3 class="mt-3 font-semibold text-[#172B67]">{{ hasFilters ? 'No recommendations match these filters' : 'No recommendations yet' }}</h3>
      <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ hasFilters ? 'Try different filters or clear them to see all recommendations.' : 'Generate recommendations to review evidence-based findings from your business data.' }}</p>
      <Button v-if="hasFilters" variant="outline" class="mt-4" @click="clearFilters">Clear filters</Button>
    </section>

    <section v-else class="space-y-3" aria-label="Business recommendations">
      <article v-for="item in recommendations" :key="item.id" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="text-base font-semibold text-[#172B67]">{{ item.title }}</h3>
              <span class="rounded-full border px-2 py-0.5 text-[11px] font-semibold capitalize" :class="item.priority === 'high' ? 'border-red-200 bg-red-50 text-red-700' : item.priority === 'medium' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-slate-200 bg-slate-50 text-slate-600'">{{ item.priority }} priority</span>
              <span class="rounded-full border border-blue-100 bg-[#F0F8FF] px-2 py-0.5 text-[11px] font-medium text-[#2457B8]">{{ typeLabels[item.recommendation_type] }}</span>
              <span class="rounded-full border border-slate-200 px-2 py-0.5 text-[11px] capitalize text-slate-600">{{ item.status }}</span>
            </div>
            <p class="mt-2 text-sm leading-6 text-slate-700">{{ item.description }}</p>
            <div class="mt-3 rounded-lg bg-[#F0F8FF]/70 px-3 py-2.5">
              <p class="text-xs font-semibold text-[#172B67]">Why this was suggested</p>
              <p class="mt-1 text-sm leading-5 text-slate-600">{{ item.reasoning }}</p>
            </div>
            <div v-if="supportingEntries(item.supporting_data).length || supportingGroups(item.supporting_data).length" class="mt-3">
              <p class="text-xs font-semibold text-slate-600">Supporting business data</p>
              <dl v-if="supportingEntries(item.supporting_data).length" class="mt-1 grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="(entry, index) in supportingEntries(item.supporting_data)" :key="`${item.id}-${index}`" class="min-w-0 text-xs"><dt class="inline text-slate-500">{{ entry.label }}: </dt><dd class="inline break-words font-medium text-slate-700">{{ entry.value }}</dd></div>
              </dl>
              <div v-if="supportingGroups(item.supporting_data).length" class="mt-2 grid gap-2 sm:grid-cols-2">
                <div v-for="(group, index) in supportingGroups(item.supporting_data)" :key="`${item.id}-group-${index}`" class="rounded-lg border border-slate-100 px-3 py-2"><p class="break-words text-xs font-semibold text-[#172B67]">{{ group.title }}</p><p v-for="(detail, detailIndex) in group.details" :key="detailIndex" class="mt-0.5 text-xs text-slate-600">{{ detail }}</p></div>
              </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-500">
              <span>Data snapshot: {{ formatDate(item.data_snapshot_at) }}</span>
              <RouterLink v-if="item.source_conversation_id" :to="{ name: 'app.ai-assistant', query: { conversation: String(item.source_conversation_id) } }" class="font-medium text-[#2457B8] underline-offset-2 hover:underline">Open source conversation</RouterLink>
            </div>
          </div>
          <div v-if="item.status === 'pending'" class="flex shrink-0 gap-2 sm:flex-col">
            <Button type="button" variant="outline" size="sm" class="gap-1.5" :disabled="actionId !== null || generating" :aria-busy="actionId === item.id && activeAction === 'review'" @click="updateStatus(item, 'review')"><LoaderCircle v-if="actionId === item.id && activeAction === 'review'" class="size-3.5 animate-spin motion-reduce:animate-none" /><Check v-else class="size-3.5" />Mark as Reviewed</Button>
            <Button type="button" variant="ghost" size="sm" class="gap-1.5 text-slate-500 hover:text-red-700" :disabled="actionId !== null || generating" :aria-busy="actionId === item.id && activeAction === 'dismiss'" @click="updateStatus(item, 'dismiss')"><LoaderCircle v-if="actionId === item.id && activeAction === 'dismiss'" class="size-3.5 animate-spin motion-reduce:animate-none" /><X v-else class="size-3.5" />Dismiss</Button>
          </div>
        </div>
      </article>
      <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-slate-500">{{ total }} recommendations · Page {{ page }} of {{ lastPage }}</p>
        <div class="flex justify-end gap-2"><Button variant="outline" size="sm" :disabled="page <= 1 || loading" @click="changePage(-1)">Previous</Button><Button variant="outline" size="sm" :disabled="page >= lastPage || loading" @click="changePage(1)">Next</Button></div>
      </div>
    </section>
  </div>
</template>
