<template>
  <!-- One of the profile page's panels for the card's player, drawn as the profile draws it -->
  <panel-box :title="cardType.title" :subtitle="options" :loading="loading">
    <template #right>
      <a class="text-header link-more" :href="profileUrl">{{ player.battletag }} ({{ regionsmap[player.region] }})</a>
    </template>

    <!-- Storm League rank loads itself and takes no filters -->
    <player-real-rank v-if="section === 'sl_rank'" :blizzid="player.blizz_id" :region="player.region"></player-real-rank>

    <p v-else-if="errorText" class="text-subtext">{{ errorText }}</p>
    <p v-else-if="data === ''" class="text-subtext">{{ $t('No data for this player and filters') }}</p>

    <template v-else-if="data">
      <template v-if="section === 'overview'">
        <overview-stats :win-rate="data.win_rate" :stats="overviewStats"></overview-stats>
        <div v-for="topSection in topSections" :key="topSection.title" class="flex flex-col gap-4">
          <div class="flex justify-between items-baseline">
            <h3 class="text-2xl font-bold">{{ $t(topSection.title) }}</h3>
            <a class="text-header whitespace-nowrap link-more" :href="profileUrl + topSection.allPath">{{ $t(topSection.allText) }}</a>
          </div>
          <div class="flex flex-wrap gap-6">
            <group-box v-for="group in topSection.groups" :key="group.label" class="!m-0" :playerlink="true" :text="group.label" :data="group.data"></group-box>
          </div>
        </div>
        <p class="flex flex-wrap items-center gap-2"><span class="text-subtext">{{ $t('Total Time Played:') }}</span><span class="text-header">{{ formatDurationText(data.total_time_played) }}</span></p>
      </template>

      <panel-box v-else-if="section === 'roles'" :inner="true" :title="$t('Role')" link-text="All Roles" :link-href="profileUrl + '/Role'">
        <div class="flex flex-col gap-3">
          <div v-for="role in roleWinRates" :key="role.label" class="flex flex-col gap-1.5">
            <a class="text-header leading-[1.2] w-fit link-more" :href="profileUrl + '/Role/' + role.label">{{ $t(role.label) }}</a>
            <stat-bar :value="role.value.toFixed(2)" suffix="%" :color="$winRateColor(role.value)"></stat-bar>
          </div>
        </div>
      </panel-box>

      <player-party-size-panel v-else-if="section === 'party'" :data="data" link-text="Party Stats" :link-href="profileUrl + '/Party'"></player-party-size-panel>

      <player-mmr-panel v-else-if="section === 'mmr'" :data="data" :link-href="profileUrl + '/MMR'"></player-mmr-panel>

      <template v-else-if="section === 'weekday'">
        <panel-box v-if="data.weekday_data" :inner="true" :title="weekdayView === 'hour' ? $t('Time of Day') : $t('Week Day')">
          <template #right>
            <tab-button :small="true" tab1text="Week Day" tab2text="Time of Day" :ignoreclick="true" :overridedefaultside="weekdayView === 'hour' ? 'right' : 'left'" @tab-click="weekdayView = $event === 'right' ? 'hour' : 'week'"></tab-button>
          </template>
          <player-time-of-day-win-rates v-if="weekdayView === 'hour'" :data="data.weekday_data"></player-time-of-day-win-rates>
          <player-weekday-win-rates v-else :data="data.weekday_data"></player-weekday-win-rates>
        </panel-box>
        <!-- As on the profile: only the owner sees week days, unless they made them public -->
        <p v-else class="text-subtext">{{ $t("Only shown to the profile's owner") }}</p>
      </template>

      <div v-else-if="section === 'matches'">
        <p v-if="!data.matchData || !data.matchData.length" class="text-subtext">{{ $t('No data for this player and filters') }}</p>
        <template v-else>
          <game-summary-header></game-summary-header>
          <game-summary-box v-for="(item, index) in data.matchData" :key="index" :data="item"></game-summary-box>
          <a class="text-header link-more" :href="profileUrl + '/Match/History'">{{ $t('Match History') }}</a>
        </template>
      </div>
    </template>
  </panel-box>
</template>

<script>
import { formatDurationText } from '../../utils/formatDuration';

export default {
  name: 'DashboardProfilePanel',
  inject: ['dashboardFetch', 'regionsmap'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // Its section says which profile panel: overview, roles, party, mmr, weekday, matches, sl_rank
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      data: null,
      loading: false,
      errorText: null,
      // Week Day panel: 'week' or 'hour'
      weekdayView: 'week',
    };
  },
  computed: {
    section() {
      return this.cardType.section;
    },
    player() {
      return this.card.filters.players[0];
    },
    profileUrl() {
      return `/Player/${this.player.battletag}/${this.player.blizz_id}/${this.player.region}`;
    },
    // The profile page's overview numbers
    overviewStats() {
      return [
        { label: 'First To Ten', value: this.data.first_to_ten_win_rate.toFixed(2) + '%' },
        { label: 'Second To Ten', value: this.data.second_to_ten_win_rate.toFixed(2) + '%' },
        { label: 'Wins', value: this.data.wins.toLocaleString('en-US') },
        { label: 'Losses', value: this.data.losses.toLocaleString('en-US') },
        { label: 'KDR', value: this.data.kdr },
        { label: 'KDA', value: this.data.kda },
        { label: 'MVP', value: this.data.mvp_rate.toFixed(2) + '%' },
        { label: 'AVG. Time On Fire', value: formatDurationText(this.data.average_time_on_fire) },
      ];
    },
    topSections() {
      return [
        { title: 'Heroes', allText: 'All Heroes', allPath: '/Hero', groups: [
          { label: 'Most Played', data: this.data.heroes_three_most_played },
          { label: 'Highest Win Rate', data: this.data.heroes_three_highest_win_rate },
          { label: 'Latest Played', data: this.data.heroes_three_latest_played },
        ] },
        { title: 'Maps', allText: 'All Maps', allPath: '/Map', groups: [
          { label: 'Most Played', data: this.data.maps_three_most_played },
          { label: 'Highest Win Rate', data: this.data.maps_three_highest_win_rate },
          { label: 'Latest Played', data: this.data.maps_three_latest_played },
        ] },
      ];
    },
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
  watch: {
    // Saved settings come back as a new filters object
    'card.filters': {
      handler() {
        this.load();
      },
      immediate: true,
    },
  },
  methods: {
    formatDurationText,
    async load() {
      if (this.section === 'sl_rank') {
        return;
      }
      const { players, ...params } = this.card.filters;
      // Only the latest load is drawn, if the settings change while one is still out
      const run = this.run = (this.run || 0) + 1;
      this.loading = true;
      this.errorText = null;
      this.data = null;
      try {
        const data = await this.dashboardFetch(this.cardType.endpoint, { ...params, ...this.player });
        if (run === this.run) {
          this.data = data;
        }
      } catch (error) {
        if (run !== this.run) {
          return;
        }
        this.errorText = error?.response?.status === 403
          ? this.$t('Private profile')
          : (this.$loadError(error, () => {})?.message || this.$t('This card could not load. Please try again later.'));
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>
