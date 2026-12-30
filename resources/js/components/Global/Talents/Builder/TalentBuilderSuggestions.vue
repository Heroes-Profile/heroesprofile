<template>
  <!-- The most played talent on each open level. On the builder's page the whole row picks the talent, + included -->
  <div class="flex flex-col gap-2 min-w-0">
    <div
      v-for="item in items"
      :key="item.level"
      :role="pickable ? 'button' : null"
      :tabindex="pickable ? 0 : null"
      :class="['flex items-center gap-3 rounded-lg bg-surface-1 px-3 py-2', pickable ? 'hover:bg-surface-3 transition-colors cursor-pointer' : '']"
      :title="pickable ? $t('Pick :talent', { talent: $talentName(item.talent) }) : null"
      @click="pick(item)"
      @keydown.enter.prevent="pick(item)"
      @keydown.space.prevent="pick(item)"
    >
      <span class="w-8 shrink-0 rounded-md bg-teal/20 py-0.5 text-center text-xs text-lteal">{{ item.level }}</span>
      <talent-image-wrapper :talent="item.talent" size="small"></talent-image-wrapper>
      <span class="flex flex-col flex-1 min-w-0">
        <span class="font-semibold truncate">{{ $talentName(item.talent) }}</span>
        <span class="text-xs text-subtext">{{ $t(':played games', { played: item.talent.games_played.toLocaleString('en-US') }) }}</span>
      </span>
      <span :class="['font-semibold tabular-nums', item.talent.win_rate > 50 ? 'text-win' : '']">{{ Number(item.talent.win_rate).toFixed(2) }}%</span>
      <span v-if="pickable" class="w-8 h-8 shrink-0 flex items-center justify-center rounded text-lg" aria-hidden="true">+</span>
    </div>
  </div>
</template>

<script>
export default {
  name: 'TalentBuilderSuggestions',
  props: {
    // [{ level, talent }], from mostPlayedTalents
    items: { type: Array, required: true },
    pickable: { type: Boolean, default: false },
  },
  emits: ['pick'],
  methods: {
    pick(item) {
      if (this.pickable) {
        this.$emit('pick', item);
      }
    },
  },
};
</script>
