<template>
  <!-- A card's content in grey while it loads, or until it comes into view: as many rows as its options ask for, drawn as
       the page it comes from draws its own loading -->
  <div class="flex flex-col gap-4 min-w-0" aria-hidden="true">
    <!-- One stat for each player, hero, map or role -->
    <div v-if="kind === 'stat'" class="flex flex-col gap-3">
      <div v-for="row in statRows" :key="row" class="flex items-center gap-4 min-w-0">
        <span class="w-40 shrink-0"><span class="skeleton-text font-semibold">Hero name</span></span>
        <template v-if="cardType.format === 'percent'">
          <span class="skeleton-text flex-1 h-4"></span>
          <span class="skeleton-text font-semibold leading-none tabular-nums">00.00%</span>
        </template>
        <span v-else class="flex-1 text-right"><span class="skeleton-text font-semibold">0,000</span></span>
      </div>
    </div>

    <span v-else-if="kind === 'value'" class="text-4xl font-bold w-fit skeleton-text">0,000</span>

    <div v-else-if="kind === 'analytics_stat'" class="grid grid-cols-2 gap-4">
      <div v-for="stat in 2" :key="stat" class="relative">
        <stat-box class="invisible" title="Global" value="00.0%"></stat-box>
        <skeleton-box class="absolute inset-1 max-md:inset-x-0 rounded"></skeleton-box>
      </div>
    </div>

    <analytics-skeleton v-else-if="kind === 'analytics'" :tab="cardType.tab" :map-picked="!!filters.game_map" :hide-message="true"></analytics-skeleton>

    <!-- Talent builds: the table, or a card per build on phones -->
    <template v-else-if="shape === 'builds'">
      <div v-if="buildsInfo" class="flex justify-end max-md:hidden"><column-info :skeleton="true"></column-info></div>
      <!-- Rows as tight as the builds table's -->
      <table-skeleton class="max-md:hidden [&_.table-skeleton>.items-center]:!py-[0.7rem]" :bare="true" :rows="buildRows" :columns="['talentrow', 'stat', 'stat', 'stat', 'code']"></table-skeleton>
      <div class="md:hidden flex flex-col gap-2">
        <div v-for="row in buildRows" :key="row" class="rounded-control bg-surface-1 p-3 flex flex-col gap-3">
          <div class="flex gap-1.5 overflow-clip"><skeleton-box v-for="talent in 7" :key="talent" class="w-[2.625rem] h-[2.625rem] shrink-0 rounded-lg"></skeleton-box></div>
          <div class="grid grid-cols-3 gap-2">
            <span v-for="stat in 3" :key="stat" class="flex flex-col gap-1"><skeleton-box class="h-3 w-12"></skeleton-box><skeleton-box class="h-4 w-16"></skeleton-box></span>
          </div>
          <skeleton-box class="h-8 w-40 rounded"></skeleton-box>
        </div>
      </div>
    </template>

    <template v-else-if="kind === 'recipe'">
      <div v-if="recipeShow === 'number'" class="flex flex-wrap gap-3">
        <div v-for="column in recipeColumns" :key="column" class="relative">
          <stat-box class="invisible" :title="column" value="0,000" :inline="true" :inner="true"></stat-box>
          <skeleton-box class="absolute inset-0 rounded-control"></skeleton-box>
        </div>
      </div>
      <skeleton-box v-else-if="['bars', 'lines', 'heatmap', 'scatter'].includes(recipeShow)" class="w-full aspect-[1.3] md:aspect-[2.5] rounded-control"></skeleton-box>
      <div v-else-if="recipeShow === 'design'" :class="recipe.design?.as === 'list' ? 'flex flex-col gap-2' : 'grid grid-cols-[repeat(auto-fill,minmax(16rem,1fr))] gap-3'">
        <skeleton-box v-for="row in recipeRows" :key="row" :class="['rounded-control', recipe.design?.as === 'list' ? 'h-[4.25rem]' : 'h-[11rem]']"></skeleton-box>
      </div>
      <table-skeleton v-else :bare="true" :rows="recipeRows" :columns="recipeCells"></table-skeleton>
    </template>

    <!-- A page's cards, in the grey the page itself loads in -->
    <dashboard-page-panel v-else-if="cardType.body" :card="{ ...card, filters: { ...filters, bare: true } }" :card-type="cardType" :waiting="true"></dashboard-page-panel>
    <!-- The profile's panels; with no frame, the page's own cards -->
    <player-overview-skeleton v-else-if="ownCard && shape === 'overview'" :battletag="filters.players[0].battletag" :region="filters.players[0].region" :regionsmap="regionsmap"></player-overview-skeleton>
    <panel-box v-else-if="ownCard && shape === 'matches'" :title="$t('Recent Matches')" link-text="Match History" :skeleton="true" :divider="false">
      <div>
        <game-summary-header :skeleton="true"></game-summary-header>
        <game-summary-skeleton v-for="index in 7" :key="index"></game-summary-skeleton>
      </div>
    </panel-box>
    <panel-box v-else-if="ownCard && shape === 'sl_rank'" :inner="true" :title="$t('Storm League Rank')">
      <skeleton-box class="flex-1 min-h-[24.125rem] rounded-control"></skeleton-box>
      <skeleton-box class="h-[3.25rem] w-[26rem] max-w-full rounded"></skeleton-box>
    </panel-box>
    <template v-else-if="shape === 'overview'">
      <overview-stats :loading="true" :count="8"></overview-stats>
      <div v-for="section in [{ title: 'Heroes', all: 'All Heroes' }, { title: 'Maps', all: 'All Maps' }]" :key="section.title" class="flex flex-col gap-4">
        <div class="flex justify-between items-baseline">
          <h3 class="text-2xl font-bold">{{ $t(section.title) }}</h3>
          <span class="skeleton-text whitespace-nowrap">{{ $t(section.all) }}</span>
        </div>
        <div class="flex flex-wrap gap-6">
          <div v-for="label in ['Most Played', 'Highest Win Rate', 'Latest Played']" :key="label">
            <h4 class="text-sm mb-2"><span class="skeleton-text">{{ $t(label) }}</span></h4>
            <div class="flex flex-wrap gap-3 max-md:gap-2"><skeleton-box v-for="tile in 3" :key="tile" class="w-16 h-16 rounded"></skeleton-box></div>
          </div>
        </div>
      </div>
      <p class="flex flex-wrap items-center gap-2"><span class="skeleton-text">{{ $t('Total Time Played:') }}</span><skeleton-box class="h-4 w-36"></skeleton-box></p>
    </template>
    <panel-box v-else-if="shape === 'roles'" :inner="true" :title="$t('Role')" link-text="All Roles" :skeleton="true">
      <div class="flex-1 flex flex-col justify-between gap-3">
        <div v-for="role in ['Bruiser', 'Healer', 'Melee Assassin', 'Ranged Assassin', 'Support', 'Tank']" :key="role" class="flex flex-col gap-1.5">
          <span class="skeleton-text leading-[1.2] w-fit">{{ $t(role) }}<basil-icon name="arrow-small" class="text-sm ml-3"></basil-icon></span>
          <stat-bar value="0.00" suffix="%" :hide-value="true"></stat-bar>
        </div>
      </div>
    </panel-box>
    <player-party-size-panel v-else-if="shape === 'party'" :data="emptyPartyData" :prefix="partyPrefix" :link-text="kind === 'panel' ? 'Party Stats' : null" :skeleton="true"></player-party-size-panel>
    <player-mmr-panel v-else-if="shape === 'mmr'" :data="{}" :kind="cardType.props?.kind" :skeleton="true"></player-mmr-panel>
    <panel-box v-else-if="shape === 'weekday'" :inner="true" :title="$t('Week Day')">
      <player-weekday-win-rates class="flex-1 justify-between" :skeleton="true"></player-weekday-win-rates>
    </panel-box>
    <div v-else-if="shape === 'matches'">
      <game-summary-header :skeleton="true"></game-summary-header>
      <game-summary-skeleton v-for="index in 7" :key="index"></game-summary-skeleton>
    </div>
    <template v-else-if="shape === 'sl_rank'">
      <skeleton-box class="min-h-[24.125rem] rounded-control"></skeleton-box>
      <skeleton-box class="h-[3.25rem] w-[26rem] max-w-full rounded"></skeleton-box>
    </template>

    <panel-box v-else-if="shape === 'player-season-win-rate-panel'" :title="$t('Win Rate Per Season')">
      <skeleton-box class="w-full aspect-[3.1] rounded-lg"></skeleton-box>
    </panel-box>
    <party-stats-skeleton v-else-if="shape === 'party-stats-display'" :mode="cardType.props.mode"></party-stats-skeleton>
    <skeleton-box v-else-if="shape === 'line-chart'" class="w-full aspect-[2/1] max-md:aspect-[1.2/1] rounded-control"></skeleton-box>

    <!-- Esports, as each league's page -->
    <esports-recent-matches v-else-if="shape === 'esports-recent-matches'" :skeleton="true" :data="[]" :esport="cardType.props.esport"></esports-recent-matches>
    <div v-else-if="shape === 'ngs-standings'" class="px-4 md:px-8 grid xl:grid-cols-2 gap-6">
      <panel-box v-for="division in (filters.division ? 1 : 4)" :key="division" :title="$t('Division :divisionname', { divisionname: filters.division || 'A' })" :subtitle="$t(':teams teams · :matches matches each', { teams: 11, matches: 10 })" link-text="View stats" :skeleton="true" :divider="false">
        <table-skeleton :bare="true" :rows="8" :columns="['rank', 'name', 'stat', 'stat', 'stat', 'stat', 'stat']"></table-skeleton>
      </panel-box>
    </div>
    <div v-else-if="esportsPanel" class="px-4 md:px-8">
      <panel-box :title="esportsPanel" :subtitle="$t('Season :season', { season: filters.season || 1 })" :skeleton="true" :divider="false">
        <template v-if="shape !== 'ngs-divisions'" #right><skeleton-box class="h-10 w-full sm:w-[18.125rem] sm:ml-auto rounded"></skeleton-box></template>
        <table-skeleton v-if="shape === 'esports-hero-stats'" :bare="true" :rows="12" :columns="['hero', 'stat', 'stat', 'stat', 'stat']"></table-skeleton>
        <div v-else-if="shape === 'ngs-divisions'" class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
          <div v-for="division in 7" :key="division" class="flex flex-col gap-3 rounded bg-surface-1 px-5 py-4">
            <skeleton-box class="h-3 w-16"></skeleton-box>
            <skeleton-box class="h-6 w-24"></skeleton-box>
            <skeleton-box class="h-3 w-20"></skeleton-box>
            <skeleton-box class="h-5 w-12"></skeleton-box>
            <skeleton-box class="h-3 w-full"></skeleton-box>
          </div>
        </div>
        <div v-else class="grid sm:grid-cols-2 md:grid-cols-3 2xl:grid-cols-4 gap-4">
          <div v-for="team in 8" :key="team" class="flex flex-col items-center gap-3 rounded bg-surface-1 px-4 py-5">
            <skeleton-box class="w-24 h-24 rounded-lg"></skeleton-box>
            <skeleton-box class="h-4 w-32"></skeleton-box>
            <skeleton-box class="h-3 w-20"></skeleton-box>
          </div>
        </div>
      </panel-box>
    </div>

    <!-- The Talent Builder's pieces -->
    <talent-builder-skeleton v-else-if="['pick', 'selected'].includes(shape)" :piece="shape" :hero="filters.hero" :horizontal="filters.layout === 'horizontal'"></talent-builder-skeleton>
    <div v-else-if="shape === 'replays'" class="overflow-hidden">
      <table-skeleton class="min-w-[44rem]" :bare="true" :rows="8" :columns="['text', 'talentrow', 'stat', 'stat']" :widths="['16%', 'minmax(0, 1fr)', '9%', '9%']" :dense="true"></table-skeleton>
    </div>
    <div v-else-if="shape === 'suggestions'" class="flex flex-col gap-2">
      <div v-for="level in openLevels" :key="level" class="flex items-center gap-3 rounded-lg bg-surface-1 px-3 py-2">
        <skeleton-box class="w-8 h-5 shrink-0 rounded-md"></skeleton-box>
        <skeleton-box class="w-8 h-8 shrink-0 !rounded-full"></skeleton-box>
        <span class="flex flex-col gap-1 flex-1"><skeleton-box class="h-4 w-32"></skeleton-box><skeleton-box class="h-3 w-20"></skeleton-box></span>
        <span class="skeleton-text font-semibold">00.00%</span>
      </div>
    </div>
    <skeleton-box v-else-if="shape === 'paths'" class="w-full aspect-[2/1] rounded-panel"></skeleton-box>

    <table-skeleton v-else :bare="true" :rows="8"></table-skeleton>
  </div>
