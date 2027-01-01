<template>
  <!-- The global pages' Timeframes filter (Filters): builds under their major and sub patch, with their dates -->
  <multi-select-filter
    :key="run"
    :text="'Timeframes'"
    :compact="true"
    :hidelabel="hidelabel"
    placeholder="Latest timeframe"
    :optional="true"
    :selectall="true"
    :headings="headingsOf"
    :values="dashboardFilters.timeframes"
    :default-value="ticked"
    :selectedlabel="picked.timeframe.join(', ')"
    :trackclosure="true"
    infolink="/FAQ#patch-history"
    @input-changed="pick($event.value)"
    @dropdown-opened="open = true"
    @dropdown-closed="closed"
  ></multi-select-filter>
</template>

<script>
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

export default {
  name: 'DashboardTimeframes',
  inject: ['dashboardFilters'],
  props: {
    // As a card's filters keep them: whole major patches, whole sub patches or builds, and which of those they are
    timeframe: { type: Array, default: () => [] },
    type: { type: String, default: null },
    hidelabel: Boolean,
    // Sends the picks once the list closes, not at every tick: each one can load several cards
    onClose: Boolean,
  },
  // { timeframe, timeframe_type }; the type is null when nothing is picked
  emits: ['change'],
  data() {
    return {
      picked: { timeframe: [...(this.timeframe || [])], timeframe_type: this.type || null },
      // The builds they cover, ticked when the list is drawn
      ticked: this.buildsOf(this.type, this.timeframe || []),
      open: false,
      run: 0,
    };
  },
  watch: {
    // Changed from outside (undo): drawn again with those ticked
    timeframe(value) {
      if (!same(value || [], this.picked.timeframe)) {
        this.picked = { timeframe: [...(value || [])], timeframe_type: this.type || null };
        this.ticked = this.buildsOf(this.type, value || []);
        this.run += 1;
      }
    },
  },
  methods: {
    headingsOf(timeframe) {
      const parts = String(timeframe).split('.');
      const major = parts.slice(0, 2).join('.');
      const sub = parts.slice(0, 3).join('.');
      return [
        { key: major, name: this.$t(':patch (Major)', { patch: major }), short: major },
        { key: sub, name: this.$t(':patch (Sub Patch)', { patch: sub }), short: sub },
      ];
    },
    // A major or sub patch's builds; builds are themselves
    buildsOf(type, timeframes) {
      if (type !== 'major' && type !== 'major_grouped') {
        return [...timeframes];
      }
      return this.dashboardFilters.timeframes.map(timeframe => timeframe.code)
        .filter(code => timeframes.some(timeframe => String(code).startsWith(timeframe + '.')));
    },
    // Whole major patches, else whole sub patches, else builds, as Filters sends them
    pick(builds) {
      const ticked = new Set(builds);
      const whole = depth => {
        const groups = [...new Set(builds.map(build => String(build).split('.').slice(0, depth).join('.')))];
        return groups.every(group => this.buildsOf('major', [group]).every(build => ticked.has(build))) ? groups : null;
      };
      const majors = builds.length ? whole(2) : null;
      const subs = builds.length && !majors ? whole(3) : null;
      this.picked = {
        timeframe: majors || subs || [...builds],
        timeframe_type: builds.length ? (majors ? 'major' : (subs ? 'major_grouped' : 'minor')) : null,
      };
      if (!this.onClose || !this.open) {
        this.send();
      }
    },
    closed() {
      this.open = false;
      if (this.onClose) {
        this.send();
      }
    },
    send() {
      if (!same(this.picked, { timeframe: this.timeframe || [], timeframe_type: this.type || null })) {
        this.$emit('change', this.picked);
      }
    },
  },
};
</script>
