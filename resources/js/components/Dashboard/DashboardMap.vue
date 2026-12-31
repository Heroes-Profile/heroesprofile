<template>
  <!-- The board as dots and lines: a hexagon for each page and group and a dot for each card, bigger with more connections; an arrow's line runs
       the way it passes, a thin one joins a group and what's on it. On a whole-site board dashed ones join Home, the
       site's sections and their pages. A click goes there -->
  <modal-box title="Map of this board" width="max-w-[150rem]" @close="$emit('close')">
    <div class="flex flex-col gap-4">
      <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span v-for="kind in shownKinds" :key="kind.key" class="flex items-center gap-2">
          <svg width="14" height="14" viewBox="-7 -7 14 14" aria-hidden="true">
            <polygon v-if="kind.key === 'area'" :points="hexagon(7)" :fill="kind.color"></polygon>
            <circle v-else r="6" :fill="kind.color"></circle>
          </svg>{{ $t(kind.name) }}
        </span>
        <span v-if="arrowLinks.length" class="flex items-center gap-2"><i class="fa-solid fa-arrow-right text-lteal"></i>{{ $t('Arrow') }}</span>
        <span v-if="site.links.length" class="flex items-center gap-2"><svg width="22" height="2" aria-hidden="true"><line x1="0" y1="1" x2="22" y2="1" stroke="#c9cdd6" stroke-width="2" stroke-dasharray="4 4"></line></svg>{{ $t('Site section') }}</span>
        <span class="text-subtext">{{ $t('Point at a dot to see what it connects to. Click it to go there.') }}</span>
      </div>
      <div ref="box" class="h-[calc(100dvh-max(20rem,265px))] min-h-[16rem] rounded-control bg-page overflow-hidden">
        <svg v-if="placed" class="w-full h-full" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="$t('Map of this board')" @mouseleave="over = null">
          <defs>
            <marker id="dashboard-map-arrow" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" markerUnits="userSpaceOnUse" orient="auto"><path d="M0 0L8 4L0 8z" fill="#00c0c0"></path></marker>
          </defs>
          <line
            v-for="link in lines"
            :key="link.key"
            :x1="link.x1" :y1="link.y1" :x2="link.x2" :y2="link.y2"
            :stroke="link.arrow ? '#00c0c0' : '#a1a9b5'"
            :opacity="near && !(link.from === over || link.to === over) ? 0.08 : (link.arrow ? 0.8 : 0.35)"
            :stroke-width="link.arrow ? 1.5 : 1"
            :stroke-dasharray="link.site ? '4 4' : null"
            :marker-end="link.arrow ? 'url(#dashboard-map-arrow)' : null"
          ></line>
          <g
            v-for="node in nodes"
            :key="node.key"
            class="cursor-pointer"
            :transform="`translate(${placed[node.key].x} ${placed[node.key].y})`"
            :opacity="near && !near.has(node.key) ? 0.2 : 1"
            @mouseenter="over = node.key"
            @click="$emit('go', node.to)"
          >
            <!-- Easier to point at than a small dot -->
            <circle :r="Math.max(node.r + 4, 12)" fill="transparent"></circle>
            <polygon v-if="node.area" :points="hexagon(node.r + 2)" :fill="node.color" stroke="#141725" stroke-width="2"></polygon>
            <circle v-else :r="node.r" :fill="node.color" stroke="#141725" stroke-width="2"></circle>
          </g>
          <!-- Over every dot, so a name shown on hover isn't covered -->
          <text
            v-for="node in labelled"
            :key="'name-' + node.key"
            :x="labelX(node)"
            :y="placed[node.key].y + node.r + 15"
            text-anchor="middle"
            :fill="node.area ? '#ffffff' : '#c9cdd6'"
            :font-weight="node.area ? 600 : 400"
            :opacity="near && !near.has(node.key) ? 0.2 : 1"
            font-size="12"
            stroke="#141725" stroke-width="3" paint-order="stroke"
            class="pointer-events-none"
          >{{ near?.has(node.key) ? node.name : node.short }}</text>
        </svg>
      </div>
    </div>
    <template #footer>
      <div class="flex justify-center"><custom-button text="Close" :ignoreclick="true" @click="$emit('close')"></custom-button></div>
    </template>
  </modal-box>
</template>

<script>
import { boardTree, siteTree } from '../../utils/boardTree';
import { graphLayout } from '../../utils/graphLayout';

// More dots than this and only pages and groups keep their names on
const NAMED = 40;
const LETTER = 6.6;

