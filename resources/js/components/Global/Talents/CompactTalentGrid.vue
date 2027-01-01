<template>
  <!-- Talent stats per level. Vertical: a row per level, the level on the left and a tile per talent. Horizontal (desktop):
       a column per level, as in the Talent Builder. The best win rate on each level is marked BEST -->
  <section v-if="skeleton || tiers.some(tier => tier.talents.length)" class="flex flex-col gap-2" :aria-label="$t('Talent statistics')">
    <!-- Which stat picks each level's Best, then the layout switch (desktop), saved like the Talent Builder's: a cookie,
         and the account setting when logged in. Loading: the same row in grey, so the grid doesn't move down -->
    <div v-if="skeleton" class="flex flex-wrap justify-end items-center gap-x-6 gap-y-2 text-sm">
      <span class="flex items-center gap-2">
        <span class="skeleton-text">{{ $t('Best by') }}</span>
        <div class="relative">
          <tab-button class="invisible" :small="true" :tabs="bestByTabs" aria-hidden="true"></tab-button>
          <skeleton-box class="absolute inset-0"></skeleton-box>
        </div>
      </span>
      <span v-if="!isMobile" class="flex items-center gap-2">
        <span class="skeleton-text">{{ $t('Layout') }}</span>
        <div class="relative">
          <tab-button class="invisible" :small="true" :tabs="layoutTabs" aria-hidden="true"></tab-button>
          <skeleton-box class="absolute inset-0"></skeleton-box>
        </div>
      </span>
    </div>
    <div v-else class="flex flex-wrap justify-end items-center gap-x-6 gap-y-2 text-sm">
      <span class="flex items-center gap-2">{{ $t('Best by') }}<tab-button :small="true" :dark="true" :tabs="bestByTabs" :overridedefaultside="bestBy" :ignoreclick="true" @tab-click="bestBy = $event"></tab-button></span>
      <span v-if="!isMobile" class="flex items-center gap-2">{{ $t('Layout') }}<tab-button :small="true" :dark="true" :tabs="layoutTabs" :overridedefaultside="effectiveStyle" :ignoreclick="true" @tab-click="layoutStyleSelected"></tab-button></span>
    </div>

    <!-- Table (desktop): a row per talent, as the Figma "Builds & Talent Stats — Table" -->
    <!-- One table per level, a gap between them, each with its own header row as on the old design. table-fixed with
         the same column widths, so the columns line up from level to level -->
    <div v-if="table" class="overflow-x-auto flex flex-col gap-4">
      <table v-for="tier in shownTiers" :key="tier.level" class="w-full rounded-table table-fixed min-w-[48rem]">
        <colgroup>
          <col class="w-[34%]">
          <col><col><col><col>
          <col v-for="column in extraColumns" :key="column.key">
        </colgroup>
        <thead>
          <!-- The level as a band across the top, then the column headers, as on the old design -->
          <tr>
            <th :colspan="tableColumns.length" class="py-2 px-4 text-center text-base font-bold leading-5 border-b border-white/20">{{ $t('Level :level', { level: tier.shown }) }}</th>
          </tr>
          <tr>
            <!-- Sortable as the site's other tables: a click (or Enter/Space) sorts every level's table by that column;
                 until then talents keep their in-game order -->
            <th v-for="column in tableColumns" :key="column.key" tabindex="0" :title="column.title || null"
              :class="['py-2 px-4 text-sm leading-4 whitespace-nowrap cursor-pointer', column.key === 'name' ? 'text-left' : 'text-center', { 'bg-teal text-white': sortKey === column.key }]"
              @click="sortTable(column.key)" @keydown.enter.prevent="sortTable(column.key)" @keydown.space.prevent="sortTable(column.key)">
              {{ column.label }}<sort-indicator :column="column.key" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-if="skeleton">
            <tr v-for="talent in tier.count" :key="talent">
              <td class="py-2.5 px-4"><span class="flex items-center gap-3"><skeleton-box class="w-10 h-10 shrink-0"></skeleton-box><span class="text-sm font-semibold skeleton-text">Pressurized Glands</span></span></td>
              <td class="py-2.5 px-4 text-center"><span class="skeleton-text">00.00%</span></td>
              <td v-if="showWinRateChange" class="py-2.5 px-4 text-center"><span class="skeleton-text">▲ +0.00</span></td>
              <td class="py-2.5 px-4 text-center"><span class="skeleton-text">±0.00%</span></td>
              <td class="py-2.5 px-4 text-center"><span class="skeleton-text">00.00%</span></td>
              <td class="py-2.5 px-4 text-center"><span class="skeleton-text">000</span></td>
            </tr>
          </template>
          <tr v-else v-for="talent in sortedTalents(tier.talents)" :key="talent.talentInfo.talent_id">
            <td class="py-2.5 px-4">
              <span class="flex items-center gap-3 min-w-0">
                <talent-image-wrapper class="shrink-0" :talent="talent.talentInfo" :popup-hoverable="true"></talent-image-wrapper>
                <span class="text-sm font-semibold">{{ $talentName(talent.talentInfo) }}</span>
                <span v-if="isBest(talent, tier)" class="rounded px-1.5 py-0.5 text-2xs font-bold uppercase tracking-wider bg-teal/20 text-lteal">{{ $t('Best') }}</span>
              </span>
            </td>
            <!-- The level's best has its Best by stat in teal -->
            <td class="py-2.5 px-4 text-center whitespace-nowrap">
              <span :class="['font-semibold tabular-nums', { 'text-lteal': bestBy === 'win_rate' && isBest(talent, tier) }]">{{ talent.win_rate.toFixed(2) }}%</span>
            </td>
            <!-- The change from the previous patch, its own column as on Hero Stats and Compositions -->
            <td v-if="showWinRateChange" :class="['py-2.5 px-4 text-center whitespace-nowrap tabular-nums', hasChange(talent) ? changeClass(talent) : 'text-subtext']">{{ hasChange(talent) ? changeText(talent) : '-' }}</td>
            <td class="py-2.5 px-4 text-center text-subtext tabular-nums whitespace-nowrap">{{ confidenceText(talent) }}</td>
            <td :class="['py-2.5 px-4 text-center font-semibold tabular-nums whitespace-nowrap', { 'text-lteal': bestBy === 'popularity' && isBest(talent, tier) }]">{{ talent.popularity.toFixed(2) }}%</td>
            <td class="py-2.5 px-4 text-center tabular-nums">{{ formatNumber(talent.games_played) }}</td>
            <td v-for="column in extraColumns" :key="column.key" class="py-2.5 px-4 text-center tabular-nums">{{ column.legacy ? formatNumber(talent[column.key]) : formatStat(talent[column.key]) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Padded, so the scroll box doesn't clip a selected level's ring -->
    <div v-else :class="horizontal ? 'overflow-x-auto p-1 -m-1' : ''">
      <div :class="horizontal ? 'grid grid-cols-[repeat(7,minmax(10rem,1fr))] gap-2 items-start' : 'flex flex-col gap-2'">
        <!-- A click on a level highlights it and fades the others, as on the Party page; a second click, or a click
             anywhere outside that level, undoes it -->
        <div v-for="tier in shownTiers" :key="tier.level" :data-tier-level="tier.level" :class="horizontal ? 'flex flex-col gap-2 min-w-0' : 'grid grid-cols-[4.5rem_minmax(0,1fr)] gap-2'">
          <div v-if="skeleton && horizontal" class="rounded-control bg-surface-1 py-1.5 text-2xs font-bold uppercase tracking-wider text-center text-subtext">{{ $t('Level :level', { level: tier.shown }) }}</div>
          <div v-else-if="skeleton" class="rounded-control bg-surface-1 flex flex-col items-center justify-center py-3">
            <span class="text-2xs font-bold uppercase tracking-wider text-subtext">{{ $t('Level') }}</span>
            <span class="text-2xl font-bold leading-none mt-1">{{ tier.shown }}</span>
          </div>
          <button v-else-if="horizontal" type="button" :class="['relative rounded py-1.5 text-2xs font-bold uppercase tracking-wider text-center transition-[colors,opacity]', focusedLevel === tier.level ? 'bg-teal/20 ring-2 ring-teal text-white' : ['bg-surface-1 text-subtext hover:bg-surface-3', { 'opacity-40': focusedLevel }]]" :aria-pressed="focusedLevel === tier.level" :title="levelTitle(tier)" @click="toggleLevel(tier)">
            {{ $t('Level :level', { level: tier.shown }) }}
          </button>
          <button v-else type="button" :class="['relative rounded flex flex-col items-center justify-center py-3 transition-[colors,opacity]', focusedLevel === tier.level ? 'bg-teal/20 ring-2 ring-teal' : ['bg-surface-1 hover:bg-surface-3', { 'opacity-40': focusedLevel }]]" :aria-pressed="focusedLevel === tier.level" :title="levelTitle(tier)" @click="toggleLevel(tier)">
            <span class="text-2xs font-bold uppercase tracking-wider text-subtext">{{ $t('Level') }}</span>
            <span class="text-2xl font-bold leading-none mt-1">{{ tier.shown }}</span>
          </button>

          <div :class="horizontal ? 'flex flex-col gap-2 min-w-0' : 'grid sm:grid-cols-2 xl:grid-cols-4 gap-2 min-w-0'">
            <!-- Grey on the text itself (inline), not its whole line, so stacked label and value keep the gap real text has -->
            <template v-if="skeleton">
              <div v-for="talent in tier.count" :key="talent" class="rounded-control bg-surface-1 border-2 border-surface-1 p-3 flex flex-col gap-2.5 min-w-0">
                <div class="flex items-center gap-3"><skeleton-box class="w-10 h-10 !rounded-full shrink-0"></skeleton-box><span class="text-sm font-semibold skeleton-text">Pressurized Glands</span></div>
                <div :class="['flex flex-wrap gap-y-2 items-end', horizontal ? 'gap-x-3' : 'gap-x-4']">
                  <span class="flex flex-col"><span class="text-xs"><span class="skeleton-text">Win rate</span></span><span class="text-xl font-bold leading-tight"><span class="skeleton-text">00.00%</span></span></span>
                  <stat-bar :class="[{ 'mb-1.5': !horizontal }, horizontal ? 'basis-full' : 'flex-1 min-w-12']" value="0" display-text="" :hide-value="true"></stat-bar>
                  <span :class="['flex gap-4', horizontal ? 'basis-full justify-between' : 'justify-end ml-auto']">
                    <span :class="['flex flex-col', horizontal ? 'items-start' : 'items-center']"><span class="text-xs"><span class="skeleton-text">Popularity</span></span><span class="font-semibold"><span class="skeleton-text">00.00%</span></span></span>
                    <span class="flex flex-col items-end"><span class="text-xs"><span class="skeleton-text">Games</span></span><span class="font-semibold"><span class="skeleton-text">0,000</span></span></span>
                  </span>
                </div>
              </div>
            </template>
            <div v-else v-for="talent in tier.talents" :key="talent.talentInfo.talent_id"
              :class="['relative rounded-control border-2 p-3 flex flex-col gap-2.5 min-w-0 transition-opacity', isBest(talent, tier) ? 'border-teal bg-surface-1' : 'bg-surface-1 border-surface-1', { 'opacity-25': focusedLevel && focusedLevel !== tier.level }]">
              <div class="flex items-center gap-3 min-w-0">
                <!-- The level's best gets a star on the icon's corner, as the Figma card -->
                <span class="relative shrink-0 flex">
                  <talent-image-wrapper :talent="talent.talentInfo" :popup-hoverable="true"></talent-image-wrapper>
                  <span v-if="isBest(talent, tier)" class="absolute -bottom-1.5 -right-1.5 w-5 h-5 rounded-full bg-teal text-white flex items-center pointer-events-none" :title="$t('Best')"><basil-icon name="star" class="!block !w-full !h-full p-[22%]"></basil-icon></span>
                </span>
                <h3 :class="['text-sm font-semibold min-w-0', horizontal ? 'line-clamp-2 break-words' : 'truncate']">{{ $talentName(talent.talentInfo) }}</h3>
              </div>
              <!-- One line, as the Figma card: the Best by stat first and larger, its bar (teal on the level's best, grey on the
                   rest), then the other stat (centred on its label) and games (right-aligned) at the same small size. Horizontal stacks them: the Best by stat, its bar, then the other stat and games; a narrow column wraps the name to two lines, the change under the stat and games under the other stat.
                   In rows, a card too narrow for all three (phones) moves the other stat and games to a second line on the right -->
              <div :class="['flex flex-wrap gap-y-2 items-end', horizontal ? 'gap-x-3' : 'gap-x-4']">
                <span class="flex flex-col">
                  <span class="text-xs text-subtext">{{ $t(bestBy === 'popularity' ? 'Popularity' : 'Win rate') }}</span>
                  <span :class="horizontal ? 'flex flex-wrap items-baseline gap-x-1.5' : 'whitespace-nowrap'"><span :class="['text-xl font-bold tabular-nums leading-tight', { 'text-lteal': isBest(talent, tier) }]">{{ (bestBy === 'popularity' ? talent.popularity : talent.win_rate).toFixed(2) }}%</span><template v-if="bestBy !== 'popularity'"><span v-if="hasChange(talent)" :class="['text-2xs font-normal tabular-nums whitespace-nowrap', { 'ml-1.5': !horizontal }, changeClass(talent)]">{{ changeText(talent) }}</span></template></span>
                </span>
                <!-- Win rate scaled 25% to 75%, so the usual 45-55% spread shows as a clear difference; 50% fills half -->
                <stat-bar :class="[{ 'mb-1.5': !horizontal }, horizontal ? 'basis-full' : 'flex-1 min-w-12']" :value="bestBy === 'popularity' ? talent.popularity : (talent.win_rate - 25) * 2" display-text="" :color="isBest(talent, tier) ? 'teal' : 'gray-medium'"></stat-bar>
                <span :class="['flex gap-4', horizontal ? 'basis-full flex-wrap gap-y-2 justify-between' : 'justify-end ml-auto']">
                  <span :class="['flex flex-col', horizontal ? 'items-start' : 'items-center']">
                    <span class="text-xs text-subtext">{{ $t(bestBy === 'popularity' ? 'Win rate' : 'Popularity') }}</span>
                    <span v-if="bestBy === 'popularity'" :class="horizontal ? 'flex flex-wrap items-baseline gap-x-1.5' : 'whitespace-nowrap'"><span :class="['font-semibold tabular-nums', talent.win_rate > 50 ? 'text-win' : '']">{{ talent.win_rate.toFixed(2) }}%</span><span v-if="hasChange(talent)" :class="['text-2xs font-normal tabular-nums whitespace-nowrap', { 'ml-1.5': !horizontal }, changeClass(talent)]">{{ changeText(talent) }}</span></span>
                    <span v-else class="font-semibold tabular-nums">{{ talent.popularity.toFixed(2) }}%</span>
                  </span>
                  <span class="flex flex-col items-end">
                    <span class="text-xs text-subtext">{{ $t('Games') }}</span>
                    <span class="font-semibold tabular-nums">{{ formatNumber(talent.games_played) }}</span>
                  </span>
                </span>
              </div>
              <span v-for="column in extraColumns" :key="column.key" class="text-2xs text-subtext">{{ column.label }}: {{ column.legacy ? formatNumber(talent[column.key]) : formatStat(talent[column.key]) }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
  <p v-else class="p-4 text-center text-subtext">{{ $t('No talent statistics match these filters.') }}</p>
</template>

<script>
import { layoutWidth } from '../../../utils/layoutWidth';
import Cookies from 'js-cookie';
import { statFilterLabel } from '../../../utils/statFilterLabel';
import { formatStat } from '../../../utils/translate';
import { TALENT_TIERS, talentLevel } from '../../../utils/talentLevels';

export default {
  name: 'CompactTalentGrid',
  props: {
    talentData: { type: Object, default: () => ({}) },
    // A hero object or name, for heroes whose talents unlock at other levels
    hero: { type: [Object, String], default: null },
    statFilter: { type: String, default: 'win_rate' },
    // Several stat columns, [{ key, label }]; used instead of statFilter when given
    statColumns: { type: Array, default: () => [] },
    // A loading layout: the rows and tiles in grey
    skeleton: { type: Boolean, default: false },
    // The saved layout from the server (account setting or cookie); pages that don't pass it use the cookie
    layoutStyle: { type: String, default: null },
  },
  data() {
    return {
      skeletonTiers: TALENT_TIERS.map(level => ({ level, shown: level, count: level === 10 ? 2 : 3 })),
      focusedLevel: null,
      // The stat that picks each level's Best (and its teal bar)
      bestBy: 'win_rate',
      bestByTabs: [{ key: 'win_rate', text: 'Win rate' }, { key: 'popularity', text: 'Popularity' }],
      layoutTabs: [{ key: 'vertical', text: 'Vertical' }, { key: 'horizontal', text: 'Horizontal' }, { key: 'table', text: 'Table' }],
      localStyle: this.layoutStyle || Cookies.get('talentstatsstyle') || 'table',
      // The table layout's sort; null keeps the in-game order
      sortKey: null,
      sortDir: 'desc',
      isMobile: layoutWidth() < 1024,
    };
  },
  mounted() {
    this.onResize = () => { this.isMobile = layoutWidth() < 1024; };
    window.addEventListener('resize', this.onResize);
    this.onDocumentClick = event => {
      if (this.focusedLevel && !event.target.closest(`[data-tier-level="${this.focusedLevel}"]`)) {
        this.focusedLevel = null;
      }
    };
    document.addEventListener('click', this.onDocumentClick);
  },
  beforeUnmount() {
    window.removeEventListener('resize', this.onResize);
    document.removeEventListener('click', this.onDocumentClick);
  },
  computed: {
    // Phones always get the vertical rows
    effectiveStyle() {
      return this.isMobile ? 'vertical' : this.localStyle;
    },
    horizontal() {
      return this.effectiveStyle === 'horizontal';
    },
    table() {
      return this.effectiveStyle === 'table';
    },
    // A Change column only when there's a previous patch to compare with, as on the other pages
    showWinRateChange() {
      return this.tiers.some(tier => tier.talents.some(talent => this.hasChange(talent)));
    },
    tableColumns() {
      const columns = [
        { key: 'name', label: this.$t('Talent') },
        { key: 'win_rate', label: this.$t('Win rate') },
        ...(this.showWinRateChange ? [{ key: 'win_rate_change', label: this.$t('Change') }] : []),
        { key: 'confidence', label: this.$t('Confidence'), title: this.$t('How far the win rate could be off, from how many games it is based on (95% confidence)') },
        { key: 'popularity', label: this.$t('Popularity') },
        { key: 'games_played', label: this.$t('Games') },
      ];
      return [...columns, ...this.extraColumns];
    },
    extraColumns() {
      if (this.statColumns.length) {
        return this.statColumns;
      }
      return this.statFilter && this.statFilter !== 'win_rate' ? [{ key: 'total_filter_type', label: statFilterLabel(this.statFilter), legacy: true }] : [];
    },
    shownTiers() {
      if (this.skeleton) {
        return this.skeletonTiers;
      }
      return this.tiers;
    },
    tiers() {
      return TALENT_TIERS.map(level => {
        const talents = [...(this.talentData?.[level] || [])].sort((a, b) => a.sort - b.sort);
        // Only current talents compete for the level's best; an old one (no longer in the game, or picked at a tier
        // it has left) is shown greyed but never marked best
        const current = talents.filter(talent => talent.talentInfo?.status !== 'removed');
        return {
          level,
          shown: talentLevel(this.hero, level),
          talents,
          contenders: current.length,
          highestWinRate: Math.max(...current.map(talent => talent.win_rate)),
          highestPopularity: Math.max(...current.map(talent => talent.popularity)),
        };
      });
    },
  },
  methods: {
    formatStat,
    toggleLevel(tier) {
      this.focusedLevel = this.focusedLevel === tier.level ? null : tier.level;
    },
    levelTitle(tier) {
      return this.focusedLevel === tier.level ? this.$t('Show all levels') : this.$t('Show only this level');
    },
    layoutStyleSelected(key) {
      this.localStyle = ['horizontal', 'table'].includes(key) ? key : 'vertical';
      Cookies.set('talentstatsstyle', this.localStyle, { expires: 365, path: '/' });
      this.$saveSettings({ talentstatsstyle: this.localStyle });
    },
    isBest(talent, tier) {
      const highest = this.bestBy === 'popularity' ? tier.highestPopularity : tier.highestWinRate;
      return talent.talentInfo?.status !== 'removed' && talent.games_played > 0 && talent[this.bestBy] === highest && tier.contenders > 1;
    },
    // A click sorts by the column, a second reverses it, and a third goes back to the in-game order
    sortTable(key) {
      const firstDir = key === 'name' ? 'asc' : 'desc';
      if (key !== this.sortKey) {
        this.sortKey = key;
        this.sortDir = firstDir;
      } else if (this.sortDir === firstDir) {
        this.sortDir = firstDir === 'asc' ? 'desc' : 'asc';
      } else {
        this.sortKey = null;
        this.sortDir = 'desc';
      }
    },
    sortedTalents(talents) {
      if (!this.sortKey) {
        return talents;
      }
      const value = talent => this.sortKey === 'name' ? this.$talentName(talent.talentInfo)
        : this.sortKey === 'confidence' ? this.confidenceMargin(talent)
        : Number(talent[this.sortKey]) || 0;
      const direction = this.sortDir === 'asc' ? 1 : -1;
      return [...talents].sort((a, b) => {
        // No change from the previous patch (a new talent): always last, whichever way it's sorted
        if (this.sortKey === 'win_rate_change' && this.hasChange(a) !== this.hasChange(b)) {
          return this.hasChange(a) ? -1 : 1;
        }
        const valueA = value(a);
        const valueB = value(b);
        return (typeof valueA === 'string' ? valueA.localeCompare(valueB) : valueA - valueB) * direction;
      });
    },
    confidenceMargin(talent) {
      const games = Number(talent.games_played) || 0;
      if (!games) return Infinity;
      const rate = Math.min(1, Math.max(0, (Number(talent.win_rate) || 0) / 100));
      return 1.96 * Math.sqrt((rate * (1 - rate)) / games) * 100;
    },
    // The win rate's 95% margin of error from its number of games, as the builds table's Confidence
    confidenceText(talent) {
      const margin = this.confidenceMargin(talent);
      return margin === Infinity ? '—' : '±' + margin.toFixed(2) + '%';
    },
    // The win rate change from the previous patch, shown beside the win rate
    hasChange(talent) {
      return talent.win_rate_change !== null && talent.win_rate_change !== undefined;
    },
    changeText(talent) {
      const change = talent.win_rate_change;
      return change > 0 ? `▲ +${change.toFixed(2)}` : change < 0 ? `▼ ${change.toFixed(2)}` : '0.00';
    },
    changeClass(talent) {
      return talent.win_rate_change > 0 ? 'text-win' : talent.win_rate_change < 0 ? 'text-loss' : 'text-subtext';
    },
    formatNumber(value) {
      return value == null ? '—' : Number(value).toLocaleString('en-US');
    },
  },
};
</script>
