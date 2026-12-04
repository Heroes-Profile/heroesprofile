<template>
  <details class="text-sm group">
    <summary class="inline-flex items-center gap-3 bg-surface-1 hover:bg-surface-2 transition-colors rounded-control px-3 py-2 cursor-pointer list-none select-none">
      <span>{{ $t(label) }}</span>
      <basil-icon name="arrow" class="rotate-90 transition-transform group-open:-rotate-90 text-xs"></basil-icon>
    </summary>
    <!-- A table wider than the card scrolls sideways inside it, with the arrows, rather than widening the page on phones -->
    <div class="pt-4">
      <scroll-hint-container><slot></slot></scroll-hint-container>
    </div>
  </details>
</template>

<script>
// The exact numbers behind a chart, closed until asked for
export default {
  name: 'AnalyticsNumbers',
  props: {
    label: { type: String, default: 'Show the numbers' },
  },
};
</script>
