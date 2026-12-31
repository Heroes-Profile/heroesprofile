<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Talents" />

    <div class="grid gap-5 grid-cols-1">
      <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
      <page-heading scope="Global" v-if="!selectedHero && !bodyonly" :heading="'Hero Builds & Talent Stats'" :subheading="defaulttimeframe && defaulttimeframe.length ? $t('Most popular builds · Patch :patch', { patch: defaulttimeframe[0] }) : 'Most popular builds'">
      </page-heading>


    
        <div v-if="!selectedHero && !toponly" class="flex flex-col gap-6">
          <hero-selection :heroes="heroes" linkbase="/Global/Talents" subtitle="Open a hero to see talent win rates and all builds." @search="heroSearchQuery = $event" @role="heroRole = $event"></hero-selection>

          <dynamic-banner-ad :patreon-user="patreonUser" :index="3" :mobile-override="false"></dynamic-banner-ad>

          <div class="max-w-[120rem] w-full mx-auto px-4 md:px-8">
            <panel-box title="Most Popular Builds" subtitle="Latest patch, per hero and game type. Copy a build code and paste it in game chat.">
              <error-card v-if="buildsLoadError" :status="buildsLoadError.status" :message="buildsLoadError.message" @retry="buildsLoadError.retry"></error-card>
              <div v-else-if="!talentbuilddataall" class="flex flex-col gap-4">
                <loading-component :compact="true" :textoverride="true">{{ $t('Loading all talent builds...') }}</loading-component>
                <!-- Laid out at the loaded table's full width and shrunk to fit like it (scaleTableToFit), so on a phone
                     the grey rows look like the shrunk table instead of three game types squeezed together -->
                <div ref="buildsskeletonbox" class="w-full overflow-clip">
                  <div ref="buildsskeleton" class="min-w-[72rem]">
                    <table-skeleton :bare="true" :rows="10" :columns="['avatar', 'talents', 'talents', 'talents']" :mobile-columns="['avatar', 'talents', 'talents', 'talents']"></table-skeleton>
                  </div>
                </div>
              </div>
              <global-talent-builds-all v-else :heroes="filteredHeroesForTable" :talentbuilddataall="talentbuilddataall"></global-talent-builds-all>
            </panel-box>
          </div>
        </div>

        <div v-else-if="selectedHero">
          <player-page-top v-if="!bodyonly">
          <template #heading>
            <page-heading scope="Global" :heading="$heroName(selectedHero)" :subheading="'Talent data'" :portrait-desktop-only="true">
              <hero-image-wrapper :hero="selectedHero" size="heading" :includehover="false"></hero-image-wrapper>
              <!-- The hero name is the hero picker (no Heroes filter on this page) -->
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
            :key="filtersKey"
            :onFilter="filterData"
            :filters="filters"
            :isLoading="isTalentsLoading || isBuildsLoading || toploading"

            :timeframetypeinput="timeframetype"
            :timeframeinput="timeframe"
            :gametypeinput="gametype"
            :regioninput="region"
            :herolevelinput="herolevel"
            :gamemapinput="gamemap"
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
            :includegamemap="true"
            :includeplayerrank="true"
            :includeherorank="true"
            :includerolerank="true"
            :includemaprank="true"
            :includemirror="true"
            :includeranksource="true"
            :includegroupsize="true"
            :groupsizeadvanced="true"
            :groupsizemulti="true"
            :groupSizeDefaultValue="groupsize"
            :advancedfiltering="advancedfiltering"

            >
            <template #advanced>
              <!-- Up to five stats, each its own column; the picks apply with the other filters on Filter -->
              <column-chooser :filter="true" :stats="chooserStats" :max="5" note="Talent, Win rate, Confidence, Popularity and Games are always visible" @apply="pickedstats = $event"></column-chooser>
            </template>
          </filters>
        </player-page-top>

        <div v-if="talentdetaildata" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
          <patch-notes-panel v-if="patchNotesUrl" class="!max-w-none !mb-0" :version="timeframe[0]"></patch-notes-panel>
          <panel-box title="Talent stats" subtitle="Win rate, popularity and games for every talent. The best win rate on each tier is highlighted.">
            <!-- The builds are below a long talent list, on phones most of all -->
            <template #right>
              <div class="ml-auto flex flex-wrap items-center gap-6">
                <column-info :items="talentColumnInfo"></column-info>
                <custom-button v-if="talentbuilddata" color="teal" class="h-9 !py-0 text-sm font-semibold whitespace-nowrap" :alt="'Scroll To Builds'" :ignoreclick="true" @click="scrollToBuilds">{{ $t('Scroll To Builds') }}<basil-icon name="arrow" class="ml-2 rotate-90"></basil-icon></custom-button>
              </div>
            </template>
            <compact-talent-grid :talent-data="talentdetaildata" :hero="selectedHero" :stat-columns="statColumns" :layout-style="talentstatsstyle"></compact-talent-grid>
          </panel-box>
        </div>
        <div v-else-if="isTalentsLoading" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
          <!-- The collapsed Patch Notes card, so the page doesn't move when it loads -->
          <panel-box v-if="patchNotesUrl" title="Patch Notes" :skeleton="true" :divider="false" class="md:!py-4">
            <template #right>
              <span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
            </template>
          </panel-box>
          <panel-box title="Talent stats" subtitle="Win rate, popularity and games for every talent. The best win rate on each tier is highlighted." :skeleton="true" class="relative md:!rounded-tl-none">
            <template #right>
              <div class="ml-auto"><column-info :skeleton="true"></column-info></div>
            </template>
            <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading talent stats...') }}</loading-component>
            <compact-talent-grid :skeleton="true" :layout-style="talentstatsstyle"></compact-talent-grid>
          </panel-box>
        </div>
        <div v-else-if="loadError" class="max-w-[120rem] w-full mx-auto px-4 md:px-8">
          <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
        </div>

        <dynamic-banner-ad :patreon-user="patreonUser" :index="4" :mobile-override="false" ref="dynamicAddPlacement"></dynamic-banner-ad>


        <div v-if="talentbuilddata" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 mt-6">
          <panel-box id="builds" title="Talent builds" subtitle="Copy a build code and paste it in game chat." class="scroll-mt-4">
            <template #right>
              <!-- What the columns mean, beside Build type and level with its box; self-end sits both on the subtitle line so the label doesn't make the header taller -->
              <div class="ml-auto self-end flex flex-wrap items-end gap-4 max-sm:w-full">
                <talent-builds-column-info class="max-md:hidden" :hero-win-rate="heroWinRate" button-class="h-10"></talent-builds-column-info>
                <div class="w-full sm:w-[11rem]">
                  <single-select-filter :values="buildtypes" :text="'Build type'" :compact="true" :nosearch="true" :disabledeselectfilters="true" :defaultValue="talentbuildtype" @input-changed="buildtypechange"></single-select-filter>
                </div>
              </div>
            </template>
            <global-talent-builds-section :talentbuilddata="talentbuilddata" :buildtype="talentbuildtype" :stat-columns="statColumns" :hero-win-rate="heroWinRate" :column-info="false"></global-talent-builds-section>
            <div class="flex flex-wrap items-center justify-between gap-4">
              <span class="text-sm text-subtext">{{ $t('Want something else? Make your own build in the Talent Builder.') }}</span>
              <custom-button :href="talentBuilderUrl()" :text="'Open Talent Builder'" :alt="'Open Talent Builder'" color="teal" :targetblank="true"></custom-button>
            </div>
          </panel-box>
        </div>
        <div v-else-if="buildsLoadError" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 mt-6">
          <error-card :status="buildsLoadError.status" :message="buildsLoadError.message" @retry="buildsLoadError.retry"></error-card>
        </div>

        <!-- The loaded card in grey: the table from md up, a card per build on phones; the message on its tab -->
        <div v-else-if="isBuildsLoading" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 mt-6">
          <panel-box title="Talent builds" subtitle="Copy a build code and paste it in game chat." :skeleton="true" class="relative md:!rounded-tl-none">
            <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading talent builds...') }}</loading-component>
            <table-skeleton class="max-md:hidden" :bare="true" :rows="7" :columns="['talentrow', 'stat', 'stat', 'code']"></table-skeleton>
            <div class="md:hidden flex flex-col gap-2">
              <div v-for="row in 5" :key="row" class="rounded-control bg-surface-1 p-3 flex flex-col gap-3">
                <div class="flex gap-1.5 overflow-clip"><skeleton-box v-for="talent in 7" :key="talent" class="w-[2.625rem] h-[2.625rem] shrink-0 rounded-lg"></skeleton-box></div>
                <div class="grid grid-cols-3 gap-2">
                  <span v-for="stat in 3" :key="stat" class="flex flex-col gap-1"><skeleton-box class="h-3 w-12"></skeleton-box><skeleton-box class="h-4 w-16"></skeleton-box></span>
                </div>
                <skeleton-box class="h-8 w-40 rounded"></skeleton-box>
              </div>
            </div>
          </panel-box>
        </div>
      </div>
  </div>
