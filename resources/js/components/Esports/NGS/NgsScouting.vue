<template>
  <!-- A scouting report on one NGS team, as the dashboard's cards: its heading and pickers (toponly), or one section -->
  <player-page-top v-if="toponly">
    <template #heading>
      <page-heading :heading="team ? $ngsTeam(team).name : 'NGS Scouting'" :subheading="team ? $t('NGS scouting report') : ''">
        <a href="/Esports/NGS" class="flex items-center justify-center w-28 h-28"><img src="/images/NGS/ngs_large.png" alt="NGS" class="w-full h-full object-contain"></a>
      </page-heading>
    </template>
    <panel-box :filters="true">
      <dashboard-scouting-picker :query="query" :part="teamcard ? 'yours' : ''" @pick="$emit('pick', $event)"></dashboard-scouting-picker>
    </panel-box>
  </player-page-top>

  <error-card v-else-if="loadError" :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
  <panel-box v-else :title="part.title" :subtitle="part.subtitle">
    <p v-if="!team" class="text-subtext">{{ $t('Pick the team you play next at the top of the report.') }}</p>
    <template v-else-if="!data">
      <skeleton-box v-for="row in 6" :key="row" class="h-12 rounded"></skeleton-box>
    </template>
    <p v-else-if="!data.games" class="text-subtext">{{ $t('No NGS games for this team in this season.') }}</p>

    <!-- At a glance -->
    <template v-else-if="shown === 'glance'">
      <div class="flex items-center gap-4">
        <img class="w-16 h-16 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="data.image || noImage" :alt="$ngsTeam(data.team).name" @error="$event.target.src !== noImageUrl && ($event.target.src = noImageUrl)">
        <div class="flex flex-col min-w-0">
          <span class="text-2xl font-bold truncate">{{ $ngsTeam(data.team).name }}</span>
          <span class="text-subtext">{{ $t('Season :season', { season: data.season }) }}<template v-if="data.division"> · {{ $t('Division :division', { division: data.division }) }}</template></span>
        </div>
      </div>
      <div class="grid grid-cols-4 gap-4">
        <stat-box v-for="stat in glance" :key="stat.title" :inline="true" :inner="true" :title="stat.title" :value="stat.value" :secondcaption="stat.caption" :secondstat="stat.second" class="[&_span]:!whitespace-normal"></stat-box>
      </div>
      <div class="flex items-center gap-4 flex-wrap">
        <span class="text-subtext">{{ $t('Last :count games, newest first', { count: data.overview.last.length }) }}</span>
        <a v-for="game in data.overview.last" :key="game.replayID" :href="matchUrl(game)" :title="`${game.map ? $mapName(game.map) : ''} · ${$t('vs :team', { team: $ngsTeam(game.opponent).name })}`" :class="['w-10 h-10 rounded flex items-center justify-center font-bold text-white hover:brightness-125', game.won ? 'bg-teal' : 'bg-loss']">{{ game.won ? $t('W') : $t('L') }}</a>
      </div>
    </template>

    <!-- Ban these -->
    <template v-else-if="shown === 'targets'">
      <p v-if="!data.targets.length" class="text-subtext">{{ $t('No hero has been picked twice yet.') }}</p>
      <table v-else class="w-full rounded-table">
        <thead><tr>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Hero') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4">{{ $t('Picked When Open') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Win Rate') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Played By') }}</th>
        </tr></thead>
        <tbody>
          <tr v-for="row in data.targets" :key="row.hero.id">
            <td class="py-2.5 px-4"><div class="flex items-center gap-3"><hero-image-wrapper :hero="row.hero"></hero-image-wrapper><span class="font-semibold">{{ $heroName(row.hero) }}</span></div></td>
            <td class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ $t(':count of :total', { count: row.games, total: row.open }) }}</td>
            <td class="py-2.5 px-4"><stat-bar class="min-w-[9rem]" :value="row.win_rate" :display-text="row.win_rate.toFixed(2)" suffix="%" :color="$winRateColor(row.win_rate)"></stat-bar></td>
            <td class="py-2.5 px-4"><template v-if="playersOf(row).length === 1">{{ $t('Only :player', { player: playersOf(row)[0][0] }) }}</template><template v-else>{{ playersOf(row).map(([name, games]) => `${name} (${games})`).join(', ') }}</template></td>
          </tr>
        </tbody>
      </table>
    </template>

    <!-- What gets banned, by them and against them -->
    <div v-else-if="shown === 'bans'" class="grid grid-cols-2 gap-8">
      <div v-for="side in banSides" :key="side.title" class="flex flex-col gap-3 min-w-0">
        <h3 class="text-xl font-bold">{{ $t(side.title) }}</h3>
        <p v-if="!side.rows.length" class="text-subtext">{{ $t('No bans yet.') }}</p>
        <div v-for="row in side.rows" :key="row.hero.id" class="flex items-center gap-3">
          <hero-image-wrapper class="shrink-0" :hero="row.hero"></hero-image-wrapper>
          <div class="flex-1 min-w-0">
            <div class="flex justify-between gap-3"><span class="font-semibold truncate">{{ $heroName(row.hero) }}</span><span class="text-sm text-subtext whitespace-nowrap">{{ $t(':count of :total games', { count: row.games, total: row.of }) }}</span></div>
            <stat-bar :value="row.rate" :display-text="Math.round(row.rate)" suffix="%" color="blue"></stat-bar>
          </div>
        </div>
      </div>
    </div>

    <!-- Their draft, in the order they make it -->
    <template v-else-if="shown === 'draft'">
      <p v-if="!data.draft.games" class="text-subtext">{{ $t('No draft order was saved for these games.') }}</p>
      <template v-else>
        <!-- Bans on the left, picks on the right -->
        <div class="grid grid-cols-2 gap-8 items-start">
        <div v-for="kind in ['ban', 'pick']" :key="kind" class="flex flex-col gap-4 min-w-0">
        <div v-for="row in data.draft.rows.filter(row => row.kind === kind)" :key="row.number" class="flex items-center gap-4">
          <span class="w-24 shrink-0 font-semibold whitespace-nowrap">{{ $t(row.kind === 'ban' ? 'Ban :number' : 'Pick :number', { number: row.number }) }}</span>
          <div class="flex flex-wrap gap-4">
            <div v-for="taken in row.heroes" :key="taken.hero.id" class="flex flex-col items-center gap-1">
              <hero-image-wrapper :hero="taken.hero" size="medium" :class="{ 'opacity-60 grayscale': row.kind === 'ban' }">
                <image-hover-box :title="$heroName(taken.hero)" :paragraph-one="$t(':count of :total games', { count: taken.games, total: row.games })" :paragraph-two="`${$t('Win Rate')}: ${taken.win_rate}%`"></image-hover-box>
              </hero-image-wrapper>
              <span class="text-sm text-subtext tabular-nums">{{ taken.games }}/{{ row.games }}</span>
            </div>
          </div>
        </div>
        </div>
        </div>
      </template>
    </template>

    <!-- Player by player -->
    <template v-else-if="shown === 'players'">
      <table class="w-full rounded-table">
        <thead><tr>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Player') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4">{{ $t('Games') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Win Rate') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('NGS Heroes') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Storm League, Last :days Days', { days: recent?.days || 90 }) }}</th>
        </tr></thead>
        <tbody>
          <tr v-for="row in data.players" :key="row.blizz_id">
            <td class="py-2.5 px-4">
              <a class="font-semibold link-row" :href="playerUrl(row)">{{ row.battletag }}</a>
              <div class="text-sm text-subtext">{{ $t(row.role) }}</div>
            </td>
            <td class="py-2.5 px-4 text-center tabular-nums">{{ row.games }}</td>
            <td class="py-2.5 px-4"><stat-bar class="min-w-[9rem]" :value="row.win_rate" :display-text="row.win_rate.toFixed(2)" suffix="%" :color="$winRateColor(row.win_rate)"></stat-bar></td>
            <td class="py-2.5 px-4">
              <div class="flex flex-wrap gap-3"><scouting-hero v-for="item in row.heroes" :key="item.hero.id" :row="item"></scouting-hero></div>
              <div class="text-sm mt-1.5">
                <span v-if="row.relies_on.length" class="font-semibold text-yellow">{{ $t('Relies on :heroes', { heroes: row.relies_on.map(hero => $heroName(hero)).join(', ') }) }}</span>
                <span v-else class="text-subtext">{{ $t(':count different heroes', { count: row.different_heroes }) }}</span>
              </div>
            </td>
            <td class="py-2.5 px-4">
              <skeleton-box v-if="recentLoading" class="h-10 w-40 rounded"></skeleton-box>
              <template v-else-if="recentOf(row)">
                <div class="flex flex-wrap gap-3"><scouting-hero v-for="item in recentOf(row).heroes" :key="item.hero.id" :row="item"></scouting-hero></div>
                <div class="text-sm text-subtext mt-1.5">{{ $t('Games:') }} {{ recentOf(row).games }}</div>
              </template>
              <span v-else class="text-sm text-subtext">{{ $t(recent ? 'No recent games, or they keep them private' : 'These could not be loaded.') }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </template>

    <!-- Maps -->
    <template v-else-if="shown === 'maps'">
      <table class="w-full rounded-table">
        <thead><tr>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Map') }}</th>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Their Win Rate') }}</th>
          <th v-if="data.mine" class="py-2 px-4 text-left text-sm leading-4">{{ $t('Your Win Rate') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4">{{ $t('They Ban It') }}</th>
          <th v-if="data.mine" class="py-2 px-4 text-center text-sm leading-4">{{ $t('Suggestion') }}</th>
        </tr></thead>
        <tbody>
          <tr v-for="row in data.maps" :key="row.map.name">
            <td class="py-2.5 px-4"><div class="flex items-center gap-3"><map-image-wrapper class="shrink-0" :map="row.map"></map-image-wrapper><span class="font-semibold">{{ $mapName(row.map) }}</span></div></td>
            <td v-for="side in data.mine ? [row, row.mine] : [row]" :key="side === row" class="py-2.5 px-4">
              <template v-if="side.games">
                <stat-bar class="min-w-[8rem]" :value="side.win_rate" :display-text="side.win_rate.toFixed(2)" suffix="%" :color="$winRateColor(side.win_rate)"></stat-bar>
                <span class="text-sm text-subtext">{{ $t('Games:') }} {{ side.games }}</span>
              </template>
              <span v-else class="text-sm text-subtext">{{ $t('No games') }}</span>
            </td>
            <td class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ $t(':count of :total matches', { count: row.bans, total: row.matches }) }}</td>
            <td v-if="data.mine" class="py-2.5 px-4 text-center whitespace-nowrap font-semibold">
              <span v-if="row.advice" :class="row.advice === 'aim' ? 'text-win' : 'text-loss'">{{ $t(row.advice === 'aim' ? 'Aim for it' : 'Ban it') }}</span>
              <span v-else class="text-subtext">–</span>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="!data.mine" class="text-subtext">{{ $t('Pick your own team at the top to see which maps to ban and which to aim for.') }}</p>
    </template>

    <!-- How to beat them -->
    <div v-else class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-8">
      <div class="flex flex-col gap-3 min-w-0">
        <h3 class="text-xl font-bold">{{ $t('Heroes that beat them') }}</h3>
        <p v-if="!data.beat.heroes.length" class="text-subtext">{{ $t('No hero has beaten them more than usual yet.') }}</p>
        <div v-for="row in data.beat.heroes" :key="row.hero.id" class="flex items-center gap-3">
          <hero-image-wrapper class="shrink-0" :hero="row.hero"></hero-image-wrapper>
          <div class="flex-1 min-w-0">
            <div class="flex justify-between gap-3"><span class="font-semibold truncate">{{ $heroName(row.hero) }}</span><span class="text-sm text-subtext whitespace-nowrap">{{ $t('Beat them in :count of :total games', { count: row.wins, total: row.games }) }}</span></div>
            <stat-bar :value="row.win_rate" :display-text="row.win_rate.toFixed(2)" suffix="%" color="teal"></stat-bar>
          </div>
        </div>
      </div>
      <div class="flex flex-col gap-3 min-w-0">
        <h3 class="text-xl font-bold">{{ $t('Their last losses') }}</h3>
        <p v-if="!data.beat.losses.length" class="text-subtext">{{ $t('No losses yet.') }}</p>
        <a v-for="game in data.beat.losses" :key="game.replayID" :href="matchUrl(game)" class="bg-surface-1 rounded-control px-4 py-3 flex items-center justify-between gap-4 link-tile">
          <span class="flex flex-col min-w-0">
            <span class="font-semibold truncate"><span class="link-tile-title">{{ $t('Lost to :team', { team: $ngsTeam(game.opponent).name }) }}</span></span>
            <span class="text-sm text-subtext">{{ game.map ? $mapName(game.map) : '' }} · {{ duration(game.length) }} · {{ $formatDate(game.date) }}</span>
          </span>
          <span class="flex gap-1.5 shrink-0"><hero-image-wrapper v-for="hero in game.enemies" :key="hero.id" :hero="hero"></hero-image-wrapper></span>
        </a>
      </div>
    </div>

    <p v-if="data?.games && part.note" class="text-sm text-subtext">{{ $t(part.note) }}</p>
  </panel-box>
