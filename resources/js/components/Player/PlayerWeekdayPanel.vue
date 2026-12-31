<template>
  <!-- The same hourly counts, by day of the week or by hour of the day -->
  <panel-box v-if="data.weekday_data" :inner="true" :title="weekdayView === 'hour' ? $t('Time of Day') : $t('Week Day')">
    <template #right>
      <tab-button :small="true" tab1text="Week Day" tab2text="Time of Day" :ignoreclick="true" :overridedefaultside="weekdayView === 'hour' ? 'right' : 'left'" @tab-click="weekdayView = $event === 'right' ? 'hour' : 'week'"></tab-button>
    </template>
    <player-time-of-day-win-rates v-if="weekdayView === 'hour'" :data="data.weekday_data"></player-time-of-day-win-rates>
    <!-- The days spread down to the bottom of the card, level with the rank card beside it -->
    <player-weekday-win-rates v-else class="flex-1 justify-between" :data="data.weekday_data"></player-weekday-win-rates>
  </panel-box>
  <!-- Week days are only shown to the profile's owner; everyone else sees the panel's shape and why -->
  <panel-box v-else :inner="true" :title="$t('Week Day')" :link-text="authenticated ? null : $t('Log in with Battle.net to see your week day win rates')" :link-href="authenticated ? null : '/Authenticate/Battlenet'">
    <template v-if="authenticated" #right>
      <span class="text-subtext">{{ $t("Only shown to the profile's owner") }}</span>
    </template>
    <!-- Not loading, so the blocks hold still -->
    <player-weekday-win-rates class="flex-1 justify-between [&_.skeleton-text]:!animate-none" :skeleton="true"></player-weekday-win-rates>
  </panel-box>
</template>

<script>
export default {
  name: 'PlayerWeekdayPanel',
  props: {
    // The profile's data (/api/v2/player); weekday_data is only sent to the profile's owner
    data: { type: Object, required: true },
    authenticated: Boolean,
  },
  data() {
    return {
      // 'week' or 'hour'
      weekdayView: 'week',
    };
  },
};
</script>
