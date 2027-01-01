<template>
  <!-- The Processed games table, shared by Match History and the Match picker; each puts its own buttons in the Replay column -->
  <!-- Phones still scroll it sideways, with the arrows -->
  <scroll-hint-container>
  <div ref="tablecontainer">
    <!-- As the Figma's Processed games table: 15px rows, the match ID bold, the result and MMR change in win/loss colours -->
    <table class="w-full rounded-table text-[max(0.9375rem,14px)] max-sm:text-xs whitespace-nowrap" ref="responsivetable">
      <thead>
        <tr>
          <th class="px-4 max-sm:px-1.5">{{ $t('Match ID') }}</th>
          <th class="px-4 max-sm:px-1.5 text-center">{{ $t('Game Date') }}</th>
          <!-- Phones drop Game Type, Game Map, Talents and the MMR column (its change shows beside the result), shorten the
               date and tighten the cells, so the table fits rather than shrinking -->
          <th class="px-4 max-sm:px-1.5 text-center max-sm:hidden">{{ $t('Game Type') }}</th>
          <th class="px-4 max-sm:px-1.5 text-center max-sm:hidden">{{ $t('Map') }}</th>
          <th class="px-4 max-sm:px-1.5">{{ $t('Hero') }}</th>
          <th class="px-4 max-sm:px-1.5 text-center">{{ $t('Result') }}</th>
          <!-- Up to 1666 wide (laptops and phones) the MMR column is left out so the table fits without scrolling; its change
               shows beside the result instead -->
          <th class="px-4 max-sm:px-1.5 text-center max-[1666px]:hidden">{{ $t('Player MMR') }}</th>
          <th class="px-4 max-sm:px-1.5 max-sm:hidden">{{ $t('Talents') }}</th>
          <th class="px-4 max-sm:px-1.5 text-right">{{ $t('Replay') }}</th>
        </tr>
      </thead>
      <tbody>
        <template v-for="row in games" :key="row.replayID">
        <!-- Still processing: the row fades back and forth between its skeleton and itself until it's in (processing-swap, app.css) -->
        <tr :class="[call(rowClass, row), { 'processing-swap': call(pending, row) }]">
          <td class="px-4 max-sm:px-1.5 py-3 font-semibold">
            <a v-if="call(replayLink, row.replayID)" :href="call(replayLink, row.replayID)" class="inline-flex items-center link-row">{{ row.replayID }}</a>
            <span v-else>{{ row.replayID }}</span>
          </td>
          <td class="px-4 max-sm:px-1.5 py-3 text-center"><span class="max-sm:hidden">{{ formatDate(row.game_date) }}</span><span class="sm:hidden">{{ formatDay(row.game_date) }}</span></td>
          <td class="px-4 max-sm:px-1.5 py-3 text-center max-sm:hidden"><span>{{ row.game_type ? $t(row.game_type.name) : '' }}</span></td>
          <td class="px-4 max-sm:px-1.5 py-3 text-center max-sm:hidden"><span>{{ row.game_map ? $mapName(row.game_map.name) : '' }}</span></td>
          <td class="px-4 max-sm:px-1.5 py-3">
            <span class="flex items-center gap-2">
              <hero-image-wrapper :hero="row.hero"></hero-image-wrapper><span class="max-md:hidden">{{ $heroName(row.hero) }}</span>
            </span>
          </td>
          <td class="px-4 max-sm:px-1.5 py-3 text-center">
            <span :class="row.winner == 1 ? 'text-win' : 'text-loss'">{{ row.winner == 1 ? $t('Win') : $t('Loss') }}</span>
            <span v-if="row.player_change !== null" :class="['min-[1667px]:hidden ml-1', row.player_change >= 0 ? 'text-win' : 'text-loss']">{{ (row.player_change >= 0 ? '+' : '') + Number(row.player_change).toFixed(2) }}</span>
          </td>
          <td class="px-4 max-sm:px-1.5 py-3 text-center max-[1666px]:hidden">
            <span v-if="row.player_mmr == null && row.mmr_status === 'pending'" class="text-subtext italic">{{ $t('Pending') }}</span>
            <span v-else-if="row.player_mmr != null">
              {{ row.player_mmr.toLocaleString('en-US') }}
              <span v-if="row.player_change !== null" :class="row.player_change >= 0 ? 'text-win' : 'text-loss'">({{ (row.player_change >= 0 ? '+' : '') + Number(row.player_change).toFixed(2) }})</span>
            </span>
          </td>
          <td class="px-4 max-sm:px-1.5 py-3 max-sm:hidden">
            <div class="flex gap-1 items-center">
              <template v-for="level in ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty']" :key="level">
                <talent-image-wrapper v-if="row[level] && row[level] != 0" :talent="row[level]" :size="'small'"></talent-image-wrapper>
              </template>
            </div>
          </td>
          <td class="px-4 max-sm:px-1.5 py-3 processing-keep">
            <div class="flex items-center justify-end gap-2">
              <slot name="actions" :row="row"></slot>
            </div>
          </td>
        </tr>
        </template>
      </tbody>
    </table>
  </div>
  </scroll-hint-container>
</template>

<script>
import { layoutWidth } from '../../utils/layoutWidth';
import { formatDate, formatGameDate } from '../../utils/formatGameDate';
import { scaleTableToFit } from '../../utils/scaleTable';

export default {
  name: 'AnalyticsGamesTable',
  props: {
    games: Array,
    // Function props have no type and a factory default: with ads, a script swaps the global Function while chunks
    // load, so Vue no longer recognised type: Function and called the default instead of using it (Edge, null rowClass)
    replayLink: { default: () => replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
    // Rows still processing fade between their skeleton and themselves until they're in
    pending: { default: () => () => false },
    rowClass: { default: () => () => null },
  },
  data() {
    return {
      windowWidth: layoutWidth(),
    };
  },
  mounted() {
    this.$nextTick(() => this.scaleTable());
  },
  methods: {
    // A function prop, or nothing when it isn't one: with ads on the page (Edge), a prop's default has arrived as null
    // instead of the function, which crashed the whole table
    call(fn, value) {
      return typeof fn === 'function' ? fn(value) : null;
    },
    // Narrow screens scale the table to fit, as on Match History; phones (under sm, 640px) show fewer columns at full
    // size and scroll instead
    scaleTable() {
      const responsivetable = this.$refs.responsivetable;
      if (responsivetable && this.windowWidth < 1500 && this.windowWidth >= 640) {
        scaleTableToFit(responsivetable, this.$refs.tablecontainer);
      }
    },
    formatDate(dateString) {
      return formatGameDate(dateString);
    },
    // The date alone, for phones
    formatDay(dateString) {
      return formatDate(dateString, { dateStyle: 'short' });
    },
  },
};
</script>
