<template>
  <!-- How to use the board: white panels on the canvas, each beside the page or group its cards are on, with its steps in order -->
  <div class="dashboard-instructions absolute left-0 top-0 z-[2000]">
    <svg class="absolute left-0 top-0 w-px h-px overflow-visible pointer-events-none" aria-hidden="true">
      <rect v-if="outline" :x="outline.left - 6" :y="outline.top - 6" :width="outline.right - outline.left + 12" :height="outline.bottom - outline.top + 12" rx="16" fill="none" stroke="#f1f3f5" stroke-width="3" stroke-dasharray="8 6"></rect>
    </svg>
    <aside
      v-for="({ panel, box, offset }, at) in placed"
      :key="panel.key"
      :ref="element => watchSize(panel.key, element)"
      :data-panel="panel.key"
      class="dashboard-instruction nopan nodrag pointer-events-auto absolute rounded-panel bg-[#b4b9c4] text-page shadow-lg flex flex-col gap-4 p-5"
      :style="{ left: box.left + 'px', top: box.top + offset + 'px', width: width + 'px' }"
      :aria-label="$t('Instructions')"
    >
      <div :class="['flex items-center justify-between gap-2', editing ? 'cursor-move touch-none' : '']" @pointerdown="startMove($event, at)">
        <h3 class="text-xl font-bold">{{ $t('Instructions') }}</h3>
        <button v-if="editing" type="button" class="p-1" :title="$t('Remove these instructions')" :aria-label="$t('Remove these instructions')" @pointerdown.stop @click="$emit('change', panels.filter(other => other !== panel))"><basil-icon name="cross"></basil-icon></button>
      </div>
      <button v-if="video && at === 0 && !editing" type="button" class="self-start flex items-center gap-2 font-semibold underline" @click="$emit('watch')"><i class="fa-solid fa-circle-play"></i>{{ $t('Watch the video') }}</button>
      <!-- To paste into ChatGPT, Claude and the like -->
      <button v-if="!editing && panel.steps.length" type="button" class="self-start flex items-center gap-2 font-semibold underline" :title="$t('Copies a guide to the dashboard and this board, to paste into an AI chat. Then say what you want to see.')" @click="copyPrompt(panel)"><i :class="copied === panel.key ? 'fas fa-check' : 'fas fa-copy'"></i>{{ $t(copied === panel.key ? 'Copied. Paste it into an AI chat' : 'Copy AI prompt') }}</button>
      <template v-if="editing">
        <p class="text-sm">{{ $t('Tell people how to use this part of the board. To link a step, pick cards on the board, then click Link to picked cards. If one is a picker, it can be filled in right in the step.') }}</p>
        <!-- Back at its side, if it was moved -->
        <custom-button v-if="picked.length" class="self-start" text="Put beside picked cards" size="small" :ignoreclick="true" @click="changePanel(at, { cards: picked.slice(0, 20), x: undefined, y: undefined })"></custom-button>
      </template>
      <ol class="flex flex-col gap-4">
        <li v-for="(step, index) in panel.steps" :key="step.key" class="flex flex-col gap-2 border-t border-black/20 pt-4" @mouseenter="hovered = step" @mouseleave="hovered = null">
          <div class="flex gap-3">
            <span class="font-bold text-[#004f4f]">{{ index + 1 }}</span>
            <textarea v-if="editing" :value="step.text" rows="3" maxlength="1000" :placeholder="$t('What to do in this step')" :aria-label="$t('Step :number', { number: index + 1 })" class="flex-1 min-w-0 rounded !bg-white border border-black/20 px-2 py-1.5 !text-page focus:outline-none" @input="change(at, index, { text: $event.target.value })"></textarea>
            <p v-else class="flex-1 min-w-0 whitespace-pre-wrap break-words">{{ step.text }}</p>
          </div>
          <!-- The site's inputs are made for a dark background -->
          <div v-for="card in pickers(step)" :key="card.key" v-bind="dashboardCanvas.dropSpot(card)" class="flex flex-col gap-1 bg-surface text-white rounded-control p-2">
            <span v-if="pickers(step).length > 1" class="text-sm text-subtext">{{ dashboardCanvas.cardTitle(card) }}</span>
            <dashboard-picker-input :card="card"></dashboard-picker-input>
          </div>
          <button v-if="linked(step.cards).length" type="button" class="self-start text-sm font-semibold underline" @click="show(step, panel.key)">{{ $t('Show on the board') }}</button>
          <div v-if="editing" class="flex flex-col gap-2 text-sm">
            <p v-if="linked(step.cards).length">{{ $t('Linked to: :cards', { cards: linked(step.cards).map(card => dashboardCanvas.cardTitle(card)).join(', ') }) }}</p>
            <div class="flex items-center gap-1">
              <custom-button v-if="picked.length" color="teal" text="Link to picked cards" size="small" :ignoreclick="true" @click="change(at, index, { cards: picked.slice(0, 20) })"></custom-button>
              <button type="button" class="ml-auto p-2 disabled:opacity-30" :disabled="!index" :title="$t('Move up')" :aria-label="$t('Move up')" @click="move(at, index, -1)"><basil-icon name="arrow" class="text-xs -rotate-90"></basil-icon></button>
              <button type="button" class="p-2 disabled:opacity-30" :disabled="index === panel.steps.length - 1" :title="$t('Move down')" :aria-label="$t('Move down')" @click="move(at, index, 1)"><basil-icon name="arrow" class="text-xs rotate-90"></basil-icon></button>
              <button type="button" class="p-2" :title="$t('Remove')" :aria-label="$t('Remove')" @click="changePanel(at, { steps: panel.steps.filter(other => other !== step) })"><basil-icon name="cross"></basil-icon></button>
            </div>
          </div>
        </li>
      </ol>
      <custom-button v-if="editing && panel.steps.length < 30" class="self-start" color="teal" text="Add step" size="small" :ignoreclick="true" @click="add(at)"></custom-button>
    </aside>
  </div>
