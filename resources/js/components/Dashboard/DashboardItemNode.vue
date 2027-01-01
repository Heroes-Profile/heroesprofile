<template>
  <!-- A sticky note, text, shape, pin, background or group (an area whose cards are linked: DashboardPage's groupOf). In Customize: double-click to type, a toolbar above it when picked, corners to size it -->
  <div :class="['relative', kind === 'spacer' && !canvas.editing ? 'dashboard-spacer-off invisible' : (canvas.pushOf(card) ? 'dashboard-pushed' : '')]" :style="[boxStyle, { marginTop: canvas.pushOf(card) + 'px' }]" @dblclick="startTyping">
    <!-- A dot on each side to draw an arrow from, shown on hover in Customize; arrows also end on them -->
    <template v-if="kind !== 'background'">
      <Handle v-for="side in sides" :id="side" :key="side" type="source" :position="side" class="dashboard-handle"></Handle>
    </template>
    <!-- Screen-sized whatever the zoom, as on cards; w-max so it keeps its own width over a narrow item -->
    <div
      v-if="toolbarShown"
      class="nodrag nopan nowheel cursor-default absolute z-20 bottom-full left-0 pb-3 origin-bottom-left w-max"
      :style="{ transform: `scale(${1 / canvas.zoom})` }"
    >
      <div ref="tools" class="flex flex-col gap-2 items-start">
        <div v-if="coloursOpen" class="grid grid-cols-7 gap-2 dashboard-settings p-3">
          <button
            v-for="(hex, key) in colours"
            :key="key"
            type="button"
            :class="['w-7 h-7 rounded-full border-2', content.color === key ? 'border-white' : 'border-transparent']"
            :style="{ background: hex }"
            :title="key"
            :aria-label="key"
            @click="set({ color: key })"
          ></button>
        </div>
        <!-- Goes in where typing last stopped, as {its name} -->
        <div v-if="valuesOpen" class="w-80 flex flex-col gap-2 dashboard-settings p-3">
          <p v-if="asks.length >= 20" class="text-sm text-subtext">{{ $t('A note holds up to :count values.', { count: 20 }) }}</p>
          <single-select-filter v-else :key="'value' + (content.values || []).length + content.text" text="Value" :hidelabel="true" :compact="true" placeholder="Pick a live value" :values="valueOptions" @input-changed="$event.value && addValue($event.value)"></single-select-filter>
          <p class="text-sm text-subtext">{{ $t('A recipe card on this board gives its first row: add one for more to pick from.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-1 dashboard-settings px-2 py-1.5 whitespace-nowrap max-w-[24rem]">
          <tab-button v-if="kind === 'background'" class="shrink-0" :tabs="lookTabs" :overridedefaultside="content.look" small dark @tab-click="set({ look: $event })"></tab-button>
          <span v-else-if="kind === 'spacer'" class="px-2 text-sm text-subtext">{{ $t('Drag its bottom edge to change the gap') }}</span>
          <template v-else>
          <button type="button" class="p-2" :title="$t('Colour')" :aria-label="$t('Colour')" @click="coloursOpen = !coloursOpen">
            <span class="block w-5 h-5 rounded-full border border-white/50" :style="{ background: colour }"></span>
          </button>
          <tab-button v-if="kind === 'shape'" class="shrink-0" :tabs="shapeTabs" :overridedefaultside="content.shape" small dark @tab-click="set({ shape: $event })"></tab-button>
          <tab-button class="shrink-0" :tabs="sizeTabs" :overridedefaultside="content.size" small dark @tab-click="set({ size: $event })"></tab-button>
          <button type="button" :class="['p-2 hover:text-white', content.bold ? 'text-white' : 'text-subtext']" :title="$t('Bold')" :aria-label="$t('Bold')" @click="set({ bold: !content.bold })">
            <i class="fa-solid fa-bold"></i>
          </button>
          <button type="button" :class="['p-2 hover:text-white', content.italic ? 'text-white' : 'text-subtext']" :title="$t('Italic')" :aria-label="$t('Italic')" @click="set({ italic: !content.italic })">
            <i class="fa-solid fa-italic"></i>
          </button>
          <span v-if="kind !== 'pin'" class="flex items-center gap-1">
            <button
              v-for="align in aligns"
              :key="align.key"
              type="button"
              :class="['p-2 hover:text-white', content.align === align.key ? 'text-white' : 'text-subtext']"
              :title="$t(align.text)"
              :aria-label="$t(align.text)"
              @click="set({ align: align.key })"
            >
              <i :class="['fa-solid', align.icon]"></i>
            </button>
          </span>
          <button v-if="kind === 'group'" type="button" :class="['px-2 py-1 text-sm font-semibold hover:text-white', content.fill === false ? 'text-subtext' : 'text-white']" :title="$t('Colour the area inside')" @click="set({ fill: content.fill === false })">{{ $t('Fill') }}</button>
          <button v-if="kind !== 'group'" type="button" :class="['px-2 py-1 text-sm font-semibold hover:text-white', valuesOpen ? 'text-white' : 'text-subtext']" :title="$t('Add a live value')" @click="valuesOpen = !valuesOpen">+ {{ $t('Value') }}</button>
          </template>
          <button type="button" class="ml-auto text-subtext hover:text-white p-2" :title="$t('Remove')" :aria-label="$t('Remove')" :disabled="canvas.saving" @click="canvas.removeCard(card)">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- Pin: the marker, its label beside it -->
    <div v-if="kind === 'pin'" class="flex items-center gap-2 whitespace-nowrap">
      <i class="fa-solid fa-location-dot text-4xl" :style="{ color: colour }"></i>
      <span v-if="typing || content.text || canvas.editing" class="bg-surface-1 rounded-control px-3 py-1 shadow-lg" :style="textStyle">
        <input
          v-if="typing"
          ref="field"
          v-model="draft"
          class="nodrag nopan bg-transparent outline-none w-48"
          :style="textStyle"
          @blur="stopTyping"
          @keydown.enter="stopTyping"
          @keydown.esc="stopTyping"
        >
        <span v-else-if="content.text" :class="canvas.editing ? 'pointer-events-none' : ''"><template v-for="(part, index) in textParts" :key="index"><a v-if="part.link" :href="part.text" class="link" target="_blank" rel="noopener noreferrer nofollow" @pointerdown.stop>{{ part.shown }}</a><template v-else>{{ part.text }}</template></template></span>
        <span v-else class="opacity-60">{{ $t('Double-click to type') }}</span>
      </span>
    </div>

    <!-- Background: the page's glow, a panel, or the strip under a page (its bottom corners fit the page's). The page's edge is an outline, so a strip doesn't cover it -->
    <div v-else-if="kind === 'background'" :class="['absolute inset-0', { 'over-group': canvas.overGroup(card) }, { page: 'bg-page page-background rounded-panel outline outline-2 outline-teal', panel: 'bg-surface rounded-panel', strip: 'bg-surface-2 rounded-b-panel' }[content.look]]"></div>

    <!-- Spacer: only in Customize -->
    <div v-else-if="kind === 'spacer'" class="absolute inset-0 rounded-control border-2 border-dashed border-white/40 bg-white/10 flex items-center justify-center gap-2 text-sm text-subtext whitespace-nowrap overflow-hidden"><span class="font-semibold">{{ $t('Spacer') }}</span><span class="tabular-nums">{{ card.height }}</span></div>

    <!-- Note, text or shape: the fill, then the text over it -->
    <template v-else>
      <svg v-if="kind === 'shape'" class="absolute inset-0 w-full h-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
        <ellipse v-if="content.shape === 'circle'" cx="50" cy="50" rx="50" ry="50" :fill="colour"></ellipse>
        <polygon v-else-if="content.shape === 'diamond'" points="50,0 100,50 50,100 0,50" :fill="colour"></polygon>
        <rect v-else x="0" y="0" width="100" height="100" rx="4" ry="4" :fill="colour"></rect>
      </svg>
      <div
        v-if="kind === 'group'"
        :class="['absolute inset-0 rounded-panel border-2 transition-colors', canvas.dropGroup === card.key ? 'border-solid' : 'border-dashed']"
        :style="{ borderColor: colour, background: canvas.dropGroup === card.key ? colour + '55' : (content.fill === false ? null : colour + '22') }"
      ></div>
      <div
        :class="[
          'relative w-full h-full overflow-hidden flex',
          kind === 'note' ? 'rounded-sm shadow-lg p-4' : kind === 'shape' ? (content.shape === 'diamond' ? 'px-[22%] py-[18%]' : 'p-4') : kind === 'group' ? 'px-5 py-4' : 'p-1',
          kind === 'shape' ? 'items-center' : 'items-start',
        ]"
        :style="kind === 'note' ? { background: colour } : null"
      >
        <textarea
          v-if="typing"
          ref="field"
          v-model="draft"
          class="nodrag nopan nowheel w-full h-full bg-transparent resize-none outline-none"
          :style="textStyle"
          @blur="stopTyping"
          @keydown.esc="stopTyping"
        ></textarea>
        <p v-else-if="content.text" :class="['w-full whitespace-pre-wrap break-words', canvas.editing ? 'pointer-events-none' : '']" :style="textStyle"><template v-for="(part, index) in textParts" :key="index"><a v-if="part.link" :href="part.text" class="underline" target="_blank" rel="noopener noreferrer nofollow" @pointerdown.stop>{{ part.shown }}</a><template v-else>{{ part.text }}</template></template></p>
        <p v-else-if="canvas.editing" class="w-full opacity-50" :style="textStyle">{{ $t('Double-click to type') }}</p>
      </div>
    </template>

    <!-- Size: a group or background's edges, each on its own; as wide to grab whatever the zoom, under the arrow dots and corners -->
    <template v-if="canvas.editing && ['group', 'background', 'spacer'].includes(kind)">
      <span
        v-for="edge in edges"
        :key="edge.key"
        :class="['nodrag nopan absolute touch-none rounded-full hover:bg-teal/60', edge.class]"
        :style="{ [edge.size]: 10 / canvas.zoom + 'px' }"
        @pointerdown.stop.prevent="canvas.startResize(card, $event, edge.key)"
      ></span>
    </template>
    <!-- Size: a corner, dragged -->
    <template v-if="canvas.editing && selected && kind !== 'pin'">
      <span
        v-for="corner in corners"
        :key="corner.key"
        :class="['nodrag nopan absolute w-3 h-3 bg-white border-2 border-teal rounded-sm touch-none', corner.class]"
        @pointerdown.stop.prevent="canvas.startResize(card, $event, corner.key)"
      ></span>
    </template>
  </div>
</template>

<script>
// Web addresses in the text, shown as links
const LINK = /(https?:\/\/[^\s]+)/g;

import { Handle } from '@vue-flow/core';
import { formatGameDate } from '../../utils/formatGameDate';
import { columnFormat, columnTitle, formatRecipeValue, recipeKeyText, recipeParams, rowValues, runRecipe, withMath } from '../../utils/recipes';

const escaped = text => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

export default {
  name: 'DashboardItemNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas', 'dashboardFetch', 'dashboardPost', 'dashboardPageDefaults', 'dashboardFilters'],
  props: {
    // Vue Flow's node data: { card }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
  },
  data() {
    return {
      typing: false,
      draft: '',
      coloursOpen: false,
      valuesOpen: false,
      // Where in the text typing stopped
      caret: null,
      // Its live values load the first time it comes near the view, as cards do
      inView: false,
      // A value's question, as text => what it shows; none while it loads
      answers: {},
      sizeTabs: [
        { key: 'sm', text: 'S' },
        { key: 'md', text: 'M' },
        { key: 'lg', text: 'L' },
        { key: 'xl', text: 'XL' },
      ],
      shapeTabs: [
        { key: 'rect', text: 'Rectangle' },
        { key: 'circle', text: 'Circle' },
        { key: 'diamond', text: 'Diamond' },
      ],
      aligns: [
        { key: 'left', text: 'Align left', icon: 'fa-align-left' },
        { key: 'center', text: 'Align centre', icon: 'fa-align-center' },
        { key: 'right', text: 'Align right', icon: 'fa-align-right' },
      ],
      edges: [
        { key: 'l', size: 'width', class: 'inset-y-0 left-0 -translate-x-1/2 cursor-ew-resize' },
        { key: 'r', size: 'width', class: 'inset-y-0 right-0 translate-x-1/2 cursor-ew-resize' },
        { key: 't', size: 'height', class: 'inset-x-0 top-0 -translate-y-1/2 cursor-ns-resize' },
        { key: 'b', size: 'height', class: 'inset-x-0 bottom-0 translate-y-1/2 cursor-ns-resize' },
      ],
      corners: [
        { key: 'tl', class: '-left-1.5 -top-1.5 cursor-nwse-resize' },
        { key: 'tr', class: '-right-1.5 -top-1.5 cursor-nesw-resize' },
        { key: 'bl', class: '-left-1.5 -bottom-1.5 cursor-nesw-resize' },
        { key: 'br', class: '-right-1.5 -bottom-1.5 cursor-nwse-resize' },
      ],
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    card() {
      return this.data.card;
    },
    sides() {
      return this.kind === 'spacer' ? ['top', 'bottom'] : ['top', 'right', 'bottom', 'left'];
    },
    kind() {
      return this.card.card_type;
    },
    content() {
      return { ...this.canvas.cardTypes.items[this.kind]?.content, ...this.card.content };
    },
    lookTabs() {
      return Object.entries(this.canvas.cardTypes.backgrounds).map(([key, text]) => ({ key, text }));
    },
    colours() {
      return this.canvas.cardTypes.colors;
    },
    colour() {
      return this.colours[this.content.color] || '#ffffff';
    },
    // Dark text on a light fill, white on a dark one; text and pins use their colour for the text itself
    textColour() {
      if (this.kind === 'text') {
        return this.colour;
      }
      if (this.kind === 'pin' || this.kind === 'group') {
        return '#ffffff';
      }
      const hex = this.colour.replace('#', '');
      const [r, g, b] = [0, 2, 4].map(start => parseInt(hex.slice(start, start + 2), 16) / 255);
      return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.55 ? '#0F121D' : '#ffffff';
    },
    textStyle() {
      return {
        color: this.textColour,
        fontSize: (this.canvas.cardTypes.text_sizes[this.content.size] || 18) + 'px',
        fontWeight: this.content.bold ? 700 : 400,
        fontStyle: this.content.italic ? 'italic' : 'normal',
        textAlign: this.content.align,
        lineHeight: 1.3,
      };
    },
    boxStyle() {
      return this.kind === 'pin' ? null : { width: this.card.width + 'px', height: (['group', 'background'].includes(this.kind) ? this.canvas.areaHeight(this.card) : this.card.height) + 'px' };
    },
    textParts() {
      return (this.content.text || '').split(LINK).map((text, index) => (index % 2 === 1 ? { text, shown: text.replace(/^https?:\/\/(www\.)?/, ''), link: true } : { text: this.withValues(text), link: false })).filter(part => part.text);
    },
    // Its values that are in the text, each with what to ask for
    asks() {
      return this.valuesIn(this.content.text || '').map(value => ({ value, ask: this.askOf(value) }));
    },
    asksText() {
      return JSON.stringify(this.asks.map(({ ask }) => ask));
    },
    // The site's, then each recipe card's
    valueOptions() {
      const option = (value, name) => ({ code: JSON.stringify(value), name, label: name });
      return [
        ...Object.entries(this.canvas.cardTypes.note_values).map(([site, name]) => option({ site }, this.$t(name))),
        ...this.canvas.recipeCards.flatMap(card => {
          const options = this.recipeOptions(card);
          const { recipe } = card.filters;
          return rowValues(options, recipe).map(column => option({ card: card.key, column }, `${this.canvas.cardTitle(card)}: ${columnTitle(this.$t, options, column, recipe.compare)}`));
        }),
      ];
    },
    reads() {
      return this.canvas.placed && this.canvas.readable(this.card);
    },
    panelOpen() {
      return this.coloursOpen || this.valuesOpen;
    },
    toolbarShown() {
      return this.canvas.editing && this.selected && this.canvas.selectedCount === 1 && !this.typing;
    },
  },
  watch: {
    inView: 'loadValues',
    reads: 'loadValues',
    // The colours or values, opened above the toolbar
    panelOpen(open) {
      if (open) {
        this.$nextTick(() => this.canvas.showForm(this.$refs.tools));
      }
    },
    toolbarShown(shown) {
      if (!shown) {
        this.coloursOpen = false;
        this.valuesOpen = false;
      }
    },
    asksText() {
      this.watchView();
      this.loadValues();
    },
    'canvas.editing'(editing) {
      if (!editing && this.typing) {
        this.stopTyping();
      }
    },
  },
  mounted() {
    this.watchView();
  },
  beforeUnmount() {
    this.viewObserver?.disconnect();
  },
  methods: {
    watchView() {
      if (this.viewObserver || !this.asks.length) {
        return;
      }
      this.viewObserver = new IntersectionObserver(entries => {
        this.inView = entries[entries.length - 1].isIntersecting;
      }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
      this.viewObserver.observe(this.$el);
    },
    valuesIn(text) {
      return (this.content.values || []).filter(value => text.includes(`{${value.name}}`));
    },
    // {name} as its value, … until it's loaded
    withValues(text) {
      const values = this.valuesIn(text);
      if (!values.length) {
        return text;
      }
      return text.replace(new RegExp(`\\{(${values.map(value => escaped(value.name)).join('|')})\\}`, 'g'), (whole, name) => {
        const { ask } = this.asks.find(({ value }) => value.name === name);
        return ask ? this.answers[JSON.stringify(ask)] ?? '…' : '-';
      });
    },
    recipeOptions(card) {
      return withMath(this.canvas.cardTypes.recipes, card.filters.recipe.steps);
    },
    // What gives the value; null when nothing can: its card is gone, no longer has it, or waits for a pick
    askOf({ site, card: key, column }) {
      if (site) {
        return { site };
      }
      const card = this.canvas.recipeCards.find(other => other.key === key);
      if (!card || !rowValues(this.recipeOptions(card), card.filters.recipe).includes(column)) {
        return null;
      }
      const ofPlayer = this.canvas.cardTypes.cards[card.card_type].filters.includes('player');
      const filters = this.canvas.flowFilters(card);
      const empty = name => !filters[name] || (Array.isArray(filters[name]) && !filters[name].length);
      if ((ofPlayer && empty('player')) || (filters.arrow || []).some(empty) || filters.nothing) {
        return null;
      }
      return { key, column, params: recipeParams(this.recipeOptions(card), card.filters.recipe, filters, ofPlayer, this.dashboardPageDefaults) };
    },
    loadValues() {
      if (!this.inView) {
        return;
      }
      // The site's values are one small request; a recipe's wait until the note can be read
      this.asks.filter(({ ask }) => ask && (ask.site || this.reads) && !(JSON.stringify(ask) in this.answers)).forEach(async ({ value, ask }) => {
        let shown = '-';
        try {
          shown = ask.site ? await this.siteValue(ask.site) : await this.recipeValue(value, ask);
        } catch {
          // Refused or failed: the recipe's own card says why
        }
        this.answers = { ...this.answers, [JSON.stringify(ask)]: String(shown) };
      });
    },
    async siteValue(site) {
      const data = await this.dashboardPost('/api/v1/main/footer/data', {});
      return { replays: () => Number(data.maxReplayID).toLocaleString('en-US'), patch: () => data.latestPatch, last_game: () => formatGameDate(data.latestGameDate) }[site]();
    },
    // The first row's
    async recipeValue({ card: key, column }, { params }) {
      const card = this.canvas.recipeCards.find(other => other.key === key);
      const options = this.recipeOptions(card);
      const [row] = (await runRecipe(this.dashboardFetch, this.canvas, key, params)).rows;
      if (!row) {
        return '-';
      }
      return column in row.values ? formatRecipeValue(row.values[column], columnFormat(options, column), column) : recipeKeyText(this, column, row.keys[column]);
    },
    addValue(code) {
      const picked = JSON.parse(code);
      const values = this.valuesIn(this.content.text || '');
      const known = values.find(({ name, ...value }) => JSON.stringify(value) === JSON.stringify(picked));
      const label = this.valueOptions.find(option => option.code === code).name;
      // Named by its column alone, with a number when the note has another of that name
      const base = (picked.site ? label : columnTitle(this.$t, this.recipeOptions(this.canvas.recipeCards.find(card => card.key === picked.card)), picked.column, null)).replace(/[{}]/g, '').slice(0, 90);
      let name = known?.name || base;
      for (let number = 2; !known && values.some(value => value.name === name); number++) {
        name = `${base} ${number}`;
      }
      const text = this.content.text || '';
      const at = Math.min(this.caret ?? text.length, text.length);
      const added = `${at && !/\s/.test(text[at - 1]) ? ' ' : ''}{${name}}`;
      this.caret = at + added.length;
      this.set({ text: text.slice(0, at) + added + text.slice(at), values: known ? values : [...values, { name, ...picked }] });
    },
    set(patch) {
      this.canvas.setContent(this.card, patch);
    },
    startTyping() {
      if (!this.canvas.editing || this.typing || ['background', 'spacer'].includes(this.kind)) {
        return;
      }
      this.draft = this.content.text || '';
      this.typing = true;
      this.$nextTick(() => this.$refs.field?.focus());
    },
    stopTyping() {
      if (!this.typing) {
        return;
      }
      this.caret = this.$refs.field?.selectionEnd ?? null;
      this.typing = false;
      if (this.draft !== (this.content.text || '')) {
        this.set({ text: this.draft.slice(0, 5000) });
      }
    },
  },
};
</script>
