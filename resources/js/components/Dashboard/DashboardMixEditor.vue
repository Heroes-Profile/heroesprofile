<template>
  <!-- A Mix's columns, steps and look. The card shows them as they're changed; Save keeps them -->
  <!-- As wide as the card, never what widens it -->
  <div class="bg-surface-1 rounded-control p-4 flex flex-col gap-3 [contain:inline-size]">
    <div class="flex flex-wrap gap-x-6 gap-y-3">
      <label class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Name') }}
        <input v-model="draft.name" type="text" maxlength="60" :placeholder="$t('Mix')" :class="[inputClass, 'w-64']">
      </label>
      <label class="flex items-start gap-2 text-sm font-medium text-subtext w-full"><span class="pt-2.5">{{ $t('Comment') }}</span>
        <textarea v-model="draft.comment" rows="2" maxlength="500" :placeholder="$t('Explain what this shows, for anyone looking at the board')" class="flex-1 min-w-0 rounded !bg-surface-3 px-3 py-2 text-white placeholder:text-subtext focus:outline-none"></textarea>
      </label>
      <div class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Show as') }}
        <tab-button :key="displays.join()" :tabs="displayTabs" :overridedefaultside="shownAs" small dark @tab-click="draft.show = $event"></tab-button>
        <span v-if="shownAs === 'number'" class="font-normal">{{ $t('Shows the first row only. Sort so the one you want comes first.') }}</span>
      </div>
      <!-- Which number goes where -->
      <template v-if="isChart">
        <div class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t(shownAs === 'heatmap' ? 'Colour' : 'Up') }}
          <div class="w-72">
            <multi-select-filter v-if="several" :key="'ups' + chartRun" text="Value" :hidelabel="true" :compact="true" :nosearch="true" :values="named(all)" :default-value="ups" @input-changed="draft.up = $event.value"></multi-select-filter>
            <single-select-filter v-else :key="'up' + chartRun" text="Value" :hidelabel="true" :compact="true" :nosearch="true" :values="named(all)" :default-value="drawn.value" @input-changed="draft.up = $event.value ? [$event.value] : []"></single-select-filter>
          </div>
        </div>
        <div v-if="shownAs === 'scatter'" class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Across') }}
          <div class="w-72"><single-select-filter :key="'across' + chartRun" text="Across" :hidelabel="true" :compact="true" :nosearch="true" :values="named(all)" :default-value="drawn.across" @input-changed="draft.across = $event.value || null"></single-select-filter></div>
        </div>
      </template>
      <div v-else class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Columns') }}
        <div class="w-72"><multi-select-filter :key="'shown' + all.join()" text="Columns" :hidelabel="true" :compact="true" :nosearch="true" :values="named(all)" :default-value="all.filter(key => !draft.hidden.includes(key))" @input-changed="showOnly($event.value)"></multi-select-filter></div>
      </div>
    </div>
    <p v-if="several && ups.length > drawnCount" class="text-sm text-subtext">{{ $t('A chart has room for six numbers of two kinds (percentages and MMR, say). The rest are left out.') }}</p>

    <div v-for="(step, index) in draft.steps" :key="step.uid" class="bg-surface-2 rounded-control px-3 py-2 flex flex-col gap-1">
      <div class="flex flex-wrap items-center gap-3">
        <span class="w-36 shrink-0 font-semibold text-white">{{ index + 1 }}. {{ $t(verbs[step.do]) }}</span>

        <template v-if="step.do === 'math'">
          <input v-model="step.name" type="text" maxlength="40" :placeholder="$t('Name of the column')" :aria-label="$t('Name of the column')" :class="[inputClass, 'w-52']">
          <tab-button :tabs="formatTabs" :overridedefaultside="step.format" small dark @tab-click="step.format = $event"></tab-button>
        </template>

        <template v-else-if="step.do === 'sort'">
          <div class="flex-1 min-w-[12rem]">
            <single-select-filter :key="'sort' + usable[index].join()" text="Sort by" :hidelabel="true" :compact="true" :values="[...named(usable[index]), ...orderedGroups]" :default-value="step.by" @input-changed="step.by = $event.value"></single-select-filter>
          </div>
          <tab-button :tabs="directionTabs" :overridedefaultside="step.direction" small dark @tab-click="step.direction = $event"></tab-button>
        </template>

        <template v-else>
          <div class="w-52">
            <single-select-filter text="Keep" :hidelabel="true" :compact="true" :nosearch="true" :values="keepWays" :default-value="step.how" @input-changed="step.how = $event.value || 'top'"></single-select-filter>
          </div>
          <input v-if="step.how === 'top'" v-model="step.count" type="number" min="1" :max="options.max_rows" :aria-label="$t('How many')" :class="[inputClass, 'w-24']">
          <template v-else-if="step.how !== 'complete'">
            <div class="flex-1 min-w-[12rem]">
              <single-select-filter :key="'keep' + usable[index].join()" text="Column" :hidelabel="true" :compact="true" :values="named(usable[index])" :default-value="step.column" @input-changed="step.column = $event.value"></single-select-filter>
            </div>
            <input v-model="step.value" type="number" step="any" :aria-label="$t('Number')" :class="[inputClass, 'w-28']">
          </template>
        </template>

        <span class="ml-auto flex items-center gap-1 text-subtext">
          <button type="button" class="p-1 hover:text-white disabled:opacity-40" :disabled="!index" :title="$t('Move up')" :aria-label="$t('Move up')" @click="move(index, -1)"><i class="fa-solid fa-arrow-up"></i></button>
          <button type="button" class="p-1 hover:text-white disabled:opacity-40" :disabled="index === draft.steps.length - 1" :title="$t('Move down')" :aria-label="$t('Move down')" @click="move(index, 1)"><i class="fa-solid fa-arrow-up rotate-180"></i></button>
          <button type="button" class="p-1 hover:text-white" :title="$t('Remove')" :aria-label="$t('Remove')" @click="draft.steps.splice(index, 1)"><i class="fa-solid fa-xmark"></i></button>
        </span>
      </div>
      <template v-if="step.do === 'math'">
        <div class="flex flex-wrap items-center gap-2 py-1">
          <span v-for="(part, at) in step.parts" :key="at" :class="['h-[2.5rem] rounded-lg flex items-center gap-2 px-2.5 text-white', part.op ? 'font-semibold' : 'bg-surface-3']">
            <template v-if="part.col">{{ options.columns[part.col] ? $t(options.columns[part.col].title) : '?' }}</template>
            <template v-else-if="part.op">{{ signs[part.op] }}</template>
            <input v-else v-model="part.num" type="number" step="any" :aria-label="$t('Number')" class="w-20 !bg-transparent text-white focus:outline-none">
            <button type="button" class="leading-none text-subtext hover:text-white" :aria-label="$t('Remove')" @click="step.parts.splice(at, 1)">x</button>
          </span>
        </div>
        <div v-if="step.parts.length < options.max_math_parts" class="flex flex-wrap items-center gap-2">
          <div class="w-72"><single-select-filter :key="'part' + step.parts.length + usable[index].join()" text="Column" :hidelabel="true" :compact="true" placeholder="Add a column" :values="named(usable[index])" @input-changed="$event.value && step.parts.push({ col: $event.value })"></single-select-filter></div>
          <button type="button" :class="partClass" @click="step.parts.push({ num: 1 })">{{ $t('Number') }}</button>
          <button v-for="(text, sign) in signs" :key="sign" type="button" :class="partClass" @click="step.parts.push({ op: sign })">{{ text }}</button>
        </div>
      </template>
      <p v-if="problems[index]" class="text-sm text-red">{{ $t(problems[index].text, problemValues(problems[index])) }}</p>
      <p v-else-if="step.do === 'keep' && step.how === 'complete'" class="text-sm text-subtext">{{ $t('Leaves out rows with a number missing from any card.') }}</p>
    </div>

    <div v-if="draft.steps.length < options.max_steps" class="flex flex-wrap items-center gap-2 text-sm text-subtext">
      {{ $t('Add step') }}
      <button v-for="kind in addable" :key="kind" type="button" class="px-2.5 py-1.5 rounded-lg text-xs font-medium bg-surface-3 hover:bg-surface-4 text-white" @click="add(kind)"><i class="fa-solid fa-plus"></i> {{ $t(verbs[kind]) }}</button>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <custom-button color="teal" text="Save" :ignoreclick="true" :disabled="!runs" @click="$emit('save', cleaned)"></custom-button>
      <custom-button text="Cancel" :ignoreclick="true" @click="$emit('close')"></custom-button>
    </div>
  </div>
