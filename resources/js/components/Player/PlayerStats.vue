<template>
  <div class="">
    <player-page-top>
      <template #heading>
      <page-heading :heading="'Profile Data'" :battletag="battletag" :region="region" :blizzid="blizzid" :regionstring="regionsmap[region]" :isPatreon="isPatreon" :isOwner="isOwner">
    </page-heading>
</template>
    <div class="w-full">
      <filters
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


    <div v-if="data == ''" class="flex md:p-20 gap-10 mx-auto justify-center items-between">
      <div class="flex items-center">
        <span>{{ $t('No data for this player and filters') }}</span>
      </div>
    </div>
    <div v-else-if="data" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0 space-y-8">

      <panel-box>
      <div class="flex flex-col xl:flex-row gap-6">

        <!-- Player overview -->
        <player-overview-card :data="data" :battletag="battletag" :blizzid="blizzid" :region="region" :real-rank="realRank" :regionsmap="regionsmap"></player-overview-card>

        <div class="flex-1 flex flex-col gap-6 min-w-0">
          <div class="grid 2xl:grid-cols-2 gap-6">
            <!-- Win rate by role -->
            <player-roles-panel :data="data" :profile-url="profileUrl"></player-roles-panel>

            <player-party-size-panel :data="data" link-text="Party Stats" :link-href="profileUrl + '/Party'"></player-party-size-panel>
          </div>

          <player-mmr-panel :data="data" :link-href="profileUrl + '/MMR'"></player-mmr-panel>
        </div>
      </div>
      </panel-box>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="1" :mobile-override="false"></dynamic-banner-ad>

      <div class="grid xl:grid-cols-2 gap-6">
        <!-- Each card sits in its own outer panel, like the overview above -->
        <panel-box>
          <player-real-rank class="flex-1" :blizzid="blizzid" :region="region" @loaded="realRank = $event"></player-real-rank>
        </panel-box>

        <panel-box>
          <player-weekday-panel class="flex-1" :data="data" :authenticated="authenticated"></player-weekday-panel>
        </panel-box>
      </div>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="2" :mobile-override="false"></dynamic-banner-ad>

      <panel-box v-if="data.matchData" :title="$t('Recent Matches')" link-text="Match History" :link-href="profileUrl + '/Match/History'" :divider="false">
        <div>
          <game-summary-header></game-summary-header>
          <game-summary-box v-for="(item, index) in data.matchData" :key="index" :data="item" :replay-viewer-allowed="replayViewerAllowed" :analytics-cutover="analyticsCutover" :replay-download-blocked="replayDownloadBlocked"></game-summary-box>
        </div>
      </panel-box>

    </div>
    <!-- The load failed: the error page's card in place of the data -->
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <!-- The page's layout with grey blocks while it loads; the nav logo spins meanwhile -->
    <div v-else-if="isLoading || asyncLoading" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-8 md:mt-0 space-y-8">
      <!-- The cards start where the loaded ones do; the message sits on a tab of the panel above them -->
      <panel-box class="relative md:!rounded-tl-none">
        <loading-component v-if="asyncLoading" :compact="true" :tab="true" :textoverride="true">{{ $t('This is taking longer than expected. A background task is computing your results. Please be patient.') }}</loading-component>
        <loading-component v-else :compact="true" :tab="true" :textoverride="true">{{ $t('Loading data...') }}</loading-component>
        <!-- Built from the loaded cards' own parts (the same labels, bars and boxes, empty), so nothing moves when the data arrives -->
        <div class="flex flex-col xl:flex-row gap-6">
          <player-overview-skeleton :battletag="battletag" :region="region" :regionsmap="regionsmap"></player-overview-skeleton>

          <div class="flex-1 flex flex-col gap-6 min-w-0">
            <div class="grid 2xl:grid-cols-2 gap-6">
              <panel-box :inner="true" :title="$t('Role')" link-text="All Roles" :skeleton="true">
                <div class="flex-1 flex flex-col justify-between gap-3">
                  <div v-for="role in ['Bruiser', 'Healer', 'Melee Assassin', 'Ranged Assassin', 'Support', 'Tank']" :key="role" class="flex flex-col gap-1.5">
                    <span class="skeleton-text leading-[1.2] w-fit">{{ $t(role) }}<basil-icon name="arrow-small" class="text-sm ml-3"></basil-icon></span>
                    <stat-bar value="0.00" suffix="%" :hide-value="true"></stat-bar>
                  </div>
                </div>
              </panel-box>
              <player-party-size-panel :data="emptyPartyData" link-text="Party Stats" :skeleton="true"></player-party-size-panel>
            </div>
            <player-mmr-panel :data="{}" :skeleton="true"></player-mmr-panel>
          </div>
        </div>
      </panel-box>

      <div class="grid xl:grid-cols-2 gap-6">
        <!-- The rank card's shape with no rank read (its box and the "How to get your rank" button); the week days' rows stretch beside it -->
        <panel-box v-for="title in ['Storm League Rank', 'Week Day']" :key="title">
          <panel-box class="flex-1" :inner="true" :title="title">
            <template v-if="title == 'Storm League Rank'">
              <skeleton-box class="flex-1 min-h-[24.125rem] rounded-control"></skeleton-box>
              <skeleton-box class="h-[3.25rem] w-[26rem] max-w-full rounded"></skeleton-box>
            </template>
            <player-weekday-win-rates v-else class="flex-1 justify-between" :skeleton="true"></player-weekday-win-rates>
          </panel-box>
        </panel-box>
      </div>

      <panel-box :title="$t('Recent Matches')" link-text="Match History" :skeleton="true" :divider="false">
        <div>
          <game-summary-header :skeleton="true"></game-summary-header>
          <game-summary-skeleton v-for="index in 7" :key="index"></game-summary-skeleton>
        </div>
      </panel-box>
    </div>

  </div>

