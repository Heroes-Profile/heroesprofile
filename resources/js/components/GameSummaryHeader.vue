<template>
  <!-- The compact rows' columns; Game Type and Match ID sort -->
  <div v-if="compact" class="max-md:hidden flex items-center justify-between pb-4 mb-4 border-b border-gray-dark font-medium text-subtext select-none">
    <span class="w-[20rem] shrink-0 pl-5 cursor-default">{{ $t('Match') }}</span>
    <span v-if="esport" class="w-[10rem] shrink-0 px-4 text-center cursor-default">{{ $t('Game') }}</span>
    <span v-else class="w-[10rem] shrink-0 px-4 text-center cursor-pointer" @click="$emit('sort', 'game_type_id')">{{ $t('Game Type') }}<sort-indicator column="game_type_id" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
    <span class="w-[8.75rem] shrink-0 px-4 cursor-pointer" @click="$emit('sort', 'replayID')">{{ $t('Match ID') }}<sort-indicator column="replayID" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
    <span v-if="esport" class="w-[16.875rem] shrink-0 px-4">{{ $t('Team') }}</span>
    <span v-else class="w-[8.125rem] shrink-0 px-4">{{ $t('Player') }}</span>
    <span v-if="!esport" class="w-[8.75rem] shrink-0 kda-grid items-center">
      <kda-icon v-for="(stat, index) in kdaStats" :key="stat" :stat="stat" :style="{ gridColumn: index * 2 + 1 }"></kda-icon>
    </span>
    <span class="w-[24.125rem] shrink-0 pr-4">{{ $t('Talents') }}</span>
  </div>
  <!-- Same column widths and padding as the game-summary-box rows -->
  <div v-else class="flex justify-between items-center pb-4 mb-4 border-b border-gray-dark font-medium text-subtext max-2xl:hidden">
    <span class="flex-1 grow-[999] max-w-[23rem] pl-6"><span :class="{ 'skeleton-text': skeleton }">{{ $t('Match') }}</span></span>
    <span class="w-[31.25rem] max-[1666px]:w-[40.25rem] min-[1667px]:max-[2133px]:w-[33.25rem] shrink-0 pl-4 pr-5"><span :class="{ 'skeleton-text': skeleton }">{{ esport ? $t('Teams') : $t('Statistics') }}</span></span>
    <!-- The in-game scoreboard icons, in the same order as the row's kills | deaths | assists -->
    <span class="w-[8.75rem] shrink-0 kda-grid items-center">
      <kda-icon v-for="(stat, index) in kdaStats" :key="stat" :class="{ 'skeleton-text': skeleton }" :stat="stat" :style="{ gridColumn: index * 2 + 1 }"></kda-icon>
    </span>
    <span class="w-[21.875rem] max-[1666px]:w-[12.875rem] shrink-0 pl-5"><span :class="{ 'skeleton-text': skeleton }">{{ $t('Talents') }}</span></span>
    <!-- Past the party slot, over the hero icons -->
    <span class="w-[22.625rem] grow shrink-0 pl-[calc(2.5625rem+2px)]"><span :class="{ 'skeleton-text': skeleton }">{{ $t('Players') }}</span></span>
  </div>
</template>

<script>
export default {
  name: 'GameSummaryHeader',
  props: {
    // A loading skeleton: the column names as grey blocks their size
    skeleton: Boolean,
    compact: Boolean,
    // Esports rows show the game and teams where others show game type and MMR
    esport: Boolean,
    sortKey: String,
    sortDir: String,
  },
  emits: ['sort'],
  data() {
    return {
      kdaStats: ['kills', 'deaths', 'assists'],
    };
  },
};
</script>
