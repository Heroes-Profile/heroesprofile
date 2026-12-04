<template>
  <!-- Under the nav like the header alert; gone entirely once closed -->
  <div v-if="open" class="flex justify-center px-4 md:px-8 pb-4 max-md:pt-2 text-sm">
    <div class="bg-surface-3 rounded px-4 py-3 flex items-center gap-4 w-fit max-w-[100rem] shadow-lg">
      <span>{{ $t('Welcome to the new Heroes Profile.') }} <a :href="href" class="text-lteal link-more">{{ $t('Prefer the old look? Switch to the classic design') }}</a></span>
      <button type="button" class="ml-2 hover:opacity-75" :aria-label="$t('Close')" @click="close"><basil-icon name="cross"></basil-icon></button>
    </div>
  </div>
</template>

<script>
import Cookies from 'js-cookie';

export default {
  name: 'ClassicBanner',
  props: {
    // The current page's path and query, to land on the same page there
    to: String,
  },
  data() {
    return {
      open: true,
    };
  },
  computed: {
    href() {
      return '/Design/classic?to=' + encodeURIComponent(this.to || '/');
    },
  },
  methods: {
    close() {
      this.open = false;
      Cookies.set('classic_banner_dismissed', '1', { expires: 365, path: '/' });
    },
  },
};
</script>
