<template>
  <!-- On a game the coaching tables haven't taken in yet; sits on the top right of its Analyze button -->
  <round-image class="!absolute -top-2 -right-1.5 z-10 [&>span]:!text-2xs" size="small" icon="fa-solid fa-triangle-exclamation" title="info" popupsize="large">
    <p class="font-normal whitespace-normal">{{ $t('Coaching, Sessions, Positioning and Objectives & Bosses include this game a minute or two after the rest of Analytics.') }}</p>
  </round-image>
</template>

<script>
export default {
  name: 'AnalyticsNightlyWarning',
};
</script>
