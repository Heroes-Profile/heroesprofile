<template>
  <div class="flex flex-col gap-6">
    <p v-if="!games.length" class="text-center text-gray-light">{{ $t('No games match the current filters.') }}</p>

    <template v-else>
      <!-- The answers first -->
      <div class="flex flex-wrap gap-4">
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Sessions'" :value="sessions.length"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Games per Session'" :value="num(sessions.reduce((sum, s) => sum + s.length, 0) / Math.max(1, sessions.length))"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Win Rate After a Win'" :value="winRate(afterResult(true))"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Win Rate After a Loss'" :value="winRate(afterResult(false))"></stat-box>
      </div>

      <!-- Sessions: does your play drop off the longer you play -->
      <analytics-heading :title="'Do you play worse the longer you play?'" :takeaway="dropTakeaway">
        <template #info>
          {{ $t("A session is a run of games with no break longer than 30 minutes between the end of one game and the start of the next. Sessions are built from all your games, then only the games matching the current filters are counted, at their place in the session. Each point is your 1st, 2nd, 3rd... game of a session; Game 6+ combines every later game. Besides win rate, it shows how you played: deaths, overstaying lost fights and being caught first per 10 minutes of game, time spent dead, and your presence at fights and at your team's objectives. These come from the nightly coaching run, so games processed today join tomorrow. The answer compares your first two games of a session with your 4th game on.") }}
        </template>
        <div class="grid md:grid-cols-2 gap-4">
          <multi-series-chart type="line" format="percent" :min="0" :max="100" :reference="50" :labels="positionLabels" :title="'Win rate and presence by game number in a session'" :series="positionShareSeries"></multi-series-chart>
          <multi-series-chart type="line" format="number" :labels="positionLabels" :title="'Per 10 minutes, by game number in a session'" :series="positionRateSeries"></multi-series-chart>
        </div>
      </analytics-heading>

      <!-- Tilt -->
      <analytics-heading :title="'After a win or a loss'" :takeaway="sessionTakeaway">
        <template #info>
          {{ $t('Win Rate After a Win (or Loss) uses only games whose previous game in the same session was a win (or loss), so the first game of each session is not counted. A low after-a-loss rate can be a sign of tilt.') }}
        </template>
      </analytics-heading>

      <!-- Time of day -->
      <analytics-heading :title="'When you play'" :takeaway="timeTakeaway">
        <template #info>
          {{ $t("Win rate by the hour and weekday each game started, in your browser's local time zone. Time of day is grouped into four-hour blocks.") }}
        </template>
        <div class="grid md:grid-cols-2 gap-4">
          <multi-series-chart type="bar" format="percent" :reference="50" :labels="hourBuckets.map(b => b.label)" :title="'Win rate by time of day'" :series="hourSeries"></multi-series-chart>
          <multi-series-chart type="bar" format="percent" :reference="50" :labels="dayNames" :title="'Win rate by day of week'" :series="daySeries"></multi-series-chart>
        </div>
      </analytics-heading>

      <!-- Game length -->
      <analytics-heading :title="'Game length'" :takeaway="lengthTakeaway">
        <template #info>
          {{ $t('Your win rate on each map split by how long the game lasted. Hover a bar for how many of your games fall in that length range.') }}
        </template>
        <multi-series-chart type="bar" format="percent" :reference="50" :labels="byMap.map(row => mapName(row.map))" :title="'Win rate by game length on each map'" :series="lengthSeries"></multi-series-chart>
        <analytics-numbers>
          <table class="w-full rounded-table">
            <thead>
              <tr><th>{{ $t('Map') }}</th><th>{{ $t('Games') }}</th><th><span class="inline-flex items-center gap-1">{{ $t('Average length') }} <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true"><slot><p class="text-sm p-2 text-left">{{ $t('Mean game length on that map, in minutes and seconds.') }}</p></slot></round-image></span></th><th v-for="b in lengthBuckets" :key="b.label">{{ b.label }}</th></tr>
            </thead>
            <tbody>
              <tr v-for="row in byMap" :key="row.map">
                <td>{{ mapName(row.map) }}</td>
                <td>{{ row.games.length }}</td>
                <td>{{ clock(row.games.reduce((sum, g) => sum + g.length_s, 0) / row.games.length) }}</td>
                <td v-for="b in lengthBuckets" :key="b.label">{{ bucketWinRate(row.games, b) }}</td>
              </tr>
            </tbody>
          </table>
          <p class="mt-2 text-gray-light">{{ $t('The number in brackets is how many of your games fall in that length range; - means none.') }}</p>
        </analytics-numbers>
      </analytics-heading>

      <!-- Disconnects -->
      <analytics-heading :title="'Disconnects'" :takeaway="dcTakeaway">
        <template #info>
          {{ $t('Each box is your win rate in those games, with how many games it covers. A disconnect (DC) is any player leaving more than 30 seconds before the game ended, even if they rejoined later. Leaving in the last 30 seconds is treated as the normal end-of-game exit. "You disconnected" counts games where you disconnected, "a teammate disconnected" games where another player on your team did, and "an enemy disconnected" games where anyone on the enemy team did. A game can count in more than one. No disconnects uses only games where nobody disconnected.') }}
        </template>
        <div class="flex flex-wrap gap-4">
          <!-- Each is your win rate in those games, with how many games beside it -->
          <stat-box :inline="true" :inner="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" title="You DC'd" :value="percent(dc.win_rate_you_dc)" :secondstat="orDash(dc.you_dc_games)" :secondcaption="'games'"></stat-box>
          <stat-box :inline="true" :inner="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" title="Teammate DC'd" :value="percent(dc.win_rate_mate_dc)" :secondstat="orDash(dc.mate_dc_games)" :secondcaption="'games'"></stat-box>
          <stat-box :inline="true" :inner="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" title="Enemy DC'd" :value="percent(dc.win_rate_enemy_dc)" :secondstat="orDash(dc.enemy_dc_games)" :secondcaption="'games'"></stat-box>
          <stat-box :inline="true" :inner="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'No DCs'" :value="percent(dc.win_rate_no_dc)"></stat-box>
        </div>
      </analytics-heading>
    </template>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

