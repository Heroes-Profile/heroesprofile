<template>
  <div class="max-w-[93.75rem] w-full mx-auto mb-4 p-3 rounded border border-yellow bg-yellow/20 text-lyellow text-xs whitespace-pre-wrap">
    <div class="font-bold text-lyellow mb-1">Database debug (develop and test only)</div>
    <div>Page: {{ pageSource }}</div>
    <div v-for="(call, index) in calls" :key="index">{{ call.method }} {{ call.path }}: {{ call.source }}</div>
  </div>
</template>

<script>
import { subscribeDataSources } from '../utils/dataSourceDebug';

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
      unsubscribe: null,
    };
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
};
</script>
