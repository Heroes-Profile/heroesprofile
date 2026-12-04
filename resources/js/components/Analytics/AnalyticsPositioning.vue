<template>
  <div class="flex flex-col gap-6">
    <p v-if="!rowFor('you', 'all').games" class="text-center text-gray-light mb-8">
      {{ $t('Positioning is worked out overnight, so :appear here the day after :are processed.', { appear: game ? $t('this match appears') : $t('your newest games appear'), are: game ? $t('it is') : $t('they are') }) }}
    </p>

    <template v-else>
      <!-- The answers first -->
      <div class="flex flex-wrap gap-4">
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Lane Time'" :value="percent(rowFor('you', 'all').lane_share)" :secondstat="percent(rowFor('global', 'all').lane_share)" :secondcaption="'global'"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Laning Alone'" :value="percent(rowFor('you', 'all').solo_lane_share)" :secondstat="percent(rowFor('global', 'all').solo_lane_share)" :secondcaption="'global'"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Front Deaths / 10 Min'" :value="orDash(round(fights('you').front_deaths_10, 2))" :secondstat="orDash(round(fights('global').front_deaths_10, 2))" :secondcaption="'global'"></stat-box>
        <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Objective Arrival'" :value="arrival('you')" :secondstat="arrival('global')" :secondcaption="'global'"></stat-box>
      </div>

      <!-- Laning -->
      <analytics-heading :title="'Laning'" :takeaway="laningTakeaway">
        <template #info>
          {{ $t("Laning runs all game, so it is measured across the whole game and split into early (to 10:00), mid (10:00-20:00) and late (20:00 on). It uses the game's exact hero positions only, not estimates, and only your \"open\" time: not in a fight (10 s before its first death to 5 s after its last) and not at base. In a lane means within 8 map units of the lane's minion path. Laning alone means no teammate within 15 units. How far up the lane runs from 0 at your core to 1 at the enemy's, so 0.5 is the middle.") }}
        </template>
        <div class="grid md:grid-cols-2 gap-4">
          <multi-series-chart type="bar" format="percent" :min="0" :max="100" :labels="phaseLabels" :title="'Share of open time in a lane'" :series="phaseSeries('lane_share')"></multi-series-chart>
          <multi-series-chart type="bar" :horizontal="true" :stacked="true" :min="0" :max="100" format="percent" :labels="whos().map(whoLabel)" :title="'Where your open time goes'" :series="timeSplit"></multi-series-chart>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
          <multi-series-chart type="bar" format="percent" :min="0" :max="100" :labels="phaseLabels" :title="'Share of lane time alone'" :series="phaseSeries('solo_lane_share')"></multi-series-chart>
          <multi-series-chart type="bar" format="number" :min="0" :max="1" :reference="0.5" :referenceLabel="'Middle'" :labels="phaseLabels" :title="'How far up the lane (0 your core, 1 theirs)'" :series="phaseSeries('lane_push', 2)"></multi-series-chart>
        </div>
        <analytics-numbers>
          <table class="w-full rounded-table">
            <thead>
              <tr><th>{{ $t('Phase') }}</th><th v-for="w in whos()" :key="w">{{ $t(':wholabel: in lane / at camps / elsewhere', { wholabel: whoLabel(w) }) }}</th></tr>
            </thead>
            <tbody>
              <tr v-for="(phase, i) in phases" :key="phase">
                <td>{{ phaseLabels[i] }}</td>
                <td v-for="w in whos()" :key="w">
                  {{ percent(rowFor(w, phase).lane_share) }} / {{ percent(rowFor(w, phase).camp_share) }} / {{ percent(rowFor(w, phase).away_share) }}
                </td>
              </tr>
            </tbody>
          </table>
          <table class="w-full rounded-table">
            <thead>
              <tr><th>{{ $t('Whole game') }}</th><th v-for="w in whos()" :key="w">{{ whoLabel(w) }}</th></tr>
            </thead>
            <tbody>
              <tr><td>{{ $t('Time in your main lane') }}</td><td v-for="w in whos()" :key="w">{{ percent(rowFor(w, 'all').main_lane_share) }}</td></tr>
              <tr><td>{{ $t('Lane changes per 10 min') }}</td><td v-for="w in whos()" :key="w">{{ orDash(round(rowFor(w, 'all').switches_10, 1)) }}</td></tr>
              <tr><td>{{ $t('Lane time past the middle') }}</td><td v-for="w in whos()" :key="w">{{ percent(rowFor(w, 'all').enemy_side_share) }}</td></tr>
              <tr><td>{{ $t('Main lane') }}</td><td v-for="w in whos()" :key="w">{{ mainLanes(w) }}</td></tr>
            </tbody>
          </table>
        </analytics-numbers>
      </analytics-heading>

      <!-- Teamfights -->
      <analytics-heading :title="'Teamfights'" :takeaway="fightTakeaway">
        <template #info>
          {{ $t("A fight is two or more hero deaths with no more than 15 s between them. For each fight you were at, your position is your average over the 10 s before its first death, compared with your team's centre along the line towards the enemy team's centre (only teammates at the fight count). Front and back of the team need at least 3 teammates there. Arrived late means you were first within 25 units of where the fight's deaths happened only after it started. Front deaths are times you were your team's furthest-forward death in a fight where your team lost two or more. Positions in fights are mostly estimated from move orders, which players give constantly in fights. Games with fewer than 3 such fights are left out.") }}
        </template>
        <div class="grid md:grid-cols-2 gap-4">
          <multi-series-chart type="bar" format="percent" :min="0" :max="100" :labels="['Front of your team', 'Back of your team', 'Arrived late']" :title="'Where you are when fights start'" :series="fightSeries"></multi-series-chart>
          <multi-series-chart type="bar" format="number" :labels="['Ahead of your team (units)', 'Front deaths / 10 min']" :title="'How far forward'" :series="forwardSeries"></multi-series-chart>
        </div>
        <p v-if="heroNote" class="text-sm text-subtext">{{ heroNote }}</p>
      </analytics-heading>

      <!-- Objectives -->
      <analytics-heading :title="'Objectives and camps'" :takeaway="objectiveTakeaway">
        <template #info>
          {{ $t("Objective and camp presence: the share of your team's camp captures and enemy structure kills (and of camps alone) you were at, as on the Coaching tab. Arrival: at the ones you were at, how many seconds before the capture you were first within 30 units, looking back up to 60 s. Contesting: the share of the enemy team's camp captures you were within 30 units of, from 15 s before to 5 s after. Map objectives (tributes, shrines, altars) aren't in this yet: the replay doesn't say where or when they start.") }}
        </template>
        <multi-series-chart type="bar" format="percent" :min="0" :max="100" :labels="['Objectives you were at', 'Camps you were at', 'Enemy camps contested']" :title="'Being there'" :series="objectiveSeries"></multi-series-chart>
      </analytics-heading>
    </template>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsPositioning',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
  },
  data() {
    return {
      phases: ['early', 'mid', 'late'],
      phaseLabels: [this.$t('Early (to 10:00)'), this.$t('Mid (10-20 min)'), this.$t('Late (20:00 on)')],
    };
  },
  computed: {
    timeSplit() {
      const rows = this.whos().map(w => this.rowFor(w, 'all'));
      const pct = v => (v === null || v === undefined ? null : this.round(100 * v, 1));
      return [
        { label: this.$t('In a lane'), data: rows.map(r => pct(r.lane_share)), color: 'teal' },
        { label: this.$t('At camps'), data: rows.map(r => pct(r.camp_share)), color: 'yellow' },
        { label: this.$t('Elsewhere'), data: rows.map(r => pct(r.away_share)), color: 'gray' },
      ];
    },
    fightSeries() {
      return this.whos().map(w => {
        const f = this.fights(w);
        return { label: this.whoLabel(w), data: [f.front_share, f.back_share, f.late_share].map(v => (v === null || v === undefined ? null : this.round(100 * v, 1))), color: this.whoColor(w), n: [f.games, f.games, f.games] };
      });
    },
    forwardSeries() {
      return this.whos().map(w => {
        const f = this.fights(w);
        return { label: this.whoLabel(w), data: [this.round(f.fight_ahead, 1), this.round(f.front_deaths_10, 2)], color: this.whoColor(w), n: [f.games, f.games] };
      });
    },
    objectiveSeries() {
      return this.whos().map(w => {
        const o = this.objectives(w);
        return { label: this.whoLabel(w), data: [o.objective_presence, o.camp_presence, o.contest_share].map(v => (v === null || v === undefined ? null : this.round(100 * v, 1))), color: this.whoColor(w), n: [o.games, o.games, o.games] };
      });
    },
    laningTakeaway() {
      const [you, global] = [this.rowFor('you', 'all'), this.rowFor('global', 'all')];
      if (you.lane_share === null || you.lane_share === undefined) return null;
      const share = this.percent(you.lane_share);
      return (this.game ? this.$t('This match you spent :share of your open time in a lane', { share }) : this.$t('You spend :share of your open time in a lane', { share }))
        + this.versus(100 * you.lane_share, global.lane_share === undefined ? null : 100 * global.lane_share, '%')
        + this.$t(', :share of it alone.', { share: this.percent(you.solo_lane_share) });
    },
    fightTakeaway() {
      const [you, global] = [this.fights('you'), this.fights('global')];
      if (!you.games) return null;
      const front = you.front_deaths_10;
      const gFront = global.front_deaths_10;
      const where = you.front_share > you.back_share + 0.05 ? 'front' : you.back_share > you.front_share + 0.05 ? 'back' : 'even';
      const lines = this.game
        ? {
          front: this.$t('When fights started you were more often at the front of your team than the back'),
          back: this.$t('When fights started you were more often at the back of your team than the front'),
          even: this.$t('When fights started you were about as often at the front of your team as the back'),
          more: this.$t(', and died at the front more than most players'),
          less: this.$t(', and died at the front less than most players'),
        }
        : {
          front: this.$t('When fights start you are more often at the front of your team than the back'),
          back: this.$t('When fights start you are more often at the back of your team than the front'),
          even: this.$t('When fights start you are about as often at the front of your team as the back'),
          more: this.$t(', and die at the front more than most players'),
          less: this.$t(', and die at the front less than most players'),
        };
      const deaths = front === null || gFront === null || gFront === undefined ? '' : front > gFront * 1.15 ? lines.more : front < gFront * 0.85 ? lines.less : '';
      return lines[where] + deaths + '.';
    },
    objectiveTakeaway() {
      const [you, global] = [this.objectives('you'), this.objectives('global')];
      if (you.objective_presence === null || you.objective_presence === undefined) return null;
      return this.$t("You were at :share of your team's objectives", { share: this.percent(you.objective_presence) })
        + this.versus(100 * you.objective_presence, global.objective_presence === undefined ? null : 100 * global.objective_presence, '%')
        + (you.objective_lead ? this.$t(', getting there :seconds s before the capture on average.', { seconds: Math.round(you.objective_lead) }) : '.');
    },
    // With one hero: which way being further forward goes with winning on it
    heroNote() {
      const weight = (this.data.weights || []).find(r => r.metric === 'fight_ahead');
      if (!weight || weight.r_win === null) return null;
      const hero = this.game ? this.$heroName(this.game.hero) : this.$t('this hero');
      if (Math.abs(weight.r_win) < 0.05) return this.$t('On :hero, standing further forward or back in fights makes little difference to winning.', { hero });
      const slight = Math.abs(weight.r_win) < 0.15;
      if (weight.r_win > 0) {
        return slight
          ? this.$t('On :hero, standing further forward in fights goes slightly with winning (across our global sample).', { hero })
          : this.$t('On :hero, standing further forward in fights goes with winning (across our global sample).', { hero });
      }
      return slight
        ? this.$t('On :hero, standing further back in fights goes slightly with winning (across our global sample).', { hero })
        : this.$t('On :hero, standing further back in fights goes with winning (across our global sample).', { hero });
    },
  },
  methods: {
    rowFor(who, phase) {
      return (this.data.laning || []).find(r => r.who === who && r.phase === phase) || {};
    },
    fights(who) {
      return this.pick(this.data.fights, who);
    },
    objectives(who) {
      return this.pick(this.data.objectives, who);
    },
    phaseSeries(field, digits = 1) {
      const percent = field !== 'lane_push';
      return this.whos().map(w => ({
        label: this.whoLabel(w),
        data: this.phases.map(p => {
          const v = this.rowFor(w, p)[field];
          return v === null || v === undefined ? null : percent ? this.round(100 * v, digits) : this.round(v, digits);
        }),
        color: this.whoColor(w),
        n: this.phases.map(p => this.rowFor(w, p).games ?? null),
      }));
    },
    arrival(who) {
      const v = this.objectives(who).objective_lead;
      return v === null || v === undefined ? '-' : Math.round(v) + ' s early';
    },
    mainLanes(who) {
      const rows = (this.data.main_lanes || []).filter(r => r.who === who);
      const total = rows.reduce((sum, r) => sum + Number(r.games), 0);
      if (!total) return '-';
      return rows.sort((a, b) => b.games - a.games).map(r => r.lane_name + ' ' + this.round((100 * r.games) / total) + '%').join(', ');
    },
  },
};
</script>
