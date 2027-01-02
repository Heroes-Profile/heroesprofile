<template>
  <!-- The boards people have published, a row each. The filters are kept in the URL -->
  <div>
    <page-heading heading="Dashboard Boards" :subheading="$t('Made by players and Heroes Profile. Open one for live statistics')"></page-heading>

    <div class="max-w-[120rem] mx-auto px-4 md:px-8 pb-10 flex flex-col gap-6">
      <div class="flex flex-wrap items-center gap-3">
        <search-input v-model="filters.search" placeholder="Search boards" class="w-full sm:w-[20rem]" @update:model-value="searchSoon"></search-input>
        <div v-for="filter in selects" :key="filter.key" class="w-full sm:w-[13rem]">
          <single-select-filter :text="filter.text" :hidelabel="true" :compact="true" :nosearch="filter.values.length < 8" :placeholder="filter.placeholder" :values="filter.values" :default-value="filters[filter.key]" :disabledeselectfilters="filter.key === 'sort'" @input-changed="pick(filter.key, $event.value)"></single-select-filter>
        </div>
        <custom-button class="sm:ml-auto" color="teal" href="/Dashboard" text="My dashboard"></custom-button>
      </div>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="1" :mobile-override="false"></dynamic-banner-ad>

      <error-card v-if="error" :status="error" @retry="load(result.page)"></error-card>
      <template v-else>
        <p class="text-sm text-subtext" aria-live="polite">{{ loading ? $t('Loading data...') : $t(result.total === 1 ? ':count board' : ':count boards', { count: result.total.toLocaleString() }) }}</p>
        <p v-if="!result.boards.length" class="rounded-panel bg-surface p-10 text-center text-subtext">{{ filtered ? $t('No boards match. Try fewer filters.') : $t('No boards are published yet. Publish yours from Share on your dashboard.') }}</p>
        <ul v-else :class="['flex flex-col gap-3 transition-opacity', { 'opacity-50': loading }]">
          <li v-for="board in result.boards" :key="board.id" class="relative">
            <a :href="`/Dashboard/Boards/${board.id}`" class="relative block bg-surface overflow-hidden link-tile">
              <span :class="['relative flex flex-col gap-2 pl-6 pr-28 py-5', board.snapshot_at ? 'md:pr-6 md:w-[35%] md:min-h-[16rem]' : 'md:max-w-[70%]']">
                <span class="text-xl font-bold"><span class="link-tile-title">{{ board.name }}</span></span>
                <span class="text-subtext break-words line-clamp-2">{{ board.description }}</span>
                <span class="flex flex-wrap gap-1.5">
                  <span v-for="tag in board.tags" :key="tag" class="px-2.5 py-1 rounded-lg bg-surface-1 text-xs font-medium">{{ $t(tag) }}</span>
                </span>
                <span class="text-sm text-subtext">
                  {{ [board.owner && $t('By :name', { name: board.owner }), $t({ workflow: 'Workflow', both: 'Manual and Workflow' }[board.style] || 'Manual'), $formatDate(board.live_at, { dateStyle: 'medium' }), board.snapshot_at && $t('Numbers from :date', { date: $formatDate(board.snapshot_at, { dateStyle: 'medium' }) })].filter(Boolean).join(' · ') }}
                  <template v-if="board.copied_from"> · {{ board.copied_from.owner ? $t('Based on ":board" by :name', { board: board.copied_from.name, name: board.copied_from.owner }) : $t('Based on ":board"', { board: board.copied_from.name }) }}</template>
                </span>
              </span>
            </a>
            <!-- Beside the link, not in it: a click on the cards goes through to it -->
            <dashboard-listed v-if="board.snapshot_at" :id="board.id" :kit="loadKit" class="max-md:hidden absolute inset-y-4 right-28 left-[36%]"></dashboard-listed>
            <dashboard-vote :key="`${run}-${board.votes}`" class="absolute right-4 top-4" size="small" :id="board.id" :votes="board.votes" :voted="board.voted" :own="board.own"></dashboard-vote>
          </li>
        </ul>
        <pagination-bar v-if="result.last > 1" class="self-center" :current="result.page" :last="result.last" @page="load"></pagination-bar>
      </template>
    </div>
  </div>
</template>

<script>
const named = names => names.map(name => ({ code: name, name }));

export default {
  name: 'DashboardBoards',
  props: {
    // { boards, total, page, last }
    found: { type: Object, required: true },
    picked: { type: Object, required: true },
    heroes: { type: Array, default: () => [] },
    maps: { type: Array, default: () => [] },
    // config/dashboard.php's publish tags, in groups
    tags: { type: Array, default: () => [] },
    patreonUser: Boolean,
  },
  data() {
    return {
      result: this.found,
      filters: { ...this.picked },
      loading: false,
      error: null,
      // The newest search; an older one's answer is dropped
      run: 0,
      timer: null,
    };
  },
  computed: {
    selects() {
      return [
        { key: 'tag', text: 'Tag', placeholder: 'Any tag', values: this.tags.flatMap(group => Object.entries(group.tags).map(([code, { name }]) => ({ code, name }))) },
        { key: 'hero', text: 'Hero', placeholder: 'Any hero', values: named(this.heroes) },
        { key: 'map', text: 'Map', placeholder: 'Any map', values: named(this.maps) },
        { key: 'style', text: 'Style', placeholder: 'Any style', values: [{ code: 'manual', name: 'Manual' }, { code: 'workflow', name: 'Workflow' }] },
        { key: 'sort', text: 'Sort by', placeholder: 'Newest', values: [{ code: 'newest', name: 'Newest' }, { code: 'trending', name: 'Trending' }, { code: 'top', name: 'Most upvoted' }, { code: 'name', name: 'Name' }] },
      ];
    },
    filtered() {
      return ['search', 'tag', 'hero', 'map', 'style'].some(key => this.filters[key]);
    },
  },
  created() {
    this.kit = null;
  },
  beforeUnmount() {
    clearTimeout(this.timer);
  },
  methods: {
    // What every board's cards need, asked for by the first row on screen
    loadKit() {
      this.kit ??= this.$axios.get('/api/v2/dashboard/published/kit').then(({ data }) => data).catch(error => {
        this.kit = null;
        throw error;
      });
      return this.kit;
    },
    pick(key, value) {
      this.filters[key] = value || '';
      this.load(1);
    },
    searchSoon() {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => this.load(1), 300);
    },
    async load(page) {
      clearTimeout(this.timer);
      const run = ++this.run;
      const params = Object.fromEntries(Object.entries({ ...this.filters, search: this.filters.search.trim(), sort: this.filters.sort === 'newest' ? '' : this.filters.sort, page: page > 1 ? page : '' }).filter(([, value]) => value));
      const query = new URLSearchParams(params).toString();
      history.replaceState(null, '', window.location.pathname + (query ? `?${query}` : ''));
      this.loading = true;
      this.error = null;
      try {
        const { data } = await this.$axios.get('/api/v2/dashboard/published', { params });
        if (run === this.run) {
          this.result = data;
        }
      } catch (error) {
        if (run === this.run) {
          this.error = error.response?.status || 500;
        }
      } finally {
        if (run === this.run) {
          this.loading = false;
        }
      }
    },
  },
};
</script>
