// Shared helpers for the analytics tabs. Expects `heroes` ([{ code, name }]) and
// `maps` ({ id: name }) props on the component.
export default {
  props: {
    // Analytics' one-match view: "you" is that match and "usual" is your other matches on the same hero
    game: { type: Object, default: null },
  },
  methods: {
    // The groups a tab compares, in display order
    whos() {
      return this.game ? ['you', 'usual', 'global'] : ['you', 'global'];
    },
    whoLabel(who) {
      if (who === 'you') return this.game ? this.$t('This match') : this.$t('You');
      return who === 'usual' ? this.$t('Your usual') : this.$t('Global');
    },
    whoColor(who) {
      return { you: 'teal', usual: 'blue', global: 'yellow' }[who];
    },
    // The "you" or "global" row of a result set, or an empty object
    pick(rows, who) {
      return (rows || []).find(r => r.who === who) || {};
    },
    round(value, digits = 1) {
      if (value === null || value === undefined || value === '') {
        return null;
      }
      const factor = Math.pow(10, digits);
      return Math.round(Number(value) * factor) / factor;
    },
    // Analytics shows every percentage with one decimal (21.0%) and every other number with two (21.20).
    // pct takes a value already in percent (21.2); num any other number. Both '-' when there's none.
    pct(value) {
      return value === null || value === undefined || value === '' || Number.isNaN(Number(value)) ? '-' : Number(value).toFixed(1) + '%';
    },
    num(value) {
      return value === null || value === undefined || value === '' || Number.isNaN(Number(value)) ? '-' : Number(value).toFixed(2);
    },
    // A 0-1 share as a percentage
    percent(value) {
      return value === null || value === undefined ? '-' : this.pct(Number(value) * 100);
    },
    share(part, total) {
      return total ? this.pct((100 * Number(part)) / Number(total)) : '-';
    },
    clock(seconds) {
      if (seconds === null || seconds === undefined) {
        return '-';
      }
      const s = Math.round(Math.abs(Number(seconds)));
      return (Number(seconds) < 0 ? '-' : '') + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    },
    // +0:12 / -0:12: ahead or behind
    signedClock(seconds) {
      if (seconds === null || seconds === undefined) return '-';
      return (seconds < 0 ? '-' : '+') + this.clock(Math.abs(seconds));
    },
    // One match: a share or count (1 or 0, true or false) as Yes / No
    yesNo(value) {
      if (value === null || value === undefined) return '-';
      return Number(value) > 0 || value === true ? this.$t('Yes') : this.$t('No');
    },
    orDash(value) {
      return value === null || value === undefined ? '-' : value;
    },
    // ", more than most players (21%)" style comparison for a one-line takeaway; empty without a global value
    versus(mine, global, unit = '', margin = 3) {
      if (global === null || global === undefined || mine === null || mine === undefined) return '';
      const shown = unit === '%' ? this.pct(global) : this.num(global) + unit;
      if (mine > global + margin) return this.$t(', more than most players (:value)', { value: shown });
      if (mine < global - margin) return this.$t(', less than most players (:value)', { value: shown });
      return this.$t(', about the same as most players');
    },
    // High / Medium / Low ratings (Coaching, Stacks)
    confidenceClass(level) {
      return level === 'High' ? 'text-lteal' : level === 'Medium' ? 'text-yellow' : 'text-red';
    },
    heroName(id) {
      const hero = (this.heroes || []).find(h => h.code === Number(id));
      return hero ? this.$heroName(hero.name) : this.$t('Unknown hero');
    },
    // The map's English name, as the site's filters and map images use it
    mapKey(id) {
      return (this.maps || {})[id] ?? null;
    },
    mapName(id) {
      const name = (this.maps || {})[id];
      return name ? this.$mapName(name) : this.$t('Map :id', { id });
    },
    // The site's filters name maps; the analytics data uses map ids
    mapId(name) {
      const entry = Object.entries(this.maps || {}).find(([, n]) => n === name);
      return entry ? Number(entry[0]) : null;
    },
  },
};
