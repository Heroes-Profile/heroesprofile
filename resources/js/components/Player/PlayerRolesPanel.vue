<template>
  <!-- The profile's win rate by role -->
  <panel-box :inner="true" :title="$t('Role')" link-text="All Roles" :link-href="profileUrl + '/Role'">
    <!-- Spread over the card, so it and the party card beside it line up -->
    <div class="flex-1 flex flex-col justify-between gap-3">
      <div v-for="role in roleWinRates" :key="role.label" class="flex flex-col gap-1.5">
        <a class="text-header leading-[1.2] w-fit link-more" :href="profileUrl + '/Role/' + role.label">{{ $t(role.label) }}</a>
        <stat-bar :value="role.value.toFixed(2)" suffix="%" :color="$winRateColor(role.value)"></stat-bar>
      </div>
    </div>
  </panel-box>
</template>

<script>
export default {
  name: 'PlayerRolesPanel',
  props: {
    // The profile's data (/api/v2/player)
    data: { type: Object, required: true },
    profileUrl: String,
  },
  computed: {
    roleWinRates() {
      return [
        { label: 'Bruiser', value: this.data.bruiser_win_rate },
        { label: 'Healer', value: this.data.healer_win_rate },
        { label: 'Melee Assassin', value: this.data.melee_assassin_win_rate },
        { label: 'Ranged Assassin', value: this.data.ranged_assassin_win_rate },
        { label: 'Support', value: this.data.support_win_rate },
        { label: 'Tank', value: this.data.tank_win_rate },
      ];
    },
  },
};
</script>
