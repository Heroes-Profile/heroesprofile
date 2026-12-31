<template>
  <!-- A page that needs more than the board has (Replay Search, Randomize Me, a hero's page), as its cards -->
  <component :is="board.draws" v-if="info || !asks" v-bind="{ ...$attrs, ...pageProps }" @pick="$emit('pick', $event)"></component>
  <player-page-top v-else-if="$attrs.toponly">
    <template #heading><page-heading :heading="board.title"></page-heading></template>
  </player-page-top>
  <!-- A hero's page before one is picked -->
  <hero-selection v-else-if="unpicked && $attrs.section !== 'abilities' && $attrs.section !== 'talents'" :heroes="$attrs.heroes" linkbase="/Heroes" subtitle="Open a hero to see abilities, talents and stats."></hero-selection>
  <panel-box v-else-if="unpicked" :title="$attrs.section === 'abilities' ? 'Abilities' : 'Talents'" :divider="false">
    <p class="text-subtext">{{ $t('Pick a hero to show it here.') }}</p>
  </panel-box>
  <div v-else class="w-full max-w-[120rem] mx-auto px-4 md:px-8">
    <error-card v-if="error" :status="error.status" :message="error.message" @retry="error.retry"></error-card>
    <table-skeleton v-else></table-skeleton>
  </div>
</template>

<script>
export default {
  name: 'DashboardToolPage',
  inject: { dashboardPost: 'dashboardPost', dashboardPageDefaults: 'dashboardPageDefaults', boardPick: { from: 'dashboardPick', default: null } },
  emits: ['pick'],
  inheritAttrs: false,
  props: {
    // config/dashboard.php global_pages: draws (the page's component), info (where the rest of its blade's props come from)
    board: { type: Object, required: true },
  },
  data() {
    return {
      info: null,
      error: null,
    };
  },
  computed: {
    // What it asks for; Randomize Me's top is only its heading
    asks() {
      if (this.board.draws === 'randomize-me') {
        return this.$attrs.toponly ? null : {};
      }
      return this.board.hero ? { hero: this.$attrs.inputhero?.name || null } : {};
    },
    unpicked() {
      return !!this.board.hero && !this.$attrs.inputhero;
    },
    pageProps() {
      const { matches, match_history: history, timeframe, advancedfiltering } = this.dashboardPageDefaults;
      if (this.board.draws === 'randomize-me') {
        return { maps: this.info?.maps || [], defaulttimeframe: timeframe[0] };
      }
      if (this.board.hero) {
        return { herodata: this.info };
      }
      const { filters } = this.$attrs;
      const { game_versions: versions, game_types: gameTypes, esports, oldestdate } = this.info;
      return {
        filters: {
          ...filters,
          timeframes: filters.timeframes.filter(item => versions.includes(item.code)),
          game_types_full: filters.game_types_full.filter(item => gameTypes.includes(item.code)),
          esports,
        },
        gametypedefault: gameTypes,
        oldestdate,
        advancedfiltering,
        patreonUser: true,
        playermatchtablestyle: history.style,
        authenticated: history.authenticated,
        analyticsCutover: matches.analyticsCutover,
        replayDownloadBlocked: matches.replayDownloadBlocked,
      };
    },
  },
  watch: {
    asks(now, before) {
      if (JSON.stringify(now) !== JSON.stringify(before)) {
        // A top keeps the last hero's heading until the next one is in
        if (this.unpicked) {
          this.info = null;
        } else if (!this.$attrs.waiting) {
          this.load();
        }
      }
    },
  },
  mounted() {
    if (!this.asks || this.$attrs.waiting) {
      return;
    }
    // A top asks once it's on screen; its cards wait their turn already
    this.watcher = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.watcher.disconnect();
        this.load();
      }
    });
    this.watcher.observe(this.$el.nodeType === 1 ? this.$el : this.$el.parentElement);
  },
  beforeUnmount() {
    this.watcher?.disconnect();
  },
  methods: {
    // Called by hero-selection
    clickedHero(hero) {
      this.boardPick?.({ hero: hero.name });
    },
    async load() {
      const { asks } = this;
      if (this.unpicked) {
        return;
      }
      this.error = null;
      try {
        const info = await this.dashboardPost(this.board.info, asks);
        if (JSON.stringify(asks) === JSON.stringify(this.asks)) {
          this.info = info;
        }
      } catch (error) {
        this.error = this.$loadError(error, () => this.load());
      }
    },
  },
};
</script>
