<template>
  <!-- A recipe's steps, run in this order. Nothing changes on the card until Update -->
  <!-- As wide as the card, never what widens it -->
  <div class="nodrag nopan bg-surface-1 rounded-control p-4 flex flex-col gap-3 [contain:inline-size]">
    <!-- The user's own, by name. Using one fills in the steps below; the card then keeps its own copy -->
    <div class="flex flex-wrap items-center gap-3 text-sm font-medium text-subtext">{{ $t('Saved recipes') }}
      <div v-if="savedNames.length" class="w-64"><single-select-filter :key="'saved' + loads + savedNames.map(item => item.code)" text="Saved recipes" :hidelabel="true" :compact="true" placeholder="Use a saved recipe" :values="savedNames" :default-value="usedId" @input-changed="useSaved($event.value)"></single-select-filter></div>
      <span v-else-if="saved" class="font-normal">{{ $t('None yet. Name this one and save it to use it on other cards.') }}</span>
      <button v-if="usedId" type="button" :class="partClass" :disabled="saving" @click="removeSaved">{{ $t(removing ? 'Delete it? Cards using it stay as they are' : 'Delete') }}</button>
      <p v-if="savedNote" :class="savedNote.error ? 'text-red' : ''">{{ savedNote.text }}</p>
    </div>
    <div class="flex flex-wrap gap-x-6 gap-y-3">
      <label class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Name') }}
        <input v-model="name" type="text" maxlength="60" :placeholder="$t('Recipe')" :class="[inputClass, 'w-64']">
      </label>
      <label class="flex items-start gap-2 text-sm font-medium text-subtext w-full"><span class="pt-2.5">{{ $t('Comment') }}</span>
        <textarea v-model="comment" rows="2" maxlength="500" :placeholder="$t('Explain what this shows, for anyone looking at the board')" class="flex-1 min-w-0 rounded !bg-surface-3 px-3 py-2 text-white placeholder:text-subtext focus:outline-none"></textarea>
      </label>
      <label class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Minimum games') }}
        <input v-model="minGames" type="number" :min="floor.lowest" :class="[inputClass, 'w-28']">
      </label>
      <div class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Show as') }}
        <tab-button :tabs="displayTabs" :overridedefaultside="shownAs" small dark @tab-click="show = $event"></tab-button>
        <span v-if="shownAs === 'number'" class="font-normal">{{ $t('Shows the first row only. Sort so the one you want comes first.') }}</span>
      </div>
      <!-- What a chart draws, of the columns worked out -->
      <template v-if="picksValue">
        <div class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t(shownAs === 'heatmap' ? 'Colour' : 'Up') }}
          <div class="w-52"><single-select-filter :key="'value' + loads + valueNames.map(item => item.code)" text="Value" :hidelabel="true" :compact="true" :nosearch="true" :values="valueNames" :default-value="drawn.value" @input-changed="value = $event.value"></single-select-filter></div>
        </div>
        <div v-if="shownAs === 'scatter'" class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Across') }}
          <div class="w-52"><single-select-filter :key="'across' + loads + valueNames.map(item => item.code)" text="Across" :hidelabel="true" :compact="true" :nosearch="true" :values="valueNames" :default-value="drawn.across" @input-changed="across = $event.value"></single-select-filter></div>
        </div>
      </template>
    </div>

    <dashboard-design-editor
      v-if="shownAs === 'design'"
      :key="'design' + loads"
      :design="design"
      :options="options"
      :grouped="steps[0].by"
      :columns="columns"
      :start-columns="startColumns"
      :one-hero="oneHero"
      :compare="compare"
      :sample="sample"
      :hero-of="heroOf"
      @change="design = $event"
    ></dashboard-design-editor>

    <!-- The games all of it is worked out from: the card's own filters, changed in its settings -->
    <div class="bg-surface-2 rounded-control px-3 py-2 flex flex-wrap items-center gap-3">
      <span class="w-36 shrink-0 font-semibold text-white">{{ $t('Games from') }}</span>
      <span class="flex-1 min-w-[12rem]">{{ gamesFrom }}</span>
      <custom-button text="Change filters" size="small" :ignoreclick="true" @click="$emit('filters')"></custom-button>
    </div>

    <!-- A second set of games beside these, matched on the grouping -->
    <div class="bg-surface-2 rounded-control px-3 py-2 flex flex-col gap-2">
      <div class="flex flex-wrap items-center gap-3">
        <span class="w-36 shrink-0 font-semibold text-white">{{ $t('Compare with') }}</span>
        <tab-button :tabs="compareTabs" :overridedefaultside="compareWho" small dark @tab-click="compareWith"></tab-button>
      </div>
      <template v-if="compareWho !== 'none'">
        <div :key="compareWho + loads" class="flex flex-wrap gap-3 [&_#filter-label]:!p-0">
          <player-picker-filter v-if="compareWho === 'player'" text="Player" :single="true" :initial="comparedPlayer" @input-changed="pickPlayer"></player-picker-filter>
          <div v-if="compares('timeframe')" class="w-60"><dashboard-timeframes :timeframe="compareFilters.timeframe" :type="compareFilters.timeframe_type" @change="Object.assign(compareFilters, $event)"></dashboard-timeframes></div>
          <div v-for="filter in compareLists" :key="filter.key" class="w-60">
            <multi-select-filter :text="filter.text" :compact="true" :optional="true" :placeholder="filter.placeholder" :groupbyyear="filter.key === 'season'" :values="filter.values" :default-value="compareFilters[filter.key] || []" @input-changed="compareFilters[filter.key] = $event.value"></multi-select-filter>
          </div>
          <div v-if="compares('hero')" class="w-60">
            <single-select-filter text="Hero" :compact="true" placeholder="Same as the card" :values="heroOptions" :default-value="compareFilters.hero || ''" @input-changed="compareFilters.hero = $event.value"></single-select-filter>
          </div>
          <date-range-filter v-if="compares('start_date')" :start-date="compareFilters.start_date" :end-date="compareFilters.end_date" @input-changed="setDate"></date-range-filter>
        </div>
        <p v-if="compareProblem" class="text-sm text-red">{{ $t(compareProblem) }}</p>
        <p v-else class="text-sm text-subtext">{{ $t(compareNote) }}</p>
      </template>
    </div>

    <div v-for="(step, index) in steps" :key="step.uid" ref="stepRows" :data-step="index" :class="['relative bg-surface-2 rounded-control px-3 py-2 flex flex-col gap-1', drag && drag.from === index ? 'opacity-50' : '']">
      <!-- Where a dragged step will land -->
      <span v-if="drag && drag.to === index && drag.to !== drag.from" :class="['absolute inset-x-0 h-1 rounded bg-teal', drag.to < drag.from ? '-top-2' : '-bottom-2']"></span>
      <div class="flex flex-wrap items-center gap-3">
        <!-- Dragged by its name to a new place; the arrows do the same. Group by is always first -->
        <span
          :class="['w-36 shrink-0 font-semibold text-white flex items-center gap-2', step.do !== 'group' && steps.length > 2 ? 'cursor-grab active:cursor-grabbing touch-none select-none' : '']"
          :title="step.do !== 'group' && steps.length > 2 ? $t('Drag to reorder') : null"
          @pointerdown="startDrag(index, $event)"
        >
          <i v-if="steps.length > 2" :class="['fa-solid fa-grip-vertical text-subtext', { invisible: step.do === 'group' }]"></i>
          <span>{{ index + 1 }}. {{ $t(verbs[step.do]) }}</span>
        </span>

        <div v-if="step.do === 'group'" class="flex-1 min-w-[14rem]">
          <multi-select-filter text="Group by" :hidelabel="true" :compact="true" :optional="true" placeholder="Everything together" :values="named(Object.keys(options.groups).filter(group => (forPlayer ? !options.groups[group].teams : !options.groups[group].player)))" :default-value="step.by" @input-changed="groupBy(step, $event.value)"></multi-select-filter>
        </div>

        <div v-else-if="step.do === 'work_out'" class="flex-1 min-w-[14rem]">
          <multi-select-filter text="Work out" :hidelabel="true" :compact="true" :values="named(choices[index].columns)" :headings="columnHeadings" :default-value="step.columns" @input-changed="step.columns = $event.value"></multi-select-filter>
        </div>

        <!-- Put together from picks, in reading order; each part can be taken out -->
        <template v-else-if="step.do === 'math'">
          <input v-model="step.name" type="text" maxlength="40" :placeholder="$t('Name of the column')" :aria-label="$t('Name of the column')" :class="[inputClass, 'w-52']">
          <tab-button :tabs="formatTabs" :overridedefaultside="step.format" small dark @tab-click="step.format = $event"></tab-button>
        </template>

        <!-- The same stats in some of the games: what they're called, and what to work out in them -->
        <template v-else-if="step.do === 'only'">
          <input v-model="step.name" type="text" maxlength="40" :placeholder="$t('Name these games')" :aria-label="$t('Name these games')" :class="[inputClass, 'w-52']">
          <div class="flex-1 min-w-[12rem]">
            <multi-select-filter text="Work out" :hidelabel="true" :compact="true" placeholder="Work out" :values="named(choices[index].only)" :headings="columnHeadings" :default-value="step.columns" @input-changed="step.columns = $event.value"></multi-select-filter>
          </div>
          <label class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t('Minimum games') }}
            <input v-model="step.min_games" type="number" :min="floor.lowest" :class="[inputClass, 'w-24']">
          </label>
        </template>

        <template v-else-if="step.do === 'sort' || step.do === 'each_level'">
          <div class="flex-1 min-w-[12rem]">
            <single-select-filter text="Sort by" :hidelabel="true" :compact="true" :values="named(choices[index].sort)" :default-value="step.by" @input-changed="step.by = $event.value"></single-select-filter>
          </div>
          <tab-button :tabs="directionTabs" :overridedefaultside="step.direction" small dark @tab-click="step.direction = $event"></tab-button>
        </template>

        <template v-else>
          <div class="w-48">
            <single-select-filter text="Keep" :hidelabel="true" :compact="true" :nosearch="true" :values="keepWays" :default-value="step.how" @input-changed="step.how = $event.value || 'top'"></single-select-filter>
          </div>
          <input v-if="['top', 'most_played'].includes(step.how)" v-model="step.count" type="number" min="1" :max="step.how === 'top' ? options.max_rows : options.max_most_played" :aria-label="$t('How many')" :class="[inputClass, 'w-24']">
          <div v-if="step.how === 'most_played'" class="flex-1 min-w-[12rem]">
            <single-select-filter text="Most played" :hidelabel="true" :compact="true" placeholder="Pick what" :values="named(choices[index].per)" :default-value="step.of" @input-changed="step.of = $event.value"></single-select-filter>
          </div>
          <div v-else-if="step.how === 'one_per'" class="flex-1 min-w-[12rem]">
            <multi-select-filter text="One per" :hidelabel="true" :compact="true" :values="named(choices[index].per)" :default-value="step.by" @input-changed="step.by = $event.value"></multi-select-filter>
          </div>
          <template v-else-if="step.how !== 'top'">
            <div class="flex-1 min-w-[12rem]">
              <single-select-filter text="Column" :hidelabel="true" :compact="true" :values="named(choices[index].keep)" :default-value="step.column" @input-changed="step.column = $event.value"></single-select-filter>
            </div>
            <input v-model="step.value" type="number" step="any" :aria-label="$t('Number')" :class="[inputClass, 'w-28']">
          </template>
        </template>

        <span v-if="step.do !== 'group'" class="ml-auto flex items-center gap-1 text-subtext">
          <button type="button" class="p-1 hover:text-white disabled:opacity-40" :disabled="index < 2" :title="$t('Move up')" :aria-label="$t('Move up')" @click="move(index, -1)"><i class="fa-solid fa-arrow-up"></i></button>
          <button type="button" class="p-1 hover:text-white disabled:opacity-40" :disabled="index === steps.length - 1" :title="$t('Move down')" :aria-label="$t('Move down')" @click="move(index, 1)"><i class="fa-solid fa-arrow-up rotate-180"></i></button>
          <!-- A build level by level can't do without -->
          <button v-if="step.do !== 'each_level'" type="button" class="p-1 hover:text-white" :title="$t('Remove')" :aria-label="$t('Remove')" @click="steps.splice(index, 1)"><i class="fa-solid fa-xmark"></i></button>
        </span>
      </div>
      <div v-if="step.do === 'math'" class="flex flex-wrap items-center gap-2 py-1">
        <span v-for="(part, at) in step.parts" :key="at" :class="['h-[2.5rem] rounded-lg flex items-center gap-2 px-2.5 text-white', part.op ? 'font-semibold' : 'bg-surface-3']">
          <template v-if="part.col">{{ named([part.col])[0].name }}</template>
          <template v-else-if="part.op">{{ signs[part.op] }}</template>
          <input v-else v-model="part.num" type="number" step="any" :aria-label="$t('Number')" class="w-20 !bg-transparent text-white focus:outline-none">
          <button type="button" class="leading-none text-subtext hover:text-white" :aria-label="$t('Remove')" @click="step.parts.splice(at, 1)">x</button>
        </span>
      </div>
      <div v-if="step.do === 'math' && step.parts.length < options.max_math_parts" class="flex flex-wrap items-center gap-2">
        <div class="w-60"><single-select-filter :key="'part' + step.parts.length" text="Column" :hidelabel="true" :compact="true" placeholder="Add a column" :values="named(choices[index].keep)" @input-changed="$event.value && step.parts.push({ col: $event.value })"></single-select-filter></div>
        <button type="button" :class="partClass" @click="step.parts.push({ num: 1 })">{{ $t('Number') }}</button>
        <button v-for="(text, sign) in signs" :key="sign" type="button" :class="partClass" @click="step.parts.push({ op: sign })">{{ text }}</button>
      </div>
      <!-- Which games: every condition, with any of its values -->
      <div v-if="step.do === 'only'" class="flex flex-wrap items-center gap-2 py-1">
        <div v-for="of in Object.keys(step.when)" :key="of" class="flex items-center gap-2 text-sm font-medium text-subtext">{{ $t(options.only[of].title) }}
          <div class="w-60"><multi-select-filter :text="options.only[of].title" :hidelabel="true" :compact="true" :optional="true" placeholder="Pick" :groupbyyear="of === 'season'" :values="onlyLists[of]" :default-value="step.when[of]" @input-changed="step.when[of] = $event.value"></multi-select-filter></div>
          <button type="button" class="leading-none hover:text-white" :aria-label="$t('Remove')" @click="delete step.when[of]">x</button>
        </div>
        <div v-if="onlyKinds(step).length" class="w-60"><single-select-filter :key="'when' + Object.keys(step.when)" text="Which games" :hidelabel="true" :compact="true" :nosearch="true" placeholder="Pick which games" :values="onlyKinds(step)" @input-changed="$event.value && (step.when[$event.value] = [])"></single-select-filter></div>
      </div>
      <p v-if="problems[index]" class="text-sm text-red">{{ $t(problems[index].text, problemValues(problems[index])) }}</p>
      <p v-else-if="step.do === 'group' && step.by.length === 2 && groupHint" class="text-sm text-subtext">{{ $t(groupHint) }}</p>
      <p v-else-if="step.do === 'only'" class="text-sm text-subtext">{{ $t('Rows with fewer than :count of these games show -.', { count: step.min_games }) }}{{ step.when.evenness ? ' ' + $t('Even teams goes by the players\' MMR before the game, not by how close it was.') : '' }}</p>
      <p v-else-if="step.do === 'sort'" class="text-sm text-subtext">{{ sortNote(index) }}</p>
      <p v-else-if="step.do === 'each_level'" class="text-sm text-subtext">{{ $t('From each level 1 talent, takes the best at 4 among games with it, then at 7 among games with both, up to 20. A build stops where no talent has the minimum games.') }}</p>
      <p v-else-if="step.do === 'keep' && step.how === 'one_per'" class="text-sm text-subtext">{{ $t('Keeps the first row of each, in the order sorted so far.') }}</p>
      <p v-else-if="step.do === 'keep' && step.how === 'most_played'" class="text-sm text-subtext">{{ $t('Adds up the games of each, and keeps every row of the ones with the most. They come most played first, unless a step sorts them.') }}</p>
    </div>

    <div v-if="cleaned.length < options.max_steps" class="flex flex-wrap items-center gap-2 text-sm text-subtext">
      {{ $t('Add step') }}
      <button v-for="kind in addable" :key="kind" type="button" class="px-2.5 py-1.5 rounded-lg text-xs font-medium bg-surface-3 hover:bg-surface-4 text-white" @click="add(kind)"><i class="fa-solid fa-plus"></i> {{ $t(verbs[kind]) }}</button>
    </div>

    <p v-if="problem || error" class="text-red">{{ problem || error }}</p>
    <div class="flex flex-wrap items-center gap-3">
      <custom-button color="teal" text="Update" :ignoreclick="true" :disabled="!runs" :loading="updating" loading-label="Updating" @click="update"></custom-button>
      <custom-button :text="sameName ? 'Replace saved recipe' : 'Save recipe'" :ignoreclick="true" :disabled="!runs || !name.trim()" :loading="saving" loading-label="Saving" @click="save"></custom-button>
      <custom-button text="Close" :ignoreclick="true" @click="close"></custom-button>
      <span v-if="!name.trim()" class="text-sm text-subtext">{{ $t('Name it to save it.') }}</span>
      <span v-if="changed" class="text-sm text-subtext">{{ $t('Changed since the last update.') }}</span>
    </div>

    <!-- On the page: the canvas is zoomed and moved, and would take a popup inside it along -->
    <Teleport to="body">
      <modal-box v-if="closing" title="Close without updating?" @close="closing = false">
        <p class="text-center">{{ $t(runs ? 'Your changes to this recipe aren\'t on the card yet. Update to keep them, or close to lose them.' : 'Your changes to this recipe aren\'t on the card yet, and it can\'t update until the problem in red is fixed. Close to lose them, or go back to fix it.') }}</p>
        <template #footer>
          <div class="flex flex-wrap justify-center gap-4">
            <custom-button v-if="runs" color="teal" text="Update and close" :ignoreclick="true" :loading="updating" loading-label="Updating" @click="updateAndClose"></custom-button>
            <custom-button v-else color="teal" text="Go back" :ignoreclick="true" @click="closing = false"></custom-button>
            <custom-button text="Close without updating" :ignoreclick="true" @click="$emit('close')"></custom-button>
          </div>
        </template>
      </modal-box>
    </Teleport>
  </div>
