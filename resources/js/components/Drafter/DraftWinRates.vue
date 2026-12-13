<template>
  <div class="[@media(min-height:36rem)]:sticky top-0 max-md:top-[3.75rem] z-20 grid grid-cols-2 md:grid-cols-[1fr_fit-content(40%)_1fr] items-end md:items-center gap-x-4 gap-y-1 rounded bg-surface-1 px-3 py-2 md:px-4 md:py-3 tabular-nums"
    role="status" aria-atomic="true" :aria-label="$t('Average win rate of picked heroes')">
    <div class="col-span-2 md:col-span-1 md:col-start-2 text-center text-sm font-semibold">
      <div class="flex items-center justify-center gap-1.5 text-balance">
        {{ $t('Average win rate of picked heroes') }}
        <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
          <p class="font-normal">{{ $t('Each picked hero with games matching the filters counts equally. These averages do not predict the outcome of this match.') }}</p>
        </round-image>
      </div>
      <span v-if="difference === null" class="text-subtext">—</span>
      <span v-else-if="difference === 0" class="text-subtext">{{ $t('Even') }}</span>
      <span v-else :class="difference > 0 ? 'text-lteal' : 'text-lred'">
        {{ difference > 0 ? $t('Your team') : $t('Enemy team') }}
        {{ $t(':points pts', { points: '+' + Math.abs(difference).toFixed(2) }) }}
      </span>
    </div>
    <div v-for="team in teams" :key="team.name" :class="['md:row-start-1', team.ours ? 'md:col-start-1' : 'md:col-start-3 text-right']">
      <div :class="['flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-x-2', { 'sm:flex-row-reverse': !team.ours }]">
        <span class="text-sm font-semibold">
          {{ team.name }}
          <span v-if="team.count < team.picks" class="text-xs text-subtext" :title="$t('Picks with data')">{{ team.count }}/{{ team.picks }}</span>
        </span>
        <span :class="['text-lg font-bold', team.ours ? 'sm:ml-auto text-lteal' : 'sm:mr-auto text-lred']">
          {{ team.rate === null ? '—' : team.rate.toFixed(2) + '%' }}
        </span>
      </div>
      <div v-if="winChance === null" class="relative h-1.5 rounded-full bg-surface-3" aria-hidden="true">
        <div v-if="team.rate !== null" :class="['h-full rounded-full transition-[width]', team.ours ? 'bg-teal' : 'bg-red']" :style="{ width: team.rate + '%' }"></div>
        <div class="absolute inset-y-0 left-1/2 w-px bg-surface"></div>
      </div>
    </div>
    <div v-if="winChance !== null" class="col-span-full">
      <div class="grid grid-cols-2 sm:grid-cols-[1fr_auto_1fr] items-center font-bold">
        <span class="text-lteal"><span class="sr-only">{{ $t('Your team') }} </span>{{ (winChance / 10).toFixed(1) }}%</span>
        <div class="row-start-1 col-span-full sm:col-start-2 sm:col-end-3 flex justify-center items-center gap-1.5 text-center text-balance text-sm font-semibold">
          {{ $t('Estimated win chance') }}
          <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
            <p class="font-normal">{{ $t('Based on :games Storm League games matching the filters. The model considers hero strength, ally synergy and enemy counters. It does not know the players or future picks.', { games: model.games.toLocaleString() }) }}</p>
          </round-image>
        </div>
        <span class="text-lred text-right"><span class="sr-only">{{ $t('Enemy team') }} </span>{{ ((1000 - winChance) / 10).toFixed(1) }}%</span>
      </div>
      <div class="flex h-2 overflow-hidden rounded-full bg-red" aria-hidden="true">
        <div class="bg-teal transition-[width]" :style="{ width: winChance / 10 + '%' }"></div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'DraftWinRates',
  props: {
    takenHeroes: { type: Object, required: true },
    heroStats: { type: Object, required: true },
    model: Object,
  },
  computed: {
    picks() {
      return Object.entries(this.takenHeroes).filter(([, slot]) => !slot.ban).sort(([a], [b]) => Number(a) - Number(b));
    },
    // As in DraftWinModel, count each pair once. The lower ID supplies the sign
    // for a counter. A positive ally weight helps whichever team picked both.
    winChance() {
      if (!this.model?.stages?.includes(this.picks.length) || this.teams.some(team => team.picks !== team.count)) return null;

      const weights = this.model.weights;
      const picks = this.picks;
      let margin = 0;
      let hasPair = false;
      for (const [i, [hero, slot]] of picks.entries()) {
        if (!Number.isFinite(weights[hero])) return null;
        const sign = slot.ours ? 1 : -1;
        margin += sign * weights[hero];
        for (const [other, partner] of picks.slice(i + 1)) {
          const key = hero + (slot.ours === partner.ours ? '+' : '>') + other;
          if (Number.isFinite(weights[key])) {
            margin += sign * weights[key];
            hasPair = true;
          }
        }
      }
      // Round once to tenths of a percent, then take the complement for the other team.
      return hasPair ? Math.round(1000 / (1 + Math.exp(-margin))) : null;
    },
    teams() {
      return [true, false].map(ours => {
        const heroes = this.picks.filter(([, slot]) => slot.ours === ours);
        const stats = heroes.map(([id]) => this.heroStats[id])
          .filter(row => row?.games_played > 0 && Number.isFinite(row.win_rate));
        // Sum in hundredths so the difference agrees with the two displayed averages.
        const total = stats.reduce((sum, row) => sum + Math.round(row.win_rate * 100), 0);
        return {
          ours,
          name: ours ? this.$t('Your team') : this.$t('Enemy team'),
          picks: heroes.length,
          count: stats.length,
          rate: stats.length ? Math.round(total / stats.length) / 100 : null,
        };
      });
    },
    difference() {
      const [ours, enemy] = this.teams;
      return ours.rate === null || enemy.rate === null ? null : ours.rate - enemy.rate;
    },
  },
};
</script>
