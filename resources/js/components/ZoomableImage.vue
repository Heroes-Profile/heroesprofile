<template>
  <!-- A screenshot that opens full size on click, as the Auto Battler setup guide's. imgClass sizes the picture in the
       page; the button around it takes its size. Closed with ×, a click outside, or Escape (modal-box) -->
  <button type="button" v-bind="$attrs" class="block shrink-0 cursor-zoom-in" :aria-label="$t('Enlarge screenshot')" @click="zoomed = true">
    <img :src="src" :alt="alt" :class="imgClass" :loading="lazy ? 'lazy' : null"/>
  </button>
  <modal-box v-if="zoomed" width="max-w-[64rem]" container-class="bg-surface-4 rounded p-4 relative" @close="zoomed = false">
    <button type="button" class="absolute top-2 right-2 w-8 h-8 rounded-full bg-surface-1 hover:bg-surface-3 flex items-center justify-center" :aria-label="$t('Close')" @click="zoomed = false"><basil-icon name="cross"></basil-icon></button>
    <img :src="src" :alt="alt" class="w-full h-auto max-h-[80vh] object-contain rounded">
  </modal-box>
</template>

<script>
export default {
  name: 'ZoomableImage',
  // Two roots (the button and the popup): classes given to it go on the button
  inheritAttrs: false,
  props: {
    src: String,
    alt: String,
    imgClass: { type: [String, Array, Object], default: 'w-full rounded' },
    lazy: { type: Boolean, default: false },
  },
  data() {
    return {
      zoomed: false,
    };
  },
};
</script>
