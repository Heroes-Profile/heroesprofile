<template>
  <div class="flex flex-col gap-6">
    <p v-if="data.games.length === 0" class="text-center">{{ $t('No season games match these filters.') }}</p>

    <div v-if="data.games.length" class="flex flex-wrap gap-4">
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Games'" :value="data.games.length.toLocaleString('en-US')"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Wins - Losses'" :value="wins + ' - ' + (data.games.length - wins)"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Win Rate'" :value="share(wins, data.games.length)"></stat-box>
    </div>

    <!-- Always the Figma's table; the Match picker uses the same one -->
    <analytics-heading v-if="data.games.length" :title="'Processed games'" :takeaway="$t('Every season game that matches the filters. Every other tab is computed from the ones with Analyze and Watch.')">
      <div>
        <analytics-games-table :games="data.games" :replay-link="replayLink">
          <template #actions="{ row }">
            <span v-if="row.processed && (!sample || row.replayID === sampleMatch)" class="relative inline-flex">
              <custom-button
                class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
                :text="'Analyze'"
                :alt="'See every Analytics section for this match'"
                size="small"
                :ignoreclick="true"
                @click="$emit('analyze', row.replayID)"
              ></custom-button>
              <analytics-nightly-warning v-if="row.in_nightly === false"></analytics-nightly-warning>
            </span>
            <custom-button
              v-if="row.processed && replayLink(row.replayID)"
              class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
              :href="replayLink(row.replayID)"
              :text="'Watch'"
              :alt="'Watch this game in the replay viewer'"
              size="small"
            ></custom-button>
          </template>
        </analytics-games-table>
      </div>
    </analytics-heading>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsGames',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
    // The public sample: only its one game has a replay
    sample: Boolean,
    // The sample's one match that has an Analyze view, if it was captured
    sampleMatch: { type: Number, default: null },
    replayLink: { default: () => replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
  },
  emits: ['analyze'],
  computed: {
    wins() {
      return this.data.games.filter(g => g.winner == 1).length;
    },
  },
};
</script>
