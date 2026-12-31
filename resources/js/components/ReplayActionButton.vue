<template>
  <!-- A game row's Download / Watch / Analyze icon. Hovering says what it does; on phones and tablets a tap opens
       that instead of following the link, with a button through to the page -->
  <icon-with-hover popupsize="fit">
    <template #trigger>
      <a class="hover:text-lteal" :href="href" :aria-label="$t(label)" @click="tapOpensPopup"><slot></slot></a>
    </template>
    <p>{{ $t(description) }}</p>
    <custom-button class="md:hidden mt-3 w-full" :href="href" :text="label" :alt="label" size="small"></custom-button>
  </icon-with-hover>
</template>

<script>
import { layoutMedia } from '../utils/layoutWidth';
export default {
  name: 'ReplayActionButton',
  props: {
    href: { type: String, required: true },
    label: { type: String, required: true },
    description: { type: String, required: true },
  },
  methods: {
    // The nav's breakpoint for its phone and tablet layout; icon-with-hover then pins the popup open
    tapOpensPopup(event) {
      if (layoutMedia('(max-width: 1023.98px)').matches) {
        event.preventDefault();
      }
    },
  },
};
</script>
