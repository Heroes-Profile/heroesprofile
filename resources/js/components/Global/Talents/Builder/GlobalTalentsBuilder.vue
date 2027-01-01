<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Talent Builder" />
    <page-heading scope="Global" v-if="!selectedHero && !bodyonly" :heading="'Talent Calculator & Builder'" :subheading="'Talent calculator & builder'"></page-heading>

    <div v-if="!selectedHero">
      <hero-selection v-if="!toponly" :heroes="heroes"></hero-selection>
    </div>

    <div v-else>
      <!-- The hero on the left, its name the hero picker, the filters in their card beside it, as on the draft page -->
      <player-page-top v-if="!bodyonly">
        <template #heading>
          <page-heading scope="Global" :heading="$heroName(selectedHero)" :subheading="'Talent calculator & builder'" :portrait-desktop-only="true">
            <hero-image-wrapper :hero="selectedHero" size="heading" :includehover="false"></hero-image-wrapper>
            <!-- The hero name is the hero picker (no Heroes filter on this page) -->
            <template #headingText>
              <hero-heading-select :heroes="heroes" :value="selectedHero.id" textclass="" @hero-changed="heroPicked($event)"></hero-heading-select>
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
          :heroinput="selectedHero.id"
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
          :includegroupsize="true"
          :groupsizeadvanced="true"
          :groupsizemulti="true"
          :groupSizeDefaultValue="groupsize"
          :includeranksource="true"
          :advancedfiltering="advancedfiltering"
          >
        </filters>
      </player-page-top>

      <div v-if="!toponly" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
        <patch-notes-panel v-if="patchNotesUrl" class="!max-w-none !mb-0" :version="timeframe[0]"></patch-notes-panel>

        <!-- The diagram and reset on the left, how the builder loads and lays out on the right -->
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex flex-wrap items-center gap-4 max-sm:w-full">
            <button type="button" :disabled="!paths || !paths.length" class="flex items-center justify-between gap-4 h-[3.125rem] w-full sm:w-[26rem] px-4 rounded bg-surface-3 text-lg disabled:opacity-50" @click="pathsOpen = !pathsOpen">
              <span class="truncate">{{ $t('Alluvial diagram') }}<template v-if="paths && paths.length"> · {{ $t(':count builds', { count: paths.length.toLocaleString('en-US') }) }}</template></span>
              <basil-icon name="arrow-small" :class="['shrink-0 transition-transform', pathsOpen ? '-rotate-90' : 'rotate-90']"></basil-icon>
            </button>
            <custom-button class="max-sm:w-full" :text="'Reset talent data'" :alt="'Reset talent data'" :ignoreclick="true" @click="resetTalentData"></custom-button>
          </div>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-subtext">
            <span class="flex items-center gap-2">{{ $t('Load') }}<tab-button :small="true" :dark="true" :tabs="[{ key: 'auto', text: 'Auto' }, { key: 'filter', text: 'On filter' }]" :overridedefaultside="localLoad" :ignoreclick="true" @tab-click="loadStyleSelected"></tab-button></span>
            <span v-if="!isMobile" class="flex items-center gap-2">{{ $t('Layout') }}<tab-button :small="true" :dark="true" :tabs="[{ key: 'vertical', text: 'Vertical' }, { key: 'horizontal', text: 'Horizontal' }]" :overridedefaultside="effectiveStyle" :ignoreclick="true" @tab-click="layoutStyleSelected"></tab-button></span>
          </div>
        </div>

        <talent-build-paths v-if="pathsOpen && data && paths && paths.length" :data="data" :paths="paths" :hero="selectedHero"></talent-build-paths>

        <error-card v-if="loadError && !isLoading" :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>

        <!-- First load: the two cards in grey -->
        <div v-else-if="!data" class="grid xl:grid-cols-[minmax(0,1fr)_35rem] gap-6 xl:gap-8 items-start">
          <panel-box title="Pick talents" subtitle="Stats update for builds that match your picks. Greyed talents have no games with this build." :skeleton="true" :divider="false" class="relative md:!rounded-tl-none">
            <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading talents...') }}</loading-component>
            <talent-builder-skeleton piece="pick" :hero="selectedHero" :horizontal="effectiveStyle === 'horizontal'"></talent-builder-skeleton>
          </panel-box>
          <panel-box title="Selected build" :skeleton="true" :divider="false" class="border-t-4 border-teal">
            <template #title>
              <round-image class="text-base" size="small" icon="fas fa-info" title="info"></round-image>
            </template>
            <talent-builder-skeleton piece="selected" :hero="selectedHero"></talent-builder-skeleton>
            <span class="btn w-full text-center font-semibold skeleton-text"><span class="btn-label">{{ $t('Find matching replays') }}</span></span>
          </panel-box>
        </div>

        <!-- While a pick reloads the stats, the cards stay and fade, with the message on the first card's tab -->
        <div v-else class="grid xl:grid-cols-[minmax(0,1fr)_35rem] gap-6 xl:gap-8 items-start">
          <panel-box title="Pick talents" subtitle="Stats update for builds that match your picks. Greyed talents have no games with this build." :divider="false" :class="{ 'relative md:!rounded-tl-none': isLoading }">
            <template #right>
              <label class="ml-auto flex items-center gap-2 text-sm text-subtext cursor-pointer">
                <input type="checkbox" class="form-checkbox" :checked="localWinRates" @change="winRatesSelected($event.target.checked)">{{ $t('Always show win rates') }}
              </label>
            </template>
            <template v-if="isLoading">
              <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading talents...') }}</loading-component>
            </template>
            <div :class="['transition-opacity', effectiveStyle === 'horizontal' ? 'overflow-x-auto' : '', { 'opacity-60 pointer-events-none': isLoading }]">
              <div :class="effectiveStyle === 'horizontal' ? 'grid grid-cols-[repeat(7,minmax(7rem,1fr))] gap-2 items-start' : 'flex flex-col gap-2.5'">
                <talent-builder-column v-for="level in LEVEL_NUMBERS" :key="level" :data="data[String(level)]" :level="level" :hero="selectedHero" :clickedData="clickedData" :horizontal="effectiveStyle === 'horizontal'" :reserve-stats="true" :loading-dots="isLoading ? loadingDots : 0" @talent-clicked="talentClicked" @clear="removeLevelSelections"></talent-builder-column>
              </div>
            </div>
          </panel-box>

          <panel-box title="Selected build" :divider="false" :class="['border-t-4 border-teal transition-opacity', { 'opacity-60 pointer-events-none': isLoading }]">
            <template #title>
              <round-image class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                <p class="font-normal">{{ $t('Build win rate and how many players have played that exact build. Win rate for builds to level 20 are inflated because teams that make it to level 20 win more. Therefore it is not an accurate representation of a builds viabllity. See table below for that calculation') }}</p>
              </round-image>
            </template>

            <talent-builder-summary :build="builddata" :picks="clickedData" :hero="selectedHero"></talent-builder-summary>

            <custom-button v-if="pickedCount" class="w-full font-semibold" color="teal" :text="'Find matching replays'" :alt="'Find matching replays'" :ignoreclick="true" @click="findReplays"></custom-button>
            <span v-else class="btn bg-teal w-full text-center font-semibold opacity-50 cursor-not-allowed" :title="$t('Pick a talent first')"><span class="btn-label">{{ $t('Find matching replays') }}</span></span>
            <custom-button v-if="pickedCount" class="w-full font-semibold" :text="'Show build combinations'" :alt="'Show build combinations'" :ignoreclick="true" @click="showBuildCombinations"></custom-button>
            <span v-else class="btn w-full text-center font-semibold opacity-50 cursor-not-allowed" :title="$t('Pick a talent first')"><span class="btn-label">{{ $t('Show build combinations') }}</span></span>

            <!-- The talent most games took on each open level -->
            <div v-if="suggestions.length" class="flex flex-col gap-2 pt-4 border-t border-surface-3">
              <h3 class="text-lg font-semibold">{{ $t('Most played from here') }}</h3>
              <p class="text-sm text-subtext mb-1">{{ $t('The talent most games took on each open level.') }}</p>
              <talent-builder-suggestions :items="suggestions" :pickable="true" @pick="talentClicked($event.talent, 0, $event.level)"></talent-builder-suggestions>
            </div>
          </panel-box>
        </div>

        <!-- Every full build that has the picked talents, from the paths each load already returns -->
        <panel-box v-if="showCombinations && pickedCount" id="build-combinations" :class="['scroll-mt-4 transition-opacity', { 'opacity-60 pointer-events-none': isLoading }]" title="Build combinations" :subtitle="combinationsSubtitle" :divider="false">
          <template #right>
            <div v-if="combinations.length" class="ml-auto self-end max-md:hidden"><talent-builds-column-info :raw-win-rate="true"></talent-builds-column-info></div>
          </template>
          <p v-if="!combinations.length" class="text-subtext">{{ $t('No full builds match these talents.') }}</p>
          <global-talent-builds-section v-else :talentbuilddata="combinations" :column-info="false" :raw-win-rate="true" :ads="true" :patreon-user="patreonUser"></global-talent-builds-section>
        </panel-box>

        <panel-box v-if="showReplayList" id="matching-replays" :class="['scroll-mt-4', { 'relative md:!rounded-tl-none': replaysLoading }]" title="Matching replays" :subtitle="replaysSubtitle" :skeleton="replaysLoading" :divider="false">
          <template #title>
            <round-image class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
              <p class="font-normal">{{ $t('Possible Replays do not take into account Hero Level, Player Rank, Hero Rank, Role Rank, or Mirror Match Filter options') }}</p>
            </round-image>
          </template>
          <template v-if="replaysLoading">
            <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading replays...') }}</loading-component>
            <div class="overflow-hidden">
              <table-skeleton class="min-w-[44rem]" :bare="true" :rows="REPLAYS_PER_PAGE" :columns="['text', 'talentrow', 'stat', 'stat']" :widths="['16%', 'minmax(0, 1fr)', '9%', '9%']" :dense="true"></table-skeleton>
            </div>
            <!-- The count and page numbers under the table -->
            <div class="flex flex-wrap items-center justify-between gap-4">
              <span class="text-sm skeleton-text">{{ $t('Showing :from–:to of :total replays', { from: 1, to: REPLAYS_PER_PAGE, total: 50 }) }}</span>
              <skeleton-box class="h-[2.375rem] w-[17rem] max-w-full rounded"></skeleton-box>
            </div>
          </template>
          <talent-builder-replays v-else :replays="replays"></talent-builder-replays>
        </panel-box>
      </div>
    </div>
  </div>
