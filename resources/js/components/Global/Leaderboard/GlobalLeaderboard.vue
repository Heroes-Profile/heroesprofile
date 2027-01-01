<template>
  <div>
    <teleport v-if="showPopup && !noLoad" to="body" :disabled="!onBoard">
      <leaderboard-popup @popupclosed="showPopup = false"></leaderboard-popup>
    </teleport>

    <!-- As the other global pages: the heading and the filters beside it -->
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText1" -->
        <page-heading scope="Global" :heading="'Leaderboard'" :subheading="'Top players by season'">
          <template #headingInfo>
            <round-image :popup-hoverable="true" class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
              <!-- SL Rank is read off loading screens, not worked out from uploaded games like the other boards -->
          <p v-if="leaderboardtype == 'SL Rank'" class="font-normal">
            {{ $t("The SL Rank leaderboard shows players' real in-game Storm League ranks, read off loading screens by the uploader's opt-in rank reader. Each player is placed by their latest rank read this season: by league from Master (Grandmasters by ladder position) down to Bronze, then by division. Within a division, players who meet the games requirement come first, by win rate.") }}
            <a href="/Upload/Uploader#rank-reading" class="inline-flex items-center link-more">{{ $t('How rank reading works') }}</a>
          </p>
          <p v-else-if="leaderboardtype == 'Match Prediction'" class="font-normal">
                <template v-for="(part, index) in $t('Match Prediction leaderboard data is based on users making predictions about match outcomes through :link.').split(':link')" :key="index">{{ part }}<template v-if="index === 0"><a href="/Match/Prediction/Game" target="_blank" class="inline-flex items-center link-more">{{ $t('Match Prediction') }}</a></template></template>
              </p>
              <p v-else class="font-normal">
                {{ $t('Only users who upload replays through an approved automatic uploader will be able to rank on the leaderboards.') }}
                <template v-for="(part, index) in $t('The :link works on Windows, macOS and Linux.').split(':link')" :key="index">{{ part }}<template v-if="index === 0"><a href="https://github.com/Heroes-Profile/HeroesProfile.Uploader/releases" target="_blank" rel="noopener noreferrer" class="link-text">{{ $t('Heroes Profile Uploader') }}</a></template></template>
                {{ $t('For any questions, please contact :email.', { email: 'zemill@heroesprofile.com' }) }}
              </p>
            </round-image>
          </template>
        </page-heading>
      </template>
      <filters 
        :onFilter="filterData" 
        :filters="filters" 
        :isLoading="isLoading || toploading"
        :gametypeinput="[gametype]"
        :regioninput="region"
        :gametypedefault="gametypedefault"
        :defaultSeason="leaderboardtype == 'Match Prediction' ? defaultseason : season"
        :defaultpredictionseason="leaderboardtype == 'Match Prediction' ? season : defaultpredictionseason"
        :leaderboardfiltertype="true"
        :leaderboardtypeinput="leaderboardtype"
        :includehero="false"
        :heroinput="hero"
        :roleinput="role"
        :mapinput="map"
        :groupSizeDefaultValue="groupsize"
        :includegroupsize="true"
        :includesinglegametypeleaderboard="true"
        :includeseason="true"
        :includesingleleaguetier="true"
        :includeregion="true"
        :regionadvanced="true"
        :minimumseason="13"
        :slrankminimumseason="slRankFirstSeason"
        :advancedfiltering="advancedfiltering"
        :excludetimeframes="true"
        :includetier="true"
        :tieradvanced="true"
        :tierrankinput="tierrank"
        :leagueinput="league"
        :disabledeselectfilters="true"
      >
      </filters>
    </player-page-top>
      <div v-if="data">
        <div class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
          <!-- One table per group, each under its own heading; the rating sits beside the first heading -->
          <template v-for="(group, groupIndex) in groupedData" :key="group.group">
          <div v-if="showGroupHeadings || (groupIndex == 0 && (showRating || leaderboardtype != 'Match Prediction'))" class="relative flex flex-wrap items-center gap-4">
            <h2 v-if="showGroupHeadings" class="text-2xl font-bold">
              {{ splitByRank && group.name ? $t('HP Player Rank :tier', { tier: $t(group.name) }) : (group.name ?? groupName(group.group)) }}<span v-if="group.minGamesRequired !== null"> - {{ $t('At least :count games played', { count: group.minGamesRequired.toLocaleString('en-US') }) }}</span>
            </h2>
            <!-- What the HP Rating, MMR and Storm League Rank columns mean, first of the buttons on the right, next to the rest -->
            <column-info v-if="groupIndex == 0 && leaderboardtype != 'Match Prediction'" class="md:ml-auto" button-class="h-12">
              <div v-if="leaderboardtype == 'SL Rank'">
                <p class="font-bold">{{ $t('Storm League Rank') }}</p>
                <p>{{ $t("Real in-game Storm League ranks, read off loading screens by the uploader's opt-in rank reader. Each player is listed by the latest rank read for them this season, grouped by league: Grand Masters by ladder position, then Master, then each league by division. Within a division, players with at least :games Storm League games this season (the Player leaderboard's games requirement) come first, by Storm League win rate; players under it follow, by games played. Ties go to the rank read in more games. Shows the top 500 in each league.", { games: data.length ? data[0].min_games : 0 }) }}</p>
                <a href="/Upload/Uploader#rank-reading" class="inline-flex items-center link-more">{{ $t('How rank reading works') }}</a>
              </div>
              <div v-else>
                <p class="font-bold">{{ $t('HP Rating') }}</p>
                <p>{{ $t("Heroes Profile Rating ranks players by combining their MMR, win rate and games played this season. Games played is measured against the most active players on this leaderboard and capped, so playing lots of games alone can't carry someone to the top.") }}
                  <template v-for="(part, index) in $t('The exact formula is under Leaderboard Requirements, and the :link explains why it is used instead of MMR.').split(':link')" :key="index">{{ part }}<template v-if="index === 0"><a href="/FAQ" class="link-text">{{ $t('FAQ') }}</a></template></template>
                </p>
                <p v-if="boardScopeNote">{{ boardScopeNote }}</p>
              </div>
              <div v-if="leaderboardtype != 'SL Rank'">
                <p class="font-bold">{{ $t('HP :leaderboardtype Rank Tier', { leaderboardtype: $t(leaderboardtype) }) }} / {{ $t('HP :leaderboardtype MMR', { leaderboardtype: $t(leaderboardtype) }) }}</p>
                <p v-if="leaderboardtype == 'Player'">{{ $t("Player MMR is each player's overall rating in this game type, from all their games.") }}</p>
                <p v-else-if="leaderboardtype == 'Hero'">{{ $t("Hero MMR is each player's rating on this one hero, compared with everyone else who plays it.") }}</p>
                <p v-else-if="leaderboardtype == 'Role'">{{ $t("Role MMR is each player's rating in this role, from their games on any hero of that role.") }}</p>
                <p v-else-if="leaderboardtype == 'Map'">{{ $t("Map MMR is each player's rating on this one map, from their games on it with any hero.") }}</p>
                <p>{{ $t('The tier is the league that MMR falls into within the :leaderboardtype MMRs.', { leaderboardtype: $t(leaderboardtype) }) }}</p>
              </div>
            </column-info>
            <!-- On the right beside Your HP Rating, its panel opening under it over the table. On phones it follows the group
                 heading and opens in place, pushing Your HP Rating down -->
            <div v-if="groupIndex == 0 && leaderboardtype != 'SL Rank'" ref="requirementsDropdown" :class="['max-md:w-full relative z-40', { 'ml-auto': leaderboardtype == 'Match Prediction', 'md:w-[40rem] md:max-w-[calc(100vw-2rem)]': showLeaderboardRequirements }]">
              <button type="button" :class="['dropdown-head w-full h-12 bg-surface rounded px-4 text-sm font-bold flex items-center justify-between gap-3 transition-colors', showLeaderboardRequirements ? 'is-open' : 'hover:bg-surface-1']" :aria-expanded="showLeaderboardRequirements" @click="showLeaderboardRequirements = !showLeaderboardRequirements">
                {{ $t('Leaderboard Requirements') }}<basil-icon name="arrow" :class="['text-xs transition-transform', showLeaderboardRequirements ? '-rotate-90' : 'rotate-90']"></basil-icon>
              </button>
              <!-- Gone the moment it closes: Vue otherwise keeps it two frames, squeezed to the narrowed button -->
              <transition name="drop" @leave="(el, done) => done()">
              <div v-if="showLeaderboardRequirements"class="dropdown-body md:absolute z-40 md:right-0 md:top-full w-full md:max-h-[75vh] md:overflow-y-auto flex flex-col gap-4 text-sm">
                <h3 class="font-bold text-base">{{ leaderboardtype == 'Match Prediction' ? $t('To be eligible for Match Prediction leaderboards, the following conditions must be met:') : $t('To be eligible for leaderboards, the following conditions must be met:') }}</h3>
                <ol v-if="leaderboardtype != 'Match Prediction'" class="list-disc ml-5 space-y-1">
                  <li>{{ $t('Account level must be greater than or equal to 250.') }}</li>
                  <li>{{ $t('Must have played at least :weekssincestartscalar times the number of weeks since the season started. (Currently that is :weekssincestartscalar2 games).', { weekssincestartscalar: weeksSinceStartScalar, weekssincestartscalar2: weekssincestart * weeksSinceStartScalar }) }}</li>
                  <li>{{ $t('Must have a win rate greater than or equal to 50%.') }}</li>
                  <li v-if="boardScopeNote">{{ boardScopeNote }}</li>
                </ol>
                <ol v-else class="list-disc ml-5">
                  <!--<li> {{ $t('Must have predicted at least :matchpredictionweekssincestartscalar times the number of weeks since the season started. (Currently that is :matchpredictionweekssincestartscalar2 games)', { matchpredictionweekssincestartscalar: matchPredictionWeeksSinceStartScalar, matchpredictionweekssincestartscalar2: weekssincestart * matchPredictionWeeksSinceStartScalar }) }}</li>-->
                  <li>{{ $t('Must have predicted 20 games in the game type and season') }}</li>
                </ol>
                <div v-if="splitByRank" class="flex flex-col gap-2">
                  <h4 class="font-bold">{{ $t('Player Rank groups') }}</h4>
                  <p>{{ $t("Everyone who qualifies for this leaderboard is grouped by their HP Player Rank when the leaderboard was last calculated: Master first, then Diamond, down to Bronze. Within each rank, players are ranked by Heroes Profile Rating. Each rank shows its top 500.") }}</p>
                  <p>{{ $t('Group by All Ranks shows the leaderboard groups instead.') }}</p>
                </div>
                <div v-else class="flex flex-col gap-2">
                  <h4 class="font-bold">{{ $t('Leaderboard groups') }}</h4>
                  <p>{{ leaderboardtype == 'Match Prediction' ? $t('If fewer than 50 players meet the predictions requirement, it is lowered by one game per week at a time until at least 50 players qualify, down to a minimum of 5 games. Each step down is a new group: Group A met the full requirement, Group B met the next step down, and so on. Each group shows the games it required.') : $t('If fewer than 50 players meet the games played requirement, it is lowered by one game per week at a time until at least 50 players qualify, down to a minimum of 5 games. Each step down is a new group: Group A met the full requirement, Group B met the next step down, and so on. Each group shows the games it required.') }}</p>
                  <p>{{ leaderboardtype == 'Match Prediction' ? $t('Everyone in Group A ranks above everyone in Group B, even with a lower prediction rate, so players who met the full requirement are never passed by players who have played fewer games. Within a group, players are ranked by prediction rate.') : $t('Everyone in Group A ranks above everyone in Group B, even with a lower Heroes Profile Rating, so players who met the full requirement are never passed by players who have played fewer games. Within a group, players are ranked by Heroes Profile Rating.') }}</p>
                </div>
                <template v-if="leaderboardtype != 'Match Prediction'">
                  <h4 class="font-bold">{{ $t('Heroes Profile Rating formula') }}</h4>
                  <!-- Black on white; inverted and screened so only the white text shows on the panel. The page language's own
                       version (leaderboard_rating_calculation.ko.png), or the English one if that language has none yet. -->
                  <img class="w-full invert mix-blend-screen" :src="formulaImage" :alt="$t('Heroes Profile Rating formula')" @error="formulaImageFailed = true"/>
                </template>
              </div>
              </transition>
            </div>
            <!-- Your HP Rating: a small card with the rating, games and how far from Group A; before that, the button.
                 Starts collapsed to its title; Show opens the rest over the table, like Leaderboard Requirements, so the
                 page doesn't move -->
            <div v-if="groupIndex == 0 && showRating" ref="ratingDropdown" class="relative w-full sm:w-[22rem]">
              <!-- The same height as the Leaderboard Requirements button beside it -->
              <div :class="['bg-surface px-5 h-12 flex items-center', ratingCardOpen ? 'rounded-t shadow-lg' : 'rounded']">
              <div class="flex flex-1 items-center justify-between gap-3">
                <span class="font-bold">{{ $t('Your HP Rating') }}</span>
                <span class="flex items-center gap-4">
                  <button v-if="ratingCardOpen && user && playerRating !== null" type="button" class="inline-flex items-center gap-1.5 text-sm font-medium text-lteal hover:text-white" @click="calculateHPRating(user)">{{ $t('Recalculate') }}<basil-icon name="arrow-small" class="text-xs"></basil-icon></button>
                  <button type="button" class="flex items-center gap-1.5 text-sm font-medium text-subtext hover:text-white transition-colors" :aria-expanded="ratingCardOpen" @click="ratingCardOpen = !ratingCardOpen">
                    {{ ratingCardOpen ? $t('Hide') : $t('Show') }}
                    <basil-icon name="arrow-small" :class="['text-xs transition-transform', ratingCardOpen ? '-rotate-90' : 'rotate-90']"></basil-icon>
                  </button>
                </span>
              </div>
              </div>
              <transition name="drop">
              <div v-if="ratingCardOpen" class="absolute z-40 left-0 right-0 top-full bg-surface rounded-b px-5 pb-4 pt-1 flex flex-col gap-3 shadow-lg">
              <template v-if="playerRating">
                <div class="flex items-baseline gap-3">
                  <span class="text-3xl font-bold tabular-nums">{{ playerRating }}</span>
                  <span class="text-sm text-subtext">{{ $t(':count games', { count: Number(playerRatingGamesPlayed).toLocaleString('en-US') }) }}</span>
                </div>
                <template v-if="playerRatingGamesPlayed < groupARequirement">
                  <div class="flex items-center gap-3">
                    <stat-bar class="flex-1" :value="Math.min(100, playerRatingGamesPlayed / groupARequirement * 100)" :hide-value="true" color="teal"></stat-bar>
                    <span class="text-xs text-subtext tabular-nums whitespace-nowrap">{{ playerRatingGamesPlayed }} / {{ groupARequirement }}</span>
                  </div>
                  <span class="text-xs text-subtext">{{ $t(':count more games to reach Group A', { count: groupARequirement - playerRatingGamesPlayed }) }}</span>
                </template>
                <span v-else class="text-sm font-semibold text-win">{{ $t('In Group A') }}</span>
              </template>
              <p v-else-if="playerRating === 0" class="text-sm text-subtext">{{ $t('No data for the selected filters') }}</p>
              <template v-else>
                <p class="text-sm text-subtext">{{ $t("See where you'd place on this leaderboard.") }}</p>
                <custom-button v-if="user" class="h-10 font-semibold" color="teal" @click="calculateHPRating(user)" text="Calculate" alt="Calculate My HP Rating" :ignoreclick="true" :loading="ratingLoading"></custom-button>
                <login-required-hover v-else message="You need to be logged in with Battle.net to calculate your rating."><span class="btn bg-teal font-semibold opacity-60 cursor-pointer w-full"><span class="btn-label">{{ $t('Calculate') }}</span></span></login-required-hover>
              </template>
              </div>
              </transition>
            </div>
            <!-- Hero, Role and Map boards: grouped by Player Rank (Master first) or by games played (Group A, B...), saved like the talent layouts -->
            <span v-if="groupIndex == 0 && splittable" class="flex items-center gap-2 text-sm">{{ $t('Group by') }}<tab-button :small="true" :dark="true" :tabs="groupByTabs" :overridedefaultside="groupBy" :ignoreclick="true" @tab-click="groupBySelected"></tab-button></span>
          </div>

          <panel-box>
          <!-- overflow-clip, not overflow-hidden: it clips the scaled-down table the same way but, unlike hidden, lets the
               headers below stick to the top of the screen -->
          <div class="overflow-clip">
            <!-- Shrinks to fit the screen, wrapping cell text first -->
            <div ref="responsivetable" class="grid min-w-full" style="width: fit-content">
            <table class="w-full rounded-table relative">
              <thead class="w-full">
                <tr class="">
                  <!-- Wide enough for the "#" box beside the rank, so sorting by another column doesn't widen it; the 1.5px is the cells' right border -->
                  <th @click="sortTable('rank')" tabindex="0" @keydown.enter.prevent="sortTable('rank')" @keydown.space.prevent="sortTable('rank')" class="w-[calc(7.25rem+1.5px)] py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'rank' }">
                    <!-- Sorted by another column: "#" over each row's position in the sort, "Rank" over the leaderboard rank,
                         on the same grid as the cells so both line up -->
                    <span v-if="rankchange" class="inline-grid grid-cols-[2.75rem_2.5rem] gap-2 items-center"><span class="text-center">#</span><span class="text-left whitespace-nowrap">{{ $t('Rank') }}<sort-indicator :column="'rank'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span></span>
                    <template v-else>{{ $t('Rank') }}<sort-indicator :column="'rank'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></template>
                  </th>
                  <th :class="['py-2 px-3 text-center text-sm leading-4',{ 'bg-teal text-white': sortKey === 'battletag'}]">
                    <!-- "Player" is centred on its own with the glass just before it -->
                    <div class="relative grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                      <span class="justify-self-end flex">
                        <search-input v-model="searchTerm" :placeholder="$t('Search player')" :collapsible="true" class="w-40"></search-input>
                      </span>
                      <span class="cursor-pointer" @click="sortTable('battletag')" tabindex="0" @keydown.enter.prevent="sortTable('battletag')" @keydown.space.prevent="sortTable('battletag')">{{ $t('Player') }}<sort-indicator :column="'battletag'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                      <span></span>
                    </div>
                  </th>            
                  <th @click="sortTable('region_id')" tabindex="0" @keydown.enter.prevent="sortTable('region_id')" @keydown.space.prevent="sortTable('region_id')" :class="['py-2 px-3  text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'region_id'}]">
                    {{ $t('Region') }}<sort-indicator :column="'region_id'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>
                  <th v-if="leaderboardtype == 'SL Rank'" class="py-2 px-3  text-center text-sm leading-4">
                    {{ $t('Storm League Rank') }}
                  </th>
                  <th v-if="leaderboardtype != 'Match Prediction'" @click="sortTable('win_rate')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate')" @keydown.space.prevent="sortTable('win_rate')" :class="['py-2 px-3  text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'win_rate'}]">
                    {{ $t('Win Rate') }}<sort-indicator :column="'win_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>
                  <th v-if="leaderboardtype == 'Match Prediction'" @click="sortTable('win_rate')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate')" @keydown.space.prevent="sortTable('win_rate')" :class="['py-2 px-3  text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'win_rate'}]">
                    {{ $t('Prediction Rate') }}<sort-indicator :column="'win_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>
                  <th v-if="leaderboardtype != 'Match Prediction' && leaderboardtype != 'SL Rank'" @click="sortTable('rating')" tabindex="0" @keydown.enter.prevent="sortTable('rating')" @keydown.space.prevent="sortTable('rating')" :class="['py-2 px-3  text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'rating'}]">
                    {{ $t('HP Rating') }}<sort-indicator :column="'rating'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>      
                  <!-- Tier and MMR headers, as on the profile's MMR card; both sort by MMR. Sized to their content, so spare width goes to other columns -->
                  <template v-if="leaderboardtype != 'Match Prediction' && leaderboardtype != 'SL Rank'">
                    <th @click="sortTable('mmr')" tabindex="0" @keydown.enter.prevent="sortTable('mmr')" @keydown.space.prevent="sortTable('mmr')" :class="['w-[14.75rem] py-2 pl-6 pr-3 text-left text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'mmr'}]">
                      {{ $t('HP :leaderboardtype Rank Tier', { leaderboardtype: $t(leaderboardtype) }) }}
                    </th>
                    <th @click="sortTable('mmr')" tabindex="0" @keydown.enter.prevent="sortTable('mmr')" @keydown.space.prevent="sortTable('mmr')" :class="['w-0 whitespace-nowrap py-2 pl-3 pr-6 text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'mmr'}]">
                      {{ $t('HP :leaderboardtype MMR', { leaderboardtype: $t(leaderboardtype) }) }}<sort-indicator :column="'mmr'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                    </th>
                  </template>
                  <th @click="sortTable('games_played')" tabindex="0" @keydown.enter.prevent="sortTable('games_played')" @keydown.space.prevent="sortTable('games_played')" :class="['py-2 px-3  text-center text-sm leading-4 cursor-pointer',{ 'bg-teal text-white': sortKey === 'games_played'}]">
                    {{ $t('Games') }}<sort-indicator :column="'games_played'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                  </th>     


                  <th v-if="leaderboardtype == 'Player' || leaderboardtype == 'Role' || leaderboardtype == 'Map'" class="py-2 px-3  text-left text-sm leading-4">
                    {{ $t('Most Played Hero') }}
                  </th>    

                  <template v-else-if="leaderboardtype == 'Hero'">
                    <th class="py-2 px-3  text-center text-sm leading-4">
                      {{ $t('Most Played Build') }}
                    </th>  
                    <th class="py-2 px-3  text-center text-sm leading-4">
                      {{ $t('Copy Build to Game') }}
                    </th>  
                    <th @click="sortTable('hero_build_games_played')" tabindex="0" @keydown.enter.prevent="sortTable('hero_build_games_played')" @keydown.space.prevent="sortTable('hero_build_games_played')" class="cursor-pointer py-2 px-3  text-center text-sm leading-4" :class="{ 'bg-teal text-white': sortKey === 'hero_build_games_played' }">
                      {{ $t('Played') }}<sort-indicator :column="'hero_build_games_played'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                    </th>    
                  </template>
                </tr>
              </thead>
              <tbody class="text-center">
                <tr v-if="group.noMatch">
                  <td colspan="10" class="py-6 text-subtext">{{ $t('No players match ":playersearch".', { playersearch: searchTerm }) }}</td>
                </tr>
                <template v-for="(row, index) in group.rows">
                  <tr v-if="!patreonUser && group.offset + index != 0 && (group.offset + index) % 50 === 0">
                    <td colspan="10">
                      <dynamic-banner-ad :patreon-user="patreonUser" :index="group.offset + index + 3" :mobile-override="true"></dynamic-banner-ad>
                    </td>
                  </tr>
                  <tr>
                    <td><div v-if="rankchange" class="inline-grid grid-cols-[2.75rem_2.5rem] gap-2 items-center"><div class="bg-blue text-white py-1 rounded-lg text-center tabular-nums"><span v-if="sortDir == 'desc'">{{  index+1 }}</span><span v-if="sortDir == 'asc'">{{  group.rows.length - index }}</span></div><span class="text-left tabular-nums">{{ row.rank }}</span></div><span v-else class="p-1">{{ row.rank }}</span></td>
                    <td>
                      <player-name :flair-outside="true" :battletag="row.split_battletag" :blizz-id="row.blizz_id" :region="row.region_id" :redirect="true" :hp-owner="!!row.hp_owner" :patreon="!!row.patreon"></player-name>
                    </td>
                    <td>{{ row.region }}</td>
                    <td v-if="leaderboardtype == 'SL Rank'">
                      <!-- A Grandmaster rank last read over 7 days ago is flagged, as the ladder position may have changed since -->
                      <!-- Small and yellow at the top right of the number, like a superscript; its room kept on every row
                           (invisible), so the badges line up whether it shows or not -->
                      <real-rank-badge class="inline-flex" :rank="row" :width="36" label="right">
                        <template #after-label>
                          <sup class="ml-0.5 align-super">
                            <icon-with-hover v-if="rankIsOld(row)" popupsize="fit">
                              <template #trigger><i class="fa-solid fa-triangle-exclamation text-2xs text-yellow cursor-default" :aria-label="$t('Rank may be out of date')"></i></template>
                              <p>{{ $t('Last seen :ago. This rank may have changed since.', { ago: timeAgo(row.last_seen) }) }}</p>
                            </icon-with-hover>
                            <i v-else class="fa-solid fa-triangle-exclamation text-2xs invisible" aria-hidden="true"></i>
                          </sup>
                        </template>
                      </real-rank-badge>
                    </td>
                    <td>{{ row.win_rate === null ? '-' : row.win_rate.toFixed(2) + '%' }}</td>
                    <td v-if="leaderboardtype != 'Match Prediction' && leaderboardtype != 'SL Rank'">{{ row.rating.toFixed(2) }}</td>
                    <!-- Tier and MMR: two cells under one header, with no line between them -->
                    <template v-if="leaderboardtype != 'Match Prediction' && leaderboardtype != 'SL Rank'">
                      <td class="!border-r-0 pl-6"><rank-tier-pill align="left" :tier="row.tier"></rank-tier-pill></td>
                      <td class="pr-6 font-semibold tabular-nums">{{ row.mmr.toLocaleString('en-US') }}</td>
                    </template>
                    <td>{{ row.games_played.toLocaleString('en-US') }}</td>

                    <td class="py-2 px-3" v-if="(leaderboardtype === 'Player' || leaderboardtype === 'Role' || leaderboardtype === 'Map')">
                      <!-- Holds a portrait's height when there's no hero, so every row is the same height -->
                      <div class="flex items-center min-h-10">
                        <template v-if="row.most_played_hero">
                        <hero-image-wrapper :hero="row.most_played_hero">
                          <image-hover-box :title="$heroName(row.most_played_hero)" :paragraph-one="$t('Games') + ': ' + row.hero_build_games_played"></image-hover-box>
                        </hero-image-wrapper><a :href="`/Player/${row.split_battletag}/${row.blizz_id}/${row.region_id}/Hero/${encodeURIComponent(row.most_played_hero.name)}`" class="hidden md:inline-flex items-center ml-2 link-row">{{ $heroName(row.most_played_hero) }}</a>
                        </template>
                      </div>
                    </td>


                    <template v-else-if="leaderboardtype == 'Hero'">
                      <td class="py-2 px-3 ">
                        <build-code v-if="row.level_one" :build="row" :hero="row.hero" show="talents" :popup-hoverable="false"></build-code>
                      </td>
                      <td class="py-2 px-3">
                        <build-code v-if="row.level_one" :build="row" :hero="row.hero" show="code"></build-code>
                     
                      </td>
                      <td>
                        <div v-if="row.level_one">
                          {{ row.hero_build_games_played.toLocaleString('en-US') }}
                        </div>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
            </div>
          </div>
          </panel-box>
          </template>
        </div>
    </div>
    <!-- The load failed: the error page's card in place of the data -->
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <!-- The page's layout with grey blocks while it loads, like the profile -->
    <div v-else-if="isLoading" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- The first group's heading, with the rating button where it loads, so nothing moves when the data arrives -->
      <div class="relative flex flex-wrap items-center gap-4">
        <h2 class="text-2xl font-bold skeleton-text">{{ leaderboardtype == 'SL Rank' ? 'Grand Master' : splitByRank ? 'HP Player Rank Master - At least 35 games played' : 'Group A - At least 35 games played' }}</h2>
        <column-info v-if="leaderboardtype != 'Match Prediction'" :skeleton="true" class="max-md:w-full md:ml-auto" button-class="h-12"></column-info>
        <!-- The requirements button's place -->
        <span v-if="leaderboardtype != 'SL Rank'" :class="{ 'ml-auto': leaderboardtype == 'Match Prediction' }" class="max-md:w-full h-12 rounded px-4 text-sm font-bold flex items-center justify-between gap-3 skeleton-text">{{ $t('Leaderboard Requirements') }}<basil-icon name="arrow" class="text-xs rotate-90"></basil-icon></span>
        <skeleton-box v-if="showRating" class="h-12 w-full sm:w-[22rem] rounded"></skeleton-box>
        <!-- The grouping switch stays put while the other grouping loads -->
        <span v-if="splittable" class="flex items-center gap-2 text-sm">{{ $t('Group by') }}<tab-button :small="true" :dark="true" :tabs="groupByTabs" :overridedefaultside="groupBy" :ignoreclick="true" @tab-click="groupBySelected"></tab-button></span>
      </div>
      <!-- Shaped like the table for this leaderboard type; the message sits on a tab of its panel, as on the profile -->
      <div class="relative">
        <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading leaderboard...') }}</loading-component>
        <table-skeleton class="md:!rounded-tl-none" :rows="12" :columns="skeletonColumns"></table-skeleton>
      </div>
    </div>
  </div>
