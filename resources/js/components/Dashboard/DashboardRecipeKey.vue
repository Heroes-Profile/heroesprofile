<template>
  <!-- What a recipe's row is: its hero, build, talent, map... -->
  <span v-if="['hero', 'ally', 'enemy'].includes(group)" class="flex items-center gap-3">
    <hero-image-wrapper v-if="hero" class="shrink-0" :hero="hero"></hero-image-wrapper>{{ $heroName(value) }}
  </span>
  <build-code v-else-if="group === 'build'" :build="value" :hero="hero || {}" show="talents" align="start" :empty-slots="true"></build-code>
  <span v-else-if="group.startsWith('talent_')" class="flex items-center gap-3">
    <template v-if="value"><talent-image-wrapper class="shrink-0" :talent="value"></talent-image-wrapper>{{ value.title }}</template>
    <template v-else>-</template>
  </span>
  <span v-else>{{ text }}</span>
</template>

<script>
export default {
  name: 'DashboardRecipeKey',
  props: {
    group: { type: String, required: true },
    // The row's value for it, and that in words
    value: { default: null },
    text: { default: '' },
    // The row's hero, from the site's list
    hero: { type: Object, default: null },
  },
};
</script>
