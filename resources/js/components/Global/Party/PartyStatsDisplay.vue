<template>
  <!-- Party stats for a player or for everyone: party size win rates and a summary, then every party against every enemy party.
       With skeleton, the same layout with grey blocks while it loads; the default slot (e.g. the loading message) goes on the first panel. -->
  <div class="flex flex-col gap-8">
    <panel-box :class="{ 'relative md:!rounded-tl-none': $slots.default }">
      <slot></slot>
      <div class="grid xl:grid-cols-[3fr_2fr] gap-6">
        <player-party-size-panel :data="partySizeData" :skeleton="skeleton" :title="mode === 'global' ? 'Win Rate by Party Size' : 'Your Party Size'"></player-party-size-panel>

        <panel-box :inner="true" :title="$t('Summary')">
          <div class="grid sm:grid-cols-2 gap-4">
            <div v-for="tile in summaryTiles" :key="tile.label" class="bg-surface-2 rounded-control p-4 flex flex-col gap-1 min-w-0">
              <span :class="['text-sm text-subtext w-fit', { 'skeleton-text': skeleton }]">{{ $t(tile.label) }}</span>
              <skeleton-box v-if="skeleton" class="h-9 w-28 rounded"></skeleton-box>
              <span v-else :class="['text-3xl font-semibold leading-[1.2]', tile.class || 'text-header']">{{ tile.value }}</span>
              <skeleton-box v-if="skeleton" class="h-4 w-40 max-w-full mt-1"></skeleton-box>
              <span v-else class="text-sm text-subtext">{{ tile.caption }}</span>
            </div>
          </div>
          <p :class="['text-xs text-subtext w-fit', { 'skeleton-text': skeleton }]">{{ $t('Best / toughest: matchups with :count+ games.', { count: summaryMinGames }) }}</p>
        </panel-box>
      </div>
    </panel-box>

    <panel-box :title="$t('Party Matchups')" :subtitle="mode === 'global' ? 'Win rate by a player\'s own party, the parties of the rest of their team and the enemy party, across all players.' : 'Your win rate by your own party, your teammates\' parties and the enemy party.'" :divider="false">
      <!-- On the description's line, as the Figma -->
      <template #right>
        <div class="self-end flex flex-wrap items-center gap-x-6 gap-y-1 text-subtext">
          <span v-for="item in legend" :key="item.label" class="flex items-center gap-2">
            <span :class="['w-4 h-4 rounded-[0.25rem]', item.swatch]"></span>
            <span :class="{ 'skeleton-text': skeleton }">{{ $t(item.label, typeof item.value === 'object' ? item.value : { value: item.value }) }}</span>
          </span>
        </div>
      </template>

      <!-- Wide enough for every column; on small screens it scrolls sideways, with the site's fade and arrow showing there's more -->
      <!-- snap: on phones a swipe or arrow moves one column at a time -->
      <scroll-hint-container class="mt-2" :snap="true">
        <!-- Padded so the scroll box doesn't clip a focused row's or column's ring -->
        <div class="grid grid-cols-[auto_minmax(13rem,1.4fr)_repeat(7,minmax(7.5rem,1fr))] gap-2 min-w-[70rem] p-1">
          <!-- Which side is which -->
          <div class="col-span-2 snap-start mr-2 flex items-center gap-2 py-2 text-sm font-bold uppercase tracking-wide">
            <span class="w-2.5 h-2.5 rounded-full bg-teal shrink-0"></span>
            <span :class="{ 'skeleton-text': skeleton }">{{ $t('Your Team') }}</span>
            <span class="flex-1 h-px bg-gray-dark"></span>
          </div>
          <div class="col-span-7 flex items-center gap-3 py-2 text-sm font-bold uppercase tracking-wide">
            <span class="flex-1 h-px bg-gray-dark"></span>
            <span class="w-2.5 h-2.5 rounded-full bg-loss shrink-0"></span>
            <span :class="{ 'skeleton-text': skeleton }">{{ $t('Enemy Team') }}</span>
            <span class="flex-1 h-px bg-gray-dark"></span>
          </div>

          <!-- The enemy parties across the top -->
          <div class="col-span-2"></div>
          <!-- Clicking an enemy party (or one of yours, down the side) fades every other column (row); click it again, or
               anywhere that isn't a row or column, to clear. A row and a column together ring their crossing tile -->
          <component :is="skeleton ? 'div' : 'button'" v-for="column in compositions" :key="column.code" :type="skeleton ? null : 'button'" :title="skeleton ? null : $t('Focus this column')" data-party-focus
            :class="['snap-start flex flex-col items-center gap-2 py-1.5 rounded text-sm text-center transition-[colors,opacity]', skeleton ? 'text-subtext' : focusColumn === column.code ? 'bg-teal/20 ring-2 ring-teal text-white' : ['text-subtext hover:bg-surface-1 hover:text-white', { 'opacity-40': focusColumn }]]"
            @click="!skeleton && toggleFocus('column', column.code)">
            <span :class="['inline-flex items-center gap-1', { 'skeleton-text': skeleton }]">
              <span v-for="(size, index) in column.groups" :key="index" :class="['inline-flex gap-0.5 p-[0.1875rem] rounded-full', { 'bg-teal': size > 1 }, { invisible: skeleton }]">
                <span v-for="dot in size" :key="dot" :class="['w-2 h-2 rounded-full', size > 1 ? 'bg-white' : 'bg-subtext']"></span>
              </span>
            </span>
            <span :class="{ 'skeleton-text': skeleton }">{{ $t(column.label) }}</span>
          </component>

          <!-- A section per party size you played as; down its side, the rest of your team's parties, then a tile per enemy party -->
          <template v-for="section in sections" :key="section.field">
            <div class="col-span-9 flex items-center gap-2 pt-3 text-sm font-bold uppercase tracking-wide">
              <span :class="['inline-flex gap-0.5 p-[0.1875rem] rounded-full', { 'bg-teal': section.size > 1 }, { invisible: skeleton }]">
                <span v-for="dot in section.size" :key="dot" :class="['w-2 h-2 rounded-full', section.size > 1 ? 'bg-white' : 'bg-subtext']"></span>
              </span>
              <span :class="{ 'skeleton-text': skeleton }">{{ $t(mode === 'global' ? 'Playing :party' : 'You :party', { party: $t(section.label) }) }}</span>
            </div>
            <!-- Down the side of the section's rows, as the Your Team line across the top; the word only where two or more
                 rows give it room -->
            <div class="flex flex-col items-center gap-2 text-sm font-bold uppercase tracking-wide" :style="{ gridRow: `span ${section.rows.length}` }">
              <span class="flex-1 w-px bg-gray-dark"></span>
              <span v-if="section.rows.length > 1" :class="['[writing-mode:vertical-rl] rotate-180 text-subtext', { 'skeleton-text': skeleton }]">{{ $t('Teammates') }}</span>
              <span v-if="section.rows.length > 1" class="flex-1 w-px bg-gray-dark"></span>
            </div>
            <!-- 16px from the tiles, as the Figma; mr-2 on top of the grid gap -->
            <template v-for="row in section.rows" :key="row.focus">
              <component :is="skeleton ? 'div' : 'button'" :type="skeleton ? null : 'button'" :title="skeleton ? null : $t('Focus this row')" data-party-focus
                :class="['mr-2 bg-surface-1 rounded-control px-4 py-3 flex items-center gap-4 min-w-0 text-left transition-[box-shadow,opacity]', { 'hover:bg-surface-3': !skeleton }, focusRow === row.focus ? 'ring-2 ring-teal' : { 'opacity-40': focusRow }]"
                @click="!skeleton && toggleFocus('row', row.focus)">
                <span v-if="row.groups.length" :class="['inline-flex items-center gap-1 shrink-0', { 'skeleton-text': skeleton }]">
                  <span v-for="(size, index) in row.groups" :key="index" :class="['inline-flex gap-0.5 p-[0.1875rem] rounded-full', { 'bg-teal': size > 1 }, { invisible: skeleton }]">
                    <span v-for="dot in size" :key="dot" :class="['w-2 h-2 rounded-full', size > 1 ? 'bg-white' : 'bg-subtext']"></span>
                  </span>
                </span>
                <span :class="['font-medium truncate', { 'skeleton-text': skeleton }]">{{ $t(row.label) }}</span>
              </component>
              <div v-for="column in compositions" :key="column.code" :class="['rounded-lg px-2 py-3 flex flex-col items-center justify-center text-center transition-[opacity,transform]', skeleton ? 'bg-surface-3 animate-pulse' : cellClass(cell(row, column)), { 'opacity-25': isFaded(row, column), 'ring-2 ring-teal scale-105 relative z-[1]': isCombo(row, column) }]">
                <template v-if="skeleton">
                  <span class="invisible text-lg font-semibold leading-tight">00.00%</span>
                  <span class="invisible text-xs">000 W – 000 L</span>
                </template>
                <template v-else-if="cell(row, column)">
                  <span class="text-lg font-semibold leading-tight">{{ cell(row, column).win_rate.toFixed(2) }}%</span>
                  <span class="text-xs text-subtext">{{ cell(row, column).wins.toLocaleString('en-US') }} W – {{ cell(row, column).losses.toLocaleString('en-US') }} L</span>
                  <span v-if="cell(row, column).win_rate_change !== null && cell(row, column).win_rate_change !== undefined" :class="['text-xs tabular-nums', cell(row, column).win_rate_change > 0 ? 'text-win' : cell(row, column).win_rate_change < 0 ? 'text-loss' : 'text-subtext']">
                    <template v-if="cell(row, column).win_rate_change > 0">&#9650; +{{ cell(row, column).win_rate_change.toFixed(2) }}</template>
                    <template v-else-if="cell(row, column).win_rate_change < 0">&#9660; {{ cell(row, column).win_rate_change.toFixed(2) }}</template>
                    <template v-else>0.00</template>
                  </span>
                </template>
                <template v-else>
                  <span class="text-lg font-semibold leading-tight text-subtext">–</span>
                  <span class="text-xs text-subtext invisible">0 W – 0 L</span>
                </template>
              </div>
            </template>
          </template>
        </div>
      </scroll-hint-container>
    </panel-box>
  </div>
