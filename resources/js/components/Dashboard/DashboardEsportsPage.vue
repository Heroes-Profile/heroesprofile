<template>
  <!-- An esports page as the dashboard's cards: its heading and filters (toponly), or the rest of it (bodyonly) -->
  <component :is="board.draws" v-if="ready" :key="identity" v-bind="pageProps" @pick="$emit('pick', $event)">
    <template v-if="picksTeam" #aboveHeading><dashboard-team-picker :season="season" :team="given.team" @pick="$emit('pick', $event)"></dashboard-team-picker></template>
  </component>
  <player-page-top v-else-if="$attrs.toponly">
    <template #heading>
      <page-heading :heading="board.title">
        <template v-if="picksTeam" #aboveHeading><dashboard-team-picker :season="season" @pick="$emit('pick', $event)"></dashboard-team-picker></template>
      </page-heading>
    </template>
  </player-page-top>
  <div v-else class="w-full max-w-[120rem] mx-auto px-4 md:px-8 mt-6">
    <!-- One team, division, player or series, before one is picked -->
    <panel-box v-if="!picked" :title="board.title" :divider="false">
      <p class="text-subtext">{{ $t(board.empty) }}</p>
    </panel-box>
    <error-card v-else-if="error" :status="error.status" :message="error.message" @retry="error.retry"></error-card>
    <table-skeleton v-else></table-skeleton>
  </div>
  <!-- As under each league's own page -->
  <div v-if="board.contact && $attrs.bodyonly && !$attrs.section" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 mt-12">
    <a href="/Contact" class="bg-surface rounded-panel p-6 flex flex-wrap items-center justify-between gap-4 link-tile">
      <h2 class="text-xl font-bold">{{ $t("Stats or data you want to see that's missing?") }}</h2>
      <span class="inline-flex items-center whitespace-nowrap"><span class="link-tile-title">{{ $t('Contact us') }}</span><basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
    </a>
  </div>
</template>

<script>
export default {
  name: 'DashboardEsportsPage',
  inject: ['dashboardPost'],
  inheritAttrs: false,
  props: {
    // config/dashboard.php global_pages: draws (the page's component), season (its list of seasons), sections, address (what
    // its address names, in its query here), empty (shown until that's picked), contact (the page's Contact Us link)
    board: { type: Object, required: true },
  },
  emits: ['pick'],
  data() {
    return {
      // The rest of what the page's blade gives it, from /Esports/Board
      info: null,
      error: null,
      // A top loads once it's on screen; its cards wait their turn already
      seen: !this.$attrs.toponly,
    };
  },
  computed: {
    given() {
      const { urlparameters = {} } = this.$attrs;
      const named = Object.fromEntries((this.board.address || []).map(key => [key, urlparameters[key]]).filter(([, value]) => value));
      return { ...named, ...(named.series && this.board.draws !== 'other-series' ? { esport: 'Other' } : {}) };
    },
    picked() {
      return (this.board.address || []).every(key => key === 'series' && this.board.address.includes('esport') ? true : this.given[key]);
    },
    // An NGS team's top has every team of the season to pick from; the other leagues' come from a clicked link
    picksTeam() {
      return !!this.$attrs.toponly && this.seen && this.board.draws === 'esports-single-team' && ['NGS', undefined].includes(this.given.esport);
    },
    season() {
      return this.$attrs.urlparameters?.season || this.$attrs.filters?.ngs_seasons?.[0]?.code;
    },
    // What it's about: another team starts the page again
    identity() {
      return Object.values(this.given).join('|');
    },
    // What it asks for: a series page's lists, or an Other team's logo. CCL's organizations are only for its filter
    asks() {
      const { draws } = this.board;
      if (draws === 'ccl-main') {
        return this.$attrs.toponly ? { page: 'ccl' } : null;
      }
      if (draws === 'other-main') {
        return { page: 'other' };
      }
      return this.picked && this.given.series ? { page: draws === 'other-series' ? 'series' : 'series_image', series: this.given.series } : null;
    },
    ready() {
      return this.picked && (this.seen || !this.board.address) && (!this.asks || !!this.info || this.board.draws === 'ccl-main');
    },
    pageProps() {
      const { filters, heroes, urlparameters, toponly, toploading, bodyonly, waiting, run, section, teamcard } = this.$attrs;
      const { season, sections, address } = this.board;
      return {
        urlparameters, toponly, toploading, bodyonly, waiting, run,
        ...(sections || season || this.board.draws === 'other-main' ? { filters, heroes } : {}),
        ...(sections ? { talentimages: {}, section } : {}),
        ...(teamcard ? { teamcard } : {}),
        ...(season ? { defaultseason: filters[season]?.[0]?.code } : {}),
        ...(address && !sections ? { filters, patreonUser: true, season: urlparameters.season, division: urlparameters.division, team: urlparameters.team, tournament: urlparameters.tournament, ...this.given } : {}),
        ...(this.info || {}),
        ...(this.board.draws === 'ccl-main' ? { organizations: this.info?.organizations || [] } : {}),
      };
    },
  },
  watch: {
    asks(now, before) {
      if (JSON.stringify(now) !== JSON.stringify(before)) {
        this.info = null;
        this.load();
      }
    },
  },
  mounted() {
    if (this.seen) {
      this.load();
      return;
    }
    this.watcher = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.watcher.disconnect();
        this.seen = true;
        this.load();
      }
    });
    this.watcher.observe(this.$el.nodeType === 1 ? this.$el : this.$el.parentElement);
  },
  beforeUnmount() {
    this.watcher?.disconnect();
  },
  methods: {
    async load() {
      const { asks } = this;
      if (!asks || !this.seen || this.$attrs.waiting) {
        return;
      }
      this.error = null;
      try {
        const info = await this.dashboardPost('/Esports/Board', asks);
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
