<template>
  <!-- A hero's talent builds: the talents, how often and how well they're played, and the code to copy -->
  <div class="min-w-0">
  <!-- Phones: a card per build, its talents, numbers and copy button stacked, so nothing has to shrink to fit -->
  <div class="md:hidden flex flex-col gap-2">
    <!-- copyOnly: the talents and numbers side by side where they fit, and just the copy button, not the code -->
    <template v-for="(row, index) in talentbuilddata" :key="index">
    <!-- An ad every 50 builds, as on the leaderboard; only in whichever list is showing, so the ids don't repeat -->
    <dynamic-banner-ad v-if="ads && phone && !patreonUser && index != 0 && index % 50 === 0" :patreon-user="patreonUser" :index="index + 3" :mobile-override="true"></dynamic-banner-ad>
    <div :class="['rounded-control bg-surface-3 p-3 flex gap-3 min-w-0', copyOnly ? 'flex-wrap items-center' : 'flex-col', pickClass(row)]" :data-build-row="index" @click="pick(row, $event)">
      <!-- As wide as all seven talents; the numbers drop below when they don't fit beside them -->
      <div ref="mobiletalents" :class="['min-w-0 overflow-clip', { 'max-w-full': copyOnly }]"><build-code :build="row" :hero="row.hero" show="talents" align="start" :popup-hoverable="false"></build-code></div>
      <!-- Packed to the left, not spread over the card: inside the Global Hero table the card is as wide as the table -->
      <div class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
        <span class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Games') }}</span><span class="font-semibold tabular-nums">{{ getValueLocal(row.games_played) }}</span></span>
        <span class="flex flex-col"><span class="text-xs text-subtext">{{ rawWinRate ? $t('Win rate') : $t('Win chance') }}</span><span class="font-semibold tabular-nums">{{ (Number(row.win_rate) || 0).toFixed(2) }}%</span></span>
        <span v-if="heroWinRate != null" class="flex flex-col"><span class="text-xs text-subtext">{{ $t('vs hero avg') }}</span><span :class="['font-semibold tabular-nums', vsHero(row) >= 0 ? 'text-win' : 'text-loss']">{{ vsHeroText(row) }}</span></span>
        <span v-else class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Confidence') }}</span><span class="tabular-nums text-subtext">{{ confidenceText(row) }}</span></span>
      </div>
      <span v-for="column in extraColumns" :key="column.key" class="text-xs text-subtext">{{ column.label }}: {{ columnText(column, row) }}</span>
      <build-code :build="row" :hero="row.hero" show="code" :align="copyOnly ? 'end' : 'start'" :copy-only="copyOnly" :class="{ 'ml-auto': copyOnly }"></build-code>
    </div>
    </template>
    <p v-if="copyOnly" class="text-xs text-subtext">{{ $t('Tap the copy button to put the build code in your clipboard, then paste it in game chat.') }}</p>
  </div>
  <div id="table-container2" ref="tablecontainer2" class="min-w-0 max-md:hidden">
    <!-- What the columns mean, right-aligned above the table, unless the page shows it in its own header -->
    <div v-if="columnInfo" class="flex justify-end mb-4">
      <talent-builds-column-info :hero-win-rate="heroWinRate" :raw-win-rate="rawWinRate"></talent-builds-column-info>
    </div>
    <table class="w-full rounded-table" ref="responsivetable2">
      <thead>
        <tr>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Build') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ $t('Games') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">
            {{ rawWinRate ? $t('Win rate') : $t('Win chance') }}
          </th>
          <th v-if="heroWinRate != null" class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap" :title="$t('Win chance against the hero\'s win rate in these filters')">{{ $t('vs hero avg') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap" :title="$t('How far the win chance could be off, from how many games it is based on (95% confidence)')">{{ $t('Confidence') }}</th>
          <th v-for="column in extraColumns" :key="column.key" class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ column.label }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ $t('Build code') }}</th>
        </tr>
      </thead>
      <tbody>
        <template v-for="(row, index) in talentbuilddata" :key="index">
        <tr v-if="ads && !phone && !patreonUser && index != 0 && index % 50 === 0">
          <td :colspan="5 + (heroWinRate != null ? 1 : 0) + extraColumns.length">
            <dynamic-banner-ad :patreon-user="patreonUser" :index="index + 3" :mobile-override="true"></dynamic-banner-ad>
          </td>
        </tr>
        <tr :class="pickClass(row)" :data-build-row="index" @click="pick(row, $event)">
          <td class="py-2.5 px-4"><build-code :build="row" :hero="row.hero" show="talents" align="start" :popup-hoverable="false"></build-code></td>
          <td class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ getValueLocal(row.games_played) }}</td>
          <td class="py-2.5 px-4"><stat-bar class="min-w-[9rem]" :value="Number(row.win_rate) || 0" :display-text="(Number(row.win_rate) || 0).toFixed(2)" suffix="%" color="teal"></stat-bar></td>
          <td v-if="heroWinRate != null" :class="['py-2.5 px-4 text-center font-semibold tabular-nums whitespace-nowrap', vsHero(row) >= 0 ? 'text-win' : 'text-loss']">{{ vsHeroText(row) }}</td>
          <td class="py-2.5 px-4 text-center text-subtext tabular-nums whitespace-nowrap">{{ confidenceText(row) }}</td>
          <td v-for="column in extraColumns" :key="column.key" class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ columnText(column, row) }}</td>
          <td class="py-2.5 px-4 text-center"><build-code :build="row" :hero="row.hero" show="code" align="center"></build-code></td>
        </tr>
        </template>
      </tbody>
    </table>
  </div>
  </div>
