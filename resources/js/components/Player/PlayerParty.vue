<template>
  <div>
    <player-page-top v-if="!bodyonly">
      <template #heading>
      <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
      <page-heading :heading="'Party Statistics'"  :battletag="battletag" :region="region" :blizzid="blizzid" :regionstring="regionsmap[region]" :isPatreon="isPatreon" :isOwner="isOwner"></page-heading>
      </template>
      <div class="w-full">
      <filters
        :onFilter="filterData"
        :filters="filters"
        :isLoading="isLoading"
        :gametypedefault="gametype"
        :heroinput="hero"
        :includehero="true"
        :includegamemap="true"
        :gamemapinput="gamemap"
        :includegametypefull="true"
        :includemultiseason="true"
        :defaultseasons="season"
        :includegamedaterange="true"
        :hideadvancedfilteringbutton="true"
        >
      </filters>
      </div>
    </player-page-top>


    <div v-if="partydata" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <party-stats-display :partydata="partydata" mode="player"></party-stats-display>
    </div>
    <!-- The same layout in grey, the message on a tab of the first panel -->
    <div v-else-if="isLoading || asyncLoading" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <party-stats-skeleton mode="player">
        <loading-component v-if="asyncLoading" :compact="true" :tab="true" :textoverride="true">{{ $t('This is taking longer than expected. A background task is computing your results. Please be patient.') }}</loading-component>
        <loading-component v-else :compact="true" :tab="true" :textoverride="true">{{ $t('Loading party stats...') }}</loading-component>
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
import pageBody from '../../utils/pageBody';
export default {
  name: 'PlayerParty',
  mixins: [pageBody],
  components: {
  },
  props: {
    filters: {
      type: Object,
      required: true
    },
    playerloadsetting: {
      type: [String, Boolean]
    },
    battletag: String,
    blizzid: String,
    region: String,
    gametypedefault: Array,
    regionsmap: Object,
    isPatreon: Boolean,
    patreonUser: Boolean,
    urlparameters: [Object, Array],
  },
  data(){
    return {
      loadError: null,
      isLoading: false,
      asyncLoading: false,
      infoText: "Win rates for " + this.battletag + " by party setup, comparing the groups on their team against the groups they played against",
      partydata: null,
      cancelTokenSource: null,

      hero: null,
      gametype: null,
      gamemap: null,
      season: null,
      startdate: null,
      enddate: null,
    }
  },
  created(){
    // The filters in the URL, as filterData writes them (?hero= by name also comes from the hero page's party size panel)
    const url = this.urlparameters;
    this.gametype = this.$urlList(url, 'game_type', this.filters.game_types_full.map(type => type.code)) || this.gametypedefault;
    this.hero = this.filters.heroes.find(item => item.name === this.$urlValue(url, 'hero'))?.code ?? null;
    this.gamemap = this.$urlList(url, 'map', this.filters.game_maps.map(map => map.code));
    this.season = this.$urlList(url, 'season', this.filters.seasons.map(season => season.code))?.map(Number) ?? null;
  },
  mounted() {
    if(this.playerloadsetting == null || this.playerloadsetting == true || this.playerloadsetting == "true"){
      this.getData();
    }
  },
  computed: {
    isOwner(){
      if(this.battletag == "Zemill" && this.blizzid == 67280 && this.region == 1){
        return true;
      }
      return false;
    },
  },
  methods: {
    async getData(){
      this.loadError = null;
      this.isLoading = true;

      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;

      try {
        const response = await this.pagePost(
          "/api/v2/player/party",
          {
            blizz_id: this.blizzid,
            region: this.region,
            game_type: this.gametype,
            season: this.season,
            start_date: this.startdate,
            end_date: this.enddate,
            hero: this.hero,
            game_map: this.gamemap,
            own_party: 1,
          },
          {
            cancelToken: this.cancelTokenSource.token,
            onLoadStatus: (status, meta) => {
              if (meta.phase === 'polling') {
                this.asyncLoading = true;
              }
            },
          }
        );

        if(response.data.status == "failure to validate inputs"){
          throw new Error("Failure to validate inputs");
        }
        this.partydata = response.data;
      } catch(error) {
        this.loadError = this.$loadError(error, () => this.getData());
      } finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
          this.asyncLoading = false;
        }
      }
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    filterData(filteredData){
      this.hero = filteredData.single["Heroes"] ? filteredData.single["Heroes"] : null;
      this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : this.gametype;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
      this.season = filteredData.multi.Season ? Array.from(filteredData.multi.Season) : null;
      this.startdate = filteredData.single["From Date"] || null;
      this.enddate = filteredData.single["To Date"] || null;
      this.$setFilterUrl({ game_type: this.gametype, hero: this.filters.heroes.find(hero => hero.code === this.hero)?.name, map: this.gamemap, season: this.season });

      this.partydata = null;
      this.getData();
    },
  }
}
</script>
