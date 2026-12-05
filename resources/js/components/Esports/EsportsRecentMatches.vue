<template>
  <!-- Laid out like the match history's rows, with the two teams where a player's stats go.
       Compact and Expanded share the match history's saved choice. -->
  <div class="max-w-[120rem] mx-auto px-4 md:px-8 py-4 flex flex-col gap-4">
    <!-- The toggle and the page numbers in one row, as on the match histories; in the card's header when it has a title -->
    <div v-if="!title && (!alwaysExpanded || last > 1)" class="flex flex-wrap justify-end items-center gap-4">
      <tab-button v-if="!alwaysExpanded" :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="expanded ? 'right' : 'left'"></tab-button>
      <pagination-bar v-if="last > 1" :current="current" :last="last" @page="$emit('page', $event)"></pagination-bar>
    </div>

    <panel-box v-if="expanded" :title="title" :subtitle="subtitle" :divider="false" :skeleton="skeleton" :class="{ 'relative md:!rounded-tl-none': skeleton && title }">
      <loading-component v-if="skeleton && title" :compact="true" :tab="true" :overrideimage="loaderImage"></loading-component>
      <template v-if="title" #right>
        <!-- Loading: the toggle and page numbers as grey blocks their size -->
        <div v-if="skeleton" class="ml-auto flex flex-wrap items-center gap-4">
          <span v-if="!alwaysExpanded" class="relative"><tab-button class="invisible" aria-hidden="true" :small="true" :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true"></tab-button><skeleton-box class="absolute inset-0 rounded"></skeleton-box></span>
          <span v-if="!alwaysExpanded" class="relative"><pagination-bar class="invisible" aria-hidden="true" :current="1" :last="66"></pagination-bar><skeleton-box class="absolute inset-0 rounded"></skeleton-box></span>
        </div>
        <div v-else class="ml-auto flex flex-wrap items-center gap-4">
          <tab-button v-if="!alwaysExpanded" :small="true" :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="expanded ? 'right' : 'left'"></tab-button>
          <pagination-bar v-if="last > 1" :current="current" :last="last" @page="$emit('page', $event)"></pagination-bar>
        </div>
      </template>
      <div class="flex justify-between items-center pb-4 mb-4 border-b border-gray-dark font-medium text-subtext max-2xl:hidden">
        <span class="flex-1 max-w-[25.625rem] pl-6">{{ $t('Match') }}</span>
        <span class="flex-1 px-4 text-center">{{ $t('Teams') }}</span>
        <span class="w-[22.625rem] shrink-0 px-4">{{ $t('Players') }}</span>
      </div>

      <!-- Loading: the rows' own layout with grey text -->
      <template v-if="skeleton">
        <div v-for="row in skeletonRows" :key="row" class="relative mb-1.5">
          <div :class="['relative flex flex-wrap items-center justify-between gap-y-4 rounded overflow-hidden 2xl:flex-nowrap', row % 2 ? 'bg-surface-1' : 'bg-surface-2']">
            <div class="relative flex-1 max-md:basis-full md:max-w-[25.625rem] min-w-[18.75rem] self-stretch flex items-center max-md:justify-center pl-6 py-4">
              <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
              <div class="relative flex flex-col items-start gap-1.5 whitespace-nowrap">
                <span class="font-bold skeleton-text">Cursed Hollow</span>
                <span class="text-base font-medium skeleton-text">Game 1 · Round 1</span>
                <span class="text-xs skeleton-text">Season 00 · Division</span>
                <span class="text-xs skeleton-text">00/00/0000 00:00</span>
                <span class="text-sm skeleton-text">Match ID 00000</span>
              </div>
            </div>
            <div class="relative flex-1 max-md:basis-full grid grid-cols-[1fr_auto_1fr] items-center gap-3 md:gap-6 px-4 py-4 min-w-0">
              <div v-for="position in [0, 1]" :key="position" :class="['flex max-md:flex-col items-center gap-3 min-w-0 row-start-1', position === 0 ? 'md:flex-row-reverse col-start-1' : 'col-start-3']">
                <skeleton-box class="w-12 h-12 shrink-0 !rounded-full"></skeleton-box>
                <span class="text-base md:text-xl font-semibold leading-tight skeleton-text">Team name</span>
              </div>
              <div class="col-start-2 row-start-1 flex flex-col items-center">
                <span class="text-3xl font-semibold whitespace-nowrap skeleton-text">0 – 0</span>
                <span class="text-xs whitespace-nowrap skeleton-text">{{ $t('Series after game :game', { game: 1 }) }}</span>
              </div>
            </div>
            <div class="relative flex items-center gap-4 max-md:justify-center 2xl:border-l border-gray-dark pl-4 2xl:pl-6 pr-4 py-4 w-full 2xl:w-[22.625rem] shrink-0">
              <div v-for="position in [0, 1]" :key="position" class="flex flex-col items-start gap-0.5 w-[8.5rem] min-w-0">
                <span class="w-6 h-[3px] mb-1 rounded-full bg-surface-3"></span>
                <span v-for="player in 5" :key="player" class="text-sm skeleton-text">Player name</span>
              </div>
            </div>
          </div>
        </div>
      </template>
      <div v-for="row in data" :key="row.replayID" class="group/replay relative mb-1.5">
        <div class="group/row relative flex flex-wrap items-center justify-between gap-y-4 rounded overflow-hidden 2xl:flex-nowrap group-odd/replay:bg-surface-1 group-even/replay:bg-surface-2">
          <div class="absolute inset-0 pointer-events-none group-hover/row:bg-white/10"></div>
          <!-- The whole row opens the match; the match ID and player links sit on top of it -->
          <a :href="matchUrl(row)" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>

          <div class="relative flex-1 max-md:basis-full md:max-w-[25.625rem] min-w-[18.75rem] self-stretch flex items-center max-md:justify-center pl-6 py-4">
            <div class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="mapArt(row)"></div>
            <div v-if="teamResult(row) !== null" class="absolute inset-0 [mask-image:linear-gradient(to_right,black_60%,transparent)]" :class="teamResult(row) ? 'bg-[rgba(0,139,139,0.35)]' : 'bg-[rgba(179,54,22,0.13)]'"></div>
            <div :class="['absolute inset-y-0 left-0 w-1.5', teamResult(row) === false ? 'bg-loss' : teamResult(row) ? 'bg-win' : 'bg-teal']"></div>
            <div class="relative flex flex-col gap-1.5 whitespace-nowrap">
              <span class="font-bold">{{ row.game_map ? $mapName(row.game_map) : '' }}</span>
              <span class="text-base font-medium text-header">{{ $t('Game :game · Round :round', { game: row.game, round: row.round }) }}</span>
              <span v-if="rowContext(row)" class="text-xs text-subtext">{{ rowContext(row) }}</span>
              <span class="text-xs">{{ formatRowDate(row.game_date) }}</span>
              <span class="relative z-[2] text-sm">
                {{ $t(':leaguename Match ID', { leaguename: leagueName }) }}
                <a class="inline-flex items-center link-row" :href="matchUrl(row)">{{ row.replayID }}</a>
              </span>
            </div>
          </div>

          <!-- Head to head: each team either side of the series score after this game; this game's winner marked -->
          <div class="relative flex-1 max-md:basis-full grid grid-cols-[1fr_auto_1fr] items-center gap-3 md:gap-6 px-4 py-4 min-w-0">
            <div v-for="(team, position) in sidesOf(row)" :key="team" :class="['flex max-md:flex-col items-center gap-3 min-w-0 row-start-1 max-md:text-center', position === 0 ? 'md:flex-row-reverse md:text-right col-start-1' : 'col-start-3']">
              <img class="w-12 h-12 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="teamImage(row, team) || fallbackImage" @error="e => { if (!e.target.dataset.fallback) { e.target.dataset.fallback = 1; e.target.src = fallbackImage; } }" :alt="teamName(row, team)"/>
              <div :class="['flex flex-col gap-1 min-w-0 max-w-full max-md:items-center', position === 0 ? 'md:items-end' : 'md:items-start']">
                <span :class="['text-base md:text-xl font-semibold leading-tight [overflow-wrap:anywhere]', row.winner === team ? 'text-white' : 'text-subtext']">{{ teamName(row, team) }}</span>
                <span v-if="row.winner === team" class="bg-win text-white rounded px-1.5 text-xs font-semibold whitespace-nowrap">{{ $t('Won') }}</span>
              </div>
            </div>
            <div class="col-start-2 row-start-1 flex flex-col items-center">
              <span class="text-3xl font-semibold tabular-nums whitespace-nowrap">{{ seriesScore(row, sidesOf(row)[0]) }} – {{ seriesScore(row, sidesOf(row)[1]) }}</span>
              <span class="text-xs text-subtext whitespace-nowrap">{{ $t('Series after game :game', { game: row.game }) }}</span>
            </div>
          </div>

          <!-- Each team's five names under a short bar in its colour; a team plays together, so no party marks or heroes -->
          <div class="relative z-[2] flex items-center gap-4 max-md:justify-center 2xl:border-l border-gray-dark pl-4 2xl:pl-6 pr-4 py-4 w-full 2xl:w-[22.625rem] shrink-0">
            <div v-for="(team, position) in sidesOf(row)" :key="team" class="flex flex-col gap-0.5 w-[8.5rem] min-w-0">
              <span :class="['w-6 h-[3px] mb-1 rounded-full', position === 0 ? 'bg-teal' : 'bg-loss']"></span>
              <template v-for="(player, playerIndex) in teamPlayers(row, team)" :key="playerIndex">
                <a v-if="player.battletag" :href="playerUrl(row, player)" class="min-w-0 inline-flex items-center text-sm text-subtext hover:text-white link-row"><span class="truncate">{{ player.battletag }}</span></a>
                <span v-else class="min-w-0 truncate text-sm text-subtext">{{ player.hero ? $heroName(player.hero) : '' }}</span>
              </template>
            </div>
            <basil-icon name="arrow-small" class="ml-auto shrink-0 text-xs pointer-events-none max-2xl:hidden"></basil-icon>
          </div>
        </div>
      </div>
    </panel-box>

    <!-- One line per game, like the match history's compact rows -->
    <panel-box v-else :title="title" :subtitle="subtitle" :divider="false" :skeleton="skeleton" :class="{ 'relative md:!rounded-tl-none': skeleton && title }">
      <loading-component v-if="skeleton && title" :compact="true" :tab="true" :overrideimage="loaderImage"></loading-component>
      <template v-if="title" #right>
        <!-- Loading: the toggle and page numbers as grey blocks their size -->
        <div v-if="skeleton" class="ml-auto flex flex-wrap items-center gap-4">
          <span v-if="!alwaysExpanded" class="relative"><tab-button class="invisible" aria-hidden="true" :small="true" :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true"></tab-button><skeleton-box class="absolute inset-0 rounded"></skeleton-box></span>
          <span v-if="!alwaysExpanded" class="relative"><pagination-bar class="invisible" aria-hidden="true" :current="1" :last="66"></pagination-bar><skeleton-box class="absolute inset-0 rounded"></skeleton-box></span>
        </div>
        <div v-else class="ml-auto flex flex-wrap items-center gap-4">
          <tab-button v-if="!alwaysExpanded" :small="true" :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="expanded ? 'right' : 'left'"></tab-button>
          <pagination-bar v-if="last > 1" :current="current" :last="last" @page="$emit('page', $event)"></pagination-bar>
        </div>
      </template>
      <div class="overflow-x-auto">
        <div class="md:min-w-max w-full">
          <div class="max-md:hidden flex items-center justify-between pb-4 mb-4 border-b border-gray-dark font-medium text-subtext">
            <span class="w-[20rem] shrink-0 pl-5">{{ $t('Match') }}</span>
            <span class="w-[11.25rem] shrink-0 px-4">{{ $t('Game') }}</span>
            <span class="w-[10rem] shrink-0 px-4">{{ $t(':leaguename Match ID', { leaguename: leagueName }) }}</span>
            <span class="w-[35rem] shrink-0 px-4">{{ $t('Teams') }}</span>
            <span class="w-[15rem] shrink-0 px-4">{{ $t('Series') }}</span>
          </div>
          <!-- Loading: the compact rows' own layout with grey text -->
          <template v-if="skeleton">
            <div v-for="row in skeletonRows" :key="row" :class="['max-md:hidden flex items-center justify-between rounded overflow-hidden mb-1', row % 2 ? 'bg-surface-1' : 'bg-surface-2']">
              <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
                <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
                <div class="relative flex flex-col items-start whitespace-nowrap">
                  <span class="font-bold skeleton-text">Cursed Hollow</span>
                  <span class="text-xs skeleton-text">00/00/0000 00:00</span>
                  <span class="text-xs skeleton-text">Season 00 · Division</span>
                </div>
              </div>
              <span class="w-[11.25rem] shrink-0 px-4 font-medium"><span class="skeleton-text">Game 1 · Round 1</span></span>
              <span class="w-[10rem] shrink-0 px-4"><span class="skeleton-text">00000</span></span>
              <div class="w-[35rem] shrink-0 px-4 flex items-center gap-4">
                <span v-for="position in 2" :key="position" class="flex items-center gap-2 min-w-0"><skeleton-box class="w-6 h-6 shrink-0 !rounded-full"></skeleton-box><span class="font-medium skeleton-text">Team name</span></span>
              </div>
              <span class="w-[15rem] shrink-0 px-4 text-sm"><span class="skeleton-text">0 – 0 after game 1</span></span>
            </div>
          </template>
          <template v-for="(row, index) in data" :key="row.replayID">
            <match-row-mobile class="md:hidden" :bg="index % 2 ? 'bg-surface-2' : 'bg-surface-1'" :href="matchUrl(row)" :title="row.game_map ? $mapName(row.game_map) : ''" :date="formatRowDate(row.game_date)" :map-art="row.game_map ? row.game_map.sanitized_map_name : null" :winner="teamResult(row)">
              {{ teamName(row, sidesOf(row)[0]) }} <span class="text-white font-medium">{{ seriesScore(row, sidesOf(row)[0]) }} – {{ seriesScore(row, sidesOf(row)[1]) }}</span> {{ $t(':teamname · Game :game · Round :round', { teamname: teamName(row, sidesOf(row)[1]), game: row.game, round: row.round }) }}
            </match-row-mobile>
