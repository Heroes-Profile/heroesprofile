<template>
  <!-- A spacer's: only in Customize -->
  <template v-if="canvas.editing || !canvas.ofSpacer(arrow)">
  <!-- Picked: a soft teal glow under the line -->
  <path v-if="selected && canvas.editing" :d="path[0]" fill="none" stroke="#00c0c0" stroke-opacity="0.35" :stroke-width="lineWidth + 8" stroke-linecap="round"></path>
  <BaseEdge :id="id" :path="path[0]" :marker-end="markerEnd" :marker-start="markerStart" :interaction-width="20" :style="lineStyle"></BaseEdge>
  <!-- Customize: the line itself is dragged to bend it; a click still picks it -->
  <path
    v-if="canvas.editing"
    class="nopan cursor-grab"
    :d="path[0]"
    fill="none"
    stroke="transparent"
    stroke-width="20"
    style="pointer-events: stroke"
    @pointerdown="grab"
    @mouseenter="hover(true)"
    @mouseleave="hover(false)"
  ></path>
  <!-- A branch being drawn, to the pointer -->
  <path v-if="branching" :d="`M ${branching.fromX} ${branching.fromY} L ${branching.x} ${branching.y}`" fill="none" stroke="#ffffff" stroke-width="2" stroke-dasharray="6 5" style="pointer-events: none"></path>

  <EdgeLabelRenderer>
    <!-- Boxes on the line, as on cards: drag from one to draw another arrow from the same card, starting here -->
    <span
      v-for="box in branchBoxes"
      :key="box.at"
      class="nodrag nopan absolute w-4 h-4 bg-teal border-2 border-white cursor-crosshair touch-none after:content-[''] after:absolute after:-inset-1.5"
      :style="{ transform: `translate(-50%, -50%) translate(${box.x}px, ${box.y}px)`, pointerEvents: 'all' }"
      :title="$t('Drag to another card to branch off this arrow')"
      @pointerdown.stop.prevent="startBranch($event, box)"
      @mouseenter="hover(true)"
      @mouseleave="hover(false)"
    ></span>
    <div
      class="dashboard-arrow-label nodrag nopan absolute"
      :style="{ transform: `translate(-50%, -50%) translate(${path[1]}px, ${path[2]}px)`, pointerEvents: canvas.editing || problem || arrow.label || arrow.pass ? 'all' : 'none' }"
      @pointerdown="grab"
      @click.capture="afterDrag"
      @mouseenter="hover(true)"
      @mouseleave="hover(false)"
    >
      <!-- Screen-sized whatever the zoom, as on cards -->
      <div v-if="toolbarShown" @pointerdown.stop class="absolute bottom-full left-1/2 pb-3 w-max" :style="{ transform: `translateX(-50%) scale(${1 / canvas.zoom})`, transformOrigin: 'bottom center' }">
        <div class="flex flex-col gap-2 items-center">
          <div v-if="coloursOpen" class="grid grid-cols-7 gap-2 dashboard-settings p-3">
            <button
              v-for="(hex, key) in canvas.cardTypes.colors"
              :key="key"
              type="button"
              :class="['w-7 h-7 rounded-full border-2', style.color === key ? 'border-white' : 'border-transparent']"
              :style="{ background: hex }"
              :title="key"
              :aria-label="key"
              @click="set({ color: key })"
            ></button>
          </div>
          <!-- A row for each setting, so it stays narrow -->
          <div class="dashboard-settings p-3 flex flex-col gap-2 whitespace-nowrap">
            <div v-for="row in settingRows" :key="row.text" class="flex items-center justify-between gap-4">
              <span class="text-sm font-medium text-subtext">{{ $t(row.text) }}</span>
              <tab-button class="shrink-0" :tabs="row.tabs" :overridedefaultside="row.picked" small dark @tab-click="row.pick($event)"></tab-button>
            </div>
            <div class="flex items-center justify-end gap-1 border-t border-white/10 pt-2">
              <button type="button" class="p-2 mr-auto flex items-center gap-2 text-sm font-medium text-subtext hover:text-white" :aria-label="$t('Colour')" @click="coloursOpen = !coloursOpen">
                <span class="block w-5 h-5 rounded-full border border-white/50" :style="{ background: ownColour }"></span>
                {{ $t('Colour') }}
              </button>
              <button v-if="style.bend" type="button" class="p-2 text-sm font-medium text-subtext hover:text-white" @click="set({ bend: null })">{{ $t('Remove bend') }}</button>
              <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Label')" :aria-label="$t('Label')" @click="canvas.editArrowLabel(arrow)">
                <i class="fa-solid fa-font"></i>
              </button>
              <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Remove arrow')" :aria-label="$t('Remove arrow')" @click="canvas.removeArrow(arrow)">
                <basil-icon name="cross"></basil-icon>
              </button>
            </div>
          </div>
        </div>
      </div>

      <input
        v-if="arrow.typing"
        ref="field"
        v-model="draft"
        maxlength="255"
        class="bg-surface-1 rounded-control px-2 py-1 text-sm outline-none border border-teal w-48 text-center"
        @blur="stopTyping"
        @keydown.enter="stopTyping"
        @keydown.esc="stopTyping"
      >
      <!-- Between two cards that can't pass each other anything: red, with why when it's clicked -->
      <icon-with-hover v-else-if="problem" ref="tip" popupsize="fit" @click="canvas.pickArrow(arrow)">
        <template #trigger>
          <span ref="words" class="flex items-center gap-2 bg-surface-1 rounded-control px-2 py-1 text-sm whitespace-nowrap cursor-pointer">
            <span v-if="arrow.label">{{ arrow.label }}</span>
            <span class="text-xs font-semibold text-white bg-red rounded-[0.25rem] px-1.5">{{ $t('Invalid connection') }}</span>
          </span>
        </template>
        <span class="block text-white">{{ problem }}</span>
      </icon-with-hover>
      <!-- Cards too close for the words, or set to a circle: a teal dot that says them when it's clicked -->
      <icon-with-hover v-else-if="compact" ref="tip" popupsize="fit" @click="canvas.pickArrow(arrow)">
        <template #trigger>
          <button type="button" class="block bg-surface-1 rounded-full p-1.5" :aria-label="words">
            <span class="block w-3.5 h-3.5 rounded-full bg-teal"></span>
          </button>
        </template>
        <span class="font-semibold text-white whitespace-nowrap">{{ words }}</span>
      </icon-with-hover>
      <!-- A group's arrow: how many it passes, and which when it's clicked -->
      <icon-with-hover v-else-if="passed.length > 1 || compared.length > 1" ref="tip" popupsize="fit" @click="canvas.pickArrow(arrow)">
        <template #trigger>
          <span ref="words" class="flex items-center gap-2 bg-surface-1 rounded-control px-2 py-1 text-sm whitespace-nowrap cursor-pointer" :style="{ color: colour }">
            <span v-if="arrow.label">{{ arrow.label }}</span>
            <span class="text-xs font-semibold text-white bg-teal rounded-[0.25rem] px-1.5">{{ passText }}</span>
          </span>
        </template>
        <span class="font-semibold text-white whitespace-nowrap">{{ words }}</span>
      </icon-with-hover>
      <span v-else-if="arrow.label || arrow.pass" ref="words" @click="canvas.pickArrow(arrow)" :class="canvas.editing ? 'cursor-pointer' : ''" class="flex items-center gap-2 bg-surface-1 rounded-control px-2 py-1 text-sm whitespace-nowrap" :style="{ color: colour }">
        <span v-if="arrow.label">{{ arrow.label }}</span>
        <span v-if="arrow.pass" class="text-xs font-semibold text-white bg-teal rounded-[0.25rem] px-1.5">{{ passText }}</span>
      </span>
    </div>
  </EdgeLabelRenderer>
  </template>
