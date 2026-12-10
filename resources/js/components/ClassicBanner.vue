<template>
  <!-- Floats where the site notice does, over the page rather than pushing it down; shown once the notice is closed,
       gone once closed itself. centred (desktop, in the strip under the nav): over the strip, centred both ways, the
       strip's own buttons clickable around it; dropped when that would cover them, on a row of its own at the bottom of
       the strip (utils/stripOverlap). Otherwise (phones) a zero-height layer under the header, below the sticky mobile header (z-40) when scrolled -->
  <div v-if="open && !waiting" :class="centred ? (dropped ? 'w-full order-last' : 'absolute inset-0 z-[1] pointer-events-none') : 'relative z-30 h-0'">
    <div :class="['flex justify-center text-sm', centred ? (dropped ? '' : 'px-4 md:px-8 h-full items-center') : 'px-4 md:px-8 absolute inset-x-0 top-0 max-md:pt-2']">
      <div ref="box" class="pointer-events-auto bg-surface-3 rounded px-4 py-3 flex items-center gap-4 w-fit max-w-[100rem] shadow-lg">
        <span>{{ $t('Welcome to the new Heroes Profile.') }} <a :href="href" class="text-lteal link-more">{{ $t('Prefer the old look? Switch to the classic design') }}</a></span>
        <button type="button" class="ml-2 hover:opacity-75" :aria-label="$t('Close')" @click="close"><basil-icon name="cross"></basil-icon></button>
      </div>
    </div>
  </div>
</template>

<script>
import Cookies from 'js-cookie';
import { watchStripOverlap } from '../utils/stripOverlap';

export default {
  name: 'ClassicBanner',
  props: {
    // The current page's path and query, to land on the same page there
    to: String,
    // Desktop: centred in the strip under the nav (nav.blade.php)
    centred: Boolean,
    // A site notice is showing: this waits until it's closed
    waitForNotice: Boolean,
  },
  data() {
    return {
      open: true,
      waiting: this.waitForNotice,
      dropped: false,
    };
  },
  mounted() {
    this._onNoticeClosed = () => { this.waiting = false; };
    window.addEventListener('site-notice-closed', this._onNoticeClosed);
    this.watchOverlap();
  },
  beforeUnmount() {
    window.removeEventListener('site-notice-closed', this._onNoticeClosed);
    this._stopOverlap?.();
  },
  watch: {
    // Shown once the notice closes: measure it then
    waiting(waiting) {
      if (!waiting) {
        this.$nextTick(() => this.watchOverlap());
      }
    },
  },
  computed: {
    href() {
      return '/Design/classic?to=' + encodeURIComponent(this.to || '/');
    },
  },
  methods: {
    watchOverlap() {
      this._stopOverlap?.();
      if (this.centred) {
        this._stopOverlap = watchStripOverlap(this, 'box', dropped => { this.dropped = dropped; });
      }
    },
    close() {
      this.open = false;
      Cookies.set('classic_banner_dismissed', '1', { expires: 365, path: '/' });
    },
  },
};
</script>
