<template>
  <!-- One Analytics number: yours, beside everyone's under the same filters -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <p v-if="dashboardHideAnalytics" class="text-subtext">{{ $t('Analytics data shows only to its own account.') }}</p>
    <p v-else-if="otherPlayer" class="text-subtext">{{ $t("Analytics has your own games only, not :player's.", { player: otherPlayer.battletag }) }}</p>
    <p v-else-if="denied" class="text-subtext">
      {{ $t('Analytics needs Patreon, a paid API plan or a trial.') }} <a href="/Analytics" class="link">{{ $t('See Analytics') }}</a>
    </p>
    <p v-else-if="error" class="text-subtext">{{ error }}</p>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
    <div v-else class="grid grid-cols-2 gap-4">
      <stat-box :title="$t('You')" :value="shown(values.you)"></stat-box>
      <stat-box :title="$t('Global')" :value="shown(values.global)"></stat-box>
    </div>
  </panel-box>
</template>

<script>
export default {
  name: 'DashboardAnalyticsStat',
  inject: ['dashboardHideAnalytics', 'dashboardPost', 'dashboardFilters', 'dashboardCanvas'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: tab, query (the response list), match (fields a row must have, e.g. phase), field,
    // divide_by (a field to divide by), format: ratio (0-1 shown as %), percent, seconds, number
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      data: null,
      loading: false,
      error: null,
      denied: false,
    };
  },
  computed: {
    otherPlayer() {
      return this.dashboardCanvas.otherPlayer(this.card.key);
    },
    filterParams() {
      const { game_type: gameType, game_map: map, hero } = this.card.filters;
      const heroId = hero ? this.dashboardFilters.heroes.find(item => item.name === hero)?.code ?? null : null;
      return { game_type: gameType || [], game_map: map ? [map] : [], hero: heroId };
    },
    subtitle() {
      const { hero, game_map: map } = this.card.filters;
      return [this.$t(this.cardType.origin || this.cardType.panel), hero && this.$heroName(hero), map && this.$mapName(map), this.options].filter(Boolean).join(' · ');
    },
    values() {
      return { you: this.valueFor('you'), global: this.valueFor('global') };
    },
  },
  watch: {
    filterParams: {
      handler() {
        this.load();
      },
      immediate: true,
    },
    otherPlayer() {
      this.load();
    },
  },
  methods: {
    valueFor(who) {
      const rows = this.data?.[this.cardType.query] || [];
      const match = { ...(this.cardType.match || {}) };
      const row = rows.find(item => (item.who === undefined || item.who === who) && Object.entries(match).every(([key, value]) => item[key] == value));
      if (!row) {
        return null;
      }
      const value = Number(row[this.cardType.field]);
      const divisor = this.cardType.divide_by ? Number(row[this.cardType.divide_by]) : 1;
      return Number.isFinite(value) && divisor ? value / divisor : null;
    },
    shown(value) {
      if (value === null) {
        return '-';
      }
      switch (this.cardType.format) {
        case 'ratio':
          return (value * 100).toFixed(1) + '%';
        case 'percent':
          return value.toFixed(1) + '%';
        case 'seconds': {
          const seconds = Math.round(value);
          return `${Math.floor(Math.abs(seconds) / 60)}:${String(Math.abs(seconds) % 60).padStart(2, '0')}`;
        }
        default:
          return value.toFixed(2);
      }
    },
    async load() {
      // Not the board owner's account: no Analytics data at all
      if (this.dashboardHideAnalytics || this.otherPlayer) {
        return;
      }
      // Logged out, on an example board: the request would only go to the login page
      if (!window.loggedIn) {
        this.denied = true;
        return;
      }
      this.loading = true;
      this.error = null;
      this.denied = false;
      try {
        this.data = await this.dashboardPost('/Analytics/Data/' + this.cardType.tab, this.filterParams);
      } catch (error) {
        this.data = null;
        if ([401, 403, 404].includes(error?.response?.status)) {
          this.denied = true;
        } else {
          this.error = this.$loadError(error, () => this.load())?.message || this.$t('This card could not load.');
        }
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
