<template>
  <!-- Collapsed: a small button in the corner, taking no room on the page -->
  <button v-if="collapsed" type="button" class="fixed bottom-2 left-2 z-40 px-2 py-1 rounded border border-yellow bg-surface text-lyellow text-xs" title="Show database debug" @click="toggle">DB debug ({{ calls.length }})</button>
  <div v-else class="max-w-[93.75rem] w-full mx-auto mb-4 p-3 rounded border border-yellow bg-yellow/20 text-lyellow text-xs whitespace-pre-wrap">
    <div class="flex items-center justify-between gap-4 mb-1">
      <span class="font-bold text-lyellow">Database debug (develop and test only)</span>
      <button type="button" class="font-bold hover:text-white" @click="toggle">Collapse</button>
    </div>
    <div>Page: {{ pageSource }}</div>
    <div v-for="(call, index) in calls" :key="index">{{ call.method }} {{ call.path }}: {{ call.source }}</div>
  </div>
</template>

<script>
import { subscribeDataSources } from '../utils/dataSourceDebug';

const COLLAPSED_KEY = 'databaseDebugCollapsed';

export default {
  name: 'DataSourceDebugBanner',
  props: {
    pageSource: {
      type: String,
      required: true,
    },
  },
  data() {
    return {
      calls: [],
      collapsed: false,
      unsubscribe: null,
    };
  },
  created() {
    try {
      this.collapsed = localStorage.getItem(COLLAPSED_KEY) === '1';
    } catch {
      // Storage blocked: opens each time
    }
  },
  mounted() {
    this.unsubscribe = subscribeDataSources((calls) => {
      this.calls = calls;
    });
  },
  beforeUnmount() {
    if (this.unsubscribe) {
      this.unsubscribe();
    }
  },
  methods: {
    // Kept in this browser for every page
    toggle() {
      this.collapsed = !this.collapsed;
      try {
        localStorage.setItem(COLLAPSED_KEY, this.collapsed ? '1' : '0');
      } catch {
        // Storage blocked: lasts until the next page
      }
    },
  },
};
</script>
