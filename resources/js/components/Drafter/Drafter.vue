<template>
  <div>
    <!-- Title on the left, the filters in their card beside it, as on the player pages -->
    <player-page-top>
      <template #heading>
        <page-heading :heading="'Drafter'" :subheading="'Draft helper'"></page-heading>
      </template>
      <!-- Locked once the draft starts, so the suggestions don't shift under it; Reset draft unlocks them. Over the locked
           filters a note follows the cursor (a tap shows it on phones) -->
      <div @mousemove="showLockTip" @click="showLockTip" @mouseleave="lockTip = null">
      <filters
        :class="{ 'opacity-50 pointer-events-none select-none': draftStarted }"
        :inert="draftStarted || null"
        :isLoading="isLoading"
        :onFilter="filterData"
        :filters="drafterFilters"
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
        :gametypedefault="gametypedefault"
        :includetimeframe="true"
        :includeregion="true"
        :includeherolevel="true"
        :includesinglegamemap="true"
        :includeplayerrank="true"
        :includeherorank="true"
        :includerolerank="true"
        :includemaprank="true"
        :autoapply="true"
      ></filters>
      </div>
      <Teleport to="body">
        <div v-if="draftStarted && lockTip" class="fixed z-[55] -translate-y-full pointer-events-none max-w-[16rem] bg-surface-4 text-sm text-soft rounded px-3 py-2 drop-shadow-md" :style="{ left: lockTip.x + 'px', top: lockTip.y + 'px' }">{{ $t('Filters cannot be changed until the draft is reset') }}</div>
      </Teleport>
    </player-page-top>

    <div class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- Whose turn it is, the whole ban and pick order, and the draft controls -->
      <div class="bg-surface rounded-panel px-4 md:px-6 py-3 flex flex-wrap items-center gap-x-6 gap-y-3">
        <div class="shrink-0 w-[15rem]">
          <span class="block text-xs font-semibold uppercase tracking-wider text-subtext">{{ $t('Now') }}</span>
          <span class="flex items-center gap-2.5 text-lg font-semibold">
            <span v-if="!draftComplete" :class="['w-2.5 h-2.5 rounded-full shrink-0', currentTeam === 'team1' ? 'bg-teal' : 'bg-red']"></span>
            {{ stepLabel }}
          </span>
        </div>
        <!-- The draft as a timeline: a lane per team, each step in its own column in draft order, grouped by phase.
             Steps taken show their hero and can be clicked to go back to them -->
        <!-- Padded inside and pulled back out, so the scroll box doesn't crop the current step's glow -->
        <div class="flex items-stretch gap-4 min-w-0 overflow-x-auto p-3 -m-3">
          <div class="grid grid-rows-[1rem_2.5rem_2.5rem] gap-y-2 shrink-0 text-sm font-semibold">
            <span></span>
            <span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-teal"></span>{{ $t('You') }}</span>
            <span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-red"></span>{{ $t('Enemy') }}</span>
          </div>
          <template v-for="(phase, phaseIndex) in draftPhases" :key="phaseIndex">
            <div v-if="phaseIndex > 0" class="w-px bg-gray-dark shrink-0"></div>
            <div class="grid grid-rows-[1rem_2.5rem_2.5rem] gap-y-2 gap-x-1.5 shrink-0" :style="{ gridTemplateColumns: `repeat(${phase.steps.length}, 2.625rem)` }">
              <span class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-subtext whitespace-nowrap" :style="{ gridColumn: `1 / span ${phase.steps.length}` }">
                <span v-if="phase.ban" class="text-sm font-normal leading-none">⊘</span>{{ $t(phase.ban ? 'Bans' : 'Picks') }}
              </span>
              <button v-for="(index, column) in phase.steps" :key="pickOrder[index]" type="button" :disabled="index >= currentPick || (isLoading && !mockDraft)"
                :style="{ gridColumn: column + 1, gridRow: pickOrder[index].startsWith('team1') ? 2 : 3 }"
                :title="timelineTitle(index)"
                :aria-label="timelineTitle(index)"
                :class="['relative w-full h-full flex items-center justify-center text-xs font-bold disabled:cursor-default', stepClass(index)]"
                @click="goBackTo(index)">
                <dashed-outline v-if="stepDashed(index)" :class="pickOrder[index].startsWith('team1') ? 'text-teal' : 'text-lred'"></dashed-outline>
                <template v-if="index < currentPick && slotHero(pickOrder[index])">
                  <span v-if="phase.ban" class="relative w-10 h-10">
                    <span class="absolute inset-0 rounded-full bg-cover bg-center opacity-60" :style="slotStyle(pickOrder[index])"></span>
                    <span :class="['absolute inset-0 rounded-full border-2', pickOrder[index].startsWith('team1') ? 'border-[rgba(0,153,148,0.8)]' : 'border-[rgba(228,74,35,0.8)]']"></span>
                  </span>
                  <span v-else :class="['w-10 h-10 rounded-full bg-cover bg-center border-2', pickOrder[index].startsWith('team1') ? 'border-teal' : 'border-red']" :style="slotStyle(pickOrder[index])"></span>
                  <!-- A ban's portrait is struck through -->
                  <span v-if="phase.ban" :class="['absolute inset-0 m-auto w-10 h-10 rounded-full', pickOrder[index].startsWith('team1') ? 'ban-strike-teal' : 'ban-strike-red']"></span>
                </template>
                <span v-else-if="picks[index]?.heroId === null" class="text-subtext" aria-hidden="true">—</span>
                <template v-else-if="phase.ban">⊘&nbsp;{{ slotNumber(pickOrder[index]) }}</template>
                <template v-else>P{{ slotNumber(pickOrder[index]) }}</template>
              </button>
            </div>
          </template>
        </div>
        <div class="flex flex-wrap items-center gap-3 ml-auto">
          <label class="flex items-center gap-2 text-sm text-subtext cursor-pointer">
            <input type="checkbox" class="form-checkbox" :checked="mockDraft" @change="setMockDraft($event.target.checked)">{{ $t('No data') }}
          </label>
          <custom-button :text="'Swap sides'" :alt="'Swap sides'" color="blue" :ignoreclick="true" @click="swapSides"></custom-button>
          <custom-button :text="'Reset draft'" :alt="'Reset draft'" color="red" :ignoreclick="true" @click="restartDraft"></custom-button>
        </div>
      </div>

      <div class="grid xl:grid-cols-[320fr_1220fr_320fr] gap-6 items-stretch">
        <!-- Your team, then the hero board, then the enemy team -->
        <div v-for="team in ['team1', 'team2']" :key="team" :class="['bg-surface rounded-panel p-4 md:p-6 flex flex-col gap-5 min-w-0', team === 'team1' ? 'xl:order-1' : 'xl:order-3']">
          <h3 class="flex items-center gap-2.5 text-xl font-bold">
            <span :class="['w-1 h-5 rounded-full', team === 'team1' ? 'bg-teal' : 'bg-red']"></span>{{ team === 'team1' ? $t('Your team') : $t('Enemy team') }}
          </h3>
          <div class="flex flex-col gap-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-subtext">{{ $t('Bans') }}</span>
            <div class="grid grid-cols-3 gap-2">
              <div v-for="ban in [1, 2, 3]" :key="ban"
                :class="['relative h-[4.75rem] rounded-lg flex flex-col items-center justify-center gap-1 px-1 min-w-0 border-2', slotTaken(team + '-ban' + ban) ? 'bg-surface-1 border-surface-1'
                  : ['border-transparent', isActive(team + '-ban' + ban) ? (team === 'team1' ? 'bg-teal/15' : 'bg-red/15') : 'bg-surface-1']]">
                <dashed-outline v-if="!slotTaken(team + '-ban' + ban)" :class="team === 'team1' ? 'text-teal' : 'text-lred'"></dashed-outline>
                <template v-if="slotHero(team + '-ban' + ban)">
                  <span class="relative w-10 h-10 shrink-0">
                    <span class="absolute inset-0 rounded-full bg-cover bg-center opacity-60" :style="slotStyle(team + '-ban' + ban)"></span>
                    <span :class="['absolute inset-0 rounded-full border-2', team === 'team1' ? 'border-[rgba(0,153,148,0.8)]' : 'border-[rgba(228,74,35,0.8)]']"></span>
                    <span :class="['absolute inset-0 rounded-full', team === 'team1' ? 'ban-strike-teal' : 'ban-strike-red']"></span>
                  </span>
                  <span class="text-xs text-subtext truncate max-w-full">{{ $heroName(slotHero(team + '-ban' + ban)) }}</span>
                </template>
                <span v-else-if="slotTaken(team + '-ban' + ban)" class="text-xs text-subtext text-center">{{ $t('No Ban') }}</span>
              </div>
            </div>
          </div>
          <!-- The slots keep their own height: stretched to the board, they grew whenever the board did (No data off) -->
          <div class="flex flex-col gap-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-subtext">{{ $t('Picks') }}</span>
            <div class="flex flex-col gap-2">
              <team-slot v-for="pick in [1, 2, 3, 4, 5]" :key="pick"
                :color="team === 'team1' ? 'teal' : 'red'"
                :hero="slotHero(team + '-pick' + pick)"
                :active="isActive(team + '-pick' + pick)"
                :title="slotHero(team + '-pick' + pick) ? $heroName(slotHero(team + '-pick' + pick)) : $t('Pick :number', { number: pick })"
                :status="slotHero(team + '-pick' + pick) ? $t('Pick :number', { number: pick }) + ' · ' + $t(slotHero(team + '-pick' + pick).new_role) : isActive(team + '-pick' + pick) ? $t('Picking now...') : $t('Waiting')"
                :status-highlight="!slotHero(team + '-pick' + pick) && isActive(team + '-pick' + pick)"></team-slot>
            </div>
          </div>
        </div>

        <!-- The draft is in the address, so a retry or a reload carries on from it -->
        <error-card v-if="boardError" class="xl:order-2" :status="boardError.status" :message="$t('Something went wrong loading the draft data. Your draft is saved in the page address, so Try again or reload the page to carry on where you left off.')" @retry="boardError.retry"></error-card>
        <hero-board v-else class="xl:order-2" :heroes="visibleSuggestions" :loading="waiting" :glow-ids="glowIds" :pick-text="draftComplete ? null : (isBanStep ? 'Ban' : 'Pick')" @pick="pickHero">
          <template #header>
            <draft-win-rates v-if="!mockDraft && !isLoading" :taken-heroes="takenHeroes" :hero-stats="heroStats" :adjusted-rates="adjustedRates"></draft-win-rates>
          </template>
          <template #controls>
            <tab-button v-if="!mockDraft" :small="true" :tabs="sortTabs" :ignoreclick="true" :overridedefaultside="sortMode" @tab-click="sortMode = $event"></tab-button>
            <tab-button v-if="!mockDraft" :small="true" :tabs="suggestTabs" :ignoreclick="true" :overridedefaultside="suggestBy" @tab-click="suggestBy = $event"></tab-button>
          </template>
          <template v-if="isBanStep" #first>
            <button type="button" class="group flex flex-col items-center gap-1.5 min-w-0" @click="skipBan">
              <span class="w-16 h-16 rounded-full bg-surface-3 group-hover:bg-surface-4 flex items-center justify-center text-2xl text-subtext" aria-hidden="true">⊘</span>
              <span class="text-xs text-subtext text-center truncate max-w-full">{{ $t('No Ban') }}</span>
            </button>
          </template>
          <template #above>
            <!-- Stacked layouts: the board is below both teams, far from the draft bar, so whose turn it is shows here too -->
            <div :class="['xl:hidden rounded bg-surface-1 border-l-4 px-5 py-3', draftComplete ? 'border-gray-dark' : currentTeam === 'team1' ? 'border-teal' : 'border-red']">
              <span class="block text-xs font-semibold uppercase tracking-wider text-subtext">{{ $t('Now') }}</span>
              <span class="flex items-center gap-2.5 text-lg font-semibold">
                <span v-if="!draftComplete" :class="['w-2.5 h-2.5 rounded-full shrink-0', currentTeam === 'team1' ? 'bg-teal' : 'bg-red']"></span>
                {{ stepLabel }}
              </span>
            </div>
            <!-- The three best HP Draft Values for this step. It always keeps its place, so the board doesn't move as the draft goes on -->
            <div v-if="!mockDraft" :class="['rounded bg-[rgba(245,197,66,0.08)] px-5 py-4 min-h-[4.75rem] flex flex-wrap items-center gap-x-6 gap-y-3', { invisible: !waiting && !topSuggestions.length }]">
              <loading-component v-if="waiting" :compact="true" :textoverride="true">{{ $t('Loading draft options...') }}</loading-component>
              <template v-else>
              <div class="flex flex-col">
                <div class="flex items-center gap-2">
                  <span class="font-semibold text-[#f5c542]">{{ isBanStep ? $t('Suggested bans') : $t('Suggested picks') }}</span>
                  <round-image class="text-xs" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true" :popupHoverable="true">
                    <div class="text-sm p-2 text-left">
                      <p>{{ $t('HP Draft Value combines how often a hero is taken at that point in the draft with their win rate, bans, and the team compositions they fit into.') }}</p>
                      <a href="/FAQ#drafter-stats" class="inline-flex items-center mt-2 link-more">{{ $t('Read more in the FAQ') }}</a>
                    </div>
                  </round-image>
                </div>
                <span class="text-sm text-subtext">{{ $t(suggestMetric.caption) }}</span>
              </div>
              <button v-for="hero in topSuggestions" :key="hero.id" type="button" class="flex items-center gap-2.5 rounded-full bg-surface-1 hover:bg-surface-3 transition-colors pl-1 pr-4 py-1" @click="pickHero(hero)">
                <img :src="'/images/heroes/' + hero.short_name + '.png'" :alt="$heroName(hero)" class="w-9 h-9 rounded-full object-cover">
                <span class="flex flex-col items-start leading-tight">
                  <span class="text-sm font-semibold">{{ $heroName(hero) }}</span>
                  <span class="text-xs text-header">{{ suggestMetric.format(hero) }}</span>
                </span>
              </button>
              </template>
            </div>
          </template>
          <template #popup="{ hero }">
            <h2>{{ $heroName(hero) }}</h2>
            <div v-if="!mockDraft && !hero.unavailable" class="text-left">
                  <p>{{ $t('HP Draft Value: :value', { value: hero.value.toFixed(2) }) }}</p>
                  <p>{{ isBanStep ? $t('Games Banned') : $t('Games') }}: {{ hero.games.toLocaleString('en-US') }}</p>
                  <p>{{ $t('Influence: :influence', { influence: hero.influence }) }}</p>
                  <p v-if="isBanStep">{{ $t('Ban Rate: :rate%', { rate: hero.ban_rate }) }}</p>
                  <p>{{ $t('Win Rate: :rate%', { rate: hero.win_rate }) }}</p>
                  <p>Win Rate Confidence: &plusmn; {{ hero.confidence }}%</p>
                  <p>{{ $t('Draft Pick Order Rate: :percent%', { percent: hero.pick_order_percent.toFixed(2) }) }}</p>
            </div>
          </template>
          <template #badge="{ hero }">
            <span v-if="takenHeroes[hero.id]" :class="['absolute top-6 left-1/2 -translate-x-1/2 z-10 px-1.5 py-0.5 rounded-[0.25rem] text-2xs font-bold uppercase tracking-wide text-white', takenHeroes[hero.id].ban ? 'bg-surface-4' : takenHeroes[hero.id].ours ? 'bg-teal' : 'bg-red']">{{ takenHeroes[hero.id].ban ? $t('Banned') : $t('Picked') }}</span>
          </template>
        </hero-board>
      </div>
    </div>
  </div>
