<template>
  <!-- The open tab's panels in grey while it loads, the message on a tab of the first, as on the MMR page -->
  <div class="flex flex-col gap-6">
    <div v-if="layout.stats" class="flex flex-wrap gap-4">
      <div v-for="index in layout.stats" :key="index" class="flex-1 max-md:basis-[calc(50%-0.5rem)] bg-surface rounded-panel px-6 py-5 flex flex-col gap-1.5">
        <span class="text-sm w-fit skeleton-text">Deaths per Game</span>
        <span class="flex items-baseline gap-3"><span class="text-[1.75rem] font-bold leading-normal skeleton-text">0.00</span><span class="text-sm skeleton-text">global 0.00</span></span>
      </div>
    </div>

    <panel-box
      v-for="(panel, p) in layout.panels"
      :key="panel.title"
      :title="panel.title"
      :subtitle="subtitlePlaceholder"
      :divider="false"
      :skeleton="true"
      :class="{ 'relative md:!rounded-tl-none': p === 0 && !hideMessage }"
    >
      <!-- Activity reads every press of every ability, so it takes longest -->
      <loading-component v-if="p === 0 && !hideMessage" :compact="true" :tab="true" :textoverride="tab === 'activity'">{{ $t('Loading data... Activity can take a minute or more.') }}</loading-component>

      <skeleton-box v-if="panel.bubble" class="h-24 rounded-control"></skeleton-box>

      <!-- One map picked: Deaths draws its death map, Map & Positions its side toggle and two heatmaps -->
      <skeleton-box v-if="panel.deathMap" class="w-full h-[70vh] rounded"></skeleton-box>
      <template v-if="panel.heatmaps">
        <skeleton-box class="w-[10.25rem] h-[2.125rem] rounded"></skeleton-box>
        <div class="grid md:grid-cols-2 gap-4">
          <div v-for="index in 2" :key="index" class="bg-surface-1 rounded-control p-4 min-w-0 flex flex-col">
            <span class="text-sm font-semibold w-fit mb-3 skeleton-text">Where you stand</span>
            <skeleton-box class="w-full aspect-[772/480] rounded"></skeleton-box>
            <!-- The heat scale under each map -->
            <skeleton-box class="w-full h-8 mt-3.5 rounded"></skeleton-box>
          </div>
        </div>
      </template>

      <div v-if="panel.tiles" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <skeleton-box v-for="index in panel.tiles" :key="index" class="aspect-[452/190] rounded-control"></skeleton-box>
      </div>

      <div v-if="panel.stats" class="flex flex-wrap gap-4">
        <div v-for="index in panel.stats" :key="index" class="flex-1 max-md:basis-[calc(50%-0.5rem)] bg-surface-1 rounded-control px-5 py-4 flex flex-col gap-1.5">
          <span class="text-sm w-fit skeleton-text">First to 10</span>
          <span class="flex items-baseline gap-3"><span class="text-[1.75rem] font-bold leading-normal skeleton-text">00.0%</span><span class="text-sm skeleton-text">global 00.0%</span></span>
        </div>
      </div>

      <!-- Chart cards, one or two to a row, each a title and legend over the plot -->
      <div v-for="(row, r) in panel.charts || []" :key="'row' + r" :class="['grid gap-4', { 'md:grid-cols-2': row.length > 1 }]">
        <div v-for="(kind, c) in row" :key="c" class="bg-surface-1 rounded-control p-4 min-w-0">
          <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 mb-3">
            <span class="text-sm skeleton-text">Where you were when it happened</span>
            <span class="text-xs skeleton-text">You · Global</span>
          </div>
          <skeleton-box :class="plotClass(kind, row.length)"></skeleton-box>
        </div>
      </div>

      <div v-if="panel.table" class="flex flex-col gap-2">
        <skeleton-box class="h-10 rounded"></skeleton-box>
        <skeleton-box v-for="index in panel.table" :key="index" class="h-8 rounded"></skeleton-box>
      </div>

      <!-- Show the numbers -->
      <span v-if="panel.numbers" class="self-start inline-flex items-center gap-3 bg-surface-1 rounded-control px-3 py-2 text-sm">
        <span class="skeleton-text">{{ $t('Show the numbers') }}</span>
      </span>
    </panel-box>
  </div>
</template>

