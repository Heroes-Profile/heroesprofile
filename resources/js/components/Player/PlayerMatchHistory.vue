<template>
  <div>
    <player-page-top>
      <template #heading>
      <page-heading  :heading="'Match History'" :battletag="battletag" :region="region" :blizzid="blizzid" :regionstring="regionsmap[region]" :isPatreon="isPatreon" :isOwner="isOwner"></page-heading>
      </template>
      <div class="w-full">
      <filters
        :onFilter="filterData"
        :onFfSearching="setFfSearching"
        :filters="filters"
        :isLoading="isLoading"
        :gametypedefault="gametype"
        :minimumgamesdefault="'0'"
        :includehero="true"
        :includerole="true"
        :multiheroandrole="true"
        :heroinput="getHeroID()"
        :roleinput="role"
        :includegametypefull="showcustomgames ? false : true"
        :includegametypefullcustom="showcustomgames"
        :includemultiseason="true"
        :defaultseasons="season"
        :includegamedaterange="true"
        :includegamemap="true"
        :gamemapinput="gamemap"
        :includegroupsize="true"
        :groupsizeadvanced="true"
        :groupSizeDefaultValue="stack_size || 'All'"
        :includeresult="true"
        :resultinput="result"
        :matchhistorybattletagsearch="true"
        :ffbattletaginput="ffBattletag"
        :ffblizzidinput="ffBlizzid"
        :ffregioninput="region"
        :ffprofileblizzid="blizzid"
        >
      </filters>
      </div>
    </player-page-top>
    <div v-if="data">
      <!-- `compact` means the game rows, labelled Expanded -->
      <div class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-wrap justify-end items-center gap-4">
        <tab-button :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="compact ? 'right' : 'left'"></tab-button>
        <pagination-bar :current="data.current_page" :last="data.last_page" @page="getData"></pagination-bar>
      </div>
      <div v-if="compact">
        <div class="max-w-[120rem] mx-auto px-4 md:px-8 py-4">
          <panel-box>
            <div>
              <game-summary-header></game-summary-header>
              <game-summary-box v-for="(item, index) in data.data" :key="item.replayID" :data="item" :replay-viewer-allowed="authenticated" :analyze-allowed="ownProfile" :analytics-cutover="analyticsCutover" :replay-download-blocked="replayDownloadBlocked"></game-summary-box>
            </div>
          </panel-box>
        </div>
      </div>
      <div v-else class="max-w-[120rem] mx-auto px-4 md:px-8 py-4">
        <panel-box>
          <!-- Wide rows scroll sideways on narrow screens -->
          <div class="overflow-x-auto">
            <div class="md:min-w-max w-full">
              <game-summary-header :compact="true" :sort-key="sortKey" :sort-dir="sortDir" @sort="sortTable"></game-summary-header>
              <game-summary-box v-for="item in sortedData" :key="item.replayID" :compact="true" :data="item" :replay-viewer-allowed="authenticated" :analyze-allowed="ownProfile" :analytics-cutover="analyticsCutover" :replay-download-blocked="replayDownloadBlocked"></game-summary-box>
            </div>
          </div>
        </panel-box>
      </div>
      <div class="max-w-[120rem] mx-auto px-4 md:px-8 pb-4 flex justify-end">
        <pagination-bar :current="data.current_page" :last="data.last_page" @page="getData"></pagination-bar>
      </div>
    </div>
    <!-- The load failed: the error page's card in place of the data -->
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <!-- Grey blocks while it loads, in the loaded table's rows so the panel doesn't jump when the data arrives -->
    <div v-else-if="isLoading || asyncLoading">
      <div class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-wrap justify-end items-center gap-4">
        <!-- The Compact / Expanded toggle and the page numbers -->
        <skeleton-box class="w-[11.125rem] h-[2.375rem] md:w-[13.25rem] md:h-[2.75rem] rounded"></skeleton-box>
        <skeleton-box class="w-[7rem] h-[2.375rem] md:w-[17.75rem] md:h-[2.75rem] rounded"></skeleton-box>
      </div>
      <div class="max-w-[120rem] mx-auto px-4 md:px-8 py-4">
        <!-- The message sits on a tab of the panel, as on the profile -->
        <panel-box class="relative md:!rounded-tl-none">
          <loading-component :compact="true" :tab="true" :textoverride="true">{{ asyncLoading ? $t('This is taking longer than expected. A background task is computing your results. Please be patient.') : $t('Loading data...') }}</loading-component>
          <div v-if="compact">
            <game-summary-header></game-summary-header>
            <game-summary-skeleton v-for="index in 8" :key="index"></game-summary-skeleton>
          </div>
          <div v-else class="overflow-x-auto">
            <div class="md:min-w-max w-full">
              <game-summary-header :compact="true"></game-summary-header>
              <game-summary-skeleton v-for="row in 12" :key="row" :compact="true"></game-summary-skeleton>
            </div>
          </div>
        </panel-box>
      </div>
    </div>
  </div>