</template>

<script>
import { layoutMedia, layoutWidth } from '../../../utils/layoutWidth';
import { statFilterLabel } from '../../../utils/statFilterLabel';
import { scaleTableToFit } from '../../../utils/scaleTable';
import { formatStat } from '../../../utils/translate';

export default {
  name: 'GlobalTalentBuildsSection',
  components: {
  },
  props: {
    talentbuilddata: {
      Type: Object|Array
    },
    buildtype: String,
    statfilter: String,
    // Several stat columns, [{ key, label, format }], format a function when it isn't a plain stat; used instead of statfilter when given
    statColumns: { type: Array, default: () => [] },
    talentimages: Array,
    // The hero's win rate in the same filters; with it, each build shows how far above or below it is
    heroWinRate: { type: Number, default: null },
    // Phones: each build's copy button only, without its code
    copyOnly: { type: Boolean, default: false },
    // The "What the columns mean" button above the table; off where the page puts it in its header (Talents)
    columnInfo: { type: Boolean, default: true },
    // Plain win rates of games that reached level 20 (the Talent Builder), labelled Win rate, not Win chance
    rawWinRate: { type: Boolean, default: false },
    // An ad every 50 builds, as on the leaderboard (long lists only: the Talent Builder's combinations)
    ads: { type: Boolean, default: false },
    patreonUser: Boolean,
    // The dashboard: a build is clicked to send it on, and the one sent is outlined
    pickable: { type: Boolean, default: false },
    pickedBuild: { type: Object, default: null },
  },
  emits: ['pick'],
  data() {
    return {
      windowWidth: layoutWidth(),
      // Phones get the cards, larger screens the table; the ads go only in the one that shows
      phone: layoutMedia('(max-width: 767px)').matches,
    };
  },

  mounted() {
    this.fitMobileTalents();
  },
  updated() {
    this.fitMobileTalents();
  },
  computed: {
    extraColumns() {
      if (this.statColumns.length) {
        return this.statColumns;
      }
      return this.statfilter && this.statfilter != 'win_rate' ? [{ key: 'total_filter_type', label: statFilterLabel(this.statfilter), legacy: true }] : [];
    },
  },
  watch: {
  },
  methods: {
    pickClass(row) {
      return this.pickable ? ['cursor-pointer hover:brightness-125', row === this.pickedBuild ? 'outline outline-2 -outline-offset-2 outline-teal' : ''] : null;
    },
    // Not from the copy button
    pick(row, event) {
      if (this.pickable && !event.target.closest('button, a')) {
        this.$emit('pick', row);
      }
    },
    columnText(column, row) {
      const value = row[column.key];
      if (column.format) return column.format(value);
      return column.legacy ? this.getValueLocal(value) : formatStat(value);
    },
    // On the narrowest phones a build's seven talents are wider than its card; shrink that row to fit
    fitMobileTalents() {
      this.$nextTick(() => {
        if (!layoutMedia('(max-width: 767px)').matches) return;
        (this.$refs.mobiletalents || []).forEach(box => scaleTableToFit(box.firstElementChild, box));
      });
    },
    vsHero(row) {
      return (Number(row.win_rate) || 0) - this.heroWinRate;
    },
    vsHeroText(row) {
      const diff = this.vsHero(row);
      return (diff >= 0 ? '+' : '−') + Math.abs(diff).toFixed(2) + '%';
    },
    // The 95% margin of error for a win rate from this many games
    confidenceText(row) {
      // The server's, on the effective game count; worked out from games for results cached before it had one
      if (row.confidence_interval != null) return '±' + Number(row.confidence_interval).toFixed(2) + '%';
      const games = Number(row.games_played) || 0;
      if (!games) return '—';
      const rate = Math.min(1, Math.max(0, (Number(row.win_rate) || 0) / 100));
      return '±' + (1.96 * Math.sqrt((rate * (1 - rate)) / games) * 100).toFixed(2) + '%';
    },
    getValueLocal(value){
      return value ? value.toLocaleString('en-US') : "";
    },
  }
}
</script>