<div :class="['max-md:hidden group/row relative flex items-center justify-between rounded overflow-hidden mb-1', index % 2 ? 'bg-surface-2' : 'bg-surface-1']">
            <div class="absolute inset-0 pointer-events-none group-hover/row:bg-white/10"></div>
            <a :href="matchUrl(row)" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>
            <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
              <div class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="mapArt(row)"></div>
              <div v-if="teamResult(row) !== null" class="absolute inset-0 [mask-image:linear-gradient(to_right,black_60%,transparent)]" :class="teamResult(row) ? 'bg-[rgba(0,139,139,0.35)]' : 'bg-[rgba(179,54,22,0.13)]'"></div>
              <div :class="['absolute inset-y-0 left-0 w-1.5', teamResult(row) === false ? 'bg-loss' : teamResult(row) ? 'bg-win' : 'bg-teal']"></div>
              <div class="relative flex flex-col whitespace-nowrap">
                <span class="font-bold">{{ row.game_map ? $mapName(row.game_map) : '' }}</span>
                <span class="text-xs">{{ formatRowDate(row.game_date) }}</span>
                <span v-if="rowContext(row)" class="text-xs text-subtext">{{ rowContext(row) }}</span>
              </div>
            </div>
            <span class="relative w-[11.25rem] shrink-0 px-4 font-medium text-header">{{ $t('Game :game · Round :round', { game: row.game, round: row.round }) }}</span>
            <span class="relative z-[2] w-[10rem] shrink-0 px-4"><a class="inline-flex items-center link-row" :href="matchUrl(row)">{{ row.replayID }}</a></span>
            <div class="relative w-[35rem] shrink-0 px-4 flex items-center gap-4">
              <template v-for="(team, position) in sidesOf(row)" :key="team">
                <span v-if="position === 1" class="text-subtext text-sm">{{ $t('vs') }}</span>
                <span class="flex items-center gap-2 min-w-0">
                  <img class="w-6 h-6 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="teamImage(row, team) || fallbackImage" @error="e => { if (!e.target.dataset.fallback) { e.target.dataset.fallback = 1; e.target.src = fallbackImage; } }" :alt="teamName(row, team)"/>
                  <span :class="['truncate font-medium', row.winner === team ? 'text-white' : 'text-subtext']">{{ teamName(row, team) }}</span>
                  <span v-if="row.winner === team" class="bg-win text-white rounded px-1 text-xs font-semibold">{{ $t('Won') }}</span>
                </span>
              </template>
            </div>
            <span class="relative w-[15rem] shrink-0 px-4 text-sm tabular-nums">{{ seriesScore(row, sidesOf(row)[0]) }} – {{ seriesScore(row, sidesOf(row)[1]) }} <span class="text-subtext">{{ $t('after game :game', { game: row.game }) }}</span></span>
          </div>
