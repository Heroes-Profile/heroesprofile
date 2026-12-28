<template>
  <!-- A talent build the way the site shows it: seven talent squares, then its in-game copy code with a copy icon.
       show="talents" or show="code" draws one part, for tables that split them into columns. -->
  <div :class="['flex flex-col gap-2', alignClass]">
    <div v-if="show !== 'code'" :class="['flex', size === 'tile' ? 'flex-wrap gap-3 max-md:gap-2' : 'flex-nowrap gap-1.5']">
      <span v-for="(level, index) in LEVELS" :key="level" class="flex flex-col items-center gap-1">
        <talent-image-wrapper v-if="build[level] || !emptySlots" :talent="build[level]" :size="size" :popup-hoverable="popupHoverable"></talent-image-wrapper>
        <span v-else :class="['block rounded bg-surface-3', size === 'tile' ? 'w-16 h-16' : 'w-[var(--talent-size,2.625rem)] h-[var(--talent-size,2.625rem)]']"></span>
        <span v-if="levels" class="text-sm font-semibold text-subtext">{{ talentLevels(hero)[index] }}</span>
      </span>
    </div>
    <div v-if="show !== 'talents' && code" :class="['flex', alignClass]">
      <button type="button" class="group/copy inline-flex items-center gap-2 rounded bg-black/20 hover:bg-black/30 transition-colors px-3 py-1.5 text-sm text-white" :title="$t(copied ? $t('Copied') : $t('Copy build to paste into the in-game chat'))" :aria-label="$t(copied ? $t('Copied') : $t('Copy build'))" @click.stop.prevent="copy">
        <span v-if="!copyOnly">{{ code }}</span>
        <i :class="[copied ? 'fas fa-check text-lteal' : 'fas fa-copy group-hover/copy:text-lteal', 'text-xs transition-colors']"></i>
      </button>
    </div>
  </div>
</template>

<script>
const LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];
import { talentLevels } from '../utils/talentLevels';


export default {
  name: 'BuildCode',
  props: {
    // An object with level_one ... level_twenty talents
    build: {
      type: Object,
      required: true,
    },
    // The hero the build is for; its build_copy_name goes in the code
    hero: {
      type: Object,
      required: true,
    },
    // all, talents or code
    show: {
      type: String,
      default: 'all',
    },
    // center, start or end
    align: {
      type: String,
      default: 'center',
    },
    // talent (42px) or tile (64px, for a single featured build)
    size: {
      type: String,
      default: 'talent',
    },
    // The talent level under each talent
    levels: Boolean,
    // An empty square for each level not reached
    emptySlots: Boolean,
    // Only the copy icon, without the code text
    copyOnly: Boolean,
    // true: talent popups stay open while the pointer moves onto them
    popupHoverable: {
      type: Boolean,
      default: false,
    },
  },
  data() {
    return {
      LEVELS,
      copied: false,
      timer: null,
    };
  },
  computed: {
    // The in-game chat code, e.g. [T1121113,Abathur]
    code() {
      if (!this.build.level_one || !this.hero) {
        return null;
      }
      return '[T' + LEVELS.map(level => this.build[level] ? this.build[level].sort : '0').join('') + ',' + this.hero.build_copy_name + ']';
    },
    alignClass() {
      return { center: 'items-center justify-center', start: 'items-start justify-start', end: 'items-end justify-end' }[this.align];
    },
  },
  beforeUnmount() {
    clearTimeout(this.timer);
  },
  methods: {
    talentLevels,
    async copy() {
      try {
        await navigator.clipboard.writeText(this.code);
      } catch (error) {
        // The browser refused the clipboard
        return;
      }
      this.copied = true;
      clearTimeout(this.timer);
      this.timer = setTimeout(() => { this.copied = false; }, 2000);
    },
  },
};
</script>