</template>

<script>
// Every party a team of five can be, in the order the grid shows them. code is the API's combo: players in a five-stack,
// quad, triple, double and solo, one digit each.
const COMPOSITIONS = [
  { code: '00005', label: '5 Solo', groups: [1, 1, 1, 1, 1] },
  { code: '00023', label: '1 Duo, 3 Solo', groups: [2, 1, 1, 1] },
  { code: '00041', label: '2 Duo, 1 Solo', groups: [2, 2, 1] },
  { code: '00302', label: '1 Trio, 2 Solo', groups: [3, 1, 1] },
  { code: '00320', label: '1 Trio, 1 Duo', groups: [3, 2] },
  { code: '04001', label: '1 Quad, 1 Solo', groups: [4, 1] },
  { code: '50000', label: '5-Stack', groups: [5] },
];

// The party sizes a player can be in, as the API's own_party keys them
const PARTY_SIZES = [
  { field: 'one', size: 1, label: 'Solo' },
  { field: 'two', size: 2, label: 'Duo' },
  { field: 'three', size: 3, label: 'Trio' },
  { field: 'four', size: 4, label: 'Quad' },
  { field: 'five', size: 5, label: '5-Stack' },
];

// The rest of a team once your own party is taken out, by its groups
const TEAMMATES = {
  '1,1,1,1': '4 Solo',
  '2,1,1': '1 Duo, 2 Solo',
  '2,2': '2 Duo',
  '3,1': '1 Trio, 1 Solo',
  '4': '1 Quad',
  '1,1,1': '3 Solo',
  '2,1': '1 Duo, 1 Solo',
  '3': '1 Trio',
  '1,1': '2 Solo',
  '2': '1 Duo',
  '1': '1 Solo',
  '': 'Your party is the whole team',
};

