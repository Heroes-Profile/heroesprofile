<template>
  <!-- A page's panel: its endpoint called with the card's filters, the answer drawn by the page's own component -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <p v-if="error" class="text-subtext">{{ error }}</p>
    <component :is="cardType.component" v-else-if="data !== null" v-bind="componentProps"></component>
  </panel-box>
</template>

<script>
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
    // A builds list sends its first build to the cards its arrows feed, then the one clicked
    offerBuild() {
      if (this.sendsBuild && Array.isArray(this.data) && this.data.length) {
        this.sendBuild(this.data[0]);
      }
    },
    // { hero, talents: { level: talent_id } }
    sendBuild(build) {
      this.build = build;
      const levels = { 1: 'level_one', 4: 'level_four', 7: 'level_seven', 10: 'level_ten', 13: 'level_thirteen', 16: 'level_sixteen', 20: 'level_twenty' };
      const talents = Object.fromEntries(Object.entries(levels).map(([level, key]) => [level, build[key]?.talent_id ?? null]));
      this.dashboardCanvas.publish(this.card, 'build', { hero: build.hero?.name || this.card.filters.hero || null, talents });
    },
    async load() {
      this.loading = true;
      this.error = null;
      try {
        const fetcher = this.cardType.async ? this.dashboardFetch : this.dashboardPost;
        this.data = valueAt(await fetcher(this.cardType.endpoint, this.params), this.cardType.data_path) ?? [];
        this.offerBuild();
      } catch (error) {
        this.data = null;
        this.error = error?.response?.status === 403 ? this.$t('Private profile') : (this.$loadError(error, () => this.load())?.message || this.$t('This card could not load.'));
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
