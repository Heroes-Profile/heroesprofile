<template>
  <!-- The home page's cards: an icon over a title, text and buttons (#buttons) -->
  <div class="flex flex-col text-center">
    <i :class="[icon, 'text-[5rem]']"></i>
    <h3 class="text-3xl font-semibold mt-6 mb-4">{{ $t(title) }}</h3>
    <p class="text-sm text-left mb-8"><slot></slot></p>
    <div class="flex flex-wrap gap-4 mt-auto"><slot name="buttons"></slot></div>
  </div>
</template>

<script>
export default {
  name: 'FeatureCard',
  props: {
    icon: { type: String, required: true },
    title: { type: String, required: true },
  },
};
</script>