<script>
// Each tab's loaded layout: its stat boxes, then its panels with their real titles. charts are rows of plots:
// bar (a chart in a half or full row), stack (two stacked bars), list (a ranked list of bars)
const LAYOUTS = {
  deaths: { stats: 4, panels: [
    { title: 'Where you die', tiles: 16 },
    { title: 'How you die', charts: [['stack', 'stack']] },
    { title: 'When you die', charts: [['bar', 'bar']] },
    { title: 'Who kills you, and who you kill', charts: [['list', 'list']], numbers: true },
  ] },
  map: { stats: 3, panels: [
    { title: 'Where you are on the map', tiles: 16 },
  ] },
  positioning: { stats: 4, panels: [
    { title: 'Laning', charts: [['bar', 'stack'], ['bar', 'bar']], numbers: true },
    { title: 'Teamfights', charts: [['bar', 'bar']] },
    { title: 'Objectives and camps', charts: [['bar']] },
  ] },
  objectives: { stats: 4, panels: [
    { title: 'Boss takes', charts: [['bar', 'bar']], numbers: true },
    { title: 'The first boss', charts: [['bar']] },
    { title: 'Map objectives', charts: [['bar']], numbers: true },
  ] },
  timelines: { stats: 4, panels: [
    { title: 'Level lead over the game', charts: [['bar']] },
    { title: 'Win rate by level state', charts: [['bar']], numbers: true },
    { title: 'Talent tier races', stats: 6 },
    { title: 'Objectives, camps and forts', charts: [['bar', 'bar']] },
    { title: 'Team XP sources at game end', charts: [['bar', 'bar']] },
    { title: 'Takedown participation', stats: 3, charts: [['bar']] },
  ] },
  activity: { stats: 3, panels: [
    { title: 'Activity over the game', charts: [['bar']] },
    { title: 'When you pick talents', charts: [['bar']] },
    { title: 'Ability usage', charts: [['list']], numbers: true },
  ] },
  sessions: { stats: 4, panels: [
    { title: 'Do you play worse the longer you play?', charts: [['bar', 'bar']] },
    { title: 'After a win or a loss' },
    { title: 'When you play', charts: [['bar', 'bar']] },
    { title: 'Game length', charts: [['bar']], numbers: true },
    { title: 'Disconnects', stats: 4 },
  ] },
  coaching: { panels: [
    { title: 'Coaching (experimental)', bubble: true },
    { title: 'Your last game', table: 14 },
    { title: 'Are you improving?' },
    { title: 'All signals', table: 14 },
  ] },
  stacks: { panels: [
    { title: 'Party (experimental)', bubble: true },
    { title: 'Against enemy parties', charts: [['bar']], numbers: true },
    { title: 'Party advantage', charts: [['bar']] },
    { title: 'Your party size', charts: [['bar']], numbers: true },
    { title: 'How teams beat bigger parties', table: 11 },
  ] },
  games: { stats: 3, panels: [
    { title: 'Processed games', table: 10 },
  ] },
};

export default {
  name: 'AnalyticsSkeleton',
  props: {
    tab: { type: String, required: true },
    // One map is shown (a map filter or one match): the map tabs draw that map, not the map tiles
    mapPicked: Boolean,
    // On the dashboard, whose cards have no message tab
    hideMessage: Boolean,
  },
  data() {
    return {
      // Hidden under its grey block, so it only sets the line's length
      subtitlePlaceholder: 'Loading the numbers for this section of your games.',
    };
  },
  computed: {
    layout() {
      if (this.mapPicked && this.tab === 'deaths') {
        return { ...LAYOUTS.deaths, panels: [{ title: 'Where you die', deathMap: true }, ...LAYOUTS.deaths.panels.slice(1)] };
      }
      if (this.mapPicked && this.tab === 'map') {
        return { stats: 3, panels: [{ title: 'Where you are on the map', heatmaps: true }, { title: 'Lane split', charts: [['stack1']] }] };
      }
      return LAYOUTS[this.tab] || { panels: [] };
    },
  },
  methods: {
    // The plot's size as the loaded chart draws it: lower across a whole panel, horizontal bars by their rows
    plotClass(kind, perRow) {
      if (kind === 'stack') return 'h-[8.25rem] rounded';
      if (kind === 'stack1') return 'h-[6.5rem] rounded';
      if (kind === 'list') return 'h-[20rem] rounded';
      return perRow > 1 ? 'w-full aspect-[1.3] md:aspect-[2.5] rounded' : 'w-full aspect-[1.3] md:aspect-[4.5] rounded';
    },
  },
};
</script>