</template>

<script>
import { layoutWidth } from '../../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
  import Cookies from 'js-cookie';
  import { TALENT_TIERS as LEVEL_NUMBERS, talentLevel } from '../../../../utils/talentLevels';
  import { LEVEL_KEYS, fullBuilds, mostPlayedTalents } from '../../../../utils/talentBuilds';
  import globalPage from '../../../../utils/globalPage';

  export default {
    name: 'GlobalTalentsBuilder',
    mixins: [globalPage],
    components: {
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
      patreonUser: Boolean,
      urlparameters: Object,
      talentbuilderstyle: { type: String, default: 'vertical' },
      talentbuilderload: { type: String, default: 'auto' },
      talentbuilderwinrates: { type: Boolean, default: false },
      authenticated: Boolean,
    },
    data(){
      return {
        LEVEL_NUMBERS,
        LEVEL_KEYS,
        REPLAYS_PER_PAGE: 8,
        replaysLoading: false,
        loadError: null,
        cancelTokenSource: null,
        isLoading: false,
        // The talent cards' Loading dots, 1-4, one timer for all of them
        loadingDots: 1,
        loadingDotsTimer: null,
        selectedHero: null,
        data: null,
        replays: null,
        builddata: null,
        paths: null,
        pathsOpen: false,
        showCombinations: false,
        infoText1: "Pick a talent in any tier below to start. The tool will calculate talent win rates dynamically as you change your build choices.",
        infoText2: "Build win chance and win rate, along with games played by the build can be found below the talents.",
        clickedData: {
          1: null,
          4: null,
          7: null,
          10: null,
          13: null,
          16: null,
          20: null,
        },

      //Sending to filter
        timeframetype: null,
        timeframe: null,
        region: null,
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
        showReplayList: false,
        isMobile: layoutWidth() < 1024,
        localStyle: 'vertical',
        localLoad: 'auto',
        localWinRates: false,
      }
    },
    created(){
      this.localStyle = this.talentbuilderstyle;
      this.localLoad = this.talentbuilderload;
      this.localWinRates = this.talentbuilderwinrates;
      this.selectedHero = this.inputhero;
      this.startFilters();

      if(this.selectedHero){
        this.getData();
      }
    },
    mounted() {
      this._onResize = () => { this.isMobile = layoutWidth() < 1024; };
      window.addEventListener('resize', this._onResize);
    },
    beforeUnmount() {
      window.removeEventListener('resize', this._onResize);
      clearInterval(this.loadingDotsTimer);
    },
    computed: {
      isSLRank() {
        return this.ranksource === 'sl';
      },
      groupSizeActive() {
        // `All`, or every size picked, is no group size filter
        const selected = Array.isArray(this.groupsize) ? this.groupsize : (this.groupsize ? [this.groupsize] : []);
        const allSizes = ["Solo", "Duo", "3 Players", "4 Players", "5 Players"];
        return selected.length > 0 && !selected.includes("All") && !allSizes.every(size => selected.includes(size));
      },
      effectiveStyle() {
        return this.isMobile ? 'vertical' : this.localStyle;
      },
      pickedCount() {
        return Object.values(this.clickedData).filter(id => id != null).length;
      },
      // On each open level, the talent with the most games
      suggestions() {
        return this.data ? mostPlayedTalents(this.data, this.clickedData) : [];
      },
      replaysSubtitle() {
        const names = this.builddata ? LEVEL_KEYS.map(key => this.builddata[key]).filter(Boolean).map(talent => this.$talentName(talent)) : [];
        return names.length ? this.$t('Games where :hero took :talents.', { hero: this.$heroName(this.selectedHero), talents: names.join(', ') }) : '';
      },
      // Full level 20 builds among the loaded paths, most played first, as the builds table wants them
      combinations() {
        return fullBuilds(this.data, this.paths, this.selectedHero);
      },
      combinationsSubtitle() {
        return this.$t(':count builds', { count: this.combinations.length.toLocaleString('en-US') });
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
      // The cards' Loading dots run only while a pick reloads, as the Filter button's (every 400ms)
      isLoading(loading) {
        clearInterval(this.loadingDotsTimer);
        this.loadingDots = 1;
        if (loading) {
          this.loadingDotsTimer = setInterval(() => { this.loadingDots = this.loadingDots % 4 + 1; }, 400);
        }
      },
      showReplayList(newValue) {
        if (newValue) {
          this.getReplayData();
        } 
      }    
    },
    methods: {
      startFilters() {
        this.timeframe = this.defaulttimeframe;
        this.gametype = this.gametypedefault;
        this.timeframetype = this.defaulttimeframetype;

        if(this.urlparameters){
          this.setURLParameters();
        }
      },
      // After Filter: the picked talents stay
      reload() {
        this.data = null;
        this.replays = null;
        this.builddata = null;
        this.getData();
      },
      talentLevel,
      // Opens the replay list, or reloads it for the current picks, and scrolls to it
      findReplays() {
        if (this.showReplayList) {
          this.getReplayData();
        } else {
          this.showReplayList = true;
        }
        this.$nextTick(() => this.showPart(this.$el.querySelector('#matching-replays')));
      },
      showBuildCombinations() {
        this.showCombinations = true;
        this.$nextTick(() => this.showPart(this.$el.querySelector('#build-combinations')));
      },
      layoutStyleSelected(key) {
        this.localStyle = key === 'horizontal' ? 'horizontal' : 'vertical';
        Cookies.set('talentbuilderstyle', this.localStyle, { expires: 365, path: '/' });

        if (this.authenticated) {
          this.$saveSettings({ talentbuilderstyle: this.localStyle });
        }
      },
      loadStyleSelected(key) {
        this.localLoad = key === 'filter' ? 'filter' : 'auto';
        Cookies.set('talentbuilderload', this.localLoad, { expires: 365, path: '/' });

        if (this.authenticated) {
          this.$saveSettings({ talentbuilderload: this.localLoad });
        }
      },
      // With nothing picked the talents show their win rates only when this is on
      winRatesSelected(checked) {
        this.localWinRates = checked;
        Cookies.set('talentbuilderwinrates', checked ? '1' : '0', { expires: 365, path: '/' });

        if (this.authenticated) {
          this.$saveSettings({ talentbuilderwinrates: checked });
        }

        if (this.selectedHero && !this.pickedCount) {
          this.getData();
        }
      },
      async getData(){
        if (this.noLoad) {
          return;
        }
        if(this.showReplayList){
          this.showReplayList = false;
        }
        this.loadError = null;
        this.isLoading = true;

        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled');
        }
        const source = this.$axios.CancelToken.source();
        this.cancelTokenSource = source;
      
        this.replays = null;
        try{
          const response = await this.pagePost("/api/v1/global/talents/builder", {
            hero: this.selectedHero.name,
            selectedtalents: this.clickedData,
            timeframe_type: this.timeframetype,
            timeframe: this.timeframe,
            region: this.region,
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
            build_paths: true,
            ...(this.localWinRates && !this.pickedCount ? { win_rates: true } : {}),
          },
          {
            cancelToken: this.cancelTokenSource.token,
          });

          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }

          this.data = response.data.talentData;
          this.replays = response.data.replays;
          this.builddata = response.data.buildData;
          this.paths = response.data.paths;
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
      async getReplayData(){
        this.replaysLoading = true;
        this.replays = null;
        try{
          const response = await this.pagePost("/api/v1/global/talents/builder/replays", {
            hero: this.selectedHero.name,
            selectedtalents: this.clickedData,
            timeframe_type: this.timeframetype,
            timeframe: this.timeframe,
            region: this.region,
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
          });

          if(response.data.status == "failure to validate inputs"){
            throw new Error("Failure to validate inputs");
          }
          
          this.replays = response.data;
        }catch(error){
          this.replays = [];
        }finally {
          this.replaysLoading = false;
        }
      },
      clearTalentSelections() {
        this.clickedData = {
          1: null,
          4: null,
          7: null,
          10: null,
          13: null,
          16: null,
          20: null,
        };
      },
      resetTalentData() {
        this.clearTalentSelections();
        if (this.localLoad === 'auto') {
          this.getData();
        }
      },
      cancelAxiosRequest() {
        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled by user');
        }
      },
      talentClicked(talent, index, level){
        this.clickedData[level] = talent.talent_id;
        if (this.localLoad === 'auto') {
          this.getData();
        }
      },

      clickedHero(hero) {
        // On the board its top has the hero, and passes it back
        if (this.bodyonly) {
          this.boardPick?.({ hero: hero.name });
          return;
        }
        this.selectedHero = hero;
        this.preloadTalentImages(hero);

        // Update document title dynamically
        this.pageTitle(`${this.selectedHero.name} Talent Builder | Heroes Profile`);

        let currentPath = window.location.pathname;
        this.pageUrl(`${currentPath}/${this.selectedHero.name}`);

        this.getData();
      },
      preloadTalentImages(hero) {
        if(hero){
          this.talentimages?.[hero.name]?.forEach((image) => {
            const img = new Image();
            img.src = image;
          });
        }
      },
      // The hero picked from the heading: a new hero, so the picks and paths start over
      heroPicked(heroId){
        const hero = this.heroes.find(item => item.id === heroId);
        if (!hero || hero.id === this.selectedHero.id) {
          return;
        }
        this.selectedHero = hero;
        this.preloadTalentImages(hero);
        this.pageTitle(`${hero.name} Talent Builder | Heroes Profile`);
        this.pageUrl(window.location.pathname.replace(/\/[^/]*$/, `/${hero.name}`));
        this.clearTalentSelections();
        this.paths = null;
        this.pathsOpen = false;
        this.showCombinations = false;
        this.getData();
      },
      filterData(filteredData){
        const heroId = filteredData.single.Heroes;
        if (heroId && heroId !== this.selectedHero.id) {
          this.selectedHero = this.heroes.find(hero => hero.id === heroId) || this.selectedHero;
          this.pageTitle(`${this.selectedHero.name} Talent Builder | Heroes Profile`);
          this.pageUrl(window.location.pathname.replace(/\/[^/]*$/, `/${this.selectedHero.name}`));
          this.clearTalentSelections();
          this.paths = null;
          this.pathsOpen = false;
          this.showCombinations = false;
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
        this.talentbuildtype = filteredData.single["Talent Build Type"] ? filteredData.single["Talent Build Type"] : this.defaultbuildtype;
        this.groupsize = filteredData.multi["Group Size"] ? Array.from(filteredData.multi["Group Size"]) : [];
        this.ranksource = filteredData.single["Rank Source"] ? filteredData.single["Rank Source"] : 'hp';
        this.slrank = this.isSLRank && filteredData.multi["SL Rank"] ? Array.from(filteredData.multi["SL Rank"]) : null;

        this.updateQueryString();
        this.reload();
      },
      removeLevelSelections(level){
        this.clickedData[level] = null;

        if (this.localLoad === 'filter') {
          return;
        }

        this.getData();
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

        if(this.urlparameters["statfilter"]){
          this.statfilter = this.urlparameters["statfilter"];
        }
        
        if(this.urlparameters["hero_level"]){
          this.herolevel = this.urlparameters["hero_level"].split(',');
        }

        if(this.urlparameters["hero"]){
          this.hero = this.urlparameters["hero"];
        }

        if(this.urlparameters["role"]){
          this.role = this.urlparameters["role"];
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

        if (this.urlparameters["rank_source"]) {
          this.ranksource = this.urlparameters["rank_source"];
        }

        if (this.isSLRank) {
          this.gametype = ['sl'];
        }

        if (this.urlparameters["sl_rank"] && this.isSLRank) {
          this.slrank = this.urlparameters["sl_rank"].split(',');
        }

        if (this.urlparameters["group_size"] && !this.isSLRank) {
          this.groupsize = this.urlparameters["group_size"].split(',');
        }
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

        queryString += `&mirror=${this.mirrormatch}`;

        const currentUrl = window.location.href;
        let currentPath = window.location.pathname;
        this.pageUrl(`${currentPath}${queryString}`);
      },
    }
  }
</script>