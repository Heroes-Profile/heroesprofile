<template>
  <div class="flex flex-col gap-6">
    <!-- The answers first -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
      <stat-box :inline="true" class="!m-0 !min-w-0" :title="game ? $t('Deaths') : $t('Deaths per Game')" :value="game ? orDash(deathsPerGame(youTiming)) : num(deathsPerGame(youTiming))" :secondstat="num(deathsPerGame(baseTiming))" :secondcaption="'global'"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0" :title="game ? $t('Deathless') : $t('Deathless Games')" :value="game ? yesNo(youTiming.deathless_share) : percent(youTiming.deathless_share)" :secondstat="percent(baseTiming.deathless_share)" :secondcaption="'global'"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0" :title="'First Death'" :value="clock(youTiming.avg_first_death)" :secondstat="clock(baseTiming.avg_first_death)" :secondcaption="'global'"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0" :title="'On Enemy Half'" :value="share(you.enemy_half, you.deaths)" :secondstat="share(base.enemy_half, base.deaths)" :secondcaption="'global'"></stat-box>
    </div>

    <!-- Death map -->
    <analytics-heading :title="'Where you die'" :takeaway="mapTakeaway">
      <!-- Back from a map picked from the tiles; the Map filter is left as it was -->
      <template v-if="tabMap" #right>
        <button type="button" class="inline-flex items-center text-sm text-lteal link-back" @click="$emit('pick-map', null)">{{ $t('All maps') }}</button>
      </template>
      <template #info>
        {{ $t("Each dot is one of your deaths, at the exact spot the game recorded (not an estimate). Colour shows how many enemy heroes got credit for the kill: 1-2 is a gank, 3 or more is a teamfight, and grey means no hero got credit (minions, towers, mercenaries or bosses). Hover or click a legend entry to pick out just those deaths. You play on both sides across games, so use \"enemy half\" in a dot's hover rather than the structure colours to tell whose side it was.") }}
      </template>
      <template v-if="shownMap !== null">
        <p v-if="(selectedMaps || []).length > 1" class="text-sm text-subtext">{{ $t('Showing :mapname, where you die most of the maps you picked.', { mapname: mapName(shownMap) }) }}</p>
        <analytics-map-view :map-name="mapKey(shownMap)" :layout="layoutFor(shownMap)" :points="deathPoints" :legend="deathLegend"></analytics-map-view>
      </template>
      <analytics-map-list v-else :count-text="n => $t(':count deaths', { count: n })" :badge="$t('Most deaths')" :rows="deathsByMap" :prompt="$t('Pick a map to see where you die on it. Everything on this tab then shows that map only.')" :pickable="pickableMaps" @pick="$emit('pick-map', $event)"></analytics-map-list>
    </analytics-heading>

    <!-- Death context -->
    <analytics-heading :title="'How you die'" :takeaway="contextTakeaway">
      <template #info>
        {{ $t("Who got the kill: Ganked is 1-2 enemy heroes with kill credit, Teamfight is 3 or more, No hero is minions, towers, mercenaries or bosses. Your team's level: your team's level compared with the enemy team's when you died; deaths in the first seconds, before any level is recorded, count in none of them. Each bar is all your deaths, with the global sample under it.") }}
      </template>
      <div class="grid md:grid-cols-2 gap-4">
        <multi-series-chart type="bar" :horizontal="true" :stacked="true" :min="0" :max="100" format="percent" :labels="whos().map(whoLabel)" :title="'Who got the kill'" :series="killerSplit"></multi-series-chart>
        <multi-series-chart type="bar" :horizontal="true" :stacked="true" :min="0" :max="100" format="percent" :labels="whos().map(whoLabel)" :title="levelTitle" :series="levelSplit"></multi-series-chart>
      </div>
    </analytics-heading>

    <!-- Death timing -->
    <analytics-heading :title="'When you die'" :takeaway="timingTakeaway">
      <template #info>
        {{ $t('The first chart is how many times you die per game in each 5-minute window (games with no deaths count as 0). The second is the share of your deaths in each window that happened on the enemy half of the map; a high late-game number usually means overextending. First Death above is the average game time of your first death, counting only games where you died.') }}
      </template>
      <div class="grid md:grid-cols-2 gap-4">
        <multi-series-chart
          type="bar"
          :labels="phaseLabels"
          :title="'Deaths per game'"
          format="decimal2"
          :series="whos().map(w => ({ label: whoLabel(w), data: phases(pick(data.death_timing, w)), color: whoColor(w), n: phaseGames(pick(data.death_timing, w)) }))"
        ></multi-series-chart>
        <multi-series-chart
          type="bar"
          format="percent"
          :labels="phaseLabels"
          :title="'Deaths on the enemy half'"
          :series="whos().map(w => ({ label: whoLabel(w), data: overextension(w), color: whoColor(w) }))"
        ></multi-series-chart>
      </div>
    </analytics-heading>

    <!-- Nemesis -->
    <analytics-heading :title="'Who kills you, and who you kill'" :takeaway="nemesisTakeaway">
      <template #info>
        {{ $t('Kill credit includes assists: every enemy credited with a takedown counts, not just the last hit, so one death in a 5-man fight adds 1 to five different heroes. These lists are yours only; there is no global comparison. Players who hide their profile show as Hidden player.') }}
      </template>
      <div class="grid md:grid-cols-2 gap-4">
        <multi-series-chart type="bar" :horizontal="true" :labels="nemesisChart.labels" :title="'Heroes that kill you most'" :series="nemesisChart.series"></multi-series-chart>
        <multi-series-chart type="bar" :horizontal="true" :labels="victimChart.labels" :title="'Heroes you kill most'" :series="victimChart.series"></multi-series-chart>
      </div>
      <analytics-numbers :label="'Show players, and the full lists'">
        <div class="flex flex-wrap gap-6 justify-center">
          <div v-for="list in nemesisLists" :key="list.title" class="w-[45%] max-md:w-full">
            <h3 class="mb-2">{{ list.title }}</h3>
            <scroll-hint-container><table class="w-full rounded-table">
              <thead><tr><th>{{ list.column }}</th><th>{{ $t('Times') }}</th></tr></thead>
              <tbody>
                <tr v-for="row in list.rows" :key="list.title + row.label">
                  <td>{{ row.label }}</td>
                  <td>{{ row.n }}</td>
                </tr>
              </tbody>
            </table></scroll-hint-container>
          </div>
        </div>
      </analytics-numbers>
    </analytics-heading>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsDeaths',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
    gameMaps: Array,
    // The page's Map filter (map names)
    selectedMaps: { type: Array, default: () => [] },
    // The map picked from this tab's tiles, rather than the Map filter
    tabMap: { type: String, default: null },
    // The maps that can be picked from the tiles; null for all
    pickableMaps: { type: Array, default: null },
  },
  emits: ['pick-map'],
  data() {
    return {
      phaseLabels: [this.$t('0-5 min'), this.$t('5-10 min'), this.$t('10-15 min'), this.$t('15-20 min'), this.$t('20+ min')],
    };
  },
  computed: {
    // The map the death map draws: one match's own map, the one the page is filtered to, or with several, the one you die on most
    shownMap() {
      if (this.game) return this.game.game_map_id;
      const picked = (this.selectedMaps || []).map(name => this.mapId(name)).filter(id => id !== null);
      if (picked.length === 1) return picked[0];
      if (picked.length > 1) return this.mapsWithDeaths.find(id => picked.includes(id)) ?? picked[0];
      return null;
    },
    deathsByMap() {
      const counts = {};
      this.data.death_points.forEach(p => {
        counts[p.game_map] = (counts[p.game_map] || 0) + 1;
      });
      return this.mapsWithDeaths.filter(id => this.mapKey(id)).map(id => ({ name: this.mapKey(id), n: counts[id] }));
    },
    you() {
      return this.pick(this.data.death_context, 'you');
    },
    base() {
      return this.pick(this.data.death_context, 'global');
    },
    youTiming() {
      return this.pick(this.data.death_timing, 'you');
    },
    baseTiming() {
      return this.pick(this.data.death_timing, 'global');
    },
    mapsWithDeaths() {
      const counts = {};
      this.data.death_points.forEach(p => {
        counts[p.game_map] = (counts[p.game_map] || 0) + 1;
      });
      return Object.keys(counts).map(Number).sort((a, b) => counts[b] - counts[a]);
    },
    deathLegend() {
      return [
        { key: 'ganked', label: this.$t('Ganked (1-2 killers)'), color: '#008b8b' },
        { key: 'teamfight', label: this.$t('Teamfight (3+)'), color: '#b33616' },
        { key: 'none', label: this.$t('No hero killer'), color: '#aaa' },
      ];
    },
    deathPoints() {
      return this.data.death_points
        .filter(p => p.game_map === this.shownMap)
        .map(p => {
          const group = p.killers >= 3 ? 'teamfight' : p.killers >= 1 ? 'ganked' : 'none';
          return {
            x: p.x,
            y: p.y,
            group,
            color: this.deathLegend.find(l => l.key === group).color,
            title: p.enemy_half ? this.$t(':time - enemy half', { time: this.clock(p.t_s) }) : this.clock(p.t_s),
          };
        });
    },
    killerSplit() {
      const row = r => [r.ganked, r.teamfight, r.no_hero_killer].map(n => (r.deaths ? this.round((100 * Number(n)) / Number(r.deaths), 1) : null));
      const rows = this.whos().map(w => row(this.pick(this.data.death_context, w)));
      return [
        { label: this.$t('Ganked (1-2)'), data: rows.map(r => r[0]), color: 'teal' },
        { label: this.$t('Teamfight (3+)'), data: rows.map(r => r[1]), color: 'red' },
        { label: this.$t('No hero'), data: rows.map(r => r[2]), color: 'gray' },
      ];
    },
    levelSplit() {
      const row = r => {
        const total = Number(r.level_behind || 0) + Number(r.level_even || 0) + Number(r.level_ahead || 0);
        return [r.level_behind, r.level_even, r.level_ahead].map(n => (total ? this.round((100 * Number(n)) / total, 1) : null));
      };
      const rows = this.whos().map(w => row(this.pick(this.data.death_context, w)));
      return [
        { label: this.$t('Behind'), data: rows.map(r => r[0]), color: 'red' },
        { label: this.$t('Even'), data: rows.map(r => r[1]), color: 'yellow' },
        { label: this.$t('Ahead'), data: rows.map(r => r[2]), color: 'teal' },
      ];
    },
    levelTitle() {
      return this.$t("Your team's level when you died");
    },
    nemesisChart() {
      const rows = (this.data.nemesis_heroes || []).slice(0, 10);
      return { labels: rows.map(r => this.heroName(r.hero_id)), series: [{ label: this.$t('Your deaths'), data: rows.map(r => r.n), color: 'red' }] };
    },
    victimChart() {
      const rows = (this.data.victim_heroes || []).slice(0, 10);
      return { labels: rows.map(r => this.heroName(r.hero_id)), series: [{ label: this.$t('Your kills'), data: rows.map(r => r.n), color: 'teal' }] };
    },
    mapTakeaway() {
      if (this.game) {
        const n = this.deathPoints.length;
        return n ? (n === 1 ? this.$t('You died once this match.') : this.$t('You died :count times this match.', { count: n })) : this.$t('No deaths this match.');
      }
      // One map (from the filter or the tiles): name it; with several the line below the heading does
      if ((this.selectedMaps || []).length === 1 && this.shownMap !== null) return this.$t('Showing :map.', { map: this.mapName(this.shownMap) });
      if (!this.mapsWithDeaths.length) return this.$t('No deaths with a position yet.');
      return this.shownMap === null ? this.$t('You die most on :map.', { map: this.mapName(this.mapsWithDeaths[0]) }) : null;
    },
    contextTakeaway() {
      if (!this.you.deaths) return null;
      const ganked = (100 * Number(this.you.ganked)) / Number(this.you.deaths);
      const global = this.base.deaths ? (100 * Number(this.base.ganked)) / Number(this.base.deaths) : null;
      const share = this.pct(ganked);
      return (this.game
        ? this.$t(':share of your deaths were ganks by 1-2 heroes', { share })
        : this.$t(':share of your deaths are ganks by 1-2 heroes', { share })) + this.versus(ganked, global, '%') + '.';
    },
    timingTakeaway() {
      const you = this.phases(this.youTiming);
      if (!you.some(v => v)) return null;
      const worst = you.indexOf(Math.max(...you));
      const stretch = this.phaseLabels[worst];
      if (this.game) {
        return you[worst] === 1
          ? this.$t('Your deadliest stretch was :stretch (1 death).', { stretch })
          : this.$t('Your deadliest stretch was :stretch (:count deaths).', { stretch, count: you[worst] });
      }
      return this.$t('Your deadliest stretch is :stretch (:count deaths per game).', { stretch, count: this.num(you[worst]) });
    },
    nemesisTakeaway() {
      const top = (this.data.nemesis_heroes || [])[0];
      const victim = (this.data.victim_heroes || [])[0];
      if (!top) return null;
      const hero = this.heroName(top.hero_id);
      if (this.game) {
        const killer = this.$t(':hero killed you most (:count)', { hero, count: top.n });
        return killer + (victim ? this.$t('; you killed :hero most (:count).', { hero: this.heroName(victim.hero_id), count: victim.n }) : '.');
      }
      const killer = this.$t(':hero has killed you most (:count times)', { hero, count: top.n });
      return killer + (victim ? this.$t('; you kill :hero most (:count).', { hero: this.heroName(victim.hero_id), count: victim.n }) : '.');
    },
    nemesisLists() {
      const heroRows = rows => rows.map(r => ({ label: this.heroName(r.hero_id), n: r.n }));
      const playerRows = rows => rows.map(r => ({ label: r.battletag || this.$t('Hidden player'), n: r.n }));
      return [
        { title: this.$t('Heroes that kill you most'), column: this.$t('Hero'), info: this.$t('How many of your deaths this enemy hero got kill credit for, assists included. Top 15.'), rows: heroRows(this.data.nemesis_heroes) },
        { title: this.$t('Heroes you kill most'), column: this.$t('Hero'), info: this.$t('How many times this hero died with you credited for the kill, assists included. Top 15.'), rows: heroRows(this.data.victim_heroes) },
        { title: this.$t('Players that kill you most'), column: this.$t('Player'), info: this.$t('How many of your deaths this player got kill credit for, assists included. Top 10.'), rows: playerRows(this.data.nemesis_players) },
        { title: this.$t('Players you kill most'), column: this.$t('Player'), info: this.$t('How many times this player died with you credited for the kill, assists included. Top 10.'), rows: playerRows(this.data.victim_players) },
      ];
    },
  },
  methods: {
    layoutFor(map) {
      return this.data.layout.filter(l => l.game_map === map);
    },
    deathsPerGame(row) {
      return row.games ? ['p0', 'p1', 'p2', 'p3', 'p4'].reduce((sum, p) => sum + Number(row[p] || 0), 0) : null;
    },
    phaseGames(row) {
      return [0, 1, 2, 3, 4].map(() => row.games ?? null);
    },
    phases(row) {
      return ['p0', 'p1', 'p2', 'p3', 'p4'].map(p => this.round(row[p], 2));
    },
    overextension(who) {
      return [0, 1, 2, 3, 4].map(phase => {
        const row = this.data.overextension.find(r => r.who === who && r.phase === phase);
        return row && row.deaths ? this.round((100 * row.enemy_half) / row.deaths, 1) : null;
      });
    },
  },
};
</script>
