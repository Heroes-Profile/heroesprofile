<template>
  <div class="match-page">
    <div v-if="data">
      <!-- The map's art behind the heading and the team cards, fading into the page -->
      <div class="relative">
        <!-- Starts behind the recent-players row above, so the art runs up to the nav -->
        <div class="absolute inset-x-0 bg-cover bg-center opacity-30 [mask-image:linear-gradient(to_bottom,black_40%,transparent)] pointer-events-none" :style="{ top: -navOffset + 'px', height: `calc(40rem + ${navOffset}px)`, backgroundImage: `url('/images/maps/background/header-${data.game_map.sanitized_map_name}.jpg')` }"></div>

        <div class="relative max-w-[120rem] mx-auto px-4 md:px-8 pt-10 pb-6 flex flex-wrap items-end justify-between gap-6">
          <div class="flex flex-col gap-2 min-w-0">
            <h1 class="text-4xl md:text-6xl font-bold">{{ $mapName(data.game_map) }}</h1>
            <p class="text-base md:text-2xl uppercase text-subtext">{{ [esport ? getEsportTitle() : $t(data.game_type), gameLength, formatDate(data.game_date), $t('Match :id', { id: matchId })].filter(Boolean).join(' · ') }}</p>
          </div>
          <div class="flex flex-wrap gap-3">
            <!-- A match opened on the dashboard: back to its player's latest -->
            <button v-if="bodyonly && replayid && player" type="button" class="nodrag nopan self-center link-more" @click="boardOpen(`/Player/${player.battletag}/${player.blizz_id}/${player.region}/Match/Latest`)">{{ $t('Latest match') }}</button>
            <!-- Replay viewer: season games; needs a Battle.net login, like Download Replay -->
            <custom-button v-if="isWatchableGame && replayViewerAllowed" class="font-semibold" color="teal" :href="'/Analytics/Match/Single/' + matchId + '/Replay'" text="Watch Replay" alt="Watch Replay"></custom-button>
            <login-required-hover v-else-if="isWatchableGame" message="You need to be logged in with Battle.net to watch replays."><span class="btn bg-teal font-semibold opacity-60 cursor-pointer"><span class="btn-label">{{ $t('Watch Replay') }}</span></span></login-required-hover>
            <!-- Download requires login for all (esport and non-esport); blocked battletags get no control -->
            <custom-button v-if="canDownload && user && !data.replay_download_blocked" class="font-semibold max-md:hidden" color="blue" text="Download Replay" alt="Download Replay" :ignoreclick="true" @click="downloadReplay(data, matchId)"></custom-button>
            <login-required-hover v-else-if="canDownload && !user" class="max-md:hidden" message="You need to be logged in to download replays."><span class="btn bg-blue font-semibold opacity-60 cursor-pointer"><span class="btn-label">{{ $t('Download Replay') }}</span></span></login-required-hover>
          </div>
        </div>

        <!-- The two teams: result, bans, players and their numbers -->
        <div class="relative max-w-[120rem] mx-auto px-4 md:px-8 grid xl:grid-cols-2 gap-6">
          <div v-for="team in [0, 1]" :key="team" :class="['rounded-panel bg-surface border-t-4 p-5 md:p-6 flex flex-col gap-5 min-w-0', data.winner == team ? 'border-win' : 'border-loss']">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1 min-w-0">
                <h2 class="text-2xl font-bold truncate">{{ teamTitle(team) }}</h2>
                <span :class="['shrink-0 rounded-md px-2 py-0.5 text-xs font-bold uppercase', data.winner == team ? 'bg-win/20 text-win' : 'bg-loss/20 text-loss']">{{ data.winner == team ? $t('Victory') : $t('Defeat') }}</span>
                <!-- The team's own numbers sit by its name; the players' averages are under the portraits -->
                <span v-for="stat in teamStats(team).totals" :key="stat.title" class="shrink-0 text-sm text-subtext whitespace-nowrap">{{ stat.title }} <span class="font-semibold text-white">{{ stat.value }}</span></span>
              </div>
              <div v-if="showBans" class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase text-subtext">{{ $t('Bans') }}</span>
                <template v-for="(item, index) in data.replay_bans[team]" :key="index">
                  <hero-image-wrapper v-if="item.hero !== 0" :hero="item.hero" size="small" class="opacity-70"></hero-image-wrapper>
                  <span v-else class="w-10 h-10 shrink-0 rounded-full border-2 border-dashed border-surface-4" :title="$t('No Ban')"></span>
                </template>
              </div>
            </div>

            <div class="grid grid-cols-5 gap-2">
              <div v-for="(player, index) in partyOrder(team)" :key="index" class="flex flex-col items-center gap-1.5 text-center min-w-0">
                <a :href="getPlayerProfileLink(player, false)" class="group/bt flex flex-col items-center gap-1.5 max-w-full">
                <!-- The player's details on hover, as the old team boxes had -->
                <hero-image-wrapper :hero="player.hero" size="big" :popup-hoverable="true" :award="player.match_award" :winner="data.winner == team" :hpowner="player.hp_owner" :party="player.party" :ispatreon="player.patreon_subscriber" :voideye="!esport && hasVoidEye(player.blizz_id, player.region)">
                  <image-hover-box v-if="player.check" :title="$heroName(player.hero)"></image-hover-box>
                  <image-hover-box v-else-if="esport"
                    :title="$heroName(player.hero)"
                    :paragraph-one="$t('Played by') + ': ' + player.battletag"
                    :paragraph-six="$t('Hero Level') + ': ' + player.hero_level"
                  ></image-hover-box>
                  <image-hover-box v-else
                    :title="$heroName(player.hero)"
                    :played-by="player.battletag"
                    :paragraph-two="$t('Account Level') + ': ' + player.account_level"
                    :paragraph-three="mmrLine('HP Player MMR', player.player_mmr, false, player.player_rank)"
                    :paragraph-four="mmrLine('HP Hero MMR', player.hero_mmr, false, player.hero_rank)"
                    :paragraph-five="mmrLine('HP Role MMR', player.role_mmr, false, player.role_rank)"
                    :paragraph-six="mmrLine('HP Map MMR', player.map_mmr, true, player.map_rank)"
                    :paragraph-seven="$t('Hero Level') + ': ' + player.hero_level"
                  ></image-hover-box>
                </hero-image-wrapper>
                <span class="relative max-w-full text-sm font-semibold"><span class="block truncate group-hover/bt:underline">{{ player.check ? '\u00a0' : player.battletag }}</span><span v-if="!player.check" class="absolute left-full top-1/2 -translate-y-1/2 pl-1.5 opacity-0 group-hover/bt:opacity-100 transition-opacity"><basil-icon name="arrow-small" class="text-xs"></basil-icon></span></span>
                </a>
                <a :href="getPlayerProfileLink(player, true)" class="group/bt relative max-w-full text-xs text-subtext"><span class="block truncate group-hover/bt:underline">{{ $heroName(player.hero) }}</span><span v-if="!player.check" class="absolute left-full top-1/2 -translate-y-1/2 pl-1.5 opacity-0 group-hover/bt:opacity-100 transition-opacity"><basil-icon name="arrow-small" class="text-xs"></basil-icon></span></a>
              </div>
            </div>

            <!-- The players' averages under one heading, so their labels can be short -->
            <div class="flex flex-col gap-1.5">
              <span class="text-xs font-semibold uppercase text-subtext">{{ $t('Team averages') }}</span>
              <div :class="['grid gap-2', teamStats(team).averages.length > 1 ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-1']">
                <stat-box v-for="stat in teamStats(team).averages" :key="stat.title" class="!m-0 !min-w-0" :title="stat.title" :value="stat.value"></stat-box>
              </div>
            </div>

            <div v-if="esport && esport != 'Other' && mapBans(team).length" class="flex items-center gap-3">
              <span class="text-xs font-semibold uppercase text-subtext">{{ $t('Map Bans') }}</span>
              <map-image-wrapper v-for="map in mapBans(team)" :key="map.name" :map="map" size="small">
                <image-hover-box :title="$mapName(map)"></image-hover-box>
              </map-image-wrapper>
            </div>
          </div>
        </div>
      </div>

      <!-- relative: paints over the map art, which runs past the team cards -->
      <div class="relative max-w-[120rem] mx-auto px-4 md:px-8 mt-6 pb-10 flex flex-col gap-6">
        <panel-box v-if="esport && esport != 'Other'" :title="$t('Series Games')" :divider="false">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th class="py-2 px-3 text-center text-sm leading-4">{{ $t('Match ID') }}</th>
                <th class="py-2 px-3 text-center text-sm leading-4">{{ $t('Round') }}</th>
                <th class="py-2 px-3 text-center text-sm leading-4">{{ $t('Game') }}</th>
                <th class="py-2 px-3 text-center text-sm leading-4">{{ $t('Map') }}</th>
              </tr>
            </thead>
            <tbody class="text-center">
              <tr v-for="(row, index) in data.match_games" :key="index">
                <td width="25%"><a class="inline-flex items-center link-row" :href="`/Esports/${esport}/Match/Single/${row.replayID}${tournament ? '?tournament=' + tournament : ''}`">{{ row.replayID }}</a></td>
                <td width="25%">{{ row.round }}</td>
                <td width="25%">{{ row.game }}</td>
                <td width="25%"><map-image-wrapper size="small" :map="row.game_map"><image-hover-box :title="$mapName(row.game_map)"></image-hover-box></map-image-wrapper></td>
              </tr>
            </tbody>
          </table>
        </panel-box>

        <dynamic-banner-ad :patreon-user="patreonUser"></dynamic-banner-ad>

        <!-- Match Scores: every player, grouped by team until a column is sorted; each column's best value highlighted -->
        <panel-box :title="$t('Match Scores')" :subtitle="$t('Best value in each column is highlighted.')" :divider="false">
          <template #right>
            <div class="ml-auto flex flex-wrap items-center gap-4">
              <!-- Same rules as Watch Replay -->
              <a v-if="isWatchableGame && replayViewerAllowed" class="self-center text-sm font-semibold text-lteal link" :href="'/Analytics/Match/Single/' + matchId + '/Replay#analytic-performance'">{{ $t('How each player played') }}</a>
              <login-required-hover v-else-if="isWatchableGame" class="self-center" message="You need to be logged in with Battle.net to see how each player played."><span class="text-sm opacity-60 cursor-pointer">{{ $t('How each player played') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span></login-required-hover>
              <column-info :items="[{ title: $t('HP Score'), text: $t('Heroes Profile Score is a match based analysis ranking showing how a player performed in the match compared to other players in the same match. 100 would be a perfect match with most MVPs hovering between 70-75.') }]"></column-info>
            </div>
          </template>
          <scroll-hint-container>
            <!-- auto-width-table: the Player column is as wide as its longest name, hover chevron included (link-row keeps its space) -->
            <table class="w-full min-w-[60rem] rounded-table sticky-first-column auto-width-table [&_td]:!min-w-0">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm leading-4">{{ $t('Player') }}</th>
                  <th v-for="column in scoreColumns" :key="column.key" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="[column.width, { 'bg-teal text-white': scoreSort === column.key }]" @click="sortScores(column.key)" tabindex="0" @keydown.enter.prevent="sortScores(column.key)" @keydown.space.prevent="sortScores(column.key)">
                    {{ $t(column.label) }}<sort-indicator :column="column.key" :sort-key="scoreSort || 'total_rank'" :sort-dir="scoreSortDir"></sort-indicator>
                  </th>
                </tr>
              </thead>
              <tbody class="text-center">
                <template v-for="group in scoreGroups" :key="group.key">
                  <tr v-if="group.label">
                    <td :colspan="scoreColumns.length + 1" class="py-2 px-3 text-left text-xs font-semibold uppercase text-subtext"><span class="sticky left-3"><span :class="['inline-block w-1.5 h-1.5 rounded-full mr-2 align-middle', group.won ? 'bg-win' : 'bg-loss']"></span>{{ group.label }}</span></td>
                  </tr>
                  <tr v-for="(player, index) in group.players" :key="index">
                    <td class="py-2 px-3 text-left">
                      <span class="inline-flex items-center gap-2.5 min-w-0">
                        <a :href="getPlayerProfileLink(player, false)" class="shrink-0"><hero-image-wrapper :hero="player.hero" size="small" :excludehover="true"></hero-image-wrapper></a>
                        <span class="flex flex-col items-start min-w-0">
                          <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, false)" class="inline-flex items-center max-w-full font-semibold"><span class="whitespace-nowrap">{{ player.check ? '\u00a0' : player.battletag }}</span></a>
                          <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, true)" class="inline-flex items-center max-w-full text-subtext text-xs"><span class="whitespace-nowrap">{{ $heroName(player.hero) }}</span></a>
                        </span>
                      </span>
                    </td>
                    <td v-for="column in scoreColumns" :key="column.key" :class="{ 'font-semibold text-lteal': isBestScore(column, player) }">{{ formatValue(column.value(player)) }}</td>
                  </tr>
                </template>
              </tbody>
            </table>
          </scroll-hint-container>
        </panel-box>

        <dynamic-banner-ad :patreon-user="patreonUser" :index="1" :mobile-override="false"></dynamic-banner-ad>

        <!-- Draft Order: each pick and ban in turn, its team's colour along the bottom -->
        <panel-box v-if="data.draft_order && data.draft_order.length > 0" :title="$t('Draft Order')" :subtitle="firstPickTeam !== null ? $t(':team had first pick. Faded heroes were banned.', { team: teamTitle(firstPickTeam) }) : $t('Faded heroes were banned.')" :divider="false">
          <div class="grid grid-cols-4 sm:grid-cols-8 2xl:grid-cols-[repeat(16,minmax(0,1fr))] gap-2">
            <div v-for="(row, index) in draftRows" :key="index" :class="['flex flex-col items-center gap-1.5 rounded bg-surface-1 border-b-4 px-1 pt-2 pb-2.5', row.team === null ? 'border-gray-dark' : data.winner == row.team ? 'border-win' : 'border-loss']">
              <span class="text-xs text-subtext">{{ index + 1 }}</span>
              <hero-image-wrapper v-if="row.hero !== 'No Pick'" :hero="row.hero" size="medium" :class="{ 'opacity-40 grayscale': row.type == 0 }"></hero-image-wrapper>
              <!-- A skipped ban or pick: an empty grey slot the portraits' size -->
              <span v-else class="w-16 h-16 rounded-full bg-surface-3" :title="row.type == 0 ? $t('No Ban') : $t('No Pick')"></span>
              <span class="text-2xs font-bold uppercase">{{ row.type == 0 ? $t('Ban') : $t('Pick') }}</span>
            </div>
          </div>
          <p class="flex flex-wrap gap-x-5 gap-y-1 text-sm text-subtext">
            <span v-for="team in [0, 1]" :key="team" class="flex items-center gap-2"><span :class="['w-4 h-1 rounded-full', data.winner == team ? 'bg-win' : 'bg-loss']"></span>{{ teamTitle(team) }}</span>
          </p>
        </panel-box>

        <!-- Only after a Draft Order; without one (no draft in the mode) the ad above would sit right on top of it -->
        <dynamic-banner-ad v-if="data.draft_order && data.draft_order.length > 0" :patreon-user="patreonUser" :index="2" :mobile-override="false"></dynamic-banner-ad>

        <!-- Talents: a row per player, both teams side by side; the build code copies from the row -->
        <panel-box :title="$t('Talents')" :subtitle="$t('Talents picked at levels 1, 4, 7, 10, 13, 16 and 20. Empty slots were not reached.')" :divider="false">
          <div class="grid xl:grid-cols-2 gap-6">
            <div v-for="team in [0, 1]" :key="team" class="flex flex-col gap-2 min-w-0">
              <span class="text-xs font-semibold uppercase text-subtext"><span :class="['inline-block w-1.5 h-1.5 rounded-full mr-2 align-middle', data.winner == team ? 'bg-win' : 'bg-loss']"></span>{{ teamTitle(team) }} · {{ data.winner == team ? $t('Victory') : $t('Defeat') }}</span>
              <div v-for="(player, index) in data.players[team]" :key="index" :class="['group/row flex flex-wrap md:flex-nowrap items-center gap-4 rounded px-4 py-3 transition-colors hover:bg-white/10', index % 2 ? 'bg-surface-2' : 'bg-surface-1']">
                <span class="flex items-center gap-4 min-w-0 flex-1">
                  <a :href="getPlayerProfileLink(player, false)" class="shrink-0"><hero-image-wrapper :hero="player.hero" size="small" :excludehover="true"></hero-image-wrapper></a>
                  <span class="flex flex-col items-start gap-0.5 min-w-0">
                    <a :href="getPlayerProfileLink(player, false)" :class="['inline-flex items-center max-w-full font-bold', player.check ? 'text-subtext hover:underline' : 'link-row']"><span class="truncate">{{ player.check ? '\u00a0' : player.battletag }}</span></a>
                    <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, true)" class="inline-flex items-center max-w-full text-subtext text-[max(0.8125rem,12px)]"><span class="truncate">{{ $heroName(player.hero) }}</span></a>
                  </span>
                </span>
                <build-code class="md:opacity-0 md:group-hover/row:opacity-100 md:focus-within:opacity-100 transition-opacity" :build="player.talents" :hero="player.hero" show="code" align="end"></build-code>
                <!-- Phones: seven icons sized to fit the screen less the page, card and row padding (6rem) and the gaps (2.25rem), 42px at most -->
                <build-code class="max-md:[--talent-size:min(2.625rem,calc((100vw-8.5rem)/7))]" :build="player.talents" :hero="player.hero" show="talents" align="end" :empty-slots="true"></build-code>
              </div>
            </div>
          </div>
        </panel-box>

        <dynamic-banner-ad :patreon-user="patreonUser" :index="3" :mobile-override="false"></dynamic-banner-ad>

        <!-- HP MMR Change: before → after, and the change, for each player -->
        <panel-box v-if="!esport && data.mmr_status !== 'failed'" :title="$t('HP MMR Change')" :subtitle="$t('Heroes Profile MMR before → after this match.')" :divider="false">
          <scroll-hint-container>
            <table class="w-full min-w-[50rem] rounded-table sticky-first-column auto-width-table [&_td]:!min-w-0">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm leading-4">{{ $t('Player') }}</th>
                  <!-- Each MMR, then its chevron column like Global Hero Stats' Builds -->
                  <template v-for="label in ['Player MMR', 'Hero MMR', 'Role MMR', 'Map MMR']" :key="label">
                    <th class="py-2 px-3 text-center text-sm leading-4">{{ $t(label) }}</th>
                    <th class="py-2 px-3 w-12" data-scroll-join></th>
                  </template>
                </tr>
              </thead>
              <tbody class="text-center">
                <template v-for="team in [0, 1]" :key="team">
                  <tr>
                    <td colspan="9" class="py-2 px-3 text-left text-xs font-semibold uppercase text-subtext"><span class="sticky left-3"><span :class="['inline-block w-1.5 h-1.5 rounded-full mr-2 align-middle', data.winner == team ? 'bg-win' : 'bg-loss']"></span>{{ teamTitle(team) }} · {{ data.winner == team ? $t('Victory') : $t('Defeat') }}</span></td>
                  </tr>
                  <tr v-for="(player, index) in data.players[team]" :key="index">
                    <td class="py-2 px-3 text-left">
                      <span class="inline-flex items-center gap-2.5 min-w-0">
                        <a :href="getPlayerProfileLink(player, false)" class="shrink-0"><hero-image-wrapper :hero="player.hero" size="small" :excludehover="true"></hero-image-wrapper></a>
                        <span class="flex flex-col items-start min-w-0">
                          <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, false)" class="inline-flex items-center max-w-full font-semibold"><span class="whitespace-nowrap">{{ player.check ? '\u00a0' : player.battletag }}</span></a>
                          <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, true)" class="inline-flex items-center max-w-full text-subtext text-xs"><span class="whitespace-nowrap">{{ $heroName(player.hero) }}</span></a>
                        </span>
                      </span>
                    </td>
                    <template v-for="kind in ['player', 'hero', 'role', 'map']" :key="kind">
                    <!-- No divider between the value and its chevron -->
                    <td class="!border-r-0">
                      <span v-if="player.check"></span>
                      <span v-else-if="player[kind + '_mmr'] == null && mmrPending(kind == 'map')" class="text-subtext italic">{{ $t('Pending') }}</span>
                      <!-- No map MMR for brawls -->
                      <span v-else-if="player[kind + '_mmr'] == null" class="text-subtext">—</span>
                      <span v-else class="inline-flex items-center gap-2 whitespace-nowrap">
                        <span class="text-subtext">{{ Math.round(player[kind + '_mmr'] - player[kind + '_change']) }}</span>
                        <span class="text-subtext">→</span>
                        <span class="font-semibold">{{ player[kind + '_mmr'] }}</span>
                        <span :class="['text-xs', player[kind + '_change'] >= 0 ? 'text-win' : 'text-loss']">{{ (player[kind + '_change'] > 0 ? '+' : '') + player[kind + '_change'] }}</span>
                      </span>
                    </td>
                    <!-- To this player's MMR page on this MMR -->
                    <td class="relative">
                      <a v-if="!player.check && player[kind + '_mmr'] != null" :href="mmrPageLink(player, kind)" :title="$t('HP MMR Breakdown')" class="link-cell"><basil-icon name="arrow-small"></basil-icon></a>
                    </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </scroll-hint-container>
        </panel-box>

        <panel-box v-if="data.experience_breakdown" :title="$t('Experience')" :subtitle="$t('Team experience over the course of the match.')" :divider="false" class="overflow-x-clip">
          <dual-line-chart :data="data.experience_breakdown" :winner="data.winner"></dual-line-chart>
        </panel-box>

        <dynamic-banner-ad :patreon-user="patreonUser" :index="5" :mobile-override="false"></dynamic-banner-ad>

        <!-- Advanced Stats: one team at a time, a category at a time; the search looks through every category -->
        <panel-box :title="$t('Advanced Stats')" :subtitle="$t('Detailed stats per player, grouped by category.')" :divider="false">
          <template #right>
            <tab-button class="ml-auto self-start" :small="true" :tab1text="teamTitle(0)" :tab2text="teamTitle(1)" :ignoreclick="true" @tab-click="side => advancedTeam = side === 'left' ? 0 : 1"></tab-button>
          </template>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <tab-button :small="true" :dark="true" :tabs="advancedSections.map(section => ({ key: section.title, text: section.title }))" :overridedefaultside="advancedCategory" :ignoreclick="true" :class="{ 'opacity-50': statSearch.trim() }" @tab-click="key => { advancedCategory = key; statSearch = ''; }"></tab-button>
            <search-input v-model="statSearch" :placeholder="$t('Search stats')" class="w-full sm:w-[18.125rem]"></search-input>
          </div>
          <scroll-hint-container>
            <table class="w-full min-w-[50rem] rounded-table sticky-first-column">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm leading-4">{{ $t('Stat') }}</th>
                  <th v-for="(player, index) in data.players[advancedTeam]" :key="index" class="py-2 px-3 text-center text-sm leading-4">
                    <!-- The portrait and name to the player's profile, the hero to their stats on it, as in the tables above -->
                    <span class="inline-flex items-center gap-2 max-w-full text-left">
                      <a :href="getPlayerProfileLink(player, false)" class="shrink-0"><hero-image-wrapper :hero="player.hero" size="small" :excludehover="true"></hero-image-wrapper></a>
                      <span class="flex flex-col items-start gap-0.5 min-w-0">
                        <a :href="getPlayerProfileLink(player, false)" :class="['inline-flex items-center max-w-full', player.check ? 'text-subtext hover:underline' : 'link-row']"><span class="truncate">{{ player.check ? '\u00a0' : player.battletag }}</span></a>
                        <a :class="player.check ? 'hover:underline' : 'link-row'" :href="getPlayerProfileLink(player, true)" class="inline-flex items-center max-w-full text-subtext text-xs font-normal"><span class="truncate">{{ $heroName(player.hero) }}</span></a>
                      </span>
                    </span>
                  </th>
                </tr>
              </thead>
              <tbody class="text-center">
                <tr v-for="row in shownAdvancedRows" :key="row.key">
                  <td class="py-2 px-3 text-left font-semibold">{{ $t(row.label) }}<span v-if="statSearch.trim()" class="ml-2 text-xs font-normal text-subtext">{{ $t(row.category) }}</span></td>
                  <td v-for="(player, index) in data.players[advancedTeam]" :key="index">{{ row.key === 'time_spent_dead' ? formatSeconds(player.score[row.key]) : formatValue(player.score[row.key]) }}</td>
                </tr>
                <tr v-if="!shownAdvancedRows.length">
                  <td :colspan="data.players[advancedTeam].length + 1" class="py-4 text-subtext">{{ $t('No stats match ":search".', { search: statSearch }) }}</td>
                </tr>
                <!-- Blank rows up to the longest category, so the box keeps its height between tabs -->
                <tr v-for="n in advancedFillerRows" :key="'filler' + n" class="invisible" aria-hidden="true">
                  <td class="py-2 px-3">&nbsp;</td>
                </tr>
              </tbody>
            </table>
          </scroll-hint-container>
        </panel-box>
      </div>
    </div>
    <!-- The page's layout with grey blocks while it loads -->
    <!-- The load failed, or there's no such match: the error page's card in place of the match -->
    <div v-else-if="loadError" class="w-full max-w-[120rem] mx-auto px-4 md:px-8 pt-10 pb-10">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <match-skeleton v-else-if="isLoading" :overrideimage="esport ? getLoadingImage() : undefined" :esport="!!esport"></match-skeleton>
  </div>
