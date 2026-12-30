<template>
  <!-- A sticky note, text, shape, pin or group (an area whose cards are linked: DashboardPage's groupOf). In Customize: double-click to type, a toolbar above it when picked, corners to size it -->
  <div class="relative" :style="boxStyle" @dblclick="startTyping">
    <!-- A dot on each side to draw an arrow from, shown on hover in Customize; arrows also end on them -->
    <Handle v-for="side in sides" :id="side" :key="side" type="source" :position="side" class="dashboard-handle"></Handle>
    <!-- Screen-sized whatever the zoom, as on cards; w-max so it keeps its own width over a narrow item -->
    <div
      v-if="toolbarShown"
      class="nodrag nopan cursor-default absolute bottom-full left-0 pb-3 origin-bottom-left w-max"
      :style="{ transform: `scale(${1 / canvas.zoom})` }"
    >
      <div class="flex flex-col gap-2 items-start">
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
        <div class="flex flex-wrap items-center gap-1 dashboard-settings px-2 py-1.5 whitespace-nowrap max-w-[24rem]">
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
        <span v-else-if="content.text" :class="canvas.editing ? 'pointer-events-none' : ''"><template v-for="(part, index) in textParts" :key="index"><a v-if="part.link" :href="part.text" class="link" target="_blank" rel="noopener noreferrer nofollow" @pointerdown.stop>{{ part.text }}</a><template v-else>{{ part.text }}</template></template></span>
        <span v-else class="opacity-60">{{ $t('Double-click to type') }}</span>
      </span>
    </div>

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
        :style="{ borderColor: colour, background: colour + (canvas.dropGroup === card.key ? '55' : '22') }"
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
        <p v-else-if="content.text" :class="['w-full whitespace-pre-wrap break-words', canvas.editing ? 'pointer-events-none' : '']" :style="textStyle"><template v-for="(part, index) in textParts" :key="index"><a v-if="part.link" :href="part.text" class="underline" target="_blank" rel="noopener noreferrer nofollow" @pointerdown.stop>{{ part.text }}</a><template v-else>{{ part.text }}</template></template></p>
        <p v-else-if="canvas.editing" class="w-full opacity-50" :style="textStyle">{{ $t('Double-click to type') }}</p>
      </div>
    </template>

    <!-- Size: a group's edges, each on its own; as wide to grab whatever the zoom, under the arrow dots and corners -->
    <template v-if="canvas.editing && kind === 'group'">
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

export default {
  name: 'DashboardItemNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas'],
  props: {
    // Vue Flow's node data: { card }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
  },
  data() {
    return {
      sides: ['top', 'right', 'bottom', 'left'],
      typing: false,
      draft: '',
      coloursOpen: false,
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
    kind() {
      return this.card.card_type;
    },
    content() {
      return { ...this.canvas.cardTypes.items[this.kind]?.content, ...this.card.content };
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
      return this.kind === 'pin' ? null : { width: this.card.width + 'px', height: this.card.height + 'px' };
    },
    textParts() {
      return (this.content.text || '').split(LINK).map((text, index) => ({ text, link: index % 2 === 1 })).filter(part => part.text);
    },
    toolbarShown() {
      return this.canvas.editing && this.selected && this.canvas.selectedCount === 1 && !this.typing;
    },
  },
  watch: {
    toolbarShown(shown) {
      if (!shown) {
        this.coloursOpen = false;
      }
    },
    'canvas.editing'(editing) {
      if (!editing && this.typing) {
        this.stopTyping();
      }
    },
  },
  methods: {
    set(patch) {
      this.canvas.setContent(this.card, patch);
    },
    startTyping() {
      if (!this.canvas.editing || this.typing) {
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
      this.typing = false;
      if (this.draft !== (this.content.text || '')) {
        this.set({ text: this.draft.slice(0, 5000) });
      }
    },
  },
};
</script>
