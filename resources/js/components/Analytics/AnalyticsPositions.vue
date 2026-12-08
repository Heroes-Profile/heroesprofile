<template>
  <div class="flex flex-col gap-6">
    <!-- The answers first (one match is one map, so no map counts). With one map picked, that map's counts instead -->
    <div :class="['grid gap-4', game ? 'grid-cols-1' : onePicked ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-2 md:grid-cols-3']">
      <template v-if="onePicked">
        <!-- The map shown; click its name to switch to another of your maps, as the Player Map page's switcher -->
        <stat-box :inline="true" class="!m-0 !min-w-0" :title="'Map'" :value="mapName(selectedMap)">
          <template #value>
            <hero-heading-select type="map" :heroes="mapOptions" :value="mapKey(selectedMap)" textclass="text-[1.75rem] font-bold leading-normal text-header"
              @hero-changed="name => name !== mapKey(selectedMap) && $emit('pick-map', name)"
            ></hero-heading-select>
          </template>
        </stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0" :title="'Positions recorded'" :value="(positionCounts[selectedMap] || 0).toLocaleString('en-US')"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0" :title="'Clicks recorded'" :value="clickCount.toLocaleString('en-US')"></stat-box>
      </template>
      <template v-else-if="!game">
        <stat-box :inline="true" class="!m-0 !min-w-0" :title="'Most Played Map'" :value="mapsPlayed.length ? mapName(mapsPlayed[0]) : '-'"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0" :title="'Maps with Positions'" :value="mapsPlayed.length"></stat-box>
      </template>
      <!-- The lane thirds need one map's layout; across all maps, which base you played from instead -->
      <stat-box v-if="selectedMap !== null" :inline="true" class="!m-0 !min-w-0" :title="'Most Time In'" :value="mainLane ? mainLane.label + ' (' + pct(mainLane.value) + ')' : '-'"></stat-box>
      <stat-box v-else :inline="true" class="!m-0 !min-w-0" :title="'Left / Right Base'" :value="baseSplit ? pct(baseSplit.left) + ' / ' + pct(baseSplit.right) : '-'"></stat-box>
    </div>

    <!-- Heatmaps -->
    <analytics-heading :title="'Where you are on the map'" :takeaway="mapTakeaway">
      <!-- Back from a map picked from the tiles; the Map filter is left as it was -->
      <template v-if="tabMap" #right>
        <button type="button" class="inline-flex items-center text-sm text-lteal link-back" @click="$emit('pick-map', null)">{{ $t('All maps') }}</button>
      </template>
      <template #info>
        {{ $t("Two heatmaps of your games on the selected map. A replay only records your hero's real position every several seconds, plus the spots where you died or picked up a regen globe. Most other recorded points are estimates: the spot you clicked to move or aim an ability. The first map uses only real positions, so it shows where your hero actually was. The second uses only the click targets. Each side of the map has its own heatmaps, since you start in a different base. With no single map in the filter, pick one from the map tiles.") }}
      </template>
      <analytics-map-list v-if="selectedMap === null" :count-text="n => $t(':count games', { count: n })" :badge="$t('Most Played')" :highlight="false" :rows="positionsByMap" :prompt="$t('Pick a map to see where you are on it. Everything on this tab then shows that map only.')" :pickable="pickableMaps" @pick="$emit('pick-map', $event)"></analytics-map-list>
      <template v-else>
        <p v-if="(selectedMaps || []).length > 1" class="text-sm text-subtext">{{ $t('Showing :mapname, your most played of the maps you picked.', { mapname: mapName(selectedMap) }) }}</p>
        <div class="flex">
          <tab-button :key="teamOptions.map(o => o.key).join()" :tabs="teamOptions.map(o => ({ key: String(o.key), text: o.label }))" :dark="true" :overridedefaultside="String(team)" :ignoreclick="true" @tab-click="team = Number($event)"></tab-button>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
          <div class="bg-surface-1 rounded-control p-4 min-w-0">
            <h4 class="text-sm font-semibold mb-3 flex items-center gap-2">
              {{ $t('Where you stand') }}
              <round-image class="text-xs" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                <div class="text-sm p-2 text-left">{{ $t('Each square is 4 by 4 map units; brighter means more real positions recorded there across your games. Real positions are sparse, so quick stretches like walking between lanes show up less.') }}</div>
              </round-image>
            </h4>
            <analytics-map-view :map-name="mapKey(selectedMap)" :layout="layout" :heatmap="cells"></analytics-map-view>
          </div>
          <div class="bg-surface-1 rounded-control p-4 min-w-0">
            <h4 class="text-sm font-semibold mb-3 flex items-center gap-2">
              {{ $t('Where you click') }}
              <round-image class="text-xs" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                <div class="text-sm p-2 text-left">{{ $t('Built only from estimated points: the target spots of your move and ability orders, at most one per second. It shows where you send your hero and aim, not where your hero stood.') }}</div>
              </round-image>
            </h4>
            <analytics-map-view :map-name="mapKey(selectedMap)" :layout="layout" :heatmap="clickCells" heat-color="#f2b134" :heat-labels="[$t('Fewer clicks'), $t('Most clicks')]" :heat-count-text="n => $t(':count clicks', { count: n })"></analytics-map-view>
          </div>
        </div>
      </template>
    </analytics-heading>

    <!-- Rough lane split: the map's height cut into thirds -->
    <analytics-heading v-if="selectedMap !== null" :title="'Lane split'" :takeaway="laneTakeaway">
      <template #info>
        {{ $t("Share of your real positions in each third of the selected map, on the selected side. The map is cut into three equal horizontal bands between its highest and lowest structures and camps. The bands don't follow the real lane paths, so treat this as a rough guide on three-lane maps.") }}
      </template>
      <multi-series-chart type="bar" :horizontal="true" :stacked="true" :min="0" :max="100" format="percent" :labels="['You']" :title="'Share of your time in each third'" :series="laneSplit"></multi-series-chart>
    </analytics-heading>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsPositions',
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
      team: 0,
    };
  },
  methods: {
    // Your games on a map (map_games)
    gamesOn(id) {
      const row = (this.data.map_games || []).find(r => Number(r.game_map) === id);
      return row ? Number(row.games) : 0;
    },
    // Which team's base is on the left of a map, from its structures; null when it can't tell
    leftTeamOn(id) {
      const avgX = team => {
        const xs = (this.data.layout || []).filter(l => l.game_map === id && l.team === team && (l.kind === 'town' || l.kind === 'building')).map(l => l.x);
        return xs.length ? xs.reduce((sum, x) => sum + x, 0) / xs.length : null;
      };
      const [a, b] = [avgX(0), avgX(1)];
      if (a === null || b === null || a === b) return null;
      return a < b ? 0 : 1;
    },
  },
  computed: {
    // Across every map: the share of your real positions from the left base and from the right
    baseSplit() {
      let left = 0;
      let total = 0;
      this.data.heatmap.filter(c => !c.est).forEach(c => {
        const leftTeam = this.leftTeamOn(c.game_map);
        if (leftTeam === null) return;
        total += c.n;
        if (c.team === leftTeam) left += c.n;
      });
      if (!total) return null;
      const share = this.round((100 * left) / total, 1);
      return { left: share, right: this.round(100 - share, 1) };
    },
    positionCounts() {
      const counts = {};
      this.data.heatmap.filter(c => !c.est).forEach(c => {
        counts[c.game_map] = (counts[c.game_map] || 0) + c.n;
      });
      return counts;
    },
    // Maps with positions, most games first (then most positions)
    mapsPlayed() {
      return Object.keys(this.positionCounts).map(Number)
        .sort((a, b) => this.gamesOn(b) - this.gamesOn(a) || this.positionCounts[b] - this.positionCounts[a]);
    },
    // The page is filtered to exactly one map
    onePicked() {
      return !this.game && (this.selectedMaps || []).length === 1;
    },
    // Your maps with positions, for the Map card's switcher
    mapOptions() {
      // English names, as the switcher matches and emits them; it shows them in the site language
      return this.mapsPlayed.filter(id => this.mapKey(id))
        .map(id => ({ code: this.mapKey(id), name: this.mapKey(id) }))
        .sort((a, b) => this.mapName(this.mapId(a.name)).localeCompare(this.mapName(this.mapId(b.name))));
    },
    clickCount() {
      return this.data.heatmap.filter(c => c.game_map === this.selectedMap && c.est).reduce((sum, c) => sum + c.n, 0);
    },
    positionsByMap() {
      return this.mapsPlayed.filter(id => this.mapKey(id)).map(id => ({ name: this.mapKey(id), n: this.gamesOn(id) }));
    },
    // The map the heatmaps draw: one match's own map, the one the page is filtered to, or with several, your most played of them
    selectedMap() {
      if (this.game) return this.game.game_map_id;
      const picked = (this.selectedMaps || []).map(name => this.mapId(name)).filter(id => id !== null);
      if (picked.length === 1) return picked[0];
      if (picked.length > 1) return this.mapsPlayed.find(id => picked.includes(id)) ?? picked[0];
      return null;
    },
    layout() {
      return this.data.layout.filter(l => l.game_map === this.selectedMap);
    },
    // Which team's structures sit on the left, from the map's layout; null if we can't tell
    leftTeam() {
      return this.leftTeamOn(this.selectedMap);
    },
    teamOptions() {
      if (this.leftTeam === null) {
        return [
          { key: 0, label: this.$t('As Team 1') },
          { key: 1, label: this.$t('As Team 2') },
        ];
      }
      return [
        { key: this.leftTeam, label: this.$t('Left base') },
        { key: 1 - this.leftTeam, label: this.$t('Right base') },
      ];
    },
    cells() {
      return this.data.heatmap.filter(c => c.game_map === this.selectedMap && c.team === this.team && !c.est);
    },
    clickCells() {
      return this.data.heatmap.filter(c => c.game_map === this.selectedMap && c.team === this.team && c.est);
    },
    lanes() {
      const ys = this.layout.map(l => l.y);
      const total = this.cells.reduce((sum, c) => sum + c.n, 0);
      if (ys.length === 0 || total === 0) {
        return null;
      }
      const min = Math.min(...ys), max = Math.max(...ys);
      const third = (max - min) / 3;
      const count = test => this.cells.filter(c => test(c.y)).reduce((sum, c) => sum + c.n, 0);
      const pct = n => this.round((100 * n) / total, 1);
      return {
        top: pct(count(y => y >= max - third)),
        middle: pct(count(y => y < max - third && y >= min + third)),
        bottom: pct(count(y => y < min + third)),
      };
    },
    laneSplit() {
      const l = this.lanes || {};
      return [
        { label: this.$t('Top'), data: [l.top ?? null], color: 'teal' },
        { label: this.$t('Middle'), data: [l.middle ?? null], color: 'yellow' },
        { label: this.$t('Bottom'), data: [l.bottom ?? null], color: 'red' },
      ];
    },
    mainLane() {
      if (!this.lanes) return null;
      return [
        { label: this.$t('Top'), value: this.lanes.top },
        { label: this.$t('Middle'), value: this.lanes.middle },
        { label: this.$t('Bottom'), value: this.lanes.bottom },
      ].sort((a, b) => b.value - a.value)[0];
    },
    mapTakeaway() {
      if (this.game) return null;
      // One map (from the filter or the tiles): name it; with several the line below the heading does
      if (this.onePicked && this.selectedMap !== null) return this.$t('Showing :map.', { map: this.mapName(this.selectedMap) });
      if (!this.mapsPlayed.length) return this.$t('No recorded positions yet.');
      if (this.selectedMap !== null || !this.gamesOn(this.mapsPlayed[0])) return null;
      return this.$t('You have played the most games on :map.', { map: this.mapName(this.mapsPlayed[0]) });
    },
    laneTakeaway() {
      if (!this.mainLane) return null;
      const params = { map: this.mapName(this.selectedMap), lane: this.mainLane.label.toLowerCase(), share: this.pct(this.mainLane.value) };
      return this.game
        ? this.$t('On :map you spent most of your time in the :lane third (:share).', params)
        : this.$t('On :map you spend most of your time in the :lane third (:share).', params);
    },
  },
};
</script>
