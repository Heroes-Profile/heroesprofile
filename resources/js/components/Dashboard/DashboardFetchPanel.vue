<template>
  <!-- A page's panel: its endpoint called with the card's filters, the answer drawn by the page's own component -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <p v-if="error" class="text-subtext">{{ error }}</p>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
    <component :is="cardType.component" v-else-if="data !== null" v-bind="componentProps" :class="{ 'dashboard-grows': cardType.component === 'global-talent-builds-section' }"></component>
  </panel-box>
</template>

<script>
import { TALENT_TIERS } from '../../utils/talentLevels';
import { LEVEL_KEYS, passedBuild } from '../../utils/talentBuilds';

// 'a.b' in an object; '' is the object itself
const valueAt = (data, path) => (!path ? data : path.split('.').reduce((value, key) => (value == null ? null : value[key]), data) ?? null);

export default {
  name: 'DashboardFetchPanel',
  inject: ['dashboardPageDefaults', 'dashboardFetch', 'dashboardPost', 'dashboardFilters', 'dashboardCanvas'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: endpoint, async (the global loader, which polls), params (fixed), component, data_prop
    // (the prop that gets the answer), data_path (where in the answer), props (fixed), filter_props (prop => filter key),
    // filters_prop (the prop that takes the site's filter lists)
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      data: null,
      loading: false,
      error: null,
      // The build sent on, a row of data: the first until another is clicked
      build: null,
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
      const { hero, game_map: map, role, season, division, player } = this.card.filters;
      return [
        this.$t(this.cardType.origin || this.cardType.panel),
        player && player.battletag,
        hero && this.$heroName(hero),
        map && this.$mapName(map),
        role && this.$t(role),
        season && this.$t('Season :season', { season }),
        division,
        this.options,
      ].filter(Boolean).join(' · ');
    },
    sendsBuild() {
      return (this.cardType.outputs || []).includes('build');
    },
    componentProps() {
      const props = { ...(this.cardType.props || {}), [this.cardType.data_prop || 'data']: this.data };
      Object.entries(this.cardType.filter_props || {}).forEach(([prop, key]) => {
        if (this.card.filters[key] !== undefined) {
          props[prop] = this.card.filters[key];
        }
      });
      if (this.sendsBuild) {
        Object.assign(props, { pickable: this.dashboardCanvas.hasOutbound(this.card.key), pickedBuild: this.build, onPick: this.sendBuild });
      }
      if (this.cardType.filters_prop) {
        props[this.cardType.filters_prop] = this.dashboardFilters;
      }
      return props;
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
    // A builds list sends its first build to the cards its arrows feed, then the one clicked. An arrow from one build's
    // own dot sends that one, so they're all offered
    offerBuild() {
      if (!this.sendsBuild) {
        return;
      }
      const rows = Array.isArray(this.data) ? this.data : [];
      this.dashboardCanvas.publish(this.card, 'builds', rows.slice(0, this.dashboardCanvas.maxBuildDots).map(this.buildValue));
      if (rows.length) {
        this.sendBuild(rows[0]);
      } else {
        this.build = null;
        this.dashboardCanvas.publish(this.card, 'build', null);
      }
    },
    sendBuild(build) {
      this.build = build;
      this.dashboardCanvas.publish(this.card, 'build', this.buildValue(build));
    },
    buildValue(build) {
      const talents = Object.fromEntries(TALENT_TIERS.map((level, index) => [level, build[LEVEL_KEYS[index]]?.talent_id ?? null]));
      return passedBuild(build.hero?.name || this.card.filters.hero, talents, this.card.filters);
    },
    async load() {
      // Only the latest load is drawn, if the options change while one is still out
      const run = this.run = (this.run || 0) + 1;
      this.loading = true;
      this.error = null;
      try {
        const fetcher = this.cardType.async ? this.dashboardFetch : this.dashboardPost;
        const answer = await fetcher(this.cardType.endpoint, this.params);
        if (run !== this.run) {
          return;
        }
        this.data = valueAt(answer, this.cardType.data_path) ?? [];
        this.offerBuild();
      } catch (error) {
        if (run !== this.run) {
          return;
        }
        this.data = null;
        this.error = error?.response?.status === 403 ? this.$t('Private profile') : (this.$loadError(error, () => this.load())?.message || this.$t('This card could not load.'));
      } finally {
        if (run === this.run) {
          this.loading = false;
        }
      }
    },
  },
};
</script>
