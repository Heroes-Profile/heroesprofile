<template>
  <!-- The site notice (site_notice): under the nav, floating over the page rather than pushing it down (a zero-height
       layer); gone once closed. header_alert is the bar across the top of the page (layouts/app) -->
  <!-- centred (desktop, in the strip under the nav): over the strip, centred both ways; the strip's own buttons stay
       clickable around it. Otherwise (phones) a zero-height layer under the header, below the sticky mobile header (z-40) when scrolled -->
  <!-- Dropped to a row of its own at the bottom of the strip when, centred, it would cover the strip's buttons
       (utils/stripOverlap) -->
  <div v-if="open" :class="centred ? (dropped ? 'w-full order-last' : 'absolute inset-0 z-[1] pointer-events-none') : 'relative z-30 h-0'">
    <div :class="['flex justify-center text-sm', centred ? (dropped ? '' : 'px-4 md:px-8 h-full items-center') : 'px-4 md:px-8 absolute inset-x-0 top-0 max-md:pt-2']">
      <div ref="box" class="pointer-events-auto bg-red rounded px-4 py-3 flex items-center gap-4 w-fit max-w-[100rem] shadow-lg max-md:hidden">
        <basil-icon name="notification"></basil-icon>
        <div v-html="alert"></div>
        <button type="button" class="ml-2 hover:opacity-75" :aria-label="$t('Close')" @click="close"><basil-icon name="cross"></basil-icon></button>
      </div>
      <details class="pointer-events-auto group bg-red rounded px-4 py-3 w-full shadow-lg md:hidden">
        <summary class="cursor-pointer list-none flex items-center gap-2">
          <basil-icon name="notification"></basil-icon>
          <span>{{ $t('Site update.') }} <span class="link group-open:hidden">{{ $t('Read more') }}</span></span>
          <button type="button" class="ml-auto hover:opacity-75" :aria-label="$t('Close')" @click.prevent="close"><basil-icon name="cross"></basil-icon></button>
        </summary>
        <div v-html="alert"></div>
      </details>
    </div>
  </div>
</template>

<script>
import Cookies from 'js-cookie';
import { watchStripOverlap } from '../utils/stripOverlap';

export default {
  name: 'SiteNotice',
  props: {
    // Admin-written HTML from site_notice, so it can carry links
    alert: String,
    dismissKey: String,
    // Desktop: centred in the strip under the nav (nav.blade.php)
    centred: Boolean,
  },
  data() {
    return {
      open: true,
      dropped: false,
    };
  },
  mounted() {
    if (this.centred) {
      this._stopOverlap = watchStripOverlap(this, 'box', dropped => { this.dropped = dropped; });
    }
  },
  beforeUnmount() {
    this._stopOverlap?.();
  },
  methods: {
    close() {
      this.open = false;
      Cookies.set('site_notice_dismissed', this.dismissKey, { expires: 365, path: '/' });
      // The classic design banner waits for this to close
      window.dispatchEvent(new Event('site-notice-closed'));
    },
  },
};
</script>
