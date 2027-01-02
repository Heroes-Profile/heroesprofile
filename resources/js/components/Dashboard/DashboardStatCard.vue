<template>
  <!-- One stat for each of the card's players, heroes, maps or roles, highest first -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <dashboard-skeleton v-if="rows.length && rows.every(row => row.loading)" :card="card" :card-type="cardType"></dashboard-skeleton>
    <div v-else class="flex flex-col gap-3">
      <!-- With an arrow passing something on, a row is clicked to send it -->
      <div
        v-for="row in sortedRows"
        :key="row.key"
        :class="['flex items-center gap-4 min-w-0 rounded-control', passing ? 'cursor-pointer hover:bg-surface-2 px-2 -mx-2' : '', isPicked(row) ? 'bg-surface-2 outline outline-1 outline-teal' : '']"
        @click="pick(row)"
      >
        <a v-if="row.href" class="w-40 shrink-0 truncate font-semibold link-more" :href="row.href">{{ row.label }}</a>
        <span v-else class="w-40 shrink-0 truncate font-semibold">{{ row.label }}</span>
        <region-tag v-if="row.region && showRegions" :region="row.region"></region-tag>
        <template v-if="row.loading">
          <span class="skeleton-text flex-1 h-4"></span>
          <span class="skeleton-text font-semibold leading-none tabular-nums">00.00%</span>
        </template>
        <span v-else-if="row.value === null" class="flex-1 text-right text-subtext">{{ row.error || $t('No data') }}</span>
        <stat-bar v-else-if="cardType.format === 'percent'" class="flex-1 min-w-0" :value="Number(row.value).toFixed(2)" suffix="%" :color="$winRateColor(row.value, cardType.split)"></stat-bar>
        <span v-else class="flex-1 text-right font-semibold text-header">{{ formatValue(row.value) }}</span>
      </div>
      <p v-if="!rows.length" class="text-subtext text-sm">{{ $t('Pick heroes in Hero Pickers arrowed in as Compare.') }}</p>
    </div>
  </panel-box>
</template>

<script>
import { formatDuration, durationTextSeconds } from '../../utils/formatDuration';

// 'a.b.c' in an object, or null; '' is the object itself
const valueAt = (data, path) => (path === '' ? data : path.split('.').reduce((value, key) => (value == null ? null : value[key]), data) ?? null);

// Each subject kind: the filters' list of them, and the request key one of them goes under
const SUBJECTS = {
  player: { list: 'players' },
  hero: { list: 'heroes', param: 'hero' },
  map: { list: 'maps', param: 'game_map' },
  role: { list: 'roles', param: 'role' },
};

