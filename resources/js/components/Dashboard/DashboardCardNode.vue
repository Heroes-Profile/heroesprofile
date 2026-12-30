<template>
  <!-- One card on the canvas. In Customize a selected card gets a toolbar floating above it and a right edge to drag for width -->
  <div class="relative" :style="{ width: card.width + 'px' }">
    <!-- A dot on each side to draw an arrow from, shown on hover in Customize; arrows also end on them -->
    <Handle v-for="side in sides" :id="side" :key="side" type="source" :position="side" :class="['dashboard-handle', sendsBuilds && side === 'right' ? 'dashboard-title-handle' : '']"></Handle>
    <!-- A builds list: one beside each build too, whose arrow passes that build -->
    <Handle
      v-for="dot in buildDots"
      :id="dot.id"
      :key="dot.id"
      type="source"
      position="right"
      :title="$t('Drag an arrow from this build')"
      :class="['dashboard-handle dashboard-build-handle', dot.top === null ? 'dashboard-idle-handle' : '']"
      :style="dot.top === null ? {} : { top: dot.top + 'px' }"
    ></Handle>
    <!-- Screen-sized whatever the zoom: scaled back by 1 / zoom from its bottom left corner -->
    <div
      v-if="toolbarShown"
      class="nodrag nopan cursor-default absolute bottom-full left-0 pb-3 origin-bottom-left w-max"
      :style="{ transform: `scale(${1 / canvas.zoom})` }"
    >
      <div class="flex flex-col gap-2 items-start">
        <div v-if="lookOpen" class="w-[30rem] flex flex-col gap-3 dashboard-settings p-3">
          <div class="grid grid-cols-2 gap-3">
            <level-slider label="Opacity" unit="%" :min="20" :max="100" :model-value="card.opacity" @update:model-value="canvas.setLook(card, 'opacity', $event)"></level-slider>
            <level-slider label="Size" unit="%" :min="50" :max="100" :model-value="card.scale" @update:model-value="canvas.setLook(card, 'scale', $event)"></level-slider>
          </div>
          <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2">
              <span class="text-subtext">{{ $t('Loading') }}</span>
              <tab-button class="shrink-0" :tabs="loadTabs" :overridedefaultside="loadMode" small dark @tab-click="canvas.setLook(card, 'load_mode', $event)"></tab-button>
            </div>
            <span class="text-xs text-subtext">{{ $t(loadHints[loadMode]) }}</span>
          </div>
          <!-- The Talent Picker's rows or columns -->
          <div v-if="type && type.layouts" class="flex items-center justify-between gap-2">
            <span class="text-subtext">{{ $t('Layout') }}</span>
            <tab-button class="shrink-0" :tabs="layoutTabs" :overridedefaultside="card.filters.layout || 'vertical'" small dark @tab-click="canvas.setFilter(card.key, 'layout', $event === 'vertical' ? null : $event)"></tab-button>
          </div>
          <!-- What it's filtered to, under its title -->
          <div v-if="hasOptions" class="flex items-center justify-between gap-2">
            <span class="text-subtext">{{ $t('Chosen options') }}</span>
            <tab-button class="shrink-0" :tabs="optionTabs" :overridedefaultside="card.filters.show_options ? 'show' : 'hide'" small dark @tab-click="showOptions($event === 'show')"></tab-button>
          </div>
        </div>
        <div class="flex items-center gap-1 dashboard-settings px-2 py-1 whitespace-nowrap">
          <span class="font-semibold px-2 max-w-[16rem] truncate">{{ canvas.cardTitle(card) }}</span>
          <button v-if="type" type="button" class="text-subtext hover:text-white p-2" :title="$t('Card settings')" :aria-label="$t('Card settings')" :disabled="canvas.saving" @click="canvas.openSettings(card.card_type, card)">
            <i class="fa-solid fa-sliders"></i>
          </button>
          <button type="button" :class="['p-2 hover:text-white', lookOpen ? 'text-white' : 'text-subtext']" :title="$t('Look and loading')" :aria-label="$t('Look and loading')" @click="lookOpen = !lookOpen">
            <i class="fa-solid fa-circle-half-stroke"></i>
          </button>
          <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Remove card')" :aria-label="$t('Remove card')" :disabled="canvas.saving" @click="canvas.removeCard(card)">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- zoom, not a transform: the card's measured height shrinks with it. In Customize the card is only something to move:
         no hover popups, no links -->
    <div ref="content" :class="['min-w-0', canvas.editing ? 'pointer-events-none' : '']" :style="{ opacity: card.opacity / 100, zoom: card.scale / 100 }">
      <!-- A pick left for an arrow that hasn't come yet -->
      <panel-box v-if="type && waitingFor.length" :title="canvas.cardTitle(card)" :subtitle="type.origin || type.panel">
        <p class="text-subtext py-6 text-center">{{ $t('Waiting for :what from a linked card.', { what: waitingFor.map(what => $t(what)).join(', ') }) }}</p>
      </panel-box>
      <component :is="canvas.cardComponent(card)" v-else-if="type && shown" :card="flowCard" :card-type="type" :options="card.filters.show_options ? optionsText : ''"></component>
      <!-- Not loaded yet: smart waits until it's in view, manual until Load is pressed -->
      <panel-box v-else-if="type" :title="canvas.cardTitle(card)" :subtitle="type.origin || type.panel">
        <div class="flex flex-col items-center gap-3 py-6 text-center">
          <p class="text-subtext">{{ loadMode === 'manual' ? $t('This card loads when you ask it to.') : $t('Loads once it comes into view.') }}</p>
          <custom-button v-if="loadMode === 'manual'" color="teal" text="Load" :ignoreclick="true" @click="loaded = true"></custom-button>
        </div>
      </panel-box>
      <panel-box v-else :title="$t('Card unavailable')">
        <p class="text-subtext">{{ $t('This card type is no longer available. Remove it in Customize.') }}</p>
      </panel-box>
    </div>

    <div
      v-if="canvas.editing && selected"
      :class="['nodrag nopan absolute top-1/2 -translate-y-1/2 w-2 h-16 rounded-full bg-surface-3 hover:bg-teal cursor-ew-resize touch-none', sendsBuilds ? '-right-8' : '-right-4']"
      :title="$t('Drag to resize')"
      :aria-label="$t('Drag to resize')"
      @pointerdown.stop.prevent="canvas.startResize(card, $event)"
    ></div>
  </div>
