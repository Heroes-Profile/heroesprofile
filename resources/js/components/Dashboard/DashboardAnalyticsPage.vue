<template>
  <!-- The Analytics page as the dashboard's cards: the viewer's own games, or the public sample for anyone without Analytics -->
  <analytics-page v-if="info" v-bind="{ ...$attrs, ...pageProps }"></analytics-page>
  <player-page-top v-else-if="$attrs.toponly">
    <template #heading><page-heading heading="Analytics"></page-heading></template>
  </player-page-top>
  <error-card v-else-if="error" :status="error.status" :message="error.message" @retry="error.retry"></error-card>
  <p v-else-if="denied" class="text-subtext">
    {{ $t('Analytics needs Patreon, a paid API plan or a trial.') }} <a href="/Analytics" class="link" data-new-tab>{{ $t('See Analytics') }}</a>
  </p>
  <analytics-skeleton v-else :tab="skeletonTab" :hide-message="true"></analytics-skeleton>
</template>

<script>
export default {
  name: 'DashboardAnalyticsPage',
  inject: ['dashboardHideAnalytics', 'dashboardPost', 'dashboardAnalytics'],
  inheritAttrs: false,
  data() {
    return {
      // Whose Analytics it is, from /Analytics/Board
      info: null,
      error: null,
      denied: false,
    };
  },
  computed: {
    pageProps() {
      const { sample } = this.info;
      const { filters } = this.$attrs;
      return {
        ...this.info,
        maps: this.dashboardAnalytics.maps,
        heroList: this.dashboardAnalytics.heroList,
        // The sample starts on every game type, and has only its own maps
        ...(sample ? { gametypedefault: [], filters: { ...filters, game_maps: filters.game_maps.filter(map => sample.maps.includes(map.code)) } } : {}),
      };
    },
    skeletonTab() {
      const tab = this.$attrs.section || this.$attrs.urlparameters?.tab;
      return tab && tab !== 'summary' ? tab : 'deaths';
    },
  },
  mounted() {
    if (this.$attrs.waiting) {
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
    async load() {
      this.error = null;
      try {
        // Someone else's shared board: not the viewer's own games in it
        this.info = await this.dashboardPost('/Analytics/Board', { sample: !!this.dashboardHideAnalytics });
      } catch (error) {
        if (error?.response?.status === 404) {
          this.denied = true;
        } else {
          this.error = this.$loadError(error, () => this.load());
        }
      }
    },
  },
};
</script>
