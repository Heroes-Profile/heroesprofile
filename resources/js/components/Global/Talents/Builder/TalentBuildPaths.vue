<template>
  <!-- Every build path through the talent tiers: width is games played, colour is win rate -->
  <!-- Opened from the builder's "Alluvial diagram" button. On a dashboard card the talents can be picked, for only the
       paths through them; with Master's paths too, it's how much more often they take each step -->
  <div class="bg-surface rounded-panel p-4 md:p-6 w-0 min-w-full">
    <div class="text-white">
      <div class="flex flex-wrap justify-between gap-2 text-sm mb-2">
        <span v-if="masterPaths">{{ $t('Line width is how far Master players are from everyone') }}</span>
        <span v-else>{{ $t(':count build combinations · line width is games played', { count: shown.length.toLocaleString('en-US') }) }}</span>
        <span v-if="masterPaths" class="flex items-center gap-2">
          <span class="w-3 h-3 rounded" :style="{ background: colours.high }"></span>{{ $t('Master picks it more') }}
          <span class="w-3 h-3 rounded ml-2" :style="{ background: colours.low }"></span>{{ $t('Master picks it less') }}
        </span>
        <span v-else class="flex items-center gap-2">
          <span>-{{ colourRange.toFixed(2) }}%</span>
          <span class="w-24 h-3 rounded" :style="{ background: `linear-gradient(to right, ${colours.low}, ${colours.mid}, ${colours.high})` }"></span>
          <span>+{{ colourRange.toFixed(2) }}%</span>
          <span>{{ $t('vs builds that reach the same level') }}</span>
        </span>
      </div>
      <!-- The icons and labels keep their size while the lines scale, so on phones the diagram keeps room for them and
           scrolls sideways -->
      <div class="overflow-x-auto">
      <div class="relative w-full min-w-[40rem]" :style="{ aspectRatio: `${width} / ${height}` }">
        <svg class="absolute inset-0 w-full h-full" :viewBox="`0 0 ${width} ${height}`">
          <path v-for="line in lines" :key="line.key" :d="line.d" fill="none" stroke-linecap="round" stroke-opacity="0.7" :stroke="line.colour" :stroke-width="line.width">
            <title v-if="masterPaths">{{ $t('Master :master% · everyone :everyone%', { master: line.share.toFixed(1), everyone: line.everyone.toFixed(1) }) }}</title>
            <title v-else>{{ $t(':rate% win rate · :played games · :versus:versus2% vs average', { rate: line.win_rate.toFixed(2), played: line.games_played.toLocaleString('en-US'), versus: line.versus >= 0 ? '+' : '', versus2: line.versus.toFixed(2) }) }}</title>
          </path>
        </svg>
        <template v-for="(level, column) in levels" :key="level">
          <div class="absolute -translate-x-1/2 text-xs uppercase" :style="{ left: percent(x(column), width), top: 0 }">{{ $t('Level :level', { level: talentLevel(hero, level) }) }}</div>
          <div v-for="(talent, row) in data[level]" :key="talent.talent_id" class="absolute -translate-x-1/2 -translate-y-1/2" :style="{ left: percent(x(column), width), top: percent(y(row), height) }">
            <button v-if="pickable" type="button" :aria-pressed="picks[level] === talent.talent_id ? 'true' : 'false'" :aria-disabled="canPick(level, talent) ? null : 'true'"
              :class="['nodrag nopan block rounded-full border-2', picks[level] === talent.talent_id ? 'border-white' : 'border-transparent', canPick(level, talent) ? '' : 'cursor-not-allowed']"
              @click="canPick(level, talent) && $emit('pick', level, picks[level] === talent.talent_id ? null : talent.talent_id)">
              <talent-image-wrapper :talent="talent" size="small" :class="{ 'opacity-30': !lit.has(talent.talent_id) }"></talent-image-wrapper>
            </button>
            <talent-image-wrapper v-else :talent="talent" size="small"></talent-image-wrapper>
          </div>
        </template>
      </div>
      </div>
    </div>
  </div>
</template>

<script>
import { TALENT_TIERS, talentLevel } from '../../../../utils/talentLevels';
import { pathsThrough, stepDifferences, talentsWithGames } from '../../../../utils/talentPaths';

