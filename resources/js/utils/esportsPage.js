import globalPage from './globalPage';
import { SECTIONS } from './esportsSections';

// A league's page that can also be cards on the dashboard: its heading and filters, and its sections, as its tabs or one
// card each. There the open section and the filters are in its query: ?tab=teams&season=9; tab=all is every section at once
export default {
  mixins: [globalPage],
  props: {
    // On the dashboard, one section alone
    section: { type: String, default: null },
  },
  computed: {
    sectionTitle() {
      return SECTIONS[this.section]?.title;
    },
    startSeason() {
      return this.defaultseason ?? null;
    },
  },
  methods: {
    // Opened on ?tab=, or what its card's query says
    openStart(tabs) {
      if (!this.onBoard) {
        if (tabs.includes(this.urlparameters?.tab)) {
          this.setButtonActive(this.urlparameters.tab);
        }
        return;
      }
      this.boardTabs = tabs;
      this.startFilters();
      if (!this.noLoad) {
        this.reload();
      } else if (!this.activeButton) {
        this.isLoading = false;
      }
    },
    startFilters() {
      const given = this.urlparameters || {};
      const pick = (list, value) => (value ? (list || []).find(item => String(item.code) === value)?.code ?? value : null);
      const tabs = this.toponly ? [...this.boardTabs, 'all'] : this.boardTabs;
      this.activeButton = this.section || (tabs.includes(given.tab) ? given.tab : null);
      this.season = given.season ? pick(this.seasons, isNaN(given.season) ? given.season : this.seasons ? given.season : Number(given.season)) : this.startSeason;
      this.selectedHero = this.heroes?.find(hero => hero.name === given.hero) || null;
      if ('division' in this) {
        this.division = given.division || null;
      }
      if ('organization' in this) {
        this.organization = given.team || null;
      }
      if ('region' in this) {
        this.region = pick(this.regions, given.region);
        this.tournament = given.tournament || null;
      }
    },
    // After its card's filters change. A player search waits for one to be typed
    reload() {
      if (this.activeButton && !['playerSearch', 'players'].includes(this.activeButton)) {
        this.filter();
      }
    },
    // The open section, in the page's address or its card's query
    keepTab(tab) {
      if (this.onBoard) {
        this.keepQuery();
        return;
      }
      const url = new URL(window.location.href);
      url.searchParams.set('tab', tab);
      history.replaceState(history.state, '', url);
    },
    keepQuery() {
      const values = {
        // Which series it's about
        series: this.urlparameters?.series,
        tab: this.section ? this.urlparameters?.tab : this.activeButton,
        season: this.season !== this.startSeason ? this.season : null,
        division: this.division,
        team: this.organization,
        region: this.region,
        tournament: this.tournament,
        hero: this.selectedHero?.name,
      };
      const query = new URLSearchParams(Object.entries(values).filter(([, value]) => value !== undefined && value !== null && value !== '')).toString();
      if (this.toponly) {
        this.$emit('pick', { query });
      } else if (JSON.stringify(Object.fromEntries(new URLSearchParams(query))) !== JSON.stringify(this.urlparameters || {})) {
        this.pageUrl(`?${query}`);
      }
    },
    // A player from a search: on the dashboard, its copy of the page or a new tab
    openPage(path) {
      if (this.onBoard) {
        this.boardOpen(path);
      } else {
        window.location.href = path;
      }
    },
    // The top's Filter button goes to its cards; true when that's all there is to do
    sentToCard() {
      if (this.toponly) {
        this.keepQuery();
      }
      return this.toponly;
    },
  },
};
