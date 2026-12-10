<template>
  <div
    v-if="showDebugBanner"
    class="max-w-[93.75rem] mx-auto mb-4 p-3 rounded border border-yellow bg-yellow/20 text-lyellow text-xs whitespace-pre-wrap"
  >
    <div class="font-bold text-lyellow mb-1">{{ pageLabel }} async debug (develop and test only)</div>
    <div v-if="serverDebugConfig">Server: {{ serverDebugSummary }}</div>
    <div v-if="databaseSummary">Database: {{ databaseSummary }}</div>
    <div>Load: {{ loadDebugStatus || 'waiting...' }}</div>
    <div v-if="headerDebugSummary">Headers: {{ headerDebugSummary }}</div>
    <div v-if="loadMeta && loadMeta.error" class="text-lred mt-1">{{ loadMeta.error }}</div>
  </div>
</template>

<script>
import { getLatestGlobalAsyncDebug, subscribeGlobalAsyncDebug } from '../../utils/globalAsyncPost';

export default {
  name: 'GlobalAsyncDebugBanner',
  props: {
    pageLabel: {
      type: String,
      required: true,
    },
  },
  data() {
    const debug = getLatestGlobalAsyncDebug();

    return {
      serverDebugConfig: null,
      loadMeta: debug.loadMeta,
      loadDebugStatus: debug.loadDebugStatus,
      unsubscribeDebug: null,
    };
  },
  computed: {
    showDebugBanner() {
      // GLOBAL_DEBUG_BANNER=false in .env turns it off
      if (document.querySelector('meta[name="global-debug-banner"]')?.content === '0') {
        return false;
      }
      const host = window.location.hostname;
      return host.includes('develop') || host.startsWith('test.') || host === 'localhost' || host === '127.0.0.1';
    },
    serverDebugSummary() {
      if (!this.serverDebugConfig) {
        return 'loading...';
      }

      if (this.serverDebugConfig.error) {
        return this.serverDebugConfig.error;
      }

      const cfg = this.serverDebugConfig;
      return [
        `APP_ENV=${cfg.app_env}`,
        `async_runtime=${cfg.global_async_enabled_runtime}`,
        `async_config=${cfg.global_async_enabled_config}`,
        `async_getenv=${cfg.global_async_getenv ?? 'unset'}`,
        `fresh_ttl=${cfg.cache_fresh_seconds_sample}s`,
        `handler=${cfg.cloud_tasks?.handler_url ? 'set' : 'missing'}`,
        `bypass_cache=${cfg.global_bypass_cache_runtime}`,
        `marker=${cfg.deploy_marker}`,
      ].join(' | ');
    },
    // The response says which database answered (analyticaldb sends X-Global-Data-Source); otherwise the MySQL globals connection
    databaseSummary() {
      const source = this.loadMeta?.postHeaders?.dataSource || this.loadMeta?.pollHeaders?.dataSource;
      if (source) {
        return source;
      }
      const db = this.serverDebugConfig?.database;
      if (!db) {
        return null;
      }
      const mysql = `MySQL ${db.mysql.connection} (${db.mysql.host}/${db.mysql.database})`;
      return db.analyticaldb?.pages ? `${mysql}; this page isn't on analyticaldb yet` : mysql;
    },
    headerDebugSummary() {
      if (!this.loadMeta) {
        return null;
      }

      const post = this.$formatResponseHeaders(this.loadMeta.postHeaders);
      const poll = this.$formatResponseHeaders(this.loadMeta.pollHeaders);
      const parts = [];

      if (post !== 'none') {
        parts.push(`POST: ${post}`);
      }

      if (poll !== 'none') {
        parts.push(`POLL: ${poll}`);
      }

      return parts.length ? parts.join(' || ') : null;
    },
  },
  mounted() {
    if (this.showDebugBanner) {
      this.fetchServerDebugConfig();
      this.unsubscribeDebug = subscribeGlobalAsyncDebug(({ loadMeta, loadDebugStatus }) => {
        this.loadMeta = loadMeta;
        this.loadDebugStatus = loadDebugStatus;
      });
    }
  },
  beforeUnmount() {
    if (this.unsubscribeDebug) {
      this.unsubscribeDebug();
    }
  },
  methods: {
    async fetchServerDebugConfig() {
      try {
        const response = await this.$axios.get('/api/v1/global/debug/config');
        this.serverDebugConfig = response.data;
      } catch (error) {
        this.serverDebugConfig = {
          error: error.response?.data?.message || error.message || 'Failed to load debug config',
        };
      }
    },
  },
};
</script>
