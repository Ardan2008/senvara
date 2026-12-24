<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, Copy, Download, FileSpreadsheet, FileText, LoaderCircle } from 'lucide-vue-next'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { downloadAIReport } from '@/services/ai'
import type { AIChartPayload, AIToolName } from '@/types/ai'
import BusinessToolResult from '@/components/features/ai/BusinessToolResult.vue'
import MarkdownInline from '@/components/features/ai/MarkdownInline.vue'
import AIChartRenderer from '@/components/features/ai/charts/AIChartRenderer.vue'

type MarkdownBlock = {
  id: string
  kind: 'paragraph' | 'heading' | 'list' | 'table' | 'code'
  text?: string
  level?: number
  ordered?: boolean
  items?: string[]
  headers?: string[]
  rows?: string[][]
  code?: string
  language?: string
}

type HighlightToken = { text: string; kind: 'plain' | 'keyword' | 'string' | 'number' | 'comment' | 'function' | 'punctuation' }

const props = defineProps<{
  content: string
  toolUsed?: AIToolName | null
  toolData?: Record<string, unknown> | null
  charts?: AIChartPayload[]
  conversationId?: number | null
  messageId?: number
}>()

const businessResult = ref<InstanceType<typeof BusinessToolResult> | null>(null)
const copiedId = ref('')
const copyFeedback = ref('')
const exportFormat = ref<'pdf' | 'xlsx' | null>(null)
const exportFeedback = ref('')
const exportError = ref(false)
const exportMenuOpen = ref(false)
let feedbackTimer: ReturnType<typeof setTimeout> | undefined
let exportFeedbackTimer: ReturnType<typeof setTimeout> | undefined

function isTableDivider(line: string) {
  return line.includes('|') && /^\s*\|?\s*:?-{3,}:?\s*(?:\|\s*:?-{3,}:?\s*)+\|?\s*$/.test(line)
}

function tableCells(line: string): string[] {
  const trimmed = line.trim().replace(/^\|/, '').replace(/\|$/, '')
  return trimmed.split(/(?<!\\)\|/).map(cell => cell.trim().replace(/\\\|/g, '|'))
}

function isListLine(line: string) {
  return /^\s*(?:[-*+]\s+|\d+[.)]\s+)/.test(line)
}

function isBlockStart(lines: string[], index: number) {
  const line = lines[index] ?? ''
  return /^\s{0,3}(?:```+|~~~+)/.test(line)
    || /^\s{0,3}#{1,6}\s+/.test(line)
    || isListLine(line)
    || (index + 1 < lines.length && isTableDivider(lines[index + 1] ?? '') && line.includes('|'))
}

function parseMarkdown(source: string): MarkdownBlock[] {
  const lines = source.replace(/\r\n?/g, '\n').split('\n')
  const blocks: MarkdownBlock[] = []
  let index = 0
  let sequence = 0
  const push = (block: Omit<MarkdownBlock, 'id'>) => blocks.push({ ...block, id: `block-${sequence++}` })

  while (index < lines.length) {
    const line = lines[index] ?? ''
    if (!line.trim()) {
      index++
      continue
    }

    const fence = line.match(/^\s{0,3}(`{3,}|~{3,})\s*([\w#+.-]*)?.*$/)
    if (fence) {
      const marker = fence[1] ?? '```'
      const closing = new RegExp(`^\\s{0,3}${marker[0]}{${marker.length},}\\s*$`)
      const codeLines: string[] = []
      index++
      while (index < lines.length && !closing.test(lines[index] ?? '')) {
        codeLines.push(lines[index] ?? '')
        index++
      }
      if (index < lines.length) index++
      push({ kind: 'code', code: codeLines.join('\n'), language: (fence[2] ?? '').trim() })
      continue
    }

    const heading = line.match(/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/)
    if (heading) {
      push({ kind: 'heading', level: heading[1]?.length ?? 2, text: heading[2] ?? '' })
      index++
      continue
    }

    if (index + 1 < lines.length && line.includes('|') && isTableDivider(lines[index + 1] ?? '')) {
      const headers = tableCells(line)
      index += 2
      const rows: string[][] = []
      while (index < lines.length && (lines[index] ?? '').includes('|') && (lines[index] ?? '').trim()) {
        const row = tableCells(lines[index] ?? '')
        rows.push(headers.map((_, cellIndex) => row[cellIndex] ?? ''))
        index++
      }
      push({ kind: 'table', headers, rows })
      continue
    }

    if (isListLine(line)) {
      const ordered = /^\s*\d+[.)]\s+/.test(line)
      const items: string[] = []
      while (index < lines.length && isListLine(lines[index] ?? '') && /^\s*\d+[.)]\s+/.test(lines[index] ?? '') === ordered) {
        items.push((lines[index] ?? '').replace(/^\s*(?:[-*+]\s+|\d+[.)]\s+)/, '').trim())
        index++
      }
      push({ kind: 'list', ordered, items })
      continue
    }

    const paragraph = [line.trim()]
    index++
    while (index < lines.length && (lines[index] ?? '').trim() && !isBlockStart(lines, index)) {
      paragraph.push((lines[index] ?? '').trim())
      index++
    }
    push({ kind: 'paragraph', text: paragraph.join(' ') })
  }
  return blocks
}

