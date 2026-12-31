<template>
  <!-- A player's end of match awards under the page's filters, most earned first -->
  <panel-box :inner="true" :title="$t('Awards')" :link-text="'All Awards'" :link-href="awardsUrl" :skeleton="loading">
    <template v-if="loading || earned.length">
      <!-- Beside the stats card (xl) the tiles add no height: only the rows that fit the space left are shown -->
      <div ref="space" class="flex-1 relative xl:min-h-[3.5rem]">
        <!-- Rows share the space, so the tiles grow to fill it -->
        <div class="grid grid-cols-2 md:grid-cols-3 auto-rows-fr gap-3 xl:absolute xl:inset-0">
          <template v-if="loading">
            <skeleton-box v-for="index in fit(limit)" :key="index" class="h-14 rounded-lg"></skeleton-box>
          </template>
          <!-- Compact: the game count sits beside the rate -->
          <div v-else v-for="award in shown" :key="award.award_id" class="flex items-center gap-3 bg-surface-2 rounded px-3 py-2 min-w-0" :title="award.description">
            <img :src="`/images/awards/${award.icon}_blue.png`" :alt="$t(award.title)" class="w-9 h-9 shrink-0" />
            <div class="flex flex-col min-w-0">
              <span class="text-sm text-subtext truncate leading-tight">{{ $t(award.title) }}</span>
              <span class="flex items-baseline gap-2 whitespace-nowrap">
                <span class="text-lg font-semibold text-header leading-tight">{{ award.rate.toFixed(2) }}%</span>
                <span class="text-xs text-subtext truncate">{{ $t(':count games', { count: award.count.toLocaleString('en-US') }) }}</span>
              </span>
            </div>
          </div>
        </div>
      </div>
      <!-- The "Awards across" line's height, so the card is as tall as when it loads -->
      <skeleton-box v-if="loading" class="h-[1rem] w-40"></skeleton-box>
      <p v-else class="text-xs text-subtext">{{ $t('Awards across :games games', { games: total.toLocaleString('en-US') }) }}</p>
    </template>
    <p v-else-if="failed" class="text-subtext">{{ $t('Error: Reload page/filter') }}</p>
    <p v-else class="text-subtext">{{ $t('No awards for these filters.') }}</p>
  </panel-box>
</template>

<script>
import { layoutMedia } from '../../utils/layoutWidth';
export default {
  name: 'PlayerAwardsPanel',
  props: {
    battletag: String,
    blizzid: [String, Number],
    region: [String, Number],
    // The page's filters as the awards API takes them: game_type, hero (an id), season, game_map, start_date, end_date
    params: Object,
    // Carried onto the All Awards link, e.g. { hero: 'Alexstrasza' }
    linkQuery: Object,
    // How many awards to show
    limit: { type: Number, default: 9 },
    // A page's loading layout: the grey tiles only, nothing fetched
    placeholder: { type: Boolean, default: false },
  },
  data() {
    return {
      loading: true,
      awards: [],
      total: 0,
      // The load failed: says so instead of "No awards"
      failed: false,
      // How many tiles fit beside the stats card; null when the card isn't beside it
      fitCount: null,
    };
  },
  computed: {
    // The Awards page, with linkQuery as its query string (templates can't reach URLSearchParams)
    awardsUrl() {
      const query = this.linkQuery ? '?' + new URLSearchParams(this.linkQuery).toString() : '';
      return `/Player/${this.battletag}/${this.blizzid}/${this.region}/Awards${query}`;
    },
    earned() {
      return this.awards.filter(award => award.count > 0).slice(0, this.limit);
    },
    shown() {
      return this.earned.slice(0, this.fit(this.limit));
    },
    // A new filters object is passed on every render; only refetch when the values change
    paramsKey() {
      return JSON.stringify(this.params);
    },
  },
  watch: {
    paramsKey() {
      this.getData();
    },
  },
  mounted() {
    if (!this.placeholder) {
      this.getData();
    }
    this.wide = layoutMedia('(min-width: 1280px)');
    this.wide.addEventListener('change', this.measure);
    this.resizeObserver = new ResizeObserver(() => this.measure());
    this.observeSpace();
  },
  updated() {
    this.observeSpace();
  },
  beforeUnmount() {
    this.cancelTokenSource?.cancel('Request canceled');
    this.wide.removeEventListener('change', this.measure);
    this.resizeObserver.disconnect();
  },
  methods: {
    fit(count) {
      return this.fitCount === null ? count : Math.min(count, this.fitCount);
    },
    // The tile space is re-created when the card goes from no awards back to some
    observeSpace() {
      const space = this.$refs.space || null;
      if (space === this.observedSpace) return;
      if (this.observedSpace) this.resizeObserver.unobserve(this.observedSpace);
      if (space) this.resizeObserver.observe(space);
      this.observedSpace = space;
      this.measure();
    },
    // Whole rows of 3.5rem tiles with 0.75rem gaps, at least one
    measure() {
      const space = this.$refs.space;
      if (!space || !this.wide.matches) {
        this.fitCount = null;
        return;
      }
      const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
      const rows = Math.max(1, Math.floor((space.clientHeight + 0.75 * rem) / (4.25 * rem)));
      this.fitCount = rows * 3;
    },
    async getData() {
      this.loading = true;
      this.failed = false;
      this.cancelTokenSource?.cancel('Request canceled');
      this.cancelTokenSource = this.$axios.CancelToken.source();
      try {
        const response = await this.$globalAsyncPost('/api/v2/player/awards', {
          battletag: this.battletag,
          blizz_id: this.blizzid,
          region: this.region,
          ...this.params,
        }, { cancelToken: this.cancelTokenSource.token });
        this.awards = response.data.awards || [];
        this.total = response.data.total_games || 0;
        this.loading = false;
      } catch (error) {
        if (!this.$axios.isCancel(error)) {
          this.awards = [];
          this.failed = true;
          this.loading = false;
        }
      }
    },
  },
};
</script>
