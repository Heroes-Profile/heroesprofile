<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Hero Maps" />

    <div v-if="!selectedHero">
      <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
      <page-heading v-if="!bodyonly" scope="Global" :heading="'Hero Map Win Rates'" :subheading="'Win rates by map'"></page-heading>
      <div class="flex flex-col gap-6">
        <hero-selection v-if="!toponly" :heroes="heroes" @search="heroSearchQuery = $event" @role="heroRole = $event"></hero-selection>

        <!-- Every hero's win rate on each map, narrowed by the picker's search and role, as Talents' builds table -->
        <div v-if="!toponly" class="max-w-[120rem] w-full mx-auto px-4 md:px-8">
          <panel-box title="All heroes by map" :subtitle="defaulttimeframe && defaulttimeframe.length ? $t('Win rate on each map · Patch :patch. Click a column to sort.', { patch: defaulttimeframe[0] }) : 'Win rate on each map. Click a column to sort.'">
            <div v-if="!allData" class="flex flex-col gap-4">
              <loading-component v-if="!allLoadError" :compact="true" :textoverride="true">{{ $t('Loading map stats...') }}</loading-component>
              <error-card v-else :status="allLoadError.status" :message="allLoadError.message" @retry="allLoadError.retry"></error-card>
              <table-skeleton v-if="!allLoadError" :bare="true" :rows="15" :columns="['hero', 'stat', 'stat', 'stat', 'stat', 'stat', 'stat', 'stat', 'stat']"></table-skeleton>
            </div>
            <div v-else class="flex flex-col gap-3">
            <!-- The most played maps to start; the rest can be turned on. Then Sort by and the legend: coloured as the Party matchups, grey under lowSampleGames games -->
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3 text-subtext">
              <span class="flex items-center gap-2">{{ $t('Maps') }}<span class="w-56"><multi-select-filter :compact="true" :hidelabel="true" :text="'Maps'" :values="allMapOptions" :defaultValue="allMapDefaults" @input-changed="allMaps = $event.value"></multi-select-filter></span></span>
              <span class="flex items-center gap-2">{{ $t('Sort by') }}<tab-button :small="true" :dark="true" :tabs="sortStatTabs" :overridedefaultside="allSortStat" :ignoreclick="true" @tab-click="allSortStat = $event"></tab-button></span>
              <span v-for="item in legend" :key="item.label" class="flex items-center gap-2">
                <span :class="['w-4 h-4 rounded-[0.25rem]', item.swatch]"></span>
                <span>{{ $t(item.label, typeof item.value === 'object' ? item.value : { value: item.value }) }}</span>
              </span>
            </div>
            <scroll-hint-container>
              <table class="w-full rounded-table sticky-first-column">
                <thead>
                  <tr>
                    <th :class="['py-2 px-3 text-left text-sm leading-4 whitespace-nowrap cursor-pointer', { 'bg-teal text-white': allSortKey === 'name' }]" tabindex="0" @click="sortAll('name')" @keydown.enter.prevent="sortAll('name')" @keydown.space.prevent="sortAll('name')">
                      {{ $t('Hero') }}<sort-indicator column="name" :sort-key="allSortKey" :sort-dir="allSortDir"></sort-indicator>
                    </th>
                    <th v-for="map in shownAllMaps" :key="map.map_id" :class="['py-2 px-2 text-center text-sm leading-4 min-w-[6rem] cursor-pointer', { 'bg-teal text-white': allSortKey === String(map.map_id) }]" tabindex="0" @click="sortAll(String(map.map_id))" @keydown.enter.prevent="sortAll(String(map.map_id))" @keydown.space.prevent="sortAll(String(map.map_id))">
                      {{ $mapName(map.name) }}<sort-indicator :column="String(map.map_id)" :sort-key="allSortKey" :sort-dir="allSortDir"></sort-indicator>
                    </th>
                  </tr>
                </thead>
                <tbody class="text-center">
                  <tr v-for="row in shownAllRows" :key="row.hero.id">
                    <td class="py-2 px-3 text-left">
                      <a :href="`/Global/Hero/Maps/${encodeURIComponent(row.hero.name)}`" class="flex items-center font-medium link-row">
                        <hero-image-wrapper :hero="row.hero" :includehover="false"></hero-image-wrapper><span class="max-md:hidden ml-2 whitespace-nowrap">{{ $heroName(row.hero) }}</span>
                      </a>
                    </td>
                    <td v-for="map in shownAllMaps" :key="map.map_id" class="py-1.5 px-1.5 tabular-nums">
                      <div v-if="row.maps[map.map_id]" :class="['rounded-lg px-2 py-1.5', cellClass(row.maps[map.map_id])]">
                        <div class="font-semibold">{{ row.maps[map.map_id].win_rate.toFixed(2) }}%</div>
                        <div class="text-xs text-subtext">{{ $t(':played games', { played: row.maps[map.map_id].games_played.toLocaleString('en-US') }) }}</div>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
              <p v-if="!shownAllRows.length" class="text-center text-subtext py-6">{{ $t('No heroes match.') }}</p>
            </scroll-hint-container>
            </div>
          </panel-box>
        </div>
      </div>
    </div>

    <div v-else>
      <!-- As the other global hero pages: the hero's heading, its name the hero picker, with the filters beside it -->
      <player-page-top v-if="!bodyonly">
        <template #heading>
          <page-heading scope="Global" :heading="$heroName(selectedHero)" :subheading="'Map data'" :portrait-desktop-only="true">
            <hero-image-wrapper :hero="selectedHero" size="heading" :includehover="false"></hero-image-wrapper>
            <template #headingText>
              <hero-heading-select :heroes="heroes" :value="selectedHero.id" textclass="" @hero-changed="handleInputChange({ value: $event })"></hero-heading-select>
            </template>
            <template v-if="isSLRank" #headingInfo>
              <round-image :popup-hoverable="true" class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                <p class="font-normal">
                  {{ $t("In-game rank uses Storm League ranks read off loading screens by the uploader's opt-in rank reader. Only games with a rank read for a player count, so sample sizes are much smaller than HP rank.") }}
                  <a href="/Upload/Uploader#rank-reading" class="inline-flex items-center link-more">How rank reading works</a>
                </p>
              </round-image>
            </template>
          </page-heading>
        </template>
        <filters
          :onFilter="filterData"
          :filters="filters"
          :isLoading="isLoading || toploading"

          :timeframetypeinput="timeframetype"
          :timeframeinput="timeframe"
          :gametypeinput="gametype"
          :regioninput="region"
          :herolevelinput="herolevel"
          :playerrankinput="playerrank"
          :herorankinput="herorank"
          :rolerankinput="rolerank"
          :maprankinput="maprank"
          :mirrormatchinput="mirrormatch"
          :ranksourceinput="ranksource"
          :slrankinput="slrank"

          :gametypedefault="gametypedefault"
          :includetimeframe="true"
          :includeregion="true"
          :includeherolevel="true"
          :includegametype="true"
          :includeplayerrank="true"
          :includeherorank="true"
          :includerolerank="true"
          :includemaprank="true"
          :includemirror="true"
          :includegroupsize="true"
          :groupsizeadvanced="true"
          :groupsizemulti="true"
          :groupSizeDefaultValue="groupsize"
          :includeranksource="true"
          :advancedfiltering="advancedfiltering"
          >
        </filters>
      </player-page-top>

      <div v-if="data" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
        <patch-notes-panel v-if="patchNotesUrl" class="!max-w-none !mb-0" :version="timeframe[0]"></patch-notes-panel>

        <panel-box title="Map win rates" :subtitle="$t('Win rate for :hero on each map. Click a column to sort.', { hero: $heroName(selectedHero) })">
          <template #right>
            <div v-if="columnInfo.length" class="ml-auto"><column-info :items="columnInfo"></column-info></div>
          </template>
          <div id="table-container" ref="tablecontainer" class="overflow-clip max-sm:text-xs">
            <table class="w-full rounded-table relative" ref="responsivetable">
              <thead>
                <tr>
                  <th
                    v-for="column in dynamicColumns"
                    :key="column.value"
                    :class="['py-2 px-3 text-sm leading-4 whitespace-nowrap', column.value === 'name' ? 'text-left' : 'text-center', column.sortable ? 'cursor-pointer' : '', { 'bg-teal text-white': column.sortable && sortKey === column.value }]"
                    @click="column.sortable ? sortTable(column.value) : null" :tabindex="column.sortable ? 0 : null" @keydown.enter.prevent="column.sortable ? sortTable(column.value) : null" @keydown.space.prevent="column.sortable ? sortTable(column.value) : null"
                    >
                      <!-- Phones get the short label where there is one -->
                      <template v-if="column.short"><span class="md:hidden">{{ $t(column.short) }}</span><span class="max-md:hidden">{{ $t(column.text) }}</span></template><template v-else>{{ $t(column.text) }}</template><sort-indicator v-if="column.sortable" :column="column.value" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>
                </tr>
              </thead>
              <tbody class="text-center">
                <tr v-for="row in sortedData" :key="row.name">
                  <td v-for="column in dynamicColumns" :key="column.value" :class="column.value === 'name' ? 'text-left' : ''">
                    <span v-if="column.value === 'name'" class="font-semibold">{{ $mapName(row.name) }}</span>
                    <span v-else-if="column.value === 'win_rate_change'" :class="['whitespace-nowrap', row.win_rate_change > 0 ? 'text-win' : row.win_rate_change < 0 ? 'text-loss' : 'text-subtext']">
                      <template v-if="row.win_rate_change === null">-</template>
                      <template v-else-if="row.win_rate_change > 0">&#9650; +{{ row.win_rate_change.toFixed(2) }}</template>
                      <template v-else-if="row.win_rate_change < 0">&#9660; {{ row.win_rate_change.toFixed(2) }}</template>
                      <template v-else>0.00</template>
                    </span>
                    <!-- Rates always with two decimals, as on the other global tables -->
                    <template v-else>{{ column.percent && row[column.value] !== null && row[column.value] !== '' && !isNaN(row[column.value]) ? Number(row[column.value]).toFixed(2) + '%' : row[column.value] }}</template>
                  </td>
                </tr>
              </tbody>
            </table>
            <!-- The filters matched no games: say so rather than leave a bare header row -->
            <p v-if="!sortedData.length" class="text-center text-subtext py-6">{{ $t('No games match these filters.') }}</p>
          </div>
        </panel-box>
      </div>
      <div v-else-if="isLoading" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
        <!-- The collapsed Patch Notes card, so the page doesn't move when it loads -->
        <panel-box v-if="patchNotesUrl" title="Patch Notes" :skeleton="true" :divider="false" class="md:!py-4">
          <template #right>
            <span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
          </template>
        </panel-box>
        <!-- The table is what's loading, so the message sits on its card's tab -->
        <panel-box title="Map win rates" :subtitle="$t('Win rate for :hero on each map. Click a column to sort.', { hero: $heroName(selectedHero) })" :skeleton="true" class="relative md:!rounded-tl-none">
          <template #right>
            <div v-if="timeframe && timeframe.length === 1" class="ml-auto"><column-info :skeleton="true"></column-info></div>
          </template>
          <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading map stats...') }}</loading-component>
          <!-- The real table's columns with grey cells, scaled to the card on phones as the real one is -->
          <div ref="skeletoncontainer" class="overflow-clip max-sm:text-xs">
          <table ref="skeletontable" class="w-full rounded-table relative">
            <thead>
              <tr>
                <th v-for="column in skeletonColumns" :key="column.value" :class="['py-2 px-3 text-sm leading-4 whitespace-nowrap', column.value === 'name' ? 'text-left' : 'text-center']">
                  <template v-if="column.short"><span class="md:hidden">{{ $t(column.short) }}</span><span class="max-md:hidden">{{ $t(column.text) }}</span></template><template v-else>{{ $t(column.text) }}</template>
                </th>
              </tr>
            </thead>
            <tbody class="text-center">
              <tr v-for="row in 13" :key="row">
                <td v-for="column in skeletonColumns" :key="column.value" :class="column.value === 'name' ? 'text-left' : ''">
                  <span :class="['skeleton-text', { 'font-semibold': column.value === 'name' }]">{{ column.value === 'name' ? 'Cursed Hollow' : '00.00%' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </panel-box>
      </div>
      <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    </div>
  </div>
</template>

<script>
import { layoutWidth } from '../../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import { scaleTableToFit } from '../../../../utils/scaleTable';

// How many of the most played maps start ticked: as many as fit across the screen
const DEFAULT_MAP_COUNT = () => {
  const width = layoutWidth();
  return width < 768 ? 3 : width < 1024 ? 5 : width < 1440 ? 7 : 10;
};
import globalPage from '../../../../utils/globalPage';

  export default {
    name: 'GlobalHeroMapStats',
    mixins: [globalPage],
    components: {
    },
    props: {
      inputhero: Object,
      heroes: Array,
      filters: {
        type: Object,
        required: true
      },
      gametypedefault: Array,
      defaulttimeframe: Array,
      defaulttimeframetype: String,
      advancedfiltering: Boolean,
      patreonUser: Boolean,
      urlparameters: Object,

    },
    data(){
      return {
        loadError: null,
        windowWidth: layoutWidth(),
        isLoading: false,
        infoText: "Hero Maps provide information on which maps are good for each hero",
        selectedHero: null,
        data: null,
        sortKey: '',
        sortDir: 'desc',
        cancelTokenSource: null,
        timeframetype: null,
        timeframe: null,
        region: null,
        herolevel: null,
        gametype: null,
        playerrank: null,
        herorank: null,
        rolerank: null,
        maprank: null,
        mirrormatch: 0,
        groupsize: [],
        ranksource: 'hp',
        slrank: null,
        allData: null,
        allLoadError: null,
        allSortKey: 'name',
        allSortDir: 'asc',
        heroSearchQuery: '',
        heroRole: 'All',
        // The picked maps; null until the dropdown sends its first pick
        allMaps: null,
        // The Party matchups' win rate bands, and the games under which a cell is grey (as the player Map page)
        bands: { high: 52, low: 48, red: 42 },
        lowSampleGames: 10,
        // What a map column sorts the heroes by
        allSortStat: 'win_rate',
        sortStatTabs: [{ key: 'win_rate', text: 'Win rate' }, { key: 'games_played', text: 'Games' }],
      }
    },
    created(){
      this.startFilters();
      
      if(this.inputhero){
        this.selectedHero = this.inputhero;
        this.getData();
      } else {
        this.getAllData();
      }
    },
    mounted() {
    },
    computed: {
      isSLRank() {
        return this.ranksource === 'sl';
      },
      groupSizeActive(){
        // `All`, or every size picked, is the unfiltered table rather than a stack size.
        const selected = Array.isArray(this.groupsize) ? this.groupsize : (this.groupsize ? [this.groupsize] : []);
        const allSizes = ["Solo", "Duo", "3 Players", "4 Players", "5 Players"];
        return selected.length > 0 && !selected.includes("All") && !allSizes.every(size => selected.includes(size));
      },
      // Storm League only, and there are no bans by group size
      showBanRate() {
        return this.gametype.includes("sl") && !this.groupSizeActive;
      },
      patchNotesUrl() {
        if (this.timeframetype !== 'minor' || !this.timeframe || this.timeframe.length !== 1) {
          return null;
        }
        const selectedVersion = this.timeframe[0];
        const match = this.filters.timeframes.find(t => t.code === selectedVersion);
        return match && match.patch_notes_url ? match.patch_notes_url : null;
      },
      // What the Change column means (column-info by the title), only while the table shows it
      columnInfo() {
        const hero = this.$heroName(this.selectedHero);
        return [
          ...(this.showWinRateChange ? [{ title: this.$t('Change'), text: this.$t('How many points :hero\'s win rate on the map moved since the previous patch.', { hero }) }] : []),
        ];
      },
       dynamicColumns() {
        return [
          { text: 'Map', value: 'name', sortable: true },
          { text: 'Win Rate', value: 'win_rate', sortable: true, percent: true },
          ...(this.showWinRateChange ? [{ text: 'Change', value: 'win_rate_change', sortable: true }] : []),
          ...(this.showBanRate ? [{ text: 'Ban Rate', value: 'ban_rate', sortable: true, percent: true }] : []),
          { text: 'Games', short: 'Games', value: 'games_played', sortable: true },
        ];
      },
      // Before the data: the change column is expected for a single patch
      skeletonColumns() {
        return [
          { text: 'Map', value: 'name' },
          { text: 'Win Rate', value: 'win_rate' },
          ...(this.timeframe && this.timeframe.length === 1 ? [{ text: 'Change', value: 'win_rate_change' }] : []),
          ...(this.showBanRate ? [{ text: 'Ban Rate', value: 'ban_rate' }] : []),
          { text: 'Games', short: 'Games', value: 'games_played' },
        ];
      },
      // The server only sends change for one unfiltered patch and game type
      showWinRateChange() {
        return Array.isArray(this.data) && this.data.some(row => row.win_rate_change !== null && row.win_rate_change !== undefined);
      },
      legend() {
        return [
          { label: ':value% and higher', value: this.bands.high, swatch: 'bg-teal/25 border border-teal/50' },
          { label: ':low% to :high%', value: { low: this.bands.red, high: this.bands.low }, swatch: 'bg-yellow/25 border border-yellow/50' },
          { label: 'Under :value%', value: this.bands.red, swatch: 'bg-red/25 border border-red/50' },
          { label: 'Grey — fewer than :value games', value: this.lowSampleGames, swatch: 'bg-surface-3 border border-subtext/60' },
        ];
      },
      // Alphabetical, by the shown name
      allMapOptions() {
        if (!this.allData) return [];
        return this.allData.maps.map(map => ({ code: map.map_id, name: map.name, label: this.$mapName(map.name) }))
          .sort((a, b) => a.label.localeCompare(b.label));
      },
      // The most played maps: every hero's games on the map added up
      allMapDefaults() {
        if (!this.allData) return [];
        const games = id => this.allData.heroes.reduce((sum, row) => sum + (row.maps[id]?.games_played || 0), 0);
        return this.allData.maps.map(map => ({ id: map.map_id, games: games(map.map_id) }))
          .sort((a, b) => b.games - a.games).slice(0, DEFAULT_MAP_COUNT()).map(map => map.id);
      },
      shownAllMaps() {
        const picked = this.allMaps ?? this.allMapDefaults;
        return this.allData.maps.filter(map => picked.includes(map.map_id));
      },
      // Heroes with games, narrowed by the picker's search and role, in the chosen order
      shownAllRows() {
        if (!this.allData) return [];
        const strip = text => text.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
        const q = strip(this.heroSearchQuery);
        const byId = Object.fromEntries(this.allData.heroes.map(row => [row.hero_id, row.maps]));
        const rows = this.heroes
          .filter(hero => byId[hero.id]
            && (this.heroRole === 'All' || hero.new_role === this.heroRole)
            && (!q || [hero.name, this.$heroName(hero)].some(name => strip(name).includes(q))))
          .map(hero => ({ hero, maps: byId[hero.id] }));
        const dir = this.allSortDir === 'asc' ? 1 : -1;
        return rows.sort((a, b) => {
          if (this.allSortKey === 'name') {
            return dir * this.$heroName(a.hero).localeCompare(this.$heroName(b.hero));
          }
          // No games on the map: always last
          const valA = a.maps[this.allSortKey]?.[this.allSortStat] ?? null;
          const valB = b.maps[this.allSortKey]?.[this.allSortStat] ?? null;
          if (valA === null || valB === null) return valA === null ? (valB === null ? 0 : 1) : -1;
          return dir * (valA - valB);
        });
      },
      sortedData() {
        if (!this.sortKey) return this.data;
        return this.data.slice().sort((a, b) => {
          const valA = a[this.sortKey];
          const valB = b[this.sortKey];
          if (this.sortDir === 'asc') {
            return valA < valB ? -1 : 1;
          } else {
            return valA > valB ? -1 : 1;
          }
        });
      },
    },
    watch: {
      isLoading(loading) {
        if (loading) {
          this.$nextTick(() => {
            if (this.$refs.skeletontable) {
              scaleTableToFit(this.$refs.skeletontable, this.$refs.skeletoncontainer);
            }
          });
        }
      },
    },
    methods: {
      startFilters() {
        this.gametype = this.gametypedefault;
        this.timeframe = this.defaulttimeframe;
        this.timeframetype = this.defaulttimeframetype;

        if(this.urlparameters){
          this.setURLParameters();
        }
      },
      reload() {
        this.data = null;
        this.getData();
      },
      clickedHero(hero) {
        // On the board its top has the hero, and passes it back
        if (this.bodyonly) {
          this.boardPick?.({ hero: hero.name });
          return;
        }
        this.selectedHero = hero;
        this.data = null;

        // Update document title dynamically
        this.pageTitle(`${this.selectedHero.name} Map Stats | Heroes Profile`);

        let basePath = '/Global/Hero/Maps';
        this.pageUrl(`${basePath}/${this.selectedHero.name}`);
        this.getData();
      },
      async getData(){
        if (this.noLoad) {
          return;
        }
        this.loadError = null;
        this.isLoading = true;

        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled');
        }
        const source = this.$axios.CancelToken.source();
        this.cancelTokenSource = source;

        try{
          const response = await this.pagePost("/api/v1/global/hero/map", {
            hero: this.selectedHero.name,
            timeframe_type: this.timeframetype,
            timeframe: this.timeframe,
            region: this.region,
            hero_level: this.herolevel,
            game_type: this.gametype,
            league_tier: this.playerrank,
            hero_league_tier: this.herorank,
            role_league_tier: this.rolerank,
            map_league_tier: this.maprank,
            mirror: this.mirrormatch,
            groupsize: this.groupsize,
            rank_source: this.isSLRank ? 'sl' : null,
            sl_rank: this.isSLRank ? this.slrank : null,
          },
          {
            cancelToken: this.cancelTokenSource.token,
          });

          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          
          this.data = response.data;
        }catch(error){
          this.loadError = this.$loadError(error, () => this.getData());
        }finally {
          // A request a newer one cancelled leaves the newer one's state alone
          if (toRaw(this.cancelTokenSource) === source) {
            this.cancelTokenSource = null;
            this.isLoading = false;
            this.$nextTick(() => {
              const responsivetable = this.$refs.responsivetable;
              if (responsivetable) {
                this.tablewidth = scaleTableToFit(responsivetable, this.$refs.tablecontainer);
              }
            });
          }
        }
      },
      // As the Party matchups' tiles; grey when there are too few games to go by
      cellClass(cell) {
        if (cell.games_played < this.lowSampleGames) return 'bg-surface-3 text-subtext';
        if (cell.win_rate >= this.bands.high) return 'bg-teal/25 text-win';
        if (cell.win_rate < this.bands.red) return 'bg-red/25 text-lred';
        if (cell.win_rate <= this.bands.low) return 'bg-yellow/25 text-lyellow';
        return 'text-header';
      },
      async getAllData(){
        if (this.noLoad) {
          return;
        }
        this.allLoadError = null;
        try{
          const response = await this.pagePost("/api/v1/global/hero/map/all", {
            timeframe_type: this.defaulttimeframetype,
            timeframe: this.defaulttimeframe,
            game_type: this.gametypedefault,
            mirror: 0,
          });
          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          this.allData = response.data;
        }catch(error){
          this.allLoadError = this.$loadError(error, () => this.getAllData());
        }
      },
      // A map's column sorts highest first, the hero column A to Z; a second click reverses it
      sortAll(key) {
        if (key !== this.allSortKey) {
          this.allSortKey = key;
          this.allSortDir = key === 'name' ? 'asc' : 'desc';
        } else {
          this.allSortDir = this.allSortDir === 'asc' ? 'desc' : 'asc';
        }
      },
      cancelAxiosRequest() {
        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled by user');
        }
      },
      filterData(filteredData){
        this.timeframetype = filteredData.single["Timeframe Type"] ? filteredData.single["Timeframe Type"] : this.timeframetype;
        this.timeframe = filteredData.multi.Timeframes ? Array.from(filteredData.multi.Timeframes): this.defaultMinor;
        this.region = filteredData.multi.Regions ? [...Array.from(filteredData.multi.Regions)] : null;
        this.herolevel = filteredData.multi["Hero Level"] ? Array.from(filteredData.multi["Hero Level"]) : null;
        this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : null;
        this.playerrank = filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null;
        this.herorank = filteredData.multi["HP Hero Rank"] ? Array.from(filteredData.multi["HP Hero Rank"]) : null;
        this.rolerank = filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null;
        this.maprank = filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null;
        this.mirrormatch = filteredData.single["Mirror Matches"] ? filteredData.single["Mirror Matches"] : this.mirrormatch;
        this.groupsize = filteredData.multi["Group Size"] ? Array.from(filteredData.multi["Group Size"]) : [];
        this.ranksource = filteredData.single["Rank Source"] ? filteredData.single["Rank Source"] : 'hp';
        this.slrank = this.isSLRank && filteredData.multi["SL Rank"] ? Array.from(filteredData.multi["SL Rank"]) : null;

        this.updateQueryString();
        this.reload();
      },
      updateQueryString(){
        let queryString = `?timeframe_type=${this.timeframetype}`;
        queryString += `&timeframe=${this.timeframe}`;
        queryString += `&game_type=${this.gametype}`;

        if(this.region){
          queryString += `&region=${this.region}`;
        }
        
        if(this.herolevel){
          queryString += `&hero_level=${this.herolevel}`;
        }

        if(this.playerrank){
          queryString += `&league_tier=${this.convertRankIDtoName(this.playerrank)}`;
        }

        if(this.herorank){
          queryString += `&hero_league_tier=${this.convertRankIDtoName(this.herorank)}`;
        }

        if(this.rolerank){
          queryString += `&role_league_tier=${this.convertRankIDtoName(this.rolerank)}`;
        }

        if(this.maprank){
          queryString += `&map_league_tier=${this.convertRankIDtoName(this.maprank)}`;
        }

        if(this.groupSizeActive){
          queryString += `&group_size=${this.groupsize.join(',')}`;
        }

        if(this.isSLRank){
          queryString += `&rank_source=sl`;

          if(this.slrank){
            queryString += `&sl_rank=${this.slrank}`;
          }
        }

        queryString += `&mirror=${this.mirrormatch}`;

        const currentUrl = window.location.href;
        let currentPath = window.location.pathname;
        this.pageUrl(`${currentPath}${queryString}`);
      },
      redirectChangeHero(){
        window.location.href = "/Global/Hero/Maps";
      },
      // A click sorts by the column, a second reverses it, and a third goes back to the default order
      sortTable(key) {
        if (key !== this.sortKey) {
          this.sortKey = key;
          this.sortDir = 'desc';
        } else if (this.sortDir === 'desc') {
          this.sortDir = 'asc';
        } else {
          this.sortKey = '';
          this.sortDir = 'desc';
        }
      },
      convertRankIDtoName(rankIDs) {
        return rankIDs.map(rankID => this.filters.rank_tiers.find(tier => tier.code == rankID).name);
      },
      setURLParameters(){
        if(this.urlparameters["timeframe_type"]){
          this.timeframetype = this.urlparameters["timeframe_type"];
        }
        
        if(this.urlparameters["timeframe"]){
          this.timeframe = this.urlparameters["timeframe"].split(',');
        }

        if(this.urlparameters["game_type"]){
          this.gametype = this.urlparameters["game_type"].split(',');
        }

        if(this.urlparameters["region"]){
          this.region = this.urlparameters["region"].split(',');
        }
        
        if(this.urlparameters["hero_level"]){
          this.herolevel = this.urlparameters["hero_level"].split(',');
        }

        if (this.urlparameters["league_tier"]) {
        this.playerrank = this.urlparameters["league_tier"]
          .split(',')
          .map(tierName => {
              const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
              const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
              return tier?.code;
          });
      }

      if (this.urlparameters["hero_league_tier"]) {
        this.herorank = this.urlparameters["hero_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }

      if (this.urlparameters["role_league_tier"]) {
        this.rolerank = this.urlparameters["role_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }

      if (this.urlparameters["map_league_tier"]) {
        this.maprank = this.urlparameters["map_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }

        if (this.urlparameters["mirror"]) {
          this.mirrormatch = this.urlparameters["mirror"];
        }

        if (this.urlparameters["rank_source"]) {
          this.ranksource = this.urlparameters["rank_source"];
        }

        if (this.isSLRank) {
          this.gametype = ['sl'];
        }

        if (this.urlparameters["sl_rank"] && this.isSLRank) {
          this.slrank = this.urlparameters["sl_rank"].split(',');
        }

        if (this.urlparameters["group_size"]) {
          this.groupsize = this.urlparameters["group_size"].split(',');
        }
      },
      handleInputChange(eventPayload){
        if(eventPayload.value != ""){
          this.selectedHero = this.heroes.find(hero => hero.id === eventPayload.value);

          // Update document title dynamically
          this.pageTitle(`${this.selectedHero.name} Map Stats | Heroes Profile`);

          let currentPath = window.location.pathname;
          let newPath = currentPath.replace(/\/[^/]*$/, `/${this.selectedHero.name}`);
          this.pageUrl(newPath);
          this.updateQueryString();

          this.data = null;

          //Have to use setTimeout to make this occur on next tic to allow header info/text to update properly.  
          setTimeout(() => {
            this.getData();
          }, .25);
        }


      },
    }
  }
</script>