</template>

<script>
import { around, keepInView, placeBeside } from '../../utils/besideCards';
import { copyText } from '../../utils/copyText';
import { isPicker } from '../../utils/pickers';

const WIDTH = 384;
const isArea = card => ['group', 'background'].includes(card.card_type);
// Clear of the buttons over the board's top and bottom, in screen px
const EDGE = 70;

export default {
  name: 'DashboardInstructions',
  inject: ['dashboardCanvas'],
  props: {
    // [{ key, cards, x, y, steps: [{ key, text, cards }] }], cards by their keys on the board: what the panel is beside, and
    // what each step is about. x and y once it was moved, from that's corner
    panels: { type: Array, required: true },
    cards: { type: Array, required: true },
    // The keys of the cards picked on the board
    picked: { type: Array, default: () => [] },
    editing: { type: Boolean, default: false },
    // A card's { left, right, top, bottom } on the canvas
    rectOf: { type: Function, required: true },
    // The canvas: { x, y, zoom } and its height on screen
    viewport: { type: Object, required: true },
    screen: { type: Number, required: true },
    // The board has a tutorial video
    video: { type: Boolean, default: false },
    // A panel's text for an AI chat
    promptFor: { type: Function, required: true },
  },
  emits: ['change', 'go', 'watch'],
  data() {
    return {
      width: WIDTH,
      heights: {},
      hovered: null,
      // The panel whose prompt was just copied
      copied: null,
      // Being dragged: { at, startX, startY, x, y }
      moving: null,
    };
  },
  computed: {
    boxes() {
      const taken = this.cards.filter(card => card.card_type !== 'spacer').map(this.rectOf).filter(Boolean);
      const panels = this.panels.map(panel => {
        const target = this.targetOf(panel);
        // Room for it all the way down what it's about, for keepInView
        return { key: panel.key, x: panel.x, y: panel.y, width: WIDTH, target, height: Math.max(this.heights[panel.key] || 300, target ? target.bottom - target.top : 0) };
      });
      return placeBeside(panels, taken);
    },
    placed() {
      const { y, zoom } = this.viewport;
      const view = { top: (EDGE - y) / zoom, bottom: (this.screen - EDGE - y) / zoom };
      return this.panels.map(panel => {
        const box = this.boxes[panel.key];
        return { panel, box, offset: keepInView(box, this.heights[panel.key] || 300, view) };
      });
    },
    // What the step pointed at is about
    outline() {
      return this.hovered && this.rectsAround(this.hovered.cards);
    },
  },
  created() {
    this.observer = new ResizeObserver(entries => entries.forEach(({ target }) => {
      this.heights[target.dataset.panel] = target.offsetHeight;
    }));
    this.elements = {};
  },
  beforeUnmount() {
    this.observer.disconnect();
    clearTimeout(this.copyTimer);
    this.stopMove();
  },
  methods: {
    async copyPrompt(panel) {
      try {
        await copyText(this.promptFor(panel));
      } catch (error) {
        // The browser refused the clipboard
        return;
      }
      this.copied = panel.key;
      clearTimeout(this.copyTimer);
      this.copyTimer = setTimeout(() => { this.copied = null; }, 4000);
    },
    watchSize(key, element) {
      if (this.elements[key] === element) {
        return;
      }
      if (this.elements[key]) {
        this.observer.unobserve(this.elements[key]);
      }
      if (element) {
        this.elements[key] = element;
        this.observer.observe(element);
      } else {
        delete this.elements[key];
      }
    },
    linked(keys) {
      return keys.map(key => this.cards.find(card => card.key === key)).filter(Boolean);
    },
    rectsAround(keys) {
      return around(this.linked(keys).map(this.rectOf).filter(Boolean));
    },
    // As wide as the biggest group or background around its cards, so it's outside that, and level with the cards
    targetOf(panel) {
      const target = this.rectsAround(panel.cards);
      const holds = area => area.left <= target.left && area.right >= target.right && area.top <= target.top && area.bottom >= target.bottom;
      const outer = target && this.cards.filter(isArea).map(this.rectOf).filter(area => area && holds(area)).sort((a, b) => (b.right - b.left) * (b.bottom - b.top) - (a.right - a.left) * (a.bottom - a.top))[0];
      return outer ? { ...target, left: outer.left, right: outer.right } : target;
    },
    pickers(step) {
      return this.linked(step.cards).filter(isPicker);
    },
    // What a step is about, with the panel still beside it
    show(step, key) {
      this.$emit('go', () => {
        const target = this.rectsAround(step.cards);
        const box = this.boxes[key];
        return target && box ? [target, { ...target, left: box.left, right: box.right }] : [];
      });
    },
    changePanel(at, patch) {
      this.$emit('change', this.panels.map((panel, index) => (index === at ? { ...panel, ...patch } : panel)));
    },
    change(at, index, patch) {
      this.changePanel(at, { steps: this.panels[at].steps.map((step, place) => (place === index ? { ...step, ...patch } : step)) });
    },
    move(at, index, by) {
      const steps = [...this.panels[at].steps];
      steps.splice(index + by, 0, ...steps.splice(index, 1));
      this.changePanel(at, { steps });
    },
    // Starts linked to what's picked
    add(at) {
      this.changePanel(at, { steps: [...this.panels[at].steps, { key: Math.random().toString(36).slice(2, 10), text: '', cards: this.picked.slice(0, 20) }] });
    },
    startMove(event, at) {
      if (!this.editing || event.button) {
        return;
      }
      const { box, panel } = this.placed[at];
      const target = this.targetOf(panel);
      this.moving = { at, startX: event.clientX, startY: event.clientY, x: box.left - (target?.left || 0), y: box.top - (target?.top || 0) };
      window.addEventListener('pointermove', this.onMove);
      window.addEventListener('pointerup', this.stopMove);
      window.addEventListener('pointercancel', this.stopMove);
    },
    onMove(event) {
      const { at, startX, startY, x, y } = this.moving;
      const { zoom } = this.viewport;
      this.changePanel(at, { x: Math.round(x + (event.clientX - startX) / zoom), y: Math.round(y + (event.clientY - startY) / zoom) });
    },
    stopMove() {
      this.moving = null;
      window.removeEventListener('pointermove', this.onMove);
      window.removeEventListener('pointerup', this.stopMove);
      window.removeEventListener('pointercancel', this.stopMove);
    },
  },
};
</script>