</template>

<script>
import { MATH_SIGNS } from '../../utils/recipes';
import { cleanMix, columnsBefore, mixDisplays, mixDrawn, mixStepProblem } from '../../utils/mix';

export default {
  name: 'DashboardMixEditor',
  props: {
    content: { type: Object, required: true },
    inputs: { type: Array, required: true },
    // The cards' own columns, by key, and what its rows are by
    columns: { type: Object, required: true },
    groups: { type: Array, required: true },
    // steps => the options with their columns
    optionsFor: { type: Function, required: true },
  },
  emits: ['preview', 'save', 'close'],
  data() {
    const { name, comment, steps, hidden, show, up, across } = JSON.parse(JSON.stringify(this.content));
    return {
      draft: { name: name || '', comment: comment || '', steps: steps.map((step, uid) => ({ ...step, uid })), hidden, show, up, across },
      uids: steps.length,
      verbs: { math: 'Calculate', sort: 'Sort by', keep: 'Keep' },
      signs: MATH_SIGNS,
      inputClass: 'h-[2.5rem] rounded !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none',
      partClass: 'min-w-[2.5rem] h-[2.5rem] px-2.5 rounded-lg text-sm font-medium bg-surface-3 hover:bg-surface-4 text-white',
      formatTabs: [
        { key: 'number', text: 'Number' },
        { key: 'percent', text: 'Percent' },
      ],
      directionTabs: [
        { key: 'desc', text: 'High first' },
        { key: 'asc', text: 'Low first' },
      ],
    };
  },
  computed: {
    options() {
      return this.optionsFor(this.draft.steps);
    },
    own() {
      return Object.keys(this.columns);
    },
    all() {
      return Object.keys(this.options.columns);
    },
    displays() {
      return mixDisplays(this.options, this.groups, this.all);
    },
    displayTabs() {
      const names = { table: 'Table', number: 'Number', bars: 'Bars', lines: 'Lines', heatmap: 'Heatmap', scatter: 'Scatter' };
      return this.displays.map(key => ({ key, text: names[key] }));
    },
    shownAs() {
      return this.displays.includes(this.draft.show) ? this.draft.show : this.displays[0];
    },
    isChart() {
      return !['table', 'number'].includes(this.shownAs) && this.all.length > 0;
    },
    several() {
      return ['bars', 'lines'].includes(this.shownAs) && this.groups.length === 1;
    },
    drawn() {
      return mixDrawn(this.options, this.draft, this.all, this.groups, this.shownAs);
    },
    drawnCount() {
      return this.drawn.values.length + (this.drawn.line ? 1 : 0);
    },
    // Those picked, or the ones it starts with
    ups() {
      const picked = this.draft.up.filter(key => this.all.includes(key));
      return picked.length ? picked : [...this.drawn.values, ...(this.drawn.line ? [this.drawn.line] : [])];
    },
    // The chart's pickers are drawn afresh for another chart or other columns
    chartRun() {
      return [this.shownAs, ...this.all].join();
    },
    usable() {
      return this.draft.steps.map((step, index) => columnsBefore(this.own, this.draft.steps, index));
    },
    orderedGroups() {
      return this.groups.filter(group => this.options.groups[group].ordered).map(code => ({ code, name: this.$t(this.options.groups[code].title) }));
    },
    problems() {
      return this.draft.steps.map((step, index) => mixStepProblem(this.options, this.draft.steps, index, this.own, this.groups));
    },
    runs() {
      return !this.problems.some(Boolean);
    },
    cleaned() {
      return cleanMix(this.draft, this.inputs, this.own);
    },
    keepWays() {
      return [
        { code: 'top', name: this.$t('The top') },
        { code: 'at_least', name: this.$t('At least') },
        { code: 'at_most', name: this.$t('At most') },
        { code: 'complete', name: this.$t('Rows every card has') },
      ];
    },
    addable() {
      return [...(this.nextMath < 100 ? ['math'] : []), 'sort', 'keep'];
    },
    nextMath() {
      return Math.max(0, ...this.draft.steps.filter(step => step.do === 'math').map(step => Number(step.key.slice(5)))) + 1;
    },
  },
  watch: {
    draft: {
      handler() {
        this.$emit('preview', this.cleaned);
      },
      deep: true,
    },
  },
  methods: {
    // Own names, so none is looked up as the site's text
    named(keys) {
      return keys.map(code => ({ code, name: this.options.columns[code].title, label: this.options.columns[code].title }));
    },
    problemValues({ values = {} }) {
      return 'name' in values ? { ...values, name: this.$t(values.name) } : values;
    },
    showOnly(keys) {
      this.draft.hidden = this.all.filter(key => !keys.includes(key));
    },
    add(kind) {
      this.uids += 1;
      this.draft.steps.push({
        uid: this.uids,
        ...{
          math: { do: 'math', key: `math_${this.nextMath}`, name: '', format: 'number', parts: [] },
          sort: { do: 'sort', by: this.all[this.all.length - 1] || '', direction: 'desc' },
          keep: { do: 'keep', how: 'top', count: 10, column: '', value: 0 },
        }[kind],
      });
    },
    move(index, by) {
      const [step] = this.draft.steps.splice(index, 1);
      this.draft.steps.splice(index + by, 0, step);
    },
  },
};
</script>