</template>

<script>
import { Handle } from '@vue-flow/core';

export default {
  name: 'DashboardCardNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas', 'dashboardFilters', 'dashboardPageDefaults'],
  props: {
    // Vue Flow's node data: { card }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
  },
  data() {
    return {
      sides: ['top', 'right', 'bottom', 'left'],
      lookOpen: false,
      // Loaded once, it stays loaded until the page is left
      loaded: false,
      // How far down the card each build's middle is, in canvas px
      buildTops: [],
      loadTabs: [
        { key: 'smart', text: 'Smart' },
        { key: 'auto', text: 'Auto' },
        { key: 'manual', text: 'Manual' },
      ],
      optionTabs: [
        { key: 'hide', text: 'Hide' },
        { key: 'show', text: 'Show' },
      ],
      layoutTabs: [
        { key: 'vertical', text: 'Vertical' },
        { key: 'horizontal', text: 'Horizontal' },
      ],
      loadHints: {
        smart: 'Loads once it comes into view.',
        auto: 'Always loads, wherever it is on the board.',
        manual: 'Waits until you press Load.',
      },
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    card() {
      return this.data.card;
    },
    type() {
      return this.canvas.cardTypes.cards[this.card.card_type];
    },
    sendsBuilds() {
      return this.type?.kind === 'fetch' && (this.type.outputs || []).includes('build');
    },
    // One per build showing, plus any an arrow starts on while the list isn't there or is shorter: those stay out of
    // sight at the card's middle, so the arrow has somewhere to start
    buildDots() {
      if (!this.sendsBuilds) {
        return [];
      }
      const count = Math.max(this.buildTops.length, this.canvas.buildDotsUsed(this.card.key));
      return Array.from({ length: count }, (_, index) => ({ id: `row-${index}`, top: this.buildTops[index] ?? null }));
    },
    // The card with what arrows pass into it (a workflow) in place of its own filters
    // As text, so a new output elsewhere on the board that leaves these filters the same doesn't reload the card
    flowFiltersText() {
      return JSON.stringify(this.canvas.flowFilters(this.card));
    },
    // What the card's component gets: its key and filters, without what's only for this node (picks left for arrows,
    // whether its options show). As text first, so moving or restyling the card doesn't load it again
    flowCardText() {
      const { arrow, show_options: shown, ...filters } = JSON.parse(this.flowFiltersText);
      return JSON.stringify({ key: this.card.key, card_type: this.card.card_type, filters });
    },
    flowCard() {
      return JSON.parse(this.flowCardText);
    },
    // The filters it can show under its title: game type, seasons, dates and its own dropdowns
    hasOptions() {
      return !!this.type && ((this.type.selects || []).length > 0 || ['game_type', 'season', 'start_date'].some(key => (this.type.filters || []).includes(key)));
    },
    // Storm League · 2.57
    optionsText() {
      const { filters } = this.flowCard;
      const lists = this.dashboardFilters;
      const list = value => (Array.isArray(value) ? value : [value]).filter(item => item !== undefined && item !== null && item !== '');
      const names = (options, value) => list(value).map(code => {
        const option = (options || []).find(item => String(item.code) === String(code));
        return option ? option.label || this.$t(option.name) : code;
      }).join(', ');
      const selects = this.type?.selects || [];
      const own = key => !selects.some(select => select.key === key);
      const parts = [];
      if (own('game_type') && list(filters.game_type).length) {
        parts.push(list(filters.game_type).length === lists.game_types_full.length ? this.$t('All game types') : names(lists.game_types_full, filters.game_type));
      }
      if (own('season')) {
        parts.push(names(lists.seasons, filters.season));
      }
      selects.forEach(select => {
        // These cards already name their season and division
        if (['fetch', 'value'].includes(this.type.kind) && ['season', 'division'].includes(select.key)) {
          return;
        }
        // Empty timeframes are the latest one, by its number
        parts.push(select.list === 'timeframes'
          ? list(filters.timeframe?.length ? filters.timeframe : this.dashboardPageDefaults.timeframe).join(', ')
          : names(select.options || lists[select.list], filters[select.key]));
      });
      if (filters.start_date || filters.end_date) {
        parts.push([filters.start_date, filters.end_date].map(date => date || '…').join(' – '));
      }
      return parts.filter(Boolean).join(' · ');
    },
    // Picks left for an arrow that no arrow has filled yet
    waitingFor() {
      const names = { players: 'a player', player: 'a player', heroes: 'heroes', hero: 'a hero', maps: 'maps', game_map: 'a map', roles: 'roles', role: 'a role', timeframe: 'timeframes', game_type: 'a game type' };
      // A Matchups card's rows, besides its own hero
      if ((this.type?.filters || []).includes('hero')) {
        names.heroes = 'heroes to compare';
      }
      const filters = JSON.parse(this.flowFiltersText);
      const empty = value => value === undefined || value === null || value === '' || (Array.isArray(value) && !value.length);
      const missing = (filters.arrow || []).filter(key => empty(filters[key]));
      // A build brings the rest along
      if (this.type?.kind === 'talent_builder' && this.type.piece !== 'pick' && missing.includes('hero')) {
        return ['a build'];
      }
      return [...new Set(missing.map(key => names[key]))];
    },
    loadMode() {
      return this.card.load_mode || 'smart';
    },
    shown() {
      return this.loadMode === 'auto' || this.loaded;
    },
    // Only for a card picked on its own
    toolbarShown() {
      return this.canvas.editing && this.selected && this.canvas.selectedCount === 1;
    },
  },
  mounted() {
    this.watchView();
    if (this.sendsBuilds) {
      // Its height or width changes whenever the builds move
      this.buildObserver = new ResizeObserver(this.measureBuilds);
      this.buildObserver.observe(this.$refs.content);
    }
  },
  beforeUnmount() {
    this.viewObserver?.disconnect();
    this.buildObserver?.disconnect();
  },
  watch: {
    // Vue Flow only looks for a card's dots again when told
    buildDots(dots, before) {
      if (JSON.stringify(dots) !== JSON.stringify(before)) {
        this.$nextTick(() => this.canvas.refreshDots(this.card.key));
      }
    },
    loadMode() {
      this.watchView();
    },
    toolbarShown(shown) {
      if (!shown) {
        this.lookOpen = false;
      }
    },
  },
  methods: {
    measureBuilds() {
      const { top } = this.$el.getBoundingClientRect();
      // The phone cards or the table, whichever shows
      this.buildTops = [...this.$refs.content.querySelectorAll('[data-build-row]')]
        .map(row => row.getBoundingClientRect())
        .filter(row => row.height > 0)
        .slice(0, this.canvas.maxBuildDots)
        .map(row => Math.round((row.top + row.height / 2 - top) / this.canvas.zoom));
    },
    showOptions(shown) {
      const { show_options: was, ...filters } = this.card.filters;
      this.canvas.setLook(this.card, 'filters', shown ? { ...filters, show_options: true } : filters);
    },
    // Smart: loads the first time it comes within 200px of the view
    watchView() {
      this.viewObserver?.disconnect();
      if (this.loadMode !== 'smart' || this.loaded) {
        return;
      }
      this.viewObserver = new IntersectionObserver(entries => {
        if (entries.some(entry => entry.isIntersecting)) {
          this.loaded = true;
          this.viewObserver.disconnect();
        }
      }, { rootMargin: '200px' });
      this.viewObserver.observe(this.$el);
    },
  },
};
</script>
