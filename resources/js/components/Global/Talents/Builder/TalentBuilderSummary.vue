<template>
  <!-- The picked build: its seven talents, its games and win rate, and the code to copy -->
  <div class="flex flex-col gap-4 min-w-0">
    <!-- The seven picks, empty where a level is open -->
    <div class="grid grid-cols-7 gap-2">
      <span v-for="(level, index) in LEVEL_NUMBERS" :key="level" class="flex flex-col items-center gap-2">
        <talent-image-wrapper v-if="build && build[LEVEL_KEYS[index]]" :talent="build[LEVEL_KEYS[index]]" size="row"></talent-image-wrapper>
        <span v-else class="block w-[2.625rem] h-[2.625rem] rounded-full bg-surface-3"></span>
        <span :class="['text-xs', picks[level] ? 'text-lteal' : 'text-subtext']">{{ talentLevel(hero, level) }}</span>
      </span>
    </div>
    <div class="grid grid-cols-3 gap-3">
      <stat-box class="!m-0 !min-w-0" :title="$t('Games played')" :value="build ? Number(build.games_played || 0).toLocaleString('en-US') : '—'"></stat-box>
      <stat-box class="!m-0 !min-w-0" :title="$t('Win rate')" :value="build && build.games_played ? Number(build.win_rate).toFixed(2) + '%' : '—'"></stat-box>
      <stat-box class="!m-0 !min-w-0" :title="$t('Talents picked')" :value="$t(':count of 7', { count: pickedCount })"></stat-box>
    </div>
    <div class="flex items-center justify-between gap-4 rounded-control bg-surface-1 px-4 py-3">
      <div class="flex flex-col gap-1 min-w-0">
        <span class="text-xs text-subtext">{{ $t('Copy build to game') }}</span>
        <build-code v-if="pickedCount === 7 && build" :build="build" :hero="hero" show="code" align="start"></build-code>
        <span v-else class="text-sm">{{ $t('Pick all 7 talents to get a build code') }}</span>
      </div>
      <i v-if="pickedCount !== 7" class="fas fa-copy text-subtext/50 shrink-0"></i>
    </div>
  </div>
</template>

<script>
import { TALENT_TIERS, talentLevel } from '../../../../utils/talentLevels';
import { LEVEL_KEYS } from '../../../../utils/talentBuilds';

export default {
  name: 'TalentBuilderSummary',
  props: {
    // The builder's buildData: a talent per level, games_played and win_rate
    build: Object,
    // { level: talent_id }, null where nothing is picked
    picks: { type: Object, required: true },
    hero: Object,
  },
  data() {
    return {
      LEVEL_NUMBERS: TALENT_TIERS,
      LEVEL_KEYS,
    };
  },
  computed: {
    pickedCount() {
      return Object.values(this.picks).filter(id => id != null).length;
    },
  },
  methods: {
    talentLevel,
  },
};
</script>
