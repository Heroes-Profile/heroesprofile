<template>
  <!-- A recipe's rows as bars, lines, a heatmap or a scatter. Drawn once; the card makes a new one for another answer -->
  <div class="flex flex-col gap-3 min-w-0">
    <p v-if="passing && picked !== null && data.rows[picked]" class="text-sm text-subtext">{{ $t('Sending :name', { name: rowLabel(data.rows[picked]) }) }}</p>

    <bubble-chart
      v-if="display === 'scatter'"
      :points="points"
      :x-label="titleOf(drawn.across)"
      :y-label="titleOf(drawn.value)"
      :x-format="formatOf(drawn.across)"
      :y-format="formatOf(drawn.value)"
      :pickable="passing"
      @pick="$emit('pick', placed[$event])"
    ></bubble-chart>

    <div v-else-if="display === 'heatmap'" class="overflow-x-auto">
      <table class="w-full border-separate border-spacing-0.5 text-sm">
        <thead>
          <tr>
            <th :colspan="heroSeasons && totals ? 2 : 1" class="py-1 px-2 text-left text-subtext font-medium">{{ titleOf(drawn.value) }}</th>
            <th :colspan="across.length" class="py-1 px-2 text-center text-subtext font-medium">{{ $t(options.groups[second].title) }}</th>
          </tr>
          <tr v-if="heroSeasons">
            <th
              v-for="column in sortColumns"
              :key="column.key"
              :class="['py-1 px-2 font-medium cursor-pointer', column.key === 'name' ? 'text-left' : 'text-center', sortKey === column.key ? 'bg-teal text-white' : (column.key === 'name' ? 'text-subtext' : '')]"
              tabindex="0"
              @click="sortTable(column.key)"
              @keydown.enter.prevent="sortTable(column.key)"
              @keydown.space.prevent="sortTable(column.key)"
            >{{ column.label }}<sort-indicator :column="column.key" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></th>
          </tr>
          <tr v-else>
            <th class="py-1 px-2 text-left text-subtext font-medium">{{ $t(options.groups[first].title) }}</th>
            <th v-for="column in across" :key="column.key" class="py-1 px-2 text-center font-medium">{{ column.label }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in lines" :key="line.key">
            <th class="py-1 px-2 text-left font-medium whitespace-nowrap">{{ line.label }}</th>
            <td v-if="heroSeasons && totals" class="py-1.5 px-2 text-center tabular-nums whitespace-nowrap">{{ line.games.toLocaleString('en-US') }}</td>
            <td
              v-for="column in across"
              :key="column.key"
              :class="['py-1.5 px-2 rounded text-center tabular-nums whitespace-nowrap bg-surface-3', passing && cell(line, column) ? 'cursor-pointer hover:brightness-125' : '', cell(line, column)?.index === picked && passing ? 'outline outline-2 -outline-offset-2 outline-white' : '']"
              :style="heat(cell(line, column))"
              :title="cellTitle(line, column)"
              @click="passing && cell(line, column) && $emit('pick', cell(line, column).index)"
            >{{ cell(line, column) ? valueText(cell(line, column).value) : '' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <multi-series-chart
      v-else
      :type="display === 'bars' ? 'bar' : 'line'"
      :horizontal="horizontal"
      :labels="byGame ? gameLines.times : along.map(item => item.label)"
      :series="byGame ? gameLines.series : series"
      :by-game="byGame"
      :title="drawnValues.length > 1 ? '' : titleOf(drawn.value)"
      :format="formatOf(drawn.value)"
      :y2-format="right.length ? formatOf(right[0]) : 'number'"
      :y-label="right.length ? titleOf(drawn.value) : ''"
      :y2-label="right.length ? titleOf(right[0]) : ''"
      :reference="reference"
      :span-gaps="!gaps"
      :from-zero="display === 'bars' || !drawnValues.every(key => statOf(key) === 'mmr')"
      :reference-label="reference === null ? '' : (recipe.line ? titleOf(recipe.line) + ': ' : '') + valueText(reference)"
      :pickable="passing"
      @pick="pickMark"
    ></multi-series-chart>
    <p v-if="display !== 'heatmap' && display !== 'scatter' && second && allAcross.length > across.length" class="text-sm text-subtext">
      {{ $t(counted ? 'Showing the :count with the most games of :total. A table or heatmap shows them all.' : 'Showing the first :count of :total. A table or heatmap shows them all.', { count: across.length, total: allAcross.length }) }}
    </p>
  </div>
</template>

<script>
import { formatValue } from '../Charts/MultiSeriesChart.vue';
import { chartColumns, columnFormat, columnTitle, compareKeys, compareName, gamePlayed, gamesKey, gameTimes, statOf } from '../../utils/recipes';

// In this order neighbours stay apart for colour-blind readers too. More series than colours aren't drawn
const COLORS = ['teal', 'yellow', 'purple', 'red', 'blue', 'green'];

// Many names read better down the side
const MAX_ACROSS = 8;

const FORMATS = { percent: 'percent', difference: 'pts', seconds: 'mmss', signed_seconds: 'mmss', duration: 'duration' };

export default {
  name: 'DashboardRecipeChart',
  props: {
    // cardTypes.recipes with the recipe's own columns (withMath)
    options: { type: Object, required: true },
    // The answer: groups, columns, rows
    data: { type: Object, required: true },
    display: { type: String, required: true },
    // Its value, across and compare. A Mix's: several values, those of them on the right axis, and one that's a line
    // across the bars
    recipe: { type: Object, required: true },
    // Whose games they are, when one player's
    name: { type: String, default: null },
    // (row, group) => its name
    labelOf: { type: Function, required: true },
    // row => a picture for its point, or null
    imageOf: { type: Function, required: true },
    // Season ids a line has a place for, without games too
    seasons: { type: Array, default: () => [] },
    passing: { type: Boolean, default: false },
    picked: { type: Number, default: null },
  },
  emits: ['pick'],
  data() {
    return { sortKey: 'name', sortDir: 'asc' };
  },
  computed: {
    drawn() {
      return chartColumns(this.recipe, this.data.columns);
    },
    drawnValues() {
      // A recipe's own can be gone from its answer, while a changed one loads
      const values = (!this.second && this.recipe.values || []).filter(key => this.data.columns.includes(key));
      return values.length ? values : [this.drawn.value];
    },
    right() {
      return (!this.second && this.recipe.right) || [];
    },
    // Its rows have games behind them
    counted() {
      return this.data.rows.some(row => this.gamesOf(row, this.drawn.value) !== null);
    },
    // The comparison's own column, beside this one's in bars and lines of one grouping
    other() {
      const key = `other_${this.drawn.value}`;
      return !this.second && this.data.columns.includes(key) ? key : null;
    },
    // A line over seasons stops at one without games
    gaps() {
      return this.display === 'lines' && this.first === 'season' && this.seasons.length > 0;
    },
    // The grouping along the chart (a heatmap's rows): for lines the one with an order of its own, else the first
    first() {
      const { groups } = this.data;
      if (this.display === 'lines' && groups.includes('game')) {
        return 'game';
      }
      return (this.display === 'lines' && groups.find(group => this.options.groups[group].ordered)) || groups[0];
    },
    // The one in colours (a heatmap's columns)
    second() {
      return this.data.groups.find(group => group !== this.first) || null;
    },
    along() {
      const found = this.values(this.first);
      if (!this.gaps) {
        return found;
      }
      const empty = this.seasons.filter(id => !found.some(item => item.key === String(id)))
        .map(id => ({ key: String(id), label: this.labelOf({ keys: { season: id } }, 'season'), games: 0 }));
      return [...found, ...empty].sort((a, b) => compareKeys('season', a.key, b.key));
    },
    // A player's heroes by season: every hero, sorted by a click on a column
    heroSeasons() {
      return this.display === 'heatmap' && this.first === 'hero' && this.second === 'season' && !!this.name;
    },
    // Their games add up only when no season was left out for having too few
    totals() {
      return this.counted && Number(this.recipe.min_games ?? this.options.min_games.player.default) <= 1;
    },
    sortColumns() {
      return [
        { key: 'name', label: this.$t(this.options.groups[this.first].title) },
        ...(this.totals ? [{ key: 'games', label: this.$t('Games') }] : []),
        ...this.across,
      ];
    },
    lines() {
      if (!this.heroSeasons) {
        return this.along;
      }
      const up = this.sortDir === 'asc' ? 1 : -1;
      const byName = (a, b) => a.label.localeCompare(b.label);
      if (this.sortKey === 'name') {
        return [...this.along].sort((a, b) => up * byName(a, b));
      }
      const column = this.across.find(item => item.key === this.sortKey);
      const valueOf = line => (column ? this.cell(line, column)?.value ?? null : line.games);
      // Seasons they didn't play the hero go last either way
      return this.along.map(line => ({ line, value: valueOf(line) }))
        .sort((a, b) => (a.value === null) - (b.value === null) || up * (a.value - b.value) || byName(a.line, b.line))
        .map(item => item.line);
    },
    allAcross() {
      return this.second ? this.values(this.second) : [];
    },
    across() {
      if (this.display === 'heatmap' || this.allAcross.length <= COLORS.length) {
        return this.allAcross;
      }
      const most = [...this.allAcross].sort((a, b) => b.games - a.games).slice(0, COLORS.length);
      return this.allAcross.filter(item => most.includes(item));
    },
    // Each row by where it goes: 'along across' => { index, value, games }
    cells() {
      return new Map(this.data.rows.map((row, index) => [
        this.place(this.keyOf(row, this.first), this.second && this.keyOf(row, this.second)),
        { index, value: row.values[this.drawn.value], games: this.gamesOf(row, this.drawn.value), other: this.other && row.values[this.other], otherGames: this.other && row.values[gamesKey(this.other)] },
      ]));
    },
    series() {
      if (this.other) {
        const cells = this.along.map(line => this.cell(line, null));
        return [
          { label: this.name || this.$t('These games'), color: COLORS[0], data: cells.map(cell => cell?.value ?? null), n: cells.map(cell => cell?.games ?? null) },
          { label: compareName(this.$t, this.recipe.compare), color: COLORS[1], data: cells.map(cell => cell?.other ?? null), n: cells.map(cell => cell?.otherGames ?? null) },
        ];
      }
      if (this.drawnValues.length > 1) {
        const rows = this.along.map(line => this.data.rows[this.cell(line, null)?.index]);
        return this.drawnValues.map((key, index) => ({
          label: this.titleOf(key),
          color: COLORS[index],
          data: rows.map(row => row?.values[key] ?? null),
          n: rows.map(row => row && this.gamesOf(row, key)),
          ...(this.display === 'lines' && this.options.columns[key]?.flat ? { dashed: true } : {}),
          ...(this.right.includes(key) ? { axis: 'right' } : {}),
        }));
      }
      return (this.second ? this.across : [null]).map((column, index) => {
        const cells = this.along.map(line => this.cell(line, column));
        return {
          label: column ? column.label : this.titleOf(this.drawn.value),
          color: COLORS[index],
          data: cells.map(cell => cell?.value ?? null),
          // The bar the recipe picks out
          ...(this.display === 'bars' && !this.second && this.recipe.highlight != null ? { colors: this.along.map(line => (line.key === String(this.recipe.highlight) ? 'yellow' : COLORS[index])) } : {}),
          ...(['games', 'distinct_games'].includes(this.statOf(this.drawn.value)) ? {} : { n: cells.map(cell => cell?.games ?? null) }),
        };
      });
    },
    // A line through every game
    byGame() {
      return this.display === 'lines' && this.first === 'game';
    },
    // Each line's games in the order their MMR was worked out, and all of them in one row by when they were played: only
    // the games there are, not the days between them. times: when each place in the row was
    gameLines() {
      const rows = this.data.rows.map((row, index) => ({ row, index, key: row.keys.game })).sort((a, b) => (a.key < b.key ? -1 : 1));
      const line = (key, games) => {
        const times = gameTimes(games.map(({ row }) => Date.parse(`${gamePlayed(row.keys.game).replace(' ', 'T')}Z`)));
        return {
          rows: games.map(({ index }) => index),
          data: games.map(({ row }, at) => ({ time: times[at], y: row.values[key] ?? null, played: gamePlayed(row.keys.game) })),
        };
      };
      const series = this.second
        ? this.across.map((column, index) => ({ label: column.label, color: COLORS[index], ...line(this.drawn.value, rows.filter(({ row }) => this.keyOf(row, this.second) === column.key)) }))
        : this.drawnValues.map((key, index) => ({ label: this.titleOf(key), color: COLORS[index], ...line(key, rows), ...(this.right.includes(key) ? { axis: 'right' } : {}) }));
      // Several numbers are of the same games
      const row = (this.second ? series.flatMap(({ data }) => data) : series[0].data).slice().sort((a, b) => a.time - b.time);
      const places = new Map(row.map((point, x) => [point, x]));
      return {
        times: row.map(({ time }) => time),
        series: series.map(each => ({ ...each, data: each.data.map((point, at) => ({ x: this.second ? places.get(point) : at, y: point.y, played: point.played })) })),
      };
    },
    horizontal() {
      return this.display === 'bars' && !this.recipe.line && !this.right.length && !this.options.groups[this.first].ordered && this.along.length > MAX_ACROSS;
    },
    // Even: a 50% win rate, no difference to the hero's average
    reference() {
      if (this.recipe.line) {
        return this.data.rows[0].values[this.recipe.line];
      }
      const [value, ...others] = this.drawnValues.map(this.statOf);
      if (others.some(other => other !== value)) {
        return null;
      }
      return { win_rate: 50, win_rate_low: 50, other_win_rate: 50, other_win_rate_low: 50, vs_hero: 0, other_vs_hero: 0 }[value] ?? (value?.startsWith('diff_') ? 0 : null);
    },
    // Rows without both values (none of the comparison's games) aren't points
    placed() {
      return this.data.rows.map((row, index) => index).filter(index => [this.drawn.across, this.drawn.value].every(key => this.data.rows[index].values[key] !== null));
    },
    points() {
      return this.placed.map(index => this.data.rows[index]).map(row => ({ label: this.rowLabel(row), x: row.values[this.drawn.across], y: row.values[this.drawn.value], image: this.imageOf(row) }));
    },
    // How far the furthest cell is from the reference, or the lowest and highest without one
    range() {
      const values = this.data.rows.map(row => row.values[this.drawn.value]).filter(value => value !== null);
      return { low: Math.min(...values), high: Math.max(...values), reach: Math.max(...values.map(value => Math.abs(value - this.reference))) };
    },
  },
  methods: {
    sortTable(key) {
      const first = key === 'name' ? 'asc' : 'desc';
      const other = first === 'asc' ? 'desc' : 'asc';
      this.sortDir = this.sortKey === key && this.sortDir === first ? other : first;
      this.sortKey = key;
    },
    // The stat a column is: a Mix's go by its cards' letters, and Only in's by its step
    statOf(key) {
      return this.options.columns[key]?.base ?? statOf(key);
    },
    // How many are behind a row's number, or null where that isn't known
    gamesOf(row, key) {
      const { games } = this.options.columns[key] || {};
      return row.values[games ?? (games === null ? null : statOf(key) === key ? 'games' : gamesKey(key))] ?? null;
    },
    keyOf(row, group) {
      const value = row.keys[group];
      return String(value?.talent_id ?? value?.blizz_id ?? value);
    },
    place(along, across) {
      return JSON.stringify([along, across]);
    },
    cell(line, column) {
      return this.cells.get(this.place(line.key, column && column.key));
    },
    // A grouping's different values, as the rows come unless they have an order of their own
    values(group) {
      const found = new Map();
      this.data.rows.forEach(row => {
        const key = this.keyOf(row, group);
        const item = found.get(key) || { key, label: this.labelOf(row, group), games: 0 };
        item.games += this.gamesOf(row, this.drawn.value) || 0;
        found.set(key, item);
      });
      const list = [...found.values()];
      return this.options.groups[group].ordered ? list.sort((a, b) => compareKeys(group, a.key, b.key)) : list;
    },
    rowLabel(row) {
      return this.data.groups.map(group => this.labelOf(row, group)).join(' · ');
    },
    titleOf(key) {
      return columnTitle(this.$t, this.options, key, this.recipe.compare);
    },
    formatOf(key) {
      return ['games', 'other_games', 'win_chance_games', 'distinct_games', 'other_distinct_games', 'mmr'].includes(this.statOf(key)) ? 'count' : FORMATS[columnFormat(this.options, key)] || 'number';
    },
    valueText(value) {
      return formatValue(value, this.formatOf(this.drawn.value));
    },
    cellTitle(line, column) {
      const cell = this.cell(line, column);
      const { value } = this.drawn;
      const facing = ['team_setup', 'party_size'].includes(this.first) && ['enemy_setup', 'enemy_party'].includes(this.second);
      const names = { team: line.label, enemy: column.label };
      const of = facing ? this.$t(':team against :enemy', names) : `${line.label} · ${column.label}`;
      if (!cell || cell.value === null) {
        return `${of}: ${this.$t('No data')}`;
      }
      // A game is in games once for each of its players, so by itself where that's known
      const games = this.data.rows[cell.index].values[gamesKey(value)?.replace(/games$/, 'distinct_games')] ?? cell.games;
      const only = this.options.columns[value]?.only;
      const text = facing && this.statOf(value) === 'win_rate'
        ? (only ? `${only}: ` : '') + this.$t(':team wins :value', { ...names, value: this.valueText(cell.value) })
        : `${this.titleOf(value)} ${this.valueText(cell.value)}`;
      return `${of}: ${text}` + (games === null ? '' : ` (${this.$t(':count games', { count: games.toLocaleString('en-US') })})`);
    },
    // Above the reference teal, below it red, fading to the card's grey at it; without one, more is a stronger teal
    heat(cell) {
      if (!cell || cell.value === null) {
        return null;
      }
      const { low, high, reach } = this.range;
      const strength = this.reference === null ? 0.15 + 0.85 * (high > low ? (cell.value - low) / (high - low) : 1) : (reach ? Math.abs(cell.value - this.reference) / reach : 0);
      const colour = `rgba(${this.reference !== null && cell.value < this.reference ? '179, 54, 22' : '0, 139, 139'}, ${strength.toFixed(2)})`;
      return { backgroundImage: `linear-gradient(${colour}, ${colour})` };
    },
    pickMark({ index, series }) {
      if (this.byGame) {
        this.$emit('pick', this.gameLines.series[series].rows[index]);
        return;
      }
      const cell = this.cell(this.along[index], this.second ? this.across[series] : null);
      if (cell) {
        this.$emit('pick', cell.index);
      }
    },
  },
};
</script>
