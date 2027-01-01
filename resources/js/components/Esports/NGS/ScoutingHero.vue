<template>
  <!-- A hero a player has picked, with how many games under it -->
  <div class="flex flex-col items-center gap-1">
    <hero-image-wrapper :hero="row.hero">
      <image-hover-box :title="$heroName(row.hero)" :paragraph-one="`${$t('Win Rate')}: ${row.win_rate}%`" :paragraph-two="`${$t('Games')}: ${row.games}`"></image-hover-box>
    </hero-image-wrapper>
    <span class="text-sm text-subtext tabular-nums whitespace-nowrap">{{ row.wins }}–{{ row.games - row.wins }}</span>
  </div>
</template>

<script>
export default {
  name: 'ScoutingHero',
  props: {
    // hero, games, wins, win_rate
    row: { type: Object, required: true },
  },
};
</script>