export default {
  name: 'TalentBuildPaths',
  props: {
    data: Object,
    paths: Array,
    hero: Object,
    pickable: { type: Boolean, default: false },
    // { level: talent_id }: only the paths through these are drawn
    picks: { type: Object, default: () => ({}) },
    // Paths (or steps, against Master) with fewer games are hidden
    minGames: { type: Number, default: 0 },
    masterPaths: { type: Array, default: null },
  },
  // pick: a level and its talent_id, null to unpick
  emits: ['pick'],
  data() {
    return {
      levels: TALENT_TIERS,
      columnWidth: 160,
      rowHeight: 80,
      headerHeight: 30,
      maxStroke: 20,
      // Each path's win rate is pulled toward its level's average as if it had this many extra games
      pullGames: 25,
      // Share of games whose paths fall inside the full red-to-teal range
      colourCoverage: 0.9,
      colours: { low: '#b33616', mid: '#777777', high: '#008b8b' },
    };
  },
  computed: {
    playedEnough() {
      return this.masterPaths ? this.paths : this.paths.filter(path => path.games_played >= this.minGames);
    },
    shown() {
      return pathsThrough(this.playedEnough, this.picks);
    },
    withGames() {
      return talentsWithGames(this.playedEnough, this.picks);
    },
    // The talents a drawn path goes through
    lit() {
      return new Set(this.shown.flatMap(path => path.talents));
    },
    width() {
      return this.levels.length * this.columnWidth;
    },
    height() {
      const rows = Math.max(...this.levels.map(level => (this.data[level] || []).length));
      return this.headerHeight + rows * this.rowHeight;
    },
    // Where each talent's icon sits, by talent id
    points() {
      const points = {};
      this.levels.forEach((level, column) => (this.data[level] || []).forEach((talent, row) => {
        points[talent.talent_id] = { x: this.x(column), y: this.y(row) };
      }));
      return points;
    },
    // Games that reach later levels win more, so each path is compared with the paths that ended at the same level
    averages() {
      const totals = {};
      this.paths.forEach(path => {
        const end = path.talents.length;
        totals[end] = totals[end] || { games: 0, wins: 0 };
        totals[end].games += path.games_played;
        totals[end].wins += path.games_played * path.win_rate / 100;
      });
      const averages = {};
      Object.keys(totals).forEach(end => {
        averages[end] = totals[end].games ? totals[end].wins / totals[end].games * 100 : 50;
      });
      return averages;
    },
    // Each path's pulled win rate minus its level's average
    versus() {
      return this.paths.map(path => {
        const average = this.averages[path.talents.length];
        const wins = path.games_played * path.win_rate / 100;
        return (wins + this.pullGames * average / 100) / (path.games_played + this.pullGames) * 100 - average;
      });
    },
    // How far from average the full red or teal starts, so most games' paths spread across the scale
    colourRange() {
      const spread = this.paths
        .map((path, i) => ({ distance: Math.abs(this.versus[i]), games: path.games_played }))
        .sort((a, b) => a.distance - b.distance);
      const total = spread.reduce((sum, entry) => sum + entry.games, 0);
      let counted = 0;
      for (const entry of spread) {
        counted += entry.games;
        if (counted >= total * this.colourCoverage) {
          return Math.max(entry.distance, 0.5);
        }
      }
      return 0.5;
    },
    lines() {
      return this.masterPaths ? this.differenceLines : this.pathLines;
    },
    differenceLines() {
      const steps = stepDifferences(this.shown, pathsThrough(this.masterPaths, this.picks), this.minGames);
      const most = Math.max(...steps.map(step => Math.abs(step.difference)), 1);
      return steps
        .map(step => ({
          ...step,
          d: this.curve(this.stops(step.talents)),
          width: Math.max(Math.abs(step.difference) / most * this.maxStroke, 0.5),
          colour: step.difference < 0 ? this.colours.low : this.colours.high,
        }))
        .filter(line => line.d)
        .sort((a, b) => a.width - b.width);
    },
    pathLines() {
      const maxGames = Math.max(...this.shown.map(path => path.games_played), 1);
      const shown = new Set(this.shown);
      return this.paths
        .map((path, i) => {
          if (!shown.has(path)) {
            return {};
          }
          return {
            key: path.talents.join('-'),
            d: this.curve(this.stops(path.talents)),
            width: Math.max(Math.sqrt(path.games_played / maxGames) * this.maxStroke, 0.5),
            colour: this.colour(this.versus[i]),
            games_played: path.games_played,
            win_rate: path.win_rate,
            versus: this.versus[i],
          };
        })
        .filter(line => line.d)
        // Most played drawn last, so they sit on top
        .sort((a, b) => a.games_played - b.games_played);
    },
  },
  methods: {
    talentLevel,
    canPick(level, talent) {
      return this.picks[level] === talent.talent_id || this.withGames.has(talent.talent_id);
    },
    // Where a path's talents are, up to the first one no longer in the game
    stops(ids) {
      const stops = ids.map(id => this.points[id]);
      const gone = stops.findIndex(stop => !stop);
      return gone === -1 ? stops : stops.slice(0, gone);
    },
    x(column) {
      return (column + 0.5) * this.columnWidth;
    },
    y(row) {
      return this.headerHeight + (row + 0.5) * this.rowHeight;
    },
    percent(value, total) {
      return `${value / total * 100}%`;
    },
    // Smooth S-curves between each tier's talent
    curve(stops) {
      if (stops.length < 2) {
        return null;
      }
      let d = `M ${stops[0].x} ${stops[0].y}`;
      for (let i = 1; i < stops.length; i++) {
        const mid = (stops[i - 1].x + stops[i].x) / 2;
        d += ` C ${mid} ${stops[i - 1].y}, ${mid} ${stops[i].y}, ${stops[i].x} ${stops[i].y}`;
      }
      return d;
    },
    colour(versus) {
      const share = Math.min(Math.max(versus / this.colourRange, -1), 1);
      return share < 0
        ? this.mix(this.colours.mid, this.colours.low, -share)
        : this.mix(this.colours.mid, this.colours.high, share);
    },
    mix(from, to, amount) {
      const channels = hex => [1, 3, 5].map(start => parseInt(hex.slice(start, start + 2), 16));
      const a = channels(from);
      const b = channels(to);
      return `rgb(${a.map((value, i) => Math.round(value + (b[i] - value) * amount)).join(',')})`;
    },
  },
};
</script>
