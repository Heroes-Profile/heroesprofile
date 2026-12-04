<template>
  <panel-box :title="title" :subtitle="takeaway" :divider="false">
    <!-- How it's worked out, behind the info icon beside the title -->
    <template v-if="$slots.info" #title>
      <round-image class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
        <div class="text-sm p-2 text-left"><slot name="info"></slot></div>
      </round-image>
    </template>
    <template v-if="$slots.right" #right><slot name="right"></slot></template>
    <slot></slot>
  </panel-box>
</template>

<script>
// One section of an analytics tab: a panel with the title, the one-line answer under it so players don't have to
// read to get to it, and the section's charts and tables inside.
export default {
  name: 'AnalyticsHeading',
  props: {
    title: String,
    takeaway: String,
  },
};
</script>
