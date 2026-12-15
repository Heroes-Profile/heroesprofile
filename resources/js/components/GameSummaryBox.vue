<template>
  <div v-if="!esport || data.hero" :class="['group/replay relative', compact ? 'mb-1' : 'mb-1.5']">
  <!-- Phones: the compact row as two short lines -->
  <match-row-mobile v-if="compact" class="md:hidden !mb-0" bg="group-odd/replay:bg-surface-1 group-even/replay:bg-surface-2" :href="getHref()" :hero="data.hero" :title="$mapName(data.game_map)" :date="formatRowDate(data.game_date)" :winner="data.winner === 1" :result="data.winner === 1 ? 'Win' : 'Loss'" :map-art="data.game_map.sanitized_map_name" :action-icons="phoneActionIcons">
    <template v-if="esport">{{ $t('Game :game · Round :round · :team vs :team2', { game: data.game, round: data.round, team: $ngsTeam(data.own_team).name, team2: $ngsTeam(data.opponent_team).name }) }}</template>
    <template v-else>{{ $t(data.game_type.name) }}<template v-if="data.player_mmr != null"> · <span class="text-white font-medium">{{ data.player_mmr.toLocaleString('en-US') }}</span><span v-if="data.player_change !== null" :class="data.player_change >= 0 ? 'text-win' : 'text-loss'"> ({{ data.player_change > 0 ? '+' : '' }}{{ data.player_change.toFixed(2) }})</span></template><template v-else-if="data.mmr_status === 'pending'"> · <span class="italic">{{ $t('Pending') }}</span></template><template v-if="data.kills !== undefined"> · {{ data.kills }}/{{ data.deaths }}/{{ data.assists }}</template></template>
  </match-row-mobile>
  <!-- One line per game: the match history's Compact view -->
  <div v-if="compact" class="max-md:hidden group/row relative flex items-center justify-between rounded overflow-hidden group-odd/replay:bg-surface-1 group-even/replay:bg-surface-2">
    <div class="absolute inset-0 pointer-events-none transition-colors duration-200 ease-out group-hover/row:bg-white/10"></div>
    <a :href="getHref()" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>
    <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
      <div class="absolute inset-0 [mask-image:linear-gradient(to_right,black_60%,transparent)]" :class="data.winner === 1 ? 'bg-[rgba(0,139,139,0.35)]' : 'bg-[rgba(179,54,22,0.13)]'"></div>
      <div class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="{ backgroundImage: `url('/images/maps/match/match-${data.game_map.sanitized_map_name}.jpg')` }"></div>
      <div class="absolute inset-y-0 left-0 w-1.5" :class="data.winner === 1 ? 'bg-win' : 'bg-loss'"></div>
      <div class="relative flex items-center gap-4">
        <hero-image-wrapper size="row" :hero="data.hero" :excludehover="true"></hero-image-wrapper>
        <div class="flex flex-col whitespace-nowrap">
          <span class="font-bold">{{ $mapName(data.game_map) }}</span>
          <span class="text-xs">{{ formatRowDate(data.game_date) }}</span>
        </div>
      </div>
    </div>
    <span class="relative w-[10rem] shrink-0 px-4 text-center font-medium text-header">{{ esport ? $t('Game :game · Round :round', { game: data.game, round: data.round }) : $t(data.game_type.name) }}</span>
    <span class="relative z-[2] w-[8.75rem] shrink-0 px-4"><a class="inline-flex items-center link-row" :href="getHref()">{{ data.replayID }}</a></span>
    <!-- Esports games: their team against the other, where a ranked game shows MMR -->
    <div v-if="esport" class="relative w-[16.875rem] shrink-0 px-4 flex flex-col min-w-0">
      <span class="font-semibold truncate">{{ $ngsTeam(data.own_team).name }}</span>
      <span class="text-sm text-subtext truncate">{{ $t('vs :team', { team: $ngsTeam(data.opponent_team).name }) }}</span>
    </div>
    <div v-else class="relative w-[8.125rem] shrink-0 px-4 flex flex-col">
      <span v-if="data.player_mmr != null" class="text-2xl font-semibold">{{ data.player_mmr.toLocaleString('en-US') }}</span>
      <span v-else-if="data.mmr_status === 'pending'" class="text-sm text-subtext italic">{{ $t('Pending') }}</span>
      <span v-if="data.player_change !== null" class="text-sm font-medium" :class="data.player_change >= 0 ? 'text-win' : 'text-loss'">{{ data.player_change > 0 ? '+' : '' }}{{ data.player_change.toFixed(2) }}</span>
    </div>
    <!-- Esports rows give this space to the teams -->
    <div v-if="!esport" class="relative w-[8.75rem] shrink-0 flex flex-col items-center text-center">
      <template v-if="data.kills !== undefined">
        <span class="kda-grid w-full text-2xl font-semibold whitespace-nowrap tabular-nums">
          <span class="text-win">{{ data.kills }}</span><span>|</span><span class="font-normal text-loss">{{ data.deaths }}</span><span>|</span><span class="font-normal">{{ data.assists }}</span>
        </span>
        <span class="text-sm font-medium text-subtext">{{ $t(':kda KDA', { kda: kda }) }}</span>
      </template>
    </div>
    <!-- The right 3.5rem is kept for the stacked Download / Watch / Analyze icons, which sit over the end of this column -->
    <div class="relative z-[2] w-[24.125rem] flex gap-1.5 items-center pl-0 pr-14 shrink-0">
      <template v-for="level in talentLevels" :key="level">
        <talent-image-wrapper v-if="data[level]" :talent="data[level]" size="talent" :popup-hoverable="false"></talent-image-wrapper>
        <div v-else class="w-[2.625rem] h-[2.625rem] shrink-0 rounded bg-surface-3"></div>
      </template>
    </div>
  </div>
  <div v-else :class="['group/row relative flex flex-wrap items-center justify-between max-md:justify-start gap-y-4 rounded overflow-hidden group-odd/replay:bg-surface-1 group-even/replay:bg-surface-2']">
    <div class="absolute inset-0 pointer-events-none transition-colors duration-200 ease-out group-hover/row:bg-white/10"></div>
    <!-- The whole row opens the match; talents, player names and the replay icons sit on top of it -->
    <a :href="getHref()" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>
    <div class="relative flex-1 grow-[999] max-w-[23rem] min-w-[18.75rem] self-stretch flex items-center pl-6 py-4">
      <div class="absolute inset-0 [mask-image:linear-gradient(to_right,black_60%,transparent)]" :class="data.winner === 1 ?'bg-[rgba(0,139,139,0.35)]' : 'bg-[rgba(179,54,22,0.13)]'"></div>
      <div class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="{ backgroundImage: `url('/images/maps/match/match-${data.game_map.sanitized_map_name}.jpg')` }"></div>
      <div class="absolute inset-y-0 left-0 w-1.5" :class="data.winner === 1 ?'bg-win' : 'bg-loss'"></div>

      <div class="relative flex items-center gap-4">
        <hero-image-wrapper size="match" :hero="data.hero" :excludehover="true"></hero-image-wrapper>
        <!-- Phones let the date wrap rather than run past the card -->
        <div class="flex flex-col gap-1.5 whitespace-nowrap max-sm:whitespace-normal min-w-0">
          <span class="font-bold">{{ $mapName(data.game_map) }}</span>
          <!-- Esports rows, as the esports Figma: game, round and length on one line, no date -->
          <span v-if="esport" class="text-sm font-medium text-header">{{ [$t('Game :game · Round :round', { game: data.game, round: data.round }), data.game_length ? $t(':minute min', { minute: Math.round(data.game_length / 60) }) : null].filter(Boolean).join(' · ') }}</span>
          <template v-else>
            <div class="flex flex-col">
              <span class="text-base font-medium text-header">{{ $t(data.game_type.name) }}</span>
              <span v-if="data.game_length" class="text-sm">{{ $t(':round minutes', { round: Math.round(data.game_length / 60) }) }}</span>
            </div>
            <span class="text-xs">{{ formatRowDate(data.game_date) }}</span>
          </template>
        </div>
      </div>
    </div>

    <!-- Esports games: a Win/Loss tag and the team they played, where a ranked game shows MMR -->
    <div v-if="esport" class="relative flex flex-col gap-1.5 justify-center items-start pl-4 pr-5 w-full md:w-auto md:flex-1 md:basis-[31.25rem] 2xl:flex-none 2xl:basis-auto 2xl:w-[31.25rem] 2xl:max-[1666px]:w-[40.25rem] min-[1667px]:max-[2133px]:w-[33.25rem] shrink-0">
      <span :class="['px-1.5 py-0.5 rounded-[0.25rem] text-2xs font-bold uppercase tracking-wider', data.winner === 1 ? 'bg-teal/20 text-lteal' : 'bg-loss/20 text-loss']">{{ data.winner === 1 ? $t('Win') : $t('Loss') }}</span>
      <span class="text-sm text-subtext truncate max-w-full">{{ $t('vs :team', { team: $ngsTeam(data.opponent_team).name }) }}</span>
    </div>
    <!-- Player, hero, role and map MMR; a game whose map rating is not calculated yet leaves its slot empty so the columns
         stay lined up row to row. Narrower than 2xl the row stacks into a card and the four share its width -->

    <!-- Phones put the four in two rows of two so their labels fit; from sm they keep set widths, side by side. From 1667 to
         2133 wide the columns are wider, as the labels' text doesn't shrink with the rem there -->
    <div v-else class="relative grid grid-cols-2 gap-y-3 sm:flex gap-3 md:gap-4 items-center pl-4 pr-5 w-full md:w-auto md:flex-1 md:basis-[31.25rem] 2xl:flex-none 2xl:basis-auto 2xl:w-[31.25rem] 2xl:max-[1666px]:w-[40.25rem] min-[1667px]:max-[2133px]:w-[33.25rem] shrink-0">
      <div v-for="stat in mmrStats" :key="stat.title" class="flex flex-col gap-0.5 min-w-0 sm:w-[7.5rem] md:w-[8.75rem] 2xl:w-[6.5rem] 2xl:max-[1666px]:w-[8.75rem] min-[1667px]:max-[2133px]:w-[7rem]">
        <template v-if="(stat.value !== null && stat.value !== undefined) || stat.pending">
          <span class="text-sm 2xl:text-base font-medium text-subtext whitespace-nowrap truncate" :title="$t(stat.title)">{{ $t(stat.title) }}</span>
          <span v-if="stat.pending" class="text-sm text-subtext italic">{{ $t('Pending') }}</span>
          <span v-else class="text-xl md:text-2xl font-semibold">{{ stat.value.toLocaleString('en-US') }}</span>
          <span v-if="stat.change !== null && stat.change !== undefined" class="text-sm font-medium" :class="stat.change >= 0 ?'text-win' : 'text-loss'">{{ stat.change > 0 ? '+' : '' }}{{ Number(stat.change).toFixed(2) }}</span>
        </template>
      </div>
    </div>

    <!-- Stacked (md to 2xl): Match and the MMR on the first line, KDA, talents and players on the second -->
    <div class="hidden md:max-2xl:block basis-full h-0" aria-hidden="true"></div>

    <div class="relative w-[8.75rem] max-md:ml-4 shrink-0 flex flex-col gap-0.5 items-center text-center">
      <template v-if="data.kills !== undefined">
        <!-- Same grid as the header's icons, 7.375rem wide in the middle of the column, deaths in a one-digit slot that widens for the odd 10+, the whole grid growing evenly both ways when it no longer fits. Kills right-align against the first bar so their
             ones digits line up row to row; deaths sit centred; assists start right after the second bar. -->
        <span class="kda-grid w-full text-2xl font-semibold whitespace-nowrap text-center tabular-nums">
          <span class="text-win">{{ data.kills }}</span><span>|</span><span class="font-normal text-loss">{{ data.deaths }}</span><span>|</span><span class="font-normal">{{ data.assists }}</span>
        </span>
        <span class="text-sm font-medium text-subtext">{{ $t(':kda KDA', { kda: kda }) }}</span>
      </template>
    </div>

    <!-- As wide as the talents, so Statistics, KDA, Talents and Players are each 1.25rem apart. Up to 1666 wide they sit 4 + 3,
         which the row's height has room for, and the MMR column gets the width (so "Player MMR" fits) -->
    <div class="relative z-[2] flex flex-wrap gap-1.5 items-center pl-5 max-sm:pr-5 max-sm:w-full w-[21.875rem] 2xl:max-[1666px]:w-[12.875rem] shrink-0">
      <template v-for="level in talentLevels" :key="level">
        <talent-image-wrapper v-if="data[level]" :talent="data[level]" size="talent" :popup-hoverable="false"></talent-image-wrapper>
        <div v-else class="w-[2.625rem] h-[2.625rem] shrink-0 rounded bg-surface-3"></div>
      </template>
    </div>

    <!-- Takes its line's spare width (after the Match column has its full width, its grow-[999]), so the columns sit together and names cut off later.
         The right padding is just the Download / Watch icons' width -->
    <div v-if="!hidePlayers && data.players && data.players.length" class="relative z-[2] flex gap-2 pl-5 max-md:pl-4 pr-8 max-md:pr-4 py-4 max-md:w-full w-[22.625rem] md:grow shrink-0">
      <div v-for="(team, teamIndex) in data.players" :key="teamIndex" class="flex flex-col gap-1.5 flex-1 min-w-0 max-w-[14rem] md:min-w-[9.375rem]">
        <!-- A party's icon sits centred beside a line in its colour running down the group -->
        <div v-for="group in partyGroups(team)" :key="group.start" class="flex items-center">
          <!-- Phones leave out the party slot when nobody in the game queued together -->
          <span :class="['w-4 shrink-0 flex items-center justify-center', { 'max-md:hidden': !hasParty }]">
            <img v-if="group.party" class="w-4 h-4" :src="`/images/party_icons/ui_ingame_loadscreen_partylink_${group.party}.png`" alt=""/>
          </span>
          <span :class="['w-[2px] ml-[0.1875rem] self-stretch shrink-0 rounded-l-full', { 'max-md:hidden': !hasParty }]" :style="group.party && group.players.length > 1 ? { backgroundColor: partyColors[group.party] } : null"></span>
          <div class="flex flex-col gap-1.5 flex-1 min-w-0 ml-0.5">
            <div v-for="(player, groupIndex) in group.players" :key="groupIndex" class="flex gap-1 h-4 items-center">
              <img v-if="player.hero" class="w-4 h-4 rounded-full object-cover bg-surface-3 text-[0rem]" :src="`/images/heroes/${player.hero.short_name}.png`" :alt="player.hero.name"/>
              <!-- The profile's own player comes first -->
              <span v-if="player.check" class="flex-1 min-w-0 truncate text-sm font-medium text-subtext">{{ $t('Hidden') }}</span>
              <icon-with-hover v-else class="flex-1" popupsize="fit" :popup-hoverable="false">
                <template #trigger>
                  <a class="link-row" :href="player.link || `/Player/${player.battletag}/${player.blizz_id}/${player.region}`" @click="!player.link && $redirectToProfile(player.battletag, player.blizz_id, player.region, false)" :class="['min-w-0 inline-flex items-center text-sm font-medium after:ml-0.5 after:w-0 hover:after:w-[0.75em]', player.own ? 'text-white' : 'text-subtext']"><span class="truncate">{{ player.battletag }}</span></a>
                </template>
                <!-- As the redesign's popup: 18px name, then grey labels with white values -->
                <div class="flex flex-col gap-1.5 text-base">
                  <div class="flex items-center gap-2 text-lg font-bold text-white">
                    <img v-if="player.hero" class="w-6 h-6 rounded-full object-cover bg-surface-3 text-[0rem]" :src="`/images/heroes/${player.hero.short_name}.png`" alt=""/>
                    <span class="min-w-0 break-words">{{ player.battletag }}</span>
                    <img v-if="player.party" class="w-5 h-5" :src="`/images/party_icons/ui_ingame_loadscreen_partylink_${player.party}.png`" alt=""/>
                  </div>
                  <div class="flex flex-col gap-0.5 leading-snug text-subtext whitespace-nowrap">
                    <p v-if="player.hero">{{ $t('Hero') }}: <span class="text-white">{{ $heroName(player.hero) }}</span></p>
                    <p v-if="player.account_level != null">{{ $t('Account Level') }}: <span class="text-white">{{ player.account_level }}</span></p>
                    <p v-if="player.hero_level != null">{{ $t('Hero Level') }}: <span class="text-white">{{ player.hero_level }}</span></p>
                    <p v-if="player.player_mmr != null">{{ $t('Player MMR') }}: <span class="text-white">{{ player.player_mmr.toLocaleString('en-US') }}</span></p>
                  </div>
                </div>
              </icon-with-hover>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div v-if="data.downloadable || isWatchableGame" :class="['absolute z-[3] flex transition-opacity', compact ? 'right-4 top-1/2 -translate-y-1/2 flex-row-reverse gap-3 md:flex-col md:gap-0 md:text-sm md:leading-none max-md:top-auto max-md:bottom-2 max-md:translate-y-0' : 'right-2 top-2 flex-col gap-2']" class="md:opacity-0 md:group-hover/replay:opacity-100 md:focus-within:opacity-100 max-md:text-xl">
    <replay-action-button v-if="data.downloadable && replayViewerAllowed && !replayDownloadBlocked" class="max-md:hidden" :href="'/Match/Single/' + data.replayID + '/Download'" label="Download Replay" description="Download the replay file, to watch it in the game."><basil-icon name="download"></basil-icon></replay-action-button>
    <login-required-hover v-else-if="data.downloadable && !replayViewerAllowed" class="max-md:hidden" message="You need to be logged in to download replays."><span class="opacity-60 cursor-pointer"><basil-icon name="download"></basil-icon></span></login-required-hover>
    <!-- Watch opens the replay viewer; Analyze, only on the logged-in player's own games, the game's Analytics page -->
    <replay-action-button v-if="isWatchableGame && replayViewerAllowed" :href="'/Analytics/Match/Single/' + data.replayID + '/Replay'" label="Watch Replay" description="Watch the game in the online replay viewer."><basil-icon name="replay"></basil-icon></replay-action-button>
    <login-required-hover v-else-if="isWatchableGame" message="You need to be logged in with Battle.net to watch replays."><span class="opacity-60 cursor-pointer"><basil-icon name="replay"></basil-icon></span></login-required-hover>
    <replay-action-button v-if="isWatchableGame && replayViewerAllowed && analyzeAllowed" :href="'/Analytics/Match/Single/' + data.replayID" label="Analyze Replay" description="Analyze the game in Player Analytics: how each player did, deaths, positioning and more."><i class="fas fa-chart-line"></i></replay-action-button>
  </div>
  </div>

  <div v-else :class="[
  'relative ml-10 ',
  {
    'ml-10' : !esport
  } ]">
    <a :href="getHref()">
      <div :class="[
      'mt-4 w-full text-right min-h-4 py-2 md:pl-[6em] break-words',
      {
        'md:pl-[6em]' : esport != true
      }
      ]
      ">{{ getCaptions() }}</div>
      <div
        :class="[
          'flex border border-2 bg-cover bg-no-repeat bg-center  rounded border-red  md:pl-10',
          {
            'border-white': !esport || data.winner !== 0,
            'border-hred': esport && data.winner === 0,
            'border-teal': data.winner === 1,
            'md:pl-[6em] ': esport != true
          }
          ]"
          :style="{ backgroundImage: `url('/images/maps/match/match-${data.game_map.sanitized_map_name}.jpg')` }"
          >    

          <div class="flex flex-wrap justify-between gap-2 w-full hover:backdrop-brightness-125 py-1 max-md:p-2">
            <div v-for="(item, index) in data.heroes">
              <hero-image-wrapper  v-if="item" size="big" :hero="item.hero" :excludehover="true"></hero-image-wrapper>
            </div>
            <stat-box class="ml-auto md:w-[30%] md:mr-10" :title="'Teams'" :value="data.team_0_name + ' vs ' + data.team_1_name"></stat-box>
          </div>
        </div>
    </a>
  </div>
