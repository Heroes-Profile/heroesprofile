<template>
  <!-- One card on the canvas. In Customize a selected card gets a toolbar floating above it and a right edge to drag for width -->
  <div :class="['relative', canvas.pushOf(card) ? 'dashboard-pushed' : '']" :style="{ width: card.width + 'px', marginTop: canvas.pushOf(card) + 'px' }">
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
            <span class="text-xs text-subtext">{{ loadMode === 'auto' && !autoLoads ? autoFull : $t(loadHints[loadMode]) }}</span>
          </div>
          <!-- The Talent Picker's rows or columns -->
          <div v-if="type && type.layouts" class="flex items-center justify-between gap-2">
            <span class="text-subtext">{{ $t('Layout') }}</span>
            <tab-button class="shrink-0" :tabs="layoutTabs" :overridedefaultside="card.filters.layout || 'vertical'" small dark @tab-click="canvas.setFilter(card.key, 'layout', $event === 'vertical' ? null : $event)"></tab-button>
          </div>
          <!-- Drawn as on its page, without the card's own title and panel around it -->
          <div v-if="type && type.frameless" class="flex items-center justify-between gap-2">
            <span class="text-subtext">{{ $t('Frame') }}</span>
            <tab-button class="shrink-0" :tabs="optionTabs" :overridedefaultside="bare ? 'hide' : 'show'" small dark @tab-click="canvas.setFilter(card.key, 'bare', $event === 'hide' ? true : null)"></tab-button>
          </div>
          <!-- What it's filtered to, under its title -->
          <div v-if="hasOptions && !bare" class="flex items-center justify-between gap-2">
            <span class="text-subtext">{{ $t('Chosen options') }}</span>
            <tab-button class="shrink-0" :tabs="optionTabs" :overridedefaultside="card.filters.show_options ? 'show' : 'hide'" small dark @tab-click="showOptions($event === 'show')"></tab-button>
          </div>
        </div>
        <div class="flex items-center gap-1 dashboard-settings px-2 py-1 whitespace-nowrap">
          <span class="font-semibold px-2 max-w-[16rem] truncate">{{ canvas.cardTitle(card) }}</span>
          <button v-if="type" type="button" class="text-subtext hover:text-white p-2" :title="$t('Card settings')" :aria-label="$t('Card settings')" :disabled="canvas.saving" @click="canvas.openSettings(card.card_type, card)">
            <i class="fa-solid fa-sliders"></i>
          </button>
          <button v-if="type && type.kind === 'recipe' && !card.filters.recipe?.score && !waitingFor.length && !nothing.length" type="button" class="link-more p-2" :disabled="canvas.saving" @click="changeSteps">{{ $t('Change steps') }}</button>
          <button type="button" :class="['p-2 hover:text-white', lookOpen ? 'text-white' : 'text-subtext']" :title="$t('Look and loading')" :aria-label="$t('Look and loading')" @click="lookOpen = !lookOpen">
            <i class="fa-solid fa-circle-half-stroke"></i>
          </button>
          <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Remove card')" :aria-label="$t('Remove card')" :disabled="canvas.saving" @click="canvas.removeCard(card)">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- Too small to read, or out of view: its title on an outline of the same size -->
    <div
      v-if="outlined"
      class="flex items-center justify-center overflow-hidden rounded-panel border-surface-3 bg-surface-1 text-center text-white font-semibold leading-tight"
      :style="{ width: size.width + 'px', height: size.height + 'px', opacity: card.opacity / 100, borderWidth: 'calc(1px / var(--dashboard-zoom))', fontSize: `min(calc(14px / var(--dashboard-zoom)), ${titleSize}px)` }"
    >{{ canvas.cardTitle(card) }}</div>
    <!-- zoom, not a transform: the card's measured height shrinks with it. In Customize the card is only something to move:
         no hover popups, no links -->
    <div ref="content" v-show="!outlined" :class="['min-w-0', canvas.editing ? 'pointer-events-none' : '', 'page-piece', bare ? 'flex flex-col' : (look.minHeight ? 'flex flex-col [&>*]:flex-1' : '')]" :style="look">
      <!-- Every row of a linked card that has none -->
      <panel-box v-if="type && nothing.length && !outlined" :title="canvas.cardTitle(card)" :subtitle="type.origin || type.panel">
        <p v-for="kind in nothing" :key="kind" class="text-subtext py-6 text-center">{{ $t(nothingTexts[kind]) }}</p>
      </panel-box>
      <!-- A pick left for an arrow that hasn't come yet -->
      <panel-box v-else-if="type && waitingFor.length && !outlined" :title="canvas.cardTitle(card)" :subtitle="type.origin || type.panel">
        <p class="text-subtext py-6 text-center">{{ $t('Waiting for :what from a linked card.', { what: waitingFor.map(what => $t(what)).join(', ') }) }}</p>
      </panel-box>
      <component :is="canvas.cardComponent(card)" ref="panel" v-else-if="type && kept && !waitingFor.length && !nothing.length" :card="flowCard" :card-type="type" :options="card.filters.show_options || type.kind === 'recipe' ? optionsText : ''"></component>
      <!-- Not loaded yet: smart waits until it's in view, manual until Load is pressed. With no frame, in grey as when it loads -->
      <dashboard-skeleton v-else-if="type && !outlined && bare && (loadMode !== 'manual' || wantsLoad)" class="flex-1 [&>*]:flex-1" :card="flowCard" :card-type="type"></dashboard-skeleton>
      <panel-box v-else-if="type && !outlined" :title="canvas.cardTitle(card)" :subtitle="type.origin || type.panel">
        <dashboard-skeleton v-if="loadMode !== 'manual' || wantsLoad" :card="flowCard" :card-type="type"></dashboard-skeleton>
        <div v-else class="flex flex-col items-center gap-3 py-6 text-center">
          <p class="text-subtext">{{ $t('This card loads when you ask it to.') }}</p>
          <custom-button color="teal" text="Load" :ignoreclick="true" @click="load"></custom-button>
        </div>
      </panel-box>
      <panel-box v-else-if="!type" :title="$t('Card unavailable')">
        <p class="text-subtext">{{ $t('This card type is no longer available. Remove it in Customize.') }}</p>
      </panel-box>
    </div>

    <div
      v-if="canvas.editing && selected"
      :class="['nodrag nopan absolute top-1/2 -translate-y-1/2 w-2 h-16 rounded-full bg-surface-3 hover:bg-teal cursor-ew-resize touch-none before:absolute before:inset-y-0 before:-inset-x-2 before:content-[\'\']', sendsBuilds ? '-right-8' : '-right-4']"
      :title="$t('Drag to resize')"
      :aria-label="$t('Drag to resize')"
      @pointerdown.stop.prevent="canvas.startResize(card, $event)"
    ></div>
    <!-- Without its frame its height can be set too, to line it up with the cards beside it -->
    <span
      v-if="canvas.editing && selected && bare"
      class="nodrag nopan absolute w-3 h-3 bg-white border-2 border-teal rounded-sm touch-none -right-1.5 -bottom-1.5 cursor-nwse-resize"
      @pointerdown.stop.prevent="canvas.startResize(card, $event, 'br')"
    ></span>
  </div>
