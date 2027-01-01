<template>
  <!-- The NGS teams with games in a season; picking one gives its page's query -->
  <div class="nodrag nopan nowheel w-[22rem] my-2 text-base font-normal normal-case">
    <single-select-filter v-if="teams" text="Team" :compact="true" :hidelabel="true" :disabledeselectfilters="true" placeholder="Pick a team" :values="teams.map(teamOption)" :default-value="team || ''" @input-changed="pick($event.value)"></single-select-filter>
    <p v-else-if="error" class="text-sm text-subtext">{{ error }}</p>
    <div v-else class="skeleton-text h-10"></div>
  </div>
</template>

<script>
import ngsTeams from '../../utils/ngsTeams';

export default {
  name: 'DashboardTeamPicker',
  mixins: [ngsTeams],
  props: {
    season: { type: [Number, String], default: null },
    team: { type: String, default: '' },
  },
  emits: ['pick'],
  methods: {
    pick(name) {
      const team = this.teams.find(item => item.team_name === name);
      if (team && name !== this.team) {
        const values = { esport: 'NGS', team: name, season: this.season, division: team.division };
        this.$emit('pick', { query: new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString() });
      }
    },
  },
};
</script>
