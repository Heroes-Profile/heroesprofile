<template>
  <!-- What a picker or a page's top picks, on the board itself and in its instructions -->
  <!-- The portrait is as tall as the dropdown, so this picker is as tall as the others -->
  <div v-if="kind === 'block_hero'" class="flex items-center gap-3">
    <hero-image-wrapper v-if="heroRow" class="shrink-0" :hero="heroRow"></hero-image-wrapper>
    <!-- Drawn again when it's picked somewhere else -->
    <single-select-filter :key="content.hero" text="Hero" :compact="true" :hidelabel="true" :values="heroOptions" :default-value="content.hero || ''" @input-changed="set({ hero: $event.value || '' })"></single-select-filter>
  </div>
  <div v-else-if="kind === 'block_player' || kind === 'block_player_top'" class="flex flex-col gap-3">
    <span v-if="player" class="font-semibold text-white">{{ player.battletag }} <span class="text-subtext">({{ regionsmap[player.region] }})</span></span>
    <dashboard-player-search @pick="set({ player: $event })"></dashboard-player-search>
    <multi-select-filter v-if="kind === 'block_player_top'" v-bind="listProps" @input-changed="pickFromList($event.value)" @dropdown-opened="listOpen = true" @dropdown-closed="listOpen = false; saveList()"></multi-select-filter>
  </div>
  <dashboard-timeframes v-else-if="kind === 'block_timeframe'" :timeframe="content.timeframe" :type="content.timeframe_type" :hidelabel="true" :on-close="true" @change="set($event)"></dashboard-timeframes>
  <dashboard-scouting-picker v-else-if="kind === 'block_global_top' && content.page === 'ngs_scouting_report'" class="w-full" :stacked="true" :part="dashboardCanvas.hasTeamCard(card) ? 'yours' : ''" :query="content.query || ''" @pick="set($event)"></dashboard-scouting-picker>
  <!-- Kept in the report's top, so the two always agree -->
  <dashboard-scouting-picker v-else-if="reportTop" class="w-full" part="theirs" :stacked="stacked" :query="reportTop.content?.query || ''" @pick="dashboardCanvas.setContent(reportTop, $event)"></dashboard-scouting-picker>
  <p v-else-if="kind === 'block_ngs_team'" class="text-subtext">{{ $t('Draw an arrow from it to the top of an NGS Scouting Report, or put it in a group with one.') }}</p>
  <dashboard-team-picker v-else-if="kind === 'block_global_top'" :key="content.query" class="!w-full !my-0" :season="query.get('season')" :team="query.get('team') || ''" @pick="set($event)"></dashboard-team-picker>
  <multi-select-filter v-else-if="list" v-bind="listProps" @input-changed="pickFromList($event.value)" @dropdown-opened="listOpen = true" @dropdown-closed="listOpen = false; saveList()"></multi-select-filter>
</template>

<script>
import { LIST_PICKERS } from '../../utils/pickers';

export default {
  name: 'DashboardPickerInput',
  inject: ['dashboardCanvas', 'dashboardFilters', 'dashboardPageDefaults', 'regionsmap'],
  props: {
    card: { type: Object, required: true },
    // One above the other, where it's narrow
    stacked: { type: Boolean, default: true },
  },
  data() {
    return {
      // A list's ticks while it's open
      listOpen: false,
      ticks: null,
    };
  },
  computed: {
    kind() {
      return this.card.card_type;
    },
    content() {
      return { ...this.dashboardCanvas.cardTypes.items[this.kind]?.content, ...this.card.content };
    },
    // A page top's own player, or the one its bigger group or an arrow gives it
    player() {
      return this.content.player || (this.kind === 'block_player_top' ? this.dashboardCanvas.linkedPlayer(this.card) : null);
    },
    reportTop() {
      return this.kind === 'block_ngs_team' ? this.dashboardCanvas.reportTop(this.card) : null;
    },
    query() {
      return new URLSearchParams(this.content.query || '');
    },
    heroOptions() {
      return this.dashboardFilters.heroes.map(hero => ({ code: hero.name, name: hero.label || hero.name }));
    },
    heroRow() {
      return (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === this.content.hero) || null;
    },
    list() {
      return LIST_PICKERS[this.kind === 'block_player_top' ? 'block_game_type' : this.kind] || null;
    },
    picked() {
      const linked = this.kind === 'block_player_top' && !this.content.game_type && this.dashboardCanvas.linkedTypes(this.card)?.types;
      return linked || this.content[this.list.key] || (this.kind === 'block_player_top' ? this.dashboardPageDefaults.player_game_types : null) || [];
    },
    listProps() {
      const values = {
        game_type: () => this.dashboardFilters.game_types_full,
        maps: () => this.dashboardFilters.game_maps.map(map => ({ code: map.name, name: map.label || map.name })),
        roles: () => this.dashboardFilters.role.map(role => ({ code: role.code, name: role.name })),
      }[this.list.key]();
      return { text: this.list.text, compact: true, hidelabel: true, nosearch: values.length < 10, values, defaultValue: this.picked, trackclosure: true };
    },
  },
  methods: {
    set(patch) {
      this.dashboardCanvas.setContent(this.card, patch);
    },
    // Kept once the list closes, not at every tick, as the Timeframe Picker
    pickFromList(ticks) {
      this.ticks = [...ticks];
      if (!this.listOpen) {
        this.saveList();
      }
    },
    saveList() {
      if (this.ticks && JSON.stringify(this.ticks) !== JSON.stringify(this.picked)) {
        this.set({ [this.list.key]: this.ticks });
      }
      this.ticks = null;
    },
  },
};
</script>
