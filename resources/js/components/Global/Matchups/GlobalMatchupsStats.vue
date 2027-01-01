<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Matchups" />

    <div v-if="!selectedHero">
      <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
      <page-heading v-if="!bodyonly" scope="Global" :heading="'Hero Counters & Matchups'" :subheading="'Counters & matchups'"></page-heading>
      <hero-selection v-if="!toponly" :heroes="heroes"></hero-selection>
    </div>

    <div v-else>
      <!-- As the other global hero pages: the hero's heading, its name the hero picker, with the filters beside it -->
      <player-page-top v-if="!bodyonly">
        <template #heading>
          <page-heading scope="Global" :heading="$heroName(selectedHero)" :subheading="'Counters & matchups'" :portrait-desktop-only="true">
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
          :roleinput="role"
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
          :includerole="true"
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

      <div v-if="allyenemydata" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
        <patch-notes-panel v-if="patchNotesUrl" class="!max-w-none !mb-0" :version="timeframe[0]"></patch-notes-panel>

        <!-- The five best allies and biggest threats, as on the player's Matchups page -->
        <div class="grid md:grid-cols-2 gap-6">
          <panel-box v-for="card in topCards" :key="card.key" :title="card.title" :subtitle="card.subtitle" :divider="false">
            <div class="grid grid-cols-3 sm:grid-cols-5 gap-3">
              <a v-for="item in card.heroes" :key="item.hero.id" :href="'/Global/Matchups/' + encodeURIComponent(item.hero.name) + currentQuery()" class="bg-surface-1 px-2 pt-5 pb-5 flex flex-col items-center text-center min-w-0 link-tile">
                <hero-image-wrapper size="big" :hero="item.hero" :includehover="false"></hero-image-wrapper>
                <span class="text-sm font-bold mt-1.5 truncate max-w-full link-tile-title">{{ $heroName(item.hero) }}</span>
                <span :class="['text-xl font-bold mt-1.5 tabular-nums', card.valueClass]">{{ item.rate.toFixed(2) }}%</span>
                <!-- Up to 1666 (laptops and phones) the short labels, so the narrow cards don't wrap; the card's title says
                     together or against -->
                <span :class="['text-xs mt-0.5 tabular-nums', item.difference >= 0 ? 'text-win' : 'text-loss']"><span class="max-[1666px]:hidden">{{ $t(':difference vs expected', { difference: (item.difference > 0 ? '+' : '') + item.difference.toFixed(2) }) }}</span><span class="min-[1667px]:hidden">{{ (item.difference > 0 ? '+' : '') + item.difference.toFixed(2) }}</span></span>
                <span class="text-xs text-subtext mt-1.5"><span class="max-[1666px]:hidden">{{ $t(card.games, { count: item.games_played.toLocaleString('en-US') }) }}</span><span class="min-[1667px]:hidden">{{ $t(':count games', { count: item.games_played.toLocaleString('en-US') }) }}</span></span>
              </a>
              <p v-if="!card.heroes.length" class="col-span-full text-sm text-subtext">{{ $t('No heroes with enough games for these filters.') }}</p>
            </div>
          </panel-box>
        </div>

        <panel-box :title="$t(':hero matchups', { hero: $heroName(selectedHero) })" :subtitle="matchupsSubtitle" :divider="false">
          <template #right>
            <div class="ml-auto"><column-info :items="columnInfo"></column-info></div>
          </template>
          <!-- Phones have no room in the Hero heading; the search sits above the table there -->
          <search-input v-model="heroSearch" :placeholder="$t('Search hero')" class="md:hidden w-full"></search-input>
          <div id="table-container" ref="tablecontainer" class="overflow-clip">
            <!-- Which columns are about the hero as an ally, which as an opponent; above the table so it reads the same in either table style -->
            <div class="grid grid-cols-[30%_35%_35%] max-md:text-xs">
              <div></div>
              <div class="py-3 px-1 md:px-3 text-center bg-teal/[0.18] rounded-tl-control">
                <span class="block text-2xs md:text-sm font-bold uppercase md:tracking-wide text-lteal">{{ $t('With them · Same team as :hero', { hero: $heroName(selectedHero) }) }}</span>
                <span class="block text-xs text-subtext mt-1">{{ $t(':hero\'s win rate with this hero', { hero: $heroName(selectedHero) }) }}</span>
              </div>
              <div class="py-3 px-1 md:px-3 text-center bg-red/[0.18] rounded-tr-control">
                <span class="block text-2xs md:text-sm font-bold uppercase md:tracking-wide text-red">{{ $t('Against them · Enemy team', { hero: $heroName(selectedHero) }) }}</span>
                <span class="block text-xs text-subtext mt-1">{{ $t(':hero\'s win rate against this hero', { hero: $heroName(selectedHero) }) }}</span>
              </div>
            </div>
            <table ref="responsivetable" class="w-full rounded-table table-fixed max-md:text-xs">
              <colgroup>
                <col class="w-[18%]">
                <col class="w-[12%]">
                <col class="w-[22%]">
                <col class="w-[13%]">
                <col class="w-[22%]">
                <col class="w-[13%]">
              </colgroup>
              <thead>
                <tr>
                  <th class="py-2 px-2 md:px-6 text-left text-xs md:text-sm leading-4">
                    <div class="relative flex items-center gap-2">
                      <!-- Phones use the search above the table instead -->
                      <span class="max-md:hidden"><search-input v-model="heroSearch" :placeholder="$t('Search hero')" :collapsible="true" class="w-40"></search-input></span>
                      <span class="cursor-pointer" @click="sortTable('hero_name')" tabindex="0" @keydown.enter.prevent="sortTable('hero_name')" @keydown.space.prevent="sortTable('hero_name')">{{ $t('Hero') }}<sort-indicator :column="'hero_name'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                    </div>
                  </th>
                  <th @click="sortTable('base_win_rate')" tabindex="0" @keydown.enter.prevent="sortTable('base_win_rate')" @keydown.space.prevent="sortTable('base_win_rate')" class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'base_win_rate' }">
                    <span class="md:hidden">{{ $t('Their WR') }}</span><span class="max-md:hidden">{{ $t('Their win rate') }}</span><sort-indicator :column="'base_win_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>
                  <th @click="sortTable('win_rate_as_ally')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate_as_ally')" @keydown.space.prevent="sortTable('win_rate_as_ally')" class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'win_rate_as_ally' || sortKey === 'ally_difference' }">
                    <!-- Two sorts in one column: the win rate, and the bracketed difference from expected beside it. The one
                         in use is a light pill and the other is dimmed; ml-7 leaves room for the first arrow, which takes no width -->
                    <span :class="['rounded px-1.5 py-0.5', sortKey === 'ally_difference' ? 'opacity-60' : { 'bg-white/20': sortKey === 'win_rate_as_ally' }]"><span class="md:hidden">{{ $t('WR with') }}</span><span class="max-md:hidden">{{ $t('Win rate with') }}</span><sort-indicator class="ml-1" :column="'win_rate_as_ally'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                    <span role="button" tabindex="0" :class="['ml-7 rounded px-1.5 py-0.5 text-xs', sortKey === 'ally_difference' ? 'bg-white/20 font-bold' : ['font-normal hover:opacity-100', sortKey === 'win_rate_as_ally' ? 'opacity-60' : 'opacity-80']]"
                      @click.stop="sortTable('ally_difference')" @keydown.enter.stop.prevent="sortTable('ally_difference')" @keydown.space.stop.prevent="sortTable('ally_difference')">{{ $t('Difference') }}<sort-indicator class="ml-1" :column="'ally_difference'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                  </th>
                  <th @click="sortTable('games_played_as_ally')" tabindex="0" @keydown.enter.prevent="sortTable('games_played_as_ally')" @keydown.space.prevent="sortTable('games_played_as_ally')" class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'games_played_as_ally' }">{{ $t('Games with') }}<sort-indicator :column="'games_played_as_ally'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></th>
                  <th @click="sortTable('win_rate_against')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate_against')" @keydown.space.prevent="sortTable('win_rate_against')" class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'win_rate_against' || sortKey === 'enemy_difference' }">
                    <!-- Two sorts in one column: the win rate, and the bracketed difference from expected beside it. The one
                         in use is a light pill and the other is dimmed; ml-7 leaves room for the first arrow, which takes no width -->
                    <span :class="['rounded px-1.5 py-0.5', sortKey === 'enemy_difference' ? 'opacity-60' : { 'bg-white/20': sortKey === 'win_rate_against' }]"><span class="md:hidden">{{ $t('WR against') }}</span><span class="max-md:hidden">{{ $t('Win rate against') }}</span><sort-indicator class="ml-1" :column="'win_rate_against'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                    <span role="button" tabindex="0" :class="['ml-7 rounded px-1.5 py-0.5 text-xs', sortKey === 'enemy_difference' ? 'bg-white/20 font-bold' : ['font-normal hover:opacity-100', sortKey === 'win_rate_against' ? 'opacity-60' : 'opacity-80']]"
                      @click.stop="sortTable('enemy_difference')" @keydown.enter.stop.prevent="sortTable('enemy_difference')" @keydown.space.stop.prevent="sortTable('enemy_difference')">{{ $t('Difference') }}<sort-indicator class="ml-1" :column="'enemy_difference'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                  </th>
                  <th @click="sortTable('games_played_against')" tabindex="0" @keydown.enter.prevent="sortTable('games_played_against')" @keydown.space.prevent="sortTable('games_played_against')" class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'games_played_against' }">{{ $t('Games against') }}<sort-indicator :column="'games_played_against'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in shownData" :key="rowHero(row).id">
                  <td class="py-2.5 px-2 md:px-6">
                    <a class="flex w-full items-center justify-start link-row" :href="'/Global/Matchups/' + encodeURIComponent(rowHero(row).name) + currentQuery()">
                      <hero-image-wrapper :hero="rowHero(row)"></hero-image-wrapper><span class="hidden md:block ml-3 font-medium">{{ $heroName(rowHero(row)) }}</span>
                    </a>
                  </td>
                  <td class="py-2.5 px-1 md:px-3 text-center tabular-nums">{{ baseRate(row) === null ? '—' : baseRate(row).toFixed(2) + '%' }}</td>
                  <template v-for="side in ['ally', 'enemy']" :key="side">
                  <td class="py-2.5 px-2 md:px-6">
                    <div v-if="row[side] && row[side].games_played" class="flex items-center gap-3">
                      <!-- Teal when the hero does better than expected, red when worse -->
                      <stat-bar class="flex-1 max-md:hidden" :value="heroRate(row, side)" display-text="" :color="baseRate(row) === null || difference(row, side) >= 0 ? 'teal' : 'red'"></stat-bar>
                      <span class="max-md:flex-1 max-md:text-center md:text-right font-semibold tabular-nums whitespace-nowrap">{{ heroRate(row, side).toFixed(2) }}%<span v-if="baseRate(row) !== null" :class="['ml-1.5 text-xs font-normal max-md:hidden', difference(row, side) >= 0 ? 'text-win' : 'text-loss']">({{ difference(row, side) > 0 ? '+' : '' }}{{ difference(row, side).toFixed(2) }})</span></span>
                    </div>
                    <span v-else class="block text-center text-subtext">{{ $t('No data') }}</span>
                  </td>
                  <td class="py-2.5 px-1 md:px-3 text-center tabular-nums">{{ row[side] && row[side].games_played ? row[side].games_played.toLocaleString('en-US') : '—' }}</td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </panel-box>
      </div>
      <!-- The same cards in grey while the matchups load, the message on a tab of the first -->
      <div v-else-if="isLoading" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
        <panel-box v-if="patchNotesUrl" title="Patch Notes" :skeleton="true" :divider="false" class="md:!py-4">
          <template #right>
            <span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
          </template>
        </panel-box>
        <div class="grid md:grid-cols-2 gap-6">
          <panel-box v-for="(card, index) in topCards" :key="card.key" :title="card.title" :subtitle="card.subtitle" :divider="false" :skeleton="true" :class="{ 'relative md:!rounded-tl-none': index === 0 }">
            <loading-component v-if="index === 0" :compact="true" :tab="true" :textoverride="true">{{ $t('Loading matchups...') }}</loading-component>
            <div class="grid grid-cols-3 sm:grid-cols-5 gap-3">
              <div v-for="tile in 5" :key="tile" class="bg-surface-1 rounded-lg px-2 pt-5 pb-5 flex flex-col items-center text-center min-w-0">
                <skeleton-box class="w-20 h-20 !rounded-full"></skeleton-box>
                <span class="text-sm font-bold mt-1.5 skeleton-text">Samuro</span>
                <span class="text-xl font-bold mt-1.5 skeleton-text">00.00%</span>
                <span class="text-xs mt-0.5 skeleton-text">+0.00 vs expected</span>
                <span class="text-xs mt-1.5 skeleton-text">000 games together</span>
              </div>
            </div>
          </panel-box>
        </div>
        <panel-box :title="$t(':hero matchups', { hero: $heroName(selectedHero) })" :subtitle="matchupsSubtitle" :divider="false" :skeleton="true">
          <template #right>
            <div class="ml-auto"><column-info :skeleton="true"></column-info></div>
          </template>
          <!-- The real table's With them / Against them row and columns, with grey cells -->
          <div class="grid grid-cols-[30%_35%_35%] max-md:text-xs">
            <div></div>
            <div class="py-3 px-1 md:px-3 text-center bg-teal/[0.18] rounded-tl-control">
              <span class="block text-2xs md:text-sm font-bold uppercase md:tracking-wide text-lteal">{{ $t('With them · Same team as :hero', { hero: $heroName(selectedHero) }) }}</span>
              <span class="block text-xs text-subtext mt-1">{{ $t(':hero\'s win rate with this hero', { hero: $heroName(selectedHero) }) }}</span>
            </div>
            <div class="py-3 px-1 md:px-3 text-center bg-red/[0.18] rounded-tr-control">
              <span class="block text-2xs md:text-sm font-bold uppercase md:tracking-wide text-red">{{ $t('Against them · Enemy team', { hero: $heroName(selectedHero) }) }}</span>
              <span class="block text-xs text-subtext mt-1">{{ $t(':hero\'s win rate against this hero', { hero: $heroName(selectedHero) }) }}</span>
            </div>
          </div>
          <table class="w-full rounded-table table-fixed max-md:text-xs">
            <colgroup>
              <col class="w-[18%]">
              <col class="w-[12%]">
              <col class="w-[22%]">
              <col class="w-[13%]">
              <col class="w-[22%]">
              <col class="w-[13%]">
            </colgroup>
            <thead>
              <tr>
                <th class="py-2 px-2 md:px-6 text-left text-xs md:text-sm leading-4">{{ $t('Hero') }}</th>
                <th class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4"><span class="md:hidden">{{ $t('Their WR') }}</span><span class="max-md:hidden">{{ $t('Their win rate') }}</span></th>
                <th class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4"><span class="md:hidden">{{ $t('WR with') }}</span><span class="max-md:hidden">{{ $t('Win rate with') }}</span></th>
                <th class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4">{{ $t('Games with') }}</th>
                <th class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4"><span class="md:hidden">{{ $t('WR against') }}</span><span class="max-md:hidden">{{ $t('Win rate against') }}</span></th>
                <th class="py-2 px-1 md:px-3 text-center text-xs md:text-sm leading-4">{{ $t('Games against') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in 15" :key="row">
                <td class="py-2.5 px-2 md:px-6"><span class="inline-flex items-center"><skeleton-box class="w-10 h-10 shrink-0 !rounded-full"></skeleton-box><span class="hidden md:block ml-3 font-medium skeleton-text">Samuro</span></span></td>
                <td class="py-2.5 px-1 md:px-3 text-center"><span class="skeleton-text">00.00%</span></td>
                <template v-for="side in 2" :key="side">
                  <td class="py-2.5 px-2 md:px-6"><div class="flex items-center gap-3"><stat-bar class="flex-1 max-md:hidden" value="0" display-text="" :hide-value="true"></stat-bar><span class="font-semibold skeleton-text">00.00%</span></div></td>
                  <td class="py-2.5 px-1 md:px-3 text-center"><span class="skeleton-text">00</span></td>
                </template>
              </tr>
            </tbody>
          </table>
        </panel-box>
      </div>
      <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    </div>
  </div>
</template>

<script>
import { layoutMedia, layoutWidth } from '../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import { scaleTableToFit } from '../../../utils/scaleTable';

// The top cards' minimum games, as in the redesign
const MIN_TOP_GAMES = 40;
import globalPage from '../../../utils/globalPage';

  export default {
    name: 'GlobalMatchupsStats',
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
      advancedfiltering: Boolean,
      patreonUser: Boolean,
      urlparameters: Object,

    },
    data(){
      return {
        loadError: null,
        windowWidth: layoutWidth(),
        isLoading: false,
        heroSearch: '',
        infoText: "Hero Matchups provide information on which heroes are good with and against for a particular hero",
        selectedHero: null,
        cancelTokenSource: null,
        allyenemydata: null,
        sortKey: '',
        sortDir: 'desc',
        combineddata: null,

      //Sending to filter
        timeframetype: null,
        timeframe: null,
        region: null,
        herolevel: null,
        role: null,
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
      }
    },
    created(){
      this.startFilters();

      if(this.inputhero){
        this.selectedHero = this.inputhero;
        this.getData();
      }
    },
    mounted() {
      this.onResize = () => { this.windowWidth = layoutWidth(); };
      window.addEventListener('resize', this.onResize);
    },
    beforeUnmount() {
      window.removeEventListener('resize', this.onResize);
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
      // What the columns mean (column-info by the title)
      columnInfo() {
        const hero = this.$heroName(this.selectedHero);
        return [
          { title: this.$t('Difference with them'), text: this.$t(":hero's win rate with this hero, minus this hero's own win rate. Positive: they win more together than this hero usually does.", { hero }) },
          { title: this.$t('Difference against them'), text: this.$t(":hero's win rate against this hero, minus what an average hero gets against them (100% minus their win rate). Positive: :hero beats them more than most heroes do.", { hero }) },
        ];
      },
      // Phones don't show the bracketed numbers, so they don't get the sentence about them
      matchupsSubtitle() {
        const text = this.$t(":hero's win rate with and against each hero.", { hero: this.$heroName(this.selectedHero) });
        if (this.windowWidth < 768) {
          return text;
        }
        return text + ' ' + this.$t("The number in brackets is how much better or worse that is than the other hero's own win rate suggests.");
      },
      // The five best allies and biggest threats with 40+ games, ranked by how far the hero's win rate is from expected,
      // so a strong or weak hero doesn't top a list just for being strong or weak
      topCards() {
        const hero = this.$heroName(this.selectedHero);
        const ranked = (side, best) => (this.combineddata || [])
          .filter(row => row[side] && row[side].games_played >= MIN_TOP_GAMES && this.baseRate(row) !== null)
          .map(row => ({ hero: this.rowHero(row), rate: this.heroRate(row, side), difference: this.difference(row, side), games_played: row[side].games_played }))
          .sort((a, b) => best ? b.difference - a.difference : a.difference - b.difference)
          .slice(0, 5);
        return [
          { key: 'allies', title: 'Best allies', subtitle: this.$t('Biggest lift to :hero\'s win rate on the same team · 40+ games', { hero }), heroes: ranked('ally', true), games: ':count games together', valueClass: 'text-win' },
          { key: 'threats', title: 'Biggest threats', subtitle: this.$t('Biggest drop in :hero\'s win rate when facing them · 40+ games', { hero }), heroes: ranked('enemy', false), games: ':count games against', valueClass: 'text-loss' },
        ];
      },
      shownData() {
        const search = this.heroSearch.trim().toLowerCase();
        const rows = this.sortedData || [];
        return search ? rows.filter(row => [this.rowHero(row).name, this.$heroName(this.rowHero(row))].some(name => name.toLowerCase().includes(search))) : rows;
      },
      patchNotesUrl() {
        if (this.timeframetype !== 'minor' || !this.timeframe || this.timeframe.length !== 1) {
          return null;
        }
        const selectedVersion = this.timeframe[0];
        const match = this.filters.timeframes.find(t => t.code === selectedVersion);
        return match && match.patch_notes_url ? match.patch_notes_url : null;
      },
      sortedData() {
        if (!this.sortKey || !this.combineddata){
          return this.combineddata;
        } 
        return this.combineddata.slice().sort((a, b) => {
          let valA, valB;
          
          if (this.sortKey === 'hero_name') {
            valA = a.ally && a.ally.hero ? a.ally.hero.name : (a.enemy && a.enemy.hero ? a.enemy.hero.name : '');
            valB = b.ally && b.ally.hero ? b.ally.hero.name : (b.enemy && b.enemy.hero ? b.enemy.hero.name : '');
          } else if (this.sortKey === 'win_rate_as_ally') {
            valA = a.ally && a.ally.win_rate ? a.ally.win_rate : 0;
            valB = b.ally && b.ally.win_rate ? b.ally.win_rate : 0;
          } else if (this.sortKey === 'win_rate_against') {
            valA = a.enemy && a.enemy.games_played ? 100 - a.enemy.win_rate : -1;
            valB = b.enemy && b.enemy.games_played ? 100 - b.enemy.win_rate : -1;
          } else if (this.sortKey === 'games_played_as_ally') {
            valA = a.ally && a.ally.games_played ? a.ally.games_played : 0;
            valB = b.ally && b.ally.games_played ? b.ally.games_played : 0;
          } else if (this.sortKey === 'games_played_against') {
            valA = a.enemy && a.enemy.games_played ? a.enemy.games_played : 0;
            valB = b.enemy && b.enemy.games_played ? b.enemy.games_played : 0;
          }else if (this.sortKey === 'base_win_rate') {
            valA = a.ally && a.ally.stats && a.ally.stats.win_rate ? a.ally.stats.win_rate : 0;
            valB = b.ally && b.ally.stats && b.ally.stats.win_rate ? b.ally.stats.win_rate : 0; 
          }else if (this.sortKey === 'ally_difference' || this.sortKey === 'enemy_difference') {
            // The bracketed number shown in the cell; a hero with no games or no win rate of its own goes last
            const side = this.sortKey === 'ally_difference' ? 'ally' : 'enemy';
            const differenceOf = row => row[side] && row[side].games_played && this.baseRate(row) !== null ? this.difference(row, side) : null;
            valA = differenceOf(a);
            valB = differenceOf(b);
            if (valA === null || valB === null) {
              return valA === valB ? 0 : valA === null ? 1 : -1;
            }
          }




          if (this.sortDir === 'asc') {
            return valA < valB ? -1 : 1;
          } else {
            return valA > valB ? -1 : 1;
          }
        });
      },
    },
    watch: {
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
      reload() {
        this.allyenemydata = null;
        this.combineddata = null;
        this.getData();
      },
      clickedHero(hero) {
        // On the board its top has the hero, and passes it back
        if (this.bodyonly) {
          this.boardPick?.({ hero: hero.name });
          return;
        }
        this.selectedHero = hero;
        this.allyenemydata = null;

        // Update document title dynamically
        this.pageTitle(`${this.selectedHero.name} Matchups Stats | Heroes Profile`);

        let basePath = '/Global/Matchups';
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
          const response = await this.pagePost("/api/v1/global/matchups", {
            hero: this.selectedHero.name,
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
            role: this.role,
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
          this.allyenemydata = response.data;
          this.combineddata = response.data.combined;
        }catch(error){
          this.loadError = this.$loadError(error, () => this.getData());
        }finally {
          // A request a newer one cancelled leaves the newer one's state alone
          if (toRaw(this.cancelTokenSource) === source) {
            this.cancelTokenSource = null;
            this.isLoading = false;
            this.$nextTick(() => {
              if (layoutMedia('(max-width: 767px)').matches) {
                scaleTableToFit(this.$refs.responsivetable, this.$refs.tablecontainer);
              }
            });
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
        this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : null;
        this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
        this.playerrank = filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null;
        this.herorank = filteredData.multi["HP Hero Rank"] ? Array.from(filteredData.multi["HP Hero Rank"]) :null;
        this.rolerank = filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null;
        this.maprank = filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null;
        this.mirrormatch = filteredData.single["Mirror Matches"] ? filteredData.single["Mirror Matches"] : this.mirrormatch;
        this.role = filteredData.single["Role"] ? filteredData.single["Role"] : null;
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

        if(this.role){
          queryString += `&role=${this.role}`;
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
      redirectChangeHero(){
        window.location.href = "/Global/Matchups";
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
      handleInputChange(eventPayload){
        if(eventPayload.value != ""){
          this.selectedHero = this.heroes.find(hero => hero.id === eventPayload.value);

          // Update document title dynamically
          this.pageTitle(`${this.selectedHero.name} Matchups Stats | Heroes Profile`);

          let currentPath = window.location.pathname;
          let newPath = currentPath.replace(/\/[^/]*$/, `/${this.selectedHero.name}`);
          this.pageUrl(newPath);
          this.updateQueryString();

          this.allyenemydata = null;
          this.combineddata = null;

          //Have to use setTimeout to make this occur on next tic to allow header info/text to update properly.  
          setTimeout(() => {
            this.getData();
          }, .25);
        }


      },
      rowHero(row) {
        return row.ally && row.ally.hero ? row.ally.hero : row.enemy.hero;
      },
      // The row hero's own win rate in these filters
      baseRate(row) {
        const rate = row.ally?.stats?.win_rate ?? row.enemy?.stats?.win_rate;
        return rate === undefined || rate === null ? null : Number(rate);
      },
      // The selected hero's win rate with or against the row's hero: against is the row hero's rate turned round
      heroRate(row, side) {
        return side === 'enemy' ? 100 - row.enemy.win_rate : row.ally.win_rate;
      },
      // That against what the row hero's own win rate would lead you to expect: the same with them, the opposite against them
      difference(row, side) {
        const expected = side === 'enemy' ? 100 - this.baseRate(row) : this.baseRate(row);
        return Number((this.heroRate(row, side) - expected).toFixed(2));
      },
      // The page's filters, kept on links to another hero's matchups
      currentQuery() {
        return this.pageSearch();
      },
      getDifference(baseWinRate, winrate){
        var difference = (baseWinRate - winrate).toFixed(2);

        if(difference > 0){
          difference = "+" + difference;
        }
        return difference;
      }
    }
  }
</script>