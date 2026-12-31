<template>
  <!-- The NGS teams with games in a season; picking one gives its page's query -->
  <div class="nodrag nopan nowheel w-[22rem] my-2 text-base font-normal normal-case">
    <single-select-filter v-if="teams" text="Team" :compact="true" :hidelabel="true" :disabledeselectfilters="true" placeholder="Pick a team" :values="options" :default-value="team || ''" @input-changed="pick($event.value)"></single-select-filter>
    <p v-else-if="error" class="text-sm text-subtext">{{ error }}</p>
    <div v-else class="skeleton-text h-10"></div>
  </div>
</template>

<script>
export default {
  name: 'DashboardTeamPicker',
  inject: ['dashboardPost'],
  props: {
    season: { type: [Number, String], default: null },
    team: { type: String, default: '' },
  },
  emits: ['pick'],
  data() {
    return {
      teams: null,
      error: null,
    };
  },
  computed: {
    options() {
      return this.teams.map(({ team_name: name, division }) => {
        const shown = this.$ngsTeam(name).name;
        return { code: name, name, label: division ? `${shown} (${this.$t('Division :division', { division })})` : shown };
      });
    },
  },
  watch: {
    season: {
      handler() {
        this.load();
      },
      immediate: true,
    },
  },
  methods: {
    async load() {
      const { season } = this;
      this.teams = null;
      this.error = null;
      try {
        const teams = await this.dashboardPost('/api/v1/esports/ngs/teams', { season, division: null });
        if (season === this.season) {
          this.teams = Array.isArray(teams) ? teams : [];
        }
      } catch (error) {
        if (season === this.season) {
          this.error = this.$loadError(error, () => this.load())?.message || null;
        }
      }
    },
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
