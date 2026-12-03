<template>
  <div>
    <player-page-top>
      <template #heading>
        <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="'Map data for ' + battletag + ' on ' + map" -->
        <page-heading v-if="esport" :heading="$t('Map Stats') + ': ' + $mapName(map)" :battletag="battletag" :esport="esport" :heading-image="league.headingImage" :heading-image-url="league.headingImageUrl"></page-heading>
        <page-heading v-else :heading="$t('Map Stats') + ': ' + $mapName(map)" :battletag="battletag" :region="region" :blizzid="blizzid" :regionstring="regionsmap[region]" :isPatreon="isPatreon" :isOwner="isOwner"></page-heading>
      </template>
    <div class="w-full">
      <filters v-if="esport"
        :filters="filters"
        :isLoading="isLoading"
        :onFilter="() => applyFilter()"
        :onChange="ngsFilterChange"
        :extrafilters="[
          { text: 'Seasons', values: ngsFilterOptions?.seasons || [], defaultValue: ngsSeason },
          { text: 'Divisions', values: ngsFilterOptions?.divisions || [], defaultValue: ngsDivision, show: esport == 'NGS' },
          { text: 'Teams', values: ngsTeamOptions, defaultValue: ngsTeam },
        ]"
        :excludetimeframes="true"
        :excludegametype="true"
        :hideadvancedfilteringbutton="true"
      >
      </filters>
      <filters v-else-if="!esport"
        :onFilter="filterData"
        :filters="filters"
        :isLoading="isLoading"
        :gametypedefault="modifiedgametype || gametypedefault"
        :defaultseasons="seasonselection"
        :includegametypefull="true"
        :includemultiseason="true"
        :includegamedaterange="true"
        :hideadvancedfilteringbutton="true"
      >
      </filters>
    </div>
    </player-page-top>

    <dynamic-banner-ad :patreon-user="patreonUser"></dynamic-banner-ad>

    <div v-if="data && esport && !data.games_played" class="flex items-center justify-center mt-8">
      {{ $t('No :map games in :league for these filters.', { map: $mapName(map), league: league.name }) }}
    </div>
    <div v-else-if="data" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0 space-y-8">

      <panel-box>
      <div class="flex flex-col xl:flex-row gap-6">

        <!-- Map overview, laid out like the profile's player card -->
        <panel-box :inner="true" class="!gap-8 xl:shrink-0">
          <h2 class="text-3xl font-bold">
            <hero-heading-select type="map" :heroes="filters.game_maps" :value="map" textclass="" @hero-changed="changeMap($event)"></hero-heading-select>
          </h2>

          <!-- The whole map image, not cropped to a portrait box. Desktop: a column beside the stats, the image dropped 20%
               (of the column's width) so it lines up with the win rate bar. Below md: centred, about the size of the hero pages' image. -->
          <div class="flex gap-8 max-md:flex-col">
            <div class="flex flex-col items-center justify-between gap-1 shrink-0 max-md:w-52 max-md:self-center md:w-60">
              <img :src="`/images/maps/icon/${formatMapName(map)}`" :alt="$mapName(map)" class="w-full h-auto rounded md:mt-[20%]">
              <div class="text-xl font-semibold leading-[1.2] text-subtext">{{ $t('Games:') }} <span class="text-header">{{ data.games_played.toLocaleString('en-US') }}</span></div>
            </div>

            <overview-stats class="flex-1 min-w-0 w-full" :win-rate="data.win_rate" :stats="overviewStats"></overview-stats>
          </div>

          <div class="flex flex-col gap-4 w-fit max-w-full">
            <div class="flex justify-between items-baseline gap-6">
              <h3 class="text-2xl font-bold">{{ $t('Heroes') }}</h3>
              <a v-if="!esport" class="text-header whitespace-nowrap link-more" :href="'/Player/' + battletag + '/' + blizzid + '/' + region + '/Hero?map=' + encodeURIComponent(map)">{{ $t('All Heroes') }}</a>
            </div>
            <div class="flex flex-wrap gap-6 max-md:justify-center">
              <group-box v-for="group in heroGroups" :key="group.label" class="!m-0" :esport="esport" :playerlink="true" :text="group.label" :data="group.data"></group-box>
            </div>
          </div>

          <div v-if="!esport" class="flex flex-col gap-4">
            <h3 class="text-2xl font-bold">{{ $t('Heroes played on :map', { map: $mapName(map) }) }}</h3>
            <!-- Zero width so the list wraps to the card instead of widening it; tiles as in Heroes above -->
            <div class="w-0 min-w-full flex flex-wrap gap-3 max-md:gap-2 max-md:justify-center">
              <a :href="'/Player/' + item.battletag + '/' + item.blizz_id + '/' + item.region + '/Hero/' + item.hero.name" v-for="(item, index) in data.hero_data_all_heroes" :key="index">
                <hero-image-wrapper :hero="item.hero" size="tile" :href="'/Player/' + item.battletag + '/' + item.blizz_id + '/' + item.region + '/Hero/' + item.hero.name" link-text="View Hero">
                  <image-hover-box :title="$heroName(item.hero)" :paragraph-one="$t('Win Rate') + ': ' + item.win_rate + '%'" :paragraph-two="$t('Games Played') + ': ' + item.games_played"></image-hover-box>
                </hero-image-wrapper>
              </a>
            </div>
          </div>

          <p class="flex flex-wrap gap-2"><span class="text-subtext">{{ $t('Total Time Played:') }}</span><span class="text-header">{{ totalTimePlayed }}</span></p>
        </panel-box>

        <div class="flex-1 flex flex-col gap-6 min-w-0">
          <!-- Esports: the teams they played the map for -->
          <panel-box v-if="esport && data.teams_played_for && data.teams_played_for.length" :inner="true" :title="$t('Teams Played For')">
            <div class="flex flex-col gap-2">
              <a v-for="team in data.teams_played_for" :key="team.team_name + team.season" :href="team.link" class="flex items-center gap-3 bg-surface-2 px-3 py-2 link-tile">
                <img class="w-10 h-10 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="team.image || league.loaderImage" :alt="$ngsTeam(team.team_name).name" @error="e => { if (!e.target.dataset.fallback) { e.target.dataset.fallback = 1; e.target.src = league.loaderImage; } }"/>
                <div class="flex flex-col min-w-0 flex-1">
                  <span class="font-semibold truncate"><span class="link-tile-title">{{ $ngsTeam(team.team_name).name }}</span><basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
                  <span class="text-sm text-subtext">{{ [team.season ? $t('Season :season', { season: team.season }) : null, team.division ? $t('Division :division', { division: team.division }) : null].filter(Boolean).join(' · ') }}</span>
                </div>
                <div class="flex flex-col items-end shrink-0 text-sm">
                  <span class="font-semibold">{{ team.win_rate.toFixed(2) }}%</span>
                  <span class="text-subtext">{{ $t(':played games', { played: team.games_played }) }}</span>
                </div>
              </a>
            </div>
          </panel-box>
          <!-- Esports: the heroes they played on the map sit under their teams -->
          <panel-box v-if="esport" class="flex-1" :inner="true" :title="'Heroes Played On ' + map">
            <div class="flex flex-wrap gap-2">
              <a :href="esport ? item.link : '/Player/' + item.battletag + '/' + item.blizz_id + '/' + item.region + '/Hero/' + item.hero.name" v-for="(item, index) in data.hero_data_all_heroes" :key="index">
                <hero-image-wrapper :hero="item.hero" size="big" :href="esport ? item.link : '/Player/' + item.battletag + '/' + item.blizz_id + '/' + item.region + '/Hero/' + item.hero.name" link-text="View Hero">
                  <image-hover-box :title="$heroName(item.hero)" :paragraph-one="$t('Win Rate') + ': ' + item.win_rate + '%'" :paragraph-two="$t('Games Played') + ': ' + item.games_played"></image-hover-box>
                </hero-image-wrapper>
              </a>
            </div>
          </panel-box>
          <player-party-size-panel v-if="!esport" :data="data" prefix="stack_size_"></player-party-size-panel>

          <player-mmr-panel v-if="!esport" kind="Map" :data="data" :link-href="'/Player/' + battletag + '/' + blizzid + '/' + region + '/MMR'" :link-query="{ map: map }"></player-mmr-panel>

          <player-awards-panel v-if="!esport" class="flex-1" :link-query="{ map: map }" :battletag="battletag" :blizzid="blizzid" :region="region" :params="{ game_type: modifiedgametype, game_map: map, season: modifiedseason, start_date: startdate, end_date: enddate }"></player-awards-panel>
        </div>
      </div>
      </panel-box>

      <player-season-win-rate-panel :data="data" :title="`${battletag} Win Rate Data Per Season on ${map}`"></player-season-win-rate-panel>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="1" :mobile-override="false"></dynamic-banner-ad>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="2" :mobile-override="false"></dynamic-banner-ad>

      <panel-box v-if="esport && data.latestGames && data.latestGames.length" :title="$t('Recent Matches')" link-text="Match History" :link-href="ngsPlayerUrl + '/Match/History' + ngsQuery" :divider="false">
        <div>
          <game-summary-header :esport="true"></game-summary-header>
          <game-summary-box v-for="(item, index) in data.latestGames" :key="index" :esport="true" :esport-league="esport" :esport-series="esportfilters?.series" :tournament="esportfilters?.tournament" :data="item"></game-summary-box>
        </div>
      </panel-box>
      <panel-box v-else-if="!esport && data.latestGames" :title="$t('Recent Matches')" link-text="Match History" :link-href="'/Player/' + battletag + '/' + blizzid + '/' + region + '/Match/History?game_map=' + encodeURIComponent(map)" :divider="false">
        <div>
          <game-summary-header></game-summary-header>
          <game-summary-box v-for="(item, index) in data.latestGames" :key="index" :data="item" :replay-viewer-allowed="replayViewerAllowed" :analytics-cutover="analyticsCutover" :replay-download-blocked="replayDownloadBlocked"></game-summary-box>
        </div>
      </panel-box>
    </div>
    <div v-else-if="typeof data === 'undefined'"  class="flex items-center justify-center">
      {{ $t('No data') }}
    </div>
    <!-- The load failed: the error page's card in place of the data -->
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <!-- The page's layout with grey blocks while it loads, like the profile -->
    <div v-else-if="isLoading || asyncLoading" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0 space-y-8">
      <!-- The cards start where the loaded ones do; the message sits on a tab of the panel above them -->
      <panel-box class="relative md:!rounded-tl-none">
        <loading-component :compact="true" :tab="true" :textoverride="true" :overrideimage="league?.loaderImage">{{ asyncLoading ? $t('This is taking longer than expected. A background task is computing your results. Please be patient.') : $t('Loading data...') }}</loading-component>
        <div class="flex flex-col xl:flex-row gap-6">
          <!-- Built from the loaded card's own parts (the same heading, map image and labels, with grey blocks), so nothing moves when the data arrives -->
          <panel-box :inner="true" class="!gap-8 xl:shrink-0">
            <h2 class="text-3xl font-bold">
              <hero-heading-select type="map" :heroes="filters.game_maps" :value="map" textclass="" @hero-changed="changeMap($event)"></hero-heading-select>
            </h2>
            <div class="flex gap-8 max-md:flex-col">
              <div class="flex flex-col items-center justify-between gap-1 shrink-0 max-md:w-52 max-md:self-center md:w-60">
                <!-- The map image's shape (290 x 251) and place -->
                <skeleton-box class="w-full aspect-[290/251] rounded md:mt-[20%]"></skeleton-box>
                <skeleton-box class="h-[1.5rem] w-32"></skeleton-box>
              </div>
              <overview-stats class="flex-1 min-w-0 w-full" :loading="true" :count="8"></overview-stats>
            </div>
            <div class="flex flex-col gap-4 w-fit max-w-full">
              <div class="flex justify-between items-baseline gap-6">
                <h3 class="text-2xl font-bold">{{ $t('Heroes') }}</h3>
                <span v-if="!esport" class="skeleton-text whitespace-nowrap">{{ $t('All Heroes') }}<basil-icon name="arrow-small" class="text-sm ml-3"></basil-icon></span>
              </div>
              <div class="flex flex-wrap gap-6 max-md:justify-center">
                <div v-for="label in ['Most Played', 'Highest Win Rate', esport ? 'Lowest Win Rate' : 'Latest Played']" :key="label" class="w-auto inline-block">
                  <h4 class="text-sm mb-2"><span class="skeleton-text">{{ $t(label) }}</span></h4>
                  <div class="flex flex-wrap gap-3 max-md:gap-2">
                    <skeleton-box v-for="tile in 3" :key="tile" class="w-16 h-16 rounded"></skeleton-box>
                  </div>
                </div>
              </div>
            </div>
            <div v-if="!esport" class="flex flex-col gap-4">
              <h3 class="text-2xl font-bold">{{ $t('Heroes played on :map', { map: $mapName(map) }) }}</h3>
              <div class="w-0 min-w-full flex flex-wrap gap-3 max-md:gap-2 max-md:justify-center">
                <skeleton-box v-for="tile in 40" :key="tile" class="w-16 h-16 rounded"></skeleton-box>
              </div>
            </div>

            <p class="flex flex-wrap items-center gap-2"><span class="skeleton-text">{{ $t('Total Time Played:') }}</span><skeleton-box class="h-4 w-36"></skeleton-box></p>
          </panel-box>

          <div class="flex-1 flex flex-col gap-6 min-w-0">
            <panel-box v-if="esport" :inner="true" :title="$t('Teams Played For')">
              <skeleton-box v-for="index in 2" :key="index" class="h-14 rounded-lg"></skeleton-box>
            </panel-box>
            <panel-box v-if="esport" class="flex-1" :inner="true" :title="'Heroes Played On ' + map">
              <div class="flex flex-wrap gap-2">
                <skeleton-box v-for="tile in 8" :key="tile" class="w-20 h-20 rounded"></skeleton-box>
              </div>
            </panel-box>
            <player-party-size-panel v-else :data="emptyPartyData" prefix="stack_size_" :skeleton="true"></player-party-size-panel>
            <player-mmr-panel v-if="!esport" kind="Map" :data="{}" :skeleton="true"></player-mmr-panel>
            <player-awards-panel v-if="!esport" class="flex-1" :placeholder="true" :battletag="battletag" :blizzid="blizzid" :region="region"></player-awards-panel>
          </div>
        </div>
      </panel-box>

      <panel-box :title="$t('Win Rate Per Season')">
        <!-- The season chart's shape: as wide as the panel, 3.1 times wider than tall -->
        <skeleton-box class="w-full aspect-[3.1] rounded-lg"></skeleton-box>
      </panel-box>

      <panel-box :title="$t('Recent Matches')" link-text="Match History" :skeleton="true" :divider="false">
        <div>
          <game-summary-header :esport="!!esport" :skeleton="true"></game-summary-header>
          <game-summary-skeleton v-for="index in 7" :key="index"></game-summary-skeleton>
        </div>
      </panel-box>
    </div>
  </div>
</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import { formatDuration } from '../../../utils/formatDuration';

export default {
  name: 'PlayerHeroSingleStats',
  components: {
  },
  props: {
    filters: Object,
    battletag: String,
    blizzid: {
      type: [String, Number]
    },
    playerloadsetting: {
      type: [String, Boolean]
    },
    region: Number,
    regions: Object,
    map: String,
    regionsmap: Object,
    mapobject: Object,
    isPatreon: Boolean,
    patreonUser: Boolean,
    gametypedefault: Array,
    urlparameters: [Object, Array],
    replayViewerAllowed: Boolean,
    analyticsCutover: String,
    replayDownloadBlocked: Boolean,
    // The league on its esports player pages (NGS, CCL, MastersClash, HeroesInternational, Other), with its filters from the URL
    esport: String,
    esportfilters: Object,
  },
  data(){
    return {
      loadError: null,
      isLoading: false,
      asyncLoading: false,
      cancelTokenSource: null,
      inputmap: null,
      modifiedgametype: null,
      modifiedseason: null,
      seasonselection: [],
      startdate: null,
      enddate: null,
      data: null,
      disableFilterInput: null,
      ngsSeason: this.esportfilters?.season ?? null,
      ngsDivision: this.esportfilters?.division ?? null,
      ngsTeam: this.esportfilters?.team ?? null,
      ngsFilterOptions: null,
    }
  },
  created(){
    this.inputmap = this.map;
    if(this.gametypedefault && this.gametypedefault.length > 0){
      this.modifiedgametype = [...this.gametypedefault];
    }
    // The filters in the URL, as filterData writes them; esports pages keep their own
    if (!this.esport) {
      const url = this.urlparameters;
      this.modifiedgametype = this.$urlList(url, 'game_type', this.filters.game_types_full.map(type => type.code)) || this.modifiedgametype;
      this.modifiedseason = this.$urlList(url, 'season', this.filters.seasons.map(season => season.code))?.map(Number) ?? null;
      this.seasonselection = this.modifiedseason || [];
    }
  },
  mounted() {
    if(this.playerloadsetting == null || this.playerloadsetting == true || this.playerloadsetting == "true"){
      this.getData();
    }
  },
  computed: {
    totalTimePlayed() {
      return formatDuration(this.data.sum_game_length);
    },
    overviewStats() {
      return [
        { label: 'Wins', value: this.data.wins.toLocaleString('en-US') },
        { label: 'Losses', value: this.data.losses.toLocaleString('en-US') },
        { label: 'KDR', value: this.data.kdr },
        { label: 'KDA', value: this.data.kda },
        { label: 'Kills', value: this.data.sum_kills.toLocaleString('en-US') },
        { label: 'Deaths', value: this.data.sum_deaths.toLocaleString('en-US') },
        { label: 'Assists', value: this.data.sum_assists.toLocaleString('en-US') },
        { label: 'Takedowns', value: this.data.sum_takedowns.toLocaleString('en-US') },
      ];
    },
    // The party card with no games, for the skeleton: its labels and empty bars
    emptyPartyData() {
      const data = {};
      ['one', 'two', 'three', 'four', 'five'].forEach(key => { data[`stack_size_${key}_wins`] = 0; data[`stack_size_${key}_losses`] = 0; data[`stack_size_${key}_win_rate`] = 0; });
      return data;
    },
    heroGroups() {
      // Esports has no latest-played lists; its profile shows the lowest win rates there
      return [
        { label: 'Most Played', data: this.data.hero_data_top_played.slice(0, 3) },
        { label: 'Highest Win Rate', data: this.data.hero_data_top_win_rate.slice(0, 3) },
        this.esport
          ? { label: 'Lowest Win Rate', data: this.data.hero_data_top_lowest_win_rate.slice(0, 3) }
          : { label: 'Latest Played', data: this.data.hero_data_top_latest_played.slice(0, 3) },
      ];
    },
    league() {
      return this.esport ? this.$esportLeague(this.esport, this.esportfilters) : null;
    },
    ngsTeamOptions() {
      return [{ code: null, name: 'All' }, ...(this.ngsFilterOptions?.teams || []).map(name => ({ code: name, name: this.$ngsTeam(name).name }))];
    },
    ngsPlayerUrl() {
      return `${this.league.root}/Player/${this.battletag}/${this.blizzid}`;
    },
    ngsQuery() {
      const params = new URLSearchParams(this.league.params);
      if (this.ngsSeason) params.set('season', this.ngsSeason);
      if (this.ngsDivision) params.set('division', this.ngsDivision);
      if (this.ngsTeam) params.set('team', this.ngsTeam);
      const query = params.toString();
      return query ? `?${query}` : '';
    },
    gameTypesWithAll() {
      const newValue = { code: 'All', name: 'All' };
      const updatedList = [...this.filters.game_types_full];
      updatedList.unshift(newValue);
      return updatedList;
    },
    seasonsWithAll() {
      const newValue = { code: 'All', name: 'All' };
      const updatedList = [...this.filters.seasons];
      updatedList.unshift(newValue);
      return updatedList;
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
    changeMap(map) {
      window.location.href = this.esport
        ? `${this.ngsPlayerUrl}/Map/${map}${this.ngsQuery}`
        : `/Player/${this.battletag}/${this.blizzid}/${this.region}/Map/${map}`;
    },
    ngsFilterChange(eventPayload) {
      const field = { Seasons: 'ngsSeason', Divisions: 'ngsDivision', Teams: 'ngsTeam' }[eventPayload.field];
      if (field) {
        this[field] = eventPayload.value;
      }
      history.pushState({}, '', window.location.pathname + this.ngsQuery);
    },
    async getData(){
      this.loadError = null;
      this.disableFilterInput = true;
      this.isLoading = true;

      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;

      if (this.esport) {
        try{
          const response = await this.$axios.post(`${this.league.api}/map`, {
            ...this.league.params,
            battletag: this.battletag,
            blizz_id: this.blizzid,
            season: this.ngsSeason,
            division: this.ngsDivision,
            team: this.ngsTeam,
            game_map: this.map,
          }, { cancelToken: this.cancelTokenSource.token });
          this.ngsFilterOptions = response.data.filters;
          this.data = response.data;
        }catch(error){
          this.loadError = this.$loadError(error, () => this.getData());
        }finally {
          // A request a newer one cancelled leaves the newer one's state alone
          if (toRaw(this.cancelTokenSource) === source) {
            this.cancelTokenSource = null;
            this.isLoading = false;
            this.disableFilterInput = false;
          }
        }
        return;
      }

      try{
        const response = await this.$globalAsyncPost("/api/v2/player/maps/single", {
          battletag: this.battletag,
          blizz_id: this.blizzid,
          region: this.region,
          game_type: this.modifiedgametype,
          season: this.modifiedseason,
          start_date: this.startdate,
          end_date: this.enddate,
          type: "single",
          page: "map",
          game_map: this.map,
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
        await this.$loadMatchDetails(response.data[0]?.latestGames, this.blizzid, this.region);
        this.data = response.data[0];
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());
      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
          this.asyncLoading = false;
          this.disableFilterInput = false;
        }
      }
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    getRegionName(regionID){
      return this.regions[regionID];
    },
    filterData(filteredData){
      this.modifiedgametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : null;
      this.modifiedseason = filteredData.multi.Season ? Array.from(filteredData.multi.Season) : null;
      this.startdate = filteredData.single["From Date"] || null;
      this.enddate = filteredData.single["To Date"] || null;
      this.$setFilterUrl({ game_type: this.modifiedgametype, season: this.modifiedseason });
      this.applyFilter();
    },
    applyFilter(){
      if(!this.isLoading){
        this.data = null;
        this.getData();
      }
    },
    formatMapName(map) {
      return `bg_${map.toLowerCase().replace(/'/g, '').replace(/\s+/g, '_')}.jpg`;
    },
  }
}
</script>