</template>

<script>
import globalPage from '../../../utils/globalPage';
import { formatDuration } from '../../../utils/formatDuration';
import ScoutingHero from './ScoutingHero.vue';

const NO_IMAGE = '/images/NGS/no-image-clipped.png';

const PARTS = {
  glance: { title: 'At a Glance' },
  targets: { title: 'Ban These', subtitle: 'The heroes they lean on, most important first', note: 'Ordered by how often they pick a hero when nobody has banned or taken it, and how often they win with it.' },
  bans: { title: 'What Gets Banned' },
  draft: { title: 'How They Draft', subtitle: 'What they usually take at each turn' },
  players: { title: 'Player by Player', note: 'A player relies on a hero when one or two heroes make up most of at least five games.' },
  maps: { title: 'Maps' },
  beat: { title: 'How to Beat Them' },
};

export default {
  name: 'NgsScouting',
  mixins: [globalPage],
  components: { ScoutingHero },
  inheritAttrs: false,
  props: {
    // season, division, team, and mine: your own team, to compare maps with
    urlparameters: { type: Object, default: () => ({}) },
    section: { type: String, default: 'glance' },
    // Their team is picked in a card of its own
    teamcard: Boolean,
  },
  data() {
    return {
      isLoading: false,
      loadError: null,
      data: null,
      // Their players' last games in Storm League, by blizz_id
      recent: null,
      recentLoading: false,
      noImage: NO_IMAGE,
      noImageUrl: window.location.origin + NO_IMAGE,
    };
  },
  computed: {
    team() {
      return this.urlparameters?.team || null;
    },
    query() {
      return new URLSearchParams(this.urlparameters || {}).toString();
    },
    asks() {
      const { team, mine, season, division } = this.urlparameters;
      return { team, mine: mine || null, season: season || null, division: division || null };
    },
    shown() {
      return PARTS[this.section] ? this.section : 'glance';
    },
    part() {
      return PARTS[this.shown];
    },
    glance() {
      const { overview } = this.data;
      const record = row => `${row.wins}–${row.games - row.wins}`;
      const rate = row => (row.games ? `${row.win_rate.toFixed(2)}%` : '–');
      return [
        { title: 'Games Won and Lost', value: record(overview), caption: 'Win Rate', second: rate(overview) },
        { title: 'Matches Won and Lost', value: `${overview.matches_won}–${overview.matches_lost}` },
        { title: 'Win Rate With First Pick', value: rate(overview.first_pick), caption: 'Games', second: String(overview.first_pick.games) },
        { title: 'Win Rate Without First Pick', value: rate(overview.second_pick), caption: 'Games', second: String(overview.second_pick.games) },
        { title: 'Average Game', value: formatDuration(overview.length) },
        { title: 'Average Win', value: overview.wins ? formatDuration(overview.length_won) : '–' },
        { title: 'Average Loss', value: overview.wins < overview.games ? formatDuration(overview.length_lost) : '–' },
        { title: 'Players Used', value: String(this.data.players.length) },
      ];
    },
    banSides() {
      return [
        { title: 'They ban', rows: this.data.bans.by },
        { title: 'Others ban against them', rows: this.data.bans.against },
      ];
    },
  },
  mounted() {
    if (!this.noLoad) {
      this.reload();
    }
  },
  watch: {
    waiting(waiting) {
      if (!waiting && !this.data) {
        this.reload();
      }
    },
  },
  methods: {
    async reload() {
      this.data = null;
      this.recent = null;
      this.loadError = null;
      if (this.noLoad || !this.team) {
        this.isLoading = false;
        return;
      }
      const asked = JSON.stringify(this.asks);
      this.isLoading = true;
      if (this.shown === 'players') {
        this.loadRecent(asked);
      }
      try {
        const { data } = await this.pageAsk('/api/v2/esports/ngs/scouting', this.asks);
        if (asked === JSON.stringify(this.asks)) {
          this.data = data;
        }
      } catch (error) {
        if (asked === JSON.stringify(this.asks)) {
          this.loadError = this.$loadError(error, () => this.reload());
        }
      }
      if (asked === JSON.stringify(this.asks)) {
        this.isLoading = false;
      }
    },
    // Apart from the report, which says enough without it
    async loadRecent(asked) {
      this.recentLoading = true;
      const { mine, ...asks } = this.asks;
      const answer = await this.pageAsk('/api/v2/esports/ngs/scouting/storm-league', asks).catch(() => null);
      if (asked === JSON.stringify(this.asks)) {
        this.recent = answer?.data || null;
        this.recentLoading = false;
      }
    },
    recentOf(row) {
      return this.recent?.players?.[row.blizz_id] || null;
    },
    playersOf(row) {
      return Object.entries(row.players);
    },
    matchUrl(game) {
      return `/Esports/NGS/Match/Single/${game.replayID}`;
    },
    playerUrl(row) {
      const query = new URLSearchParams(Object.entries({ season: this.data.season, division: this.data.division }).filter(([, value]) => value)).toString();
      return `/Esports/NGS/Player/${encodeURIComponent(row.battletag)}/${row.blizz_id}?${query}`;
    },
    duration(seconds) {
      return formatDuration(seconds);
    },
  },
};
</script>
