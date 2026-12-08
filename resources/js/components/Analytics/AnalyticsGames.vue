<template>
  <div class="flex flex-col gap-6">
    <p v-if="data.games.length === 0" class="text-center">{{ $t('No season games match these filters.') }}</p>

    <div v-if="data.games.length" class="flex flex-wrap gap-4">
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Games'" :value="data.games.length.toLocaleString('en-US')"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Wins - Losses'" :value="wins + ' - ' + (data.games.length - wins)"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Win Rate'" :value="share(wins, data.games.length)"></stat-box>
    </div>

    <!-- Always the Figma's table; the Match picker uses the same one -->
    <analytics-heading v-if="data.games.length" :title="'Processed games'" :takeaway="$t('Every season game processed for Analytics that matches the filters. Every other tab is computed from exactly these games.')">
      <div>
        <analytics-games-table :games="data.games" :replay-link="replayLink" :pending="isPending">
          <template #actions="{ row }">
            <span v-if="isProcessed(row) && (!sample || row.replayID === sampleMatch)" class="relative inline-flex">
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
              v-if="isProcessed(row) && replayLink(row.replayID)"
              class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
              :href="replayLink(row.replayID)"
              :text="'Watch'"
              :alt="'Watch this game in the replay viewer'"
              size="small"
            ></custom-button>
            <custom-button
              v-else-if="!sample"
              class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
              :text="isPending(row) ? 'Processing' : processButtonText(row)"
              :alt="'Process this game'"
              size="small"
              color="teal"
              :loading="isPending(row)"
              loading-label="Processing"
              :disabled="isPending(row)"
              :ignoreclick="true"
              @click="process(row)"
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
    // The public sample: nothing to process, and only its one game has a replay
    sample: Boolean,
    // The sample's one match that has an Analyze view, if it was captured
    sampleMatch: { type: Number, default: null },
    replayLink: { default: () => replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
    // Your games are processing, so the ones not in yet are on their way
    processing: Boolean,
  },
  emits: ['analyze'],
  data() {
    return {
      // replayID: 'queued' while a Process request runs, 'ready' once it's done, 'error' if it failed
      processState: {},
      processTimer: null,
    };
  },
  computed: {
    wins() {
      return this.data.games.filter(g => g.winner == 1).length;
    },
  },
  beforeUnmount() {
    clearInterval(this.processTimer);
  },
  methods: {
    isProcessed(game) {
      return game.processed || this.processState[game.replayID] === 'ready';
    },
    isPending(game) {
      return !this.sample && !this.isProcessed(game) && (this.processing || this.isQueued(game));
    },
    isQueued(game) {
      return this.processState[game.replayID] === 'queued';
    },
    processButtonText(game) {
      const state = this.processState[game.replayID];
      if (state === 'limit') return this.$t('Free limit reached');
      return state === 'queued' ? this.$t('Processing') : state === 'error' ? this.$t('Try again') : this.$t('Process');
    },
    async process(game) {
      this.processState = { ...this.processState, [game.replayID]: 'queued' };
      try {
        const response = await this.$axios.post('/Analytics/Match/Single/' + game.replayID + '/Process');
        if (response.data.limit_reached) {
          this.processState = { ...this.processState, [game.replayID]: 'limit' };
          return;
        }
        this.pollProcessing();
      } catch (e) {
        this.processState = { ...this.processState, [game.replayID]: 'error' };
      }
    },
    // One timer for every game being processed; stops when none are left
    pollProcessing() {
      if (this.processTimer) return;
      this.processTimer = setInterval(async () => {
        const queued = Object.keys(this.processState).filter(id => this.processState[id] === 'queued');
        if (!queued.length) {
          clearInterval(this.processTimer);
          this.processTimer = null;
          return;
        }
        for (const id of queued) {
          try {
            const response = await this.$axios.get('/Analytics/Match/Single/' + id + '/Status');
            if (response.data.ready) {
              this.processState = { ...this.processState, [id]: 'ready' };
            }
          } catch (e) {
            // Keep waiting; the next round tries again
          }
        }
      }, 5000);
    },
  },
};
</script>