</template>


<script>
import { formatGameDate } from '../utils/formatGameDate';
import { siteLocale } from '../utils/translate';
  import moment from 'moment-timezone';

  export default {
    name: 'GameSummaryBox',
    components: {
    },
    props: {
      data: Object,
      esport: Boolean,
      // Leaves out the two teams' player lists (the esports player page)
      hidePlayers: Boolean,
      esportLeague: String,
      esportSeries: String,
      tournament: String,
      // Download and Watch Replay icons, with the single match page's rules
      replayViewerAllowed: Boolean,
      // The viewer's own profile: the Analyze button
      analyzeAllowed: Boolean,
      analyticsCutover: String,
      replayDownloadBlocked: Boolean,
      // A single line per game, as in the match history's Compact view
      compact: Boolean,
    },
    data(){
      return {
        userTimezone: moment.tz.guess(),
      // Sampled from the party icons
      partyColors: { purple: '#9b2bed', blue: '#2060ae', red: '#ae2023', yellow: '#c88b00' },
      }
    },
    created(){
    },
    mounted() {
    },
    computed: {
      hasParty(){
        return (this.data.players || []).some(team => team.some(player => player.party));
      },
      mmrStats(){
        const hasChange = this.data.player_change !== null;
        // Map MMR is left out of Pending: brawls never get one
        const pending = this.data.mmr_status === 'pending';
        return [
          { title: 'Player MMR', value: this.data.player_mmr, change: hasChange ? this.data.player_change : null, pending },
          { title: 'Hero MMR', value: this.data.hero_mmr, change: hasChange ? this.data.hero_change : null, pending },
          { title: 'Role MMR', value: this.data.role_mmr, change: hasChange ? this.data.role_change : null, pending },
          { title: 'Map MMR', value: this.data.map_mmr, change: hasChange ? this.data.map_change : null },
        ];
      },
      kda(){
        return parseFloat(((this.data.kills + this.data.assists) / Math.max(this.data.deaths, 1)).toFixed(2));
      },
      // A game from the season start on: the ones the replay viewer can show
      // Phones show Watch, and Analyze on the player's own games (Download is hidden there)
      phoneActionIcons(){
        return this.isWatchableGame ? (this.replayViewerAllowed && this.analyzeAllowed ? 2 : 1) : 0;
      },
      isWatchableGame(){
        return !!this.analyticsCutover && this.data.game_date >= this.analyticsCutover;
      },
      talentLevels(){
        return ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];
      },
    },
    watch: {
    },
    methods: {
      // Runs of players in the same party; the backend already sorts party members together
      partyGroups(team){
        return team.reduce((groups, player, index) => {
          const last = groups[groups.length - 1];
          if(last && player.party && last.party === player.party){
            last.players.push(player);
          }else{
            groups.push({ party: player.party, start: index, players: [player] });
          }
          return groups;
        }, []);
      },
      getHref(){
        if(this.esport){
          if(this.esportSeries){
            return '/Esports/' + this.esportLeague + '/' + this.esportSeries + '/Match/Single/' + this.data.replayID;
          }

          if(this.esportLeague == "HeroesInternational"){
            return '/Esports/' + this.esportLeague + '/Match/Single/' + this.data.replayID + '?tournament=' + this.tournament;
          }

          return '/Esports/' + this.esportLeague + '/Match/Single/' + this.data.replayID;
        }
        return '/Match/Single/' + this.data.replayID;
      },
      formatDate(dateString) {
        return formatGameDate(dateString);
      },
      // In the viewer's own date format and timezone, e.g. "October 22, 2026 at 10:57 PM" in the US
      formatRowDate(dateString) {
        return moment.utc(dateString).toDate().toLocaleString(siteLocale(), {
          dateStyle: 'long',
          timeStyle: 'short',
          timeZone: this.userTimezone,
        });
      },
      getCaptions(){
        if(!this.esport){
          return this.data.game_map.name + "|" + this.data.game_type.name + "|" + this.formatDate(this.data.game_date);
        }else{
          return this.data.game_map.name + "|" + "Round " + this.data.round + " Game " + this.data.game + "|" + this.formatDate(this.data.game_date);
        }
      }
    }
  }
</script>