</template>

<script>
import { layoutWidth } from '../utils/layoutWidth';
  import { formatGameDate } from '../utils/formatGameDate';
  import { hasVoidEye } from '../voidEye';
  import moment from 'moment-timezone';
  import pageBody from '../utils/pageBody';

  export default {
    name: 'SingleMatch',
    mixins: [pageBody],
    components: {
    },
    props: {
      esport: String,
      series: String,
      replayid: Number,
      // On the dashboard: with no match given, this player's latest one
      player: { type: Object, default: null },
      user: Object,
      patreonUser: Boolean,
      tournament: String,
      // Replay viewer: any Battle.net login, season games only
      replayViewerAllowed: { type: Boolean, default: false },
      analyticsCutover: { type: String, default: null },
    },
    data(){
      return {
        windowWidth: layoutWidth(),
        // The recent-players row's height, so the map art can start behind it
        navOffset: 0,
        cancelTokenSource: null,
        isLoading: false,
        loadError: null,
        userTimezone: moment.tz.guess(),
        data: null,
        latestId: null,
        // Checks for the game's MMR while it's still being calculated
        mmrPollTimer: null,
        mmrPollStarted: null,
        mmrChecking: false,
        // Match Scores: grouped by team until a column is clicked
        scoreSort: null,
        scoreSortDir: 'desc',
        // Advanced Stats: the team shown, its category, and a search across every category
        advancedTeam: 0,
        advancedCategory: 'Combat',
        statSearch: '',
        // The design's six categories; a stat sits in one
        sections: [
        {
          title: 'Combat',
          rows: [
            { label: 'Kills', key: 'kills' },
            { label: 'Assists', key: 'assists' },
            { label: 'Takedowns', key: 'takedowns' },
            { label: 'Deaths', key: 'deaths' },
            { label: 'Hero Damage', key: 'hero_damage' },
            { label: 'Physical Damage Done', key: 'physical_damage' },
            { label: 'Spell Damage Done', key: 'spell_damage' },
            { label: 'Damage Taken', key: 'damage_taken' },
            { label: 'Time Spent Dead', key: 'time_spent_dead' },
            { label: 'Escapes', key: 'escapes' },
            { label: 'Vengeances', key: 'vengeance' },
            { label: 'Outnumbered Deaths', key: 'outnumbered_deaths' },
            ],
        },
        {
          title: 'Siege',
          rows: [
            { label: 'Siege Damage', key: 'siege_damage' },
            { label: 'Structure Damage', key: 'structure_damage' },
            { label: 'Minion Damage', key: 'minion_damage' },
            { label: 'Lane Merc. Damage', key: 'creep_damage' },
            { label: 'Summon Damage', key: 'summon_damage' },
            ],
        },
        {
          title: 'Macro',
          rows: [
            { label: 'Experience Contribution', key: 'experience_contribution' },
            { label: 'Merc. Camp Captures', key: 'merc_camp_captures' },
            { label: 'Watch Tower Captures', key: 'watch_tower_captures' },
            { label: 'Team Exp.', key: 'meta_experience' },
            ],
        },
        {
          title: 'Team Fight',
          rows: [
            { label: 'Teamfight Damage Taken', key: 'teamfight_damage_taken' },
            { label: 'Teamfight Hero Damage', key: 'teamfight_hero_damage' },
            { label: 'Teamfight Escapes', key: 'teamfight_escapes' },
            { label: 'Teamfight Healing', key: 'teamfight_healing' },
            ],
        },
        {
          title: 'Defense/Healing',
          rows: [
            { label: 'Healing', key: 'healing' },
            { label: 'Self Healing', key: 'self_healing' },
            { label: 'Clutch Heals', key: 'clutch_heals' },
            { label: 'Ally Protection', key: 'protection_allies' },
            { label: 'Crowd Control Enemies', key: 'time_cc_enemy_heroes' },
            { label: 'Enemy Silence Duration', key: 'silencing_enemies' },
            { label: 'Enemy Rooted Duration', key: 'rooting_enemies' },
            { label: 'Enemy Stunned Duration', key: 'stunning_enemies' },
            ],
        },
        {
          title: 'Other',
          rows: [
            { label: 'Regeneration Globes', key: 'regen_globes' },
            { label: 'Town Kills', key: 'town_kills' },
            { label: 'Kill Streak', key: 'highest_kill_streak' },
            { label: 'Multikills', key: 'multikill' },
            ],
        },
        ],
      }
    },
    created(){
      if (this.waiting) {
        return;
      }
      this.getData();
    },
    mounted() {
      this.measureNav();
      window.addEventListener('resize', this.measureNav);
    },
    beforeUnmount() {
      window.removeEventListener('resize', this.measureNav);
      this.stopMmrPoll();
    },
    computed: {
      matchId() {
        return this.replayid ?? this.latestId;
      },
      advancedSections() {
        return this.sections;
      },
      // The category's stats; while searching, matching stats from every category, each named with its category
      shownAdvancedRows() {
        const search = this.statSearch.trim().toLowerCase();
        if (search) {
          return this.sections.flatMap(section => section.rows
            .filter(row => row.label.toLowerCase().includes(search) || this.$t(row.label).toLowerCase().includes(search))
            .map(row => ({ ...row, category: section.title })));
        }
        return this.sections.find(section => section.title === this.advancedCategory)?.rows ?? [];
      },
      advancedFillerRows() {
        const longest = Math.max(...this.sections.map(section => section.rows.length));
        return Math.max(0, longest - Math.max(this.shownAdvancedRows.length, 1));
      },
      canDownload() {
        return this.data.downloadable || (this.esport && (this.esport == 'CCL' || this.esport == 'Other'));
      },
      // "21 minutes 5 seconds" as "21:05"
      gameLength() {
        const text = String(this.data.game_length ?? '');
        const minutes = text.match(/(\d+)\s*minute/);
        const seconds = text.match(/(\d+)\s*second/);
        if (!minutes && !seconds) {
          return text;
        }
        return (minutes ? minutes[1] : '0') + ':' + String(seconds ? seconds[1] : 0).padStart(2, '0');
      },
      // Match Scores' columns; deaths are best low
      // In rem, so they shrink with the site's scale and the table fits a laptop's card without scrolling
      scoreColumns() {
        return [
          // HP Score, not HP Rating: that's the Leaderboard's season rating, a different number
          { key: 'total_rank', label: this.$t('HP Score'), value: player => player.total_rank, width: 'w-[11.25rem]' },
          { key: 'kills', label: this.$t('Kills'), value: player => player.score.kills, width: 'w-[6rem]' },
          { key: 'takedowns', label: this.$t('Takedowns'), value: player => player.score.takedowns, width: 'w-[8rem]' },
          { key: 'deaths', label: this.$t('Deaths'), value: player => player.score.deaths, lowest: true, width: 'w-[6rem]' },
          { key: 'siege_damage', label: this.$t('Siege Dmg'), value: player => player.score.siege_damage, width: 'w-[9rem]' },
          { key: 'hero_damage', label: this.$t('Hero Dmg'), value: player => player.score.hero_damage, width: 'w-[9rem]' },
          { key: 'total_healing', label: this.$t('Healing'), value: player => player.score.total_healing, width: 'w-[9rem]' },
          { key: 'damage_taken', label: this.$t('Dmg Taken'), value: player => player.score.damage_taken || 0, width: 'w-[9rem]' },
          { key: 'experience_contribution', label: this.$t('XP Contrib.'), value: player => player.score.experience_contribution, width: 'w-[9rem]' },
        ];
      },
      // Each column's best value over all ten players
      bestScores() {
        const players = [...this.data.players[0], ...this.data.players[1]];
        return Object.fromEntries(this.scoreColumns.map(column => {
          const values = players.map(player => Number(column.value(player)) || 0);
          return [column.key, column.lowest ? Math.min(...values) : Math.max(...values)];
        }));
      },
      scoreGroups() {
        // Unsorted: by team, each team by HP Score
        if (!this.scoreSort) {
          return [0, 1].map(team => ({ key: team, label: this.teamTitle(team) + ' · ' + (this.data.winner == team ? this.$t('Victory') : this.$t('Defeat')), won: this.data.winner == team, players: [...this.data.players[team]].sort((a, b) => (Number(b.total_rank) || 0) - (Number(a.total_rank) || 0)) }));
        }
        const column = this.scoreColumns.find(item => item.key === this.scoreSort);
        const players = [...this.data.players[0], ...this.data.players[1]]
          .sort((a, b) => (Number(column.value(b)) || 0) - (Number(column.value(a)) || 0));
        return [{ key: 'sorted', label: null, players: this.scoreSortDir === 'desc' ? players : players.reverse() }];
      },
      // Each pick or ban with its team: a pick's from the team that played the hero, a ban's from that team's bans
      draftRows() {
        return (this.data.draft_order || []).map(row => {
          if (row.hero === 'No Pick') {
            return { ...row, team: null };
          }
          const heroId = row.hero.id;
          let team = null;
          if (row.type == 0) {
            team = [0, 1].find(side => (this.data.replay_bans?.[side] || []).some(ban => ban.hero && ban.hero.id === heroId)) ?? null;
          } else {
            team = [0, 1].find(side => this.data.players[side].some(player => player.hero && player.hero.id === heroId)) ?? null;
          }
          return { ...row, team };
        });
      },
      firstPickTeam() {
        return this.draftRows.find(row => row.type != 0 && row.team !== null)?.team ?? null;
      },
      // A non-esport game from the season start on: the ones the replay viewer can show
      isWatchableGame() {
        return !this.esport && !!this.analyticsCutover && !!this.data
          && this.data.game_date >= this.analyticsCutover;
      },
      // Non-draft modes still have replay_bans rows, all hero 0
      showBans(){
        if(!this.data.replay_bans || this.data.replay_bans.length == 0){
          return false;
        }
        const hasDraft = this.data.draft_order && this.data.draft_order.length > 0;
        const hasRealBan = Object.values(this.data.replay_bans).some(team => team.some(ban => ban.hero !== 0));
        return hasDraft || hasRealBan;
      },
    },
    watch: {
    },
    methods: {
      hasVoidEye,
      measureNav() {
        if (this.bodyonly) {
          return;
        }
        this.navOffset = document.getElementById('alt-account-nav')?.offsetHeight ?? 0;
      },
      // A party's players side by side, in the order the first of them appears
      partyOrder(team) {
        const players = this.data.players[team];
        const order = [];
        players.forEach(player => {
          if (order.includes(player)) {
            return;
          }
          order.push(...(player.party ? players.filter(other => other.party === player.party) : [player]));
        });
        return order;
      },
      teamTitle(team) {
        return this.esport ? this.getEsportTeamName(team) : this.$t(team == 0 ? 'Team 1' : 'Team 2');
      },
      // The numbers under a team's players
      teamStats(team) {
        const players = this.data.players[team];
        const totals = [
          { title: this.$t('Team Level'), value: players[0].score.level },
          { title: this.$t('Takedowns'), value: this.getTakedownsValue(players) },
        ];
        const averages = this.esport
          ? [{ title: this.$t('Hero Level'), value: this.getAverageValue('avg_hero_level', players) }]
          : [
            ...(this.data.mmr_status === 'failed' ? [] : [
              { title: this.$t('HP MMR'), value: this.averageMmr('player_mmr', players) },
              { title: this.$t('HP Hero MMR'), value: this.averageMmr('hero_mmr', players) },
              { title: this.$t('HP Role MMR'), value: this.averageMmr('role_mmr', players) },
            ]),
            { title: this.$t('Account Level'), value: this.getAverageValue('account_level', players) },
          ];
        return { totals, averages };
      },
      // Waiting on the MMR calculator; brawls never get a map MMR
      mmrPending(isMap = false) {
        return this.data.mmr_status === 'pending' && !(isMap && this.data.game_map?.type === 'brawl');
      },
      // A hover line: the MMR with its rank tier pill, Pending until it's calculated, or nothing
      mmrLine(label, value, isMap = false, rank = null) {
        if (value != null) {
          return { text: this.$t(label) + ': ' + value, tier: rank };
        }
        return this.mmrPending(isMap) ? this.$t(label) + ': ' + this.$t('Pending') : null;
      },
      averageMmr(key, players) {
        return this.mmrPending() ? this.$t('Pending') : this.getAverageValue(key, players.filter(player => player[key] != null));
      },
      mapBans(team) {
        const bans = team == 0 ? this.data.map_bans?.team_zero_ban_data : this.data.map_bans?.team_one_ban_data;
        return bans ? [bans.map_ban_one, bans.map_ban_two].filter(Boolean) : [];
      },
      sortScores(key) {
        if (this.scoreSort === key) {
          // Second click flips it; a third goes back to the teams
          if (this.scoreSortDir === 'desc') {
            this.scoreSortDir = 'asc';
          } else {
            this.scoreSort = null;
            this.scoreSortDir = 'desc';
          }
          return;
        }
        this.scoreSort = key;
        this.scoreSortDir = 'desc';
      },
      isBestScore(column, player) {
        return (Number(column.value(player)) || 0) === this.bestScores[column.key];
      },
      formatSeconds(value) {
        return (value ? Number(value).toLocaleString('en-US') : 0) + 's';
      },
      resizeTables(){
        if(this.$el && this.$el.querySelectorAll('table')){
          const tables = this.$el.querySelectorAll('table');
          tables.forEach(table => {
            var tablewrapper = table.closest('.table-container');
            if(tablewrapper){
              // On mobile we prefer native horizontal scroll for readability.
              // Fixed-column tables scroll too, so every section keeps the same column widths.
              if (this.windowWidth < 1024 || table.classList.contains('fixed-column-table')) {
                table.style.transformOrigin = '';
                table.style.transform = '';
                tablewrapper.style.height = '';
                return;
              }

              const wrapperWidth = tablewrapper.clientWidth || this.windowWidth;
              const scale = Math.min(1, wrapperWidth / table.clientWidth);

              if (scale < 1) {
                table.style.transformOrigin = 'top left';
                table.style.transform = `scale(${scale})`;
                tablewrapper.style.height = (table.clientHeight * scale) + 'px';
              } else {
                // Never scale up; upscaling causes clipping on narrower layouts.
                table.style.transformOrigin = '';
                table.style.transform = '';
                tablewrapper.style.height = '';
              }
            }
          })
        }
      },
     async getData(){
      this.isLoading = true;
      this.loadError = null;
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      this.cancelTokenSource = this.$axios.CancelToken.source();
      try{
        if (this.bodyonly && !this.replayid) {
          const { battletag, blizz_id, region } = this.player;
          this.latestId = (await this.pageAsk('/api/v2/player/match/latest', { battletag, blizz_id, region })).data.replayID;
          if (!this.latestId) {
            this.loadError = { status: 404, message: this.$t('No games uploaded for this player yet.'), retry: null };
            return;
          }
        }
        const response = await this.pageAsk("/api/v1/match/single", {
          esport: this.esport,
          replayID: this.matchId,
          tournament: this.tournament,
        }, 
        {
          cancelToken: this.cancelTokenSource.token,
        });

        if (response.data?.status === 'incomplete') {
          this.leave();
          return;
        }
        // No such match (or one this viewer can't see)
        if (!response.data?.game_map) {
          this.loadError = { status: 404, message: null, retry: null };
          return;
        }

        this.data = response.data;
        this.startMmrPoll();
      }catch(error){
        if (error.response?.data?.status === 'incomplete') {
          this.leave();
          return;
        }
        this.loadError = this.$loadError(error, () => this.getData());
      }finally {
        this.cancelTokenSource = null; // Reset cancel token source
        this.isLoading = false;
        this.$nextTick(() => {
          if(this.windowWidth < 1500){
            this.resizeTables();
          }
        
        });
      }
    },
    // A match that can't be shown: back to the home page, or a message on the dashboard
    leave() {
      if (this.bodyonly) {
        this.loadError = { status: 404, message: null, retry: null };
      } else {
        window.location.href = '/';
      }
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    // A game uploaded before the MMR calculator reached it: check every 5 seconds for 5 minutes, then fill it in
    startMmrPoll() {
      if (this.esport || this.data?.mmr_status !== 'pending' || this.mmrPollTimer) {
        return;
      }
      this.mmrPollStarted = Date.now();
      this.mmrPollTimer = setInterval(this.checkMmr, 5000);
      document.addEventListener('visibilitychange', this.onMmrVisible);
    },
    stopMmrPoll() {
      clearInterval(this.mmrPollTimer);
      this.mmrPollTimer = null;
      document.removeEventListener('visibilitychange', this.onMmrVisible);
    },
    // Browsers slow timers in background tabs; check as soon as the page is looked at
    onMmrVisible() {
      if (document.visibilityState === 'visible') {
        this.checkMmr();
      }
    },
    async checkMmr() {
      if (!this.mmrPollTimer || this.mmrChecking) {
        return;
      }
      if (Date.now() - this.mmrPollStarted > 5 * 60 * 1000) {
        this.stopMmrPoll();
        return;
      }
      this.mmrChecking = true;
      try {
        const response = await this.$axios.post('/api/v1/match/single/mmr', { replayID: this.matchId });
        if (response.data?.mmr_status && response.data.mmr_status !== 'pending') {
          this.stopMmrPoll();
          await this.reloadQuietly();
        }
      } catch (e) {
        // Tried again on the next tick
      } finally {
        this.mmrChecking = false;
      }
    },
    // The match again behind what's shown, so nothing blanks while it loads
    async reloadQuietly() {
      try {
        const response = await this.$axios.post('/api/v1/match/single', {
          esport: this.esport,
          replayID: this.matchId,
          tournament: this.tournament,
        });
        if (response.data?.game_map) {
          this.data = response.data;
          this.$nextTick(() => {
            if (this.windowWidth < 1500) {
              this.resizeTables();
            }
          });
        }
      } catch (e) {
        // Kept as it was
      }
    },
    getAverageValue(type, data) {
      if (!data || data.length === 0) {
        return 0;
      }

      const filteredData = data.filter(obj => obj.blizz_id !== null);

      let sum;
      if (type === "prev_player_mmr") {
        sum = filteredData.reduce((acc, curr) => acc + (curr.player_mmr - curr.player_change || 0), 0);
      } else if (type === "prev_hero_mmr") {
        sum = filteredData.reduce((acc, curr) => acc + (curr.hero_mmr - curr.hero_change || 0), 0);
      } else if (type === "prev_role_mmr") {
        sum = filteredData.reduce((acc, curr) => acc + (curr.role_mmr - curr.role_change || 0), 0);
      } else {
        sum = filteredData.reduce((acc, curr) => acc + (curr[type] || 0), 0);
      }

      const length = filteredData.length;
      
      const average = sum / length;
      
      return average.toFixed(0);
    },

    getEsportTeamName(team){
      if(!this.esport){
        return null;
      }
      let teamName = "";
        if(team == 0){
          teamName = this.data.team_names.team_one.team_name;
        }else{
          teamName = this.data.team_names.team_two.team_name;
        }
      return teamName;
    },

    getWinnerLoser(team, winner){


      if(this.esport){
        let first_pick = this.data.first_pick;

        if(winner == 0 && team == 0){
          if(first_pick == team){
            return "First Pick - Winner";
          }else{
            return "Map Pick - Winner";
          }
        }else if(winner == 1 && team == 0){
          if(first_pick == team){
            return "First Pick - Loser";
          }else{
            return "Map Pick - Loser";
          }
        }else if(winner == 0 && team == 1){
          if(first_pick == team){
            return "First Pick - Loser";
          }else{
            return "Map Pick - Loser";
          }
        }else if(winner == 1 && team == 1){
          if(first_pick == team){
            return "First Pick - Winner";
          }else{
            return "Map Pick - Winner";
          }
        }
      }


      if(winner == 0 && team == 0){
        return "Team 1 Winner";
      }else if(winner == 1 && team == 0){
        return "Team 1 Loser";
      }else if(winner == 1 && team == 1){
        return "Team 2 Winner";
      }else if(winner == 0 && team == 1){
        return "Team 2 Loser";
      }


    },
    formatDate(dateString) {
      return formatGameDate(dateString);
    },
    formatValue(value){
      return value ? value.toLocaleString('en-US') : 0;
    },
    getLoadingImage(){
      if(this.esport == "NGS"){
        return "/images/NGS/no-image-clipped.png"
      }else if(this.esport == "CCL"){
        return "/images/CCL/600-600-HHE_CCL_Logo_rectangle.png"
      }
    },
    downloadReplay(data, replayID){
      if(!this.user || (data && data.replay_download_blocked)){
        return;
      }
      // Identity comes from the session now, not the query string — this is a
      // route on this site rather than a call out to the API host.
      const params = new URLSearchParams();
      if(this.esport == "CCL"){
        params.set('esport', 'CCL');
      }else if(this.esport == "Other"){
        params.set('esport', 'Other');
      }
      const query = params.toString();
      const path = `/Match/Single/${replayID}/Download${query ? '?' + query : ''}`;
      if (this.bodyonly) {
        window.open(path, '_blank');
      } else {
        window.location = path;
      }
    },
    getTakedownsValue(data){
      let totalKills = 0;

      for (let i = 0; i < data.length; i++) {
          totalKills += data[i].score.kills;
      }

      return totalKills;
    },

    // The player's MMR page for this game's type, on the Hero, Role or Map MMR
    mmrPageLink(player, kind) {
      const query = { game_type: this.data.game_type_short };
      if (kind === 'hero') query.hero = player.hero.name;
      if (kind === 'role') query.role = player.hero.new_role;
      if (kind === 'map') query.map = this.data.game_map.name;
      return '/Player/' + player.battletag + '/' + player.blizz_id + '/' + this.data.region + '/MMR?' + new URLSearchParams(query).toString();
    },
    getPlayerProfileLink(item, heroPage){
      if(item.check){
        return 'javascript:void(0)';
      }
      var url = "";
      if(this.esport){
        if(this.esport == "Other"){
          url = '/Esports/' + this.esport + '/' + this.series + '/Player/' + item.battletag + '/' + item.blizz_id;

          if(heroPage){
            url = url + '/Hero/' + item.hero.name;
          }
          return url;
    
        }else{
          url = '/Esports/' + this.esport + '/Player/' + item.battletag + '/' + item.blizz_id;

          if(heroPage){
            url = url + '/Hero/' + item.hero.name;
          }

          if(this.esport == "HeroesInternational"){
            url = url + '?tournament=' + this.tournament;
          }
          return url;
        }
      }
      url = '/Player/' + item.battletag + '/' + item.blizz_id + '/' + this.data.region;
      if(heroPage){
        url = url + '/Hero/' + item.hero.name;
      }
      return url;
    },
    getEsportTitle(){
      if(this.series){
        return this.series;
      }else if(this.esport == "HeroesInternational"){
        if(this.tournament == "main"){
          return "Heroes International";
        }
        if(this.tournament == "nationscup"){
          return "Heroes International Nations Cup";
        }
      }

      return this.esport;
    },
  }
}
</script>