export default {
  name: 'DashboardStatCard',
  inject: ['dashboardFetch', 'dashboardStats', 'regionsmap', 'dashboardPageDefaults', 'dashboardCanvas'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      rows: [],
    };
  },
  computed: {
    kind() {
      return SUBJECTS[this.cardType.subject] ? this.cardType.subject : 'player';
    },
    subjects() {
      return this.card.filters[SUBJECTS[this.kind].list] || [];
    },
    // The type's fixed params, then the card's filters without its subject list; a single player filter goes in as battletag, blizz_id, region
    params() {
      const rest = { ...this.card.filters };
      Object.values(SUBJECTS).forEach(subject => delete rest[subject.list]);
      const { player, ...filters } = rest;
      // A global card starts on the latest patch
      const patch = this.cardType.global ? { timeframe_type: this.dashboardPageDefaults.timeframe_type, timeframe: this.dashboardPageDefaults.timeframe } : {};
      // The global pages send their maps as a list
      const maps = this.cardType.global && filters.game_map ? { game_map: [filters.game_map].flat() } : {};
      return { ...patch, ...(this.cardType.params || {}), ...filters, ...maps, ...(player || {}) };
    },
    // What the card is fixed to: a hero, map, role or player
    fixed() {
      const { hero, game_map: map, role, player } = this.card.filters;
      return [
        hero && this.$heroName(hero),
        map && this.$mapName(map),
        role && this.$t(role),
        player && player.battletag,
      ].filter(Boolean);
    },
    // The panel it comes from, and what it's fixed to
    subtitle() {
      return [this.$t(this.cardType.origin || this.cardType.panel), ...this.fixed, this.options].filter(Boolean).join(' · ');
    },
    // Players from a linked card have theirs there, so only where they differ
    showRegions() {
      return !this.card.linked?.includes('players') || new Set(this.rows.map(row => row.region)).size > 1;
    },
    loading() {
      return this.rows.some(row => row.loading);
    },
    passing() {
      return !this.dashboardCanvas.editing && this.dashboardCanvas.hasOutbound(this.card.key);
    },
    // Its heroes, maps or roles in the order shown, for an arrow that passes every row; null while they load
    everyRow() {
      const kind = this.kind === 'player' ? this.cardType.group : this.kind;
      return kind && !this.loading ? { kind, list: [...new Set(this.sortedRows.map(row => row.groupKey ?? row.key))] } : null;
    },
    // Its rows with their number, for a Mix; null while they load
    numbers() {
      if (!this.dashboardCanvas.sendsNumbers?.(this.card.key) || this.loading || !this.rows.length) {
        return null;
      }
      const { group, global, title, value, format } = this.cardType;
      const players = this.kind === 'player' ? this.subjects : [];
      const groups = this.kind === 'player' ? [...(players.length > 1 ? ['player'] : []), ...(group ? [group] : [])] : [this.kind];
      const key = (row, by) => (by === 'player' ? row.player || row.subject : row.groupKey ?? row.key);
      return {
        groups,
        about: [...(global ? [this.$t('Everyone')] : []), ...(players.length === 1 ? [players[0].battletag] : []), ...this.fixed].join(', '),
        columns: [{ key: 'value', title: this.$t(title), format: format || 'number', base: String(value).split('.').pop() }],
        rows: this.sortedRows.map(row => ({ keys: Object.fromEntries(groups.map(by => [by, key(row, by)])), values: { value: row.value } })),
      };
    },
    sortedRows() {
      return [...this.rows].sort((a, b) => (b.value ?? -Infinity) - (a.value ?? -Infinity));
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
    numbers: {
      handler(numbers) {
        if (numbers) {
          this.dashboardCanvas.publish(this.card, 'numbers', numbers);
        }
      },
      immediate: true,
    },
    everyRow: {
      handler(every) {
        if (every) {
          this.dashboardCanvas.publish(this.card, `all_${every.kind}`, every.list);
        }
      },
      immediate: true,
    },
  },
  methods: {
    // A row's player and hero (map, role), to the cards this one's arrows feed
    pick(row) {
      if (!this.passing) {
        return;
      }
      if (row.player) {
        this.dashboardCanvas.publish(this.card, 'player', row.player);
        if (this.cardType.group && row.groupKey !== '_') {
          this.dashboardCanvas.publish(this.card, this.cardType.group, row.groupKey);
        }
      } else if (this.kind === 'player') {
        this.dashboardCanvas.publish(this.card, 'player', row.subject);
      } else {
        this.dashboardCanvas.publish(this.card, this.kind, row.key);
      }
    },
    isPicked(row) {
      if (!this.passing) {
        return false;
      }
      const player = this.dashboardCanvas.outputOf(this.card.key, 'player');
      if (row.player || this.kind === 'player') {
        const subject = row.player || row.subject;
        const samePlayer = player && player.blizz_id === subject.blizz_id && player.region === subject.region;
        return samePlayer && (!this.cardType.group || this.dashboardCanvas.outputOf(this.card.key, this.cardType.group) === row.groupKey);
      }
      return this.dashboardCanvas.outputOf(this.card.key, this.kind) === row.key;
    },
    errorText(error) {
      if (error?.response?.status === 403) {
        return this.$t('Private profile');
      }
      return this.$loadError(error, () => {})?.message || null;
    },
    // A number to sort and draw by; durations may come as "14h, 10m, 41s"
    numeric(value) {
      if (value === null || value === '') {
        return null;
      }
      const seconds = typeof value === 'string' ? durationTextSeconds(value) : null;
      const number = seconds ?? Number(value);
      return Number.isFinite(number) ? number : null;
    },
    formatValue(value) {
      if (this.cardType.format === 'duration') {
        return formatDuration(value);
      }
      return Number(value).toLocaleString('en-US');
    },
    load() {
      const labels = {
        hero: subject => this.$heroName(subject),
        map: subject => this.$mapName(subject),
        role: subject => this.$t(subject),
      };
      this.rows = this.subjects.map(subject => this.kind !== 'player'
        ? { key: subject, label: labels[this.kind](subject), loading: true, value: null }
        : {
          key: subject.blizz_id + '-' + subject.region,
          label: subject.battletag,
          region: this.regionsmap[subject.region],
          href: `/Player/${subject.battletag}/${subject.blizz_id}/${subject.region}`,
          loading: true,
          value: null,
          subject,
        });

      if (this.cardType.source === 'stats') {
        this.loadStats();
        return;
      }
      if ('rows' in this.cardType) {
        this.loadAllInOne();
      } else {
        this.subjects.forEach((subject, index) => this.loadOne(subject, this.rows[index]));
      }
    },
    // The combined stats query: one ask per player for every picked hero (map, role); the board sends all asks together
    loadStats() {
      const groupList = this.card.filters[SUBJECTS[this.cardType.group]?.list] || [];
      const keys = this.cardType.group ? groupList : ['_'];
      const single = keys.length === 1;
      const labels = {
        hero: key => this.$heroName(key),
        map: key => this.$mapName(key),
        role: key => this.$t(key),
      };
      const keyLabel = key => (labels[this.cardType.group] ? labels[this.cardType.group](key) : '');
      const players = this.subjects;
      // Only the newest load writes its answers
      const run = (this.statsRun = (this.statsRun || 0) + 1);
      this.rows = players.flatMap(player => keys.map(key => ({
        key: `${player.blizz_id}-${player.region}-${key}`,
        // One hero: the player; one player: the hero; else both
        label: single ? player.battletag : (players.length === 1 ? keyLabel(key) : `${player.battletag} · ${keyLabel(key)}`),
        region: single || players.length > 1 ? this.regionsmap[player.region] : null,
        href: `/Player/${player.battletag}/${player.blizz_id}/${player.region}`,
        loading: true,
        value: null,
        player,
        groupKey: key,
      })));

      const { players: list, heroes, maps, roles, ...filters } = this.card.filters;
      players.forEach(player => {
        const ask = {
          ...(this.cardType.params || {}),
          ...filters,
          blizz_id: player.blizz_id,
          region: player.region,
          group: this.cardType.group || 'none',
          keys: this.cardType.group ? keys : null,
          stats: [this.cardType.value],
        };
        // By id: the rows' player is Vue's copy, never the same object
        const own = () => this.rows.filter(row => row.player.blizz_id === player.blizz_id && row.player.region === player.region);
        this.dashboardStats(ask)
          .then(result => {
            if (run !== this.statsRun) {
              return;
            }
            own().forEach(row => {
              if (result.error) {
                row.error = result.error === 'private' ? this.$t('Private profile') : result.error;
              } else {
                row.value = this.numeric(result[row.groupKey]?.[this.cardType.value] ?? null);
              }
            });
          })
          .catch(error => {
            own().forEach(row => { row.error = this.errorText(error); });
          })
          .finally(() => {
            own().forEach(row => { row.loading = false; });
          });
      });
    },
    // One call per subject
    async loadOne(subject, row) {
      const param = this.cardType.subject_param || SUBJECTS[this.kind].param;
      const params = this.kind === 'player' ? { ...this.params, ...subject } : { ...this.params, [param]: subject };
      try {
        const data = await this.dashboardFetch(this.cardType.endpoint, params);
        row.value = this.numeric(valueAt(data, this.cardType.value));
      } catch (error) {
        row.error = this.errorText(error);
      } finally {
        row.loading = false;
      }
    },
    // One call returns every subject; each row is picked out by its row_key
    async loadAllInOne() {
      try {
        const data = await this.dashboardFetch(this.cardType.endpoint, this.params);
        const list = valueAt(data, this.cardType.rows) || [];
        this.rows.forEach(row => {
          const match = list.find(item => valueAt(item, this.cardType.row_key) == row.key);
          row.value = match ? this.numeric(valueAt(match, this.cardType.value)) : null;
        });
      } catch (error) {
        const message = this.errorText(error);
        this.rows.forEach(row => { row.error = message; });
      } finally {
        this.rows.forEach(row => { row.loading = false; });
      }
    },
  },
};
</script>
