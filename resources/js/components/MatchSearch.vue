<template>
  <div>
    <!-- As the global pages: the heading with the filters beside it -->
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
        <page-heading :heading="'Replay Search'">
          <template #headingInfo>
            <round-image class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
              <ul class="font-normal list-disc pl-5 space-y-1">
                <li v-for="line in searchInfo" :key="line">{{ line }}</li>
              </ul>
            </round-image>
          </template>
        </page-heading>
      </template>
      <filters
        :onFilter="filterData"
        :filters="filters"
        :isLoading="isLoading || toploading"
        :gametypedefault="gametypedefault"
        :includegametypefull="true"
        :includegamemap="true"
        :includeregion="true"
        :includegameversion="true"
        :includegamedaterange="true"
        :includemultihero="true"
        :includemmrranges="true"
        :includeplayerpicker="true"
        :excludetimeframes="true"
        :advancedfiltering="advancedfiltering"
        :includeesports="true"
        >
      </filters>
    </player-page-top>




    <div v-if="!toponly" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <p v-if="errors.length" class="text-red">{{ errors.map(error => $t(error)).join(' ') }}</p>
      <!-- The search failed (a timeout or server error), not "no matches" -->
      <error-card v-if="loadError" :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>

      <!-- Before the first search, the heading's info sits where the matches will load -->
      <panel-box v-if="!rows && !isLoading && !loadError">
        <ul class="list-disc pl-5 space-y-1">
          <li v-for="line in searchInfo" :key="line">{{ line }}</li>
        </ul>
      </panel-box>

      <template v-if="rows">
        <p v-if="rows.length == 0 && !isLoading && !hasMore">{{ $t('No replays match those filters.') }}</p>
        <div v-if="rows.length" class="flex flex-wrap justify-end items-center gap-4">
          <tab-button :tab1text="'Compact'" :tab2text="'Expanded'" :ignoreclick="true" @tab-click="setStyle" :overridedefaultside="expanded ? 'right' : 'left'"></tab-button>
          <pagination-bar :current="currentPage" :last="lastPage" @page="goToPage"></pagination-bar>
        </div>
        <!-- Laid out like the esports team match history: match rows without a player, so a teal strip and both teams -->
        <panel-box v-if="shownRows.length && expanded">
          <div class="flex justify-between items-center pb-4 mb-4 border-b border-gray-dark font-medium text-subtext max-2xl:hidden">
            <span class="flex-1 max-w-[25.625rem] pl-6">{{ $t('Match') }}</span>
            <span class="flex-1 px-4 text-center">{{ $t('Scoreboard') }}</span>
            <span class="w-[22.625rem] shrink-0 px-4">{{ $t('Players') }}</span>
          </div>

          <div v-for="(row, index) in shownRows" :key="row.key || row.replayID" class="group/replay relative mb-1.5">
            <!-- An ad every 50 games, as on the leaderboard: one in the middle of each 100-game page -->
            <div v-if="!patreonUser && index != 0 && index % 50 === 0" class="mb-1.5"><dynamic-banner-ad :patreon-user="patreonUser" :index="index + 3" :mobile-override="true"></dynamic-banner-ad></div>
            <div class="group/row relative flex flex-wrap items-center justify-between gap-y-4 rounded overflow-hidden 2xl:flex-nowrap group-odd/replay:bg-surface-1 group-even/replay:bg-surface-2">
              <div class="absolute inset-0 pointer-events-none group-hover/row:bg-white/10"></div>
              <a :href="matchUrl(row)" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>

              <div class="relative flex-1 md:max-w-[25.625rem] min-w-[18.75rem] self-stretch flex items-center max-md:justify-center pl-6 py-4">
                <div v-if="row.game_map" class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="mapArt(row)"></div>
                <div class="absolute inset-y-0 left-0 w-1.5 bg-teal"></div>
                <div class="relative flex flex-col gap-1.5 whitespace-nowrap">
                  <span class="font-bold">{{ row.game_map ? row.game_map.name : '' }}</span>
                  <span class="text-base font-medium text-header"><span v-if="row.league" class="inline-flex items-center gap-2"><img class="w-6 h-6 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="row.league.logo" alt=""/>{{ row.league.name }}</span><template v-else>{{ row.game_type ? $t(row.game_type.name) : '' }}</template></span>
                  <span class="text-sm">{{ $t(':round minutes · :region · :version', { round: Math.round(row.game_length / 60), region: row.region, version: row.game_version }) }}</span>
                  <span class="text-xs">{{ formatDate(row.game_date) }}</span>
                  <span class="relative z-[2] text-sm">
                    {{ $t('Match ID') }}
                    <a class="inline-flex items-center link-row" :href="matchUrl(row)">{{ row.replayID }}</a>
                  </span>
                </div>
              </div>

              <!-- Each team's kills | deaths | assists, drawn like the match history's KDA column -->
              <div class="relative z-[2] flex-1 flex flex-wrap justify-center gap-x-16 gap-y-4 px-4 py-4 min-w-0">
                <div v-for="side in sides(row)" :key="side.team" class="flex flex-col gap-0.5 items-center text-center">
                  <span :class="['text-sm font-semibold', side.won ? 'text-win' : 'text-red']">{{ row.team_names?.[side.team] || (side.won ? $t('Winner') : $t('Loser')) }}</span>
                  <!-- One grid for the icons and the totals, at least 7.375rem but as wide as the numbers need,
                       so two- and three-digit team totals never run into the separators and the icons stay over their numbers -->
                  <!-- Team totals reach three digits, so this grid grows to fit; its three columns stay equal -->
                  <span class="kda-grid !w-max min-w-[8.75rem] gap-y-1 items-center my-1">
                    <kda-icon v-for="(stat, index) in ['kills', 'deaths', 'assists']" :key="stat" :stat="stat" class="justify-self-center" :style="{ gridColumn: index * 2 + 1, gridRow: 1 }"></kda-icon>
                    <span class="row-start-2 text-2xl font-semibold whitespace-nowrap tabular-nums text-win">{{ teamTotal(row, side.team, 'kills') }}</span>
                    <span class="row-start-2 text-2xl font-semibold">|</span>
                    <span class="row-start-2 text-2xl whitespace-nowrap tabular-nums text-center text-red">{{ teamTotal(row, side.team, 'deaths') }}</span>
                    <span class="row-start-2 text-2xl font-semibold">|</span>
                    <span class="row-start-2 text-2xl whitespace-nowrap tabular-nums">{{ teamTotal(row, side.team, 'assists') }}</span>
                  </span>
                  <span class="text-sm font-medium text-subtext">{{ $t(':teamkda KDA', { teamkda: teamKda(row, side.team) }) }}</span>
                </div>
              </div>

              <!-- The match history's players column, winners first -->
              <div class="relative z-[2] flex gap-2 max-md:justify-center pl-4 2xl:pl-1.5 pr-12 py-4 w-full 2xl:w-[22.625rem] shrink-0">
                <div v-for="side in sides(row)" :key="side.team" class="flex flex-col gap-1.5 w-[9.375rem]">
                  <!-- Lined up with the hero icons: past the party icon's column, its line and their margins -->
                  <span :class="['text-sm font-semibold h-4 flex items-center pl-[calc(1.3125rem+2px)]', side.won ? 'text-win' : 'text-red']">{{ side.won ? $t('Winner') : $t('Loser') }}</span>
                  <!-- A party's icon sits centred beside a line in its colour running down the group -->
                  <div v-for="group in partyGroups(teamPlayers(row, side.team))" :key="group.start" class="flex items-center">
                    <span class="w-4 shrink-0 flex items-center justify-center">
                      <img v-if="group.party" class="w-4 h-4" :src="`/images/party_icons/ui_ingame_loadscreen_partylink_${group.party}.png`" alt=""/>
                    </span>
                    <span class="w-[2px] ml-[0.1875rem] self-stretch shrink-0 rounded-l-full" :style="group.party && group.players.length > 1 ? { backgroundColor: partyColors[group.party] } : null"></span>
                    <div class="flex flex-col gap-1.5 flex-1 min-w-0 ml-0.5">
                      <div v-for="(player, groupIndex) in group.players" :key="groupIndex" class="flex gap-1 h-4 items-center">
                        <img v-if="player.hero" class="w-4 h-4 rounded-full object-cover bg-surface-3 text-[0rem]" :src="`/images/heroes/${player.hero.short_name}.png`" :alt="player.hero.name"/>
                        <span v-if="player.check" class="flex-1 min-w-0 truncate text-sm font-medium text-subtext">&nbsp;</span>
                        <icon-with-hover v-else class="flex-1" popupsize="fit" :popup-hoverable="false">
                          <template #trigger>
                            <a v-if="player.url" :href="player.url" class="min-w-0 inline-flex items-center text-sm font-medium text-subtext link-row"><span class="truncate">{{ player.battletag }}</span></a>
                            <a v-else :href="`/Player/${player.battletag}/${player.blizz_id}/${player.region}`" @click="$redirectToProfile(player.battletag, player.blizz_id, player.region, false)" class="min-w-0 inline-flex items-center text-sm font-medium text-subtext link-row"><span class="truncate">{{ player.battletag }}</span></a>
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
            <div v-if="row.downloadable || isWatchable(row)" class="absolute z-[3] flex transition-opacity right-2 top-2 flex-col gap-2 md:opacity-0 md:group-hover/replay:opacity-100 md:focus-within:opacity-100 max-md:text-xl">
                    <replay-action-button v-if="row.downloadable && authenticated && !replayDownloadBlocked" class="max-md:hidden" :href="'/Match/Single/' + row.replayID + '/Download'" label="Download Replay" description="Download the replay file, to watch it in the game."><basil-icon name="download"></basil-icon></replay-action-button>
                    <login-required-hover v-else-if="row.downloadable && !authenticated" class="max-md:hidden" message="You need to be logged in to download replays."><span class="opacity-60 cursor-pointer"><basil-icon name="download"></basil-icon></span></login-required-hover>
                                        <replay-action-button v-if="isWatchable(row) && authenticated" :href="'/Analytics/Match/Single/' + row.replayID + '/Replay'" label="Watch Replay" description="Watch the game in the online replay viewer."><basil-icon name="replay"></basil-icon></replay-action-button>
                    <login-required-hover v-else-if="isWatchable(row)" message="You need to be logged in with Battle.net to watch replays."><span class="opacity-60 cursor-pointer"><basil-icon name="replay"></basil-icon></span></login-required-hover>
                  </div>
          </div>
        </panel-box>

        <!-- One line per game -->
        <panel-box v-else-if="shownRows.length">
          <div class="overflow-x-auto">
            <div class="md:min-w-max w-full">
              <div class="max-md:hidden flex items-center justify-between pb-4 mb-4 border-b border-gray-dark font-medium text-subtext">
                <span class="w-[20rem] shrink-0 pl-5">{{ $t('Match') }}</span>
                <span class="w-[10rem] shrink-0 px-4">{{ $t('Game Type') }}</span>
                <span class="w-[8.75rem] shrink-0 px-4">{{ $t('Match ID') }}</span>
                <span class="w-[5.5rem] shrink-0 px-4">{{ $t('Length') }}</span>
                <span class="w-[5.5rem] shrink-0 px-4">{{ $t('Region') }}</span>
                <span class="w-[8rem] shrink-0 px-4">{{ $t('Version') }}</span>
                <span class="w-[18rem] shrink-0 px-4">{{ $t('Winner') }}</span>
                <span class="w-[18rem] shrink-0 px-4">{{ $t('Loser') }}</span>
                <span class="w-20 shrink-0"></span>
              </div>
              <div v-for="(row, index) in shownRows" :key="row.key || row.replayID" class="group/replay relative">
                <!-- An ad every 50 games, as on the leaderboard: one in the middle of each 100-game page -->
                <div v-if="!patreonUser && index != 0 && index % 50 === 0" class="mb-1.5"><dynamic-banner-ad :patreon-user="patreonUser" :index="index + 3" :mobile-override="true"></dynamic-banner-ad></div>
                <match-row-mobile class="md:hidden" :bg="index % 2 ? 'bg-surface-2' : 'bg-surface-1'" :href="matchUrl(row)" :title="row.game_map ? row.game_map.name : ''" :date="formatDate(row.game_date)" :map-art="row.game_map ? row.game_map.sanitized_map_name : null" :action-icons="isWatchable(row) ? 1 : 0">
                  {{ row.league ? row.league.name : row.game_type ? $t(row.game_type.name) : '' }} · {{ formatLength(row.game_length) }} · {{ row.region }}
                </match-row-mobile>
                <div :class="['max-md:hidden group/row relative flex items-center justify-between rounded overflow-hidden mb-1', index % 2 ? 'bg-surface-2' : 'bg-surface-1']">
                  <div class="absolute inset-0 pointer-events-none group-hover/row:bg-white/10"></div>
                  <a :href="matchUrl(row)" class="absolute inset-0 z-[1]" :aria-label="$t('Open match')"></a>
                  <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
                    <div v-if="row.game_map" class="absolute inset-0 bg-cover bg-center opacity-40 [mask-image:linear-gradient(to_right,black_70%,transparent)]" :style="mapArt(row)"></div>
                    <div class="absolute inset-y-0 left-0 w-1.5 bg-teal"></div>
                    <div class="relative flex flex-col whitespace-nowrap">
                      <span class="font-bold">{{ row.game_map ? row.game_map.name : '' }}</span>
                      <span class="text-xs">{{ formatDate(row.game_date) }}</span>
                    </div>
                  </div>
                  <span class="relative w-[10rem] shrink-0 px-4 font-medium text-header truncate"><span v-if="row.league" class="inline-flex items-center gap-2"><img class="w-6 h-6 shrink-0 rounded-full object-contain bg-surface-3 text-[0rem]" :src="row.league.logo" alt=""/>{{ row.league.name }}</span><template v-else>{{ row.game_type ? $t(row.game_type.name) : '' }}</template></span>
                  <span class="relative z-[2] w-[8.75rem] shrink-0 px-4"><a class="inline-flex items-center link-row" :href="matchUrl(row)">{{ row.replayID }}</a></span>
                  <span class="relative w-[5.5rem] shrink-0 px-4">{{ formatLength(row.game_length) }}</span>
                  <span class="relative w-[5.5rem] shrink-0 px-4">{{ row.region }}</span>
                  <span class="relative w-[8rem] shrink-0 px-4 text-sm text-subtext">{{ row.game_version }}</span>
                  <div v-for="side in sides(row)" :key="side.team" class="relative z-[2] w-[18rem] shrink-0 px-4 py-2 flex items-center gap-1.5">
                    <hero-image-wrapper v-for="(hero, heroIndex) in row.heroes[side.team]" :key="heroIndex" size="row" :hero="hero" :mobileClick="true"></hero-image-wrapper>
                  </div>
                  <span class="w-20 shrink-0"></span>
                </div>
                <div v-if="row.downloadable || isWatchable(row)" class="absolute z-[3] flex transition-opacity right-4 top-1/2 -translate-y-1/2 flex-row-reverse gap-4 max-md:top-auto max-md:bottom-2 max-md:translate-y-0 md:opacity-0 md:group-hover/replay:opacity-100 md:focus-within:opacity-100 max-md:text-xl">
                    <replay-action-button v-if="row.downloadable && authenticated && !replayDownloadBlocked" class="max-md:hidden" :href="'/Match/Single/' + row.replayID + '/Download'" label="Download Replay" description="Download the replay file, to watch it in the game."><basil-icon name="download"></basil-icon></replay-action-button>
                    <login-required-hover v-else-if="row.downloadable && !authenticated" class="max-md:hidden" message="You need to be logged in to download replays."><span class="opacity-60 cursor-pointer"><basil-icon name="download"></basil-icon></span></login-required-hover>
                                        <replay-action-button v-if="isWatchable(row) && authenticated" :href="'/Analytics/Match/Single/' + row.replayID + '/Replay'" label="Watch Replay" description="Watch the game in the online replay viewer."><basil-icon name="replay"></basil-icon></replay-action-button>
                    <login-required-hover v-else-if="isWatchable(row)" message="You need to be logged in with Battle.net to watch replays."><span class="opacity-60 cursor-pointer"><basil-icon name="replay"></basil-icon></span></login-required-hover>
                  </div>
              </div>
            </div>
          </div>
        </panel-box>
        <div v-if="rows.length" class="flex justify-end">
          <pagination-bar :current="currentPage" :last="lastPage" @page="goToPage"></pagination-bar>
        </div>

        <!-- A search that ran out of time before filling a page says how far it got -->
        <p v-if="hasMore && !pageFull && searchedBackTo && !isLoading" class="text-sm text-center">
          {{ rows.length ? $t('Found :count so far.', { count: rows.length.toLocaleString('en-US') }) : $t('No matches yet.') }} {{ $t('Searched back to :date.', { date: formatDay(searchedBackTo) }) }}
          <button type="button" class="underline" @click="loadMore">{{ $t('Keep Searching') }}</button>
        </p>
      </template>

      <template v-if="isLoading">
        <!-- More pages loading under the shown ones: just the message -->
        <loading-component v-if="rows && shownRows.length" :compact="true" :textoverride="true">{{ $t('Searching replays...') }}</loading-component>
        <!-- The layout or page toggle and page numbers, in grey -->
        <div v-else class="flex flex-wrap justify-end items-center gap-4">
          <div class="relative">
            <tab-button class="invisible" :tab1text="'Compact'" :tab2text="'Expanded'" aria-hidden="true"></tab-button>
            <skeleton-box class="absolute inset-0"></skeleton-box>
          </div>
          <div class="relative">
            <pagination-bar class="invisible" :current="1" :last="2" aria-hidden="true"></pagination-bar>
            <skeleton-box class="absolute inset-0"></skeleton-box>
          </div>
        </div>
        <panel-box v-if="!rows || !shownRows.length" class="relative md:!rounded-tl-none">
          <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Searching replays...') }}</loading-component>
          <!-- The rows above with grey blocks, same column widths -->
          <template v-if="expanded">
            <div class="flex justify-between items-center pb-4 mb-4 border-b border-gray-dark font-medium max-2xl:hidden">
              <span class="flex-1 max-w-[25.625rem] pl-6"><span class="skeleton-text">{{ $t('Match') }}</span></span>
              <span class="flex-1 px-4 text-center"><span class="skeleton-text">{{ $t('Scoreboard') }}</span></span>
              <span class="w-[22.625rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Players') }}</span></span>
            </div>
            <div v-for="row in 6" :key="row" class="mb-1.5 flex flex-wrap items-center justify-between gap-y-4 rounded overflow-hidden bg-surface-1 2xl:flex-nowrap">
              <div class="relative flex-1 md:max-w-[25.625rem] min-w-[18.75rem] self-stretch flex items-center pl-6 py-4">
                <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
                <div class="flex flex-col gap-2">
                  <skeleton-box class="w-36 h-4"></skeleton-box>
                  <skeleton-box class="w-24 h-4"></skeleton-box>
                  <skeleton-box class="w-48 h-3"></skeleton-box>
                  <skeleton-box class="w-36 h-3"></skeleton-box>
                  <skeleton-box class="w-32 h-3"></skeleton-box>
                </div>
              </div>
              <div class="flex-1 flex flex-wrap justify-center gap-x-16 gap-y-4 px-4 py-4 min-w-0">
                <!-- Label, the three scoreboard icons, kills | deaths | assists, KDA -->
                <div v-for="side in 2" :key="side" class="flex flex-col gap-0.5 items-center">
                  <skeleton-box class="w-14 h-4"></skeleton-box>
                  <span class="kda-grid !w-max min-w-[8.75rem] my-1">
                    <skeleton-box v-for="(icon, index) in 3" :key="icon" class="w-6 h-6" :style="{ gridColumn: index * 2 + 1 }"></skeleton-box>
                  </span>
                  <skeleton-box class="w-[8.75rem] h-8 rounded"></skeleton-box>
                  <skeleton-box class="w-16 h-4 mt-1"></skeleton-box>
                </div>
              </div>
              <div class="flex gap-2 pl-4 2xl:pl-1.5 pr-12 py-4 w-full 2xl:w-[22.625rem] shrink-0">
                <div v-for="side in 2" :key="side" class="flex flex-col gap-1.5 w-[9.375rem]">
                  <skeleton-box class="w-14 h-4"></skeleton-box>
                  <div v-for="player in 5" :key="player" class="flex gap-1 h-4 items-center">
                    <span class="w-[1.1875rem] shrink-0"></span>
                    <skeleton-box class="w-4 h-4 shrink-0 !rounded-full"></skeleton-box>
                    <skeleton-box class="flex-1 h-3"></skeleton-box>
                  </div>
                </div>
              </div>
            </div>
          </template>
          <div v-else class="overflow-x-auto">
            <div class="md:min-w-max w-full">
              <div class="max-md:hidden flex items-center justify-between pb-4 mb-4 border-b border-gray-dark font-medium">
                <span class="w-[20rem] shrink-0 pl-5"><span class="skeleton-text">{{ $t('Match') }}</span></span>
                <span class="w-[10rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Game Type') }}</span></span>
                <span class="w-[8.75rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Match ID') }}</span></span>
                <span class="w-[5.5rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Length') }}</span></span>
                <span class="w-[5.5rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Region') }}</span></span>
                <span class="w-[8rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Version') }}</span></span>
                <span class="w-[18rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Winner') }}</span></span>
                <span class="w-[18rem] shrink-0 px-4"><span class="skeleton-text">{{ $t('Loser') }}</span></span>
                <span class="w-20 shrink-0"></span>
              </div>
              <div v-for="row in 12" :key="row" class="md:hidden mb-1 flex flex-col gap-1.5 rounded bg-surface-1 pl-5 pr-3 py-2.5">
                <skeleton-box class="w-32 h-4"></skeleton-box>
                <skeleton-box class="w-40 h-3"></skeleton-box>
                <skeleton-box class="w-48 max-w-full h-3"></skeleton-box>
              </div>
              <div v-for="row in 12" :key="'desktop' + row" class="max-md:hidden mb-1 flex items-center justify-between rounded overflow-hidden bg-surface-1">
                <div class="relative w-[20rem] shrink-0 self-stretch flex items-center pl-5 py-2.5">
                  <div class="absolute inset-y-0 left-0 w-1.5 bg-surface-3"></div>
                  <!-- The map's name and date as greyed text, so the row is as tall as a real one -->
                  <div class="flex flex-col whitespace-nowrap">
                    <span class="font-bold"><span class="skeleton-text">Infernal Shrines</span></span>
                    <span class="text-xs"><span class="skeleton-text">12/1/26, 10:30 PM</span></span>
                  </div>
                </div>
                <div class="w-[10rem] shrink-0 px-4"><skeleton-box class="w-24 h-4"></skeleton-box></div>
                <div class="w-[8.75rem] shrink-0 px-4"><skeleton-box class="w-20 h-4"></skeleton-box></div>
                <div class="w-[5.5rem] shrink-0 px-4"><skeleton-box class="w-12 h-4"></skeleton-box></div>
                <div class="w-[5.5rem] shrink-0 px-4"><skeleton-box class="w-8 h-4"></skeleton-box></div>
                <div class="w-[8rem] shrink-0 px-4"><skeleton-box class="w-20 h-3"></skeleton-box></div>
                <div v-for="side in 2" :key="side" class="w-[18rem] shrink-0 px-4 py-2 flex items-center gap-1.5">
                  <skeleton-box v-for="hero in 5" :key="hero" class="w-[2.625rem] h-[2.625rem] shrink-0 !rounded-full"></skeleton-box>
                </div>
                <span class="w-20 shrink-0"></span>
              </div>
            </div>
          </div>
        </panel-box>
      </template>
    </div>
  </div>
