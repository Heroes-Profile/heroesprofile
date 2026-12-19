<template>
  <analytics-heading class="mt-8" :title="'How each player played'" :takeaway="allowed ? takeaway : null">
    <template v-if="analyticsUrl" #right>
      <a class="text-header whitespace-nowrap link-more" :href="analyticsUrl">{{ $t('All analytics for this match') }}</a>
    </template>
    <template #info>
      {{ $t("Each player's numbers from this game, against the same hero on the same map in our global sample of games with the same result: a loss against losses, a win against wins, so a good game on a losing team still rates well. 50 is a typical game; higher is better. Each area weights its numbers by how much they go with winning on that hero. Winners usually is the middle half of that hero's wins on the map, to show how far a number is from a winning game.") }}
    </template>

    <!-- Part of Analytics: everyone else gets a greyed-out preview and the way in -->
    <div v-if="!allowed" class="relative">
      <div class="opacity-30 pointer-events-none select-none" aria-hidden="true">
        <scroll-hint-container><table class="w-full rounded-table">
          <thead>
            <tr><th>{{ $t('Player') }}</th><th>{{ $t('Overall') }}</th><th v-for="area in areas" :key="area.key">{{ area.label }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="p in players" :key="p.idx">
              <td>{{ $heroName(p.hero) }}</td>
              <td>--</td>
              <td v-for="area in areas" :key="area.key">--</td>
            </tr>
          </tbody>
        </table></scroll-hint-container>
      </div>
      <div class="absolute inset-0 flex flex-col items-center justify-center px-4">
        <analytics-subscribe
          :title="'Match performance is part of Player Analytics'"
          :text="$t('See how every player in this game did in combat, survival, teamfights, objectives, positioning, ability use and more, against the same hero on the same map.') + ' ' + (trialAvailable ? $t('Try Player Analytics free for :days days with the :stage free trial.', { days: trialDays, stage: (trialStage || '').toLowerCase() }) : $t('Subscribe on Patreon at any tier, then link your Patreon account to your Heroes Profile account.'))"
          :trial-available="trialAvailable"
          :trial-days="trialDays"
          :patreon-linked="patreonLinked"
        ></analytics-subscribe>
      </div>
    </div>

    <p v-else-if="loading" class="text-center text-subtext">{{ $t('Working out how everyone played...') }}</p>
    <p v-else-if="error" class="text-center">{{ error }}</p>

    <template v-else>
      <!-- Every player at a glance; click one for their breakdown -->
      <scroll-hint-container><table class="w-full rounded-table mb-6">
        <thead>
          <tr>
            <th>{{ $t('Player') }}</th>
            <th
              v-for="col in sortColumns"
              :key="col.key"
              tabindex="0"
              class="cursor-pointer"
              :class="{ 'bg-teal text-white': sortKey === col.key }"
              @click="sortTable(col.key)"
              @keydown.enter.prevent="sortTable(col.key)"
              @keydown.space.prevent="sortTable(col.key)"
            >{{ col.label }}<sort-indicator :column="col.key" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></th>
          </tr>
        </thead>
        <!-- Grouped by team as the match page's Match Scores is: a row naming the team and its result, then its players -->
        <tbody>
          <template v-for="group in teamGroups" :key="group.team">
            <tr>
              <td :colspan="areas.length + 2" class="py-2 px-3 text-left text-xs font-semibold uppercase text-subtext"><span class="sticky left-3"><span class="inline-block w-1 h-3.5 rounded-sm mr-2 align-middle" :style="{ background: teamColor(group.team) }"></span>{{ group.label }}</span></td>
            </tr>
            <tr
              v-for="row in group.rows"
              :key="row.idx"
              class="cursor-pointer"
              :class="{ 'bg-surface-3 outline outline-2 -outline-offset-2 outline-teal': row.idx === selected }"
              @click="pick(row.idx)"
            >
              <!-- As Match Scores: the portrait and name open the player's profile; the rest of the row picks them below -->
              <td class="py-2 px-3 text-left">
                <span class="inline-flex items-center gap-2.5 min-w-0">
                  <component :is="row.player.profile ? 'a' : 'span'" :href="row.player.profile || null" class="shrink-0" @click="row.player.profile && $event.stopPropagation()">
                    <hero-image-wrapper v-if="row.player.short_name" :hero="{ name: row.player.hero, short_name: row.player.short_name }" size="small" :excludehover="true"></hero-image-wrapper>
                  </component>
                  <span class="flex flex-col items-start min-w-0">
                    <span class="font-semibold whitespace-nowrap">
                      <a v-if="row.player.profile" :href="row.player.profile" class="inline-flex items-center link-row" @click.stop><span>{{ row.player.battletag }}</span></a>
                      <template v-else>{{ row.player.battletag || $heroName(row.player.hero) }}</template>
                      <span v-if="row.player.you" class="text-yellow"> {{ $t('(you)') }}</span>
                    </span>
                    <!-- The hero opens their stats on that hero, as on Match Scores -->
                    <a v-if="row.player.profile" :href="row.player.profile + '/Hero/' + encodeURIComponent(row.player.hero)" class="inline-flex items-center link-row text-subtext text-xs" @click.stop><span class="whitespace-nowrap">{{ $heroName(row.player.hero) }}</span></a>
                    <span v-else-if="row.player.battletag" class="text-subtext text-xs whitespace-nowrap">{{ $heroName(row.player.hero) }}</span>
                  </span>
                </span>
              </td>
              <td class="min-w-[8em]"><stat-bar :value="row.overall ?? 0" :display-text="num(row.overall)" :color="row.player.team === 0 ? 'teal' : 'red'"></stat-bar></td>
              <td v-for="area in areas" :key="area.key">{{ ratingText(row.areas[area.key]) }}</td>
            </tr>
          </template>
        </tbody>
      </table></scroll-hint-container>

      <div v-if="current && picked" ref="breakdown" class="scroll-mt-4">
        <h3 class="text-xl font-bold">{{ currentName }}</h3>
        <p v-if="playerTakeaway" class="text-sm text-subtext mt-1 mb-3">{{ playerTakeaway }}</p>
        <tab-button class="mb-3" :tabs="areaOptions.map(a => ({ key: a.key, text: a.label }))" :ignoreclick="true" :overridedefaultside="area" @tab-click="area = $event"></tab-button>
        <p v-if="fellBack" class="text-sm mb-2">{{ $t("Some of these compare with :hero's games on every map, because the sample has too few on this one.", { hero: $heroName(current.player.hero) }) }}</p>
        <scroll-hint-container><table class="w-full rounded-table mb-4">
          <thead>
            <tr>
              <th>{{ area === 'abilities' ? $t('Ability or measure') : $t('Measure') }}</th>
              <th>{{ $t('This game') }}</th>
              <th>
                <span class="inline-flex items-center gap-1">
                  {{ $t('Rating') }}
                  <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                    <slot><p class="text-sm p-2 text-left">{{ $t("Where this game sits among the hero's games on this map with the same result, turned so higher is better: 50 is typical, 90 is better than 9 in 10. Blank when the number doesn't go with winning on this hero, or the sample has too few games.") }}</p></slot>
                  </round-image>
                </span>
              </th>
              <th>{{ $t('Winners usually') }}</th>
              <th>{{ $t('Better is') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in areaMetrics" :key="m.metric">
              <td>
                <span class="inline-flex items-center gap-2">
                  <img v-if="m.icon" :src="`/images/talents/${m.icon}`" :alt="m.name" class="w-6 h-6 rounded" />
                  {{ label(m) }}
                </span>
              </td>
              <td>{{ format(m, m.value) }}</td>
              <td class="min-w-[8em]">
                <stat-bar v-if="m.rating !== null" :value="m.rating" :display-text="num(m.rating)" color="teal"></stat-bar>
                <span v-else class="text-subtext">-</span>
              </td>
              <td>{{ winnersRange(m) }}</td>
              <td>{{ m.better === 'higher' ? $t('More') : m.better === 'lower' ? $t('Less') : '-' }}</td>
            </tr>
          </tbody>
        </table></scroll-hint-container>
      </div>
      <p v-else class="text-center text-subtext">{{ $t('Pick a player for their breakdown.') }}</p>
    </template>
  </analytics-heading>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';
import { translate } from '../../utils/translate';
import { teamColor } from '../../utils/mapAssets.js';

const AREAS = [
  { key: 'combat', label: translate('Combat') },
  { key: 'survival', label: translate('Survival') },
  { key: 'teamfights', label: translate('Teamfights') },
  { key: 'objectives', label: translate('Objectives & map') },
  { key: 'positioning', label: translate('Positioning') },
  { key: 'abilities', label: translate('Abilities') },
  { key: 'movement', label: translate('Movement') },
  { key: 'support', label: translate('Support') },
];

// Each measure's name and how its value reads: rate = per minute, rate10 = per 10 minutes (small
// counts), share = a percentage, seconds = m:ss, units = map units, number = as is
const METRICS = {
  hero_damage: [translate('Hero damage per minute'), 'rate'],
  teamfight_hero_damage: [translate('Teamfight hero damage per minute'), 'rate'],
  takedowns: [translate('Takedowns per 10 min'), 'rate10'],
  kills: [translate('Kills per 10 min'), 'rate10'],
  cc_time: [translate('Stun, root and silence seconds per minute'), 'number'],
  deaths: [translate('Deaths per 10 min'), 'rate10'],
  time_dead: [translate('Time spent dead'), 'share'],
  overstay: [translate('Overstaying lost fights per 10 min'), 'rate10'],
  picked_alone: [translate('Picked off alone per 10 min'), 'rate10'],
  caught_first: [translate('Caught first per 10 min'), 'rate10'],
  repeat_deaths: [translate('Dying to the same hero again per 10 min'), 'rate10'],
  bush_deaths: [translate('Caught at a bush per 10 min'), 'rate10'],
  escapes: [translate('Escapes per 10 min'), 'rate10'],
  fight_presence: [translate('Fights you were in'), 'share'],
  lost_fights_missed: [translate('Lost fights you missed'), 'share'],
  costly_fights_missed: [translate('Costly lost fights you missed'), 'share'],
  tier_down_fights_taken: [translate('Fights taken a talent tier down'), 'share'],
  objective_presence: [translate("At your team's objectives"), 'share'],
  camp_presence: [translate("At your team's camp captures"), 'share'],
  siege_damage: [translate('Siege damage per minute'), 'rate'],
  structure_damage: [translate('Structure damage per minute'), 'rate'],
  xp_contribution: [translate('XP contribution per minute'), 'rate'],
  camp_captures: [translate('Camp captures per 10 min'), 'rate10'],
  enemy_half: [translate('Time in the enemy half'), 'share'],
  teammate_distance: [translate('Distance from teammates (map units)'), 'units'],
  heroic_delay: [translate('First heroic after picking it'), 'seconds'],
  commands: [translate('Orders per minute'), 'number'],
  unmounted_travel: [translate('Travel without a mount'), 'share'],
  healing: [translate('Healing per minute'), 'rate'],
  self_healing: [translate('Self-healing per minute'), 'rate'],
  protection: [translate('Shielding per minute'), 'rate'],
  clutch_heals: [translate('Clutch heals per 10 min'), 'rate10'],
  damage_taken: [translate('Damage taken per minute'), 'rate'],
};

// The replay viewer's match performance: every player's ratings, then one player's breakdown.
// `players` and `selected` are the viewer's, so picking a player here or there picks them in both.
export default {
  name: 'AnalyticsReplayPerformance',
  mixins: [analytics],
  props: {
    replayId: Number,
    // Where the numbers come from, when not this game's live endpoint (the public sample)
    dataUrl: { type: String, default: null },
    players: Array,
    selected: { type: Number, default: null },
    allowed: Boolean,
    patreonLinked: Boolean,
    trialAvailable: Boolean,
    trialStage: String,
    trialDays: { type: Number, default: 7 },
    // The match's full Analytics page, when the viewer can open it
    analyticsUrl: { type: String, default: null },
  },
  emits: ['select'],
  data() {
    return {
      data: null,
      loading: false,
      error: '',
      area: 'combat',
      areas: AREAS,
      sortKey: 'overall',
      sortDir: 'desc',
      // The breakdown opens once a player is picked here or anywhere on the viewer
      picked: false,
    };
  },
  async mounted() {
    if (!this.allowed) return;
    this.loading = true;
    try {
      this.data = (await this.$axios.get(this.dataUrl || '/Analytics/Match/Single/' + this.replayId + '/Performance')).data;
    } catch (e) {
      this.error = this.$t('Performance for this game isn\'t ready yet. Please try again in a minute.');
    } finally {
      this.loading = false;
    }
  },
  computed: {
    sortColumns() {
      return [{ key: 'overall', label: this.$t('Overall') }, ...this.areas];
    },
    // By the sorted column, unrated last
    rows() {
      if (!this.data) return [];
      const byIdx = Object.fromEntries(this.data.players.map(p => [p.idx, p]));
      const value = row => (this.sortKey === 'overall' ? row.overall : row.areas[this.sortKey]?.rating) ?? null;
      const dir = this.sortDir === 'asc' ? -1 : 1;
      return this.players
        .filter(p => byIdx[p.idx])
        .map(p => ({ ...byIdx[p.idx], player: p }))
        .sort((a, b) => {
          const va = value(a), vb = value(b);
          if (va === null || vb === null) return (va === null) - (vb === null) || a.idx - b.idx;
          return dir * (vb - va) || a.player.team - b.player.team || a.idx - b.idx;
        });
    },
    // Blue then Red, as the replay viewer names them, each by the sorted column
    teamGroups() {
      return [0, 1].map(team => {
        const rows = this.rows.filter(row => row.player.team === team);
        const won = rows.length ? rows[0].won : false;
        const yours = this.players.some(p => p.team === team && p.you);
        return {
          team,
          won,
          rows,
          label: this.$t(team === 0 ? 'Blue' : 'Red') + (yours ? ' ' + this.$t('(your team)') : '') + ' · ' + (won ? this.$t('Victory') : this.$t('Defeat')),
        };
      }).filter(group => group.rows.length);
    },
    current() {
      return this.rows.find(r => r.idx === this.selected) || null;
    },
    currentName() {
      const p = this.current.player;
      return p.hero + (p.battletag ? ' - ' + p.battletag : '');
    },
    areaOptions() {
      return AREAS.filter(a => this.current?.areas[a.key]).map(a => ({ key: a.key, label: a.label }));
    },
    areaMetrics() {
      return this.current?.areas[this.area]?.metrics || [];
    },
    fellBack() {
      return this.areaMetrics.some(m => m.scope === 'all_maps');
    },
    // The game's standout performance
    takeaway() {
      const rated = this.rows.filter(r => r.overall !== null);
      if (!rated.length) return null;
      const best = rated.reduce((a, b) => (b.overall > a.overall ? b : a));
      const hero = this.$heroName(best.player.hero);
      return this.$t('Best game: :player on :hero (:rating).', { player: best.player.battletag || hero, hero, rating: this.num(best.overall) }) + ' ' + this.$t('Each score rates the player against the same hero on the same map.');
    },
    // The selected player's strongest and weakest areas
    playerTakeaway() {
      const rated = AREAS.map(a => ({ ...a, rating: this.current.areas[a.key]?.rating ?? null })).filter(a => a.rating !== null);
      if (rated.length < 2) return null;
      rated.sort((a, b) => b.rating - a.rating);
      const weakest = rated[rated.length - 1];
      return this.$t('Strongest: :best (:bestRating). Weakest: :worst (:worstRating).', { best: rated[0].label, bestRating: this.num(rated[0].rating), worst: weakest.label, worstRating: this.num(weakest.rating) });
    },
  },
  watch: {
    selected() {
      this.picked = true;
    },
    // Keep the open area when the new player has it, otherwise open their weakest
    current(row) {
      if (!row) return;
      const rated = AREAS.filter(a => row.areas[a.key]?.rating != null);
      const keep = row.areas[this.area];
      if (!keep) this.area = rated.length ? rated.reduce((a, b) => (row.areas[b.key].rating < row.areas[a.key].rating ? b : a)).key : AREAS.find(a => row.areas[a.key])?.key;
    },
  },
  methods: {
    // Only clicks here scroll; picking on the map or scoreboard stays put
    pick(idx) {
      this.picked = true;
      this.$emit('select', idx);
      this.$nextTick(() => this.$refs.breakdown?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    sortTable(key) {
      if (this.sortKey === key) this.sortDir = this.sortDir === 'desc' ? 'asc' : 'desc';
      else {
        this.sortKey = key;
        this.sortDir = 'desc';
      }
    },
    teamColor,
    ratingText(block) {
      return block ? this.num(block.rating) : '-';
    },
    label(m) {
      if (m.name) return this.$t(':ability casts per 10 min', { ability: m.name });
      return METRICS[m.metric]?.[0] ?? m.metric;
    },
    format(m, value) {
      if (value === null || value === undefined) return '-';
      const kind = m.name ? 'rate10' : (METRICS[m.metric]?.[1] ?? 'number');
      if (kind === 'rate') return Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      if (kind === 'rate10') return this.num(value * 10);
      if (kind === 'share') return this.pct(value * 100);
      if (kind === 'seconds') return this.clock(value);
      return this.num(value);
    },
    winnersRange(m) {
      if (!m.winners) return '-';
      const low = this.format(m, m.winners.p25);
      const high = this.format(m, m.winners.p75);
      return low === high ? low : this.$t(':low to :high', { low, high });
    },
  },
};
</script>