</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';

  export default {
    name: 'PlayerStats',
    components: {
    },
    props: {
      playerloadsetting: {
        type: [String, Boolean]
      },
      filters: Object,
      battletag: String,
      blizzid: String, 
      region: String,
      season: Number,
      regionsmap: Object,
      isPatreon: Boolean,
      patreonUser: Boolean,
      gametypedefault: Array,
      urlparameters: [Object, Array],
      replayViewerAllowed: Boolean,
      analyticsCutover: String,
      replayDownloadBlocked: Boolean,
      authenticated: Boolean,

    },
    data(){
      return {
        loadError: null,
        cancelTokenSource: null,
        isLoading: false,
        asyncLoading: false,
        data: null,
        modifiedgametype: null,
        modifiedseason: null,
        seasonselection: [],
        startdate: null,
        enddate: null,
        disableFilterInput: null,
        realRank: null,
      }
    },
    created(){
      // The filters in the URL, as filterData writes them; ?season= can be one season or a list
      const url = this.urlparameters;
      const seasons = this.$urlList(url, 'season', this.filters.seasons.map(season => season.code))?.map(Number) ?? null;
      if(seasons){
        this.seasonselection = seasons;
        this.modifiedseason = seasons;
      }

      if(this.gametypedefault && this.gametypedefault.length > 0){
        this.modifiedgametype = [...this.gametypedefault];
      }
      this.modifiedgametype = this.$urlList(url, 'game_type', this.filters.game_types_full.map(type => type.code)) || this.modifiedgametype;
    },
    mounted() {
      if(this.playerloadsetting == null || this.playerloadsetting == true || this.playerloadsetting == "true"){
        this.getData();
      }
    },
    computed: {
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
      profileUrl(){
        return `/Player/${this.battletag}/${this.blizzid}/${this.region}`;
      },
      // The party card with no games, for the skeleton: its labels and empty bars
      emptyPartyData(){
        const data = {};
        ['one', 'two', 'three', 'four', 'five'].forEach(key => { data[`stack_${key}_wins`] = 0; data[`stack_${key}_losses`] = 0; data[`stack_${key}_win_rate`] = 0; });
        return data;
      },
      isOwner(){
        if(this.battletag == "Zemill" && this.blizzid == 67280 && this.region == 1){
          return true;
        }
        return false;
      }
    },
    watch: {
    },
    methods: {
      async getData(){
        this.loadError = null;
        this.disableFilterInput = true;
        this.isLoading = true;

        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled');
        }
        const source = this.$axios.CancelToken.source();
        this.cancelTokenSource = source;

        try{
          const response = await this.$globalAsyncPost("/api/v2/player", {
            blizz_id: this.blizzid,
            region: this.region,
            battletag: this.battletag,
            game_type: this.modifiedgametype,
            season: this.modifiedseason,
            start_date: this.startdate,
            end_date: this.enddate,
          },
          {
            cancelToken: this.cancelTokenSource.token,
            onLoadStatus: (status, meta) => {
              if (meta.phase === 'polling') {
                this.asyncLoading = true;
              }
            },
          });
          this.data = response.data;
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
    },

  }
</script>