const SESSION_BREAK_SECONDS = 30 * 60;
// The drop-off answer compares your first two games of a session with your 4th game on, each side needing this many games
const DROP_MIN_GAMES = 10;
// How you played, by game number in a session: shares averaged per game, counts per 10 minutes of game.
// worse: which way is worse; gap: the change that counts as a drop-off (points for shares, a share of the early value for counts)
const SESSION_MEASURES = [
  { key: 'fight_presence', label: 'Fight presence', kind: 'share', worse: -1, gap: 5, color: 'blue' },
  { key: 'objective_presence', label: 'Objective presence', kind: 'share', worse: -1, gap: 5, color: 'yellow' },
  { key: 'time_dead', label: 'Time dead', kind: 'share', worse: 1, gap: 2, color: 'red' },
  { key: 'deaths', label: 'Deaths', kind: 'rate', worse: 1, gap: 0.15, color: 'red' },
  { key: 'overstay', label: 'Overstaying lost fights', kind: 'rate', worse: 1, gap: 0.2, color: 'yellow' },
  { key: 'caught_first', label: 'Caught first', kind: 'rate', worse: 1, gap: 0.2, color: 'blue' },
];
// Fewest games a bucket needs before a takeaway calls it best or worst
const TAKEAWAY_MIN_GAMES = 5;