</template>

<script>
const PICK_ORDER_TEAM1_FIRST = [
  'team1-ban1', 'team2-ban1', 'team1-ban2', 'team2-ban2',
  'team1-pick1', 'team2-pick1', 'team2-pick2', 'team1-pick2', 'team1-pick3',
  'team2-ban3', 'team1-ban3',
  'team2-pick3', 'team2-pick4', 'team1-pick4', 'team1-pick5', 'team2-pick5',
];
const PICK_ORDER_TEAM2_FIRST = PICK_ORDER_TEAM1_FIRST.map(slot => slot.startsWith('team1') ? slot.replace('team1', 'team2') : slot.replace('team2', 'team1'));

// Pick numbers belonging to the first and second picking team
const FIRST_TEAM_PICKS = [4, 7, 8, 13, 14];
const SECOND_TEAM_PICKS = [5, 6, 11, 12, 15];

// Pick positions each phase's draft order rate is normalised over
const BAN_POSITIONS = [0, 1, 2, 3];
const INITIAL_POSITIONS = [4, 5, 6, 7, 8, 11, 12, 13, 14, 15];
const COMPOSITION_POSITIONS = [4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];

const CHO = 11;
const GALL = 18;

// What the suggestions can rank by: the field on each suggestion, the strip's caption, and how each hero's figure reads
const SUGGEST_METRICS = {
  value: { label: 'HP Value', field: 'value', caption: 'Best HP Draft Value for this step', format: 'Value :value', round: value => Math.round(value) },
  win_rate: { label: 'Win Rate', field: 'win_rate', caption: 'Highest win rate in these filters', format: ':value% win', round: value => value.toFixed(1) },
  influence: { label: 'Influence', field: 'influence', caption: 'Highest influence in these filters', format: 'Influence :value', round: value => Math.round(value) },
  pick_order: { label: 'Draft Pick Order', field: 'pick_order_percent', caption: 'Most often taken at this step', format: ':value% at this step', round: value => value.toFixed(1) },
};
export default {
  name: 'Drafter',
  props: {
    heroes: {
      type: Array,
      required: true,
    },
    filters: {
      type: Object,
      required: true,
    },
    gametypedefault: Array,
    defaulttimeframe: Array,
    urlparameters: Object,
    patreonUser: {
      type: Boolean,
      default: false,
    },
  },
  data() {
    return {
      mockDraft: false,
      // team1 is your team, team2 the enemy; this is whichever bans and picks first
      firstPickTeam: 'team1',
      picks: [],
      // The hero board: best HP Draft Value first, or A-Z
      sortMode: 'value',
      // What the suggestions rank by: one of suggestTabs' keys
      suggestBy: 'value',

      isLoading: false,
      loadError: null,
      heroStats: {},
      adjustedRates: null,
      totalGames: 0,
      draftOrder: {},
      compositions: {},
      compositionsLoading: false,
      compositionsLoadError: null,
      loadId: 0,
      // Where the locked-filters note sits, while the cursor is over them
      lockTip: null,

      timeframe: null,
      // Builds, or 'major_grouped' when the bar sends a whole sub patch (2.57.1)
      timeframetype: 'minor',
      gametype: null,
      region: null,
      herolevel: null,
      gamemap: null,
      playerrank: null,
      herorank: null,
      rolerank: null,
      maprank: null,
    };
  },
  created() {
    this.timeframe = this.defaulttimeframe;
    this.gametype = this.gametypedefault;

    if (this.urlparameters) {
      this.setURLParameters();
    }
  },
  mounted() {
    this.loadBaseData();
  },
  watch: {
    queryString(query) {
      history.replaceState(null, null, location.pathname + query);
    },
    async needsHeroStrength(needed) {
      if (!needed) return;
      const loadId = this.loadId;
      // One optional request per filter load, including a draft restored from the URL.
      this.adjustedRates = {};
      try {
        const { data } = await this.$globalAsyncPost('/api/v1/drafter/hero-strength', this.filterParameters());
        if (this.loadId === loadId) this.adjustedRates = { ...data };
      } catch {
        // Keep both teams on the historical averages if the adjustment is unavailable.
      }
    },
  },
  computed: {
    needsHeroStrength() {
      return !this.mockDraft && !this.isLoading && !this.loadError && !this.adjustedRates
        && this.totalGames > 0 && Object.values(this.takenHeroes).some(slot => !slot.ban);
    },
    // The filters and the draft in the address: a reload, Back or a shared link opens the same draft. A Cho'gall half filled
    // in automatically isn't written; it comes back with the half that brought it
    queryString() {
      const rankNames = ranks => ranks.map(code => this.filters.rank_tiers.find(tier => tier.code == code)?.name).filter(Boolean);
      const params = [
        ['timeframe_type', this.timeframetype],
        ['timeframe', this.timeframe],
        ['game_type', this.gametype],
        ['region', this.region],
        ['hero_level', this.herolevel],
        ['game_map', this.gamemap],
        ['league_tier', this.playerrank && rankNames(this.playerrank)],
        ['hero_league_tier', this.herorank && rankNames(this.herorank)],
        ['role_league_tier', this.rolerank && rankNames(this.rolerank)],
        ['map_league_tier', this.maprank && rankNames(this.maprank)],
        ['first', this.firstPickTeam === 'team2' ? 'enemy' : null],
        ['nodata', this.mockDraft ? 1 : null],
        ['draft', this.picks.filter(pick => !pick.auto).map(pick => pick.heroId === null ? '-' : this.heroesById[pick.heroId]?.short_name)],
      ];
      return '?' + params
        .filter(([, value]) => value !== null && value !== undefined && !(Array.isArray(value) && !value.length))
        .map(([key, value]) => key + '=' + encodeURIComponent(Array.isArray(value) ? value.join(',') : value).replace(/%2C/g, ','))
        .join('&');
    },
    drafterFilters() {
      return { ...this.filters, timeframes: this.filters.timeframes.slice(0, 5) };
    },
    pickOrder() {
      return this.firstPickTeam === 'team1' ? PICK_ORDER_TEAM1_FIRST : PICK_ORDER_TEAM2_FIRST;
    },
    currentTeam() {
      return (this.pickOrder[this.currentPick] || '').startsWith('team1') ? 'team1' : 'team2';
    },
    // "Your team · Ban 1"
    stepLabel() {
      return this.draftComplete ? this.$t('Draft complete') : this.slotLabel(this.pickOrder[this.currentPick]);
    },
    draftPhases() {
      return [
        { ban: true, steps: [0, 1, 2, 3] },
        { ban: false, steps: [4, 5, 6, 7, 8] },
        { ban: true, steps: [9, 10] },
        { ban: false, steps: [11, 12, 13, 14, 15] },
      ];
    },
    // Hero id -> who took it and how, for the board's Picked / Banned badges
    takenHeroes() {
      const heroes = {};
      for (const [index, pick] of this.picks.entries()) {
        if (pick.heroId === null) continue;
        const slotId = this.pickOrder[index];
        heroes[pick.heroId] = { ours: slotId.startsWith('team1'), ban: slotId.includes('ban') };
      }
      return heroes;
    },
    sortTabs() {
      return [{ key: 'value', text: 'Suggested' }, { key: 'alpha', text: 'A–Z' }];
    },
    suggestTabs() {
      return Object.entries(SUGGEST_METRICS).map(([key, metric]) => ({ key, text: metric.label }));
    },
    suggestMetric() {
      const metric = SUGGEST_METRICS[this.suggestBy] || SUGGEST_METRICS.value;
      return { ...metric, format: hero => this.$t(metric.format, { value: metric.round(Number(hero[metric.field]) || 0) }) };
    },
    // The heroes that can be taken now, best first by the chosen metric
    rankedSuggestions() {
      const field = this.suggestMetric.field;
      return this.suggestions.slice().sort((a, b) => (Number(b[field]) || 0) - (Number(a[field]) || 0));
    },
    topSuggestions() {
      const field = this.suggestMetric.field;
      return this.rankedSuggestions.filter(hero => !hero.unavailable && Number(hero[field]) > 0).slice(0, 3);
    },
    // The strip's heroes glow on the board too
    glowIds() {
      return new Set(this.mockDraft ? [] : this.topSuggestions.map(hero => hero.id));
    },
    currentPick() {
      return this.picks.length;
    },
    draftStarted() {
      return this.picks.length > 0;
    },
    draftComplete() {
      return this.currentPick >= this.pickOrder.length;
    },
    isBanStep() {
      return this.pickOrder[this.currentPick]?.includes('-ban') ?? false;
    },
    hasDoublePick() {
      const nextSlot = this.pickOrder[this.currentPick + 1];
      return !this.isBanStep && (nextSlot?.startsWith(`${this.currentTeam}-pick`) ?? false);
    },
    pickedIds() {
      return this.picks.map(pick => pick.heroId).filter(heroId => heroId !== null);
    },
    heroesById() {
      return Object.fromEntries(this.heroes.map(hero => [hero.id, hero]));
    },
    suggestions() {
      if (this.draftComplete) return [];
      if (this.mockDraft) {
        return this.heroes
          .filter(hero => !this.isTaken(hero.id))
          .map(hero => this.markBlocked(this.buildSuggestion(hero, 0, 0, null)));
      }

      let list;
      if (this.currentPick <= 3) {
        list = this.banSuggestions();
      } else if (this.currentPick <= 5) {
        list = this.initialSuggestions();
      } else {
        list = this.compositionSuggestions();
      }
      return list.sort((a, b) => b.value - a.value).map(hero => this.markBlocked(hero));
    },
    // Heroes from the most played composition containing the team's current roles,
    // with games played zeroed for roles the team has already filled
    // Compositions are only used from pick 6 on
    needsCompositions() {
      return !this.mockDraft && this.currentPick >= 6 && !this.draftComplete;
    },
    // Compositions only matter once the draft reaches them
    boardError() {
      return this.mockDraft ? null : this.loadError || (this.needsCompositions ? this.compositionsLoadError : null);
    },
    waiting() {
      return !this.mockDraft && (this.isLoading || (this.needsCompositions && this.compositionsLoading));
    },
    compositionData() {
      if (this.mockDraft || this.loadError || this.currentPick < 6 || this.draftComplete) return null;

      const knownRoles = new Set(Object.values(this.compositions).flatMap(composition => composition.roles));
      const teamRoles = this.compositionTeamPicks()
        .map(heroId => this.heroesById[heroId]?.new_role)
        .filter(role => knownRoles.has(role));

      const remaining = roles => {
        const counts = {};
        roles.forEach(role => { counts[role] = (counts[role] || 0) + 1; });
        teamRoles.forEach(role => { counts[role] = (counts[role] || 0) - 1; });
        return counts;
      };

      let best = null;
      for (const composition of Object.values(this.compositions)) {
        if (best && composition.games <= best.games) continue;
        if (Object.values(remaining(composition.roles)).every(count => count >= 0)) {
          best = composition;
        }
      }
      if (!best) return [];

      const remainingRoles = remaining(best.roles);
      return Object.entries(best.heroes)
        .filter(([heroId]) => this.heroesById[heroId])
        .map(([heroId, games]) => ({
          hero_id: Number(heroId),
          games_played: remainingRoles[this.heroesById[heroId].new_role] ? games : 0,
        }));
    },
    visibleSuggestions() {
      const byName = (a, b) => this.$heroName(a).localeCompare(this.$heroName(b));
      // Every hero, so the board keeps its size; ones that can't be taken now are marked and go last
      const available = new Set(this.suggestions.map(hero => hero.id));
      const unavailable = this.heroes
        .filter(hero => !available.has(hero.id))
        .map(hero => ({ ...hero, unavailable: true }))
        .sort(byName);
      const heroes = this.rankedSuggestions;
      return this.sortMode === 'alpha' || this.mockDraft
        ? [...heroes, ...unavailable].sort(byName)
        : [...heroes, ...unavailable];
    },
  },
  methods: {
    slotLabel(slotId) {
      const [, team, kind, number] = slotId.match(/^(team\d)-(ban|pick)(\d)$/);
      return (team === 'team1' ? this.$t('Your team') : this.$t('Enemy team')) + ' · ' + (kind === 'ban' ? this.$t('Ban :number', { number }) : this.$t('Pick :number', { number }));
    },
    isActive(slotId) {
      return !this.draftComplete && this.pickOrder[this.currentPick] === slotId;
    },
    timelineTitle(index) {
      const label = this.slotLabel(this.pickOrder[index]);
      if (index >= this.currentPick) return label;
      const step = this.picks[index].heroId === null ? label + ' · ' + this.$t('No Ban') : label;
      return this.$t('Go back to :step', { step });
    },
    // The order bar: the current step solid, the rest tinted by team, steps already taken faded
    slotNumber(slotId) {
      return slotId.slice(-1);
    },
    // Timeline steps: taken ones are their portrait; picks to come are solid team-coloured chips, bans to come dashed
    // outlines, and the current step has a solid border that pulses
    stepClass(index) {
      const slotId = this.pickOrder[index];
      const ours = slotId.startsWith('team1');
      if (index < this.currentPick) {
        return 'rounded-full hover:brightness-125 transition-[filter]';
      }
      const current = index === this.currentPick && !this.draftComplete;
      const pulse = ours ? 'border-2 border-lteal draft-pulse-teal' : 'border-2 border-lred draft-pulse-red';
      if (slotId.includes('ban')) {
        return ['rounded-lg bg-surface-1', ours ? 'text-lteal' : 'text-lred', current ? pulse : ''];
      }
      return ['rounded-lg text-white', ours ? 'bg-teal' : 'bg-red', current ? pulse : ''];
    },
    // A ban still to come, other than the current step, gets a dashed outline
    stepDashed(index) {
      return this.pickOrder[index].includes('ban') && index >= this.currentPick && !(index === this.currentPick && !this.draftComplete);
    },
    swapSides() {
      this.firstPickTeam = this.firstPickTeam === 'team1' ? 'team2' : 'team1';
    },
    setMockDraft(mock) {
      this.mockDraft = mock;
      if (!mock) {
        this.loadBaseData();
      }
    },
    slotTaken(slotId) {
      return this.picks[this.pickOrder.indexOf(slotId)] !== undefined;
    },
    slotHero(slotId) {
      const index = this.pickOrder.indexOf(slotId);
      const pick = this.picks[index];
      return pick ? this.heroesById[pick.heroId] : null;
    },
    slotStyle(slotId) {
      const hero = this.slotHero(slotId);
      return hero ? { backgroundImage: 'url(/images/heroes/' + hero.short_name + '.png)' } : {};
    },
    pickHero(hero) {
      if (this.waiting || this.boardError || this.draftComplete || this.isExcluded(hero.id)) return;

      this.addPick(hero.id);
    },
    addPick(heroId) {
      const pairPick = !this.isBanStep && (heroId === CHO || heroId === GALL);
      this.picks.push({ heroId, auto: false });

      // Picking either half of Cho'gall fills the team's next slot with the other half
      if (pairPick) {
        this.picks.push({ heroId: heroId === CHO ? GALL : CHO, auto: true });
      }
    },
    setURLParameters() {
      const list = key => this.urlparameters[key] ? String(this.urlparameters[key]).split(',') : null;
      const rankCodes = key => list(key)?.map(name => this.filters.rank_tiers.find(tier => tier.name.toLowerCase() === name.toLowerCase())?.code).filter(code => code !== undefined) || null;

      if (this.urlparameters.timeframe_type) this.timeframetype = this.urlparameters.timeframe_type;
      this.timeframe = list('timeframe') || this.timeframe;
      this.gametype = list('game_type') || this.gametype;
      this.region = list('region');
      this.herolevel = list('hero_level');
      this.gamemap = list('game_map');
      this.playerrank = rankCodes('league_tier');
      this.herorank = rankCodes('hero_league_tier');
      this.rolerank = rankCodes('role_league_tier');
      this.maprank = rankCodes('map_league_tier');
      if (this.urlparameters.first === 'enemy') this.firstPickTeam = 'team2';
      if (this.urlparameters.nodata) this.mockDraft = true;

      // The draft's steps in order; anything that doesn't fit (an unknown or repeated hero, a skipped pick) ends it there
      const byShortName = Object.fromEntries(this.heroes.map(hero => [hero.short_name, hero.id]));
      for (const name of list('draft') || []) {
        if (this.currentPick >= this.pickOrder.length) break;
        if (name === '-') {
          if (!this.isBanStep) break;
          this.picks.push({ heroId: null, auto: false });
          continue;
        }
        const heroId = byShortName[name];
        if (heroId === undefined || this.isExcluded(heroId)) break;
        this.addPick(heroId);
      }
    },
    skipBan() {
      if (!this.isBanStep || this.waiting) return;
      this.picks.push({ heroId: null, auto: false });
    },
    // Undo every step from this one on; a Cho'gall half filled in automatically goes back with the half that brought it
    goBackTo(index) {
      if ((this.isLoading && !this.mockDraft) || index >= this.currentPick) return;
      const keep = this.picks[index]?.auto ? index - 1 : index;
      // Going back further than the last step asks first (the count includes a Cho'gall half that goes with it)
      const undone = this.currentPick - keep;
      if (this.currentPick - index > 1 && !confirm(this.$t('Go back to :step? This undoes the last :count bans and picks.', { step: this.slotLabel(this.pickOrder[keep]), count: undone }))) return;
      this.picks = this.picks.slice(0, keep);
    },
    // Just above and right of the cursor, kept inside the window
    showLockTip(event) {
      if (!this.draftStarted) {
        this.lockTip = null;
        return;
      }
      this.lockTip = {
        x: Math.min(event.clientX + 14, window.innerWidth - 272),
        y: event.clientY - 12,
      };
    },
    restartDraft() {
      this.picks = [];
    },
    filterData(filteredData) {
      this.timeframe = filteredData.multi.Timeframes ? Array.from(filteredData.multi.Timeframes) : this.defaulttimeframe;
      this.timeframetype = filteredData.multi.Timeframes ? (filteredData.single['Timeframe Type'] || 'minor') : 'minor';
      this.region = filteredData.multi.Regions ? Array.from(filteredData.multi.Regions) : null;
      this.herolevel = filteredData.multi['Hero Level'] ? Array.from(filteredData.multi['Hero Level']) : null;
      this.gamemap = filteredData.single.Map ? [filteredData.single.Map] : null;
      this.playerrank = filteredData.multi['HP Player Rank'] ? Array.from(filteredData.multi['HP Player Rank']) : null;
      this.herorank = filteredData.multi['HP Hero Rank'] ? Array.from(filteredData.multi['HP Hero Rank']) : null;
      this.rolerank = filteredData.multi['HP Role Rank'] ? Array.from(filteredData.multi['HP Role Rank']) : null;
      this.maprank = filteredData.multi['HP Map Rank'] ? Array.from(filteredData.multi['HP Map Rank']) : null;

      if (!this.mockDraft) {
        this.loadBaseData();
      }
    },
    filterParameters() {
      return {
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
      };
    },
    async loadBaseData() {
      // Filters apply as they change, so an older load can finish after a newer one
      const loadId = ++this.loadId;
      this.adjustedRates = null;
      this.isLoading = true;
      this.loadError = null;
      this.compositions = {};
      this.compositionsLoading = true;
      this.compositionsLoadError = null;

      // Same parameters the Global Hero Stats page sends, so both share its cache entry
      const baseRequests = Promise.all([
        this.$globalAsyncPost('/api/v1/global/hero', {
          ...this.filterParameters(),
          statfilter: 'win_rate',
          role: null,
          hero: null,
          mirror: 0,
          groupsize: [],
        }),
        this.$globalAsyncPost('/api/v1/drafter/draft-order', this.filterParameters()),
      ]);

      // Slower and not needed until pick 6, so it's sent last and doesn't hold up the first suggestions
      this.$globalAsyncPost('/api/v1/drafter/composition', { ...this.filterParameters(), mirror: 0 })
        .then(response => {
          if (response.data.status == "failure to validate inputs") {
            throw new Error("Failure to validate inputs");
          }
          if (loadId === this.loadId) this.compositions = response.data || {};
        })
        .catch(error => { if (loadId === this.loadId) this.compositionsLoadError = this.$loadError(error, () => this.loadBaseData()); })
        .finally(() => { if (loadId === this.loadId) this.compositionsLoading = false; });

      try {
        const [statsResponse, orderResponse] = await baseRequests;
        if (loadId !== this.loadId) return;
        if (statsResponse.data.status == "failure to validate inputs" || orderResponse.data.status == "failure to validate inputs") {
          throw new Error("Failure to validate inputs");
        }

        const stats = statsResponse.data.data || [];
        this.totalGames = stats.reduce((sum, row) => sum + row.games_played, 0) / 10;
        this.heroStats = Object.fromEntries(stats.map(row => [row.hero_id, row]));
        this.draftOrder = orderResponse.data || {};
      } catch (error) {
        if (loadId === this.loadId) this.loadError = this.$loadError(error, () => this.loadBaseData());
      } finally {
        if (loadId === this.loadId) this.isLoading = false;
      }
    },
    compositionTeamPicks() {
      const pick = this.currentPick;
      const firstTeam = FIRST_TEAM_PICKS.includes(pick) || pick === 9;
      const picks = firstTeam ? FIRST_TEAM_PICKS : SECOND_TEAM_PICKS;
      return this.picks.filter((p, index) => picks.includes(index)).map(p => p.heroId);
    },
    // Share of a hero's picks within `positions` that happened at the current pick; null when never picked there
    pickOrderShare(positions, heroId) {
      const count = this.draftOrder[this.currentPick]?.[heroId];
      if (count == null) return null;
      const total = positions.reduce((sum, position) => sum + (this.draftOrder[position]?.[heroId] || 0), 0);
      return total > 0 ? count / total : null;
    },
    // Picked or banned, or the other half of a Cho'gall that's gone
    isTaken(heroId) {
      if (this.pickedIds.includes(heroId)) return true;
      return (heroId === CHO || heroId === GALL) && (this.pickedIds.includes(CHO) || this.pickedIds.includes(GALL));
    },
    isExcluded(heroId) {
      return this.isTaken(heroId) || ((heroId === CHO || heroId === GALL) && !this.isBanStep && !this.hasDoublePick);
    },
    // Cho'gall on a single pick keeps its place on the board, greyed out
    markBlocked(hero) {
      return this.isExcluded(hero.id) ? { ...hero, unavailable: true } : hero;
    },
    buildSuggestion(hero, value, games, share) {
      const stats = this.heroStats[hero.id] || {};
      return {
        ...hero,
        value,
        games,
        influence: stats.influence ?? 0,
        ban_rate: stats.ban_rate ?? 0,
        win_rate: stats.win_rate ?? 0,
        confidence: stats.confidence_interval ?? 0,
        pick_order_percent: share ? share * 100 : 0,
      };
    },
    scale(entries, max = Math.max(0, ...entries.map(entry => entry.score))) {
      return entries.map(({ hero, score, games, share }) => this.buildSuggestion(hero, max > 0 ? (score / max) * 100 : 0, games, share));
    },
    // global/hero only returns ban rate, so the count is derived back from it
    estimatedBans(heroId) {
      return Math.round(((this.heroStats[heroId]?.ban_rate || 0) / 100) * this.totalGames);
    },
    banSuggestions() {
      const entries = this.heroes
        .filter(hero => !this.isTaken(hero.id))
        .map(hero => {
          const bans = this.estimatedBans(hero.id);
          const share = this.pickOrderShare(BAN_POSITIONS, hero.id);
          return { hero, score: share ? bans * share : 0, games: bans, share };
        });
      return this.scale(entries);
    },
    initialSuggestions() {
      const entries = this.heroes
        .filter(hero => this.heroStats[hero.id] && !this.isTaken(hero.id))
        .map(hero => {
          const stats = this.heroStats[hero.id];
          const share = this.pickOrderShare(INITIAL_POSITIONS, hero.id);
          return { hero, score: share ? stats.influence * share : 0, games: stats.games_played, share };
        });
      return this.scale(entries);
    },
    compositionSuggestions() {
      const compositionGames = Object.fromEntries((this.compositionData || []).map(row => [row.hero_id, row.games_played]));
      const score = heroId => {
        const share = this.pickOrderShare(COMPOSITION_POSITIONS, heroId);
        return share ? (compositionGames[heroId] || 0) * share : 0;
      };
      // Scaled against the whole composition, picked heroes included
      const max = Math.max(0, ...Object.keys(compositionGames).map(heroId => score(Number(heroId))));

      const entries = this.heroes
        .filter(hero => !this.isTaken(hero.id))
        .map(hero => ({
          hero,
          score: score(hero.id),
          games: this.isBanStep ? this.estimatedBans(hero.id) : (this.heroStats[hero.id]?.games_played || 0),
          share: this.pickOrderShare(COMPOSITION_POSITIONS, hero.id),
        }));
      return this.scale(entries, max);
    },
  },
};
</script>