</template>
        </div>
      </div>
    </panel-box>

    <div v-if="last > 1" class="flex justify-end">
      <pagination-bar :current="current" :last="last" @page="$emit('page', $event)"></pagination-bar>
    </div>
  </div>
</template>

<script>
import { siteLocale } from '../../utils/translate';
import moment from 'moment-timezone';
import Cookies from 'js-cookie';

const LEAGUE_NAMES = { NGS: 'NGS', CCL: 'CCL', MastersClash: 'Masters Clash', HeroesInternational: 'Heroes International', hi: 'Heroes International', hi_nc: 'Heroes International' };
// Each league's own logo, for a team without one
const LEAGUE_LOGOS = { NGS: '/images/NGS/no-image-clipped.png', CCL: '/images/CCL/600-600-HHE_CCL_Logo_rectangle.png', MastersClash: '/images/MCL/no-image.png', HeroesInternational: '/images/HI/heroes_international.png', hi: '/images/HI/heroes_international.png', hi_nc: '/images/HI/heroes_international.png' };

export default {
  name: 'EsportsRecentMatches',
  props: {
    data: Array,
    esport: String,
    // Other's series, for its links and name
    series: String,
    tournament: String,
    // A team's own page: each row shows that team's win or loss
    focusTeam: String,
    // A short list on another page: always Expanded, without the toggle
    alwaysExpanded: Boolean,

    // Loading: the card with grey rows in the saved layout, the loading message on its tab
    skeleton: Boolean,
    skeletonRows: { type: Number, default: 8 },
    loaderImage: String,

    // A card title and subtitle (the NGS tab); the toggle and page numbers then sit in its header
    title: String,
    subtitle: String,

    // The page shown and the number of pages; a page number click emits page
    current: Number,
    last: Number,
  },
  emits: ['page'],
  data() {
    return {
      // The match history's saved layout ('1' is Expanded there too)
      expanded: this.alwaysExpanded || Cookies.get('playerhistorytable') !== '0',
    };
  },
  computed: {
    // Each team's series wins after each game, by team name, worked out from the games on
    // this page. A series is the games of one round between the same two teams.
    seriesScores() {
      const groups = {};
      for (const row of this.data || []) {
        const key = [row.series, row.tournament, row.round, ...[this.teamName(row, 0), this.teamName(row, 1)].sort()].join('|');
        (groups[key] ??= []).push(row);
      }

      const after = {};
      const left = {};
      for (const games of Object.values(groups)) {
        games.sort((a, b) => a.game - b.game);
        // The team on the left in the series' first game stays on the left for every game
        const leftName = this.teamName(games[0], 0);
        for (const game of games) {
          left[game.replayID] = this.teamName(game, 0) === leftName ? [0, 1] : [1, 0];
        }
        const wins = {};
        for (const game of games) {
          if (game.winner === 0 || game.winner === 1) {
            const winnerName = this.teamName(game, game.winner);
            wins[winnerName] = (wins[winnerName] ?? 0) + 1;
          }
          after[game.replayID] = { ...wins };
        }
      }
      return { after, left };
    },
    fallbackImage() {
      return LEAGUE_LOGOS[this.esport] ?? '/images/logo/heroesprofilelogo.png';
    },
    leagueName() {
      return this.esport === 'Other' ? (this.series ?? '') : (LEAGUE_NAMES[this.esport] ?? this.esport);
    },
  },
  methods: {
    // Saved the way the match history saves it, so the choice follows between the two
    setStyle(side) {
      this.expanded = side === 'right';
      Cookies.set('playerhistorytable', this.expanded ? '1' : '0', { expires: 365, path: '/' });
      this.$axios.post('/api/v1/profile/save/settings', { playerhistorytable: this.expanded }).catch(() => {});
    },
    matchUrl(row) {
      const base = `/Esports/${this.getUrlValue(this.esport, row)}/Match/Single/${row.replayID}`;
      return this.tournament ? `${base}?tournament=${this.tournament}` : base;
    },
    mapArt(row) {
      return row.game_map ? { backgroundImage: `url('/images/maps/match/match-${row.game_map.sanitized_map_name}.jpg')` } : null;
    },
    seriesScore(row, team) {
      return this.seriesScores.after[row.replayID]?.[this.teamName(row, team)] ?? 0;
    },
    // [left side, right side] for this row, the same way round for every game of its series
    sidesOf(row) {
      return this.seriesScores.left[row.replayID] ?? [0, 1];
    },
    // The focus team's result in this game: true, false, or null when there's no focus team or it isn't found
    teamResult(row) {
      if (!this.focusTeam || (row.winner !== 0 && row.winner !== 1)) {
        return null;
      }
      const focus = String(this.focusTeam).toLowerCase();
      const side = [0, 1].find(team => String(this.teamName(row, team) ?? '').toLowerCase() === focus);
      return side === undefined ? null : side === row.winner;
    },
    teamName(row, team) {
      if (row.side_names && row.side_names[team]) {
        return row.side_names[team];
      }
      return team === 0 ? (row.team_0_name ?? row.team_0_id) : (row.team_1_name ?? row.team_1_id);
    },
    teamImage(row, team) {
      return row.team_images ? row.team_images[team] : null;
    },
    teamPlayers(row, team) {
      return row.teams ? row.teams[team] : [];
    },
    playerUrl(row, player) {
      const base = `/Esports/${this.getUrlValue(this.esport, row)}/Player/${player.battletag}/${player.blizz_id}`;
      return this.tournament ? `${base}?tournament=${this.tournament}` : base;
    },
    // A list mixing Other's series says which one each game is from
    rowContext(row) {
      return [row.series, row.tournament, row.region_name].filter(Boolean).join(' · ');
    },
    // In the viewer's own date format and timezone, like the match history rows
    formatRowDate(dateString) {
      return moment.utc(dateString).toDate().toLocaleString(siteLocale(), {
        dateStyle: 'long',
        timeStyle: 'short',
        timeZone: moment.tz.guess(),
      });
    },
    getUrlValue(esport, row){
      if(esport == "hi" || esport == "hi_nc"){
        return "HeroesInternational";
      }
      if(esport == "Other"){
        return `Other/${row?.series ?? this.series}`;
      }

      return esport;
    },
  },
}
</script>
