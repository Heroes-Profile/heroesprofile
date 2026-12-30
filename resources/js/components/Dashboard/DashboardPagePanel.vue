<template>
  <!-- A page's own component, drawn in a card the way its page draws it, for the card's player and filters -->
  <panel-box :title="cardType.title" :subtitle="subtitle">
    <template v-if="player" #right>
      <a class="link-more" :href="`/Player/${player.battletag}/${player.blizz_id}/${player.region}`">{{ player.battletag }} ({{ regionsmap[player.region] }})</a>
    </template>
    <!-- These read their starting hero, game type and timeframes once, so other ones draw them again -->
    <component :is="cardType.component" :key="`${card.filters.hero || ''}|${card.filters.game_type || ''}|${card.filters.timeframe || ''}`" v-bind="componentProps"></component>
  </panel-box>
</template>

<script>
export default {
  name: 'DashboardPagePanel',
  inject: ['regionsmap', 'dashboardFilters', 'dashboardPageDefaults'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: component, props (fixed), player_props (prop => battletag | blizz_id | region),
    // filter_props (prop => the card's filter key), filters_prop (the prop that takes the site's filter lists),
    // params_prop (the prop that takes the card's filters as one object)
    cardType: { type: Object, required: true },
  },
  computed: {
    player() {
      return this.card.filters.player || this.card.filters.players?.[0] || null;
    },
    subtitle() {
      const { hero, game_map: map, role } = this.card.filters;
      return [this.$t(this.cardType.origin || this.cardType.panel), hero && this.$heroName(hero), map && this.$mapName(map), role && this.$t(role), this.options].filter(Boolean).join(' · ');
    },
    componentProps() {
      const props = { ...(this.cardType.props || {}) };
      Object.entries(this.cardType.player_props || {}).forEach(([prop, field]) => {
        props[prop] = this.player?.[field];
      });
      Object.entries(this.cardType.filter_props || {}).forEach(([prop, key]) => {
        if (this.card.filters[key] !== undefined) {
          props[prop] = this.card.filters[key];
        }
      });
      if (this.cardType.filters_prop) {
        props[this.cardType.filters_prop] = this.dashboardFilters;
      }
      // The props the page's blade passes (heroes, defaulttimeframe...), by the names the component takes
      const defaults = this.dashboardPageDefaults;
      const shared = {
        heroes: defaults.heroes,
        defaulttimeframe: this.card.filters.timeframe?.length ? this.card.filters.timeframe : defaults.timeframe,
        defaulttimeframetype: this.card.filters.timeframe?.length ? this.card.filters.timeframe_type : defaults.timeframe_type,
        defaultbuildtype: defaults.defaultbuildtype,
        advancedfiltering: defaults.advancedfiltering,
        gametypedefault: this.card.filters.game_type?.length ? this.card.filters.game_type : ['sl'],
        urlparameters: {},
      };
      (this.cardType.shared_props || []).forEach(key => {
        props[key] = shared[key];
      });
      // The card's hero as the full hero row (inputhero)
      if (this.cardType.hero_prop && this.card.filters.hero) {
        props[this.cardType.hero_prop] = (defaults.heroes || []).find(hero => hero.name === this.card.filters.hero) || null;
      }
      // A build an arrow passed in (the Talent Builder's presetbuild)
      if (this.cardType.build_prop) {
        props[this.cardType.build_prop] = this.card.filters.build || null;
      }
      // A component that takes its filters as one object (player-awards-panel's params)
      if (this.cardType.params_prop) {
        const { player, players, ...filters } = this.card.filters;
        props[this.cardType.params_prop] = { ...(this.cardType.params || {}), ...filters };
      }
      return props;
    },
  },
};
</script>
