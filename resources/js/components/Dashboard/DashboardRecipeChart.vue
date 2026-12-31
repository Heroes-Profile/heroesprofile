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
            <th class="py-1 px-2 text-left text-subtext font-medium">{{ titleOf(drawn.value) }}</th>
            <th v-for="column in across" :key="column.key" class="py-1 px-2 text-center font-medium">{{ column.label }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in along" :key="line.key">
            <th class="py-1 px-2 text-left font-medium whitespace-nowrap">{{ line.label }}</th>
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
      :labels="along.map(item => item.label)"
      :series="series"
      :title="titleOf(drawn.value)"
      :format="formatOf(drawn.value)"
      :reference="reference"
      :reference-label="reference === null ? '' : valueText(reference)"
      :pickable="passing"
      @pick="pickMark"
    ></multi-series-chart>
    <p v-if="display !== 'heatmap' && display !== 'scatter' && second && allAcross.length > across.length" class="text-sm text-subtext">
      {{ $t('Showing the :count with the most games of :total. A table or heatmap shows them all.', { count: across.length, total: allAcross.length }) }}
    </p>
  </div>
</template>

<script>
import { formatValue } from '../Charts/MultiSeriesChart.vue';
import { chartColumns, columnFormat, columnTitle, compareKeys, compareName } from '../../utils/recipes';

// In this order neighbours stay apart for colour-blind readers too. More series than colours aren't drawn
const COLORS = ['teal', 'yellow', 'purple', 'red', 'blue', 'green'];

// Many names read better down the side
const MAX_ACROSS = 8;

const FORMATS = { percent: 'percent', difference: 'pts', seconds: 'mmss', signed_seconds: 'mmss' };

export default {
  name: 'DashboardRecipeChart',
  props: {
    // cardTypes.recipes with the recipe's own columns (withMath)
    options: { type: Object, required: true },
    // The answer: groups, columns, rows
    data: { type: Object, required: true },
    display: { type: String, required: true },
    recipe: { type: Object, required: true },
    // Whose games they are, when one player's
    name: { type: String, default: null },
    // (row, group) => its name
    labelOf: { type: Function, required: true },
    // row => a picture for its point, or null
    imageOf: { type: Function, required: true },
    passing: { type: Boolean, default: false },
    picked: { type: Number, default: null },
  },
  emits: ['pick'],
  computed: {
    drawn() {
      return chartColumns(this.recipe, this.data.columns);
    },
    // The comparison's own column, beside this one's in bars and lines of one grouping
    other() {
      const key = `other_${this.drawn.value}`;
      return !this.second && this.data.columns.includes(key) ? key : null;
    },
    // The grouping along the chart (a heatmap's rows): for lines the one with an order of its own, else the first
    first() {
      const { groups } = this.data;
      return (this.display === 'lines' && groups.find(group => this.options.groups[group].ordered)) || groups[0];
    },
    // The one in colours (a heatmap's columns)
    second() {
      return this.data.groups.find(group => group !== this.first) || null;
    },
    along() {
      return this.values(this.first);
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
        { index, value: row.values[this.drawn.value], games: row.values.games, other: this.other && row.values[this.other], otherGames: row.values.other_games },
      ]));
    },
    series() {
      if (this.other) {
        const cells = this.along.map(line => this.cell(line, null));
        return [
          { label: this.name || this.$t('These games'), color: COLORS[0], data: cells.map(cell => cell.value), n: cells.map(cell => cell.games) },
          { label: compareName(this.$t, this.recipe.compare), color: COLORS[1], data: cells.map(cell => cell.other), n: cells.map(cell => cell.otherGames) },
        ];
      }
      return (this.second ? this.across : [null]).map((column, index) => {
        const cells = this.along.map(line => this.cell(line, column));
        return {
          label: column ? column.label : this.titleOf(this.drawn.value),
          color: COLORS[index],
          data: cells.map(cell => cell?.value ?? null),
          ...(this.drawn.value === 'games' ? {} : { n: cells.map(cell => cell?.games ?? null) }),
        };
      });
    },
    horizontal() {
      return this.display === 'bars' && !this.options.groups[this.first].ordered && this.along.length > MAX_ACROSS;
    },
    // Even: a 50% win rate, no difference to the hero's average
    reference() {
      return { win_rate: 50, win_rate_low: 50, other_win_rate: 50, other_win_rate_low: 50, vs_hero: 0, other_vs_hero: 0 }[this.drawn.value] ?? (this.drawn.value.startsWith('diff_') ? 0 : null);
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
    keyOf(row, group) {
      const value = row.keys[group];
      return String(value?.talent_id ?? value);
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
        item.games += row.values.games;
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
      return ['games', 'other_games', 'win_chance_games'].includes(key) ? 'count' : FORMATS[columnFormat(this.options, key)] || 'number';
    },
    valueText(value) {
      return formatValue(value, this.formatOf(this.drawn.value));
    },
    cellTitle(line, column) {
      const cell = this.cell(line, column);
      return `${line.label} · ${column.label}: ` + (cell ? `${this.valueText(cell.value)} (${this.$t(':count games', { count: cell.games.toLocaleString('en-US') })})` : this.$t('No data'));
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
      const cell = this.cell(this.along[index], this.second ? this.across[series] : null);
      if (cell) {
        this.$emit('pick', cell.index);
      }
    },
  },
};
</script>
