<template>
  <!-- The Processed games table, shared by Match History and the Match picker; each puts its own buttons in the Replay column -->
  <div ref="tablecontainer" class="overflow-x-auto">
    <!-- As the Figma's Processed games table: 15px rows, the match ID bold, the result and MMR change in win/loss colours -->
    <table class="w-full rounded-table text-[0.9375rem] whitespace-nowrap" ref="responsivetable">
      <thead>
        <tr>
          <th class="px-4">{{ $t('Match ID') }}</th>
          <th class="px-4 text-center">{{ $t('Game Date') }}</th>
          <th class="px-4 text-center">{{ $t('Game Type') }}</th>
          <th class="px-4 text-center">{{ $t('Game Map') }}</th>
          <th class="px-4">{{ $t('Hero') }}</th>
          <th class="px-4 text-center">{{ $t('Result') }}</th>
          <th class="px-4 text-center">{{ $t('Player MMR') }}</th>
          <th class="px-4">{{ $t('Talents') }}</th>
          <th class="px-4 text-right">{{ $t('Replay') }}</th>
        </tr>
      </thead>
      <tbody>
        <template v-for="row in games" :key="row.replayID">
        <!-- Still processing: the row fades back and forth between its skeleton and itself until it's in (processing-swap, app.css) -->
        <tr :class="[rowClass(row), { 'processing-swap': pending(row) }]">
          <td class="px-4 py-3 font-semibold">
            <a v-if="replayLink(row.replayID)" :href="replayLink(row.replayID)" class="inline-flex items-center link-row">{{ row.replayID }}</a>
            <span v-else>{{ row.replayID }}</span>
          </td>
          <td class="px-4 py-3 text-center"><span>{{ formatDate(row.game_date) }}</span></td>
          <td class="px-4 py-3 text-center"><span>{{ row.game_type ? $t(row.game_type.name) : '' }}</span></td>
          <td class="px-4 py-3 text-center"><span>{{ row.game_map ? $mapName(row.game_map.name) : '' }}</span></td>
          <td class="px-4 py-3">
            <span class="flex items-center gap-2">
              <hero-image-wrapper :hero="row.hero"></hero-image-wrapper><span class="max-md:hidden">{{ $heroName(row.hero) }}</span>
            </span>
          </td>
          <td class="px-4 py-3 text-center">
            <span :class="row.winner == 1 ? 'text-win' : 'text-loss'">{{ row.winner == 1 ? $t('Win') : $t('Loss') }}</span>
          </td>
          <td class="px-4 py-3 text-center">
            <span>
              {{ row.player_mmr.toLocaleString('en-US') }}
              <span v-if="row.player_change !== null" :class="row.player_change >= 0 ? 'text-win' : 'text-loss'">({{ (row.player_change >= 0 ? '+' : '') + Number(row.player_change).toFixed(2) }})</span>
            </span>
          </td>
          <td class="px-4 py-3">
            <div class="flex gap-1 items-center">
              <template v-for="level in ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty']" :key="level">
                <talent-image-wrapper v-if="row[level] && row[level] != 0" :talent="row[level]" :size="'small'"></talent-image-wrapper>
              </template>
            </div>
          </td>
          <td class="px-4 py-3 processing-keep">
            <div class="flex items-center justify-end gap-2">
              <slot name="actions" :row="row"></slot>
            </div>
          </td>
        </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>

<script>
import { formatGameDate } from '../../utils/formatGameDate';
import { scaleTableToFit } from '../../utils/scaleTable';

export default {
  name: 'AnalyticsGamesTable',
  props: {
    games: Array,
    replayLink: { type: Function, default: replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
    // Rows still processing fade between their skeleton and themselves until they're in
    pending: { type: Function, default: () => false },
    rowClass: { type: Function, default: () => null },
  },
  data() {
    return {
      windowWidth: window.innerWidth,
    };
  },
  mounted() {
    this.$nextTick(() => this.scaleTable());
  },
  methods: {
    // Narrow screens scale the table to fit, as on Match History
    scaleTable() {
      const responsivetable = this.$refs.responsivetable;
      if (responsivetable && this.windowWidth < 1500) {
        scaleTableToFit(responsivetable, this.$refs.tablecontainer);
      }
    },
    formatDate(dateString) {
      return formatGameDate(dateString);
    },
  },
};
</script>
