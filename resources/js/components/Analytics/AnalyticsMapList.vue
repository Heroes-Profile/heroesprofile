<template>
  <div class="flex flex-col gap-6">
    <p class="text-sm text-subtext">{{ prompt }}</p>
    <!-- The map's art as a wide card, fading to near black under its name, as the Figma's map tiles -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <component
        :is="canPick(row.name) ? 'button' : 'div'"
        v-for="row in shown"
        :key="row.name"
        :type="canPick(row.name) ? 'button' : null"
        class="group/map relative aspect-[452/190] rounded-control overflow-hidden bg-surface-1 px-5 pt-5 pb-4 flex flex-col justify-end items-start gap-0.5 text-left"
        :title="canPick(row.name) ? $t('Show :map', { map: $mapName(row.name) }) : null"
        @click="canPick(row.name) && $emit('pick', row.name)"
      >
        <img class="absolute inset-0 w-full h-full object-cover" :src="`/images/maps/match/match-${slug(row.name)}.jpg`" alt="" loading="lazy" />
        <span class="absolute inset-0 bg-gradient-to-b from-[rgba(23,26,33,0)] from-30% to-[rgba(23,26,33,0.95)]"></span>
        <span class="relative text-lg font-bold text-white whitespace-nowrap">{{ $mapName(row.name) }}</span>
        <span class="relative text-sm font-medium text-white whitespace-nowrap">{{ countText(row.n.toLocaleString('en-US')) }}</span>
        <!-- The map with the most, named by the page (Most deaths) -->
        <span v-if="badge && row.name === topMap" class="absolute top-[0.8125rem] left-[0.8125rem] bg-teal text-white text-xs font-bold uppercase rounded-lg px-2.5 py-1">{{ badge }}</span>
        <!-- The teal edge, over the art: on hover, and on the map with the most unless highlight is off -->
        <span :class="['absolute inset-0 rounded-control border-[3px] pointer-events-none transition-colors', highlight && row.name === topMap ? 'border-teal' : canPick(row.name) ? 'border-[transparent] group-hover/map:border-teal group-focus-visible/map:border-teal' : 'border-[transparent]']"></span>
      </component>
    </div>
  </div>
</template>

<script>
// With no single map picked: the player's maps as tiles, alphabetical; picking one sets the page's Map filter
export default {
  name: 'AnalyticsMapList',
  props: {
    rows: { type: Array, default: () => [] },
    prompt: String,
    // A row's count as text, e.g. n => $t(':count deaths', { count: n })
    countText: { type: Function, default: n => n },
    // Only these can be picked (the public sample's maps); null for all
    pickable: { type: Array, default: null },
    // A label on the map with the most (Most deaths); none when not passed
    badge: { type: String, default: null },
    // The teal edge on the map with the most, as well as its badge
    highlight: { type: Boolean, default: true },
  },
  emits: ['pick'],
  computed: {
    topMap() {
      if (!this.badge || this.shown.length < 2) return null;
      const top = this.shown.reduce((best, row) => (row.n > best.n ? row : best));
      // Nothing counted yet: no map stands out
      return top.n > 0 ? top.name : null;
    },
    // Only the maps that can be picked (the public sample has just its own)
    shown() {
      return [...this.rows].filter(row => this.canPick(row.name)).sort((a, b) => this.$mapName(a.name).localeCompare(this.$mapName(b.name)));
    },
  },
  methods: {
    canPick(name) {
      return !this.pickable || this.pickable.includes(name);
    },
    // The site's sanitized map name, which its map images are named by
    slug(name) {
      return name.toLowerCase().replace(/'/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
    },
  },
};
</script>
