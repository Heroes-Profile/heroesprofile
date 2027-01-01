// The NGS teams with games in a season, for a picker: teams (null while they load), error
export default {
  inject: ['dashboardPost'],
  data() {
    return {
      teams: null,
      error: null,
    };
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
    teamOption({ team_name: name, division }) {
      const shown = this.$ngsTeam(name).name;
      return { code: name, name, label: division ? `${shown} (${this.$t('Division :division', { division })})` : shown };
    },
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
  },
};