</template>

<script>
import { recipeGroups, recipeShownAs, shownColumns, withMath } from '../../utils/recipes';

const LISTS = { player: 'players', hero: 'heroes', map: 'maps', role: 'roles' };
// Components whose skeleton is the same as a profile panel's
const SHAPES = { 'global-talent-builds-section': 'builds', 'player-mmr-panel': 'mmr', 'player-party-size-panel': 'party' };
const ESPORTS_PANELS = { 'esports-hero-stats': 'Overall hero stats', 'ngs-divisions': 'Divisions', 'esports-teams': 'Teams', 'esports-organizations': 'Teams' };
// The builds the server lists, and the rows of a recipe that doesn't say how many it keeps
const BUILDS = 7;
const ROWS = 10;
// A long list's skeleton stops here
const MAX_ROWS = 25;

export default {
  name: 'DashboardSkeleton',
  inject: ['dashboardCanvas', 'regionsmap'],
  props: {
    // As the card's own component takes them
    card: { type: Object, required: true },
    cardType: { type: Object, required: true },
  },
  computed: {
    kind() {
      return this.cardType.kind;
    },
    filters() {
      return this.card.filters;
    },
    shape() {
      if (this.kind === 'recipe') {
        return this.recipeShow === 'builds' ? 'builds' : null;
      }
      if (this.cardType.piece === 'combinations') {
        return 'builds';
      }
      return this.cardType.section || this.cardType.piece || SHAPES[this.cardType.component] || this.cardType.component;
    },
    // A card with no frame draws its own (DashboardCardNode's bare)
    ownCard() {
      return !!this.cardType.frameless && !!this.filters.bare;
    },
    esportsPanel() {
      return ESPORTS_PANELS[this.shape];
    },
    // Every picked subject, times the heroes (maps, roles) each player is shown on
    statRows() {
      const { subject, group } = this.cardType;
      const count = kind => this.filters[LISTS[kind]]?.length || 0;
      return Math.min(MAX_ROWS, count(LISTS[subject] ? subject : 'player') * (LISTS[group] ? count(group) : 1));
    },
    buildRows() {
      return this.kind === 'recipe' ? this.recipeRows : BUILDS;
    },
    // The button above the table
    buildsInfo() {
      return this.kind !== 'recipe' && this.cardType.props?.columnInfo !== false;
    },
    recipe() {
      return this.filters.recipe || { steps: [], show: 'table' };
    },
    recipeShow() {
      return recipeShownAs(this.dashboardCanvas.cardTypes.recipes, recipeGroups(this.recipe), this.recipeColumns, this.recipe.show);
    },
    recipeRows() {
      if (this.recipe.score) {
        return BUILDS;
      }
      const tops = this.recipe.steps.filter(step => step.do === 'keep' && step.how === 'top').map(step => Number(step.count));
      if (this.recipe.steps.some(step => step.do === 'each_level')) {
        return 1;
      }
      if (!recipeGroups(this.recipe).length) {
        return 1;
      }
      return Math.min(MAX_ROWS, ...(tops.length ? tops : [ROWS]));
    },
    recipeColumns() {
      const { steps, compare } = this.recipe;
      return shownColumns(withMath(this.dashboardCanvas.cardTypes.recipes, steps), steps, compare);
    },
    recipeCells() {
      const groups = recipeGroups(this.recipe).map(group => (['build', 'level_build'].includes(group) ? 'talentrow' : group === 'hero' || group.startsWith('talent_') ? 'hero' : 'text'));
      return [...groups, ...this.recipeColumns.map(() => 'stat')];
    },
    partyPrefix() {
      return this.cardType.props?.prefix || 'stack_';
    },
    // The party card with no games: its labels and empty bars
    emptyPartyData() {
      return Object.fromEntries(['one', 'two', 'three', 'four', 'five'].flatMap(size => ['wins', 'losses', 'win_rate'].map(field => [`${this.partyPrefix}${size}_${field}`, 0])));
    },
    // Suggestions: one for each level without a talent
    openLevels() {
      return Math.max(1, 7 - Object.values(this.filters.build || {}).filter(id => id != null).length);
    },
  },
};
</script>
