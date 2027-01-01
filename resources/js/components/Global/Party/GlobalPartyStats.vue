<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Party" />
    <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
    <!-- As Hero Stats: the heading with the filters beside it -->
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <page-heading scope="Global" heading="Party Statistics" subheading="Win rates by party size">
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
        :heroinput="getHeroID()"
        :gamemapinput="gamemap"
        :playerrankinput="playerrank"
        :herorankinput="herorank"
        :rolerankinput="rolerank"
        :maprankinput="maprank"
        :teamonepartyinput="teamoneparty"      
        :teamtwopartyinput="teamtwoparty"
        :mirrormatchinput="mirrormatch"
        :ranksourceinput="ranksource"
        :slrankinput="slrank"

        :gametypedefault="gametypedefault"
        :includetimeframe="true"
        :includeregion="true"
        :includeherolevel="true"
        :includehero="true"
        :includegametype="true"
        :includegamemap="true"
        :includeplayerrank="true"
        :includeherorank="true"
        :includerolerank="true"
        :includemaprank="true"
        :includeteamoneparty="true"
        :includeteamtwoparty="true"
        :includemirror="true"
        :includeranksource="true"
        :advancedfiltering="advancedfiltering"
        >
      </filters>
    </player-page-top>

    <div v-if="partydata" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">

      <patch-notes-panel v-if="patchNotesUrl" class="!max-w-none !mb-0" :version="timeframe[0]"></patch-notes-panel>

      <party-stats-display :partydata="partydata"></party-stats-display>

    </div>
    <div v-else-if="isLoading" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- The collapsed Patch Notes card, so the page doesn't move when it loads -->
      <panel-box v-if="patchNotesUrl" title="Patch Notes" :skeleton="true" :divider="false" class="md:!py-4">
        <template #right>
          <span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
        </template>
      </panel-box>
      <!-- The same layout in grey, the message on a tab of the first panel, as on a player's Party page -->
      <party-stats-skeleton>
        <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading party stats...') }}</loading-component>
      </party-stats-skeleton>
    </div>
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
  </div>
</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import globalPage from '../../../utils/globalPage';

  export default {
  name: 'GlobalPartyStats',
  mixins: [globalPage],
  components: {
  },
  props: {
     filters: {
      type: Object,
      required: true
    },
    gametypedefault: Array,
    defaulttimeframetype: String,
    defaulttimeframe: Array,
    advancedfiltering: Boolean,
    patreonUser: Boolean,
    urlparameters: Object,
    heroes: Object,

  },
  data(){
    return {
      loadError: null,
      isLoading: false,
      infoText: "Party win rates based on differing increments, stat types, game type, rank, and more. The hero filter allows you to see party data for games that only contained that hero.",
      partydata: null,
      cancelTokenSource: null,
      //Sending to filter
      timeframetype: null,
      timeframe: null,
      region: null,
      statfilter: null,
      herolevel: null,
      role: null,
      hero: null,
      gametype: null,
      gamemap: null,
      playerrank: null,
      herorank: null,
      rolerank: null,
      maprank: null,
      mirrormatch: 0,
      ranksource: 'hp',
      slrank: null,
      heropartysize: null,
      teamoneparty: null,
      teamtwoparty: null,
    }
  },
  created(){
    this.startFilters();

    this.getData();
  },
  mounted() {
  },
  computed: {
    isSLRank() {
      return this.ranksource === 'sl';
    },
    patchNotesUrl() {
      if (this.timeframetype !== 'minor' || !this.timeframe || this.timeframe.length !== 1) {
        return null;
      }
      const selectedVersion = this.timeframe[0];
      const match = this.filters.timeframes.find(t => t.code === selectedVersion);
      return match && match.patch_notes_url ? match.patch_notes_url : null;
    },
  },
  watch: {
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
      this.partydata = null;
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
        const response = await this.pagePost("/api/v2/global/party", {
          timeframe_type: this.timeframetype,
          timeframe: this.timeframe,
          region: this.region,
          hero_level: this.herolevel,
          hero: this.hero,
          game_type: this.gametype,
          game_map: this.gamemap,
          league_tier: this.playerrank,
          hero_league_tier: this.herorank,
          role_league_tier: this.rolerank,
          map_league_tier: this.maprank,
          mirror: this.mirrormatch,
          rank_source: this.isSLRank ? 'sl' : null,
          sl_rank: this.isSLRank ? this.slrank : null,
          teamoneparty: this.teamoneparty,
          teamtwoparty: this.teamtwoparty,
        },
        {
          cancelToken: this.cancelTokenSource.token,
        });

        if(response.data.status == "failure to validate inputs"){
          throw new Error("Failure to validate inputs");
        }
        this.partydata = response.data;
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());
      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
        }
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
      this.hero = filteredData.single.Heroes ? filteredData.single.Heroes : null;
      this.hero = this.hero ? this.heroes.find(hero => hero.id === this.hero).name : null;

      this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : null;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
      this.playerrank = filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null;
      this.herorank = filteredData.multi["HP Hero Rank"] ? Array.from(filteredData.multi["HP Hero Rank"]) : null;
      this.rolerank = filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null;
      this.maprank = filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null;
      this.mirrormatch = filteredData.single["Mirror Matches"] ? filteredData.single["Mirror Matches"] : this.mirrormatch;
      this.ranksource = filteredData.single["Rank Source"] ? filteredData.single["Rank Source"] : 'hp';
      this.slrank = this.isSLRank && filteredData.multi["SL Rank"] ? Array.from(filteredData.multi["SL Rank"]) : null;

      //this.heropartysize = filteredData.single["Hero Party Size"] ? filteredData.single["Hero Party Size"] : null;
      
      this.teamoneparty = filteredData.single["Team One Party"] ? filteredData.single["Team One Party"] : null;
      this.teamtwoparty = filteredData.single["Team Two Party"] ? filteredData.single["Team Two Party"] : null;
      

      let queryString = `?timeframe_type=${this.timeframetype}`;
      queryString += `&timeframe=${this.timeframe}`;
      queryString += `&game_type=${this.gametype}`;

      if(this.region){
        queryString += `&region=${this.region}`;
      }

      if(this.herolevel){
        queryString += `&hero_level=${this.herolevel}`;
      }

      if(this.gamemap){
        queryString += `&game_map=${this.gamemap}`;
      }

      if(this.hero){
        queryString += `&hero=${this.hero}`;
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

      if(this.teamoneparty){
        queryString += `&teamoneparty=${this.teamoneparty}`;
      }

      if(this.teamtwoparty){
        queryString += `&teamtwoparty=${this.teamtwoparty}`;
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
      this.reload();
    },
    getStackName(ally_combo, enemy_combo){
      return "temp";
    },
    getHeroID(){
      if(this.hero){
        return this.heroes.find(hero => hero.name === this.hero).id
      }
      return null;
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

      if(this.urlparameters["hero"]){
        this.hero = this.urlparameters["hero"];
      }

      if(this.urlparameters["game_map"]){
        this.gamemap = this.urlparameters["game_map"].split(',');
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

      if(this.urlparameters["teamoneparty"]){
        this.teamoneparty = this.urlparameters["teamoneparty"];
      }

      if(this.urlparameters["teamtwoparty"]){
        this.teamtwoparty = this.urlparameters["teamtwoparty"];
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

    },
  }
}
</script>