export default {
  name: 'DashboardMap',
  inject: ['dashboardCanvas'],
  props: {
    cards: { type: Array, required: true },
    arrows: { type: Array, required: true },
    // The site boards' pages by name
    spots: { type: Array, default: () => [] },
  },
  emits: ['go', 'close'],
  data() {
    return {
      kinds: [
        { key: 'area', name: 'Pages and groups', color: '#c9cdd6' },
        { key: 'data', name: 'Stats', color: '#00a3a3' },
        { key: 'recipe', name: 'Recipes', color: '#cf843a' },
        { key: 'picker', name: 'Pickers and filters', color: '#a855f7' },
        { key: 'piece', name: 'Notes and pieces', color: '#6b7280' },
      ],
      // Where each dot is, once the box has a size
      placed: null,
      width: 0,
      height: 0,
      over: null,
    };
  },
  computed: {
    tree() {
      return boardTree(this.cards, this.spots, this.dashboardCanvas, this.$t);
    },
    site() {
      return siteTree(this.tree, this.$t);
    },
    // Arrows between two cards; one with a free end joins nothing
    arrowLinks() {
      const links = this.arrows.filter(({ source, target }) => source.key && target.key).map(({ source, target }) => ({ from: source.key, to: target.key, arrow: true }));
      return links.filter((link, index) => links.findIndex(({ from, to }) => from === link.from && to === link.to) === index);
    },
    // Each area to what's on it, unless an arrow already joins the two
    links() {
      const joined = new Set(this.arrowLinks.map(({ from, to }) => `${from} ${to}`));
      const inside = item => item.inside.flatMap(child => [{ from: item.card.key, to: child.card.key, arrow: false }, ...inside(child)]);
      const shown = new Set(this.items.map(({ card }) => card.key));
      return [...this.tree.flatMap(inside).filter(({ from, to }) => !joined.has(`${from} ${to}`) && !joined.has(`${to} ${from}`)), ...this.site.links, ...this.arrowLinks]
        .filter(({ from, to }) => shown.has(from) && shown.has(to));
    },
    // Without the blank shapes and notes nothing points at
    items() {
      const all = items => items.flatMap(item => [item, ...all(item.inside)]);
      const pointed = new Set(this.arrowLinks.flatMap(({ from, to }) => [from, to]));
      return [...this.site.items, ...all(this.tree).filter(item => item.name || pointed.has(item.card.key))];
    },
    nodes() {
      const count = {};
      this.links.forEach(({ from, to }) => { count[from] = (count[from] || 0) + 1; count[to] = (count[to] || 0) + 1; });
      const named = this.items.length <= NAMED;
      return this.items.map(({ card, name, area, to }) => {
        const text = name || this.dashboardCanvas.cardTitle(card);
        const short = text.length > 24 ? `${text.slice(0, 23).trim()}…` : text;
        const kind = this.kindOf(card, area);
        return {
          key: card.key, to: to || card, area, kind, name: text, short, color: this.kinds.find(item => item.key === kind).color,
          r: Math.min(5 + Math.sqrt(count[card.key] || 0) * 2.5, 18), label: area || named ? short.length * LETTER : 0,
        };
      });
    },
    shownKinds() {
      return this.kinds.filter(({ key }) => this.nodes.some(node => node.kind === key));
    },
    // The dot pointed at and those it connects to
    near() {
      return this.over && new Set([this.over, ...this.links.filter(({ from, to }) => from === this.over || to === this.over).flatMap(({ from, to }) => [from, to])]);
    },
    labelled() {
      return this.nodes.filter(node => node.label || this.near?.has(node.key));
    },
    // Edge to edge, so an arrow's head isn't under its dot
    lines() {
      const radius = Object.fromEntries(this.nodes.map(({ key, r }) => [key, r]));
      return this.links.map(link => {
        const a = this.placed[link.from];
        const b = this.placed[link.to];
        const far = Math.hypot(b.x - a.x, b.y - a.y) || 1;
        const x = (b.x - a.x) / far;
        const y = (b.y - a.y) / far;
        return {
          ...link, key: `${link.from} ${link.to}`,
          x1: a.x + x * radius[link.from], y1: a.y + y * radius[link.from],
          x2: b.x - x * (radius[link.to] + 2), y2: b.y - y * (radius[link.to] + 2),
        };
      });
    },
  },
  mounted() {
    const { width, height } = this.$refs.box.getBoundingClientRect();
    const layout = graphLayout(this.nodes, this.links, width, height, this.site.root);
    this.width = layout.width;
    this.height = layout.height;
    this.placed = layout.at;
  },
  methods: {
    // A page or group's dot, on its point as the game's logo is
    hexagon(size) {
      return [0, 1, 2, 3, 4, 5].map(index => (index * Math.PI) / 3).map(angle => `${(Math.sin(angle) * size).toFixed(1)},${(-Math.cos(angle) * size).toFixed(1)}`).join(' ');
    },
    kindOf(card, area) {
      const { cards, items } = this.dashboardCanvas.cardTypes;
      if (area) {
        return 'area';
      }
      if (cards[card.card_type]) {
        return cards[card.card_type].kind === 'recipe' ? 'recipe' : 'data';
      }
      return items[card.card_type]?.outputs || items[card.card_type]?.takes ? 'picker' : 'piece';
    },
    // A full name near the edge stays inside
    labelX(node) {
      const half = ((this.near?.has(node.key) ? node.name : node.short).length * LETTER) / 2 + 4;
      return Math.min(Math.max(this.placed[node.key].x, half), this.width - half);
    },
  },
};
</script>
