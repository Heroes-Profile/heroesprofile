<template>
  <div ref="player" tabindex="0" :class="['relative flex items-center justify-center bg-black overflow-hidden focus:outline-none', full ? '' : 'rounded-control', shown ? '' : 'cursor-none']" @keydown="onKey" @pointermove="wake" @pointerleave="asleep = true">
    <video ref="video" :src="src" :poster="poster" autoplay muted playsinline :class="['w-full', full ? 'max-h-full' : 'max-h-[65vh]']" @click="toggle" @dblclick="toggleFull" @loadedmetadata="onLoaded" @durationchange="length = $refs.video.duration || 0" @timeupdate="tick" @play="onPlay" @playing="$emit('ok')" @pause="playing = false" @error="$emit('broken')"></video>

    <div :class="['absolute inset-x-0 bottom-0 px-4 pb-3 pt-10 bg-gradient-to-t from-black/80 to-transparent transition-opacity duration-200', shown ? '' : 'opacity-0 pointer-events-none']">
      <!-- The bar, in its sections -->
      <div ref="bar" role="slider" tabindex="-1" :aria-label="$t('Video time')" aria-valuemin="0" :aria-valuemax="Math.round(length)" :aria-valuenow="Math.round(time)" :aria-valuetext="clock(time)" class="group relative flex gap-[0.1875rem] h-5 items-center cursor-pointer touch-none" @pointerdown.prevent="grab" @pointermove="onHover" @pointerleave="hover = null">
        <span v-for="section in sections" :key="section.at" data-section class="relative h-1 group-hover:h-1.5 min-w-0 bg-white/30 overflow-hidden" :style="{ flex: `${section.end - section.at} 1 0px` }">
          <span class="absolute inset-y-0 left-0 bg-teal" :style="{ width: filled(section) }"></span>
        </span>
        <span class="absolute w-3.5 h-3.5 rounded-full bg-teal -translate-x-1/2 pointer-events-none" :style="{ left: percent(time) }"></span>
        <span v-if="hover" class="absolute bottom-full mb-2 -translate-x-1/2 bg-black/80 rounded px-2 py-1 text-sm text-center whitespace-nowrap pointer-events-none" :style="{ left: `clamp(6rem, ${percent(hover.time)}, 100% - 6rem)` }">
          <span v-if="hover.text" class="block font-semibold">{{ $t(hover.text) }}</span>{{ clock(hover.time) }}
        </span>
      </div>

      <div class="flex items-center gap-4 mt-1">
        <button type="button" class="w-8 h-8" :title="playing ? $t('Pause') : $t('Play')" @click="toggle"><i :class="['fas', playing ? 'fa-pause' : 'fa-play']"></i></button>
        <span class="text-sm tabular-nums whitespace-nowrap">{{ clock(time) }} / {{ clock(length) }}</span>
        <span v-if="current" class="text-sm text-subtext truncate">{{ $t(current) }}</span>
        <span class="flex-1"></span>
        <div ref="speeds" class="relative">
          <button type="button" class="h-8 px-1 flex items-center gap-2" :title="$t('Playback speed')" :aria-expanded="menu" @click="menu = !menu">
            <span v-if="speed !== 1" class="text-sm font-semibold">{{ speed }}x</span><i class="fas fa-gear"></i>
          </button>
          <div v-if="menu" class="absolute right-0 bottom-full mb-3 bg-black/90 rounded-control py-2 min-w-[11rem]">
            <p class="px-4 pb-1 text-sm text-subtext">{{ $t('Playback speed') }}</p>
            <button v-for="option in SPEEDS" :key="option" type="button" class="w-full flex items-center gap-3 px-4 py-1.5 text-left hover:bg-white/10" :aria-pressed="speed === option" @click="setSpeed(option)">
              <i :class="['fas fa-check w-4', speed === option ? '' : 'invisible']"></i>{{ option === 1 ? $t('Normal') : option + 'x' }}
            </button>
          </div>
        </div>
        <button type="button" class="w-8 h-8" :title="full ? $t('Exit full screen') : $t('Full screen')" @click="toggleFull"><i :class="['fas', full ? 'fa-down-left-and-up-right-to-center' : 'fa-up-right-and-down-left-from-center']"></i></button>
      </div>
    </div>
  </div>
</template>

<script>
// A tutorial video with a bar of our own: the browser's has no room for sections, and hides its speed menu or has none.
// The videos have no sound, so there's no volume
import Cookies from 'js-cookie';