const blocks = computed(() => parseMarkdown(props.content))
function isRawJson(value: string) {
  try {
    const parsed: unknown = JSON.parse(value)
    return parsed !== null && typeof parsed === 'object'
  } catch {
    return false
  }
}
const isIncompleteToolText = computed(() => Boolean(props.toolUsed && (
  /^\s*(?:here(?:\s+you\s+go|\s+are\s+(?:the\s+)?results?)?|sure|okay|ok|done|results?)[.!,:;\s]*$/i.test(props.content)
  || isRawJson(props.content.trim())
)))
const showText = computed(() => props.content.trim() !== '' && !isIncompleteToolText.value)
const exportableReport = computed(() => {
  if (!props.conversationId || !props.messageId || !props.toolUsed) return false
  const data = props.toolData
  if (props.toolUsed === 'render_business_chart') {
    return Array.isArray(props.charts) && props.charts.some(chart => {
      const dateValid = (value: string) => /^\d{4}-\d{2}-\d{2}$/.test(value)
      const moneyValid = (value: unknown) => typeof value === 'string' && /^-?\d{1,13}(?:\.\d{1,2})?$/.test(value)
      if (!dateValid(chart.start_date) || !dateValid(chart.end_date) || !Array.isArray(chart.data)) return false
      if (chart.type === 'sales_trend') return chart.data.length <= 31 && chart.data.every(row => dateValid(row.date) && moneyValid(row.revenue))
      if (chart.type === 'revenue_vs_expenses') return chart.data.length <= 31 && chart.data.every(row => dateValid(row.date) && moneyValid(row.revenue) && moneyValid(row.expenses))
      if (chart.type === 'top_products') return chart.data.length <= 10 && chart.data.every(row => typeof row.product_name === 'string' && row.product_name.length <= 255 && Number.isSafeInteger(row.quantity_sold) && row.quantity_sold >= 0)
      return false
    })
  }
  if (!data) return false
  const isMoney = (value: unknown) => typeof value === 'string' && /^-?\d{1,13}(?:\.\d{1,2})?$/.test(value)
  const isInteger = (value: unknown) => Number.isSafeInteger(value) && Number(value) >= 0
  if (props.toolUsed === 'get_sales_summary') return isInteger(data.total_transactions) && isMoney(data.total_sales) && isMoney(data.gross_profit)
  if (props.toolUsed === 'calculate_profit') return ['total_sales', 'total_cost', 'gross_profit', 'total_expenses', 'estimated_net_profit'].every(key => isMoney(data[key]))
  if (props.toolUsed === 'get_top_products') return Array.isArray(data.products) && data.products.every((row: unknown) => isRecord(row) && typeof row.product_name === 'string' && isInteger(row.total_quantity) && isMoney(row.total_sales))
  if (props.toolUsed === 'get_low_stock_products') return Array.isArray(data.products) && data.products.every((row: unknown) => isRecord(row) && typeof row.name === 'string' && isInteger(row.stock) && isInteger(row.minimum_stock))
  if (props.toolUsed === 'get_expense_summary') return isInteger(data.total_transactions) && isMoney(data.total_expenses) && Array.isArray(data.categories) && data.categories.every((row: unknown) => isRecord(row) && typeof row.category === 'string' && isInteger(row.total_transactions) && isMoney(row.total_amount))
  return false
})

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

function headingTag(level = 2) {
  return `h${Math.min(6, Math.max(1, level))}`
}

const keywordSet = new Set([
  'as', 'async', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'def', 'default', 'delete', 'do', 'else', 'export', 'extends', 'false', 'finally', 'for', 'from', 'function', 'if', 'import', 'in', 'interface', 'let', 'new', 'null', 'of', 'pass', 'print', 'private', 'public', 'return', 'static', 'throw', 'true', 'try', 'var', 'void', 'while', 'yield', 'SELECT', 'FROM', 'WHERE', 'JOIN', 'LEFT', 'RIGHT', 'GROUP', 'BY', 'ORDER', 'LIMIT', 'INSERT', 'UPDATE', 'DELETE', 'INTO', 'VALUES', 'AND', 'OR', 'NOT', 'AS', 'NULL', 'TRUE', 'FALSE',
])

