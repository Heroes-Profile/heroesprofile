<template>
  <!-- One number from a page's endpoint, for the card's filters -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <p v-if="error" class="text-subtext">{{ error }}</p>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
    <span v-else class="text-4xl font-bold text-header">{{ shown }}</span>
  </panel-box>
</template>

<script>
import { formatDuration, durationTextSeconds } from '../../utils/formatDuration';

// 'a.b' in an object; -1 is a list's last item
const valueAt = (data, path) => path.split('.').reduce((value, key) => {
  if (value == null) {
    return null;
  }
  return key === '-1' && Array.isArray(value) ? value[value.length - 1] : value[key];
}, data) ?? null;

export default {
  name: 'DashboardValueCard',
  inject: ['dashboardPageDefaults', 'dashboardFetch', 'dashboardPost'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: endpoint, async, params, value (dot path; -1 = last), format: number, percent, duration, seconds
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      value: null,
      loading: false,
      error: null,
    };
  },
  computed: {
    params() {
      const { player, ...filters } = this.card.filters;
      // A global card starts on the latest patch
      const patch = this.cardType.global ? { timeframe_type: this.dashboardPageDefaults.timeframe_type, timeframe: this.dashboardPageDefaults.timeframe } : {};
      return { ...patch, ...(this.cardType.params || {}), ...filters, ...(player || {}) };
    },
    subtitle() {
      const { season, division } = this.card.filters;
      return [this.$t(this.cardType.origin || this.cardType.panel), season && this.$t('Season :season', { season }), division, this.options].filter(Boolean).join(' · ');
    },
    shown() {
      if (this.value === null || this.value === '') {
        return '-';
      }
      if (this.cardType.format === 'percent') {
        return Number(this.value).toFixed(2) + '%';
      }
      if (this.cardType.format === 'duration') {
        const seconds = typeof this.value === 'string' ? durationTextSeconds(this.value) : Number(this.value);
        return seconds === null ? this.value : formatDuration(seconds);
      }
      if (this.cardType.format === 'seconds') {
        const seconds = Math.round(Number(this.value));
        return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
      }
      const number = Number(this.value);
      return Number.isFinite(number) ? number.toLocaleString('en-US') : this.value;
    },
  },
  watch: {
    params: {
      handler() {
        this.load();
      },
      immediate: true,
    },
  },
  methods: {
    async load() {
      this.loading = true;
      this.error = null;
      try {
        const fetcher = this.cardType.async ? this.dashboardFetch : this.dashboardPost;
        this.value = valueAt(await fetcher(this.cardType.endpoint, this.params), this.cardType.value);
      } catch (error) {
        this.value = null;
        this.error = error?.response?.status === 403 ? this.$t('Private profile') : (this.$loadError(error, () => this.load())?.message || this.$t('This card could not load.'));
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