</template>

<script>
import { everyKind } from '../../utils/arrowPasses';
import { BaseEdge, EdgeLabelRenderer, getBezierPath, getSmoothStepPath, getStraightPath } from '@vue-flow/core';

// A point a fraction of the way along a path, and the path's length
function alongPath(d, at) {
  const line = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  line.setAttribute('d', d);
  const length = line.getTotalLength();
  const { x, y } = line.getPointAtLength(length * at);
  return { x, y, length };
}

// Straight lines through these points, their corners rounded
function roundedPath(points, radius = 8) {
  const parts = points.slice(1, -1).map((point, index) => {
    const toward = other => {
      const length = Math.hypot(other[0] - point[0], other[1] - point[1]) || 1;
      const reach = Math.min(radius, length / 2) / length;
      return [point[0] + (other[0] - point[0]) * reach, point[1] + (other[1] - point[1]) * reach];
    };
    return `L ${toward(points[index]).join(' ')} Q ${point.join(' ')} ${toward(points[index + 2]).join(' ')}`;
  });
  return `M ${points[0].join(' ')} ${parts.join(' ')} L ${points[points.length - 1].join(' ')}`;
}

const isLevel = side => side === 'left' || side === 'right';

export default {
  name: 'DashboardArrowEdge',
  components: { BaseEdge, EdgeLabelRenderer },
  inheritAttrs: false,
  inject: ['dashboardCanvas'],
  props: {
    id: { type: String, required: true },
    // Vue Flow's edge data: { arrow }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
    sourceX: { type: Number, required: true },
    sourceY: { type: Number, required: true },
    targetX: { type: Number, required: true },
    targetY: { type: Number, required: true },
    sourcePosition: { type: String, default: 'bottom' },
    targetPosition: { type: String, default: 'top' },
    markerEnd: { type: String, default: undefined },
    markerStart: { type: String, default: undefined },
  },
  data() {
    return {
      draft: '',
      // The words' own size, measured while they're drawn
      wordsWidth: 0,
      wordsHeight: 0,
      // While it's being bent: { x, y } from the middle between its ends
      liveBend: null,
      dragged: false,
      hovered: false,
      // A branch on its way to the pointer: { at, fromX, fromY, x, y }
      branching: null,
      coloursOpen: false,
      pathTabs: [
        { key: 'bezier', text: 'Curved' },
        { key: 'straight', text: 'Straight' },
        { key: 'step', text: 'Elbow' },
      ],
      widthTabs: [
        { key: 'sm', text: 'Thin' },
        { key: 'md', text: 'Medium' },
        { key: 'lg', text: 'Thick' },
      ],
      dashTabs: [
        { key: 'solid', text: 'Solid' },
        { key: 'dashed', text: 'Dashed' },
      ],
      tagTabs: [
        { key: 'words', text: 'Words' },
        { key: 'dot', text: 'Circle' },
      ],
      passNames: { hero: 'Passes hero', map: 'Passes map', role: 'Passes role', player: 'Passes player', friend: 'Passes friend', build: 'Passes build', timeframe: 'Passes timeframes', game_type: 'Passes game type', season: 'Passes seasons', dates: 'Passes dates', page_filters: 'Passes filters', compare: 'Compares', numbers: 'Passes numbers' },
      kindNames: { hero: 'Hero', map: 'Map', role: 'Role', player: 'Player', friend: 'Friend', build: 'Build', timeframe: 'Timeframes', game_type: 'Game Type', season: 'Seasons', dates: 'Dates', page_filters: 'Filters', compare: 'Compare', group: 'All it uses', numbers: 'Numbers' },
      everyNames: { hero: 'Passes every hero', map: 'Passes every map', role: 'Passes every role' },
      rowTabs: [
        { key: 'one', text: 'The one you click' },
        { key: 'every', text: 'Every row' },
      ],
      headTabs: [
        { key: 'none', text: 'None' },
        { key: 'end', text: 'One' },
        { key: 'both', text: 'Both' },
      ],
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    arrow() {
      return this.data.arrow;
    },
    style() {
      return { ...this.canvas.cardTypes.arrows.style, ...this.arrow.style };
    },
    colour() {
      return this.problem ? this.canvas.cardTypes.colors.lred : this.ownColour;
    },
    ownColour() {
      return this.canvas.cardTypes.colors[this.style.color] || '#ffffff';
    },
    // Why it can't pass anything, or null
    problem() {
      const found = this.canvas.arrowProblem(this.arrow);
      if (!found) {
        return null;
      }
      const { cards, items } = this.canvas.cardTypes;
      const [from, to] = [found.from, found.to].map(type => this.$t((cards[type] || items[type]).title));
      if (found.loops) {
        return this.$t('These two feed each other, so the list would never settle.');
      }
      return found.takes.length
        ? this.$t(':from has nothing to pass to :to. It can use: :list.', { from, to, list: found.takes.map(kind => this.$t(this.kindNames[kind])).join(', ') })
        : this.$t(':to doesn\'t take anything from other cards.', { to });
    },
    lineWidth() {
      return this.canvas.cardTypes.arrows.widths[this.style.width] || 2.5;
    },
    lineStyle() {
      return {
        stroke: this.colour,
        strokeWidth: this.lineWidth,
        strokeDasharray: this.style.dashed ? `${this.lineWidth * 3} ${this.lineWidth * 2}` : 'none',
      };
    },
    // Where it starts: on its card, or on the arrow it branches off while that's there
    start() {
      const { branch } = this.style;
      const line = branch && this.canvas.arrowPath(branch.key);
      if (!line) {
        return { x: this.sourceX, y: this.sourceY, side: this.sourcePosition };
      }
      const { x, y } = alongPath(line, branch.at);
      const [dx, dy] = [this.targetX - x, this.targetY - y];
      return { x, y, side: Math.abs(dx) > Math.abs(dy) ? (dx > 0 ? 'right' : 'left') : (dy > 0 ? 'bottom' : 'top') };
    },
    middle() {
      return { x: (this.start.x + this.targetX) / 2, y: (this.start.y + this.targetY) / 2 };
    },
    // Joining the same side of two cards, how far out it goes for its words to clear them: a point it passes
    around() {
      const { x, y, side } = this.start;
      const size = this.style.dot && this.tagged ? 26 : (isLevel(side) ? this.wordsWidth : this.wordsHeight);
      if (side !== this.targetPosition || !size) {
        return null;
      }
      const reach = size / 2 + 12;
      return {
        left: { x: Math.min(x, this.targetX) - reach, y: this.middle.y },
        right: { x: Math.max(x, this.targetX) + reach, y: this.middle.y },
        top: { x: this.middle.x, y: Math.min(y, this.targetY) - reach },
        bottom: { x: this.middle.x, y: Math.max(y, this.targetY) + reach },
      }[side];
    },
    // [svg path, label x, label y]
    path() {
      const bend = this.liveBend || this.style.bend;
      if (bend) {
        return this.bentPath({ x: this.middle.x + bend.x, y: this.middle.y + bend.y });
      }
      const ends = {
        sourceX: this.start.x,
        sourceY: this.start.y,
        sourcePosition: this.start.side,
        targetX: this.targetX,
        targetY: this.targetY,
        targetPosition: this.targetPosition,
      };
      if (this.style.path === 'straight') {
        return getStraightPath(ends);
      }
      if (this.around) {
        return this.style.path === 'step' ? this.bentPath(this.around) : this.bowedPath(this.around);
      }
      if (this.style.path === 'step') {
        return getSmoothStepPath({ ...ends, borderRadius: 8 });
      }
      return getBezierPath(ends);
    },
    passes() {
      return this.canvas.passOptions(this.arrow);
    },
    // The kind it passes, of the row clicked or every one
    passKind() {
      return everyKind(this.arrow.pass) || this.arrow.pass;
    },
    passTabs() {
      const options = this.passes.filter(kind => !everyKind(kind));
      return options.length ? [{ key: 'none', text: 'Nothing' }, ...options.map(kind => ({ key: kind, text: this.kindNames[kind] }))] : [];
    },
    words() {
      if (this.problem) {
        return [this.arrow.label, this.problem].filter(Boolean).join(' · ');
      }
      if (this.compared.length) {
        return [this.arrow.label, this.$t('Compares :list', { list: this.compared.join(', ') })].filter(Boolean).join(' · ');
      }
      const passes = this.passed.length > 1 ? this.$t('Passes :list', { list: this.passed.map(kind => this.$t(this.kindNames[kind])).join(', ') }) : this.passText;
      return [this.arrow.label, this.arrow.pass && passes].filter(Boolean).join(' · ');
    },
    // A group's kinds; an arrow from one card has its own
    passed() {
      return this.arrow.pass === 'group' ? this.canvas.groupPasses(this.arrow) : [];
    },
    // A group's heroes to compare, by name
    compared() {
      return this.arrow.pass === 'compare' ? this.canvas.groupCompares(this.arrow).map(hero => this.$heroName(hero)) : [];
    },
    passText() {
      if (this.compared.length > 1) {
        return this.$t('Compares :count', { count: this.compared.length });
      }
      const every = everyKind(this.arrow.pass);
      if (every) {
        const count = this.canvas.everyCount(this.arrow);
        const text = this.$t(this.everyNames[every]);
        return count ? `${text} (${count.sent < count.of ? this.$t(':count of :total', { count: count.sent, total: count.of }) : count.of})` : text;
      }
      if (this.arrow.pass !== 'group') {
        return this.arrow.pass ? this.$t(this.passNames[this.arrow.pass]) : '';
      }
      if (this.passed.length > 1) {
        return this.$t('Passes :count', { count: this.passed.length });
      }
      return this.$t(this.passed.length ? this.passNames[this.passed[0]] : 'Passes nothing yet');
    },
    tagged() {
      return !!(this.problem || this.arrow.label || this.arrow.pass);
    },
    // No room for the words between the two sides the arrow joins
    compact() {
      if (this.style.dot && this.tagged) {
        return true;
      }
      // Bent away from between them, it has the room
      if (!this.arrow.pass || !this.wordsWidth || this.style.bend || this.liveBend || isLevel(this.start.side) !== isLevel(this.targetPosition)) {
        return false;
      }
      // Both on the same side, the line goes around, not between
      if (this.start.side === this.targetPosition) {
        return false;
      }
      return isLevel(this.start.side)
        ? Math.abs(this.targetX - this.start.x) < this.wordsWidth + 16
        : Math.abs(this.targetY - this.start.y) < this.wordsHeight + 16;
    },
    // Either side of the tag, once the arrow's picked or pointed at; a short one has room only beside it
    branchBoxes() {
      if (!this.canvas.editing || !this.arrow.source.key || this.arrow.typing || !(this.selected || this.hovered || this.branching)) {
        return [];
      }
      const { length } = alongPath(this.path[0], 0);
      if (length < 170) {
        return [{ at: 0.5, x: this.path[1], y: this.path[2] + 30 }];
      }
      return [0.22, 0.78].map(at => ({ at, ...alongPath(this.path[0], at) }));
    },
    settingRows() {
      const { style } = this;
      return [
        // A workflow: what this arrow carries from its card to the next
        ...(this.passTabs.length > 1 ? [{ text: 'Passes', tabs: this.passTabs, picked: this.passKind || 'none', pick: key => this.canvas.setArrow(this.arrow, { pass: key === 'none' ? null : key }) }] : []),
        ...(this.passes.includes(`all_${this.passKind}`) ? [{ text: 'Rows', tabs: this.rowTabs, picked: everyKind(this.arrow.pass) ? 'every' : 'one', pick: key => this.canvas.setArrow(this.arrow, { pass: key === 'every' ? `all_${this.passKind}` : this.passKind }) }] : []),
        ...(this.tagged ? [{ text: 'Tag', tabs: this.tagTabs, picked: style.dot ? 'dot' : 'words', pick: key => this.set({ dot: key === 'dot' }) }] : []),
        { text: 'Line', tabs: this.pathTabs, picked: style.path, pick: key => this.set({ path: key }) },
        { text: 'Thickness', tabs: this.widthTabs, picked: style.width, pick: key => this.set({ width: key }) },
        { text: 'Style', tabs: this.dashTabs, picked: style.dashed ? 'dashed' : 'solid', pick: key => this.set({ dashed: key === 'dashed' }) },
        { text: 'Arrowheads', tabs: this.headTabs, picked: style.heads, pick: key => this.set({ heads: key }) },
      ];
    },
    toolbarShown() {
      return this.canvas.editing && this.selected && !this.arrow.typing;
    },
  },
  mounted() {
    this.measureWords();
  },
  beforeUnmount() {
    this.canvas.setArrowPath(this.arrow.key, null);
    clearTimeout(this.hoverTimer);
    this.stopDrag?.();
  },
  watch: {
    // Arrows branching off this one start on it
    path: {
      handler([d]) {
        this.canvas.setArrowPath(this.arrow.key, d);
      },
      immediate: true,
    },
    // Other words: drawn once to measure them
    words() {
      this.wordsWidth = 0;
      this.$nextTick(this.measureWords);
    },
    // Back to words: they may never have been drawn
    compact(compact) {
      if (!compact && !this.wordsWidth) {
        this.$nextTick(this.measureWords);
      }
    },
    // The popup stays put on screen, so it closes when the board moves under it
    'canvas.view'() {
      this.$refs.tip?.hideTooltip();
    },
    toolbarShown(shown) {
      if (!shown) {
        this.coloursOpen = false;
      }
    },
    'arrow.typing'(typing) {
      if (typing) {
        this.draft = this.arrow.label || '';
        this.$nextTick(() => this.$refs.field?.focus());
      } else if (!this.wordsWidth) {
        this.$nextTick(this.measureWords);
      }
    },
  },
  methods: {
    // Out from one side of both cards, halfway through a point
    bowedPath(point) {
      const { x, y, side } = this.start;
      const [endX, endY] = [this.targetX, this.targetY];
      const pull = (a, b, through) => (through - (a + b) / 8) / 0.75;
      const [first, second] = isLevel(side)
        ? [pull(x, endX, point.x)].flatMap(out => [`${out} ${y}`, `${out} ${endY}`])
        : [pull(y, endY, point.y)].flatMap(out => [`${x} ${out}`, `${endX} ${out}`]);
      return [`M ${x} ${y} C ${first} ${second} ${endX} ${endY}`, point.x, point.y];
    },
    // Through a point the line was dragged to, by its shape
    bentPath(point) {
      const { x, y, side } = this.start;
      const [endX, endY] = [this.targetX, this.targetY];
      if (this.style.path === 'straight') {
        return [`M ${x} ${y} L ${point.x} ${point.y} L ${endX} ${endY}`, point.x, point.y];
      }
      if (this.style.path === 'step') {
        const corners = isLevel(side) ? [[point.x, y], [point.x, endY]] : [[x, point.y], [endX, point.y]];
        const [labelX, labelY] = isLevel(side) ? [point.x, (y + endY) / 2] : [(x + endX) / 2, point.y];
        return [roundedPath([[x, y], ...corners, [endX, endY]]), labelX, labelY];
      }
      const pull = { x: 2 * point.x - this.middle.x, y: 2 * point.y - this.middle.y };
      return [`M ${x} ${y} Q ${pull.x} ${pull.y} ${endX} ${endY}`, point.x, point.y];
    },
    // Lingers a moment, so the pointer can get from the line to a box on it
    hover(on) {
      clearTimeout(this.hoverTimer);
      if (on) {
        this.hovered = true;
      } else {
        this.hoverTimer = setTimeout(() => { this.hovered = false; }, 250);
      }
    },
    // Follows the pointer until it's let go
    follow(move, end) {
      const stop = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', done);
        window.removeEventListener('pointercancel', stop);
        this.stopDrag = null;
      };
      const done = event => {
        stop();
        end(event);
      };
      this.stopDrag = stop;
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', done);
      window.addEventListener('pointercancel', stop);
    },
    // Dragged by its line or tag, it bends to the pointer; let go near where it was straight, it's straight again
    grab(event) {
      this.dragged = false;
      if (!this.canvas.editing || event.button !== 0 || this.arrow.typing) {
        return;
      }
      const from = { x: event.clientX, y: event.clientY };
      const bend = { x: this.path[1] - this.middle.x, y: this.path[2] - this.middle.y };
      this.follow(move => {
        const [dx, dy] = [move.clientX - from.x, move.clientY - from.y];
        if (this.dragged || Math.hypot(dx, dy) > 4) {
          this.dragged = true;
          this.liveBend = { x: Math.round(bend.x + dx / this.canvas.zoom), y: Math.round(bend.y + dy / this.canvas.zoom) };
        }
      }, () => {
        if (this.liveBend) {
          this.set({ bend: Math.hypot(this.liveBend.x, this.liveBend.y) < 12 ? null : this.liveBend });
          this.liveBend = null;
        }
      });
    },
    // The click that ends a drag isn't one on the tag
    afterDrag(event) {
      if (this.dragged) {
        this.dragged = false;
        event.stopPropagation();
      }
    },
    startBranch(event, box) {
      const start = alongPath(this.path[0], box.at);
      const point = pointer => this.canvas.toCanvas(pointer.clientX, pointer.clientY);
      this.branching = { at: box.at, fromX: start.x, fromY: start.y, ...point(event) };
      this.follow(move => {
        this.branching = { ...this.branching, ...point(move) };
      }, end => {
        this.branching = null;
        const node = document.elementFromPoint(end.clientX, end.clientY)?.closest('.vue-flow__node');
        if (node) {
          this.canvas.branchArrow(this.arrow, box.at, node.dataset.id, end);
        }
      });
    },
    measureWords() {
      if (this.$refs.words) {
        this.wordsWidth = this.$refs.words.offsetWidth;
        this.wordsHeight = this.$refs.words.offsetHeight;
      }
    },
    set(patch) {
      this.canvas.setArrow(this.arrow, { style: { ...this.style, ...patch } });
    },
    stopTyping() {
      if (!this.arrow.typing) {
        return;
      }
      this.arrow.typing = false;
      const label = this.draft.trim() || null;
      if (label !== (this.arrow.label || null)) {
        this.canvas.setArrow(this.arrow, { label });
      }
    },
  },
};
</script>
