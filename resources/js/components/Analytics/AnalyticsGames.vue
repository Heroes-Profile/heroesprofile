<template>
  <div class="flex flex-col gap-6">
    <p v-if="data.games.length === 0" class="text-center">{{ $t('No season games match these filters.') }}</p>

    <div v-if="data.games.length" class="flex flex-wrap gap-4">
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Games'" :value="data.games.length.toLocaleString('en-US')"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Wins - Losses'" :value="wins + ' - ' + (data.games.length - wins)"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Win Rate'" :value="share(wins, data.games.length)"></stat-box>
    </div>

    <!-- Same place and size as the Talent Builder's layout toggle -->
    <div v-else class="flex justify-end">
      <span class="flex items-center gap-4">
        <tab-button :tab1text="'Table'" :tab2text="'Compact'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="compact ? 'right' : 'left'"></tab-button>
      </span>
    </div>

    <!-- Same cards and table as Player Match History, chosen by the same setting and toggle -->
    <analytics-heading v-if="data.games.length" :title="'Processed games'" :takeaway="$t('Every season game processed for Analytics that matches the filters. Every other tab is computed from exactly these games.')">
      <div v-if="compact">
        <div>
          <div v-for="game in data.games" :key="game.replayID">
            <game-summary-box :data="game"></game-summary-box>
            <div class="flex justify-end gap-2 mt-1">
              <custom-button
                v-if="isProcessed(game) && (!sample || game.replayID === sampleMatch)"
                :text="'Analyze'"
                :alt="'See every Analytics section for this match'"
                size="small"
                :ignoreclick="true"
                @click="$emit('analyze', game.replayID)"
              ></custom-button>
              <custom-button
                v-if="isProcessed(game) && replayLink(game.replayID)"
                :href="replayLink(game.replayID)"
                :text="'Watch Replay'"
                :alt="'Watch this game in the replay viewer'"
                size="small"
              ></custom-button>
              <custom-button
                v-else-if="!sample"
                :text="processButtonText(game)"
                :alt="'Process this game'"
                size="small"
                color="teal"
                :loading="isQueued(game)"
                :disabled="isQueued(game)"
                :ignoreclick="true"
                @click="process(game)"
              ></custom-button>
            </div>
          </div>
        </div>
      </div>

      <div v-else>
        <div ref="tablecontainer" class="overflow-x-auto">
          <!-- As the Figma's Processed games table: 15px rows, the match ID bold, the result and MMR change in win/loss colours -->
          <table class="w-full text-[0.9375rem] whitespace-nowrap" ref="responsivetable">
            <thead>
              <tr>
                <th class="px-4">{{ $t('Match ID') }}</th>
                <th class="px-4 text-center">{{ $t('Game Date') }}</th>
                <th class="px-4 text-center">{{ $t('Game Type') }}</th>
                <th class="px-4 text-center">{{ $t('Game Map') }}</th>
                <th class="px-4 text-center">{{ $t('Hero') }}</th>
                <th class="px-4 text-center">{{ $t('Result') }}</th>
                <th class="px-4 text-center">{{ $t('Player MMR') }}</th>
                <th class="px-4 text-center">{{ $t('Map MMR') }}</th>
                <th class="px-4">{{ $t('Talents') }}</th>
                <th class="px-4 text-center">{{ $t('Replay') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data.games" :key="row.replayID">
                <td class="px-4 py-3 font-semibold">
                  <a v-if="replayLink(row.replayID)" :href="replayLink(row.replayID)" class="inline-flex items-center link-row">{{ row.replayID }}</a>
                  <template v-else>{{ row.replayID }}</template>
                </td>
                <td class="px-4 py-3 text-center">{{ formatDate(row.game_date) }}</td>
                <td class="px-4 py-3 text-center">{{ row.game_type ? $t(row.game_type.name) : '' }}</td>
                <td class="px-4 py-3 text-center">{{ row.game_map ? $mapName(row.game_map.name) : '' }}</td>
                <td class="px-4 py-3">
                  <span class="flex items-center justify-center gap-2">
                    <hero-image-wrapper :hero="row.hero"></hero-image-wrapper><span class="max-md:hidden">{{ $heroName(row.hero) }}</span>
                  </span>
                </td>
                <td class="px-4 py-3 text-center">
                  <span :class="row.winner == 1 ? 'text-win' : 'text-loss'">{{ row.winner == 1 ? $t('Win') : $t('Loss') }}</span>
                </td>
                <td class="px-4 py-3 text-center">
                  {{ row.player_mmr.toLocaleString('en-US') }}
                  <span v-if="row.player_change !== null" :class="row.player_change >= 0 ? 'text-win' : 'text-loss'">({{ (row.player_change >= 0 ? '+' : '') + Number(row.player_change).toFixed(2) }})</span>
                </td>
                <!-- A game whose MMR is not calculated yet has none -->
                <td class="px-4 py-3 text-center">
                  <template v-if="row.map_mmr !== null && row.map_mmr !== undefined">
                    {{ row.map_mmr.toLocaleString('en-US') }}
                    <span v-if="row.map_change !== null && row.map_change !== undefined" :class="row.map_change >= 0 ? 'text-win' : 'text-loss'">({{ (row.map_change >= 0 ? '+' : '') + Number(row.map_change).toFixed(2) }})</span>
                  </template>
                  <template v-else>-</template>
                </td>
                <td class="px-4 py-3">
                  <div class="flex gap-1 items-center">
                    <template v-for="level in ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty']" :key="level">
                      <talent-image-wrapper v-if="row[level] && row[level] != 0" :talent="row[level]" :size="'small'"></talent-image-wrapper>
                    </template>
                  </div>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center justify-center gap-2">
                    <custom-button
                      v-if="isProcessed(row) && (!sample || row.replayID === sampleMatch)"
                      class="!px-3.5 !py-1.5 !text-[0.8125rem] font-semibold !rounded-lg"
                      :text="'Analyze'"
                      :alt="'See every Analytics section for this match'"
                      size="small"
                      :ignoreclick="true"
                      @click="$emit('analyze', row.replayID)"
                    ></custom-button>
                    <custom-button
                      v-if="isProcessed(row) && replayLink(row.replayID)"
                      class="!px-3.5 !py-1.5 !text-[0.8125rem] font-semibold !rounded-lg"
                      :href="replayLink(row.replayID)"
                      :text="'Watch'"
                      :alt="'Watch this game in the replay viewer'"
                      size="small"
                    ></custom-button>
                    <custom-button
                      v-else-if="!sample"
                      class="!px-3.5 !py-1.5 !text-[0.8125rem] font-semibold !rounded-lg"
                      :text="processButtonText(row)"
                      :alt="'Process this game'"
                      size="small"
                      color="teal"
                      :loading="isQueued(row)"
                      :disabled="isQueued(row)"
                      :ignoreclick="true"
                      @click="process(row)"
                    ></custom-button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </analytics-heading>
  </div>
</template>

<script>
import { formatGameDate } from '../../utils/formatGameDate';
import { scaleTableToFit } from '../../utils/scaleTable';
import Cookies from 'js-cookie';
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsGames',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
    playermatchtablestyle: {
      type: [String, Boolean, Number],
    },
    authenticated: Boolean,
    // The public sample: nothing to process, and only its one game has a replay
    sample: Boolean,
    // The sample's one match that has an Analyze view, if it was captured
    sampleMatch: { type: Number, default: null },
    replayLink: { type: Function, default: replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
  },
  emits: ['analyze'],
  data() {
    return {
      // replayID: 'queued' while a Process request runs, 'ready' once it's done, 'error' if it failed
      processState: {},
      processTimer: null,
      windowWidth: window.innerWidth,
      compact: this.playermatchtablestyle == 1,
    };
  },
  computed: {
    wins() {
      return this.data.games.filter(g => g.winner == 1).length;
    },
  },
  mounted() {
    this.$nextTick(() => this.scaleTable());
  },
  beforeUnmount() {
    clearInterval(this.processTimer);
  },
  methods: {
    isProcessed(game) {
      return game.processed || this.processState[game.replayID] === 'ready';
    },
    isQueued(game) {
      return this.processState[game.replayID] === 'queued';
    },
    processButtonText(game) {
      const state = this.processState[game.replayID];
      if (state === 'limit') return 'Free limit reached';
      return state === 'queued' ? 'Processing' : state === 'error' ? 'Try again' : 'Process';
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
    // Like the Talent Builder's layout toggle: a cookie for everyone, and the account setting when logged in
    setStyle(side) {
      this.compact = side === 'right';
      Cookies.set('playerhistorytable', this.compact ? '1' : '0', { expires: 365, path: '/' });
      if (this.authenticated) {
        this.$axios.post('/api/v1/profile/save/settings', { playerhistorytable: this.compact }).catch(() => {});
      }
      this.$nextTick(() => this.scaleTable());
    },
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
