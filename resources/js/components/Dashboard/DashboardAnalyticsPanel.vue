<template>
  <!-- One section of the Analytics page, for the logged-in account, drawn by the page's own component -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <p v-if="dashboardHideAnalytics" class="text-subtext">{{ $t('Analytics data shows only to its own account.') }}</p>
    <p v-else-if="otherPlayer" class="text-subtext">{{ $t("Analytics has your own games only, not :player's.", { player: otherPlayer.battletag }) }}</p>
    <p v-else-if="denied" class="text-subtext">
      {{ $t('Analytics needs Patreon, a paid API plan or a trial.') }} <a href="/Analytics" class="link">{{ $t('See Analytics') }}</a>
    </p>
    <p v-else-if="error" class="text-subtext">{{ error }}</p>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
    <component :is="cardType.component" v-else-if="data" v-bind="sectionProps"></component>
  </panel-box>
</template>

<script>
// The props each section component takes, as AnalyticsPage passes them
const SECTION_PROPS = {
  deaths: ['game', 'data', 'maps', 'heroes', 'gameMaps', 'selectedMaps', 'tabMap', 'pickableMaps'],
  map: ['game', 'data', 'maps', 'heroes', 'gameMaps', 'selectedMaps', 'tabMap', 'pickableMaps'],
  positioning: ['game', 'data', 'maps', 'heroes'],
  objectives: ['game', 'data'],
  timelines: ['game', 'data', 'maps', 'heroes'],
  activity: ['game', 'data', 'maps', 'heroes', 'heroList', 'filterParams', 'dataUrl'],
  sessions: ['data', 'maps', 'heroes'],
  coaching: ['game', 'data', 'maps', 'heroes', 'filterParams', 'replayLink'],
  stacks: ['data', 'maps', 'heroes'],
  games: ['data', 'maps', 'heroes', 'replayLink'],
};

export default {
  name: 'DashboardAnalyticsPanel',
  inject: ['dashboardHideAnalytics', 'dashboardPost', 'dashboardFilters', 'dashboardAnalytics', 'dashboardCanvas'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: tab, component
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
    // As AnalyticsPage sends them: game types by short name, maps by name, the hero by id
    filterParams() {
      const { game_type: gameType, game_map: map, hero } = this.card.filters;
      const heroId = hero ? this.dashboardFilters.heroes.find(item => item.name === hero)?.code ?? null : null;
      return { game_type: gameType || [], game_map: map ? [map] : [], hero: heroId };
    },
    subtitle() {
      const { hero, game_map: map } = this.card.filters;
      return [this.$t('Analytics'), hero && this.$heroName(hero), map && this.$mapName(map), this.options].filter(Boolean).join(' · ');
    },
    sectionProps() {
      const all = {
        game: null,
        data: this.data,
        maps: this.dashboardAnalytics.maps || {},
        heroes: this.dashboardFilters.heroes,
        heroList: this.dashboardAnalytics.heroList || [],
        gameMaps: this.dashboardFilters.game_maps,
        selectedMaps: this.filterParams.game_map,
        tabMap: this.card.filters.game_map || null,
        pickableMaps: null,
        filterParams: this.filterParams,
        dataUrl: '/Analytics/Data/',
        replayLink: replayId => '/Analytics/Match/Single/' + replayId + '/Replay',
      };
      return Object.fromEntries((SECTION_PROPS[this.cardType.tab] || ['data']).map(key => [key, all[key]]));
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
        // Not allowed Analytics: the endpoint answers 404, or 401 logged out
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
