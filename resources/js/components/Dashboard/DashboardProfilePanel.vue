<template>
  <!-- One of the profile page's panels for the card's player. With no frame it's the page's own card and nothing else -->
  <template v-if="card.filters.bare">
    <player-real-rank v-if="section === 'sl_rank'" :key="profileUrl" class="flex-1" :blizzid="player.blizz_id" :region="player.region"></player-real-rank>
    <player-overview-card v-else-if="data && section === 'overview'" class="flex-1" :data="data" :battletag="player.battletag" :blizzid="player.blizz_id" :region="player.region" :real-rank="realRank" :regionsmap="regionsmap"></player-overview-card>
    <player-roles-panel v-else-if="data && section === 'roles'" class="flex-1" :data="data" :profile-url="profileUrl"></player-roles-panel>
    <player-party-size-panel v-else-if="data && section === 'party'" class="flex-1" :data="data" link-text="Party Stats" :link-href="profileUrl + '/Party'"></player-party-size-panel>
    <player-mmr-panel v-else-if="data && section === 'mmr'" class="flex-1" :data="data" :link-href="profileUrl + '/MMR'"></player-mmr-panel>
    <player-weekday-panel v-else-if="data && section === 'weekday'" class="flex-1" :data="data" :authenticated="loggedIn"></player-weekday-panel>
    <panel-box v-else-if="data && section === 'matches' && data.matchData" class="flex-1" :title="$t('Recent Matches')" link-text="Match History" :link-href="profileUrl + '/Match/History'" :divider="false">
      <div>
        <game-summary-header></game-summary-header>
        <game-summary-box v-for="(item, index) in data.matchData" :key="index" :data="item" v-bind="dashboardPageDefaults.matches"></game-summary-box>
      </div>
    </panel-box>
    <!-- Loading, or why there's nothing -->
    <dashboard-skeleton v-else-if="loading" class="flex-1 [&>*]:flex-1" :card="card" :card-type="cardType"></dashboard-skeleton>
    <panel-box v-else class="flex-1" :inner="section !== 'matches'">
      <p class="text-subtext">{{ errorText || $t('No data for this player and filters') }}</p>
    </panel-box>
  </template>
  <panel-box v-else :title="cardType.title" :subtitle="options" :loading="loading">
    <template #right>
      <a class="text-header link-more" :href="profileUrl">{{ player.battletag }} ({{ regionsmap[player.region] }})</a>
    </template>

    <!-- Storm League rank loads itself and takes no filters -->
    <player-real-rank v-if="section === 'sl_rank'" :key="profileUrl" :blizzid="player.blizz_id" :region="player.region"></player-real-rank>

    <p v-else-if="errorText" class="text-subtext">{{ errorText }}</p>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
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

      <player-roles-panel v-else-if="section === 'roles'" :data="data" :profile-url="profileUrl"></player-roles-panel>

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
          <game-summary-box v-for="(item, index) in data.matchData" :key="index" :data="item" v-bind="dashboardPageDefaults.matches"></game-summary-box>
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
  inject: ['dashboardFetch', 'dashboardPageDefaults', 'regionsmap'],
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
      // For the overview's badge
      realRank: null,
      loggedIn: !!window.loggedIn,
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
    async loadRank() {
      if (this.section !== 'overview' || !this.card.filters.bare || this.rankOf === this.profileUrl) {
        return;
      }
      const of = this.rankOf = this.profileUrl;
      this.realRank = null;
      const rank = await this.dashboardFetch('/api/v2/player/realrank', { blizz_id: this.player.blizz_id, region: this.player.region }).catch(() => null);
      if (of === this.rankOf) {
        this.realRank = rank;
      }
    },
    async load() {
      if (this.section === 'sl_rank') {
        return;
      }
      const { players, bare, ...params } = this.card.filters;
      // Only the latest load is drawn, if the settings change while one is still out
      const run = this.run = (this.run || 0) + 1;
      this.loading = true;
      this.errorText = null;
      this.data = null;
      this.loadRank();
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
        if (run === this.run) {
          this.loading = false;
        }
      }
    },
  },
};
</script>
