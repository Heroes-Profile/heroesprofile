<template>
  <!-- What the talent builds table's columns mean (GlobalTalentBuildsSection, or the Talents page's builds header) -->
  <column-info :button-class="buttonClass">
    <div v-if="rawWinRate">
      <p class="font-bold">{{ $t('Win rate') }}</p>
      <p>{{ $t('The win rate of games that reached level 20 with exactly this build. It runs high, because teams that reach level 20 win more.') }}</p>
    </div>
    <div v-else>
      <p class="font-bold">{{ $t('Win chance') }}</p>
      <p>{{ $t('Win Chance is our calculated probability that a full talent build leads to a win, from level 1 through level 20. It is not a simple win rate. Because many games end before level 20, we infer what build a player was heading toward from the talents they did pick, and factor in both games that reached level 20 and games that did not.') }}</p>
      <a href="/FAQ#win-chance" class="inline-flex items-center mt-2 link-more">{{ $t('Read more in the FAQ') }}</a>
    </div>
    <div v-if="heroWinRate != null">
      <p class="font-bold">{{ $t('vs hero avg') }}</p>
      <p>{{ $t('Win chance against the hero\'s win rate in these filters') }}</p>
    </div>
    <div>
      <p class="font-bold">{{ $t('Confidence') }}</p>
      <p v-if="rawWinRate">{{ $t('The ± figure is the 95% confidence range of the win rate: the build\'s true win rate is very likely within that many points of the one shown. Fewer games mean a wider range.') }}</p>
      <p v-else>{{ $t('The ± figure is the 95% confidence range of the win chance: the build\'s true win chance is very likely within that many points of the one shown. Fewer games mean a wider range, and games that ended before level 20 count for less.') }}</p>
    </div>
    <div>
      <p class="font-bold">{{ $t('Build code') }}</p>
      <p>{{ $t('The build as an in-game code. Copy it and paste it in game chat to share the build.') }}</p>
    </div>
  </column-info>
</template>

<script>
export default {
  name: 'TalentBuildsColumnInfo',
  props: {
    // vs hero avg only shows where the table has it
    heroWinRate: { type: Number, default: null },
    // Plain win rates of games that reached level 20 (the Talent Builder), not Win Chance
    rawWinRate: { type: Boolean, default: false },
    buttonClass: { type: String, default: '' },
  },
};
</script>
