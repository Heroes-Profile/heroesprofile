<template>
  <!-- Who the NGS scouting report is on: the team you play next, and yours to compare maps with -->
  <div :class="['nodrag nopan nowheel gap-4', stacked ? 'flex flex-col' : ['grid', columns]]">
    <single-select-filter v-if="part !== 'theirs'" :key="`season ${season}`" text="Season" :compact="true" :disabledeselectfilters="true" :values="dashboardFilters.ngs_seasons || []" :default-value="season" @input-changed="set({ season: $event.value, division: null })"></single-select-filter>
    <template v-if="teams">
      <single-select-filter v-if="part !== 'yours'" :key="`division ${season} ${given.division}`" text="Division" :compact="true" placeholder="All divisions" :values="divisions" :default-value="given.division || ''" @input-changed="pickDivision($event.value)"></single-select-filter>
      <single-select-filter v-if="part !== 'yours'" :key="`team ${season} ${given.division} ${given.team}`" :text="part === 'theirs' ? 'Team' : 'Their Team'" :compact="true" :disabledeselectfilters="true" placeholder="Pick a team" :values="options" :default-value="known(given.team)" @input-changed="pickTeam($event.value)"></single-select-filter>
      <single-select-filter v-if="part !== 'theirs'" :key="`mine ${season} ${given.mine}`" text="Your Team" :compact="true" placeholder="Pick a team (optional)" :values="teams.map(teamOption)" :default-value="known(given.mine)" @input-changed="set({ mine: $event.value })"></single-select-filter>
    </template>
    <p v-else-if="error" class="text-sm text-subtext">{{ error }}</p>
    <template v-else>
      <div v-for="index in { theirs: 2, yours: 1 }[part] || 3" :key="index" class="skeleton-text h-10 self-end"></div>
    </template>
  </div>
</template>

<script>
import ngsTeams from '../../utils/ngsTeams';

export default {
  name: 'DashboardScoutingPicker',
  mixins: [ngsTeams],
  inject: ['dashboardFilters'],
  props: {
    // season, division, team and mine
    query: { type: String, default: '' },
    stacked: Boolean,
    // 'theirs' or 'yours' alone, where their team is a card of its own; '' for all
    part: { type: String, default: '' },
  },
  emits: ['pick'],
  computed: {
    given() {
      return Object.fromEntries(new URLSearchParams(this.query));
    },
    season() {
      const seasons = this.dashboardFilters.ngs_seasons || [];
      return (seasons.find(season => String(season.code) === this.given.season) || seasons[0])?.code;
    },
    columns() {
      return { theirs: 'grid-cols-[10rem_minmax(0,1fr)]', yours: 'grid-cols-[8rem_minmax(0,1fr)]' }[this.part] || 'grid-cols-[8rem_12rem_minmax(0,1fr)_minmax(0,1fr)]';
    },
    divisions() {
      return [...new Set(this.teams.map(team => team.division).filter(Boolean))].sort().map(division => ({ code: division, name: division, label: division }));
    },
    options() {
      return this.teams.filter(team => !this.given.division || team.division === this.given.division).map(this.teamOption);
    },
  },
  methods: {
    // A team from another season isn't in this one's list
    known(name) {
      return this.teams.some(team => team.team_name === name) ? name : '';
    },
    set(patch) {
      const values = { ...this.given, season: this.season, ...patch };
      this.$emit('pick', { query: new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString() });
    },
    pickDivision(division) {
      const stays = !division || this.teams.some(team => team.team_name === this.given.team && team.division === division);
      this.set({ division, ...(stays ? {} : { team: null }) });
    },
    pickTeam(name) {
      this.set({ team: name, division: this.teams.find(team => team.team_name === name)?.division });
    },
  },
};
</script>