</template>

<script>
import { Handle } from '@vue-flow/core';
import { recipeOutputs } from '../../utils/recipes';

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
      // It has had its turn to load; taken off the page (kept), it's drawn again from what the page still has
      loaded: false,
      kept: false,
      inView: false,
      // The outline's, from when it was last drawn
      size: this.dashboardCanvas.sizeOf(this.data.card),
      // How far down the card each build's middle is, in canvas px
      buildTops: [],
      optionTabs: [
        { key: 'hide', text: 'Hide' },
        { key: 'show', text: 'Show' },
      ],
      layoutTabs: [
        { key: 'vertical', text: 'Vertical' },
        { key: 'horizontal', text: 'Horizontal' },
      ],
      nothingTexts: { hero: 'The linked card has no heroes to pass.', map: 'The linked card has no maps to pass.', role: 'The linked card has no roles to pass.' },
      loadHints: {
        smart: 'Loads once you can see and read it.',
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
      if (this.type?.kind === 'recipe') {
        const { recipe } = this.card.filters;
        return recipe?.show === 'builds' && recipeOutputs(recipe, this.canvas.cardTypes.recipes).includes('build');
      }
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
    nothing() {
      return JSON.parse(this.flowFiltersText).nothing || [];
    },
    // What the card's component gets: its key and filters, without what's only for this node (picks left for arrows,
    // whether its options show). As text first, so moving or restyling the card doesn't load it again
    flowCardText() {
      const { arrow, show_options: shown, nothing, ...filters } = JSON.parse(this.flowFiltersText);
      return JSON.stringify({ key: this.card.key, card_type: this.card.card_type, filters, linked: arrow || [] });
    },
    flowCard() {
      return JSON.parse(this.flowCardText);
    },
    bare() {
      return !!this.type?.frameless && !!this.card.filters.bare;
    },
    // The same size in any window. Without its frame it's a piece of a page, one height with those beside it, as a stat
    // card on an example board can be
    look() {
      const { opacity, scale, height } = this.card;
      const zoom = (scale / 100) * this.canvas.fit;
      return { opacity: opacity / 100, zoom, minHeight: (this.bare || this.type?.kind === 'stat') && height ? height / zoom + 'px' : null };
    },
    // The filters it can show under its title: game type, seasons, dates and its own dropdowns. A recipe
    // always says them
    hasOptions() {
      return !!this.type && this.type.kind !== 'recipe' && ((this.type.selects || []).length > 0 || ['game_type', 'season', 'start_date'].some(key => (this.type.filters || []).includes(key)));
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
      // What's left open, which a recipe says too
      const open = key => (this.type?.kind === 'recipe' && (this.type.filters || []).includes(key)
        ? this.$t({ game_type: 'All game types', season: 'All seasons', league_tier: 'All ranks', region: 'All regions', hero_level: 'All hero levels' }[key] || '')
        : '');
      if (own('game_type') && list(filters.game_type).length) {
        parts.push(list(filters.game_type).length === lists.game_types_full.length ? this.$t('All game types') : names(lists.game_types_full, filters.game_type));
      } else if (own('game_type')) {
        parts.push(open('game_type'));
      }
      if (own('season')) {
        parts.push(names(lists.seasons, filters.season) || (filters.start_date || filters.end_date ? '' : open('season')));
      }
      selects.forEach(select => {
        // These cards already name their season and division
        if (['fetch', 'value'].includes(this.type.kind) && ['season', 'division'].includes(select.key)) {
          return;
        }
        // Empty timeframes are the latest one, by its number
        parts.push(select.list === 'timeframes'
          ? list(filters.timeframe?.length ? filters.timeframe : this.dashboardPageDefaults.timeframe).join(', ')
          : names(select.options || lists[select.list], filters[select.key]) || open(select.key));
      });
      if (filters.start_date || filters.end_date) {
        parts.push([filters.start_date, filters.end_date].map(date => date || '…').join(' – '));
      }
      return parts.filter(Boolean).join(' · ');
    },
    // Picks left for an arrow that no arrow has filled yet
    waitingFor() {
      const names = { players: 'a player', player: 'a player', friend: 'a friend', heroes: 'heroes', hero: 'a hero', maps: 'maps', game_map: 'a map', roles: 'roles', role: 'a role', timeframe: 'timeframes', game_type: 'a game type' };
      // A Matchups card's rows, besides its own hero
      if ((this.type?.filters || []).includes('hero')) {
        names.heroes = 'heroes to compare';
      }
      const filters = JSON.parse(this.flowFiltersText);
      const empty = value => value === undefined || value === null || value === '' || (Array.isArray(value) && !value.length);
      // A match opened on it needs no player
      if (filters.replay_id) {
        return [];
      }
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
    // Past the board's limit an Auto card loads like Smart
    autoLoads() {
      return this.loadMode === 'auto' && this.canvas.autoKeys.includes(this.card.key);
    },
    autoFull() {
      return this.$t('This board already has :count cards set to Auto.', { count: this.canvas.cardTypes.max_auto });
    },
    loadTabs() {
      const full = this.loadMode !== 'auto' && this.canvas.autoKeys.length >= this.canvas.cardTypes.max_auto;
      return [
        { key: 'smart', text: 'Smart' },
        { key: 'auto', text: 'Auto', disabled: full, hint: full ? this.autoFull : '' },
        { key: 'manual', text: 'Manual' },
      ];
    },
    outlined() {
      return !this.canvas.placed || !this.inView || !this.canvas.readable(this.card);
    },
    active() {
      return !this.outlined || this.autoLoads;
    },
    // On the page: read now, always loaded, or passing something to a card that is
    wanted() {
      return this.active || this.canvas.feeds(this.card.key);
    },
    // Not left to its Load button
    wantsLoad() {
      return this.loadMode !== 'manual' || this.loaded;
    },
    // The largest the title can be and still fit
    titleSize() {
      const { width, height } = this.size;
      return Math.round(Math.min(height * 0.4, Math.sqrt((width * height) / (this.canvas.cardTitle(this.card).length * 0.9))));
    },
    // Only for a card picked on its own
    toolbarShown() {
      return this.canvas.editing && this.selected && this.canvas.selectedCount === 1;
    },
  },
  mounted() {
    // Within 200px of the view
    this.viewObserver = new IntersectionObserver(entries => {
      this.inView = entries[entries.length - 1].isIntersecting;
    }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
    this.viewObserver.observe(this.$el);
    this.watchBuilds();
    this.update();
  },
  beforeUnmount() {
    this.canvas.cardGone(this.card.key);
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
    // It has no rows either, for the cards it passes every one to
    nothing: {
      handler(nothing) {
        if (nothing.length) {
          ['hero', 'map', 'role'].forEach(kind => this.canvas.publish(this.card, `all_${kind}`, []));
          this.canvas.publish(this.card, 'numbers', { groups: [], columns: [], rows: [] });
        }
      },
      immediate: true,
    },
    // A recipe changed to or from a builds list
    sendsBuilds() {
      this.watchBuilds();
    },
    wanted: 'update',
    wantsLoad: 'update',
    active: {
      handler(active) {
        this.canvas.setActive(this.card.key, active);
      },
      immediate: true,
    },
    // Before it's redrawn, so the size is still the card's own
    outlined(outlined) {
      if (outlined) {
        this.canvas.keepSize(this.card);
        this.size = this.canvas.sizeOf(this.card);
      }
    },
    // Resized while it's an outline
    'card.width'() {
      this.size = this.canvas.sizeOf(this.card);
    },
    toolbarShown(shown) {
      if (!shown) {
        this.lookOpen = false;
      }
    },
  },
  methods: {
    // One left to load by hand has to be loaded to show them
    changeSteps() {
      this.load();
      this.canvas.openSteps(this.card);
    },
    watchBuilds() {
      this.buildObserver?.disconnect();
      this.buildTops = [];
      if (this.sendsBuilds) {
        // Its height or width changes whenever the builds move
        this.buildObserver = new ResizeObserver(this.measureBuilds);
        this.buildObserver.observe(this.$refs.content);
      }
    },
    // Asks for its turn when it's wanted; when it no longer is, the page takes it off once it holds enough hidden cards
    update() {
      const { key } = this.card;
      if (this.wanted && this.wantsLoad) {
        if (this.loaded) {
          this.load();
        } else {
          this.canvas.askTurn(this.card, this.load);
        }
        return;
      }
      this.canvas.leaveTurn(key);
      if (this.kept) {
        // What's been picked or typed in one of these would be lost
        const holds = this.type?.kind === 'talent_builder' || this.type?.holds || this.$refs.panel?.changing || this.canvas.hasOutbound(key);
        this.canvas.cardHidden(this.card, holds ? null : () => { this.kept = false; });
      }
    },
    load() {
      this.loaded = true;
      this.kept = true;
      this.canvas.cardDrawn(this.card.key);
    },
    measureBuilds() {
      // Hidden, they stay where they were
      if (this.outlined) {
        return;
      }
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
  },
};
</script>
