<template>
  <!-- One endpoint's changes, newest first; `quoted` words are parameters and fields, shown as code -->
  <ul class="flex flex-col gap-3">
    <li v-for="(entry, index) in entries" :key="index" class="flex flex-col sm:flex-row gap-x-5 gap-y-1">
      <span class="shrink-0 sm:w-[7.5rem] text-sm leading-[1.55] text-quest">{{ $formatDate(entry.date) }}</span>
      <span class="text-[max(0.9375rem,14px)] leading-[1.55] text-subtext">
        <span v-if="entry.type" class="inline-block mr-2 bg-surface-3 rounded-md px-2 py-px text-xs font-medium text-white">{{ $t(typeLabels[entry.type]) }}</span>
        <span v-if="entry.breaking" class="inline-block mr-2 bg-red/15 rounded-md px-2 py-px text-xs font-semibold text-red">{{ $t('Breaking') }}</span>
        <template v-for="(part, partIndex) in codeParts($t(entry.text))" :key="partIndex"><code v-if="part.code" class="font-mono text-white">{{ part.text }}</code><template v-else>{{ part.text }}</template></template>
      </span>
    </li>
  </ul>
</template>

<script>
import { TYPE_LABELS } from './ApiChangeFilter.vue';

export default {
  name: 'ApiChangeList',
  props: {
    entries: {
      type: Array,
      default: () => [],
    },
  },
  data() {
    return {
      typeLabels: TYPE_LABELS,
    };
  },
  methods: {
    codeParts(text) {
      return String(text).split('`').map((piece, index) => ({ text: piece, code: index % 2 === 1 })).filter(part => part.text !== '');
    },
  },
}
</script>
