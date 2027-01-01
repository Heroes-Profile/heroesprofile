import pageBody from './pageBody';

// What a page keeps of its filters: put back to how it starts before another query is read
const FILTER_FIELDS = [
  'timeframetype', 'timeframe', 'region', 'statfilters', 'pickedStats', 'pickedstats', 'herolevel', 'role', 'hero', 'gametype', 'gamemap', 'playerrank', 'herorank', 'rolerank',
  'maprank', 'mirrormatch', 'groupsize', 'ranksource', 'slrank', 'talentbuildtype', 'teamoneparty', 'teamtwoparty', 'minimumgames', 'leaderboardtype', 'season', 'map', 'tierrank',
  'league', 'groupBy', 'sortKey',
];

// A global page that can also be two cards on the dashboard: its heading and filters (toponly), and its panels
// (bodyonly). What the filters are is the query the page has in its URL, so the page reads it itself on both.
// Each page has startFilters() (its defaults, then its URL's) and reload() (as after Filter)
export default {
  mixins: [pageBody],
  inject: {
    // What a page's card changes in its own top: { hero, ally_enemy, query }
    boardPick: { from: 'dashboardPick', default: null },
    boardBusy: { from: 'dashboardBusy', default: null },
  },
  props: {
    toponly: Boolean,
    // Its card is loading, on the top's Filter button
    toploading: Boolean,
    // Goes up each time Filter is pressed on the top
    run: { type: Number, default: 0 },
  },
  emits: ['pick'],
  computed: {
    onBoard() {
      return this.toponly || !!this.boardFetch;
    },
    // Nothing to ask for: the filters alone, or a card whose turn hasn't come
    noLoad() {
      return this.toponly || (this.bodyonly && this.waiting);
    },
    boardState() {
      return this.bodyonly ? JSON.stringify([this.urlparameters, this.run]) : '';
    },
    pageBusy() {
      return !!(this.isLoading || this.isTalentsLoading || this.isBuildsLoading);
    },
  },
  watch: {
    boardState() {
      // Its own change, back from its top
      if (this.sentQuery && this.sentQuery === JSON.stringify(this.urlparameters)) {
        this.sentQuery = null;
        return;
      }
      const fresh = this.$options.data.call(this, this);
      FILTER_FIELDS.filter(key => key in fresh).forEach(key => { this[key] = fresh[key]; });
      this.startFilters();
      this.reload();
    },
    pageBusy: {
      handler(busy) {
        if (this.bodyonly) {
          this.boardBusy?.(busy);
        }
      },
      immediate: true,
    },
  },
  beforeUnmount() {
    if (this.bodyonly) {
      this.boardBusy?.(false);
    }
  },
  methods: {
    // For a page without filters
    startFilters() {},
    reload() {},
    // The page's address after a change. On the board the filters go to its card, or back to its top
    pageUrl(url, state = null) {
      if (!this.onBoard) {
        history.pushState(state, '', url);
        return;
      }
      const [, query] = url.split('?');
      const patch = query === undefined ? {} : { query };
      if (this.toponly) {
        this.$emit('pick', 'selectedHero' in this ? { ...patch, hero: this.selectedHero?.name || null } : patch);
      } else if (this.bodyonly && query !== undefined) {
        this.sentQuery = JSON.stringify(Object.fromEntries(new URLSearchParams(query)));
        this.boardPick?.(patch);
      }
    },
    pageTitle(title) {
      if (!this.onBoard) {
        document.title = title;
      }
    },
    // The filters in the page's address, for links that keep them
    pageSearch() {
      if (!this.onBoard) {
        return window.location.search;
      }
      const query = new URLSearchParams(this.urlparameters || {}).toString();
      return query && `?${query}`;
    },
  },
};