function highlightCode(code: string): HighlightToken[] {
  const pattern = /\/\*[\s\S]*?\*\/|\/\/[^\n]*|#[^\n]*|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`|\b[A-Za-z_$][\w$]*\b|\b\d+(?:\.\d+)?\b|===|!==|=>|==|!=|<=|>=|&&|\|\||[=+*\/<>!-]|\{|\}|\(|\)|\[|\]|;|,|\./g
  const tokens: HighlightToken[] = []
  let cursor = 0
  for (const match of code.matchAll(pattern)) {
    const value = match[0]
    const start = match.index ?? 0
    if (start > cursor) tokens.push({ text: code.slice(cursor, start), kind: 'plain' })
    let kind: HighlightToken['kind'] = 'plain'
    if (/^(?:\/\*|\/\/|#)/.test(value)) kind = 'comment'
    else if (/^(?:"|'|`)/.test(value)) kind = 'string'
    else if (/^\d/.test(value)) kind = 'number'
    else if (keywordSet.has(value) || keywordSet.has(value.toUpperCase())) kind = 'keyword'
    else if (/^[A-Za-z_$][\w$]*$/.test(value) && /^\s*\(/.test(code.slice(start + value.length))) kind = 'function'
    else if (/^(?:===|!==|=>|==|!=|<=|>=|&&|\|\||[=+*/<>!-]|\{|\}|\(|\)|\[|\]|;|,|\.)$/.test(value)) kind = 'punctuation'
    tokens.push({ text: value, kind })
    cursor = start + value.length
  }
  if (cursor < code.length) tokens.push({ text: code.slice(cursor), kind: 'plain' })
  return tokens.length ? tokens : [{ text: code, kind: 'plain' }]
}

function tokenClass(kind: HighlightToken['kind']) {
  return {
    plain: 'text-slate-100',
    keyword: 'text-violet-300',
    string: 'text-emerald-300',
    number: 'text-amber-300',
    comment: 'text-slate-400 italic',
    function: 'text-cyan-300',
    punctuation: 'text-slate-300',
  }[kind]
}

async function copyText(value: string, id: string, successMessage: string) {
  try {
    await navigator.clipboard.writeText(value)
    copiedId.value = id
    copyFeedback.value = successMessage
  } catch {
    copiedId.value = ''
    copyFeedback.value = 'Copy failed. Check clipboard permissions and try again.'
  }
  if (feedbackTimer) clearTimeout(feedbackTimer)
  feedbackTimer = setTimeout(() => {
    copiedId.value = ''
    copyFeedback.value = ''
  }, 2200)
}

function responseTextForCopy() {
  const sections = [showText.value ? props.content.trim() : '']
  if (businessResult.value?.copyText) sections.push(businessResult.value.copyText)
  return sections.filter(Boolean).join('\n\n')
}

async function exportReport(format: 'pdf' | 'xlsx') {
  if (!exportableReport.value || !props.conversationId || !props.messageId || exportFormat.value) return
  exportFormat.value = format
  exportMenuOpen.value = false
  exportFeedback.value = ''
  try {
    const result = await downloadAIReport(props.conversationId, props.messageId, format)
    const url = URL.createObjectURL(result.blob)
    const link = document.createElement('a')
    link.href = url
    link.download = result.filename && /^[a-z0-9][a-z0-9._-]+\.(?:pdf|xlsx)$/i.test(result.filename)
      ? result.filename
      : `senvara-report-${props.messageId}.${format}`
    document.body.append(link)
    link.click()
    link.remove()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    exportError.value = false
    exportFeedback.value = `${format === 'pdf' ? 'PDF' : 'Excel'} report downloaded.`
  } catch {
    exportError.value = true
    exportFeedback.value = 'Unable to export this report. Please try again.'
  } finally {
    exportFormat.value = null
    if (exportFeedbackTimer) clearTimeout(exportFeedbackTimer)
    exportFeedbackTimer = setTimeout(() => { exportFeedback.value = '' }, 3500)
  }
}
</script>

<template>
  <div class="min-w-0 space-y-3">
    <div v-if="showText" class="space-y-3 break-words text-sm leading-6 text-slate-700">
      <template v-for="block in blocks" :key="block.id">
        <component :is="headingTag(block.level)" v-if="block.kind === 'heading'" class="font-semibold leading-snug text-[#172B67]" :class="block.level === 1 ? 'text-xl' : block.level === 2 ? 'text-lg' : 'text-base'"><MarkdownInline :text="block.text ?? ''" /></component>
        <p v-else-if="block.kind === 'paragraph'" class="whitespace-pre-wrap"><MarkdownInline :text="block.text ?? ''" /></p>
        <component :is="block.ordered ? 'ol' : 'ul'" v-else-if="block.kind === 'list'" class="space-y-1 pl-5" :class="block.ordered ? 'list-decimal' : 'list-disc'"><li v-for="(item, index) in block.items" :key="`${block.id}-${index}`"><MarkdownInline :text="item" /></li></component>
        <div v-else-if="block.kind === 'table'" class="overflow-x-auto rounded-lg border border-slate-200">
          <table class="w-full min-w-max border-collapse text-left text-xs sm:text-sm">
            <thead class="bg-[#F0F8FF]"><tr><th v-for="(header, index) in block.headers" :key="`${block.id}-head-${index}`" scope="col" class="border-b border-slate-200 px-3 py-2 font-semibold text-[#172B67]"><MarkdownInline :text="header" /></th></tr></thead>
            <tbody><tr v-for="(row, rowIndex) in block.rows" :key="`${block.id}-row-${rowIndex}`" class="odd:bg-white even:bg-slate-50/70"><td v-for="(cell, cellIndex) in row" :key="`${block.id}-${rowIndex}-${cellIndex}`" class="border-b border-slate-100 px-3 py-2 align-top last:border-0"><MarkdownInline :text="cell" /></td></tr></tbody>
          </table>
        </div>
        <section v-else-if="block.kind === 'code'" class="overflow-hidden rounded-xl border border-slate-700 bg-[#111827]" :aria-label="`${block.language || 'Code'} code block`">
          <header class="flex items-center justify-between border-b border-slate-700 px-3 py-2"><span class="text-xs font-medium text-slate-300">{{ block.language || 'Code' }}</span><Button variant="ghost" size="sm" class="h-7 gap-1.5 text-slate-300 hover:bg-slate-700 hover:text-white" :aria-label="copiedId === block.id ? 'Code copied' : 'Copy code'" @click="copyText(block.code ?? '', block.id, 'Code copied')"><Check v-if="copiedId === block.id" class="size-3.5" /><Copy v-else class="size-3.5" />{{ copiedId === block.id ? 'Copied' : 'Copy' }}</Button></header>
          <pre class="max-w-full overflow-x-auto p-4 text-xs leading-5 sm:text-sm"><code><span v-for="(token, tokenIndex) in highlightCode(block.code ?? '')" :key="`${block.id}-token-${tokenIndex}`" :class="tokenClass(token.kind)">{{ token.text }}</span></code></pre>
        </section>
      </template>
    </div>

    <BusinessToolResult v-if="toolUsed && toolData" ref="businessResult" :tool-used="toolUsed" :data="toolData" />
    <AIChartRenderer v-if="charts?.length" :charts="charts" />
    <p v-else-if="!showText" class="text-sm text-slate-500">No response text is available.</p>

    <div class="flex flex-wrap items-center gap-2 pt-0.5">
      <Button variant="ghost" size="sm" class="h-7 gap-1.5 px-2 text-xs text-slate-500 hover:text-[#2457B8]" aria-label="Copy response" @click="copyText(responseTextForCopy(), 'response', 'Response copied')"><Check v-if="copiedId === 'response'" class="size-3.5" /><Copy v-else class="size-3.5" />{{ copiedId === 'response' ? 'Copied' : 'Copy response' }}</Button>
      <Popover v-if="exportableReport" v-model:open="exportMenuOpen">
        <PopoverTrigger as-child><Button variant="ghost" size="sm" class="h-7 gap-1.5 px-2 text-xs text-slate-500 hover:text-[#2457B8]" :disabled="exportFormat !== null"><LoaderCircle v-if="exportFormat" class="size-3.5 animate-spin" /><Download v-else class="size-3.5" />Export Report</Button></PopoverTrigger>
        <PopoverContent align="start" class="w-44 p-1.5">
          <button type="button" class="flex min-h-9 w-full items-center gap-2 rounded px-2 text-left text-sm text-slate-700 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] disabled:opacity-50" :disabled="exportFormat !== null" @click="exportReport('pdf')"><FileText class="size-4 text-[#2457B8]" />Export as PDF</button>
          <button type="button" class="flex min-h-9 w-full items-center gap-2 rounded px-2 text-left text-sm text-slate-700 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2457B8] disabled:opacity-50" :disabled="exportFormat !== null" @click="exportReport('xlsx')"><FileSpreadsheet class="size-4 text-[#2457B8]" />Export as Excel</button>
        </PopoverContent>
      </Popover>
      <span v-if="exportFeedback" class="text-xs" :class="exportError ? 'text-red-600' : 'text-emerald-700'" :role="exportError ? 'alert' : 'status'" aria-live="polite">{{ exportFeedback }}</span>
      <span v-if="copyFeedback" class="text-xs text-slate-500" role="status" aria-live="polite">{{ copyFeedback }}</span>
    </div>
  </div>
</template>
