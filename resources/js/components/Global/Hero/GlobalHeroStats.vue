<template>
  <div>
    <global-async-debug-banner v-if="!onBoard" page-label="Global Hero" />

    <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="infoText" -->
    <!-- As Global Talents: the heading with the filters beside it -->
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <page-heading scope="Global" heading="Hero Stats" subheading="Tier List and Win Rates">
          <template v-if="isSLRank" #headingInfo>
            <round-image :popup-hoverable="true" class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
              <p class="font-normal">
                {{ $t("In-game rank uses Storm League ranks read off loading screens by the uploader's opt-in rank reader. Only games with a rank read for a player count, so sample sizes are much smaller than HP rank.") }}
                <a href="/Upload/Uploader#rank-reading" class="inline-flex items-center link-more">How rank reading works</a>
              </p>
            </round-image>
          </template>
        </page-heading>
      </template>
      <filters 
        :isLoading="isLoading || toploading"
        :onFilter="filterData" 
        :filters="filters" 
        :timeframetypeinput="timeframetype"
        :timeframeinput="timeframe"
        :gametypeinput="gametype"
        :regioninput="region"
        :herolevelinput="herolevel"
        :heroinput="getHeroID()"
        :roleinput="role"
        :gamemapinput="gamemap"
        :playerrankinput="playerrank"
        :herorankinput="herorank"
        :rolerankinput="rolerank"
        :maprankinput="maprank"
        :talentbuildtypeinput="talentbuildtype"
        :mirrormatchinput="mirrormatch"
        :ranksourceinput="ranksource"
        :slrankinput="slrank"

        :gametypedefault="gametypedefault"
        :includetimeframe="true"
        :includeregion="true"
        :includeherolevel="true"
        :includerole="true"
        :includehero="true"
        :includegametype="true"
        :includegamemap="true"
        :includeplayerrank="true"
        :includeherorank="true"
        :includerolerank="true"
        :includemaprank="true"
        :includemirror="true"
        :includegroupsize="true"
        :groupsizeadvanced="true"
        :groupsizemulti="true"
        :groupSizeDefaultValue="groupsize"
        :includetalentbuildtype="true"
        :includeranksource="true"
        :advancedfiltering="advancedfiltering"
        :buildtypedefault="defaultbuildtype"
  
        >
        <template #advanced>
          <!-- Up to five stats, each its own column; the picks apply with the other filters on Filter -->
          <column-chooser :filter="true" :stats="chooserStats" :max="5" note="Hero, Win Rate, Pick Rate and Games are always visible" @apply="pickedStats = $event"></column-chooser>
        </template>
      </filters>
    </player-page-top>

    <div v-if="this.data.data" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- Tier List and Patch Notes bars side by side, staying put; opening one closes the other. The open bar is a tab
           joined to its full-width card below (tab-open), the card's corner under it square; the closed bar keeps the
           row's gap above the card. On phones the bars stack, so each card opens straight under its own bar (the row is
           display: contents there, and order puts each card after its bar) -->
      <div class="flex flex-col gap-6">
      <!-- With the Tier List open, Patch Notes' bar shrinks to its title, so the Tier List's tabs have room -->
      <div :class="['grid gap-6 max-md:contents', patchNotesUrl ? (!tierTabOpen ? 'md:grid-cols-2' : 'md:grid-cols-[minmax(0,1fr)_auto]') : '']">
        <!-- Open, what the tiers are grouped by sits under the title, like the patch date under Patch Notes -->
        <!-- select-none: the whole bar toggles, so a quick double click mustn't select the tier list -->
        <panel-box title="Tier List" :subtitle="!tierTabOpen ? null : $t('Heroes grouped by :stat', { stat: $t(tierStatLabel).toLowerCase() })" :note="tierTabOpen && tierStat === 'influence' ? $t('Influence is an integer scaled from -5000 to 5000 that combines Win Rate, Pick Rate, and Ban Rate to determine the impact a hero will have on a particular team.') : null" :divider="false" :class="['relative md:!py-4 cursor-pointer select-none max-md:order-1', { 'tab-open': tierTabOpen, 'tab-open-left': tierTabOpen && patchNotesUrl, 'md:mb-6': patchTabOpen }]" @click="toggleTierList">
          <template #right>
            <!-- Open, the role and stat tabs on the title's line, left of Hide (wrapping under the title when the bar is narrow) -->
            <div v-if="tierTabOpen" class="ml-auto self-center flex flex-wrap items-center justify-end gap-4" @click.stop>
              <tab-button :small="true" :tabs="tierRoleTabs" :ignoreclick="true" :overridedefaultside="tierRole" :key="'role' + tierRoleTabs.length" @tab-click="tierRole = $event"></tab-button>
              <tab-button :small="true" :tabs="tierStatTabs" :ignoreclick="true" :overridedefaultside="tierStat" :key="tierStatTabs.length" @tab-click="tierStat = $event"></tab-button>
              <!-- On phones the tabs take the width, so Hide sits in the bar's top-right corner, where Show is -->
              <button type="button" class="max-md:absolute max-md:top-4 max-md:right-4 h-8 flex items-center gap-2 text-sm text-subtext hover:text-white transition-colors" :aria-expanded="true" @click="toggleTierList">
                {{ $t('Hide') }}
                <basil-icon name="arrow-small" class="text-xs -rotate-90"></basil-icon>
              </button>
            </div>
            <button v-else type="button" class="absolute top-4 right-4 md:right-6 h-8 flex items-center gap-2 text-sm text-subtext hover:text-white transition-colors" :aria-expanded="false" @click.stop="toggleTierList">
              {{ $t('Show') }}
              <basil-icon name="arrow-small" class="text-xs rotate-90"></basil-icon>
            </button>
          </template>
        </panel-box>
        <patch-notes-panel v-if="patchNotesUrl" :compact="tierTabOpen" :class="['!max-w-none max-md:order-3', patchTabOpen ? 'tab-open tab-open-right !mb-0' : tierTabOpen ? '!mb-0 md:!mb-6' : '!mb-0']" :version="timeframe[0]" body-target="#hero-stats-open-card" :expanded="patchNotesOpen" @toggle="patchNotesToggled" @closed="patchTabOpen = false"></patch-notes-panel>
      </div>
      <!-- The open Patch Notes card, joined to its tab; display: contents while empty, so it adds no gap -->
      <div id="hero-stats-open-card" :class="patchTabOpen ? '-mt-6 max-md:order-4 max-md:[&>*]:!rounded-t-none max-md:[&>*]:!pt-0 md:[&>*]:!rounded-tr-none' : 'contents'"></div>

      <!-- The bar stays a tab until the card has finished closing. Influence's note line takes the card's top padding, so
           switching to it doesn't change the card's height -->
      <transition name="roll" @after-leave="tierTabOpen = false">
      <panel-box v-if="!tierListCollapsed" :class="['-mt-6 max-md:order-2 max-md:!rounded-t-none', patchNotesUrl ? 'md:!rounded-tl-none max-md:!pt-0' : 'md:!rounded-t-none !pt-0', { 'md:!pt-0': tierStat === 'influence' }]">
        <div class="flex flex-col gap-2">
          <div v-for="tier in tiers" :key="tier.letter" class="flex rounded-control bg-surface-1 overflow-hidden min-w-0">
            <div class="w-[8.5rem] md:w-[10.625rem] shrink-0 bg-surface-2 px-4 md:px-5 py-3 flex flex-col justify-center">
              <span :class="['text-4xl font-bold leading-none', tier.class]">{{ tier.letter }}</span>
              <span class="text-xs text-subtext mt-2">{{ tier.range }}</span>
              <span class="text-xs text-subtext">{{ $t(':count heroes', { count: tier.heroes.length }) }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 px-4 md:px-5 py-4 min-w-0">
              <a v-for="row in tier.heroes" :key="row.name" :href="getGlobalTalentsURL(row)">
                <hero-image-wrapper :hero="row" size="tier"></hero-image-wrapper>
              </a>
            </div>
          </div>
        </div>
      </panel-box>
      </transition>
      </div>

      <dynamic-banner-ad v-if="!tierListCollapsed" :patreon-user="patreonUser" :index="1" :mobile-override="false"></dynamic-banner-ad>

      <panel-box title="Hero Win Rates">
        <template #right>
          <div class="ml-auto flex flex-wrap items-center gap-4">
            <column-info :items="columnInfo"></column-info>
            <!-- Ban Rate as one column, or split into the two ban phases -->
            <span v-if="showBanRate && !togglechart" class="flex items-center gap-2 text-sm text-subtext">{{ $t('Bans') }}<tab-button :small="true" :tabs="[{ key: 'total', text: 'Total' }, { key: 'phases', text: 'Early / Mid' }]" :ignoreclick="true" :overridedefaultside="banPhases ? 'phases' : 'total'" @tab-click="setBanPhases($event === 'phases')"></tab-button></span>
            <tab-button :small="true" tab1text="Table" tab2text="Chart" :ignoreclick="true" :overridedefaultside="togglechart ? 'right' : 'left'" @tab-click="togglechart = $event === 'right'"></tab-button>
          </div>
        </template>

        <bubble-chart v-if="togglechart" :heroData="this.data.data"></bubble-chart>
        <div v-else id="table-container" ref="tablecontainer" class="overflow-clip">
          <table class="w-full rounded-table relative" ref="responsivetable">
            <thead>
              <tr>
                <!-- Wide enough for the "#" box beside the rank, so sorting by another column doesn't widen it, as on the leaderboard -->
                <th @click="sortTable('rank')" tabindex="0" @keydown.enter.prevent="sortTable('rank')" @keydown.space.prevent="sortTable('rank')" class="w-[calc(7.25rem+1.5px)] py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'rank', 'max-md:w-12': !rankChanged }">
                  <span v-if="rankChanged" class="inline-grid grid-cols-[2.75rem_2.5rem] gap-2 items-center"><span class="text-center">#</span><span class="text-left whitespace-nowrap">{{ $t('Rank') }}<sort-indicator :column="'rank'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span></span>
                  <template v-else>#<sort-indicator :column="'rank'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></template>
                </th>
                <th @click="sortTable('name')" tabindex="0" @keydown.enter.prevent="sortTable('name')" @keydown.space.prevent="sortTable('name')" class="py-2 px-3 text-left text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'name' }">
                  {{ $t('Hero') }}<sort-indicator :column="'name'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th @click="sortTable('win_rate')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate')" @keydown.space.prevent="sortTable('win_rate')" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'win_rate' || sortKey === 'confidence_interval' }">
                  <!-- Two sorts in one column, as on Matchups: the win rate, and the ± beside it (its 95% confidence interval).
                       The one sorted on is lit; ml-7 clears the win rate's sort arrow, which takes no width -->
                  <span :class="['rounded px-1.5 py-0.5', sortKey === 'confidence_interval' ? 'opacity-60' : { 'bg-white/20': sortKey === 'win_rate' }]">{{ $t('Win Rate') }}<sort-indicator class="ml-1" :column="'win_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                  <span role="button" tabindex="0" :class="['max-md:hidden ml-7 rounded px-1.5 py-0.5 text-xs', sortKey === 'confidence_interval' ? 'bg-white/20 font-bold' : ['font-normal hover:opacity-100', sortKey === 'win_rate' ? 'opacity-60' : 'text-subtext']]"
                    @click.stop="sortTable('confidence_interval')" @keydown.enter.stop.prevent="sortTable('confidence_interval')" @keydown.space.stop.prevent="sortTable('confidence_interval')">{{ $t('± conf.') }}<sort-indicator class="ml-1" :column="'confidence_interval'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
                </th>
                <th v-if="showWinRateChange" @click="sortTable('win_rate_change')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate_change')" @keydown.space.prevent="sortTable('win_rate_change')" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'win_rate_change' }">
                  {{ $t('Change') }}<sort-indicator :column="'win_rate_change'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <!-- Popularity and Influence: in the opened row on phones -->
                <th @click="sortTable('popularity')" tabindex="0" @keydown.enter.prevent="sortTable('popularity')" @keydown.space.prevent="sortTable('popularity')" class="max-md:hidden py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'popularity' }">
                  <div class="inline-flex items-center">
                    {{ $t('Popularity') }}
                  </div><sort-indicator :column="'popularity'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th @click="sortTable('pick_rate')" tabindex="0" @keydown.enter.prevent="sortTable('pick_rate')" @keydown.space.prevent="sortTable('pick_rate')" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'pick_rate' }">
                  <span class="md:hidden">{{ $t('Pick') }}</span><span class="max-md:hidden">{{ $t('Pick Rate') }}</span><sort-indicator :column="'pick_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th v-if="showBanRate && !showBanPhases" @click="sortTable('ban_rate')" tabindex="0" @keydown.enter.prevent="sortTable('ban_rate')" @keydown.space.prevent="sortTable('ban_rate')" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'ban_rate' }">
                  <span class="md:hidden">{{ $t('Ban') }}</span><span class="max-md:hidden">{{ $t('Ban Rate') }}</span><sort-indicator :column="'ban_rate'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <!-- Ban Rate split by draft phase: the first ban phase (four bans) and the second (two, mid draft) -->
                <th v-for="phase in (showBanPhases ? banPhaseColumns : [])" :key="phase.key" @click="sortTable(phase.key)" tabindex="0" @keydown.enter.prevent="sortTable(phase.key)" @keydown.space.prevent="sortTable(phase.key)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === phase.key }">
                  <span class="md:hidden">{{ $t(phase.short) }}</span><span class="max-md:hidden">{{ $t(phase.text) }}</span><sort-indicator :column="phase.key" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th @click="sortTable('influence')" tabindex="0" @keydown.enter.prevent="sortTable('influence')" @keydown.space.prevent="sortTable('influence')" class="max-md:hidden py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'influence' }">
                  <div class="inline-flex items-center">
                    {{ $t('Influence') }}
                  </div><sort-indicator :column="'influence'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th @click="sortTable('games_played')" tabindex="0" @keydown.enter.prevent="sortTable('games_played')" @keydown.space.prevent="sortTable('games_played')" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'games_played' }">
                  {{ $t('Games') }}<sort-indicator :column="'games_played'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th v-for="stat in statColumns" :key="stat.key" @click="sortTable(stat.key)" tabindex="0" @keydown.enter.prevent="sortTable(stat.key)" @keydown.space.prevent="sortTable(stat.key)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === stat.key }">
                  {{ $t(stat.name) }}<sort-indicator :column="stat.key" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
                </th>
                <th v-if="!this.groupSizeActive" class="py-2 px-3 text-center text-sm leading-4 w-px whitespace-nowrap">
                  {{ $t('Builds') }}
                </th>
              </tr>
            </thead>
            <tbody class="text-center">
              <!-- Every hero's average for the filters, set apart from the heroes by a heavier line (on the cells: the
                   rounded table's separate borders ignore a border on the row). Phones too, with the columns the hero rows hide there hidden -->
              <tr class="font-medium [&>td]:border-b-2 [&>td]:border-b-teal/60">
                <td class="py-3 px-3 text-subtext">—</td>
                <td class="py-3 px-3 text-left">{{ $t('Average (all heroes)') }}</td>
                <td class="py-3 px-3 whitespace-nowrap">{{ getValueFixed(data.average_win_rate) }}%<span class="text-xs text-subtext ml-2 max-md:block max-md:ml-0">&#177;{{ getValueFixed(data.average_confidence_interval) }}</span></td>
                <td v-if="showWinRateChange" class="py-3 px-3 text-subtext whitespace-nowrap">{{ getValueFixed(data.average_positive_win_rate_change) }} / {{ getValueFixed(data.average_negative_win_rate_change) }}</td>
                <td class="max-md:hidden py-3 px-3">{{ getValueFixed(data.average_popularity) }}%</td>
                <td class="py-3 px-3">{{ getValueFixed(data.average_pick_rate) }}%</td>
                <td v-if="showBanRate && !showBanPhases" class="py-3 px-3">{{ getValueFixed(data.average_ban_rate) }}%</td>
                <td v-for="phase in (showBanPhases ? banPhaseColumns : [])" :key="phase.key" class="py-3 px-3">{{ getValueFixed(data['average_' + phase.key]) }}%</td>
                <td class="max-md:hidden py-3 px-3 whitespace-nowrap">{{ getValueLocal(data.average_positive_influence) }} / {{ getValueLocal(data.average_negative_influence) }}</td>
                <td class="py-3 px-3">{{ getValueLocal(data.average_games_played) }}</td>
                <td v-for="stat in statColumns" :key="stat.key" class="py-3 px-3">{{ formatStat(data['average_' + stat.key]) }}</td>
                <td v-if="!groupSizeActive"></td>
              </tr>
              <template v-for="(row, index) in sortedData" :key="row.name">
                <tr>
                  <td class="py-2 px-3"><div v-if="rankChanged" class="inline-grid grid-cols-[2.75rem_2.5rem] gap-2 items-center"><div class="bg-blue text-white py-1 rounded-lg text-center tabular-nums">{{ sortDir == 'desc' ? index + 1 : sortedData.length - index }}</div><span class="text-left tabular-nums">{{ row.rank }}</span></div><span v-else class="p-1">{{ row.rank }}</span></td>
                  <td class="py-2 px-3 max-md:w-[9.375rem]">
                    <a class="flex w-full items-center justify-start link-row" :href="getGlobalTalentsURL(row)">
                      <hero-image-wrapper class="mr-3" mobileClick="true" :hero="row" :includehover="false"></hero-image-wrapper><span class="font-medium">{{ $heroName(row.name) }}</span>
                    </a>
                  </td>
                  <td class="py-2 px-3 whitespace-nowrap">{{ getValueFixed(row.win_rate) }}%<span class="text-xs text-subtext ml-2 max-md:block max-md:ml-0">&#177;{{ getValueFixed(row.confidence_interval) }}</span></td>
                  <td v-if="showWinRateChange" :class="['py-2 px-3 whitespace-nowrap', row.win_rate_change > 0 ? 'text-win' : row.win_rate_change < 0 ? 'text-loss' : 'text-subtext']">
                    <template v-if="row.win_rate_change > 0">&#9650; +{{ getValueFixed(row.win_rate_change) }}</template>
                    <template v-else-if="row.win_rate_change < 0">&#9660; {{ getValueFixed(row.win_rate_change) }}</template>
                    <template v-else-if="row.win_rate_change === null || row.win_rate_change === undefined">-</template>
                    <template v-else>0.00</template>
                  </td>
                  <td class="max-md:hidden py-2 px-3">{{ getValueFixed(row.popularity) }}%</td>
                  <td class="py-2 px-3">{{ getValueFixed(row.pick_rate) }}%</td>
                  <td v-if="showBanRate && !showBanPhases" class="py-2 px-3">{{ getValueFixed(row.ban_rate) }}%</td>
                  <td v-for="phase in (showBanPhases ? banPhaseColumns : [])" :key="phase.key" class="py-2 px-3">{{ getValueFixed(row[phase.key]) }}%</td>
                  <td class="max-md:hidden py-2 px-3">{{ getValueLocal(row.influence) }}</td>
                  <td class="py-2 px-3">{{ getValueLocal(row.games_played) }}</td>
                  <td v-for="stat in statColumns" :key="stat.key" class="py-2 px-3">{{ formatStat(row[stat.key]) }}</td>
                  <td v-if="!groupSizeActive" class="relative">
                    <!-- Like Friend Foe's Matches column: a chevron that opens this hero's builds below the row -->
                    <button type="button" @click="viewtalentbuilds(row.name, index)" :aria-expanded="!!toggletalentbuilds[row.name]" :aria-label="$t(':hero talent builds', { hero: $heroName(row.name) })" :title="$t('Talent Builds')" class="link-cell">
                      <img v-if="loadingStates[row.name]" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="Loading"/>
                      <basil-icon v-else name="arrow-small" :class="['transition-transform', { 'rotate-90': toggletalentbuilds[row.name] }]"></basil-icon>
                    </button>
                  </td>
                </tr>
                <tr v-if="toggletalentbuilds[row.name] && talentbuilddata[row.name]">
                  <td colspan="12" class="p-3 text-left">
                    <!-- Phones: the columns the table leaves out, a link to the hero, and its builds under a heading -->
                    <div class="md:hidden flex flex-wrap items-center gap-x-6 gap-y-2 text-sm mb-3">
                      <span><span class="text-subtext">{{ $t('Popularity') }}</span><span class="font-semibold tabular-nums ml-2">{{ getValueFixed(row.popularity) }}%</span></span>
                      <span><span class="text-subtext">{{ $t('Influence') }}</span><span class="font-semibold tabular-nums ml-2">{{ getValueLocal(row.influence) }}</span></span>
                      <a class="text-lteal font-medium link-more" :href="getGlobalTalentsURL(row)">{{ $t('Open :hero', { hero: $heroName(row.name) }) }}</a>
                    </div>
                    <h4 class="md:hidden font-bold mb-2">{{ $t('Top Builds') }}</h4>
                    <global-talent-builds-section v-if="toggletalentbuilds[row.name] && talentbuilddata[row.name]" :talentbuilddata="talentbuilddata[row.name]" :buildtype="selectedbuildtype" :hero-win-rate="Number(row.win_rate)" :copy-only="true"></global-talent-builds-section>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
          <!-- The filters matched no games: say so rather than leave a bare header row -->
          <p v-if="!sortedData.length" class="text-center text-subtext py-6">{{ $t('No games match these filters.') }}</p>
        </div>
      </panel-box>
    </div>
    <!-- The same layout in grey while the stats load, the message on a tab of the first panel -->
    <div v-else-if="isLoading" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- The bars, as loaded -->
      <div class="flex flex-col gap-6">
      <div :class="['grid gap-6 max-md:contents', patchNotesUrl ? (tierListCollapsed ? 'md:grid-cols-2' : 'md:grid-cols-[minmax(0,1fr)_auto]') : '']">
        <panel-box title="Tier List" :subtitle="tierListCollapsed ? null : 'Heroes grouped by win rate'" :skeleton="true" :divider="false" :class="['relative md:!py-4 max-md:order-1', { 'tab-open': !tierListCollapsed, 'tab-open-left': !tierListCollapsed && patchNotesUrl }]">
          <template #right>
            <div v-if="!tierListCollapsed" class="ml-auto self-center flex flex-wrap items-center justify-end gap-4">
              <div class="relative">
                <tab-button class="invisible" :small="true" :tabs="skeletonRoleTabs" aria-hidden="true"></tab-button>
                <skeleton-box class="absolute inset-0"></skeleton-box>
              </div>
              <div class="relative">
                <tab-button class="invisible" :small="true" :tabs="tierStatTabs" aria-hidden="true"></tab-button>
                <skeleton-box class="absolute inset-0"></skeleton-box>
              </div>
              <span class="max-md:absolute max-md:top-4 max-md:right-4 h-8 flex items-center"><span class="text-sm skeleton-text">{{ $t('Hide') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span></span>
            </div>
            <span v-else class="absolute top-4 right-4 md:right-6 h-8 flex items-center"><span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span></span>
          </template>
        </panel-box>
        <panel-box v-if="patchNotesUrl" title="Patch Notes" :skeleton="true" :divider="false" :class="['md:!py-4 max-md:order-3', { 'md:mb-6': !tierListCollapsed }]">
          <template #right>
            <span class="text-sm skeleton-text">{{ $t('Show') }}<basil-icon name="arrow-small" class="text-xs ml-2"></basil-icon></span>
          </template>
        </panel-box>
      </div>
      <panel-box v-if="!tierListCollapsed" :skeleton="true" :class="['-mt-6 max-md:order-2 max-md:!rounded-t-none', patchNotesUrl ? 'md:!rounded-tl-none max-md:!pt-0' : 'md:!rounded-t-none !pt-0']">
        <div class="flex flex-col gap-2">
          <div v-for="(count, tier) in tierSkeletonCounts" :key="tier" class="flex rounded-control bg-surface-1 overflow-hidden min-w-0">
            <div class="w-[8.5rem] md:w-[10.625rem] shrink-0 bg-surface-2 px-4 md:px-5 py-3 flex flex-col justify-center items-start">
              <span class="text-4xl font-bold leading-none skeleton-text">S</span>
              <span class="text-xs mt-2 skeleton-text">51 – 53%</span>
              <span class="text-xs skeleton-text">00 heroes</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 px-4 md:px-5 py-4 min-w-0">
              <skeleton-box v-for="hero in count" :key="hero" class="w-10 h-10 md:w-[3.25rem] md:h-[3.25rem] !rounded-full"></skeleton-box>
            </div>
          </div>
        </div>
      </panel-box>
      </div>

      <!-- The table is what's loading, so the message sits on its tab -->
      <panel-box title="Hero Win Rates" :skeleton="true" class="relative md:!rounded-tl-none">
        <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading hero stats...') }}</loading-component>
        <template #right>
          <div class="ml-auto flex flex-wrap items-center gap-4">
            <column-info :skeleton="true"></column-info>
            <div class="relative">
              <tab-button class="invisible" :small="true" tab1text="Table" tab2text="Chart" aria-hidden="true"></tab-button>
              <skeleton-box class="absolute inset-0"></skeleton-box>
            </div>
          </div>
        </template>
        <table-skeleton :bare="true" :rows="15" :columns="skeletonColumns"></table-skeleton>
      </panel-box>
    </div>
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
  </div>
</template>

<script>
import { layoutWidth } from '../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import Cookies from 'js-cookie';
import { scaleTableToFit } from '../../../utils/scaleTable';
import { formatStat } from '../../../utils/translate';
import globalPage from '../../../utils/globalPage';

export default {
  name: 'GlobalHeroStats',
  mixins: [globalPage],
  components: {
  },
  props: {
    filters: {
      type: Object,
      required: true
    },
    gametypedefault: Array,
    defaulttimeframetype: String,
    defaulttimeframe: Array,
    advancedfiltering: Boolean,
    patreonUser: Boolean,
    defaultbuildtype: String,
    heroes: Object,
    urlparameters: Object,
    herostatsbanphases: Boolean,
    authenticated: Boolean,
  },
  data(){
    return {
      // The tier list's grey rows: as many circles per tier as the last list this viewer saw, so the rows don't
      // change height when the heroes arrive
      tierSkeletonCounts: (() => {
        try {
          const saved = JSON.parse(localStorage.getItem('tierListCounts'));
          if (Array.isArray(saved) && saved.length === 5) return saved;
        } catch (e) {}
        return [27, 10, 18, 11, 25];
      })(),
      loadError: null,
      windowWidth: layoutWidth(),
      isLoading: false,
    	infoText: "Hero win rates based on differing increments, stat types, game type, or rank. Click on a Hero to see detailed information. On the chart, bubble size is a combination of Win Rate, Pick Rate, and Ban Rate",
      sortKey: '',
      sortDir: 'desc',
      data: [],
      togglechart: false,
      // Ban Rate split into Early Ban and Mid Ban (saved like the Talent Builder's layout)
      banPhases: this.herostatsbanphases,
      banPhaseColumns: [
        { key: 'early_ban_rate', text: 'Early Ban Rate', short: 'Early Ban' },
        { key: 'mid_ban_rate', text: 'Mid Ban Rate', short: 'Mid Ban' },
      ],
      // The column the tier list groups by
      tierStat: 'win_rate',
      // The tier list's role: 'All' or one role, picked separately from the filters' Role
      tierRole: 'All',
      skeletonRoleTabs: ['All', 'Bruiser', 'Healer', 'Melee Assassin', 'Ranged Assassin', 'Support', 'Tank'].map(role => ({ key: role, text: role })),
      // Collapsed unless it was opened before
      tierListCollapsed: Cookies.get('heroTierListCollapsed') !== 'false',
      patchNotesOpen: false,
      // The bars' tab look: on as a card opens, off only once it has finished closing, so the bar doesn't change under it
      tierTabOpen: Cookies.get('heroTierListCollapsed') === 'false',
      patchTabOpen: false,
      toggletalentbuilds: {},
      talentbuilddata: {},
      selectedbuildtype: null,
      cancelTokenSource: null,
      // Ticked in the Stats box; statfilters is what Filter last applied
      pickedStats: [],

      //Sending to filter
      timeframetype: null,
      timeframe: null,
      region: null,
      statfilters: [],
      herolevel: null,
      role: null,
      hero: null,
      gametype: null,
      gamemap: null,
      playerrank: null,
      herorank: null,
      rolerank: null,
      maprank: null,
      mirrormatch: 0,
      groupsize: [],
      ranksource: 'hp',
      slrank: null,
      talentbuildtype: null,
      loadingStates: {},
      // Changes with the filters, so builds loaded for the old ones are dropped
      buildGeneration: 0,
      tablewidth: null,
    }
  },
  created(){
    this.startFilters();

  	this.getData();
  },
  computed: {
    // Storm League only, and the group size table has no bans
    showBanRate() {
      return this.gametype.includes('sl') && !this.groupSizeActive;
    },
    // Split once the data carries it, so the columns don't sit empty while it loads
    showBanPhases() {
      return this.showBanRate && this.banPhases && this.data?.average_early_ban_rate !== undefined;
    },
    isSLRank(){
      return this.ranksource === 'sl';
    },
    // Every stat but win rate (always shown), named "Avg" so the chooser puts them under Averages
    chooserStats() {
      return this.filters.stat_filter
        .filter(stat => stat.code !== 'win_rate')
        .map(stat => ({ name: 'Avg ' + stat.name, value: stat.code, selected: this.pickedStats.includes(stat.code) }));
    },
    // The stats last applied with Filter
    statColumns() {
      return this.chooserStats
        .filter(stat => this.statfilters.includes(stat.value))
        .map(stat => ({ key: 'stat_' + stat.value, name: stat.name.replace(/^Avg /, '') }));
    },
    groupSizeActive(){
      // `All`, or every size picked, is the unfiltered table rather than a stack size.
      const selected = Array.isArray(this.groupsize) ? this.groupsize : (this.groupsize ? [this.groupsize] : []);
      const allSizes = ["Solo", "Duo", "3 Players", "4 Players", "5 Players"];
      return selected.length > 0 && !selected.includes("All") && !allSizes.every(size => selected.includes(size));
    },
    patchNotesUrl() {
      if (this.timeframetype !== 'minor' || !this.timeframe || this.timeframe.length !== 1) {
        return null;
      }
      const selectedVersion = this.timeframe[0];
      const match = this.filters.timeframes.find(t => t.code === selectedVersion);
      return match && match.patch_notes_url ? match.patch_notes_url : null;
    },
    // Whenever the previous period had games: the change is worked out for every filter now
    showWinRateChange() {
      return Array.isArray(this.data?.data) && this.data.data.some(row => row && row.win_rate_change !== null && row.win_rate_change !== undefined);
    },
    tierStatTabs() {
      const tabs = [
        { key: 'win_rate', text: 'Win Rate' },
        { key: 'popularity', text: 'Popularity' },
        { key: 'pick_rate', text: 'Pick Rate' },
      ];
      if (this.gametype.includes('sl') && !this.groupSizeActive) {
        tabs.push({ key: 'ban_rate', text: 'Ban Rate' });
      }
      tabs.push({ key: 'influence', text: 'Influence' });
      return tabs;
    },
    // All, then each role among the loaded heroes
    tierRoleTabs() {
      const rows = Array.isArray(this.data?.data) ? this.data.data.filter(row => row) : [];
      const roles = [...new Set(rows.map(row => row.role).filter(role => role))].sort();
      return [{ key: 'All', text: 'All' }, ...roles.map(role => ({ key: role, text: role }))];
    },
    tierStatLabel() {
      return (this.tierStatTabs.find(tab => tab.key === this.tierStat) || this.tierStatTabs[0]).text;
    },
    // Win rate uses fixed 2-point bands; the other columns split the heroes by percentile
    tiers() {
      const stat = this.tierStatTabs.some(tab => tab.key === this.tierStat) ? this.tierStat : 'win_rate';
      const role = this.tierRoleTabs.some(tab => tab.key === this.tierRole) ? this.tierRole : 'All';
      const rows = (Array.isArray(this.data?.data) ? this.data.data.filter(row => row && (role === 'All' || row.role === role)) : []).sort((a, b) => b[stat] - a[stat]);
      const letters = [
        { letter: 'S', class: 'text-[#f5c542]' },
        { letter: 'A', class: 'text-lteal' },
        { letter: 'B', class: 'text-win' },
        { letter: 'C', class: 'text-subtext' },
        { letter: 'D', class: 'text-loss' },
      ];
      if (stat === 'win_rate') {
        const bands = [
          { min: 53, range: this.$t('53% and higher') },
          { min: 51, range: '51 – 53%' },
          { min: 49, range: '49 – 51%' },
          { min: 47, range: '47 – 49%' },
          { min: -Infinity, range: this.$t('Below 47%') },
        ];
        return letters.map((tier, i) => ({
          ...tier,
          range: bands[i].range,
          heroes: rows.filter(row => row.win_rate >= bands[i].min && (i === 0 || row.win_rate < bands[i - 1].min)),
        }));
      }
      const cuts = [0.1, 0.3, 0.7, 0.9, 1];
      const suffix = stat === 'influence' ? '' : '%';
      const format = value => (stat === 'influence' ? this.getValueLocal(value) : this.getValueFixed(value)) + suffix;
      return letters.map((tier, i) => {
        const heroes = rows.slice(Math.round((i ? cuts[i - 1] : 0) * rows.length), Math.round(cuts[i] * rows.length));
        return {
          ...tier,
          range: heroes.length ? format(heroes[heroes.length - 1][stat]) + ' – ' + format(heroes[0][stat]) : '',
          heroes,
        };
      });
    },
    // Sorting by anything but the default order gives each row a new position
    // The loading table's columns, matching what the loaded table will show for these filters
    skeletonColumns() {
      return [
        'rank', 'hero', 'stat',
        ...(this.showWinRateChange ? ['stat'] : []),
        'stat', 'stat',
        ...(this.gametype.includes('sl') && !this.groupSizeActive ? ['stat'] : []),
        'stat', 'stat',
        ...this.statfilters.map(() => 'stat'),
        ...(!this.groupSizeActive ? ['rank'] : []),
      ];
    },
    rankChanged() {
      return !!this.sortKey && this.sortKey !== 'rank' && this.sortKey !== 'win_rate';
    },
    // What the columns mean (column-info by the title): the ban rates only on game types with bans
    columnInfo() {
      return [
        { title: this.$t('± conf.'), text: this.$t('The ± figure is the 95% confidence range of the win rate: the hero’s true win rate is very likely within that many points of the one shown. Fewer games mean a wider range.') },
        { title: this.$t('Popularity'), text: this.$t('Popularity = pick rate + ban rate: how often the hero was part of the draft, picked or banned.') },
        ...(this.showBanRate ? [
          { title: this.$t('Ban Rate'), text: this.$t('The share of games the hero was banned in. Shown with Bans: Total.') },
          { title: this.$t('Early Ban Rate'), text: this.$t('The part of Ban Rate from the first ban phase, the four bans before any picks.') },
          { title: this.$t('Mid Ban Rate'), text: this.$t('The part of Ban Rate from the second ban phase, the two bans mid draft. Early and Mid add up to Ban Rate.') },
        ] : []),
        { title: this.$t('Influence'), text: this.$t('Influence is an integer scaled from -5000 to 5000 that combines Win Rate, Pick Rate, and Ban Rate to determine the impact a hero will have on a particular team.') },
        ...(this.statColumns.length ? [{ title: this.$t('Stats'), text: this.$t('The stats picked in the Stats filter, each the average per game for the hero, such as kills or hero damage in one game. The top row is the average across every hero.') }] : []),
      ];
    },
    sortedData() {
      const rows = Array.isArray(this.data?.data) ? this.data.data.filter(row => row) : [];
      if (!this.sortKey) return rows;
      return rows.sort((a, b) => {
        const valA = a[this.sortKey];
        const valB = b[this.sortKey];
        if (this.sortDir === 'asc') {
          return valA < valB ? -1 : 1;
        } else {
          return valA > valB ? -1 : 1;
        }
      });
    },
    queryString(){      
      let queryString  = `?timeframe_type=${this.timeframetype}`;
      queryString += `&timeframe=${this.timeframe}`;

      queryString += `&game_type=${this.gametype}`;

      if(this.region){
        queryString += `&region=${this.region}`;
      }

      if(this.herolevel){
        queryString += `&hero_level=${this.herolevel}`;
      }

      if(this.gamemap){
        queryString += `&game_map=${this.gamemap}`;
      }

      if(this.hero){
        queryString += `&hero=${this.hero}`;
      }

      if(this.role){
        queryString += `&role=${this.role}`;
      }

    
      if(this.playerrank){
        queryString += `&league_tier=${this.convertRankIDtoName(this.playerrank)}`;
      }

      if(this.herorank){
        queryString += `&hero_league_tier=${this.convertRankIDtoName(this.herorank)}`;
      }

      if(this.rolerank){
        queryString += `&role_league_tier=${this.convertRankIDtoName(this.rolerank)}`;
      }

      if(this.maprank){
        queryString += `&map_league_tier=${this.convertRankIDtoName(this.maprank)}`;
      }

      if(this.groupSizeActive){
        queryString += `&group_size=${this.groupsize.join(',')}`;
      }

      if(this.isSLRank){
        queryString += `&rank_source=sl`;

        if(this.slrank){
          queryString += `&sl_rank=${this.slrank}`;
        }
      }

      if(this.statfilters.length){
        queryString += `&statfilters=${this.statfilters.join(',')}`;
      }
      queryString += `&build_type=${this.talentbuildtype}`;
      queryString += `&mirror=${this.mirrormatch}`;

      return queryString;
    },
  },
  watch: {
    // Watching the data, not the tier list itself: the list reads the filters, which aren't set when watchers start
    data(data) {
      if (!data?.data?.length) return;
      this.tierSkeletonCounts = this.tiers.map(tier => tier.heroes.length);
      try { localStorage.setItem('tierListCounts', JSON.stringify(this.tierSkeletonCounts)); } catch (e) {}
    },
    // Back from the chart, the table is drawn afresh, so it's shrunk to fit the screen again
    togglechart(showChart) {
      if (!showChart) {
        this.$nextTick(() => {
          const responsivetable = this.$refs.responsivetable;
          if (responsivetable) {
            this.tablewidth = scaleTableToFit(responsivetable, this.$refs.tablecontainer);
          }
        });
      }
    },
  },
  methods: {
    startFilters() {
      this.gametype = this.gametypedefault;
      this.timeframe = this.defaulttimeframe;
      this.timeframetype = this.defaulttimeframetype;
      this.talentbuildtype = this.defaultbuildtype;

      if(this.urlparameters){
        this.setURLParameters();
      }
    },
    // After Filter: what was opened and sorted goes with the old numbers
    reload() {
      this.talentbuilddata = {};
      this.toggletalentbuilds = {};
      this.loadingStates = {};
      this.buildGeneration++;
      this.sortKey = '';
      this.sortDir = 'desc';
      this.data = null;
      this.getData();
    },
    formatStat,
    setBanPhases(on) {
      if (this.banPhases === on) {
        return;
      }
      this.banPhases = on;
      Cookies.set('herostatsbanphases', on ? '1' : '0', { expires: 365, path: '/' });
      if (this.authenticated) {
        this.$saveSettings({ herostatsbanphases: on });
      }
      // A sort on a column that's going away goes back to the default order
      if (['early_ban_rate', 'mid_ban_rate', 'ban_rate'].includes(this.sortKey)) {
        this.sortKey = '';
      }
      // The split comes from its own query
      if (on && this.data?.average_early_ban_rate === undefined) {
        this.getData();
      }
    },
  	async getData(){
      if (this.noLoad) {
        return;
      }
  	  this.loadError = null;
      this.loadError = null;
      this.isLoading = true;

      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;

      try{
        this.data = [];

        const response = await this.pagePost("/api/v1/global/hero", {
          timeframe_type: this.timeframetype,
          timeframe: this.timeframe,
          region: this.region,
          hero_level: this.herolevel,
          role: this.role,
          hero: this.hero,
          game_type: this.gametype,
          game_map: this.gamemap,
          league_tier: this.playerrank,
          hero_league_tier: this.herorank,
          role_league_tier: this.rolerank,
          map_league_tier: this.maprank,
          mirror: this.mirrormatch,
          groupsize: this.groupsize,
          rank_source: this.isSLRank ? 'sl' : null,
          sl_rank: this.isSLRank ? this.slrank : null,
          // Only sent when on, so the usual request (and its cache) is unchanged
          ...(this.banPhases ? { ban_phases: true } : {}),
          ...(this.statfilters.length ? { statfilters: this.statfilters } : {}),
        },
        {
          cancelToken: this.cancelTokenSource.token,
        });

        // The API returns heroes in rank order
        let rank = 0;
        (response.data?.data || []).forEach(row => { if (row) row.rank = ++rank; });
        this.data = response.data;
        this.loadingStates = this.sortedData.map(() => false);
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());
      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
          this.$nextTick(() => {
          const responsivetable = this.$refs.responsivetable;
            if (responsivetable) {
              this.tablewidth = scaleTableToFit(responsivetable, this.$refs.tablecontainer);
            }
          });
        }
      }
    },
    // Each hero's builds load on their own, apart from the table's request, so opening one never cancels another
    // or the table. A load from before the filters last changed is dropped.
    async getTalentBuildData(hero){
      const generation = this.buildGeneration;

      try{
        this.loadingStates[hero] = true;
        const response = await this.pagePost("/api/v1/global/talents/build", {
          hero: hero,
          timeframe_type: this.timeframetype,
          timeframe: this.timeframe,
          region: this.region,
          ...(this.statfilters.length ? { statfilters: this.statfilters } : {}),
          hero_level: this.herolevel,
          game_type: this.gametype,
          game_map: this.gamemap,
          league_tier: this.playerrank,
          hero_league_tier: this.herorank,
          role_league_tier: this.rolerank,
          map_league_tier: this.maprank,
          mirror: this.mirrormatch,
          talentbuildtype: this.talentbuildtype,
          rank_source: this.isSLRank ? 'sl' : null,
          sl_rank: this.isSLRank ? this.slrank : null,
        });

        if(response.data.status == "failure to validate inputs"){
          throw new Error("Failure to validate inputs");
        }
        if (generation === this.buildGeneration) {
          this.talentbuilddata[hero] = response.data;
        }
      }catch(error){
        // A failed load leaves it empty
      }finally {
        if (generation !== this.buildGeneration) {
          return;
        }
        this.loadingStates[hero] = false;
        this.$nextTick(() => {
        const responsivetable = this.$refs.responsivetable;
          if (responsivetable) {
            this.tablewidth = scaleTableToFit(responsivetable, this.$refs.tablecontainer);
          }
        });
      }
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    filterData(filteredData){
      // The Stats box's picks take effect with the other filters
      this.statfilters = this.chooserStats.filter(stat => this.pickedStats.includes(stat.value)).map(stat => stat.value);
      if (this.sortKey.startsWith('stat_') && !this.statfilters.includes(this.sortKey.slice(5))) {
        this.sortKey = '';
        this.sortDir = 'desc';
      }
      this.timeframetype = filteredData.single["Timeframe Type"] ? filteredData.single["Timeframe Type"] : this.timeframetype;
      this.timeframe = filteredData.multi.Timeframes ? Array.from(filteredData.multi.Timeframes): this.defaultMinor;
      this.region = filteredData.multi.Regions ? [...Array.from(filteredData.multi.Regions)] : null;
      this.herolevel = filteredData.multi["Hero Level"] ? Array.from(filteredData.multi["Hero Level"]) : null;
      this.role = filteredData.single["Role"] ? filteredData.single["Role"] : null;
      this.hero = filteredData.single.Heroes ? filteredData.single.Heroes : null;
      this.hero = this.hero ? this.heroes.find(hero => hero.id === this.hero).name : null;

      this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : this.gametype;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
      this.playerrank = filteredData.multi["HP Player Rank"] ? Array.from(filteredData.multi["HP Player Rank"]) : null;
      this.herorank = filteredData.multi["HP Hero Rank"] ? Array.from(filteredData.multi["HP Hero Rank"]) : null;
      this.rolerank = filteredData.multi["HP Role Rank"] ? Array.from(filteredData.multi["HP Role Rank"]) : null;
      this.maprank = filteredData.multi["HP Map Rank"] ? Array.from(filteredData.multi["HP Map Rank"]) : null;
      this.mirrormatch = filteredData.single["Mirror Matches"] ? filteredData.single["Mirror Matches"] : this.mirrormatch;
      this.groupsize = filteredData.multi["Group Size"] ? Array.from(filteredData.multi["Group Size"]) : [];
      this.talentbuildtype = filteredData.single["Talent Build Type"] ? filteredData.single["Talent Build Type"] : this.talentbuildtype;
      this.ranksource = filteredData.single["Rank Source"] ? filteredData.single["Rank Source"] : 'hp';
      this.slrank = this.isSLRank && filteredData.multi["SL Rank"] ? Array.from(filteredData.multi["SL Rank"]) : null;

      const currentUrl = window.location.href;
      let currentPath = window.location.pathname;
      this.pageUrl(`${currentPath}${this.queryString}`);
      this.reload();
    },
    // The chooser closed: fetch the stats ticked since, or just drop the unticked ones
    // A click sorts by the column, a second reverses it, and a third goes back to the default order (as the Talents grid)
    sortTable(key) {
      if (key !== this.sortKey) {
        this.sortKey = key;
        this.sortDir = 'desc';
      } else if (this.sortDir === 'desc') {
        this.sortDir = 'asc';
      } else {
        this.sortKey = '';
        this.sortDir = 'desc';
      }
    },
    toggleTierList() {
      // A click that closes an open filter menu only closes the menu
      if (document.querySelector('.expandable-dropdown')) return;
      this.tierListCollapsed = !this.tierListCollapsed;
      if (!this.tierListCollapsed) {
        this.tierTabOpen = true;
        // Switching over: the other bar stops being a tab now, not after its card fades
        this.patchTabOpen = false;
        this.patchNotesOpen = false;
      }
      Cookies.set('heroTierListCollapsed', this.tierListCollapsed ? 'true' : 'false', { expires: 365, path: '/' });
    },
    // Opening the notes closes the tier list for now; the saved choice stays as it was
    patchNotesToggled(open) {
      this.patchNotesOpen = open;
      if (open) {
        this.patchTabOpen = true;
        this.tierTabOpen = false;
        this.tierListCollapsed = true;
      }
    },
    toggleChartValue() {
      this.togglechart = !this.togglechart;
    },
    viewtalentbuilds(hero, index){
      if (!this.talentbuilddata[hero] && !this.loadingStates[hero]) {
        this.getTalentBuildData(hero);
      }
      this.toggletalentbuilds[hero] = !this.toggletalentbuilds[hero];
    },
    getGlobalTalentsURL(hero){
      var url = "";
      if(hero){
        if(this.queryString){
          url = '/Global/Talents/' + hero.name + this.queryString;
        }else{
          url = '/Global/Talents/' + hero.name;
        }
      }
      return url;
    },
    getValueFixed(value){
      return value != null && value !== "" && !isNaN(value) ? Number(value).toFixed(2) : "";
    },
    getValueLocal(value){
      return value != null && value !== "" ? value.toLocaleString('en-US') : "";
    },
    getHeroID(){
      if(this.hero){
        return this.heroes.find(hero => hero.name === this.hero).id
      }
      return null;
    },
    convertRankIDtoName(rankIDs) {
      return rankIDs.map(rankID => this.filters.rank_tiers.find(tier => tier.code == rankID).name);
    },
    setURLParameters(){
      if(this.urlparameters["timeframe_type"]){
        this.timeframetype = this.urlparameters["timeframe_type"];
      }
      
      if(this.urlparameters["timeframe"]){
        this.timeframe = this.urlparameters["timeframe"].split(',');
      }

      if(this.urlparameters["game_type"]){
        this.gametype = this.urlparameters["game_type"].split(',');
      }

      if(this.urlparameters["region"]){
        this.region = this.urlparameters["region"].split(',');
      }

      // statfilters=a,b, or an old link's single statfilter
      const stats = this.urlparameters["statfilters"] || this.urlparameters["statfilter"];
      if(stats){
        const codes = String(stats).split(',');
        this.statfilters = this.chooserStats.map(stat => stat.value).filter(code => codes.includes(code)).slice(0, 5);
        this.pickedStats = [...this.statfilters];
      }
      
      if(this.urlparameters["hero_level"]){
        this.herolevel = this.urlparameters["hero_level"].split(',');
      }

      if(this.urlparameters["hero"]){
        this.hero = this.urlparameters["hero"];
      }

      if(this.urlparameters["role"]){
        this.role = this.urlparameters["role"];
      }

      if(this.urlparameters["game_map"]){
        this.gamemap = this.urlparameters["game_map"].split(',');
      }

      if (this.urlparameters["league_tier"]) {
        this.playerrank = this.urlparameters["league_tier"]
          .split(',')
          .map(tierName => {
              const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
              const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
              return tier?.code;
          });
      }

      if (this.urlparameters["hero_league_tier"]) {
        this.herorank = this.urlparameters["hero_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }

      if (this.urlparameters["role_league_tier"]) {
        this.rolerank = this.urlparameters["role_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }

      if (this.urlparameters["map_league_tier"]) {
        this.maprank = this.urlparameters["map_league_tier"]
        .split(',')
        .map(tierName => {
            const capitalizedTierName = tierName.charAt(0).toUpperCase() + tierName.slice(1);
            const tier = this.filters.rank_tiers.find(tier => tier.name === capitalizedTierName);
            return tier?.code;
        });
      }


      if (this.urlparameters["build_type"]) {
        this.talentbuildtype = this.urlparameters["build_type"];
      }

      if (this.urlparameters["mirror"]) {
        this.mirrormatch = this.urlparameters["mirror"];
      }

      if (this.urlparameters["rank_source"]) {
        this.ranksource = this.urlparameters["rank_source"];
      }

      if (this.isSLRank) {
        this.gametype = ['sl'];
      }

      if (this.urlparameters["sl_rank"] && this.isSLRank) {
        this.slrank = this.urlparameters["sl_rank"].split(',');
      }

      if (this.urlparameters["group_size"]) {
        this.groupsize = this.urlparameters["group_size"].split(',');
      }
    },
  }
}
</script>