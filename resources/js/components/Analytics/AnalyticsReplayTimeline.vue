<template>
  <div class="mt-4 flex flex-col gap-3">
    <div class="flex flex-wrap items-center gap-4">
      <custom-button
        :text="playing ? $t('Pause') : $t('Play')"
        :alt="playing ? $t('Pause') : $t('Play')"
        color="teal"
        :ignoreclick="true"
        @click="$emit('toggle')"
      ></custom-button>
      <span class="font-semibold">{{ clock(t) }} / {{ clock(length) }}</span>
      <span class="flex-1"></span>
      <span class="inline-flex items-center gap-1 text-sm text-subtext">
        {{ $t('Speed') }}
        <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
          <slot><p class="text-sm p-2 text-left">{{ $t('The ticks above the slider are the events shown in the event feed. Click one to jump to 5 seconds before it.') }}</p></slot>
        </round-image>
      </span>
      <tab-button :tabs="speedTabs" :ignoreclick="true" :overridedefaultside="String(speed)" @tab-click="$emit('speed', Number($event))"></tab-button>
    </div>

    <!-- The track: drag or click anywhere to seek (the range input sits invisibly over it), event ticks on it
         jump a few seconds before their event, the white bar is now. The ticks don't move with the game clock,
         so v-memo skips re-rendering them every frame. -->
    <div class="relative h-7 rounded-lg bg-surface-1 overflow-hidden">
      <input
        type="range"
        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
        :aria-label="$t('Game time')"
        min="0" :max="length" step="0.1"
        :value="t"
        @input="$emit('seek', Number($event.target.value))"
      >
      <div v-memo="[markers, length]">
        <span
          v-for="(m, index) in markers"
          :key="index"
          class="absolute top-1.5 z-[1] w-[0.1875rem] h-4 rounded-[1px] cursor-pointer -translate-x-1/2"
          :style="{ left: (100 * m.t / length) + '%', background: m.color }"
          :title="clock(m.t) + ' ' + m.label"
          @click="$emit('seek', Math.max(0, m.t - 5))"
        ></span>
      </div>
      <span class="absolute inset-y-0 z-[2] w-[0.1875rem] bg-white pointer-events-none -translate-x-1/2" :style="{ left: (100 * t / length) + '%' }"></span>
    </div>
    <p class="text-[max(0.8125rem,12px)] text-subtext">{{ $t('Space plays or pauses, arrows skip 5 seconds.') }}</p>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';

export default {
  name: 'AnalyticsReplayTimeline',
  mixins: [analytics],
  props: {
    t: Number,
    length: Number,
    playing: Boolean,
    speed: Number,
    markers: { type: Array, default: () => [] },
  },
  emits: ['toggle', 'seek', 'speed'],
  data() {
    return {
      speedTabs: [1, 2, 4, 8, 16].map(s => ({ key: String(s), text: s + 'x' })),
    };
  },
};
</script>
