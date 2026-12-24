<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ text: string }>()

type InlinePart = { kind: 'text' | 'bold' | 'italic' | 'code' | 'strike'; value: string }

function parts(text: string): InlinePart[] {
  const pattern = /(\*\*[^*\n]+?\*\*|__[^_\n]+?__|~~[^~\n]+?~~|`[^`\n]+`|\*[^*\n]+?\*|_[^_\n]+?_)/g
  const output: InlinePart[] = []
  let lastIndex = 0
  for (const match of text.matchAll(pattern)) {
    const value = match[0]
    const index = match.index ?? 0
    if (index > lastIndex) output.push({ kind: 'text', value: text.slice(lastIndex, index) })
    if (value.startsWith('**') || value.startsWith('__')) output.push({ kind: 'bold', value: value.slice(2, -2) })
    else if (value.startsWith('~~')) output.push({ kind: 'strike', value: value.slice(2, -2) })
    else if (value.startsWith('`')) output.push({ kind: 'code', value: value.slice(1, -1) })
    else output.push({ kind: 'italic', value: value.slice(1, -1) })
    lastIndex = index + value.length
  }
  if (lastIndex < text.length) output.push({ kind: 'text', value: text.slice(lastIndex) })
  return output.length ? output : [{ kind: 'text', value: '' }]
}

const inlineParts = computed(() => parts(props.text))
</script>

<template>
  <template v-for="(part, index) in inlineParts" :key="index">
    <strong v-if="part.kind === 'bold'">{{ part.value }}</strong>
    <em v-else-if="part.kind === 'italic'">{{ part.value }}</em>
    <code v-else-if="part.kind === 'code'" class="rounded bg-slate-200/70 px-1 py-0.5 font-mono text-[0.9em] text-[#172B67]">{{ part.value }}</code>
    <del v-else-if="part.kind === 'strike'">{{ part.value }}</del>
    <span v-else>{{ part.value }}</span>
  </template>
</template>