export default {
  name: 'AnalyticsSessions',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
  },
  data() {
    return {
      dayNames: [this.$t('Sun'), this.$t('Mon'), this.$t('Tue'), this.$t('Wed'), this.$t('Thu'), this.$t('Fri'), this.$t('Sat')],
      positionLabels: [this.$t('Game 1'), this.$t('Game 2'), this.$t('Game 3'), this.$t('Game 4'), this.$t('Game 5'), this.$t('Game 6+')],
      lengthBuckets: [
        { label: this.$t('Under 15 min'), min: 0, max: 900, color: 'teal' },
        { label: this.$t('15-20 min'), min: 900, max: 1200, color: 'blue' },
        { label: this.$t('20-25 min'), min: 1200, max: 1500, color: 'yellow' },
        { label: this.$t('25+ min'), min: 1500, max: Infinity, color: 'red' },
      ],
      // SESSION_MEASURES' labels in the chosen language
      measureLabels: {
        fight_presence: this.$t('Fight presence'),
        objective_presence: this.$t('Objective presence'),
        time_dead: this.$t('Time dead'),
        deaths: this.$t('Deaths'),
        overstay: this.$t('Overstaying lost fights'),
        caught_first: this.$t('Caught first'),
      },
    };
  },
  computed: {
    // Every game, in order; sessions are built from these so a filter can't split one
    allGames() {
      // game_date is when the game ended, in UTC; date is when it started
      return this.data.games.map(g => {
        const end = new Date(g.game_date + 'Z');
        return { ...g, end, date: new Date(end - g.length_s * 1000), in_filter: g.in_filter !== false && g.in_filter !== 'false' };
      });
    },
    // The games the stats count: the ones matching the filters
    games() {
      return this.allGames.filter(g => g.in_filter);
    },
    // Sessions with at least one filtered game
    sessions() {
      return this.allSessions.filter(s => s.some(g => g.in_filter));
    },
    allSessions() {
      const sessions = [];
      let current = [];
      this.allGames.forEach(game => {
        const previous = current[current.length - 1];
        if (previous && (game.date - previous.end) / 1000 > SESSION_BREAK_SECONDS) {
          sessions.push(current);
          current = [];
        }
        current.push(game);
      });
      if (current.length) {
        sessions.push(current);
      }
      return sessions;
    },
    // Filtered games at each place in a session; the last bucket is 6+
    bySessionPosition() {
      return [0, 1, 2, 3, 4, 5].map(position => {
        const games = this.sessions.flatMap(s => (position < 5 ? (s[position] ? [s[position]] : []) : s.slice(5)));
        return games.filter(g => g.in_filter);
      });
    },
    positionShareSeries() {
      return [
        { label: this.$t('Win rate'), data: this.bySessionPosition.map(games => this.winRatePercent(games)), color: 'teal', n: this.bySessionPosition.map(games => games.length) },
        ...SESSION_MEASURES.filter(m => m.kind === 'share').map(m => this.measureSeries(m)),
      ];
    },
    positionRateSeries() {
      return SESSION_MEASURES.filter(m => m.kind === 'rate').map(m => this.measureSeries(m));
    },
    // Your first two games of a session against your 4th game on: what got worse
    dropTakeaway() {
      const early = this.bySessionPosition.slice(0, 2).flat();
      const late = this.bySessionPosition.slice(3).flat();
      if (early.length < DROP_MIN_GAMES || late.length < DROP_MIN_GAMES) {
        return this.$t('Not enough long sessions yet: this needs :count games from the 4th game of a session on.', { count: DROP_MIN_GAMES });
      }
      const changes = [];
      const winDrop = this.winRatePercent(early) - this.winRatePercent(late);
      if (winDrop >= 5) changes.push(this.$t('win rate :from to :to', { from: this.pct(this.winRatePercent(early)), to: this.pct(this.winRatePercent(late)) }));
      SESSION_MEASURES.forEach(m => {
        const [a, b] = [this.measureValue(early, m), this.measureValue(late, m)];
        if (a === null || b === null) return;
        const change = (b - a) * m.worse;
        if (m.kind === 'share' ? change >= m.gap : a > 0 && change / a >= m.gap) {
          const params = { measure: this.measureLabels[m.key].toLowerCase(), from: this.measureText(a, m), to: this.measureText(b, m) };
          changes.push(m.kind === 'rate' ? this.$t(':measure :from to :to per 10 min', params) : this.$t(':measure :from to :to', params));
        }
      });
      if (!changes.length) return this.$t('No drop-off: from your 4th game of a session on you play about as well as in your first two.');
      return this.$t('From your 4th game of a session on, compared with your first two: :changes.', { changes: changes.join(', ') });
    },
    hourBuckets() {
      return [0, 4, 8, 12, 16, 20].map(start => ({
        label: `${start}:00-${start + 4}:00`,
        games: this.games.filter(g => g.date.getHours() >= start && g.date.getHours() < start + 4),
      }));
    },
    dayBuckets() {
      return this.dayNames.map((label, i) => ({ label, games: this.games.filter(g => g.date.getDay() === i) }));
    },
    hourSeries() {
      return [{ label: this.$t('You'), data: this.hourBuckets.map(b => this.winRatePercent(b.games)), color: 'teal', n: this.hourBuckets.map(b => b.games.length) }];
    },
    daySeries() {
      return [{ label: this.$t('You'), data: this.dayBuckets.map(b => this.winRatePercent(b.games)), color: 'teal', n: this.dayBuckets.map(b => b.games.length) }];
    },
    byMap() {
      const groups = {};
      this.games.forEach(g => {
        (groups[g.game_map] = groups[g.game_map] || []).push(g);
      });
      return Object.entries(groups)
        .map(([map, games]) => ({ map: Number(map), games }))
        .sort((a, b) => b.games.length - a.games.length);
    },
    lengthSeries() {
      return this.lengthBuckets.map(b => {
        const inBucket = this.byMap.map(row => this.inBucket(row.games, b));
        return { label: b.label, data: inBucket.map(games => this.winRatePercent(games)), color: b.color, n: inBucket.map(games => games.length) };
      });
    },
    dc() {
      return (this.data.disconnects || [])[0] || {};
    },
    sessionTakeaway() {
      const after = { win: this.afterResult(true), loss: this.afterResult(false) };
      if (!after.win.length || !after.loss.length) return null;
      const [win, loss] = [this.winRatePercent(after.win), this.winRatePercent(after.loss)];
      const diff = Math.abs(win - loss);
      if (this.round(diff) < 1) return this.$t('You win about as often after a loss (:share) as after a win.', { share: this.pct(loss) });
      const gap = diff.toFixed(1);
      return loss < win
        ? this.$t('You win :share after a loss, :gap points lower than after a win.', { share: this.pct(loss), gap })
        : this.$t('You win :share after a loss, :gap points higher than after a win.', { share: this.pct(loss), gap });
    },
    timeTakeaway() {
      const hour = this.best(this.hourBuckets);
      const day = this.best(this.dayBuckets);
      if (!hour || !day) return null;
      return this.$t('You win most from :hours (:hourShare) and on :day (:dayShare).', { hours: hour.label, hourShare: this.pct(this.winRatePercent(hour.games)), day: day.label, dayShare: this.pct(this.winRatePercent(day.games)) });
    },
    lengthTakeaway() {
      const buckets = this.lengthBuckets.map(b => ({ label: b.label, games: this.inBucket(this.games, b) }));
      const best = this.best(buckets);
      const worst = this.best(buckets, true);
      if (!best || !worst || best === worst) return null;
      return this.$t('Across all maps you win most in :best games (:bestShare) and least in :worst games (:worstShare).', { best: best.label, bestShare: this.pct(this.winRatePercent(best.games)), worst: worst.label, worstShare: this.pct(this.winRatePercent(worst.games)) });
    },
    dcTakeaway() {
      if (!this.dc.mate_dc_games || this.dc.win_rate_no_dc === null || this.dc.win_rate_no_dc === undefined) return null;
      return this.$t('When a teammate disconnects you win :share of games, against :normal when nobody does.', { share: this.percent(this.dc.win_rate_mate_dc), normal: this.percent(this.dc.win_rate_no_dc) });
    },
  },
  methods: {
    // Games at one place in a session that have this measure (the newest wait for the nightly run)
    measureValue(games, m) {
      const used = games.filter(g => g[m.key] !== null && g[m.key] !== undefined);
      if (!used.length) return null;
      if (m.kind === 'share') return (100 * used.reduce((sum, g) => sum + Number(g[m.key]), 0)) / used.length;
      const seconds = used.reduce((sum, g) => sum + Number(g.length_s), 0);
      return seconds ? (600 * used.reduce((sum, g) => sum + Number(g[m.key]), 0)) / seconds : null;
    },
    measureText(value, m) {
      return m.kind === 'share' ? this.pct(value) : this.num(value);
    },
    measureSeries(m) {
      return {
        label: this.measureLabels[m.key],
        data: this.bySessionPosition.map(games => {
          const value = this.measureValue(games, m);
          return value === null ? null : this.round(value, m.kind === 'share' ? 1 : 2);
        }),
        color: m.color,
        dashed: m.kind === 'share',
        n: this.bySessionPosition.map(games => games.filter(g => g[m.key] !== null && g[m.key] !== undefined).length),
      };
    },
    afterResult(won) {
      return this.sessions.flatMap(s => s.slice(1).filter((g, i) => g.in_filter && s[i].winner === won));
    },
    winRatePercent(games) {
      return games.length ? this.round((100 * games.filter(g => g.winner).length) / games.length, 1) : null;
    },
    winRate(games) {
      return games.length ? this.pct(this.winRatePercent(games)) : '-';
    },
    inBucket(games, bucket) {
      return games.filter(g => g.length_s >= bucket.min && g.length_s < bucket.max);
    },
    bucketWinRate(games, bucket) {
      const inBucket = this.inBucket(games, bucket);
      return inBucket.length ? this.winRate(inBucket) + ' (' + inBucket.length + ')' : '-';
    },
    // Highest (or lowest) win rate bucket with enough games to mean something
    best(buckets, lowest = false) {
      const usable = buckets.filter(b => b.games.length >= TAKEAWAY_MIN_GAMES);
      if (!usable.length) return null;
      return usable.reduce((top, b) => {
        const [a, c] = [this.winRatePercent(b.games), this.winRatePercent(top.games)];
        return (lowest ? a < c : a > c) ? b : top;
      });
    },
  },
};
</script>