</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import moment from 'moment-timezone';
import Cookies from 'js-cookie';

export default {
  name: 'PlayerMatchHistory',
  components: {
  },
  props: {
    filters: Object,
    playerloadsetting: {
      type: [String, Boolean]
    },
    battletag: String,
    blizzid: String, 
    region: String,
    regionsmap: Object,
    isPatreon: Boolean,
    patreonUser: Boolean,
    gametypedefault: Array,
    showcustomgames: Boolean,
    playermatchtablestyle: {
      type: [String, Boolean]
    },
    authenticated: Boolean,
    analyticsCutover: String,
    // Logged in as this player: their games get the Analyze button
    ownProfile: Boolean,
    replayDownloadBlocked: Boolean,
    urlparameters: {
      type: Object,
      default: () => ({}),
    },
  },
  data(){
    return {
      loadError: null,
      compact: this.playermatchtablestyle == 1,
      cancelTokenSource: null,
      userTimezone: moment.tz.guess(),
      isLoading: false,
      asyncLoading: false,
      data: null,
      role: null,
      hero: null,
      gamemap: null,
      season: null,
      startdate: null,
      enddate: null,
      stack_size: null,
      result: null,
      sortKey: '',
      sortDir: 'desc',
      gametype: null,
      ffBattletag: null,
      ffBlizzid: null,
      ffRegion: null,
    }
  },
  created(){
    // The filters in the URL, as filterData writes them. Older links name the maps ?game_map=
    const url = this.urlparameters;
    const gameTypes = [...this.filters.game_types_full, ...(this.filters.game_types_full_add_custom || [])].map(type => type.code);
    this.gametype = this.$urlList(url, 'game_type', gameTypes) || this.gametypedefault;
    this.hero = this.$urlList(url, 'hero', this.filters.heroes.map(hero => hero.name));
    this.role = this.$urlList(url, 'role', this.filters.role.map(role => role.code));
    const maps = this.filters.game_maps.map(map => map.code);
    this.gamemap = this.$urlList(url, 'map', maps) || this.$urlList(url, 'game_map', maps);
    this.season = this.$urlList(url, 'season', this.filters.seasons.map(season => season.code))?.map(Number) ?? null;
    this.stack_size = this.$urlList(url, 'group_size', this.filters.group_size.map(size => size.code).filter(code => code !== 'All'))?.[0] ?? null;
    this.result = this.$urlList(url, 'result', this.filters.match_result.map(result => result.code))?.[0] ?? null;
    if (this.$urlValue(url, 'ff_battletag')) {
      this.ffBattletag = this.$urlValue(url, 'ff_battletag');
      this.ffBlizzid = this.$urlValue(url, 'ff_blizzid');
      this.ffRegion = this.$urlValue(url, 'ff_region');
    }
  },
  mounted() {
    if(this.playerloadsetting == null || this.playerloadsetting == true || this.playerloadsetting == "true"){
      this.getData(1);
    }
  },
  computed: {
    sortedData() {
      if (!this.sortKey) return this.data.data;
      // Map, hero and game type sort by the name the column shows, not the object or id behind it
      const value = (row) => ({
        game_map: row.game_map?.name,
        hero_id: row.hero?.name,
        game_type_id: row.game_type?.name,
      }[this.sortKey] ?? row[this.sortKey]);
      const direction = this.sortDir === 'asc' ? 1 : -1;
      return this.data.data.slice().sort((a, b) => {
        const valA = value(a);
        const valB = value(b);
        const order = typeof valA === 'string' ? valA.localeCompare(valB) : valA - valB;
        return order * direction;
      });
    },
    isOwner(){
      if(this.battletag == "Zemill" && this.blizzid == 67280 && this.region == 1){
        return true;
      }
      return false;
    },
  },
  watch: {
  },
  methods: {
    // Like the Talent Builder's layout toggle: a cookie for everyone, and the account setting when logged in
    setStyle(side) {
      this.compact = side === 'right';
      Cookies.set('playerhistorytable', this.compact ? '1' : '0', { expires: 365, path: '/' });
      if (this.authenticated) {
        this.$axios.post('/api/v1/profile/save/settings', { playerhistorytable: this.compact }).catch(() => {});
      }
    },
    async getData(page){      
      this.loadError = null;
     // A request still loading is cancelled below, so a newer page or filter replaces it
      if (page < 1 || (this.data && page > this.data.last_page)) {
        return;
      }
    
      this.data = null;
      this.isLoading = true;

      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;
      try{
        const response = await this.$globalAsyncPost("/api/v2/player/match/history", {
          battletag: this.battletag,
          blizz_id: this.blizzid,
          region: this.region,
          game_type: this.gametype,
          role: this.role,
          hero: this.getHeroID(),
          game_map: this.gamemap,
          pagination_page: page,
          season: this.season,
          start_date: this.startdate,
          end_date: this.enddate,
          stack_size: this.stack_size,
          result: this.result,
          ff_blizzid: this.ffBlizzid,
          ff_region: this.ffRegion,
        }, 
        {
          cancelToken: this.cancelTokenSource.token,
          onLoadStatus: (status, meta) => {
            if (meta.phase === 'polling') {
              this.asyncLoading = true;
            }
          },
        });
        // Rows show once their teams are in
        await this.$loadMatchDetails(response.data.data, this.blizzid, this.region);
        this.data = response.data;
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData(page));
      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
          this.asyncLoading = false;
        }
      }
    },
    getHeroID() {
      // The heroes picked, by ID
      const ids = (this.hero || []).map(name => this.filters.heroes.find(h => h.name === name)?.code).filter(id => id != null);
      return ids.length ? ids : null;
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    filterData(filteredData){
      this.role = filteredData.multi.Role?.length ? Array.from(filteredData.multi.Role) : null;
      const heroes = filteredData.multi.Heroes ? Array.from(filteredData.multi.Heroes).map(id => this.filters.heroes.find(h => h.code === id)?.name).filter(Boolean) : [];
      this.hero = heroes.length ? heroes : null;
      this.season = filteredData.multi.Season ? Array.from(filteredData.multi.Season) : null;
      this.startdate = filteredData.single["From Date"] || null;
      this.enddate = filteredData.single["To Date"] || null;
      // Group Size only comes through once it's changed; until then the one from the URL stands
      this.stack_size = filteredData.single["Group Size"] !== undefined ? (filteredData.single["Group Size"] && filteredData.single["Group Size"] !== 'All' ? filteredData.single["Group Size"] : null) : this.stack_size;
      this.result = filteredData.single.Result !== undefined ? (filteredData.single.Result || null) : this.result;
      this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : this.gametype;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
      this.ffBattletag = filteredData.ffBattletag || null;
      this.ffBlizzid = filteredData.ffBlizzid || null;
      this.ffRegion = filteredData.ffRegion || null;
      this.$setFilterUrl({
        game_type: this.gametype, hero: this.hero, role: this.role, map: this.gamemap, season: this.season, group_size: this.stack_size, result: this.result,
        ff_battletag: this.ffBattletag, ff_blizzid: this.ffBattletag ? this.ffBlizzid : null, ff_region: this.ffBattletag ? this.ffRegion : null,
      });

      this.data = null;
      this.getData(1);
    },
    setFfSearching(val) {
      this.isLoading = val;
      if (val) this.data = null;
    },
    sortTable(key) {
      if (key === this.sortKey) {
        this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
      } else {
        this.sortDir = 'desc';
      }
      this.sortKey = key;
    },
  }
}
</script>