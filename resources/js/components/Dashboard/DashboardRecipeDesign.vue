<template>
  <!-- A recipe's rows, each drawn as the user's own design: rows of pieces, lined up from one item to the next -->
  <div
    :class="design.as === 'list' ? 'flex flex-col gap-2 dashboard-grows' : 'grid gap-3 dashboard-grows'"
    :style="design.as === 'list' ? {} : { gridTemplateColumns: `repeat(auto-fill, minmax(${width}rem, 1fr))` }"
  >
    <div
      v-for="(item, index) in items"
      :key="index"
      :class="['bg-surface-1 rounded-control px-4 py-3 flex flex-col gap-3', passing ? 'cursor-pointer hover:brightness-125' : '', passing && index === picked ? 'outline outline-2 outline-teal' : '']"
      :style="{ minWidth: width + 'rem' }"
      @click="passing && $emit('pick', index)"
    >
      <div v-for="(row, at) in rows" :key="at" class="grid items-center gap-x-6" :style="{ gridTemplateColumns: row.map(track).join(' ') }">
        <template v-for="(piece, place) in row" :key="place">
          <!-- Changed steps that haven't run yet have no answer for it -->
          <span v-if="missing(item, piece)">-</span>
          <hero-image-wrapper v-else-if="piece.piece === 'picture' && isHero(piece.of)" size="row" :hero="heroOf(item, piece.of) || {}"></hero-image-wrapper>
          <talent-image-wrapper v-else-if="piece.piece === 'picture'" :talent="item.keys[piece.of]" size="row"></talent-image-wrapper>
          <build-code v-else-if="piece.piece === 'talents'" :build="item.keys.build" :hero="heroOf(item) || {}" show="talents" align="start" :empty-slots="true"></build-code>
          <span v-else-if="piece.piece === 'name'" :class="['min-w-0 break-words text-white', sizes[piece.size]]">{{ textOf(piece.of, item.keys[piece.of]) }}</span>
          <span v-else-if="piece.piece === 'text'" :class="['min-w-0 break-words text-subtext', sizes[piece.size]]">{{ piece.text }}</span>
          <div v-else class="flex flex-col min-w-0">
            <span class="text-sm leading-5 text-subtext truncate" :title="title(piece.column)">{{ title(piece.column) }}</span>
            <stat-bar v-if="piece.piece === 'bar' && has(item, piece.column)" :value="item.values[piece.column]" :display-text="Number(item.values[piece.column]).toFixed(2)" suffix="%" :color="/win_(rate|chance)$/.test(piece.column) ? $winRateColor(item.values[piece.column]) : 'blue'"></stat-bar>
            <span v-else :class="['tabular-nums whitespace-nowrap', sizes[piece.size || 'md'], tone(item, piece.column)]">{{ value(item, piece.column) }}</span>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script>
import { columnFormat, columnTitle, formatRecipeValue, HERO_GROUPS, recipeKeyText, statOf, UP_IS_GOOD } from '../../utils/recipes';

// The least room each piece needs, in rem, by its size
const ROOM = { name: { sm: 6, md: 8, lg: 11 }, text: { sm: 5, md: 6, lg: 9 }, number: { sm: 5, md: 5.5, lg: 8 }, bar: { md: 9 }, picture: { md: 2.625 }, talents: { md: 21 } };
const FIXED = ['picture', 'talents'];
const room = piece => ROOM[piece.piece][piece.size || 'md'];

export default {
  name: 'DashboardRecipeDesign',
  inject: ['dashboardFilters'],
  props: {
    // Its options, with the recipe's own columns
    options: { type: Object, required: true },
    // { as: list or grid }, and the rows of pieces it draws
    design: { type: Object, required: true },
    rows: { type: Array, required: true },
    // The answer's rows
    items: { type: Array, required: true },
    compare: { type: Object, default: null },
    // An item's hero, from the site's list
    heroOf: { type: Function, required: true },
    // Clicking one sends it along the card's arrows
    passing: { type: Boolean, default: false },
    picked: { type: Number, default: 0 },
  },
  emits: ['pick'],
  data() {
    return {
      sizes: { sm: 'text-sm', md: 'text-base font-semibold', lg: 'text-[1.75rem] leading-tight font-bold' },
    };
  },
  computed: {
    // The widest row, with its gaps and the item's padding
    width() {
      return Math.max(8, ...this.rows.map(row => row.reduce((sum, piece) => sum + room(piece), 0) + (row.length - 1) * 1.5 + 2));
    },
  },
  methods: {
    track(piece) {
      return FIXED.includes(piece.piece) ? `${room(piece)}rem` : `minmax(${room(piece)}rem, ${piece.piece === 'bar' ? 2 : 1}fr)`;
    },
    isHero(of) {
      return HERO_GROUPS.includes(of);
    },
    missing(item, { piece, of }) {
      return (piece === 'talents' && !item.keys.build) || (piece === 'picture' && !(this.isHero(of) ? this.heroOf(item, of) : item.keys[of]));
    },
    title(key) {
      return columnTitle(this.$t, this.options, key, this.compare);
    },
    has(item, key) {
      return item.values[key] !== null && item.values[key] !== undefined;
    },
    value(item, key) {
      return formatRecipeValue(item.values[key], columnFormat(this.options, key), key);
    },
    tone(item, key) {
      return UP_IS_GOOD.includes(statOf(key)) && this.has(item, key) ? (item.values[key] >= 0 ? 'text-win' : 'text-loss') : 'text-white';
    },
    textOf(group, value) {
      return recipeKeyText(this, group, value);
    },
  },
};
</script>
