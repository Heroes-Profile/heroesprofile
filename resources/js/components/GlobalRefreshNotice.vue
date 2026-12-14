<template>
  <!-- Above the page's data once a cached answer it showed has been computed again in the background -->
  <div v-if="ready" class="max-w-[93.75rem] w-full mx-auto mb-4 px-4 py-3 rounded border border-teal bg-teal/20 flex flex-wrap items-center gap-4 text-sm">
    <basil-icon name="notification"></basil-icon>
    <span class="flex-1">{{ $t('This page loaded saved data. Newer data is ready.') }}</span>
    <custom-button :text="'Reload'" :alt="'Reload'" :color="'teal'" :size="'small'" :ignoreclick="true" @click="reload"></custom-button>
  </div>
</template>

<script>
import { subscribeGlobalRefresh } from '../utils/globalAsyncPost';

export default {
  name: 'GlobalRefreshNotice',
  data() {
    return {
      ready: false,
      unsubscribe: null,
    };
  },
  mounted() {
    this.unsubscribe = subscribeGlobalRefresh(() => {
      this.ready = true;
    });
  },
  beforeUnmount() {
    this.unsubscribe?.();
  },
  methods: {
    // The page's filters run again (Filters.vue listens) and get the new answer from the cache; a page without
    // them reloads
    reload() {
      this.ready = false;
      const event = new CustomEvent('global-data-reload', { detail: { handled: false } });
      window.dispatchEvent(event);
      if (!event.detail.handled) {
        window.location.reload();
      }
    },
  },
};
</script>