</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import globalPage from '../utils/globalPage';

// A search in its card's query: these as lists, and any other but the first two as numbers
const LISTS = ['game_type', 'game_map', 'region', 'game_version', 'heroes', 'players', 'player_rank', 'hero_rank', 'role_rank', 'map_rank', 'esports'];
const TEXTS = ['heroes_match', 'players_match', 'start_date', 'end_date'];
  import { formatGameDate, formatDate as formatLocalDate } from '../utils/formatGameDate';
  import Cookies from 'js-cookie';

  export default {
    name: 'MatchSearch',
    // Its cards on the dashboard: the heading and filters (toponly), and the replays found (bodyonly)
    mixins: [globalPage],
    inheritAttrs: false,
    components: {
    },
    props: {
      filters: Object,
      gametypedefault: Array,
      oldestdate: String,
      advancedfiltering: Boolean,
      patreonUser: Boolean,
      playermatchtablestyle: {
        type: [String, Boolean]
      },
      authenticated: Boolean,
      analyticsCutover: String,
      replayDownloadBlocked: Boolean,
      // The dashboard's; the page keeps no search in its address
      urlparameters: { type: Object, default: () => ({}) },
    },
    data(){
      return {
        cancelTokenSource: null,
        isLoading: false,
        infoText: "Search recent replays by game type, map, heroes, players, patch and more.",
        pageSize: 100,
        rows: null,
        nextBeforeReplayID: null,
        // The esports leagues picked (searched instead of the site's replays) and where their last page ended
        esports: [],
        esportsBefore: null,
        pageFull: false,
        searchedBackTo: null,
        errors: [],
        loadError: null,
        searchParams: null,
        // Shares Match History's Compact / Expanded setting
        expanded: this.playermatchtablestyle == 1,
        // One page per search batch; the page after the last loaded one fetches the next
        currentPage: 1,
        partyColors: { purple: '#9b2bed', blue: '#2060ae', red: '#ae2023', yellow: '#c88b00' },
      }
    },
    created(){
    },
    mounted() {
      if (this.toponly) {
        // The filters can't be filled in again, so it opens ready for a new search, as the page does
        if (Object.keys(this.urlparameters).length) {
          this.pageUrl('?');
        }
      } else if (this.bodyonly) {
        this.isLoading = false;
        this.startFilters();
        this.reload();
      }
    },
    computed: {
      searchInfo() {
        return [
          this.$t('Searches replays played since :date (the current and previous season), newest first, :count at a time.', { date: this.formatDay(this.oldestdate), count: this.pageSize }),
          this.$t('Several heroes or players use their OR / AND switch.'),
          this.$t('HP MMR and rank filters (under Advanced Filters) must all hold for the same player: with heroes on OR, one player on any chosen hero; on AND, the player on every chosen hero.'),
          this.$t('Ranks use the current league boundaries for each game type.'),
          this.$t("Picking esports leagues searches only their games, from every season; game type, game version, HP MMR and rank filters don't apply to them."),
        ];
      },
      loadedPages() {
        return Math.ceil((this.rows?.length || 0) / this.pageSize);
      },
      lastPage() {
        return Math.max(1, this.loadedPages + (this.hasMore ? 1 : 0), this.currentPage);
      },
      hasMore() {
        return !!(this.nextBeforeReplayID || this.esportsBefore);
      },
      shownRows() {
        return (this.rows || []).slice((this.currentPage - 1) * this.pageSize, this.currentPage * this.pageSize);
      },
    },
    watch: {
    },
    methods: {
      // The search in its card's query, none before the first one
      startFilters() {
        const given = this.urlparameters;
        if (!Object.keys(given).length) {
          this.searchParams = null;
          return;
        }
        const read = key => {
          const value = given[key];
          if (LISTS.includes(key)) {
            const items = value ? value.split(',') : null;
            if (key === 'players') {
              return items && items.map(item => item.split('-').map(Number)).map(([blizzID, region]) => ({ blizz_id: blizzID, region }));
            }
            return items && (['heroes', 'region'].includes(key) || key.endsWith('_rank') ? items.map(item => (isNaN(item) ? item : Number(item))) : items);
          }
          return value === undefined ? null : (TEXTS.includes(key) ? value : Number(value));
        };
        const keys = [...LISTS.filter(key => key !== 'esports'), ...TEXTS, ...['player', 'hero', 'role', 'map'].flatMap(rank => [`${rank}_mmr_min`, `${rank}_mmr_max`])];
        this.esports = read('esports') || [];
        this.searchParams = Object.fromEntries(keys.map(key => [key, read(key)]));
      },
      reload() {
        if (this.noLoad) {
          return;
        }
        this.clearRows();
        if (this.searchParams) {
          this.getData(null);
        }
      },
      clearRows() {
        this.rows = null;
        this.currentPage = 1;
        this.nextBeforeReplayID = null;
        this.esportsBefore = null;
        this.pageFull = false;
        this.searchedBackTo = null;
      },
      async getData(cursor){
        const more = !!cursor;
        this.isLoading = true;
        this.errors = [];
        this.loadError = null;

        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled');
        }
        const source = this.$axios.CancelToken.source();
        this.cancelTokenSource = source;

        try{
          const response = await this.pageAsk("/api/v1/match/search", {
            ...this.searchParams,
            before_replayID: cursor?.beforeReplayID ?? null,
            esports: this.esports,
            esports_before: cursor?.esportsBefore ?? null,
          },
          {
            cancelToken: this.cancelTokenSource.token,
          });

          if(response.data.status == "failure to validate inputs"){
            this.errors = response.data.errors || ['Those filters are not valid.'];
            return;
          }

          this.rows = more ? [...this.rows, ...response.data.data] : response.data.data;
          this.nextBeforeReplayID = response.data.next_before_replayID;
          this.esportsBefore = response.data.esports_before ?? null;
          this.pageFull = response.data.page_full;
          this.searchedBackTo = response.data.searched_back_to;
        }catch(error){
          if (error.response?.status === 429) {
            this.errors = ['Too many searches. Please wait a minute and try again.'];
          } else {
            this.loadError = this.$loadError(error, () => this.getData(cursor));
          }
        }finally {
          // A request a newer one cancelled leaves the newer one's state alone
          if (toRaw(this.cancelTokenSource) === source) {
            this.cancelTokenSource = null;
            this.isLoading = false;
          }
        }
      },
      cancelAxiosRequest() {
        if (this.cancelTokenSource) {
          this.cancelTokenSource.cancel('Request canceled by user');
        }
      },
      filterData(filteredData){
        this.esports = filteredData.multi.Esports ? Array.from(filteredData.multi.Esports) : [];
        this.searchParams = {
          game_type: filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : this.gametypedefault,
          game_map: filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null,
          region: filteredData.multi.Regions ? Array.from(filteredData.multi.Regions) : null,
          game_version: filteredData.multi["Game Version"] ? Array.from(filteredData.multi["Game Version"]) : null,
          heroes: filteredData.multi.Heroes ? Array.from(filteredData.multi.Heroes) : null,
          heroes_match: filteredData.single["Heroes Match"] || 'any',
          players: filteredData.multi.Players ? filteredData.multi.Players.map(player => ({ blizz_id: player.blizz_id, region: player.region })) : null,
          players_match: filteredData.single["Players Match"] || 'any',
          start_date: filteredData.single["From Date"] || null,
          end_date: filteredData.single["To Date"] || null,
          player_mmr_min: filteredData.single["HP Player MMR Min"] ?? null,
          player_mmr_max: filteredData.single["HP Player MMR Max"] ?? null,
          hero_mmr_min: filteredData.single["HP Hero MMR Min"] ?? null,
          hero_mmr_max: filteredData.single["HP Hero MMR Max"] ?? null,
          role_mmr_min: filteredData.single["HP Role MMR Min"] ?? null,
          role_mmr_max: filteredData.single["HP Role MMR Max"] ?? null,
          map_mmr_min: filteredData.single["HP Map MMR Min"] ?? null,
          map_mmr_max: filteredData.single["HP Map MMR Max"] ?? null,
          player_rank: filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null,
          hero_rank: filteredData.multi["HP Hero Rank"] && filteredData.multi.Heroes ? Array.from(filteredData.multi["HP Hero Rank"]) : null,
          role_rank: filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null,
          map_rank: filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null,
        };

        if (this.toponly) {
          const values = { ...this.searchParams, esports: this.esports, players: this.searchParams.players?.map(player => `${player.blizz_id}-${player.region}`) };
          const picked = Object.entries(values).filter(([, value]) => value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && !value.length));
          this.pageUrl(`?${new URLSearchParams(picked)}`);
          return;
        }
        this.clearRows();
        this.getData(null);
      },
      // Like Match History: a cookie for everyone, and the account setting when logged in
      setStyle(side) {
        this.expanded = side === 'right';
        Cookies.set('playerhistorytable', this.expanded ? '1' : '0', { expires: 365, path: '/' });
        if (this.authenticated) {
          this.$saveSettings({ playerhistorytable: this.expanded });
        }
      },
      // Same rules as the match history's Watch Replay icon; esports games have no replay viewer
      isWatchable(row) {
        return !row.league && !!this.analyticsCutover && row.game_date >= this.analyticsCutover;
      },
      // Winners first; a game without a recorded winner keeps team order
      sides(row) {
        const first = row.winner === 1 ? 1 : 0;
        return [first, 1 - first].map(team => ({ team, won: row.winner === team }));
      },
      // The match history's KDA, for the team's totals
      teamKda(row, team) {
        const totals = row.totals?.[team] ?? {};
        return parseFloat((((totals.kills ?? 0) + (totals.assists ?? 0)) / Math.max(totals.deaths ?? 0, 1)).toFixed(2));
      },
      teamTotal(row, team, key) {
        return (row.totals?.[team]?.[key] ?? 0).toLocaleString('en-US');
      },
      teamPlayers(row, team) {
        return (row.players && row.players[team]) || [];
      },
      // Runs of players in the same party, as the match history groups them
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
      matchUrl(row) {
        return row.league ? row.league.url : '/Match/Single/' + row.replayID;
      },
      mapArt(row) {
        return { backgroundImage: `url('/images/maps/match/match-${row.game_map.sanitized_map_name}.jpg')` };
      },
      async goToPage(page){
        this.currentPage = page;
        if(page * this.pageSize > this.rows.length && this.hasMore){
          await this.loadMore();
        }
      },
      async loadMore(){
        if(!this.isLoading && this.hasMore){
          await this.getData({ beforeReplayID: this.nextBeforeReplayID, esportsBefore: this.esportsBefore });
          // Back to the last page with results if the search ended short
          this.currentPage = Math.min(this.currentPage, Math.max(1, this.loadedPages));
        }
      },
      formatDate(dateString) {
        return formatGameDate(dateString);
      },
      formatDay(dateString) {
        return formatLocalDate(dateString);
      },
      formatLength(seconds) {
        const minutes = Math.floor(seconds / 60);
        const remainder = String(seconds % 60).padStart(2, '0');
        return `${minutes}:${remainder}`;
      },
    }
  }
</script>
