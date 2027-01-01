<template>
  <!-- Several cards' rows and numbers in one table or chart, with columns worked out from any of them. All in the browser -->
  <panel-box :title="canvas.cardTitle(card)" :subtitle="content.name ? $t('Mix') : ''">
    <template v-if="!canvas.readonly && !changing && mixed" #right>
      <button type="button" class="nodrag nopan link-more" @click="changing = true">{{ $t('Change steps') }}</button>
    </template>

    <dashboard-mix-editor
      v-if="changing && mixed"
      class="nodrag nopan"
      :content="content"
      :inputs="inputs"
      :columns="cardColumns"
      :groups="lined.groups"
      :options-for="optionsFor"
      @preview="preview = $event"
      @save="save"
      @close="close"
    ></dashboard-mix-editor>

    <p v-if="!changing && content.comment" class="whitespace-pre-wrap break-words">{{ content.comment }}</p>
    <ol v-if="inputs.length && !changing" class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-subtext">
      <li v-for="(input, index) in inputs" :key="input.key"><span class="font-semibold text-white">{{ index + 1 }}.</span> {{ input.title }} ({{ countOf(input) }})</li>
    </ol>
    <ol v-if="mixed && !changing && lines.length" class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-subtext">
      <li v-for="(line, index) in lines" :key="index">{{ line }}</li>
    </ol>
    <p v-if="!inputs.length" class="text-subtext">{{ $t('Draw arrows into it from stat cards and recipes. Each brings its rows and numbers.') }}</p>
    <p v-for="input in misfits" :key="'misfit' + input.key" class="text-sm text-red">{{ $t(':name is left out: its rows are by :theirs, the others\' by :groups.', { name: input.title, theirs: groupNames(input.table.groups), groups: groupNames(lined.groups) }) }}</p>
    <p v-if="mixed && !changing && result.problem" class="text-sm text-red">{{ $t(result.problem.text, problemValues(result.problem)) }}</p>

    <template v-if="mixed">
      <p v-if="!data.rows.length" class="text-subtext">{{ $t('No rows to show.') }}</p>
      <div v-else-if="display === 'number'" class="flex flex-col gap-3">
        <div v-if="data.groups.length" class="flex flex-wrap items-center gap-x-6 gap-y-2 font-semibold text-white">
          <dashboard-recipe-key v-for="group in data.groups" :key="group" :group="group" :value="data.rows[0].keys[group]" :text="keyText(group, data.rows[0].keys[group])" :hero="rowHero(data.rows[0], group)"></dashboard-recipe-key>
        </div>
        <div class="flex flex-wrap gap-3">
          <stat-box v-for="key in shown" :key="key" :title="options.columns[key].title" :value="formatted(data.rows[0], key)" :inline="true" :inner="true"></stat-box>
        </div>
      </div>
      <dashboard-recipe-chart
        v-else-if="display !== 'table'"
        :key="chartKey"
        class="nodrag nopan"
        :options="options"
        :data="data"
        :display="display"
        :recipe="drawn"
        :label-of="labelOf"
        :image-of="imageOf"
        :passing="passing"
        :picked="picked"
        @pick="picked = $event"
      ></dashboard-recipe-chart>
      <table v-else class="w-full rounded-table dashboard-grows">
        <thead>
          <tr>
            <th v-for="group in data.groups" :key="group" class="py-2 px-4 text-left text-sm leading-4">{{ $t(options.groups[group].title) }}</th>
            <th v-for="key in shown" :key="key" class="py-2 px-4 text-center text-sm leading-4">{{ $t(options.columns[key].title) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in data.rows" :key="index" :class="passing ? ['nodrag nopan cursor-pointer hover:brightness-125', index === picked ? 'outline outline-2 -outline-offset-2 outline-teal' : ''] : null" @click="passing && (picked = index)">
            <td v-for="group in data.groups" :key="group" class="py-2.5 px-4">
              <dashboard-recipe-key :group="group" :value="row.keys[group]" :text="keyText(group, row.keys[group])" :hero="rowHero(row, group)"></dashboard-recipe-key>
            </td>
            <td v-for="key in shown" :key="key" class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">
              <stat-bar v-if="isWinRate(key) && row.values[key] !== null" class="min-w-[9rem]" :value="row.values[key]" :display-text="row.values[key].toFixed(2)" suffix="%" :color="$winRateColor(row.values[key])"></stat-bar>
              <span v-else :class="BETTER.includes(options.columns[key].base) && row.values[key] !== null ? ['font-semibold', row.values[key] >= 0 ? 'text-win' : 'text-loss'] : ''">{{ formatted(row, key) }}</span>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="result.rows.length > data.rows.length" class="text-sm text-subtext">{{ $t('Showing the first :count rows of :total. Add a step that keeps fewer to pick which.', { count: data.rows.length, total: result.rows.length }) }}</p>
    </template>
  </panel-box>
</template>

<script>
import { formatRecipeValue, HERO_GROUPS, MATH_SIGNS, recipeKeyText, UP_IS_GOOD } from '../../utils/recipes';
import { lineUp, mathColumns, mixColumns, mixDisplays, mixDrawn, runSteps, withLetters } from '../../utils/mix';

export default {
  name: 'DashboardMix',
  inject: ['dashboardCanvas', 'dashboardFilters', 'dashboardPageDefaults'],
  props: {
    card: { type: Object, required: true },
    // Saved with it: { name, comment, inputs, steps, hidden, show, up, across }
    content: { type: Object, required: true },
  },
  emits: ['change'],
  data() {
    return {
      BETTER: UP_IS_GOOD,
      changing: false,
      // What the open editor has, shown before it's saved
      preview: null,
      // The row sent on: the first until another is clicked
      picked: 0,
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    now() {
      return this.preview || this.content;
    },
    // Its cards, top left first, each with its letter
    inputs() {
      return withLetters(this.canvas.mixInputs(this.card), this.content.inputs);
    },
    // Every card's numbers are in
    mixed() {
      return this.inputs.length > 0 && this.inputs.every(({ table }) => table);
    },
    lined() {
      return lineUp(this.mixed ? this.inputs : []);
    },
    misfits() {
      return this.inputs.filter(({ key }) => this.lined.misfits.includes(key));
    },
    // The cards' own columns
    cardColumns() {
      return mixColumns(this.mixed ? this.inputs.filter(({ key }) => !this.lined.misfits.includes(key)) : [], this.lined.flat);
    },
    options() {
      return this.optionsFor(this.now.steps);
    },
    result() {
      return runSteps(this.options, this.now.steps, this.lined, Object.keys(this.cardColumns));
    },
    // As a recipe's answer
    data() {
      return { groups: this.lined.groups, columns: Object.keys(this.options.columns), rows: this.result.rows.slice(0, this.options.max_rows) };
    },
    shown() {
      const shown = this.data.columns.filter(key => !this.now.hidden.includes(key));
      return shown.length ? shown : this.data.columns;
    },
    display() {
      const fits = mixDisplays(this.options, this.data.groups, this.data.columns);
      return fits.includes(this.now.show) ? this.now.show : fits[0];
    },
    drawn() {
      return mixDrawn(this.options, this.now, this.data.columns, this.data.groups, this.display);
    },
    // A chart is drawn afresh for other numbers or another look
    chartKey() {
      return JSON.stringify([this.display, this.drawn, this.data.rows, this.data.columns.map(key => this.options.columns[key].title)]);
    },
    // Its steps in words
    lines() {
      const name = key => (this.options.columns[key] && this.$t(this.options.columns[key].title)) || (this.options.groups[key] ? this.$t(this.options.groups[key].title) : '?');
      return this.now.steps.map(step => {
        if (step.do === 'math') return `${step.name} = ${step.parts.map(part => (part.col ? name(part.col) : (part.op ? MATH_SIGNS[part.op] : part.num))).join(' ')}`;
        if (step.do === 'sort') return this.$t(step.direction === 'asc' ? 'Sort by :name, low first' : 'Sort by :name, high first', { name: name(step.by) });
        if (step.how === 'complete') return this.$t('Keep rows every card has');
        if (step.how === 'top') return this.$t('Keep the top :count', { count: step.count });
        return this.$t(step.how === 'at_least' ? 'Keep :name of at least :value' : 'Keep :name of at most :value', { name: name(step.column), value: step.value });
      });
    },
    passing() {
      return !this.canvas.editing && this.canvas.hasOutbound(this.card.key);
    },
    // Its rows' heroes, maps and roles, for the cards its arrows feed. As text: the same again is nothing new
    passText() {
      if (!this.mixed) {
        return null;
      }
      const { groups, rows } = this.data;
      const row = rows[this.picked] || rows[0];
      return JSON.stringify(['hero', 'map', 'role'].map(kind => [kind, groups.includes(kind) ? [row?.keys[kind] ?? null, [...new Set(rows.map(({ keys }) => keys[kind]).filter(Boolean))]] : [null, null]]));
    },
  },
  watch: {
    passText: {
      handler(text) {
        JSON.parse(text || '[]').forEach(([kind, [one, every]]) => {
          this.canvas.publish(this.card, kind, one);
          this.canvas.publish(this.card, `all_${kind}`, every);
        });
      },
      immediate: true,
    },
    // Other rows: the first again
    'data.rows'(rows, before) {
      if (JSON.stringify(rows.map(({ keys }) => keys)) !== JSON.stringify(before.map(({ keys }) => keys))) {
        this.picked = 0;
      }
    },
  },
  methods: {
    // The recipes' options, with this one's columns and players among the groupings
    optionsFor(steps) {
      const { recipes } = this.canvas.cardTypes;
      return { ...recipes, groups: { ...recipes.groups, player: { title: 'Player' } }, columns: { ...this.cardColumns, ...mathColumns(steps) }, compared: {} };
    },
    countOf({ table }) {
      if (!table) {
        return this.$t('Waiting');
      }
      if (table.failed) {
        return this.$t('No numbers');
      }
      return table.rows.length === 1 ? this.$t('1 row') : this.$t(':count rows', { count: table.rows.length });
    },
    groupNames(groups) {
      return groups.map(group => this.$t(this.options.groups[group].title)).join(', ') || this.$t('Everything together');
    },
    problemValues({ values = {} }) {
      return 'name' in values ? { ...values, name: this.$t(values.name) } : values;
    },
    heroRow(name) {
      return (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === name) || null;
    },
    rowHero(row, group) {
      return this.heroRow(['ally', 'enemy'].includes(group) ? row.keys[group] : row.keys.hero);
    },
    keyText(group, value) {
      return group === 'player' ? value.battletag : recipeKeyText(this, group, value);
    },
    labelOf(row, group) {
      return String(this.keyText(group, row.keys[group]));
    },
    imageOf(row) {
      const group = HERO_GROUPS.find(key => this.data.groups.includes(key));
      const hero = group && this.heroRow(row.keys[group]);
      return hero ? `/images/heroes/circular/${hero.short_name}.png` : null;
    },
    isWinRate(key) {
      return ['win_rate', 'win_chance'].includes(this.options.columns[key].base);
    },
    formatted(row, key) {
      const { format, base } = this.options.columns[key];
      return formatRecipeValue(row.values[key], format, base);
    },
    save(content) {
      this.$emit('change', content);
      this.close();
    },
    close() {
      this.changing = false;
      this.preview = null;
    },
  },
};
</script>