export default {
  name: 'PartyStatsDisplay',
  props: {
    partydata: {
      type: Object,
      default: () => ({}),
    },
    // 'player': one player's own parties. 'global': everyone's. Both fade tiles under 15 games.
    mode: {
      type: String,
      default: 'global',
    },
    skeleton: Boolean,
  },
  data() {
    return {
      compositions: COMPOSITIONS,
      summaryMinGames: 30,
      // The party picked down the side and across the top; each fades the other rows / columns
      focusRow: null,
      focusColumn: null,
    };
  },
  computed: {
    // Win rate bands for the tiles (teal from high, plain between, yellow down to red, red under it), and the game
    // count under which a tile fades
    bands() {
      return { high: 52, low: 48, red: 42, fade: 15 };
    },
    legend() {
      const items = [
        { label: ':value% and higher', value: this.bands.high, swatch: 'bg-teal/25 border border-teal/50' },
        { label: ':low% to :high%', value: { low: this.bands.red, high: this.bands.low }, swatch: 'bg-yellow/25 border border-yellow/50' },
        { label: 'Under :value%', value: this.bands.red, swatch: 'bg-red/25 border border-red/50' },
      ];
      if (this.bands.fade) {
        items.push({ label: 'Faded — fewer than :value games', value: this.bands.fade, swatch: 'border border-subtext/60' });
      }
      return items;
    },
    // Each party size you played as, with a row for every team your party can be part of; the skeleton shows them all
    sections() {
      return PARTY_SIZES.map(size => ({
        ...size,
        rows: COMPOSITIONS.filter(team => team.groups.includes(size.size)).map(team => {
          const groups = [...team.groups];
          groups.splice(groups.indexOf(size.size), 1);
          return { ...team, size: size.field, focus: `${size.field}|${team.code}`, groups, label: TEAMMATES[groups.join(',')] };
        }),
      })).map(section => ({
        ...section,
        rows: this.skeleton ? section.rows : section.rows.filter(row => Object.keys(this.matchups[row.focus] || {}).length),
      })).filter(section => section.rows.length);
    },
    // Each row's matchups, keyed by the enemy party's code
    matchups() {
      const byRow = {};
      PARTY_SIZES.forEach(size => {
        Object.values(this.partydata?.[size.field] || {}).forEach(item => {
          const focus = `${size.field}|${item.ally_combo}`;
          (byRow[focus] ||= {})[item.enemy_combo] = item;
        });
      });
      return byRow;
    },
    // The party size card's fields, named as the profile's are (stack_one_wins and so on)
    partySizeData() {
      const data = {};
      PARTY_SIZES.forEach(size => {
        let wins = 0;
        let losses = 0;
        Object.values(this.partydata?.[size.field] || {}).forEach(item => {
          wins += item.wins;
          losses += item.losses;
        });
        data[`stack_${size.field}_wins`] = wins;
        data[`stack_${size.field}_losses`] = losses;
        data[`stack_${size.field}_win_rate`] = wins + losses ? (wins / (wins + losses)) * 100 : 0;
      });
      return data;
    },
    totals() {
      let wins = 0;
      let losses = 0;
      PARTY_SIZES.forEach(size => {
        wins += this.partySizeData[`stack_${size.field}_wins`];
        losses += this.partySizeData[`stack_${size.field}_losses`];
      });
      return { wins, losses, games: wins + losses };
    },
    // The matchups with enough games, best and worst first
    rankedMatchups() {
      const list = [];
      this.sections.forEach(section => {
        section.rows.forEach(row => {
          COMPOSITIONS.forEach(column => {
            const item = this.matchups[row.focus]?.[column.code];
            if (item && item.wins + item.losses >= this.summaryMinGames) {
              list.push({ section, row, column, item, games: item.wins + item.losses });
            }
          });
        });
      });
      return list.sort((a, b) => b.item.win_rate - a.item.win_rate);
    },
    summaryTiles() {
      const number = value => value.toLocaleString('en-US');
      const matchupTile = (label, entry, colour) => entry
        ? { label, value: entry.item.win_rate.toFixed(2) + '%', class: colour, caption: `${this.$t(entry.section.label)} · ${this.$t(entry.row.label)} vs ${this.$t(entry.column.label)} · ${this.$t(':count games', { count: number(entry.games) })}` }
        : { label, value: '–', caption: this.$t('No matchup with :count+ games', { count: this.summaryMinGames }) };

      const tiles = [{
        label: 'Total games',
        value: number(this.totals.games),
        caption: this.$t(this.mode === 'global' ? 'All party sizes, all players' : 'All party sizes'),
      }];

      if (this.mode === 'global') {
        const sizes = PARTY_SIZES.map(size => ({ label: size.label, games: this.partySizeData[`stack_${size.field}_wins`] + this.partySizeData[`stack_${size.field}_losses`] }));
        const top = sizes.reduce((best, size) => (size.games > best.games ? size : best), sizes[0]);
        tiles.push({
          label: 'Most common party',
          value: this.$t(top.label),
          caption: `${this.$t(':count games', { count: number(top.games) })} · ${this.$t(':percent% of all', { percent: this.totals.games ? ((top.games / this.totals.games) * 100).toFixed(1) : '0.0' })}`,
        });
      } else {
        tiles.push({
          label: 'Overall win rate',
          value: (this.totals.games ? (this.totals.wins / this.totals.games) * 100 : 0).toFixed(2) + '%',
          caption: `${number(this.totals.wins)} W – ${number(this.totals.losses)} L`,
        });
      }

      const ranked = this.rankedMatchups;
      tiles.push(matchupTile('Best matchup', ranked[0], 'text-win'));
      tiles.push(matchupTile('Toughest matchup', ranked.length > 1 ? ranked[ranked.length - 1] : null, 'text-loss'));
      return tiles;
    },
  },
  mounted() {
    this.onDocumentClick = event => {
      if ((this.focusRow || this.focusColumn) && !event.target.closest('[data-party-focus]')) {
        this.focusRow = null;
        this.focusColumn = null;
      }
    };
    document.addEventListener('click', this.onDocumentClick);
  },
  beforeUnmount() {
    document.removeEventListener('click', this.onDocumentClick);
  },
  methods: {
    toggleFocus(axis, code) {
      const key = axis === 'row' ? 'focusRow' : 'focusColumn';
      this[key] = this[key] === code ? null : code;
    },
    // A row and a column both picked: their crossing tile is ringed
    isCombo(row, column) {
      return this.focusRow === row.focus && this.focusColumn === column.code;
    },
    isFaded(row, column) {
      return (this.focusRow && this.focusRow !== row.focus) || (this.focusColumn && this.focusColumn !== column.code);
    },
    cell(row, column) {
      return this.matchups[row.focus]?.[column.code] || null;
    },
    // Teal at the high band and up, red at the low band and down, faded under the player's game count
    cellClass(item) {
      if (!item) return 'bg-surface-1 opacity-50';
      const classes = [];
      if (item.win_rate >= this.bands.high) classes.push('bg-teal/25 text-win');
      else if (item.win_rate < this.bands.red) classes.push('bg-red/25 text-lred');
      else if (item.win_rate <= this.bands.low) classes.push('bg-yellow/25 text-lyellow');
      else classes.push('bg-surface-1 text-header');
      if (this.bands.fade && item.wins + item.losses < this.bands.fade) classes.push('opacity-50');
      return classes.join(' ');
    },
  },
};
</script>