</div>
</template>

<script>
  import CompactTalentGrid from './CompactTalentGrid.vue';
  import { scaleTableToFit } from '../../../utils/scaleTable';
  import { TALENT_TIERS, talentLevels } from '../../../utils/talentLevels';
  import globalPage from '../../../utils/globalPage';

  export default {
    name: 'GlobalTalentsStats',
    mixins: [globalPage],
    components: {
      CompactTalentGrid,
    },
    props: {
      filters: Object,
      inputhero: Object,
      heroes: Array,
      gametypedefault: Array,
      defaulttimeframetype: String,
      defaulttimeframe: Array,
      defaultbuildtype: String,
      talentimages: Object,
      advancedfiltering: Boolean,
      talentstatsstyle: { type: String, default: null },
      patreonUser: Boolean,
      urlparameters: Object,
      initialtalentdata: { type: [Object, Array], default: null },
      initialbuilddata: { type: [Object, Array], default: null },
    },
    data(){
      return {
        loadError: null,
        buildsLoadError: null,
       isTalentsLoading: false,
       isBuildsLoading: false,
       cancelTalentsTokenSource: null,
       cancelBuildsTokenSource: null,
       infoText: "Talent win rates and Talent Builds based on patches, hero, hero level, game type, game map, or Rank.",
       selectedHero: null,
       talentdetaildata: null,
       talentbuilddata: null,
       talentbuilddataall: null,
       heroSearchQuery: "",
       heroRole: 'All',

      //Sending to filter
       timeframetype: null,
       timeframe: null,
       region: null,
       // Stat columns (codes), up to 5; pickedstats is the Stats box's ticks until Filter applies them
       statfilters: [],
       pickedstats: null,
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
       groupsize: [],
       ranksource: 'hp',
       slrank: null,
       talentbuildtype: "Popular",
       tablewidth: null,
       filtersKey: 0,
     }
   },
   created(){
    this.startFilters();
    this.preloadTalentImages(this.inputhero);
    

    if(this.inputhero){
      this.selectedHero = this.inputhero;
      // Server hands over the cached default view so it renders without the API round trip.
      if(this.initialtalentdata){
        this.talentdetaildata = this.initialtalentdata;
      }else{
        this.getTalentData();
      }
      if(this.initialbuilddata){
        this.talentbuilddata = this.initialbuilddata;
      }else{
        this.getTalentBuildData();
      }
    }
   },
    mounted() {
      if (this.$refs.buildsskeleton) {
        scaleTableToFit(this.$refs.buildsskeleton, this.$refs.buildsskeletonbox);
      }
      if (!this.onBoard) {
        window.addEventListener('popstate', this.restoreHistoryState);
        // Back and Forward are handled here, so app.js doesn't reload the page for them
        window.handlesHistory = true;
        history.replaceState(this.historyState(), '');
      }
      if(!this.inputhero){
        this.getTalentBuildDataAll();
      }
    },
    beforeUnmount() {
      if (!this.onBoard) {
        window.removeEventListener('popstate', this.restoreHistoryState);
        window.handlesHistory = false;
      }
    },
    computed: {
      // Unique Lvl N is named by the level the hero gets that tier at (Chromie's are earlier); the codes stay the same
      buildtypes() {
        const levels = talentLevels(this.selectedHero);
        return [
          { code: 'Popular', name: 'Popular' },
          { code: 'HP Algorithm', name: 'HP Algorithm' },
          ...TALENT_TIERS.map((tier, index) => ({ code: 'Unique Lvl ' + tier, name: 'Unique Lvl ' + tier, label: this.$t('Unique Lvl :level', { level: levels[index] }) })),
        ];
      },
      // What the talent table's columns mean (column-info by the Talent stats title)
      talentColumnInfo() {
        return [
          { title: this.$t('Change'), text: this.$t('How many points the talent\'s win rate moved since the previous patch.') },
          { title: this.$t('Confidence'), text: this.$t('The ± figure is the 95% confidence range of the win rate: the talent\'s true win rate is very likely within that many points of the one shown. Fewer games mean a wider range.') },
          { title: this.$t('Popularity'), text: this.$t('How often the talent was picked, out of every game that reached its level.') },
          ...(this.statColumns.length ? [{ title: this.$t('Stats'), text: this.$t('The stats picked in the Stats filter, each the average per game in games where the talent was picked, such as kills or hero damage in one game.') }] : []),
        ];
      },
      chooserStats() {
        return this.filters.stat_filter
          .filter(stat => stat.code !== 'win_rate')
          .map(stat => ({ name: `Avg ${stat.name}`, value: stat.code, selected: (this.pickedstats ?? this.statfilters).includes(stat.code) }));
      },
      // The picked stats as table columns, the response's stat_<code> fields
      statColumns() {
        return this.statfilters.map(code => ({
          key: `stat_${code}`,
          label: this.filters.stat_filter.find(stat => stat.code === code)?.name || code,
        }));
      },
      isSLRank() {
        return this.ranksource === 'sl';
      },
      groupSizeActive(){
        // `All`, or every size picked, is the unfiltered data rather than a stack size.
        const selected = Array.isArray(this.groupsize) ? this.groupsize : (this.groupsize ? [this.groupsize] : []);
        const allSizes = ["Solo", "Duo", "3 Players", "4 Players", "5 Players"];
        return selected.length > 0 && !selected.includes("All") && !allSizes.every(size => selected.includes(size));
      },
      filteredHeroesForTable() {
        const q = this.heroSearchQuery.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
        return this.heroes.filter(h => (this.heroRole === 'All' || h.new_role === this.heroRole)
          && (!q || [h.name, this.$heroName(h)].some(name => name.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().includes(q))));
      },
      // The hero's win rate in these filters: every game has one level 1 talent, so level 1's talents cover them all
      heroWinRate() {
        const talents = this.talentdetaildata?.[1] || [];
        const games = talents.reduce((sum, talent) => sum + (Number(talent.games_played) || 0), 0);
        if (!games) return null;
        return talents.reduce((sum, talent) => sum + (Number(talent.win_rate) || 0) * (Number(talent.games_played) || 0), 0) / games;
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
        this.timeframe = this.defaulttimeframe;
        this.gametype = this.gametypedefault;
        this.talentbuildtype = this.defaultbuildtype;
        this.timeframetype = this.defaulttimeframetype;

        if(this.urlparameters){
          this.setURLParameters();
        }
      },
      reload() {
        this.talentdetaildata = null;
        this.talentbuilddata = null;
        this.getTalentData();
        this.getTalentBuildData();
      },
      // The Talent stats panel's link down to the builds
      scrollToBuilds() {
        this.showPart(this.$el.querySelector('#builds'));
      },
      clickedHero(hero) {
        // On the board its top has the hero, and passes it back
        if (this.bodyonly) {
          this.boardPick?.({ hero: hero.name });
          return;
        }
        this.selectedHero = hero;
        this.talentdetaildata = null;
        this.talentbuilddata = null;
        this.preloadTalentImages(hero);

        // Update document title dynamically
        this.pageTitle(`${this.selectedHero.name} Talent Stats & Builds | Heroes Profile`);

        let basePath = '/Global/Talents';
        this.pageUrl(`${basePath}/${this.selectedHero.name}`, this.historyState());
        Promise.allSettled([
          this.getTalentData(),
          this.getTalentBuildData(),
          ]).then(results => {
        });

   
      },
      async getTalentData(){
        if (this.noLoad) {
          return;
        }
        this.loadError = null;
        this.isTalentsLoading = true;

        if (this.cancelTalentsTokenSource) {
          this.cancelTalentsTokenSource.cancel('Request canceled');
        }
        this.cancelTalentsTokenSource = this.$axios.CancelToken.source();
        // Read back, as Vue wraps it: the raw one never equals it
        const source = this.cancelTalentsTokenSource;

        try{
          const response = await this.pagePost("/api/v1/global/talents", {
            hero: this.selectedHero.name,
            timeframe_type: this.timeframetype,
            timeframe: this.timeframe,
            region: this.region,
            statfilters: this.statfilters.length ? this.statfilters : null,
            hero_level: this.herolevel,
            game_type: this.gametype,
            game_map: this.gamemap,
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
            cancelToken: source.token,
          });
          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          this.talentdetaildata = response.data;

        }catch(error){
          if (this.cancelTalentsTokenSource === source) {
            this.loadError = this.$loadError(error, () => this.getTalentData());
          }
        }finally {
          // A newer request has taken over: its loading state isn't this one's to clear
          if (this.cancelTalentsTokenSource === source) {
            this.cancelTalentsTokenSource = null;
            this.isTalentsLoading = false;
          }
        }
      },
      
      async getTalentBuildData(){
        if (this.noLoad) {
          return;
        }
        this.buildsLoadError = null;
        this.isBuildsLoading = true;

        if (this.cancelBuildsTokenSource) {
          this.cancelBuildsTokenSource.cancel('Request canceled');
        }
        this.cancelBuildsTokenSource = this.$axios.CancelToken.source();
        const source = this.cancelBuildsTokenSource;

        try{
          const response = await this.pagePost("/api/v1/global/talents/build", {
            hero: this.selectedHero.name,
            timeframe_type: this.timeframetype,
            timeframe: this.timeframe,
            region: this.region,
            statfilters: this.statfilters.length ? this.statfilters : null,
            hero_level: this.herolevel,
            game_type: this.gametype,
            game_map: this.gamemap,
            league_tier: this.playerrank,
            hero_league_tier: this.herorank,
            role_league_tier: this.rolerank,
            map_league_tier: this.maprank,
            mirror: this.mirrormatch,
            groupsize: this.groupsize,
            talentbuildtype: this.talentbuildtype,
            rank_source: this.isSLRank ? 'sl' : null,
            sl_rank: this.isSLRank ? this.slrank : null,
          },
          {
            cancelToken: source.token,
          });

          
          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          
          this.talentbuilddata = response.data;

        }catch(error){
          if (this.cancelBuildsTokenSource === source) {
            this.buildsLoadError = this.$loadError(error, () => this.getTalentBuildData());
          }
        }finally {
          if (this.cancelBuildsTokenSource === source) {
            this.cancelBuildsTokenSource = null;
            this.isBuildsLoading = false;
          }
        }
      },

      async getTalentBuildDataAll(){
        if (this.noLoad) {
          return;
        }
        this.buildsLoadError = null;
        this.isBuildsLoading = true;

        if (this.cancelBuildsTokenSource) {
          this.cancelBuildsTokenSource.cancel('Request canceled');
        }
        this.cancelBuildsTokenSource = this.$axios.CancelToken.source();
        const source = this.cancelBuildsTokenSource;

        try{
          const response = await this.pagePost("/api/v1/global/talents/build/all", {},
          {
            cancelToken: source.token,
          });

          
          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          
          this.talentbuilddataall = response.data;

        }catch(error){
          if (this.cancelBuildsTokenSource === source) {
            this.buildsLoadError = this.$loadError(error, () => this.getTalentBuildDataAll());
          }
        }finally {
          if (this.cancelBuildsTokenSource === source) {
            this.cancelBuildsTokenSource = null;
            this.isBuildsLoading = false;
          }
        }
      },


      cancelAxiosRequest() {
        // The one that has finished has no token left
        this.cancelTalentsTokenSource?.cancel('Request canceled by user');
        this.cancelBuildsTokenSource?.cancel('Request canceled by user');
      },
      filterData(filteredData){
        // The Stats box's picks take effect with the other filters
        if (this.pickedstats) {
          this.statfilters = this.pickedstats;
          this.pickedstats = null;
        }
        const heroId = filteredData.single.Heroes;
        if (heroId && heroId !== this.selectedHero.id) {
          this.selectedHero = this.heroes.find(hero => hero.id === heroId) || this.selectedHero;
          this.preloadTalentImages(this.selectedHero);
          this.pageTitle(`${this.selectedHero.name} Talent Stats & Builds | Heroes Profile`);
          this.pageUrl(`/Global/Talents/${this.selectedHero.name}${this.pageSearch()}`);
        }
        this.timeframetype = filteredData.single["Timeframe Type"] ? filteredData.single["Timeframe Type"] : this.timeframetype;
        this.timeframe = filteredData.multi.Timeframes ? Array.from(filteredData.multi.Timeframes): this.defaulttimeframe;
        this.region = filteredData.multi.Regions ? [...Array.from(filteredData.multi.Regions)] : null;
        this.herolevel = filteredData.multi["Hero Level"] ? Array.from(filteredData.multi["Hero Level"]) : null;
        this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : null;
        this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
        this.playerrank = filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null;
        this.herorank = filteredData.multi["HP Hero Rank"] ? Array.from(filteredData.multi["HP Hero Rank"]) : null;
        this.rolerank = filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null;
        this.maprank = filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null;
        this.mirrormatch = filteredData.single["Mirror Matches"] ? filteredData.single["Mirror Matches"] : this.mirrormatch;
        this.groupsize = filteredData.multi["Group Size"] ? Array.from(filteredData.multi["Group Size"]) : [];
        this.talentbuildtype = filteredData.single["Talent Build Type"] ? filteredData.single["Talent Build Type"] : this.defaultbuildtype;
        this.ranksource = filteredData.single["Rank Source"] ? filteredData.single["Rank Source"] : 'hp';
        this.slrank = this.isSLRank && filteredData.multi["SL Rank"] ? Array.from(filteredData.multi["SL Rank"]) : null;

        this.talentbuilddataall = null;
        this.updateQueryString();
        this.reload();
      },
      // The chooser closed: fetch the picked stats if they changed
      buildtypechange(eventPayload){
        this.talentbuildtype = eventPayload.value;
        this.talentbuilddata  = null;

        this.updateQueryString();
        this.getTalentBuildData();
      },
      // The Builder takes the same filters, so they come along
      talentBuilderUrl(){
        return `/Global/Talents/Builder/${this.selectedHero.name}${this.pageSearch()}`;
      },
      updateQueryString(path = window.location.pathname){
        let queryString = `?timeframe_type=${this.timeframetype}`;

        if(this.timeframe){
          queryString += `&timeframe=${this.timeframe}`;
        }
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

        if(this.statfilters.length){
          queryString += `&statfilters=${this.statfilters.join(',')}`;
        }
        queryString += `&build_type=${this.talentbuildtype}`;
        queryString += `&mirror=${this.mirrormatch}`;

        this.pageUrl(`${path}${queryString}`, this.historyState());
      },
      // Saved with each history entry so back/forward can put the page back without a reload.
      historyState(){
        return JSON.parse(JSON.stringify({
          hero: this.selectedHero ? this.selectedHero.name : null,
          timeframetype: this.timeframetype,
          timeframe: this.timeframe,
          region: this.region,
          statfilters: this.statfilters,
          herolevel: this.herolevel,
          gametype: this.gametype,
          gamemap: this.gamemap,
          playerrank: this.playerrank,
          herorank: this.herorank,
          rolerank: this.rolerank,
          maprank: this.maprank,
          mirrormatch: this.mirrormatch,
          groupsize: this.groupsize,
          ranksource: this.ranksource,
          slrank: this.slrank,
          talentbuildtype: this.talentbuildtype,
        }));
      },
      restoreHistoryState(event){
        const state = event.state;
        if(!state){
          window.location.reload();
          return;
        }

        this.timeframetype = state.timeframetype;
        this.timeframe = state.timeframe;
        this.region = state.region;
        this.statfilters = state.statfilters || [];
        this.herolevel = state.herolevel;
        this.gametype = state.gametype;
        this.gamemap = state.gamemap;
        this.playerrank = state.playerrank;
        this.herorank = state.herorank;
        this.rolerank = state.rolerank;
        this.maprank = state.maprank;
        this.mirrormatch = state.mirrormatch;
        this.groupsize = state.groupsize || [];
        this.ranksource = state.ranksource || 'hp';
        this.slrank = state.slrank || null;
        this.talentbuildtype = state.talentbuildtype;
        this.selectedHero = state.hero ? this.heroes.find(hero => hero.name === state.hero) : null;

        this.talentdetaildata = null;
        this.talentbuilddata = null;
        this.filtersKey++;

        if(this.selectedHero){
          this.pageTitle(`${this.selectedHero.name} Talent Stats & Builds | Heroes Profile`);
          this.preloadTalentImages(this.selectedHero);
          this.getTalentData();
          this.getTalentBuildData();
        }else{
          this.pageTitle('Talent Stats & Builds | Heroes Profile');
          if(!this.talentbuilddataall){
            this.getTalentBuildDataAll();
          }
        }
      },
      preloadTalentImages(hero) {
        if(hero){
          this.talentimages?.[hero.name]?.forEach((image) => {
            const img = new Image();
            img.src = image;
          });
        }
      },
      redirectChangeHero(){
        window.location.href = "/Global/Talents";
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

        // Old links carry one `statfilter`
        const statCodes = this.urlparameters["statfilters"] ? this.urlparameters["statfilters"].split(',') : (this.urlparameters["statfilter"] ? [this.urlparameters["statfilter"]] : []);
        this.statfilters = statCodes.filter(code => code !== 'win_rate' && this.filters.stat_filter.some(stat => stat.code === code)).slice(0, 5);
        
        if(this.urlparameters["hero_level"]){
          this.herolevel = this.urlparameters["hero_level"].split(',');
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


        if (this.urlparameters["build_type"]) {
          this.talentbuildtype = this.urlparameters["build_type"];
        }

        if (this.urlparameters["mirror"]) {
          this.mirrormatch = this.urlparameters["mirror"];
        }

        if (this.urlparameters["group_size"]) {
          this.groupsize = this.urlparameters["group_size"].split(',');
        }

        if (this.urlparameters["rank_source"]) {
          this.ranksource = this.urlparameters["rank_source"];
        }

        if (this.isSLRank) {
          this.gametype = ['sl'];
          this.groupsize = [];
        }

        if (this.urlparameters["sl_rank"] && this.isSLRank) {
          this.slrank = this.urlparameters["sl_rank"].split(',');
        }
      },
      handleInputChange(eventPayload){
        if(eventPayload.value != ""){
          this.selectedHero = this.heroes.find(hero => hero.id === eventPayload.value);
          this.preloadTalentImages(this.selectedHero);

          // Update document title dynamically
          this.pageTitle(`${this.selectedHero.name} Talent Stats & Builds | Heroes Profile`);

          this.updateQueryString(`/Global/Talents/${this.selectedHero.name}`);

          this.talentdetaildata = null;
          this.talentbuilddata = null;

          //Have to use setTimeout to make this occur on next tic to allow header info/text to update properly.  
          setTimeout(() => {
              Promise.allSettled([
                  this.getTalentData(),
                  this.getTalentBuildData(),
              ]).then(results => {
              });
          }, 0);

        }

      },
    }
  }
</script>