</template>

<script>
import { layoutWidth } from '../../../utils/layoutWidth';
import { scaleTableToFit } from '../../../utils/scaleTable';
import { siteLocale } from '../../../utils/translate';
import { timeAgo } from '../../../utils/formatGameDate';
import Cookies from 'js-cookie';
import globalPage from '../../../utils/globalPage';

// The uploader's rank reader came out during season 34, so older seasons have no SL Rank board
const SL_RANK_FIRST_SEASON = 34;

export default {
  name: 'GlobalLeaderboard',
  mixins: [globalPage],
  components: {
  },
  props: {
    user: Object,
    filters: {
      type: Object,
      required: true
    },
    gametypedefault: Array,
    defaultseason: String,
    defaultpredictionseason: String,
    advancedfiltering: Boolean,
    weekssincestart: Number,
    matchpredictionweekssincestart: Number,
    urlparameters: Object,
    // The saved grouping for Hero, Role and Map boards (account setting or cookie): rank or games
    leaderboardgroupby: { type: String, default: null },
  },
  data(){
    return {
      loadError: null,
      windowWidth: layoutWidth(),
      isLoading: false,
      infoText1: "Leaderboards are a reflection of user uploaded data. Due to replay file corruption or other issues, the data is not always reflective of real player stats. Please keep that in mind when reviewing leaderboards.",
      columns: [
        { text: 'Rank', value: 'rank', sortable: true },
        { text: 'Battletag', value: 'battletag', sortable: true },
        { text: 'Region', value: 'region', sortable: true },
        { text: 'Win Rate', value: 'win_rate', sortable: true },
        { text: 'Heroes Profile Rating', value: 'rating', sortable: true },
        { text: 'Player MMR', value: 'conservative_rating', sortable: true }, 
        { text: 'Tier', value: 'tier', sortable: true }, 
        { text: 'Games', value: 'games_played', sortable: true }, 
        { text: 'Most Played Hero', value: 'most_played_hero', sortable: false }, 
      ],
      leaderboardtype: "Player",
      groupsize: "Solo",
      gametype: null,
      season: null,
      matchpredictionseason: null,
      region: null,
      data: null,
      hero: 1,
      role: "Bruiser",
      // By name, like the Map dropdown's codes
      map: null,
      sortKey: '',
      sortDir: 'desc',
      showLeaderboardRequirements: false,
      // The page language has no formula image of its own: use the English one
      formulaImageFailed: false,
      searchTerm: '',
      playerRating: null,
      ratingLoading: false,
      // The HP Rating card starts collapsed
      ratingCardOpen: false,
      playerRatingGamesPlayed: null,
      tierrank: null,
      league: null,
      rankchange: false,
      isfiltered: false,
      showPopup: true,
      groupBy: this.leaderboardgroupby || Cookies.get('leaderboardgroupby') || 'rank',
      groupByTabs: [{ key: 'rank', text: 'Player Rank' }, { key: 'games', text: 'All Ranks' }],
    }
  },
  created(){   
    this.startFilters();

    if (typeof localStorage !== 'undefined' && localStorage !== null) {
        if (localStorage.getItem('leaderboardpopup')) {
          this.showPopup = false;
        }
      } else {
        this.showPopup = false;
      }

    this.getData();
  },
  mounted() {
    document.addEventListener('click', this.handleClickOutside);
  },
  beforeUnmount() {
    document.removeEventListener('click', this.handleClickOutside);
  },
  computed: {
    slRankFirstSeason() {
      return SL_RANK_FIRST_SEASON;
    },
    // leaderboard_rating_calculation.png in English; leaderboard_rating_calculation.ko.png and so on in other languages.
    // Hero, Role and Map boards have their own (leaderboard_rating_calculation_hero.png...)
    formulaImage() {
      const type = ['Hero', 'Role', 'Map'].includes(this.leaderboardtype) ? '_' + this.leaderboardtype.toLowerCase() : '';
      const base = '/images/miscellaneous/leaderboard_rating_calculation' + type;
      const lang = siteLocale();
      return lang && !this.formulaImageFailed ? `${base}.${lang}.png` : `${base}.png`;
    },
    // Hero, Role and Map boards count only that hero's, role's or map's games
    boardScopeNote() {
      switch (this.leaderboardtype) {
        case 'Hero':
          return this.$t('On Hero leaderboards, MMR, win rate and games played count only games on that hero.');
        case 'Role':
          return this.$t('On Role leaderboards, MMR, win rate and games played count only games on heroes of that role.');
        case 'Map':
          return this.$t('On Map leaderboards, MMR, win rate and games played count only games on that map.');
        default:
          return null;
      }
    },
    skeletonColumns() {
      const lead = ['stat', 'stat', 'stat'];
      switch (this.leaderboardtype) {
        case 'Hero':
          return [...lead, 'stat', 'stat', 'stat', 'pill', 'stat', 'talentrow', 'code', 'stat'];
        case 'Match Prediction':
          return [...lead, 'stat', 'stat'];
        case 'SL Rank':
          return [...lead, 'badge', 'stat', 'stat'];
        default:
          return [...lead, 'stat', 'stat', 'stat', 'pill', 'stat', 'hero'];
      }
    },
    sortedData() {
      if (!this.sortKey) return this.data;
      return this.data.slice().sort((a, b) => {
        const valA = a[this.sortKey];
        const valB = b[this.sortKey];
        // Ties keep leaderboard order (reversed when ascending)
        const order = valA === valB ? b.rank - a.rank : (valA > valB ? 1 : -1);
        return this.sortDir === 'asc' ? order : -order;
      });
    },
    weeksSinceStartScalar(){
      if(this.leaderboardtype != "Player"){
        return 2;
      }
      return 5;
    },
    matchPredictionWeeksSinceStartScalar(){
      return 10;
    },
    filteredData() {
      const searchTerm = this.searchTerm.toLowerCase();
      return this.sortedData.filter(row => row.battletag.toLowerCase().includes(searchTerm));
    },
    // Splits rows into leaderboard groups (0 = Group A), keeping the current sort and search within each group.
    // Match Prediction and boards calculated before groups existed come back as a single Group A.
    groupedData() {
      if (!this.data) return [];
      // Every group keeps its table while searching, so the search box being typed in never disappears
      const groups = new Map();
      this.sortedData.forEach(row => {
        const key = row.leaderboard_group ?? 0;
        if (!groups.has(key)) {
          groups.set(key, { group: key, name: row.group_name ?? null, minGamesRequired: row.min_games_required ?? null, rows: [] });
        }
      });
      this.filteredData.forEach(row => groups.get(row.leaderboard_group ?? 0).rows.push(row));

      const sorted = [...groups.values()].sort((a, b) => a.group - b.group);
      let offset = 0;
      sorted.forEach(group => {
        group.offset = offset;
        group.noMatch = !!this.searchTerm && !group.rows.length;
        offset += group.rows.length;
      });
      return sorted;
    },
    // Games needed for Group A: the same weekly requirement the leaderboard's groups use
    groupARequirement() {
      return this.weekssincestart * this.weeksSinceStartScalar;
    },
    // Hero, Role and Map boards can be grouped by Player Rank
    splittable() {
      return ['Hero', 'Role', 'Map'].includes(this.leaderboardtype);
    },
    splitByRank() {
      return this.splittable && this.groupBy == 'rank';
    },
    showRating() {
      return this.season == this.defaultseason && this.leaderboardtype != 'SL Rank';
    },
    showGroupHeadings() {
      return this.groupedData.length > 1 || this.groupedData.some(group => group.minGamesRequired !== null);
    },
    patreonUser(){
      if(this.onBoard || (this.user && this.user.patreon == 1)){
        return true;
      }
      return false;
    },
    queryString(){      
      let queryString = `?type=${this.leaderboardtype}`;
      if(this.leaderboardtype != 'SL Rank' && this.leaderboardtype != 'Match Prediction'){
        queryString += `&group_size=${this.groupsize}`;
      }

      if(this.hero){
        queryString += `&hero=${this.hero}`;
      }
      if(this.role){
        queryString += `&role=${this.role}`;
      }
      if(this.map){
        queryString += `&map=${encodeURIComponent(this.map)}`;
      }


      queryString += `&game_type=${this.gametype}`;
      if(this.season){
        queryString += `&season=${this.season}`;
      }

      if(this.region){
        queryString += `&region=${this.region}`;
      }

      if(this.league && this.leaderboardtype == 'SL Rank'){
        queryString += `&league=${this.league}`;
      }

    
      // The board keeps either, as its card and top were given the saved one
      if(this.splittable && (this.groupBy == 'games' || this.onBoard)){
        queryString += `&group_by=${this.groupBy}`;
      }

      if(this.tierrank){
        queryString += `&tier_rank=${this.convertRankIDtoName(this.tierrank)}`;
      }

      return queryString;
    },
  },
  watch: {
    // A group's table can be new after a filter change
    groupedData() {
      this.$nextTick(this.fitTables);
    },
  },
  methods: {
    startFilters() {
      this.gametype = this.gametypedefault[0];
      this.season = this.defaultseason;
      // A number, like the season dropdown's codes and ?season=
      this.matchpredictionseason = this.defaultpredictionseason ? Number(this.defaultpredictionseason) : null;

      if(this.region != null || this.tierrank != null){
        this.rankchange = true;
        this.isfiltered = true;
      }

      if(this.urlparameters){
        this.setURLParameters();
      }
      this.keepSlRankSeason();

      // Same first map the Map dropdown opens on
      if(this.leaderboardtype == 'Map' && !this.map){
        this.map = this.filters.game_maps[0]?.code ?? null;
      }
    },
    // Older seasons have no SL Rank board: open the current one
    keepSlRankSeason() {
      if(this.leaderboardtype == 'SL Rank' && this.season < SL_RANK_FIRST_SEASON){
        this.season = this.defaultseason;
      }
    },
    reload() {
      this.sortKey = '';
      this.sortDir = 'desc';
      // As on page load: a region or HP Rank filter leaves gaps in the ranks, so rows also show their position
      this.isfiltered = this.region != null || this.tierrank != null;
      this.rankchange = this.isfiltered;
      this.playerRating = null;
      this.playerRatingGamesPlayed = null;
      this.data = null;
      this.getData();
    },
    // Leaderboard Requirements and Your HP Rating close on a click anywhere else
    handleClickOutside(event) {
      const outside = ref => ![].concat(this.$refs[ref] || []).some(el => el.contains(event.target));
      if (this.showLeaderboardRequirements && outside('requirementsDropdown')) {
        this.showLeaderboardRequirements = false;
      }
      if (this.ratingCardOpen && outside('ratingDropdown')) {
        this.ratingCardOpen = false;
      }
    },
    fitTables() {
      [].concat(this.$refs.responsivetable || []).forEach(table => scaleTableToFit(table, table.parentElement));
    },
    async getData(){
      if (this.noLoad) {
        return;
      }
      this.loadError = null;
      this.isLoading = true;
      try{
        const response = await this.pageAsk("/api/v2/global/leaderboard", {

          season: this.season, 
          game_type: this.gametype,
          type: this.leaderboardtype.toLowerCase(),
          groupsize: this.groupsize,
          hero: this.hero,
          role: this.role,
          map: this.map,
          region: this.region,
          tierrank: this.tierrank,
          group_by: this.groupBy,
          league: this.leaderboardtype == 'SL Rank' ? this.league : null,
        }, 
        {
        });

        if(response.data.status == "failure to validate inputs"){
          throw new Error("Failure to validate inputs");
        }
        
        this.data = response.data;
        
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());
      }finally {
        this.isLoading = false;
        this.$nextTick(this.fitTables);
      }
    },
    filterData(filteredData){
      const previoustype = this.leaderboardtype;
      this.leaderboardtype = filteredData.single["Leaderboard Type"] ? filteredData.single["Leaderboard Type"] : this.leaderboardtype;


      this.groupsize = filteredData.single["Group Size"] ? filteredData.single["Group Size"] : this.groupsize;
      this.hero = filteredData.single.Heroes ? filteredData.single.Heroes : null;
      this.role = filteredData.single["Role"] ? filteredData.single["Role"] : null;
      this.map = this.leaderboardtype == "Map" && filteredData.single["Map"] ? filteredData.single["Map"] : null;
      
      this.gametype = filteredData.single["Game Type"] ? filteredData.single["Game Type"] : this.gametype;

      if(this.leaderboardtype == "Match Prediction"){
        this.season = filteredData.single["Match Prediction Season"] ? filteredData.single["Match Prediction Season"] : this.matchpredictionseason;
      }else{
        // Coming from Match Prediction, this.season is a prediction season id, not a game season
        const fallbackseason = previoustype == "Match Prediction" ? this.defaultseason : this.season;
        this.season = filteredData.single["Season"] ? filteredData.single["Season"] : fallbackseason;
      }
      this.keepSlRankSeason();

      this.region = filteredData.multi.Regions?.length ? [...Array.from(filteredData.multi.Regions)] : null;
      this.tierrank = filteredData.single["HP Rank"] ? filteredData.single["HP Rank"]  : null;
      this.league = filteredData.single["League"] ? filteredData.single["League"] : null;

      const currentUrl = window.location.href;
      let currentPath = window.location.pathname;
      this.pageUrl(`${currentPath}${this.queryString}`);

      
      this.reload();
    },
    timeAgo,
    groupBySelected(key) {
      if (key === this.groupBy) return;
      this.groupBy = key;
      Cookies.set('leaderboardgroupby', key, { expires: 365, path: '/' });
      this.$saveSettings({ leaderboardgroupby: key });
      if (this.onBoard) {
        this.pageUrl(this.queryString);
      } else {
        history.replaceState(null, null, `${window.location.pathname}${this.queryString}`);
      }
      this.sortKey = '';
      this.sortDir = 'desc';
      this.rankchange = false;
      this.data = null;
      this.getData();
    },
    // The SL Rank board's Grandmasters only, whose ladder positions move: last read more than 7 days ago
    // (last_seen is the game's UTC end time)
    rankIsOld(row) {
      if (!row.grandmaster || !row.last_seen) return false;
      return Date.now() - new Date(row.last_seen.replace(' ', 'T') + 'Z').getTime() > 7 * 24 * 60 * 60 * 1000;
    },
    // A click sorts by the column, a second reverses it, and a third goes back to the leaderboard's own order
    sortTable(key) {
      if (key === this.sortKey && this.sortDir === 'asc') {
        this.sortKey = '';
        this.sortDir = 'desc';
        this.rankchange = false;
        return;
      }
      if (key === this.sortKey) {
        this.sortDir = 'asc';
      } else {
        this.sortDir = 'desc';
      }

      this.rankchange = true;
      if((key == 'rank' || key == 'rating') && !this.isfiltered){
        this.rankchange = false;
      }
      this.sortKey = key;
    },
    groupName(group){
      return this.$t('Group :letter', { letter: String.fromCharCode(65 + group) });
    },
    async calculateHPRating(user){
      if(user){
        this.playerRating = null;
        this.ratingLoading = true;
        
        try{
          const response = await this.$axios.post("/api/v1/global/leaderboard/calculate/rating", {
            season: this.season, 
            game_type: this.gametype,
            type: this.leaderboardtype.toLowerCase(),
            groupsize: this.groupsize,
            hero: this.hero,
            role: this.role,
            map: this.map,
          }, 
          {
          });

          this.playerRating = response.data.rating;
          this.playerRatingGamesPlayed = response.data.games_played;
        }catch(error){
          // A failed load leaves it empty
        }finally {
          this.ratingLoading = false;
        }
      }

    },
    convertRankIDtoName(rankID) {
      const tier = this.filters.rank_tiers.find(tier => tier.code === rankID);
      return tier ? tier.name : null;
    },
    setURLParameters(){
      if(this.urlparameters["type"]){
        this.leaderboardtype = this.urlparameters["type"];
      }
      if(this.urlparameters["group_size"]){
        this.groupsize = this.urlparameters["group_size"];
      }

      if(this.urlparameters["season"]){
        this.season = Number(this.urlparameters["season"]);
      }else if(this.leaderboardtype == "Match Prediction"){
        this.season = this.matchpredictionseason;
      }

      if(this.urlparameters["game_type"]){
        this.gametype = this.urlparameters["game_type"];
      }

      if(this.urlparameters["region"]){
        this.region = this.urlparameters["region"].split(',');
      }

      if(this.urlparameters["league"]){
        this.league = this.urlparameters["league"];
      }

      if(this.urlparameters["role"]){
        this.role = this.urlparameters["role"];
      }
      
      if(this.urlparameters["hero"]){
        this.hero = Number(this.urlparameters["hero"]);
      }

      if(this.urlparameters["map"]){
        this.map = this.urlparameters["map"];
      }


      if(this.urlparameters["group_by"] == 'games' || this.urlparameters["group_by"] == 'rank'){
        this.groupBy = this.urlparameters["group_by"];
      }

      if (this.urlparameters["tier_rank"]) {
        const tierName = this.urlparameters["tier_rank"];
        const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
        const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
        this.tierrank = tier ? tier.code : null;
      }

    },
  }
}
</script>