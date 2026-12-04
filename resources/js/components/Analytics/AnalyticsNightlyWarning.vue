<template>
  <!-- On a processed game the nightly coaching tables don't have yet; sits on the top right of its Analyze button -->
  <round-image class="!absolute -top-2 -right-1.5 z-10 [&>span]:!text-[0.6875rem]" size="small" icon="fa-solid fa-triangle-exclamation" title="info" popupsize="large">
    <p class="font-normal whitespace-normal">{{ $t('Coaching, Sessions, Positioning and Objectives & Bosses include this game after the nightly update, daily at 14:00 UTC.') }}</p>
  </round-image>
</template>

<script>
export default {
  name: 'AnalyticsNightlyWarning',
};
</script>
