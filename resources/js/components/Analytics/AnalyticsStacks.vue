<template>
  <div class="flex flex-col gap-6">
    <analytics-heading :title="'Stacks (experimental)'">
      <template #info>
        {{ $t("How you do with and against premade parties. A team's stack is its biggest party: a team with a duo and three solo players is a 2-stack. Facing a stack means the enemy's biggest party was 3 or more and bigger than your team's. Global numbers come from the global sample under the same filters. Win rate differences are in percentage points (pts): 55% against a global 50% is +5 pts. Games where anyone's party size isn't known yet are left out.") }}
      </template>
      <p v-if="!hasData" class="text-subtext">{{ $t('Party data is still being loaded for your games. Check back soon.') }}</p>
      <analytics-speech-bubble v-else :talking="talking" @done="talking = false">
        <div v-for="(line, index) in summary" :key="index" :class="{ 'mt-1': index > 0 }">
          <span class="font-bold">{{ line.lead }}</span> {{ line.text }}
        </div>
      </analytics-speech-bubble>
    </analytics-heading>
    <template v-if="hasData">

      <!-- Enemy stacks -->
      <analytics-heading :title="'Against enemy stacks'" :takeaway="enemyTakeaway">
        <template #info>
          {{ $t('Win rate by the largest group that queued together on the enemy team; no party means all five queued alone. Global is players in the global sample in the same kind of game, under the same filters. Difference is your win rate minus the global one, in percentage points: positive means you win more than players overall in these games.') }}
        </template>
        <multi-series-chart type="bar" format="percent" :reference="50" :referenceLabel="'50%'" :title="'Win rate against enemy stacks'" :labels="enemyChart.labels" :yLabel="'Win rate'" :series="enemyChart.series"></multi-series-chart>
        <analytics-numbers>
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th>{{ $t("Enemy's biggest party") }}</th>
                <th>{{ $t('Your games') }}</th>
                <th>{{ $t('Your win rate') }}</th>
                <th>{{ $t('Global win rate') }}</th>
                <th>{{ $t('Difference') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in enemyPlayed" :key="row.size">
                <td>{{ partyLabel(row.size, true) }}</td>
                <td>{{ row.you.games }}</td>
                <td>{{ percent(row.you.win_rate) }}</td>
                <td>{{ row.global ? percent(row.global.win_rate) : '-' }}</td>
                <td>{{ difference(row) }}</td>
              </tr>
            </tbody>
          </table>
        </analytics-numbers>
      </analytics-heading>

      <!-- Stack advantage -->
      <analytics-heading :title="'Stack advantage'" :takeaway="advantageTakeaway">
        <template #info>
          {{ $t("Win rate by how much bigger the enemy's biggest party was than your team's. +3 is, say, a 5-stack against your duo; -2 is your 3-stack against an all-solo team. Even means both teams' biggest parties were the same size. Gaps beyond 3 count as ±3.") }}
        </template>
        <multi-series-chart
          type="bar"
          format="percent"
          :title="'Win rate by stack advantage'"
          :reference="50"
          :referenceLabel="'50%'"
          :labels="advantageLabels"
          :xLabel="advantageAxis"
          :yLabel="'Win rate'"
          :series="advantageSeries"
        ></multi-series-chart>
      </analytics-heading>

      <!-- Your party -->
      <analytics-heading :title="'Your party size'" :takeaway="partyTakeaway">
        <template #info>
          {{ $t("The size of the party you queued in yourself, not your team's biggest party. Global compares players who queued in the same size of party. Difference is your win rate minus the global one, in percentage points.") }}
        </template>
        <multi-series-chart type="bar" format="percent" :reference="50" :referenceLabel="'50%'" :title="'Win rate by your party size'" :labels="partyChart.labels" :yLabel="'Win rate'" :series="partyChart.series"></multi-series-chart>
        <analytics-numbers>
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th>{{ $t('You queued') }}</th>
                <th>{{ $t('Your games') }}</th>
                <th>{{ $t('Your win rate') }}</th>
                <th>{{ $t('Global win rate') }}</th>
                <th>{{ $t('Difference') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in partyPlayed" :key="row.size">
                <td>{{ partyLabel(row.size, false) }}</td>
                <td>{{ row.you.games }}</td>
                <td>{{ percent(row.you.win_rate) }}</td>
                <td>{{ row.global ? percent(row.global.win_rate) : '-' }}</td>
                <td>{{ difference(row) }}</td>
              </tr>
            </tbody>
          </table>
        </analytics-numbers>
      </analytics-heading>

      <!-- What winners did -->
      <analytics-heading :title="'How teams beat bigger stacks'" :takeaway="beatTakeaway">
        <template #info>
          {{ $t('Global teams that faced a bigger enemy stack of 3+: how the teams that won played compared with the teams that lost. These are differences in what winning teams did, not proof that each one causes the win. Each number is a team average per player (per game, or a share where shown with %). Difference is how much better the winners were, relative to the losers: winners dying 30% less than losers shows as +30%. Only behaviours where the winners did better are listed, biggest gap first. Confidence: High is a gap of 20%+ with at least 300 winning and 300 losing teams, Medium 10%+ with at least 100 each, Low anything less, so treat it as a hint. The last two columns are your own averages in games facing a stack and in all your other games (including ones where your team had the bigger or equal stack), so you can see where your play slips. The winner and loser columns always use every hero, even with a hero filter, because they need a large sample; your own columns follow the filters.') }}
        </template>
        <scroll-hint-container><table class="w-full rounded-table">
          <thead>
            <tr>
              <th>{{ $t('Suggestion') }}</th>
              <th>{{ $t('Teams that won') }}</th>
              <th>{{ $t('Teams that lost') }}</th>
              <th>{{ $t('Difference') }}</th>
              <th>{{ $t('Confidence') }}</th>
              <th>{{ $t('You vs stacks') }}</th>
              <th>{{ $t('You otherwise') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in suggestions" :key="row.key">
              <td>
                <div>{{ row.advice }}</div>
                <div class="text-sm text-subtext">{{ row.name }}</div>
              </td>
              <td>{{ format(row, row.won) }}</td>
              <td>{{ format(row, row.lost) }}</td>
              <td>{{ (row.relative > 0 ? '+' : '') + round(row.relative * 100, 0) + '%' }}</td>
              <td><span :class="confidenceClass(row.confidence)">{{ $t(row.confidence) }}</span></td>
              <td>{{ mineVs.facing ? format(row, mineVs.facing[row.key]) : '-' }}</td>
              <td>{{ mineVs.other ? format(row, mineVs.other[row.key]) : '-' }}</td>
            </tr>
          </tbody>
        </table></scroll-hint-container>
      </analytics-heading>
    </template>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

// Team behaviours compared between winners and losers against stacks. better: which direction helps.
const METRICS = [
  { key: 'picked_alone', name: 'Deaths with no other death within 15 s, per player', better: 'lower', advice: 'Stay grouped: stacks punish players caught alone.' },
  { key: 'overstay', name: 'Deaths after the team was 2+ deaths behind in a fight, per player', better: 'lower', advice: 'Leave fights that are already lost.' },
  { key: 'caught_first', name: 'Being the first death of a fight, per player', better: 'lower', advice: "Don't be the one caught out first before a fight." },
  { key: 'lost_absent', name: 'Lost fights a player was nowhere near, per player', better: 'lower', advice: "Don't let your team fight a stack without you." },
  { key: 'fight_presence', name: 'Share of fights a player was in or near', better: 'higher', share: true, advice: 'Show up to fights together.' },
  { key: 'objective_presence', name: "Share of the team's camp captures and structure kills a player was there for", better: 'higher', share: true, advice: 'Take objectives and camps as a group.' },
  { key: 'camps', name: 'Camp captures a player was present for', better: 'higher', advice: 'Use camps to keep pace with their coordination.' },
  { key: 'tier_down_fights', name: 'Fights joined a talent tier down, per player', better: 'lower', advice: 'Avoid fighting while they have a talent tier you don’t.' },
  { key: 'bush_deaths', name: 'First or only deaths beside a bush, per player', better: 'lower', advice: "Don't face-check bushes; stacks set up ambushes." },
  { key: 'unmounted_travel', name: 'Share of travel time spent unmounted', better: 'lower', share: true, advice: 'Mount up to rotate faster than they do.' },
  { key: 'deaths', name: 'Deaths per player', better: 'lower', advice: 'Die less: every death gives a stack a free objective window.' },
];

export default {
  name: 'AnalyticsStacks',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
  },
  data() {
    return {
      talking: true,
      advantageLabels: ['-3', '-2', '-1', this.$t('Even'), '+1', '+2', '+3'],
    };
  },
  computed: {
    hasData() {
      return (this.data.enemy_stack || []).some(r => r.who === 'you');
    },
    enemyRows() {
      return [1, 2, 3, 4, 5].map(size => ({
        size,
        you: (this.data.enemy_stack || []).find(r => r.who === 'you' && Number(r.enemy_party) === size),
        global: (this.data.enemy_stack || []).find(r => r.who === 'global' && Number(r.enemy_party) === size),
      }));
    },
    partyRows() {
      return [1, 2, 3, 4, 5].map(size => ({
        size,
        you: (this.data.party_size || []).find(r => r.who === 'you' && Number(r.party) === size),
        global: (this.data.party_size || []).find(r => r.who === 'global' && Number(r.party) === size),
      }));
    },
    // Only party sizes you've played
    enemyPlayed() {
      return this.enemyRows.filter(r => r.you && Number(r.you.games) > 0);
    },
    partyPlayed() {
      return this.partyRows.filter(r => r.you && Number(r.you.games) > 0);
    },
    enemyChart() {
      return this.winRateChart(this.enemyPlayed, true);
    },
    partyChart() {
      return this.winRateChart(this.partyPlayed, false);
    },
    advantageSeries() {
      return [
        { label: this.$t('You'), data: this.advantage('you'), color: 'teal', n: this.advantageGames('you') },
        { label: this.$t('Global'), data: this.advantage('global'), color: 'yellow', n: this.advantageGames('global') },
      ];
    },
    advantageAxis() {
      return this.$t("Enemy's biggest party minus your team's");
    },
    // Where you most out- and under-perform players overall
    enemyTakeaway() {
      const rows = this.enemyPlayed.filter(r => r.global);
      if (!rows.length) return null;
      const gap = r => Number(r.you.win_rate) - Number(r.global.win_rate);
      const worst = rows.reduce((a, b) => (gap(b) < gap(a) ? b : a));
      const best = rows.reduce((a, b) => (gap(b) > gap(a) ? b : a));
      if (best === worst) {
        return this.$t('Against :party you are :difference on players overall.', { party: this.partyLabel(best.size, true).toLowerCase(), difference: this.difference(best) });
      }
      return this.$t('You do best against :best (:bestDifference on players overall) and worst against :worst (:worstDifference).', {
        best: this.partyLabel(best.size, true).toLowerCase(), bestDifference: this.difference(best),
        worst: this.partyLabel(worst.size, true).toLowerCase(), worstDifference: this.difference(worst),
      });
    },
    advantageTakeaway() {
      const bigger = who => {
        const rows = (this.data.advantage || []).filter(r => r.who === who && Number(r.diff) > 0);
        const games = rows.reduce((t, r) => t + Number(r.games), 0);
        return games ? (100 * rows.reduce((t, r) => t + Number(r.games) * Number(r.win_rate), 0)) / games : null;
      };
      const you = bigger('you');
      if (you === null) return null;
      return this.$t('When the enemy has the bigger stack you win :share', { share: this.round(you) + '%' }) + this.versus(you, bigger('global'), '%') + '.';
    },
    partyTakeaway() {
      if (!this.partyPlayed.length) return null;
      const best = this.partyPlayed.reduce((a, b) => (Number(b.you.win_rate) > Number(a.you.win_rate) ? b : a));
      return this.$t('You win most queueing :party (:share over :games games).', { party: this.partyLabel(best.size, false).toLowerCase(), share: this.percent(best.you.win_rate), games: best.you.games });
    },
    beatTakeaway() {
      const top = this.suggestions[0];
      if (!top) return null;
      return this.$t('Across :teams teams, the biggest gap: :advice (:gap).', { teams: this.beatTeams.toLocaleString('en-US'), advice: top.advice.replace(/\.$/, '').toLowerCase(), gap: '+' + this.round(top.relative * 100, 0) + '%' });
    },
    beatTeams() {
      return (this.data.beat_stacks || []).reduce((sum, r) => sum + Number(r.teams), 0);
    },
    // Each behaviour: winners vs losers, relative difference in the helpful direction, and confidence
    // from how big the gap is and how many teams it rests on
    suggestions() {
      const won = (this.data.beat_stacks || []).find(r => Number(r.win) === 1);
      const lost = (this.data.beat_stacks || []).find(r => Number(r.win) === 0);
      if (!won || !lost) {
        return [];
      }
      const teams = Math.min(Number(won.teams), Number(lost.teams));
      return METRICS
        .map(m => {
          const w = Number(won[m.key]);
          const l = Number(lost[m.key]);
          if (!isFinite(w) || !isFinite(l) || l === 0) {
            return null;
          }
          // Positive = the winners were better at it
          const relative = m.better === 'lower' ? (l - w) / l : (w - l) / l;
          const size = Math.abs(relative);
          const confidence = teams >= 300 && size >= 0.2 ? 'High' : teams >= 100 && size >= 0.1 ? 'Medium' : 'Low';
          return { ...m, ...this.metricText[m.key], won: w, lost: l, relative, confidence };
        })
        .filter(r => r && r.relative > 0)
        .sort((a, b) => b.relative - a.relative);
    },
    // METRICS' names and advice in the chosen language
    metricText() {
      return {
        picked_alone: { name: this.$t('Deaths with no other death within 15 s, per player'), advice: this.$t('Stay grouped: stacks punish players caught alone.') },
        overstay: { name: this.$t('Deaths after the team was 2+ deaths behind in a fight, per player'), advice: this.$t('Leave fights that are already lost.') },
        caught_first: { name: this.$t('Being the first death of a fight, per player'), advice: this.$t("Don't be the one caught out first before a fight.") },
        lost_absent: { name: this.$t('Lost fights a player was nowhere near, per player'), advice: this.$t("Don't let your team fight a stack without you.") },
        fight_presence: { name: this.$t('Share of fights a player was in or near'), advice: this.$t('Show up to fights together.') },
        objective_presence: { name: this.$t("Share of the team's camp captures and structure kills a player was there for"), advice: this.$t('Take objectives and camps as a group.') },
        camps: { name: this.$t('Camp captures a player was present for'), advice: this.$t('Use camps to keep pace with their coordination.') },
        tier_down_fights: { name: this.$t('Fights joined a talent tier down, per player'), advice: this.$t('Avoid fighting while they have a talent tier you don’t.') },
        bush_deaths: { name: this.$t('First or only deaths beside a bush, per player'), advice: this.$t("Don't face-check bushes; stacks set up ambushes.") },
        unmounted_travel: { name: this.$t('Share of travel time spent unmounted'), advice: this.$t('Mount up to rotate faster than they do.') },
        deaths: { name: this.$t('Deaths per player'), advice: this.$t('Die less: every death gives a stack a free objective window.') },
      };
    },
    mineVs() {
      const rows = this.data.mine_vs_stacks || [];
      return {
        facing: rows.find(r => r.facing_stack === true || r.facing_stack === 'true' || r.facing_stack === 1),
        other: rows.find(r => r.facing_stack === false || r.facing_stack === 'false' || r.facing_stack === 0),
      };
    },
    summary() {
      const lines = [];
      const facing = this.mineVs.facing;
      const big = this.enemyRows.filter(r => r.size >= 3);
      const sum = (rows, who, f) => rows.reduce((t, r) => t + (r[who] ? f(r[who]) : 0), 0);
      const yourGames = sum(big, 'you', r => Number(r.games));
      const yourWins = sum(big, 'you', r => Number(r.games) * Number(r.win_rate));
      const globalGames = sum(big, 'global', r => Number(r.games));
      const globalWins = sum(big, 'global', r => Number(r.games) * Number(r.win_rate));
      if (yourGames) {
        const you = yourWins / yourGames;
        const global = globalGames ? globalWins / globalGames : null;
        lines.push({
          lead: this.$t('Against stacks of 3+ you win :share.', { share: this.percent(you) }),
          text: global === null ? '' : you >= global
            ? this.$t('Players overall win :share of those games, so you hold up well.', { share: this.percent(global) })
            : this.$t('Players overall win :share of those games, so there is room to improve.', { share: this.percent(global) }),
        });
      } else {
        lines.push({ lead: this.$t('No games against stacks of 3+ yet'), text: this.$t('under these filters.') });
      }
      const top = this.suggestions.filter(s => s.confidence !== 'Low').slice(0, 2);
      if (top.length) {
        lines.push({ lead: this.$t('Teams that beat stacks:'), text: top.map(s => s.advice.replace(/\.$/, '').toLowerCase()).join('; ') + '.' });
      }
      if (facing && top.length) {
        const worst = top.find(s => this.mineVs.other && (s.better === 'lower' ? Number(facing[s.key]) > Number(this.mineVs.other[s.key]) : Number(facing[s.key]) < Number(this.mineVs.other[s.key])));
        if (worst) {
          lines.push({ lead: this.$t('For you:'), text: this.$t('your :measure gets worse against stacks, so start there.', { measure: worst.name.toLowerCase() }) });
        }
      }
      return lines;
    },
  },
  methods: {
    partyLabel(size, enemy) {
      if (size === 1) {
        return enemy ? this.$t('No party (all solo)') : this.$t('Solo');
      }
      return size === 2 ? this.$t('Duo') : this.$t(':size-stack', { size });
    },
    difference(row) {
      if (!row.you || !row.global) {
        return '-';
      }
      const points = (Number(row.you.win_rate) - Number(row.global.win_rate)) * 100;
      return this.$t(':points pts', { points: (points >= 0 ? '+' : '') + this.round(points, 1) });
    },
    winRateChart(rows, enemy) {
      const rate = r => (r ? this.round(Number(r.win_rate) * 100, 1) : null);
      return {
        labels: rows.map(r => this.partyLabel(r.size, enemy)),
        series: [
          { label: this.$t('You'), data: rows.map(r => rate(r.you)), color: 'teal', n: rows.map(r => Number(r.you.games)) },
          { label: this.$t('Global'), data: rows.map(r => rate(r.global)), color: 'yellow', n: rows.map(r => (r.global ? Number(r.global.games) : null)) },
        ],
      };
    },
    advantageGames(who) {
      return [-3, -2, -1, 0, 1, 2, 3].map(diff => {
        const row = (this.data.advantage || []).find(r => r.who === who && Number(r.diff) === diff);
        return row ? Number(row.games) : null;
      });
    },
    advantage(who) {
      return [-3, -2, -1, 0, 1, 2, 3].map(diff => {
        const row = (this.data.advantage || []).find(r => r.who === who && Number(r.diff) === diff);
        return row ? this.round(Number(row.win_rate) * 100, 1) : null;
      });
    },
    format(metric, value) {
      if (value === null || value === undefined || value === '' || isNaN(Number(value))) {
        return '-';
      }
      return metric.share ? this.round(Number(value) * 100, 1) + '%' : this.round(Number(value), 2);
    },
  },
};
</script>
