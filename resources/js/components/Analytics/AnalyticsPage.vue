<template>
  <div>
    <teleport v-if="showDisclaimer" to="body" :disabled="!onBoard">
      <analytics-disclaimer-popup @popupclosed="showDisclaimer = false"></analytics-disclaimer-popup>
    </teleport>
    <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="sample
        ? 'A sample: replay analysis of ' + battletag + '\'s season games as of ' + sample.captured_at + ', compared with a sample of all games.'
        : 'Replay analysis of ' + battletag + '\'s season games (from Oct 2, 2026), compared with a sample of all games.'" :infoText2="'Alpha: this is in very early development. Numbers, views and features will change, and some may be wrong or missing.'" -->
    <!-- The heading with the filters beside it, as on the other filter pages -->
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <page-heading
          :heading="'Analytics'"
          :subheading="subheading"
        ></page-heading>
      </template>
      <!-- Remounted when a tab picks a map, so the filter shows it. One match sets its own hero, map and mode;
           Summary has no data for them to filter -->
      <filters
        v-if="!game && !locked && activeTab !== 'summary'"
        :key="filtersKey"
        :onFilter="filterData"
        :gamemapinput="gamemap.length ? gamemap : null"
        :filters="filters"
        :isLoading="isLoading || toploading"
        :gametypedefault="gametype"
        :includehero="!sample"
        :heroinput="getHeroID()"
        :includegametypefull="!sample"
        :includegamemap="true"
        :hideadvancedfilteringbutton="true"
      >
        <!-- Match: opens the match list under the filters; picking one shows every tab for that match -->
        <div v-if="!sample" class="relative filter-fill max-md:w-full md:w-[12.5rem]">
          <button type="button" class="w-full flex flex-col gap-1.5 p-2 text-sm font-medium text-subtext text-left disabled:cursor-default" :disabled="!pickerGames.length" :aria-expanded="pickerOpen" @click="pickerOpen = !pickerOpen">
            <span>{{ $t('Match') }}</span>
            <span :class="['h-[2.5rem] overflow-hidden rounded bg-surface-3 text-white p-2 flex items-center gap-2 min-w-0 w-full', pickerGames.length ? 'hover:bg-surface-4' : 'opacity-60', { 'ring-1 ring-teal': pickerOpen }]">
              <span class="font-bold px-1 text-nowrap truncate min-w-0">{{ $t('All processed games') }}</span>
              <basil-icon name="arrow" :class="['rotate-90 ml-auto shrink-0 text-xs transition-transform', { '-rotate-90': pickerOpen }]"></basil-icon>
            </span>
          </button>
        </div>
      </filters>
    </player-page-top>

    <div v-if="!toponly || topNotes" :class="['max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6', { 'pb-6': toponly }]">
      <!-- On the dashboard, for anyone without Analytics of their own -->
      <div v-if="toponly && sample" class="bg-surface rounded-panel px-4 md:px-6 py-4 text-sm">
        <p class="text-subtext">
          {{ $t('This is a sample: replay analysis of :name\'s season games.', { name: battletag }) }}
          <a class="link-text" href="/Analytics" data-new-tab>{{ $t('Get Analytics for your own games') }}</a>
        </p>
      </div>

      <!-- The season backfill: a warning of its own, apart from the account notes below -->
      <div v-if="!bodyonly && !sample && backfillNotice" class="bg-surface rounded-panel px-4 md:px-6 py-4 border-l-4 border-yellow flex items-center gap-3 text-sm">
        <basil-icon name="notification" class="text-yellow shrink-0"></basil-icon>
        <p>{{ $t("We're moving Analytics to a new backend. Your most recent games are complete; older games from this season are still being added, so some may be missing or unavailable for now.") }}</p>
      </div>

      <!-- Free trial: days left, and without a subscription, the newest games Analytics covers -->
      <div v-if="!bodyonly && !sample && (trialDaysLeft !== null || (status.limit && !locked))" class="bg-surface rounded-panel px-4 md:px-6 py-4 flex flex-col gap-2 text-sm">
        <p v-if="trialDaysLeft !== null" class="text-subtext">
          {{ $t(':trialstage free trial: :trialdaysleft :days left.', { trialstage: trialStage, trialdaysleft: trialDaysLeft, days: trialDaysLeft === 1 ? $t('day') : $t('days') }) }}
          <template v-if="trialDaysLeft <= 2">
            {{ $t('To keep Analytics after that,') }} <a class="link-text" href="https://www.patreon.com/heroesprofile" target="_blank">{{ $t('subscribe on Patreon') }}</a> {{ $t('and link it to your account.') }}
          </template>
        </p>
        <p v-if="status.limit && !locked" class="text-subtext">
          {{ $t('Without a subscription, Analytics covers your newest :limit games.', { limit: status.limit }) }}
          <template v-if="status.total > status.limit">
            {{ $t('To see the rest,') }} <a class="link-text" href="https://www.patreon.com/heroesprofile" target="_blank">{{ $t('subscribe on Patreon') }}</a>
            {{ $t('or link a paid') }} <a class="link-text" href="/Api">{{ $t('API plan') }}</a>.
          </template>
        </p>
      </div>

      <!-- Trial used up: the ways to keep Analytics; the page below stays greyed out -->
      <panel-box v-if="locked">
        <analytics-subscribe
          :title="$t('Your :stage free trial has ended', { stage: (trialStage || '').toLowerCase() })"
          :text="'Your processed games are kept, so everything below is back as soon as you subscribe on Patreon at any tier and link it to your Heroes Profile account. The next stage of development will come with a new free trial.'"
          :patreon-linked="patreonLinked"
        ></analytics-subscribe>
      </panel-box>

      <!-- No games with analytics yet: what Analytics is -->
      <analytics-summary v-if="status.done === 0 && !sample && !toponly" :path-for="pathFor" @open="activeTab = $event"></analytics-summary>

      <!-- Analytics (greyed out and inert when locked) -->
      <div v-if="status.done > 0 && (!toponly || game || pickerOpen)" :class="['flex flex-col gap-6', { 'opacity-30 pointer-events-none select-none': locked }]" :aria-hidden="locked">
        <!-- One match at a time: your latest processed matches, 10 to a page, opened from the Match filter -->
        <analytics-match-picker
          v-if="!bodyonly && pickerOpen && pickerGames.length && !game"
          :games="pickerGames"
          :selected="game"
          :replay-link="replayLink"
          @select="selectGame"
          @close="pickerOpen = false"
        ></analytics-match-picker>
        <!-- One match: its summary box, as in the match lists, then what it's compared with and where to go next -->
        <div v-if="!bodyonly && game && gameRow" class="flex flex-col gap-2">
          <game-summary-box :data="gameRow"></game-summary-box>
          <div class="flex flex-wrap items-center justify-end gap-2 text-sm">
            <span v-if="gameInfo" class="flex-1 min-w-0 text-subtext">{{ comparedWith }}</span>
            <custom-button v-if="pickerGames.length" :text="'Pick another match'" :alt="'Pick another match'" size="small" :ignoreclick="true" @click="pickerOpen = !pickerOpen"></custom-button>
            <custom-button :href="replayLink(game)" :text="'Watch Replay'" :alt="'Watch this match in the replay viewer'" size="small"></custom-button>
            <custom-button :text="'Back to all matches'" :alt="'Back to all matches'" size="small" :ignoreclick="true" @click="selectGame(null)"></custom-button>
          </div>
        </div>
        <div v-else-if="!bodyonly && game && gameInfo" class="bg-surface rounded-panel px-4 md:px-6 py-4 flex flex-wrap items-center gap-4 text-sm">
          <span class="flex-1 min-w-0">
            {{ $t('One match: :hero on :map', { hero: $heroName(gameInfo.hero), map: $mapName(gameInfo.game_map) }) }} &middot; {{ $t(gameInfo.game_type) }} &middot;
            <span :class="gameInfo.winner ? 'text-lteal' : 'text-red'">{{ gameInfo.winner ? $t('Win') : $t('Loss') }}</span> &middot; {{ formatDate(gameInfo.game_date) }}.
            <span class="text-subtext">{{ comparedWith }}</span>
          </span>
          <custom-button v-if="pickerGames.length" :text="'Pick another match'" :alt="'Pick another match'" size="small" :ignoreclick="true" @click="pickerOpen = !pickerOpen"></custom-button>
          <custom-button :href="replayLink(game)" :text="'Watch Replay'" :alt="'Watch this match in the replay viewer'" size="small"></custom-button>
          <custom-button :text="'Back to all matches'" :alt="'Back to all matches'" size="small" :ignoreclick="true" @click="selectGame(null)"></custom-button>
        </div>
        <!-- Another match, picked under the one shown -->
        <analytics-match-picker
          v-if="!bodyonly && pickerOpen && pickerGames.length && game"
          :games="pickerGames"
          :selected="game"
          :replay-link="replayLink"
          @select="selectGame"
          @close="pickerOpen = false"
        ></analytics-match-picker>

        <template v-if="!toponly">
          <!-- The sections, across the page; on phones two to a row -->
          <tab-button v-if="!section" :tabs="shownTabs.map(t => ({ key: t.key, text: t.label, disabled: nightlyPending && nightlyTabs.includes(t.key), hint: 'Coaching, Sessions, Positioning and Objectives & Bosses include this game a minute or two after the rest of Analytics.' }))" :stretch="true" :overridedefaultside="activeTab" :ignoreclick="true" @tab-click="activeTab = $event"></tab-button>

          <page-heading v-else :heading="tabs.find(tab => tab.key === section)?.label"></page-heading>

          <analytics-summary v-if="activeTab === 'summary'" :path-for="pathFor" @open="activeTab = $event"></analytics-summary>

          <p v-if="section && nightlyPending && nightlyTabs.includes(section)" class="text-subtext">{{ $t('Coaching, Sessions, Positioning and Objectives & Bosses include this game a minute or two after the rest of Analytics.') }}</p>

          <!-- A tab that failed to load: the site's error card, with Try again -->
          <error-card v-if="tabError" :status="tabError.status" :message="tabError.message" @retry="tabError.retry"></error-card>
          <analytics-skeleton v-if="isLoading && activeTab !== 'summary'" :tab="activeTab" :map-picked="!!game || tabMaps.length > 0" :hide-message="!!section"></analytics-skeleton>
          <template v-else-if="tabData">
            <analytics-deaths v-if="activeTab === 'deaths'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes" :game-maps="filters.game_maps" :selected-maps="tabMaps" :tab-map="tabMap" :pickable-maps="sample ? sample.maps : null" @pick-map="pickMap"></analytics-deaths>
            <analytics-positions v-else-if="activeTab === 'map'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes" :game-maps="filters.game_maps" :selected-maps="tabMaps" :tab-map="tabMap" :pickable-maps="sample ? sample.maps : null" @pick-map="pickMap"></analytics-positions>
            <analytics-positioning v-else-if="activeTab === 'positioning'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes"></analytics-positioning>
            <analytics-objectives v-else-if="activeTab === 'objectives'" :game="gameInfo" :data="tabData"></analytics-objectives>
            <analytics-timelines v-else-if="activeTab === 'timelines'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes"></analytics-timelines>
            <analytics-activity v-else-if="activeTab === 'activity'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes" :hero-list="heroList" :filter-params="filterParams" :data-url="dataUrl"></analytics-activity>
            <analytics-sessions v-else-if="activeTab === 'sessions'" :data="tabData" :maps="maps" :heroes="filters.heroes"></analytics-sessions>
            <analytics-coaching v-else-if="activeTab === 'coaching'" :game="gameInfo" :data="tabData" :maps="maps" :heroes="filters.heroes" :filter-params="filterParams" :replay-link="replayLink"></analytics-coaching>
            <analytics-stacks v-else-if="activeTab === 'stacks'" :data="tabData" :maps="maps" :heroes="filters.heroes"></analytics-stacks>
            <analytics-games
              v-else-if="activeTab === 'games'"
              :data="tabData"
              :maps="maps"
              :heroes="filters.heroes"
              :sample="!!sample"
              :sample-match="sampleMatch"
              :replay-link="replayLink"
              @analyze="selectGame"
            ></analytics-games>
          </template>
        </template>
      </div>
    </div>

    <!-- How the open tab's numbers are made -->
    <div v-if="!toponly" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-6 mb-6">
      <analytics-paper
        v-if="status.done > 0 && !isLoading && tabData"
        :key="activeTab"
        :tab="activeTab"
      ></analytics-paper>
    </div>
  </div>
