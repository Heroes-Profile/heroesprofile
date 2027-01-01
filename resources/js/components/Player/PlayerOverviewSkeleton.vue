<template>
  <!-- PlayerOverviewCard in grey while it loads: the same labels, bars and boxes, empty, so nothing moves -->
  <panel-box :inner="true" class="!gap-8 xl:shrink-0">
    <div class="flex items-center gap-3">
      <div class="flex flex-col">
        <h2 class="text-3xl font-bold">{{ battletag }}</h2>
        <region-tag class="skeleton-text w-fit" :region="regionsmap[region]" :full="true"></region-tag>
      </div>
      <div class="ml-auto self-start flex gap-2 invisible" aria-hidden="true">
        <span class="flex p-1.5"><basil-icon class="text-2xl" name="share"></basil-icon></span>
        <span class="flex p-1.5"><basil-icon class="text-2xl" name="download"></basil-icon></span>
      </div>
    </div>
    <div class="flex gap-8 max-sm:flex-col max-sm:items-center">
      <div class="flex flex-col items-center justify-between gap-1 shrink-0">
        <skeleton-box class="w-40 md:w-[14rem] h-[20.125rem] rounded"></skeleton-box>
        <skeleton-box class="h-[1.5rem] w-32"></skeleton-box>
      </div>
      <overview-stats class="flex-1 min-w-0 w-full" :loading="true" :count="8"></overview-stats>
    </div>
    <div v-for="section in [{ title: 'Heroes', allText: 'All Heroes' }, { title: 'Maps', allText: 'All Maps' }]" :key="section.title" class="flex flex-col gap-4 w-fit max-w-full">
      <div class="flex justify-between items-baseline">
        <h3 class="text-2xl font-bold">{{ $t(section.title) }}</h3>
        <span class="skeleton-text whitespace-nowrap">{{ $t(section.allText) }}<basil-icon name="arrow-small" class="text-sm ml-3"></basil-icon></span>
      </div>
      <div class="flex flex-wrap gap-6 max-md:justify-center">
        <div v-for="label in ['Most Played', 'Highest Win Rate', 'Latest Played']" :key="label" class="w-auto inline-block">
          <h4 class="text-sm mb-2"><span class="skeleton-text">{{ $t(label) }}</span></h4>
          <div class="flex flex-wrap gap-3 max-md:gap-2">
            <skeleton-box v-for="tile in 3" :key="tile" class="w-16 h-16 rounded"></skeleton-box>
          </div>
        </div>
      </div>
    </div>
    <p class="mt-auto min-h-[calc(1.17em+1rem)] flex flex-wrap items-center gap-2"><span class="skeleton-text">{{ $t('Total Time Played:') }}</span><skeleton-box class="h-4 w-36"></skeleton-box></p>
  </panel-box>
</template>

<script>
export default {
  name: 'PlayerOverviewSkeleton',
  props: {
    battletag: String,
    region: [String, Number],
    regionsmap: Object,
  },
};
</script>