const SPEEDS = [1, 2, 4, 6];

export default {
  name: 'DashboardVideo',
  props: {
    src: { type: String, required: true },
    poster: String,
    // [{ text, at }], at in seconds
    chapters: { type: Array, default: () => [] },
  },
  // ok: it plays after all
  emits: ['broken', 'ok'],
  data() {
    const saved = Number(Cookies.get('dashboardvideospeed'));
    return { SPEEDS, speed: SPEEDS.includes(saved) ? saved : 1, time: 0, length: 0, playing: false, menu: false, full: false, asleep: false, hover: null };
  },
  computed: {
    sections() {
      const starts = this.chapters.length ? this.chapters : [{ text: '', at: 0 }];
      return starts.map((chapter, index) => ({ ...chapter, end: starts[index + 1]?.at ?? Math.max(this.length, chapter.at + 1) }));
    },
    current() {
      return this.sectionAt(this.time).text;
    },
    shown() {
      return !this.playing || this.menu || !this.asleep;
    },
  },
  mounted() {
    document.addEventListener('fullscreenchange', this.onFull);
    document.addEventListener('pointerdown', this.onOutside);
    this.$refs.player.focus({ preventScroll: true });
  },
  beforeUnmount() {
    clearTimeout(this.timer);
    document.removeEventListener('fullscreenchange', this.onFull);
    document.removeEventListener('pointerdown', this.onOutside);
    this.letGo?.();
  },
  methods: {
    onLoaded() {
      this.length = this.$refs.video.duration || 0;
      this.$refs.video.playbackRate = this.speed;
    },
    onPlay() {
      this.playing = true;
      this.wake();
      // timeupdate comes four times a second: too few for a smooth bar
      const step = () => {
        this.tick();
        if (this.playing && this.$refs.video) {
          requestAnimationFrame(step);
        }
      };
      step();
    },
    tick() {
      if (this.$refs.video) {
        this.time = this.$refs.video.currentTime;
      }
    },
    toggle() {
      const video = this.$refs.video;
      if (video.paused) {
        video.play().catch(() => {});
      } else {
        video.pause();
      }
    },
    seek(time) {
      this.time = this.$refs.video.currentTime = Math.min(this.length, Math.max(0, time));
    },
    setSpeed(speed) {
      this.speed = this.$refs.video.playbackRate = speed;
      this.menu = false;
      Cookies.set('dashboardvideospeed', String(speed), { expires: 365, path: '/' });
    },
    toggleFull() {
      if (document.fullscreenElement) {
        document.exitFullscreen();
      } else {
        this.$refs.player.requestFullscreen?.().catch(() => {});
      }
    },
    onFull() {
      this.full = document.fullscreenElement === this.$refs.player;
    },
    onOutside(event) {
      if (this.menu && !this.$refs.speeds.contains(event.target)) {
        this.menu = false;
      }
    },
    // The bar goes away while it plays and the pointer rests
    wake() {
      this.asleep = false;
      clearTimeout(this.timer);
      this.timer = setTimeout(() => { this.asleep = true; }, 2500);
    },
    timeAt(event) {
      const box = this.$refs.bar.getBoundingClientRect();
      return Math.min(1, Math.max(0, (event.clientX - box.left) / box.width)) * this.length;
    },
    onHover(event) {
      const time = this.timeAt(event);
      this.hover = { time, text: this.sectionAt(time).text };
    },
    grab(event) {
      const move = e => { this.seek(this.timeAt(e)); this.onHover(e); this.wake(); };
      this.letGo = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', this.letGo);
      };
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', this.letGo);
      move(event);
    },
    onKey(event) {
      const does = { ' ': this.toggle, k: this.toggle, f: this.toggleFull, ArrowLeft: () => this.seek(this.time - 5), ArrowRight: () => this.seek(this.time + 5) }[event.key];
      // Space on a button presses it
      if (!does || event.ctrlKey || event.metaKey || event.altKey || (event.key === ' ' && event.target.closest('button'))) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      this.wake();
      does();
    },
    sectionAt(time) {
      return this.sections.findLast(section => section.at <= time) || this.sections[0];
    },
    filled(section) {
      return `${100 * Math.min(1, Math.max(0, (this.time - section.at) / (section.end - section.at)))}%`;
    },
    percent(time) {
      return `${this.length ? 100 * time / this.length : 0}%`;
    },
    clock(seconds) {
      return `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
    },
  },
};
</script>
