<template>
  <div class="[@media(min-height:36rem)]:sticky top-0 max-md:top-[3.75rem] z-20 grid grid-cols-2 md:grid-cols-[1fr_fit-content(40%)_1fr] items-end md:items-center gap-x-4 gap-y-1 rounded bg-surface-1 px-3 py-2 md:px-4 md:py-3 tabular-nums"
    role="status" aria-atomic="true" :aria-label="heading">
    <div class="col-span-2 md:col-span-1 md:col-start-2 text-center text-sm font-semibold">
      <div class="flex items-center justify-center gap-1.5 text-balance">
        {{ heading }}
        <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
          <p v-if="adjusted" class="font-normal">{{ $t('Each pick counts equally. We adjust each hero’s win rate for the strength of their usual allies and opponents.') }}</p>
          <p v-else class="font-normal">{{ $t('Each pick with recorded games counts equally. Both teams use unadjusted rates until all picks have enough data.') }}</p>
        </round-image>
      </div>
      <p class="text-xs font-normal text-subtext text-balance">{{ $t('These stats do not predict the winner.') }}</p>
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
      <div class="relative h-1.5 rounded-full bg-surface-3" aria-hidden="true">
        <div v-if="team.rate !== null" :class="['h-full rounded-full transition-[width]', team.ours ? 'bg-teal' : 'bg-red']" :style="{ width: team.rate + '%' }"></div>
        <div class="absolute inset-y-0 left-1/2 w-px bg-surface"></div>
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
    adjustedRates: Object,
  },
  computed: {
    picks() {
      return Object.entries(this.takenHeroes).filter(([, slot]) => !slot.ban);
    },
    adjusted() {
      // Always compare like with like, including when just one pick has too few games.
      return this.picks.length > 0 && this.picks.every(([id]) =>
        this.heroStats[id]?.games_played > 0 && Number.isFinite(this.adjustedRates?.[id]));
    },
    heading() {
      return this.adjusted ? this.$t('Average adjusted hero win rate') : this.$t('Average win rate of picked heroes');
    },
    teams() {
      return [true, false].map(ours => {
        const heroes = this.picks.filter(([, slot]) => slot.ours === ours);
        const rates = heroes.filter(([id]) => this.heroStats[id]?.games_played > 0)
          .map(([id]) => this.adjusted ? this.adjustedRates[id] : this.heroStats[id].win_rate)
          .filter(Number.isFinite);
        // Sum in hundredths so the difference agrees with the two displayed averages.
        const total = rates.reduce((sum, rate) => sum + Math.round(rate * 100), 0);
        return {
          ours,
          name: ours ? this.$t('Your team') : this.$t('Enemy team'),
          picks: heroes.length,
          count: rates.length,
          rate: rates.length ? Math.round(total / rates.length) / 100 : null,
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
