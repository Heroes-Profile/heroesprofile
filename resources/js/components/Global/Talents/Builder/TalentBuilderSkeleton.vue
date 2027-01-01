<template>
  <!-- The Talent Builder's talents or selected build in grey while they load, on its page and the dashboard -->
  <!-- In the chosen layout, each card grey at the size of a talent-builder-click-box with its stats line -->
  <div v-if="piece === 'pick' && horizontal" class="overflow-x-auto">
    <div class="grid grid-cols-[repeat(7,minmax(7rem,1fr))] gap-2 items-start">
      <div v-for="level in LEVEL_NUMBERS" :key="level" class="flex flex-col gap-2 min-w-0">
        <span class="rounded py-1.5 text-2xs font-bold uppercase tracking-wider text-center skeleton-text">{{ $t('Level :level', { level: talentLevel(hero, level) }) }}</span>
        <div v-for="talent in 3" :key="talent" class="flex flex-col items-center gap-1.5 px-2 py-3 rounded-control border-2 border-transparent skeleton-text" aria-hidden="true">
          <span class="block w-[var(--talent-size,2.625rem)] h-[var(--talent-size,2.625rem)]"></span>
          <span class="text-xs leading-tight min-h-[2.5em]">&nbsp;</span>
          <span class="flex flex-col items-center tabular-nums mt-1 [font-size:max(0.9375rem,14px)]"><span class="font-bold">0.00%</span><span class="[font-size:max(0.8125rem,12px)]">0 games</span></span>
        </div>
      </div>
    </div>
  </div>
  <div v-else-if="piece === 'pick'" class="flex flex-col gap-2.5">
    <div v-for="level in 7" :key="level" class="grid grid-cols-[4.25rem_minmax(0,1fr)] md:grid-cols-[5rem_minmax(0,1fr)] gap-2.5">
      <skeleton-box class="rounded-control"></skeleton-box>
      <div class="grid grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] xl:grid-cols-[repeat(auto-fill,minmax(17rem,1fr))] gap-2.5">
        <div v-for="talent in 3" :key="talent" class="flex items-center gap-3 px-3 py-2.5 rounded-control border-2 border-transparent skeleton-text" aria-hidden="true">
          <span class="block shrink-0 w-[var(--talent-size,2.625rem)] h-[var(--talent-size,2.625rem)]"></span>
          <span class="flex flex-col min-w-0 flex-1">
            <span class="leading-tight text-[max(0.9375rem,14px)]">&nbsp;</span>
            <span class="tabular-nums mt-1 [font-size:max(0.9375rem,14px)]">&nbsp;</span>
          </span>
        </div>
      </div>
    </div>
  </div>
  <div v-else class="flex flex-col gap-4">
    <!-- The card's own blocks, grey: the seven slots with their levels, unseen stat boxes under grey ones and the copy row -->
    <div class="grid grid-cols-7 gap-2">
      <span v-for="level in LEVEL_NUMBERS" :key="level" class="flex flex-col items-center gap-2">
        <skeleton-box class="w-[2.625rem] h-[2.625rem] !rounded-full"></skeleton-box>
        <span class="text-xs skeleton-text">{{ talentLevel(hero, level) }}</span>
      </span>
    </div>
    <div class="grid grid-cols-3 gap-3">
      <div v-for="stat in 3" :key="stat" class="relative">
        <stat-box class="!m-0 !min-w-0 invisible" aria-hidden="true" :title="$t('Games played')" value="0,000"></stat-box>
        <skeleton-box class="absolute inset-0 rounded-control"></skeleton-box>
      </div>
    </div>
    <div class="flex flex-col gap-1 rounded-control bg-surface-1 px-4 py-3">
      <span class="text-xs w-fit skeleton-text">{{ $t('Copy build to game') }}</span>
      <span class="text-sm w-fit skeleton-text">{{ $t('Pick all 7 talents to get a build code') }}</span>
    </div>
  </div>
</template>

<script>
import { TALENT_TIERS as LEVEL_NUMBERS, talentLevel } from '../../../../utils/talentLevels';

export default {
  name: 'TalentBuilderSkeleton',
  props: {
    // pick or selected
    piece: { type: String, required: true },
    // A hero, or its name
    hero: { type: [Object, String], default: null },
    horizontal: { type: Boolean, default: false },
  },
  data() {
    return {
      LEVEL_NUMBERS,
    };
  },
  methods: {
    talentLevel,
  },
};
</script>
