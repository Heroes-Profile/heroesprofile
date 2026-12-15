<template>
  <!-- The compact game-summary-box row, same column widths -->
  <div v-if="compact" class="md:hidden mb-1 flex items-center gap-3 rounded overflow-hidden bg-surface-1 pl-5 pr-3 py-2.5">
    <skeleton-box class="w-[2.625rem] h-[2.625rem] shrink-0 !rounded-full"></skeleton-box>
    <!-- match-row-mobile's three lines at their line heights (bold map, small date, the details), so the row is as tall -->
    <div class="flex-1 min-w-0 flex flex-col gap-0.5">
      <div class="h-6 flex items-center justify-between gap-2"><skeleton-box class="w-32 h-4"></skeleton-box><skeleton-box class="w-8 h-4"></skeleton-box></div>
      <div class="h-4 flex items-center"><skeleton-box class="w-40 max-w-full h-3"></skeleton-box></div>
      <div class="h-5 flex items-center"><skeleton-box class="w-48 max-w-full h-3"></skeleton-box></div>
    </div>
  </div>
  <div v-if="compact" class="max-md:hidden mb-1 flex items-center justify-between rounded overflow-hidden bg-surface-1">
    <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
      <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
      <div class="flex items-center gap-4">
        <skeleton-box class="w-[2.625rem] h-[2.625rem] shrink-0 !rounded-full"></skeleton-box>
        <div class="flex flex-col gap-2">
          <skeleton-box class="w-32 h-4"></skeleton-box>
          <skeleton-box class="w-40 h-3"></skeleton-box>
        </div>
      </div>
    </div>
    <div class="w-[10rem] shrink-0 px-4 flex justify-center"><skeleton-box class="w-24 h-4"></skeleton-box></div>
    <div class="w-[8.75rem] shrink-0 px-4"><skeleton-box class="w-20 h-4"></skeleton-box></div>
    <div class="w-[8.125rem] shrink-0 px-4 flex flex-col gap-2">
      <skeleton-box class="w-16 h-6"></skeleton-box>
      <skeleton-box class="w-12 h-3"></skeleton-box>
    </div>
    <div class="w-[8.75rem] shrink-0 flex flex-col items-center gap-2">
      <skeleton-box class="w-20 h-6"></skeleton-box>
      <skeleton-box class="w-14 h-3"></skeleton-box>
    </div>
    <div class="w-[24.125rem] flex gap-1.5 items-center pl-0 pr-14 shrink-0">
      <skeleton-box v-for="talent in 7" :key="talent" class="w-[2.625rem] h-[2.625rem] shrink-0 !rounded"></skeleton-box>
    </div>
  </div>
  <!-- A game-summary-box row with empty slots, same column widths, while matches load -->
  <div v-else class="mb-1.5 flex flex-wrap items-center justify-between gap-y-4 rounded overflow-hidden bg-surface-1 2xl:flex-nowrap">
    <div class="relative flex-1 grow-[999] md:max-w-[23rem] min-w-[18.75rem] self-stretch flex items-center pl-6 py-4">
      <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
      <div class="flex items-center gap-4">
        <skeleton-box class="w-[5.125rem] h-[5.125rem] shrink-0 !rounded-full"></skeleton-box>
        <!-- Esports rows: the map, then game, round and length on one line -->
        <div v-if="esport" class="flex flex-col gap-2">
          <skeleton-box class="w-36 h-4"></skeleton-box>
          <skeleton-box class="w-44 h-4"></skeleton-box>
        </div>
        <div v-else class="flex flex-col gap-2">
          <skeleton-box class="w-36 h-4"></skeleton-box>
          <skeleton-box class="w-20 h-4"></skeleton-box>
          <skeleton-box class="w-24 h-3"></skeleton-box>
          <skeleton-box class="w-40 h-3"></skeleton-box>
        </div>
      </div>
    </div>

    <!-- Esports: the Win/Loss tag and the team they played -->
    <div v-if="esport" class="flex flex-col gap-1.5 justify-center items-start pl-4 pr-5 w-full md:w-auto md:flex-1 md:basis-[31.25rem] 2xl:flex-none 2xl:basis-auto 2xl:w-[31.25rem] 2xl:max-[1666px]:w-[40.25rem] min-[1667px]:max-[2133px]:w-[33.25rem] shrink-0">
      <skeleton-box class="w-10 h-4"></skeleton-box>
      <skeleton-box class="w-40 h-4"></skeleton-box>
    </div>
    <div v-else class="flex gap-4 items-center pl-4 pr-5 w-full md:w-auto md:flex-1 md:basis-[31.25rem] 2xl:flex-none 2xl:basis-auto 2xl:w-[31.25rem] 2xl:max-[1666px]:w-[40.25rem] min-[1667px]:max-[2133px]:w-[33.25rem] shrink-0">
      <div v-for="stat in 4" :key="stat" class="flex flex-col gap-2 flex-1 min-w-0 md:flex-none md:w-[8.75rem] 2xl:w-[6.5rem] 2xl:max-[1666px]:w-[8.75rem]">
        <skeleton-box class="w-20 h-4"></skeleton-box>
        <skeleton-box class="w-16 h-6"></skeleton-box>
        <skeleton-box class="w-12 h-3"></skeleton-box>
      </div>
    </div>

    <!-- As the row: Match and the MMR on the first line (md to 2xl), the rest on the second -->
    <div class="hidden md:max-2xl:block basis-full h-0" aria-hidden="true"></div>

    <div class="w-full md:w-[8.75rem] shrink-0 flex flex-col gap-2 max-md:items-start max-md:px-4 md:items-center">
      <skeleton-box class="w-20 h-6"></skeleton-box>
      <skeleton-box class="w-14 h-3"></skeleton-box>
    </div>

    <div class="flex flex-wrap gap-1.5 items-center pl-5 max-md:pr-4 w-full md:w-[21.875rem] 2xl:max-[1666px]:w-[12.875rem] shrink-0">
      <skeleton-box v-for="talent in 7" :key="talent" class="w-[2.625rem] h-[2.625rem] shrink-0 !rounded"></skeleton-box>
    </div>

    <div v-if="!hidePlayers" class="flex gap-2 pl-5 pr-8 py-4 w-full md:w-[22.625rem] md:grow shrink-0">
      <div v-for="team in 2" :key="team" class="flex flex-col gap-1.5 w-[9.375rem]">
        <div v-for="player in 5" :key="player" class="flex gap-1 h-4 items-center">
          <!-- Party icon and line slot, then hero icon and name -->
          <span class="w-[1.1875rem] shrink-0"></span>
          <skeleton-box class="w-4 h-4 shrink-0 !rounded-full"></skeleton-box>
          <skeleton-box class="flex-1 h-3"></skeleton-box>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'GameSummarySkeleton',
  props: {
    compact: Boolean,
    // As game-summary-box's: an esports row, and one without the two teams' players
    esport: Boolean,
    hidePlayers: Boolean,
  },
};
</script>