</template>

<script>
import { chartColumns, chartExtras, cleanCompare, cleanDesign, cleanSteps, columnTitle, compareKeysFor, isByLevel, MATH_SIGNS, onlyValues, recipeDisplays, recipeGroups, recipeShownAs, shownColumns, stepChoices, stepProblem, visibleColumns, withMath } from '../../utils/recipes';

// What a Keep starts on, whichever way it keeps
const KEEP = { how: 'top', count: 10, by: [], of: '', column: 'games', value: 100 };

export default {
  name: 'DashboardRecipeEditor',
  inject: ['dashboardCanvas', 'dashboardFilters', 'regionsmap'],
  props: {
    recipe: { type: Object, required: true },
    // The card's filters, in words
    gamesFrom: { type: String, default: '' },
    // The card's filters pick one hero
    oneHero: { type: Boolean, default: false },
    // The player the card is about, if it's one's games
    player: { type: Object, default: null },
    // A card of one player's games, whether or not one is picked
    forPlayer: { type: Boolean, default: false },
    // Who the card's games are with, if it's only those
    friend: { type: Object, default: null },
    // Minimum games: { default, lowest }
    floor: { type: Object, required: true },
    // The server's reply when it wouldn't run
    error: { type: String, default: null },
    updating: { type: Boolean, default: false },
    // A row of the answer on the card, to design with, and what gives a row's hero
    sample: { type: Object, default: null },
    heroOf: { type: Function, required: true },
  },
  emits: ['update', 'close', 'filters'],
  data() {
    return {
      ...this.fields(this.recipe, 0),
      // Saved recipes brought in so far, to draw the pickers afresh
      loads: 0,
      // The saved one last used or saved
      usedId: null,
      saving: false,
      // Delete was clicked once
      removing: false,
      // How the last save or delete went: { text, error }
      savedNote: null,
      // A step being dragged: { from, to }, by place
      drag: null,
      // Asking whether to close with changes not on the card
      closing: false,
      verbs: { group: 'Group by', work_out: 'Work out', math: 'Calculate', only: 'Only in', each_level: 'Best at each level', sort: 'Sort by', keep: 'Keep' },
      inputClass: 'h-[2.5rem] rounded !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none',
      signs: MATH_SIGNS,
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
    // null until they've loaded
    saved() {
      return this.dashboardCanvas.savedRecipes?.filter(item => item.for_player === this.forPlayer) || null;
    },
    savedNames() {
      return (this.saved || []).map(item => ({ code: item.id, name: item.name, label: item.name }));
    },
    // Saving replaces it
    sameName() {
      const name = this.name.trim().toLowerCase();
      return (this.saved || []).find(item => item.name.toLowerCase() === name) || null;
    },
    runs() {
      return !this.problem && !this.compareProblem && !this.problems.some(Boolean);
    },
    options() {
      return withMath(this.dashboardCanvas.cardTypes.recipes, this.steps);
    },
    // Calculate until it has all it can take
    addable() {
      return ['work_out', ...(this.steps.filter(step => step.do === 'only').length < this.options.max_only && this.nextOnly < 100 && !isByLevel(this.options, this.steps[0].by) ? ['only'] : []), ...(this.steps.filter(step => step.do === 'math').length < this.options.max_math && this.nextMath < 100 ? ['math'] : []), 'sort', 'keep'];
    },
    // What each Only in condition can be
    onlyLists() {
      return Object.fromEntries(Object.keys(this.options.only).map(of => [of, onlyValues(this, this.options, of)]));
    },
    keepWays() {
      return [
        { code: 'top', name: this.$t('The top') },
        { code: 'most_played', name: this.$t('The most played') },
        { code: 'one_per', name: this.$t('One for each') },
        { code: 'at_least', name: this.$t('At least') },
        { code: 'at_most', name: this.$t('At most') },
      ];
    },
    displayTabs() {
      const names = { builds: 'Builds', table: 'Table', number: 'Number', bars: 'Bars', lines: 'Lines', heatmap: 'Heatmap', scatter: 'Scatter', design: 'Design' };
      return recipeDisplays(this.options, this.steps[0].by, this.columns).map(key => ({ key, text: names[key] }));
    },
    columns() {
      return shownColumns(this.options, this.cleaned, this.compare);
    },
    // What a new design has
    startColumns() {
      return visibleColumns(this.cleaned, this.columns);
    },
    picksValue() {
      return ['bars', 'lines', 'heatmap', 'scatter'].includes(this.shownAs) && this.columns.length > 1;
    },
    valueNames() {
      return this.named(this.columns);
    },
    drawn() {
      return chartColumns(this, this.columns);
    },
    // Where each of two groupings goes
    groupHint() {
      return {
        bars: 'The first one picked goes along the chart, the second is the colours.',
        lines: 'The one with an order of its own (rank, patch, month, game length...) goes along the bottom, the other is the lines.',
        heatmap: 'The first one picked is the rows, the second the columns.',
      }[this.shownAs] || null;
    },
    // The table when the grouping no longer fits what was picked
    shownAs() {
      return recipeShownAs(this.options, this.steps[0].by, this.columns, this.show);
    },
    choices() {
      return this.steps.map((step, index) => stepChoices(this.options, this.steps, index, this.oneHero, this.compare, this.forPlayer));
    },
    problems() {
      return this.steps.map((step, index) => stepProblem(this.options, this.steps, index, this.oneHero, this.compare, this.forPlayer));
    },
    compareTabs() {
      return [
        { key: 'none', text: 'Nothing' },
        { key: 'everyone', text: 'Everyone' },
        ...(this.player ? [{ key: 'same', text: 'Their other games' }] : [{ key: 'previous', text: 'Patch before' }]),
        { key: 'player', text: this.player ? 'Another player' : 'A player' },
      ];
    },
    // Whose games those are: the patch before's are everyone's
    comparedWho() {
      return this.compareWho === 'previous' ? 'everyone' : this.compareWho;
    },
    compareNote() {
      if (this.compareWho === 'previous') {
        return 'The patch before the one on the card, or as many before as it has picked. Anything left empty is as on the card.';
      }
      if (this.compareWho === 'same' && this.friend && !Object.keys(this.compare.filters).length) {
        return 'Their games without the friend picked on the card. Pick anything here and it\'s games with them again.';
      }
      return this.compareWho === 'everyone' && this.player ? 'Anything left empty is as on the card. Timeframes left empty are the latest one.' : 'Anything left empty is as on the card.';
    },
    // As saved, null for none
    compare() {
      return this.compareWho === 'none' ? null : cleanCompare(this.options, { who: this.comparedWho, player: this.comparePlayer, filters: this.compareFilters }, this.steps[0].by);
    },
    comparedPlayer() {
      const player = this.comparePlayer;
      return player ? [{ ...player, battletagShort: player.battletag, regionName: this.regionsmap[player.region] }] : [];
    },
    compareLists() {
      const lists = this.dashboardFilters;
      return [
        { key: 'season', text: 'Season', values: lists.seasons },
        { key: 'game_type', text: 'Game Type', values: lists.game_types_full },
        { key: 'league_tier', text: 'Player Rank', values: lists.rank_tiers, placeholder: 'All' },
        { key: 'region', text: 'Region', values: lists.regions, placeholder: 'All' },
      ].filter(filter => this.compares(filter.key));
    },
    heroOptions() {
      return this.dashboardFilters.heroes.map(hero => ({ code: hero.name, name: this.$heroName(hero.name) }));
    },
    compareProblem() {
      if (this.compareWho === 'player' && !this.comparePlayer) {
        return 'Pick the player to compare with.';
      }
      const alike = this.compareWho === (this.player ? 'same' : 'everyone');
      return alike && !this.friend && !Object.keys(this.compare.filters).length ? 'Pick what sets the other games apart, such as a season or timeframe.' : null;
    },
    // Of the recipe as a whole
    problem() {
      const { lowest } = this.floor;
      if (!Number.isInteger(Number(this.minGames)) || Number(this.minGames) < lowest) {
        return this.$t('Minimum games starts at :count.', { count: lowest });
      }
      if (shownColumns(this.options, this.cleaned).length > this.options.max_columns) {
        return this.$t('Work out up to :count things, games included.', { count: this.options.max_columns });
      }
      return null;
    },
    cleaned() {
      return cleanSteps(this.steps);
    },
    draft() {
      return this.pack(this.name.trim(), this.cleaned, Number(this.minGames), this.shownAs, this, this.compare);
    },
    changed() {
      const { name, steps, min_games: minGames, show, compare } = this.recipe;
      return JSON.stringify(this.draft) !== JSON.stringify(this.pack(name, cleanSteps(steps), minGames ?? this.floor.default, show, this.recipe, cleanCompare(this.options, compare, recipeGroups(this.recipe))));
    },
  },
  async created() {
    const error = await this.dashboardCanvas.loadRecipes();
    if (error) {
      this.savedNote = { text: error, error: true };
    }
  },
  beforeUnmount() {
    this.cancelDrag();
  },
  methods: {
    // What's being changed, from a recipe; uid: the first step's number, new ones each time so its pickers start over
    fields(recipe, uid) {
      const steps = JSON.parse(JSON.stringify(recipe.steps));
      // Always there to pick a grouping from
      if (steps[0]?.do !== 'group') {
        steps.unshift({ do: 'group', by: [] });
      }
      return {
        name: recipe.name || '',
        comment: recipe.comment || '',
        minGames: recipe.min_games ?? this.floor.default,
        show: recipe.show,
        value: recipe.value || null,
        across: recipe.across || null,
        // The board's own charts have these; kept as they are
        values: recipe.values || null,
        highlight: recipe.highlight ?? null,
        design: recipe.design || null,
        // A saved one from Make Your Own Builds has its sliders
        score: recipe.score || null,
        compareWho: recipe.compare?.filters?.previous_patch ? 'previous' : recipe.compare?.who || 'none',
        comparePlayer: recipe.compare?.player || null,
        compareFilters: { ...recipe.compare?.filters },
        steps: steps.map((step, index) => ({ ...(step.do === 'keep' ? KEEP : {}), ...step, uid: uid + index })),
        nextUid: uid + steps.length,
        // Never one a removed step had: a sort by that one would take the new one
        nextMath: Math.max(0, ...steps.filter(step => step.do === 'math').map(step => Number(step.key.slice(5)))) + 1,
        nextOnly: Math.max(0, ...steps.filter(step => step.do === 'only').map(step => Number(step.key.slice(5)))) + 1,
      };
    },
    useSaved(id) {
      const item = this.saved.find(other => other.id === id);
      if (!item || id === this.usedId) {
        return;
      }
      Object.assign(this, this.fields({ ...item.recipe, name: item.name }, this.nextUid), { usedId: id, loads: this.loads + 1, removing: false, savedNote: null });
    },
    async save() {
      if (this.saving) {
        return;
      }
      const replaces = this.sameName?.id;
      this.saving = true;
      const name = this.name.trim();
      const error = await this.dashboardCanvas.saveRecipe({ id: replaces, name, recipe: this.draft, forPlayer: this.forPlayer });
      this.saving = false;
      this.removing = false;
      this.savedNote = { text: error || this.$t('Saved'), error: !!error };
      if (!error) {
        this.usedId = this.sameName?.id ?? null;
      }
    },
    async removeSaved() {
      if (!this.removing) {
        this.removing = true;
        return;
      }
      this.saving = true;
      const error = await this.dashboardCanvas.deleteRecipe(this.usedId);
      this.saving = false;
      this.removing = false;
      this.savedNote = { text: error || this.$t('Deleted'), error: !!error };
      if (!error) {
        this.usedId = null;
      }
    },
    // Charts keep which columns they draw, a design its pieces
    pack(name, steps, minGames, picked, picks, compare) {
      const columns = shownColumns(this.options, steps, compare);
      const show = recipeShownAs(this.options, recipeGroups({ steps }), columns, picked);
      const { value, across } = chartColumns(picks, columns);
      const chart = ['bars', 'lines', 'heatmap', 'scatter'].includes(show) ? { value, ...(show === 'scatter' ? { across } : {}), ...chartExtras(picks, value, columns, show) } : {};
      const design = show === 'design' ? { design: cleanDesign(this.options, picks.design, recipeGroups({ steps }), columns) } : {};
      const comment = (picks.comment || '').trim();
      return { ...(name ? { name } : {}), ...(comment ? { comment } : {}), steps, min_games: minGames, show, ...chart, ...design, ...(compare ? { compare } : {}), ...(picks.score && show === 'builds' ? { score: picks.score } : {}) };
    },
    // A build level by level brings the step it needs, and what that goes by
    groupBy(step, by) {
      const had = isByLevel(this.options, step.by);
      step.by = by;
      const has = isByLevel(this.options, by);
      if (has && !had) {
        this.steps.splice(1, 0,
          { do: 'work_out', columns: ['win_rate', 'win_rate_low'], uid: this.nextUid++ },
          { do: 'each_level', by: 'win_rate_low', direction: 'desc', uid: this.nextUid++ });
      } else if (had && !has) {
        this.steps = this.steps.filter(item => item.do !== 'each_level');
      }
    },
    named(keys) {
      return keys.map(key => ({ code: key, name: columnTitle(this.$t, this.options, key, this.compare) }));
    },
    // The stats' averages, medians, top games and best ones apart, so the list stays short
    columnHeadings(key) {
      const { of, heading, stat } = this.options.columns[key];
      const name = of || heading || (stat ? 'Average' : 'Win Rate and Games');
      return [{ key: name, name: this.$t(name) }];
    },
    // The conditions an Only in doesn't have yet
    onlyKinds(step) {
      return Object.keys(this.options.only).filter(of => !step.when[of]).map(of => ({ code: of, name: this.options.only[of].title }));
    },
    // Whether the games compared with can differ in this
    compares(key) {
      return !(this.compareWho === 'previous' && key === 'timeframe') && compareKeysFor(this.options, { who: this.comparedWho }, this.steps[0].by).includes(key);
    },
    compareWith(who) {
      this.compareWho = who;
      this.compareFilters = who === 'previous' ? { previous_patch: true } : {};
    },
    pickPlayer({ value }) {
      const [player] = value;
      this.comparePlayer = player ? { battletag: player.battletagShort, blizz_id: Number(player.blizz_id), region: Number(player.region) } : null;
    },
    setDate({ field, value }) {
      this.compareFilters[field === 'From Date' ? 'start_date' : 'end_date'] = value;
    },
    problemValues({ values }) {
      return values?.name ? { ...values, name: this.$t(values.name) } : values || {};
    },
    add(kind) {
      const steps = {
        work_out: { do: 'work_out', columns: [] },
        math: { do: 'math', key: `math_${this.nextMath}`, name: '', format: 'number', parts: [] },
        only: { do: 'only', key: `only_${this.nextOnly}`, name: '', when: {}, columns: ['games', 'win_rate'], min_games: this.minGames },
        sort: { do: 'sort', by: 'games', direction: 'desc' },
        keep: { do: 'keep', ...KEEP, by: [] },
      };
      this.steps.push({ ...steps[kind], uid: this.nextUid++ });
      if (kind === 'math') {
        this.nextMath += 1;
      }
      if (kind === 'only') {
        this.nextOnly += 1;
      }
    },
    // What a sort is for: which rows the next Keep takes, the final order, or both
    sortNote(index) {
      const after = (from, fits) => this.steps.findIndex((step, at) => at > from && fits(step));
      const nextSort = after(index, step => step.do === 'sort');
      const last = this.steps.map(step => step.do).lastIndexOf('sort') + 1;
      const keep = after(index, step => step.do === 'keep' && ['top', 'one_per'].includes(step.how));
      if (keep === -1 || (nextSort !== -1 && nextSort < keep)) {
        return nextSort === -1
          ? this.$t('Sets the final order.')
          : this.$t('Only settles ties: step :next sorts again before anything is kept.', { next: nextSort + 1 });
      }
      return nextSort === -1
        ? this.$t('Decides which rows step :keep keeps, and sets the final order.', { keep: keep + 1 })
        : this.$t('Decides which rows step :keep keeps. Step :last sets the final order.', { keep: keep + 1, last });
    },
    startDrag(index, event) {
      if (event.button !== 0 || this.steps[index].do === 'group' || this.steps.length < 3) {
        return;
      }
      event.preventDefault();
      this.drag = { from: index, to: index };
      window.addEventListener('pointermove', this.onDrag);
      window.addEventListener('pointerup', this.endDrag);
      window.addEventListener('pointercancel', this.cancelDrag);
      window.addEventListener('keydown', this.onDragKey, true);
    },
    // It lands after every other step whose middle is above the pointer. Moved only on release, so no step is judged on the way
    onDrag(event) {
      const above = this.$refs.stepRows.filter(row => {
        const { top, height } = row.getBoundingClientRect();
        return Number(row.dataset.step) !== this.drag.from && top + height / 2 < event.clientY;
      });
      this.drag.to = Math.max(this.steps[0].do === 'group' ? 1 : 0, above.length);
    },
    endDrag() {
      const { from, to } = this.drag;
      this.cancelDrag();
      if (to !== from) {
        this.move(from, to - from);
      }
    },
    cancelDrag() {
      this.drag = null;
      window.removeEventListener('pointermove', this.onDrag);
      window.removeEventListener('pointerup', this.endDrag);
      window.removeEventListener('pointercancel', this.cancelDrag);
      window.removeEventListener('keydown', this.onDragKey, true);
    },
    onDragKey(event) {
      if (event.key === 'Escape') {
        event.stopPropagation();
        this.cancelDrag();
      }
    },
    move(index, by) {
      const [step] = this.steps.splice(index, 1);
      this.steps.splice(index + by, 0, step);
    },
    close() {
      if (this.changed) {
        this.closing = true;
      } else {
        this.$emit('close');
      }
    },
    // Left open if the update fails, to show why
    updateAndClose() {
      if (!this.updating) {
        this.closing = false;
        this.$emit('update', this.draft, true);
      }
    },
    update() {
      if (!this.updating && this.runs) {
        this.$emit('update', this.draft);
      }
    },
  },
};
</script>