</template>

<script>
import { siteLocale } from '../../utils/translate';
import { ONE_GAME_HIDDEN, TAB_PATHS } from '../../utils/analyticsTabs';
import globalPage from '../../utils/globalPage';
import { ANALYTICS_DISCLAIMER_KEY } from './AnalyticsDisclaimerPopup.vue';

// Tabs built from the coaching tables, which take a game in a minute or two after its analytics
const NIGHTLY_TABS = ['coaching', 'sessions', 'positioning', 'objectives'];

// The dashboard's sections open together: one alpha notice for all of them
let noticeShown = false;

export default {
  name: 'AnalyticsPage',
  // Its two cards on the dashboard: the heading, filters and match (toponly), and the sections (bodyonly). There the
  // section and match are in the query too: ?tab=deaths&game=
  mixins: [globalPage],
  inject: {
    boardPost: { from: 'dashboardPost', default: null },
  },
  props: {
    // On the dashboard, one section alone, whichever the top has open
    section: { type: String, default: null },
    battletag: String,
    initialStatus: Object,
    filters: Object,
    // Full hero rows, for the Ability usage hero picker
    heroList: { type: Array, default: () => [] },
    gametypedefault: Array,
    maps: Object,
    urlparameters: { type: Object, default: () => ({}) },
    // The player's Match History style setting: cards (true) or table
    playermatchtablestyle: { type: [String, Boolean, Number], default: false },
    // The public sample's details (captured_at, maps, replay_id); null on the real page
    sample: { type: Object, default: null },
    // On a free trial: when it ends (ISO), for the days-left notice
    trialEndsAt: { type: String, default: null },
    trialStage: { type: String, default: null },
    // Trial used up and no Patreon: the page greyed out with the ways to keep Analytics, no data loaded
    locked: Boolean,
    patreonLinked: Boolean,
    // Older season games are still being added (config analytics.backfill_notice)
    backfillNotice: Boolean,
    // The section and match from the page's path
    initialTab: { type: String, default: null },
    initialMatch: { type: Number, default: null },
  },
  data() {
    return {
      nightlyTabs: NIGHTLY_TABS,
      // The alpha notice, until it has been acknowledged in this browser
      showDisclaimer: false,
      status: { ...this.initialStatus },
      tabs: [
        { key: 'deaths', label: this.$t('Deaths') },
        { key: 'map', label: this.$t('Map & Positions') },
        { key: 'positioning', label: this.$t('Positioning') },
        { key: 'objectives', label: this.$t('Objectives & Bosses') },
        { key: 'timelines', label: this.$t('Timelines & Objectives') },
        { key: 'activity', label: this.$t('Activity') },
        { key: 'sessions', label: this.$t('Sessions') },
        { key: 'coaching', label: this.$t('Coaching') },
        { key: 'stacks', label: this.$t('Party') },
        { key: 'games', label: this.$t('Match History') },
      ],
      // Your processed matches for the match picker, newest first
      pickerGames: [],
      pickerLoaded: false,
      // The dashboard's top: the match shown, from the match list
      topGame: null,
      // The match list, opened from the Match filter
      pickerOpen: false,
      tabCache: {},
      tabError: null,
      isLoading: false,
      // Counts loadTab calls: a load that isn't the newest leaves the placeholder and error alone
      loadCount: 0,
      // A map picked from a tab's map tiles: that tab only, until you leave it or change the filters
      tabMap: null,
      filtersKey: 0,
      // activeTab, game (one match, every section for it alone), hero, gametype and gamemap
      ...this.openedOn(),
    };
  },
  created() {
    if (!this.sample && !this.noLoad && !(this.onBoard && noticeShown)) {
      try {
        this.showDisclaimer = !localStorage.getItem(ANALYTICS_DISCLAIMER_KEY);
      } catch (e) {
        this.showDisclaimer = true;
      }
      noticeShown = this.onBoard;
    }
  },
  mounted() {
    // Locked: the summary only, and nothing loaded
    if (this.locked) {
      this.activeTab = 'summary';
      return;
    }
    if (!this.onBoard && this.game && (ONE_GAME_HIDDEN.includes(this.activeTab) || this.activeTab === 'games')) {
      this.activeTab = 'deaths';
    }
    if (this.status.done > 0) {
      this.loadTab();
    }
  },
  computed: {
    // The sample match that Analyze can open (older samples have none)
    sampleMatch() {
      return this.sample && (this.sample.match_tabs || []).length ? this.sample.replay_id : null;
    },
    trialDaysLeft() {
      if (!this.trialEndsAt) return null;
      return Math.max(1, Math.ceil((new Date(this.trialEndsAt) - Date.now()) / 86400000));
    },
    // The maps the open tab shows: its own pick, else the Map filter
    tabMaps() {
      return this.tabMap ? [this.tabMap] : this.gamemap;
    },
    // The maps the tab's data is fetched for. Map & Positions fetches every map in the filter and draws its pick from them
    fetchMaps() {
      return this.activeTab === 'map' ? this.gamemap : this.tabMaps;
    },
    filterParams() {
      const params = { game_type: this.gametype, game_map: this.fetchMaps, hero: this.getHeroID() };
      return this.game ? { ...params, game: this.game } : params;
    },
    dataUrl() {
      return this.sample ? '/Analytics/Sample/Data/' : '/Analytics/Data/';
    },
    // Whether the dashboard's top has anything under its filters
    topNotes() {
      return !!(this.sample || this.backfillNotice || this.trialDaysLeft !== null || this.status.limit || this.game || this.pickerOpen);
    },
    tabData() {
      return this.tabCache[this.cacheKey()];
    },
    // One game the coaching tables haven't taken in yet, so their tabs don't have it
    nightlyPending() {
      return !!this.game && (this.gameInfo?.in_nightly === false || this.gameRow?.in_nightly === false);
    },
    comparedWith() {
      const hero = this.$heroName(this.gameInfo.hero);
      return this.$t('Compared with :hero on :map in :mode, and your other :hero matches.', { hero, map: this.$mapName(this.gameInfo.game_map), mode: this.$t(this.gameInfo.game_type) });
    },
    // The game being shown as a match-list row, for its summary box
    gameRow() {
      return this.game ? this.pickerGames.find(g => g.replayID == this.game) || null : null;
    },
    // Says which game when showing one
    subheading() {
      if (this.sample) return this.$t('Alpha · A sample');
      if (!this.game) return this.$t('Alpha · Your season games');
      if (!this.gameInfo) return this.$t('Alpha · One match');
      return this.$t('Alpha · :hero on :map, :date', { hero: this.$heroName(this.gameInfo.hero), map: this.$mapName(this.gameInfo.game_map), date: this.formatDate(this.gameInfo.game_date) });
    },
    // The game being shown, as the server describes it (hero, map, mode, result, date)
    gameInfo() {
      return this.game ? (this.toponly ? this.topGame : this.tabData?.game) || null : null;
    },
    // Sessions and Party need many games, so one game leaves them out
    shownTabs() {
      if (this.game) return this.tabs.filter(t => !ONE_GAME_HIDDEN.includes(t.key) && t.key !== 'games');
      // Older samples were captured before Positioning, so show only the tabs a sample has
      if (this.sample) return this.tabs.filter(t => this.sample.tabs ? this.sample.tabs.includes(t.key) || t.key === 'games' : t.key !== 'positioning');
      return [{ key: 'summary', label: this.$t('Summary') }, ...this.tabs];
    },
    // The filters, written plainly like the other pages' URLs (game_type=sl,qm); game types only when not the
    // player's default. The sample keeps its section in ?tab=
    queryString() {
      const defaultTypes = [...(this.gametypedefault || [])].sort().join(',');
      let queryString = this.sample || this.onBoard ? `&tab=${this.activeTab}` + (this.game ? `&game=${this.game}` : '') : '';
      if (this.gametype.length && [...this.gametype].sort().join(',') !== defaultTypes) {
        queryString += `&game_type=${this.gametype}`;
      }
      if (this.gamemap.length) {
        queryString += `&game_map=${this.gamemap}`;
      } else if (this.sample && (this.sample.maps || []).length) {
        // The sample opens on its own map, so all maps has to be spelled out
        queryString += '&game_map=all';
      }
      if (this.hero) {
        queryString += `&hero=${this.hero}`;
      }
      return queryString ? '?' + queryString.slice(1) : '';
    },
  },
  watch: {
    // Opened on a nightly tab before the game is in it (a link or reload): show Deaths instead
    nightlyPending(pending) {
      if (pending && !this.section && NIGHTLY_TABS.includes(this.activeTab)) {
        this.activeTab = 'deaths';
      }
    },
    activeTab(tab) {
      this.tabMap = null;
      // Each section is its own address, so it can be linked to and comes back on reload
      this.keepUrl();
      this.loadTab();
    },
  },
  methods: {
    // The filters, section and match in its address, or its card's on the dashboard
    openedOn() {
      const given = this.urlparameters || {};
      const list = value => (value && value !== 'all' ? value.split(',') : null);
      return {
        hero: given.hero || null,
        gametype: list(given.game_type) || this.gametypedefault || [],
        // The public sample only has map-level data for its own map(s): open on them, unless the URL says all maps
        gamemap: list(given.game_map) || (given.game_map !== 'all' && this.sample?.maps?.length ? [this.sample.maps[0]] : []),
        ...this.openedSection(given),
      };
    },
    openedSection(given) {
      const known = Object.keys(TAB_PATHS).includes(given.tab) && !(this.sample && given.tab === 'summary');
      const board = this.toponly || this.bodyonly;
      // The sample has only its own match, in ?game=, and keeps its section in ?tab=
      const sampleGame = this.sample && Number(given.game) === this.sample.replay_id && (this.sample.match_tabs || []).length ? this.sample.replay_id : null;
      if (!board) {
        // Else they come from the page's path (/Analytics/Deaths, /Analytics/Match/Single/{id})
        return this.sample ? { activeTab: known ? given.tab : 'deaths', game: sampleGame } : { activeTab: this.initialTab || 'summary', game: this.initialMatch || null };
      }
      const game = this.sample ? sampleGame : Number(given.game) || null;
      const everyMatch = tab => ONE_GAME_HIDDEN.includes(tab) || tab === 'games';
      if (this.section) {
        return { activeTab: this.section, game: everyMatch(this.section) ? null : game };
      }
      // A top whose sections are all open
      if (this.toponly && given.tab === 'all') {
        return { activeTab: 'all', game };
      }
      const tab = known ? given.tab : this.sample ? 'deaths' : 'summary';
      return { activeTab: game && (everyMatch(tab) || tab === 'summary') ? 'deaths' : tab, game };
    },
    startFilters() {
      Object.assign(this, this.openedOn(), { tabMap: null });
    },
    reload() {
      this.loadTab();
    },
    // The section, match and filters in its address; on the dashboard, in its top
    keepUrl(replace = false) {
      if (!this.onBoard) {
        history[replace ? 'replaceState' : 'pushState'](null, null, this.pathFor(this.activeTab) + this.queryString);
        return;
      }
      const sorted = params => JSON.stringify([...new URLSearchParams(params)].sort());
      if (this.toponly || sorted(this.queryString) !== sorted(this.urlparameters || {})) {
        this.pageUrl(this.queryString);
      }
    },
    // The dashboard's cards share their requests
    async ask(url, params) {
      return this.boardPost ? { data: await this.boardPost(url, params) } : this.$axios.post(url, params);
    },
    // A section's address: /Analytics/Deaths, or /Analytics/Match/Single/{id}/Deaths for one match
    pathFor(tab) {
      if (this.onBoard) return undefined;
      if (this.sample) return window.location.pathname;
      if (this.game && tab !== 'games') return '/Analytics/Match/Single/' + this.game + TAB_PATHS[tab];
      return '/Analytics' + TAB_PATHS[tab];
    },
    // Where a match's replay opens; the sample has only its one match
    replayLink(replayId) {
      if (!this.sample) return '/Analytics/Match/Single/' + replayId + '/Replay';
      return replayId === this.sample.replay_id ? '/Analytics/Sample/Match/Single' : null;
    },
    getHeroID() {
      if (this.hero) {
        const match = this.filters.heroes.find(h => h.name === this.hero);
        return match ? match.code : null;
      }
      return null;
    },
    filterData(filteredData) {
      this.gametype = filteredData.multi['Game Type'] ? Array.from(filteredData.multi['Game Type']) : [];
      this.gamemap = filteredData.multi['Map'] ? Array.from(filteredData.multi['Map']) : [];
      const heroId = filteredData.single['Heroes'] ? filteredData.single['Heroes'] : null;
      this.hero = heroId ? this.filters.heroes.find(h => h.code === heroId)?.name : null;
      this.tabMap = null;
      this.applyFilters();
    },
    // A map picked from the tab's tiles (null: back to all maps). The tab shows that map; the filters and
    // the other tabs don't change
    pickMap(name) {
      this.tabMap = name || null;
      // Map & Positions already has every map's positions; it only changes which map it draws
      if (this.activeTab !== 'map') {
        this.loadTab();
      }
    },
    applyFilters() {
      // In the URL, so a filtered view can be linked and survives a reload
      this.keepUrl(true);
      this.loadTab();
    },
    cacheKey() {
      return [this.activeTab, this.status.done, this.gametype.join(','), this.fetchMaps.join(','), this.hero || '', this.activeTab === 'games' ? '' : this.game || ''].join('|');
    },
    // One match, or null for all matches again
    selectGame(replayId) {
      // A section alone: its top shows the match, and the other sections follow
      if (this.section) {
        this.boardPick?.({ query: new URLSearchParams({ ...this.urlparameters, game: replayId }).toString() });
        return;
      }
      this.game = replayId || null;
      this.pickerOpen = false;
      if (this.game && (['games', 'summary'].includes(this.activeTab) || ONE_GAME_HIDDEN.includes(this.activeTab))) {
        this.activeTab = 'deaths';
      }
      this.keepUrl();
      this.loadTab();
      if (!this.onBoard) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }
    },
    // The match picker: your processed matches, newest first. Loaded once, alongside the first tab's data
    async loadGameOptions() {
      if (this.pickerLoaded || this.bodyonly || (this.sample && !(this.toponly && this.game))) return;
      try {
        const games = (await this.ask(this.dataUrl + 'games', {})).data.games || [];
        this.pickerLoaded = true;
        if (this.toponly && this.game) {
          const row = games.find(g => g.replayID == this.game);
          this.topGame = row ? { hero: row.hero.name, game_map: row.game_map.name, game_type: row.game_type.name, game_date: row.game_date, winner: !!row.winner, in_nightly: row.in_nightly } : null;
        }
        // The sample has only its one match to show
        this.pickerGames = this.sample ? [] : games.filter(g => g.processed);
      } catch (e) {
        // The picker just doesn't show; Match History still has every match
      }
    },
    formatDate(date) {
      return new Date(String(date).replace(' ', 'T') + 'Z').toLocaleDateString(siteLocale(), { month: 'short', day: 'numeric' });
    },
    async loadTab() {
      // The dashboard's top has only the match list to load
      if (this.toponly) {
        if (this.activeTab !== 'summary') {
          this.loadGameOptions();
        }
        return;
      }
      const key = this.cacheKey();
      const load = ++this.loadCount;
      this.tabError = null;
      this.isLoading = false;
      if (this.activeTab === 'summary') {
        return;
      }
      if (this.tabCache[key]) {
        // A tab already loaded; the picker still loads if it hasn't yet
        if (!this.pickerLoaded && !this.sample && !this.bodyonly) {
          this.isLoading = true;
          await this.loadGameOptions();
          if (load === this.loadCount) {
            this.isLoading = false;
          }
        }
        return;
      }
      this.isLoading = true;
      try {
        // The tab and the match picker together, so they show at the same time
        const [response] = await Promise.all([this.ask(this.dataUrl + this.activeTab, this.filterParams), this.loadGameOptions()]);
        this.tabCache = { ...this.tabCache, [key]: response.data };
      } catch (e) {
        if (load === this.loadCount) {
          this.tabError = this.$loadError(e, () => this.loadTab());
        }
      } finally {
        if (load === this.loadCount) {
          this.isLoading = false;
        }
      }
    },
  },
};
</script>
