<template>
  <!-- The replay count, which rolls up at the last day's average upload rate; no requests after page load -->
  <!-- Digits shift by % of their 0-9 strip, not em: the root font size scales with the window, and an em shift would roll on resize -->
  <div v-if="tickerCount" class="flex flex-col items-center gap-1">
    <p class="text-2xl font-bold">
      <span class="inline-flex tabular-nums leading-none align-baseline" :aria-label="tickerCount.toLocaleString('en-US')">
        <template v-for="(char, index) in tickerChars" :key="tickerChars.length - index">
          <span v-if="/\d/.test(char)" class="inline-block h-[1em] overflow-hidden" aria-hidden="true">
            <span class="flex flex-col transition-transform duration-500 ease-out" :style="{ transform: `translateY(-${char * 10}%)` }">
              <span v-for="digit in 10" :key="digit" class="h-[1em]">{{ digit - 1 }}</span>
            </span>
          </span>
          <span v-else aria-hidden="true">{{ char }}</span>
        </template>
      </span>
      {{ $t('replays uploaded') }}
    </p>
    <template v-if="latestGame">
      <p v-if="parsingStale" class="bg-red rounded px-4 py-2 text-sm flex items-center gap-2"><i class="fa-solid fa-triangle-exclamation"></i>{{ $t('Replay parsing is currently offline. Latest game played :ago.', { ago: latestGameAgo }) }}</p>
      <p v-else class="text-sm text-subtext">{{ $t('Latest game played :ago', { ago: latestGameAgo }) }}</p>
    </template>
  </div>
</template>

<script>
import moment from 'moment-timezone';
import { timeAgo } from '../utils/formatGameDate';

export default {
  name: 'ReplayTicker',
  props: {
    // { count, rate }: rate is replays per second
    ticker: Object,
    maxreplayid: Number,
    latestgamedate: String,
    // GlobalDataService::PARSING_STALE_MINUTES
    staleMinutes: { type: Number, default: 60 },
  },
  // { latestGame, maxReplayId } after it asked for newer ones
  emits: ['refreshed'],
  data() {
    return {
      tickerStart: Date.now(),
      now: Date.now(),
      tickerTimer: null,
      // The latest game date and replay count, re-fetched before the page says parsing is offline, so a page left
      // open doesn't call it offline just because it hasn't reloaded
      latestGame: this.latestgamedate,
      maxReplayId: this.maxreplayid,
      // Stale on load is the server's own reading; after that, only once a fresh check agrees
      staleConfirmed: true,
      recheckTimer: null,
    };
  },
  mounted() {
    this.tickerTimer = setInterval(() => { this.now = Date.now(); }, 1000);
    // Already offline on load: keep checking so the warning clears once parsing is back
    if (this.latestGame && this.clockStale) {
      this.recheckTimer = setTimeout(() => this.recheckLatestGame(), 5 * 60 * 1000);
    }
  },
  beforeUnmount() {
    clearInterval(this.tickerTimer);
    clearTimeout(this.recheckTimer);
  },
  watch: {
    // The clock passed the stale limit: ask the server before saying parsing is offline
    clockStale(stale) {
      if (stale) {
        this.staleConfirmed = false;
        this.recheckLatestGame();
      }
    },
  },
  computed: {
    tickerCount() {
      if (!this.ticker?.count) {
        return null;
      }
      // Parsing offline: hold at the real count
      if (this.latestGame && this.parsingStale) {
        return this.maxReplayId || this.ticker.count;
      }
      const rate = this.ticker.rate || 0;
      return this.ticker.count + Math.floor(rate * (this.now - this.tickerStart) / 1000);
    },
    tickerChars() {
      return this.tickerCount.toLocaleString('en-US').split('');
    },
    // No new game in that long means the parser has likely stopped
    clockStale() {
      return this.now - moment.tz(this.latestGame, 'Atlantic/Reykjavik').valueOf() > this.staleMinutes * 60 * 1000;
    },
    parsingStale() {
      return this.clockStale && this.staleConfirmed;
    },
    latestGameAgo() {
      // Recomputes with the ticker clock
      this.now;
      return timeAgo(this.latestGame, this.now);
    },
  },
  methods: {
    // Fresh latest game date; still stale means parsing really is offline. While it is, checks again every 5 minutes
    // so the warning clears once replays come in
    async recheckLatestGame() {
      clearTimeout(this.recheckTimer);
      try {
        const response = await this.$axios.post('/api/v1/main/footer/data');
        if (response.data?.latestGameDate) {
          this.latestGame = response.data.latestGameDate;
          this.maxReplayId = response.data.maxReplayID || this.maxReplayId;
          this.$emit('refreshed', { latestGame: this.latestGame, maxReplayId: this.maxReplayId });
        }
      } catch (error) {
        // No answer: go by the clock
      }
      this.now = Date.now();
      this.staleConfirmed = this.clockStale;
      if (this.clockStale) {
        this.recheckTimer = setTimeout(() => this.recheckLatestGame(), 5 * 60 * 1000);
      }
    },
  },
};
</script>
