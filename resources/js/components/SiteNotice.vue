<template>
  <!-- The site notices (site_notice, and the uploader's while a release is new): under the nav, floating over the page
       rather than pushing it down (a zero-height layer), one above the other; each gone once closed. header_alert is the
       bar across the top of the page (layouts/app) -->
  <!-- centred (desktop, in the strip under the nav): over the strip, centred both ways; the strip's own buttons stay
       clickable around it. Otherwise (phones) a zero-height layer under the header, below the sticky mobile header (z-40) when scrolled -->
  <!-- Dropped to a row of its own at the bottom of the strip when, centred, it would cover the strip's buttons
       (utils/stripOverlap), or when two are open: taller than the strip -->
  <div v-if="visible.length" :class="centred ? (rowOfItsOwn ? 'w-full order-last' : 'absolute inset-0 z-[1] pointer-events-none') : 'relative z-30 h-0'">
    <div :class="['flex justify-center text-sm', centred ? (rowOfItsOwn ? '' : 'px-4 md:px-8 h-full items-center') : 'px-4 md:px-8 absolute inset-x-0 top-0 max-md:pt-2']">
      <div ref="box" class="flex flex-col items-center gap-2 max-md:hidden">
        <div v-for="notice in visible" :key="notice.cookie" :class="['pointer-events-auto rounded px-4 py-3 flex items-center gap-4 w-fit max-w-[100rem] shadow-lg', notice.background]">
          <basil-icon name="notification"></basil-icon>
          <div v-html="notice.alert"></div>
          <button type="button" class="ml-2 hover:opacity-75" :aria-label="$t('Close')" @click="close(notice)"><basil-icon name="cross"></basil-icon></button>
        </div>
      </div>
      <div class="flex flex-col gap-2 w-full md:hidden">
        <details v-for="notice in visible" :key="notice.cookie" :class="['pointer-events-auto group rounded px-4 py-3 w-full shadow-lg', notice.background]">
          <summary class="cursor-pointer list-none flex items-center gap-2">
            <basil-icon name="notification"></basil-icon>
            <span>{{ $t('Site update.') }} <span class="link group-open:hidden">{{ $t('Read more') }}</span></span>
            <button type="button" class="ml-auto hover:opacity-75" :aria-label="$t('Close')" @click.prevent="close(notice)"><basil-icon name="cross"></basil-icon></button>
          </summary>
          <div v-html="notice.alert"></div>
        </details>
      </div>
    </div>
  </div>
</template>

<script>
import Cookies from 'js-cookie';
import { watchStripOverlap } from '../utils/stripOverlap';

export default {
  name: 'SiteNotice',
  props: {
    // [{ alert, dismissKey, cookie, background }]. alert is HTML (admin-written for site_notice), so it can carry links
    notices: Array,
    // Desktop: centred in the strip under the nav (nav.blade.php)
    centred: Boolean,
  },
  data() {
    return {
      closed: [],
      dropped: false,
    };
  },
  computed: {
    visible() {
      return this.notices.filter(notice => !this.closed.includes(notice.cookie));
    },
    rowOfItsOwn() {
      return this.dropped || this.visible.length > 1;
    },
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
    close(notice) {
      this.closed.push(notice.cookie);
      Cookies.set(notice.cookie, notice.dismissKey, { expires: 365, path: '/' });
    },
  },
};
</script>
