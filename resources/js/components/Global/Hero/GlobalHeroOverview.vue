<template>
  <div>
    <player-page-top v-if="!bodyonly">
      <template #heading>
        <page-heading scope="Global" :heading="$heroName(inputhero)" :subheading="$t('Hero overview')" :portrait-desktop-only="true">
          <hero-image-wrapper :hero="inputhero" size="heading" :includehover="false"></hero-image-wrapper>
          <template #headingText>
            <hero-heading-select :heroes="heroes" :value="inputhero.id" textclass="" @hero-changed="changeHero"></hero-heading-select>
          </template>
          <!-- Back to every hero, as on the hero pages. On desktop it hangs above the name without taking height, so the
               heading still ends level with the filter card -->
          <template #aboveHeading>
            <a href="/Global/Hero" class="inline-flex max-md:flex max-md:w-fit max-md:mx-auto max-md:mb-1 md:absolute md:-translate-y-full items-center text-sm font-normal text-lteal link-back">{{ $t('All heroes') }}</a>
          </template>
        </page-heading>
      </template>
      <filters
        :onFilter="filterData"
        :filters="filters"
        :isLoading="isLoading || toploading"
        :gametypeinput="gametype"
        :gametypedefault="gametypedefault"
        :timeframetypeinput="timeframetype"
        :timeframeinput="timeframe"
        :regioninput="region"
        :herolevelinput="herolevel"
        :gamemapinput="gamemap"
        :playerrankinput="playerrank"
        :herorankinput="herorank"
        :rolerankinput="rolerank"
        :maprankinput="maprank"
        :mirrormatchinput="mirrormatch"
        :ranksourceinput="ranksource"
        :slrankinput="slrank"
        :includetimeframe="true"
        :excludetimeframes="true"
        :includegametypefull="true"
        :includeregion="true"
        :includeherolevel="true"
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
        :includeranksource="true"
        :advancedfiltering="advancedfiltering"
        :slowfilterkeys="slowFilterKeys"
      ></filters>
    </player-page-top>


    <div v-if="data && patches.length" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
      <!-- /Global/Hero/DataVisualization: made-up numbers for design work -->
      <div v-if="sample" class="bg-surface-1 border-l-4 border-quest rounded-control px-6 py-4 text-subtext">
        Sample data: every number on this page is made up, for design work. The real page is /Global/Hero/{{ inputhero.name }}.
      </div>
      <panel-box>
        <div class="grid xl:grid-cols-2 gap-6">
          <panel-box :inner="true" :title="rangeLabel ? $t('Patches :range', { range: rangeLabel }) : $t('All-Time')" :subtitle="rangeLabel ? $t('Mirror matches excluded') : $t('Every patch since launch, mirror matches excluded')" link-text="Abilities & Talents" :link-href="'/Heroes/' + encodeURIComponent(inputhero.name)">
            <overview-stats :win-rate="allTime.win_rate" :stats="allTimeStats"></overview-stats>
          </panel-box>

          <panel-box :inner="true" :title="$t('Latest Patch')" :subtitle="currentLabel">
            <overview-stats :win-rate="current.win_rate" :stats="currentStats"></overview-stats>
          </panel-box>
        </div>
      </panel-box>

      <!-- Maps and matchups for these filters, each list linking to its full page -->
      <div class="grid xl:grid-cols-2 2xl:grid-cols-4 gap-6">
        <panel-box v-for="list in mapLists" :key="list.title" :title="$t(list.title)" link-text="Latest Maps" :link-href="'/Global/Hero/Maps/' + encodeURIComponent(inputhero.name)">
          <div class="flex flex-col gap-2">
            <div v-for="row in list.rows" :key="row.map.name" class="flex items-center gap-3 bg-surface-1 rounded-control px-3 py-2">
              <map-image-wrapper :map="row.map" size="row"></map-image-wrapper>
              <div class="flex-1 min-w-0 flex flex-col">
                <span class="font-semibold truncate">{{ $mapName(row.map) }}</span>
                <span class="text-xs text-subtext">{{ $t(':count games', { count: row.games_played.toLocaleString('en-US') }) }}</span>
              </div>
              <span :class="['font-semibold', row.win_rate >= 50 ? 'text-win' : 'text-loss']">{{ row.win_rate.toFixed(2) }}%</span>
            </div>
          </div>
        </panel-box>
        <panel-box v-for="list in matchupLists" :key="list.title" :title="$t(list.title)" link-text="Latest Matchups" :link-href="'/Global/Matchups/' + encodeURIComponent(inputhero.name)">
          <div class="flex flex-col gap-2">
            <div v-for="row in list.rows" :key="row.hero.id" class="flex items-center gap-3 bg-surface-1 rounded-control px-3 py-2">
              <hero-image-wrapper :hero="row.hero" size="row"></hero-image-wrapper>
              <div class="flex-1 min-w-0 flex flex-col">
                <span class="font-semibold truncate">{{ $heroName(row.hero) }}</span>
                <span class="text-xs text-subtext">{{ $t(':count games', { count: row.games_played.toLocaleString('en-US') }) }}</span>
              </div>
              <span :class="['font-semibold', row.win_rate >= 50 ? 'text-win' : 'text-loss']">{{ row.win_rate.toFixed(2) }}%</span>
            </div>
          </div>
        </panel-box>
      </div>

      <dynamic-banner-ad :patreon-user="patreonUser" :index="4" :mobile-override="false"></dynamic-banner-ad>

      <!-- Every patch, the latest on the right, a window at a time; the toggle picks what is charted -->
      <panel-box :title="$t(selectedChart.title)" :subtitle="rangeLabel ? $t('Patches :range, for the selected game types', { range: rangeLabel }) : $t('Every patch since launch, for the selected game types')">
        <template #right>
          <div :style="{ paddingRight: layoutPx(chartInset.right) }">
            <tab-button :small="true" :tabs="chartTabs" :ignoreclick="true" :overridedefaultside="chartStat" @tab-click="chartStat = $event"></tab-button>
          </div>
        </template>
        <div class="flex flex-wrap justify-end items-end gap-3" :style="{ paddingRight: layoutPx(chartInset.right) }">
          <tab-button :small="true" :tabs="groupingTabs" :ignoreclick="true" :overridedefaultside="grouping" @tab-click="setGrouping"></tab-button>
          <span class="inline-flex items-center gap-2">
            <span class="text-sm text-subtext">{{ $t('Patches') }}</span>
            <tab-button :small="true" :tabs="zoomTabs" :key="zoomTabs.map(tab => tab.text).join()" :ignoreclick="true" :overridedefaultside="zoom" @tab-click="setZoom"></tab-button>
          </span>
          <div class="w-[9rem]">
            <single-select-filter :key="minGames" :values="minGamesOptions" :text="laptop ? 'Min. Games' : 'Minimum Games'" :compact="true" :nosearch="true" :defaultValue="String(minGames)" @input-changed="setMinGames"></single-select-filter>
          </div>
        </div>
        <div class="relative text-sm">
          <line-chart :key="chartStat" :data="chartPatches" :visible-count="windowSize" :end-index="patchEnd" :aspect-ratio="3.1" :gridded="true" :dataAttribute="'value'" :y-min="chartFloor" :y-max="chartCeiling" :markers="stageMarkers" top-attribute="games_played" :top-label="$t('Games')" :tooltip-label="$t(selectedChart.label)" :point-radius="3" :point-hover-radius="5" :percent="true" :title="selectedChart.title" @pan="patchWindowEnd = $event" @plot-inset="chartInset = $event"></line-chart>
          <template v-for="row in ['top-1', 'bottom-0']" :key="row">
            <button v-if="patchEnd > windowSize" type="button" :class="['absolute left-0 text-subtext hover:text-white', row]" :aria-label="$t('Older patches')" @click="shiftPatches(-1)"><basil-icon name="arrow-small" class="rotate-180"></basil-icon></button>
            <button v-if="patchEnd < groups.length" type="button" :class="['absolute right-0 text-subtext hover:text-white', row]" :aria-label="$t('Newer patches')" @click="shiftPatches(1)"><basil-icon name="arrow-small"></basil-icon></button>
          </template>
        </div>
        <!-- Drag either handle to zoom into a stretch of patches, as on the MMR graph -->
        <div v-if="groups.length > 1" class="flex flex-col gap-2" :style="{ paddingLeft: layoutPx(chartInset.left), paddingRight: layoutPx(chartInset.right) }">
          <range-slider v-model="sliderRange" :min="0" :max="groups.length - 1"></range-slider>
          <div class="flex items-center justify-between gap-4 text-sm text-subtext">
            <span>{{ groups[sliderRange[0]].x_label }}</span>
            <button v-if="isZoomed" type="button" class="text-white hover:underline" @click="resetZoom">{{ $t('Reset zoom') }}</button>
            <span>{{ groups[sliderRange[1]].x_label }}</span>
          </div>
        </div>
      </panel-box>

      <!-- Average stats: the latest patch against all time; the picked stat is charted per patch -->
      <panel-box :title="$t('Average Stats')" :subtitle="rangeLabel ? $t('Per game over patches :range. Pick a stat to see it per patch.', { range: rangeLabel }) : $t('Per game over every patch. Pick a stat to see it per patch.')">
        <template #right>
          <column-chooser :stats="stats" :note="$t('Pick a tile to chart it per patch')" @apply="applyStats"></column-chooser>
        </template>
        <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-5 gap-3">
          <button v-for="stat in averageStats" :key="stat.key" type="button" @click="selectedStat = stat.key"
            :class="['flex flex-col gap-1 p-4 rounded-control text-left transition-colors min-w-0', selectedStat === stat.key ? 'bg-surface-2 ring-2 ring-inset ring-teal' : 'bg-surface-1 hover:bg-surface-2']">
            <span class="text-sm text-subtext truncate">{{ $t(stat.label) }}</span>
            <span class="text-xl font-semibold text-header">{{ formatStat(stat.key, stat.allTime) }}</span>
          </button>
        </div>
        <div class="flex flex-wrap justify-end items-end gap-3" :style="{ paddingRight: layoutPx(statInset.right) }">
          <tab-button :small="true" :tabs="groupingTabs" :ignoreclick="true" :overridedefaultside="grouping" @tab-click="setGrouping"></tab-button>
          <span class="inline-flex items-center gap-2">
            <span class="text-sm text-subtext">{{ $t('Patches') }}</span>
            <tab-button :small="true" :tabs="zoomTabs" :key="zoomTabs.map(tab => tab.text).join()" :ignoreclick="true" :overridedefaultside="zoom" @tab-click="setZoom"></tab-button>
          </span>
          <div class="w-[9rem]">
            <single-select-filter :key="minGames" :values="minGamesOptions" :text="laptop ? 'Min. Games' : 'Minimum Games'" :compact="true" :nosearch="true" :defaultValue="String(minGames)" @input-changed="setMinGames"></single-select-filter>
          </div>
        </div>
        <div class="relative text-sm">
          <line-chart :key="selectedStat" :data="statPatches" :markers="stageMarkers" :visible-count="windowSize" :end-index="patchEnd" :aspect-ratio="3.6" :gridded="true" :dataAttribute="'value'" :tooltip-label="$t(selectedStatLabel)" :point-radius="3" :point-hover-radius="5" :title="selectedStatLabel" @pan="patchWindowEnd = $event" @plot-inset="statInset = $event"></line-chart>
          <button v-if="patchEnd > windowSize" type="button" class="absolute left-0 bottom-0 text-subtext hover:text-white" :aria-label="$t('Older patches')" @click="shiftPatches(-1)"><basil-icon name="arrow-small" class="rotate-180"></basil-icon></button>
          <button v-if="patchEnd < groups.length" type="button" class="absolute right-0 bottom-0 text-subtext hover:text-white" :aria-label="$t('Newer patches')" @click="shiftPatches(1)"><basil-icon name="arrow-small"></basil-icon></button>
        </div>
        <!-- Drag either handle to zoom into a stretch of patches, as on the MMR graph -->
        <div v-if="groups.length > 1" class="flex flex-col gap-2" :style="{ paddingLeft: layoutPx(statInset.left), paddingRight: layoutPx(statInset.right) }">
          <range-slider v-model="sliderRange" :min="0" :max="groups.length - 1"></range-slider>
          <div class="flex items-center justify-between gap-4 text-sm text-subtext">
            <span>{{ groups[sliderRange[0]].x_label }}</span>
            <button v-if="isZoomed" type="button" class="text-white hover:underline" @click="resetZoom">{{ $t('Reset zoom') }}</button>
            <span>{{ groups[sliderRange[1]].x_label }}</span>
          </div>
        </div>
      </panel-box>

      <!-- Best and worst patches with at least 500 games -->
      <div class="grid xl:grid-cols-2 gap-6">
        <panel-box v-for="list in patchLists" :key="list.title" :title="$t(list.title)" :subtitle="$t('Patches with at least :games games', { games: '500' })">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th class="text-left">{{ $t('Patch') }}</th>
                <th class="text-center">{{ $t('Win Rate') }}</th>
                <th class="text-center">{{ $t('Change') }}</th>
                <th class="text-center">{{ $t('Games') }}</th>
              </tr>
            </thead>
            <tbody class="text-center">
              <tr v-for="patch in list.patches" :key="patch.version">
                <td class="text-left font-semibold">{{ patch.version }}</td>
                <!-- Phones: just the number, as the Matchups pages do -->
                <td><stat-bar class="max-md:hidden" :value="patch.win_rate.toFixed(2)" suffix="%" :color="$winRateColor(patch.win_rate)"></stat-bar><span class="md:hidden font-semibold text-header tabular-nums">{{ patch.win_rate.toFixed(2) }}%</span></td>
                <td :class="['whitespace-nowrap', patch.change > 0 ? 'text-win' : patch.change < 0 ? 'text-loss' : 'text-subtext']">
                  <template v-if="patch.change === null">-</template>
                  <template v-else-if="patch.change > 0">&#9650; +{{ patch.change.toFixed(2) }}</template>
                  <template v-else>&#9660; {{ patch.change.toFixed(2) }}</template>
                </td>
                <td>{{ patch.games_played.toLocaleString('en-US') }}</td>
              </tr>
            </tbody>
          </table>
        </panel-box>
      </div>

      <!-- Draft order, party size and top builds: the latest patch against all time -->
      <dynamic-banner-ad :patreon-user="patreonUser" :index="5" :mobile-override="false"></dynamic-banner-ad>

      <div class="grid xl:grid-cols-2 gap-6">
        <panel-box :title="$t('Pick & ban order')" :subtitle="$t('How often :hero is picked or banned at each draft slot, and how the team does afterwards.', { hero: $heroName(inputhero) })" link-text="Latest Draft" :link-href="'/Global/Draft/' + encodeURIComponent(inputhero.name)">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th class="text-left">{{ $t('Pick order') }}</th>
                <th class="text-center">{{ $t('Pick / ban rate at position') }}</th>
                <th class="text-center">{{ $t('Games') }}</th>
                <th class="text-center">{{ $t('Team win rate') }}</th>
              </tr>
            </thead>
            <tbody class="text-center">
              <template v-for="phase in draftPhases" :key="phase.label">
                <tr>
                  <td colspan="4" class="px-4 pt-4 pb-2 text-left text-xs font-bold uppercase tracking-wider text-subtext">{{ $t(phase.label) }}</td>
                </tr>
                <tr v-for="row in phase.rows" :key="row.label">
                  <td class="text-left">
                    <span :class="['flex items-center gap-2 border-l-2 pl-2', row.ban ? 'border-red' : 'border-teal']">
                      <span :class="['px-1.5 py-0.5 rounded-[0.25rem] text-2xs font-bold uppercase', row.ban ? 'bg-red/20 text-lred' : 'bg-teal/20 text-lteal']">{{ row.ban ? $t('Ban') : $t('Pick') }}</span>
                      <span class="font-semibold">{{ $t(row.ban ? 'Ban :number' : 'Pick :number', { number: row.number }) }}</span>
                    </span>
                  </td>
                  <td><stat-bar :value="maxSlotRate ? (row.rate / maxSlotRate) * 100 : 0" :display-text="row.rate.toFixed(2)" suffix="%" :color="row.ban ? 'red' : 'teal'"></stat-bar></td>
                  <td class="tabular-nums">{{ row.games.toLocaleString('en-US') }}</td>
                  <td :class="['font-semibold tabular-nums', row.win_rate > 50 ? 'text-win' : '']">{{ percent(row.win_rate) }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </panel-box>

        <!-- Party size with the top builds under it, beside the taller draft table -->
        <div class="flex flex-col gap-6 min-w-0">
          <panel-box :title="$t('Party Size')" :subtitle="$t('Win rate by the size of the party playing :hero', { hero: $heroName(inputhero) })" link-text="Latest Party Size" :link-href="'/Global/Party?hero=' + encodeURIComponent(inputhero.name)">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="text-left">{{ $t('Party') }}</th>
                  <th class="text-center">{{ $t('Games') }}</th>
                  <th class="text-center">{{ $t('Win Rate') }}</th>
                </tr>
              </thead>
              <tbody class="text-center">
                <tr v-for="row in partySizes" :key="row.party_size">
                  <td class="text-left font-semibold whitespace-nowrap">{{ $t(row.label) }}</td>
                  <td class="tabular-nums">{{ row.all_games.toLocaleString('en-US') }}</td>
                  <td><template v-if="row.all_time !== null"><stat-bar class="max-md:hidden" :value="row.all_time.toFixed(2)" suffix="%" :color="$winRateColor(row.all_time)"></stat-bar><span class="md:hidden font-semibold text-header tabular-nums">{{ row.all_time.toFixed(2) }}%</span></template><template v-else>-</template></td>
                </tr>
              </tbody>
            </table>
          </panel-box>

          <!-- The most played builds since launch, or in the picked timeframe -->
          <panel-box class="flex-1" :title="$t('Top Builds')" :subtitle="rangeLabel ? $t('The most played builds in patches :range', { range: rangeLabel }) : $t('The most played builds since launch')">
            <!-- The checkbox and the link side by side on the right, as the player Talents page groups its header controls -->
            <template #right>
              <div class="flex flex-wrap items-center gap-4">
                <column-info>
                  <div>
                    <p class="font-bold">{{ $t('Win chance') }}</p>
                    <p>{{ $t('Win Chance is our calculated probability that a full talent build leads to a win, from level 1 through level 20. It is not a simple win rate. Because many games end before level 20, we infer what build a player was heading toward from the talents they did pick, and factor in both games that reached level 20 and games that did not.') }}</p>
                    <a href="/FAQ#win-chance" class="inline-flex items-center mt-2 link-more">{{ $t('Read more in the FAQ') }}</a>
                  </div>
                </column-info>
                <!-- Builds using talents no longer in the game: hidden unless asked for, as on the player Talents page -->
                <label class="flex items-center gap-2 text-sm text-subtext cursor-pointer">
                  <input v-model="showOldTalents" type="checkbox" class="form-checkbox">{{ $t('Show old talents') }}
                </label>
                <a class="text-header whitespace-nowrap link-more" :href="'/Global/Talents/' + encodeURIComponent(inputhero.name)">{{ $t('Latest Talents') }}</a>
              </div>
            </template>
            <!-- Phones: a card per build, as on the Talents page, its talents, numbers and copy button stacked -->
            <div v-if="topBuilds.length" class="md:hidden flex flex-col gap-2">
              <div v-for="(build, index) in topBuilds" :key="index" class="rounded-control bg-surface-3 p-3 flex flex-col gap-3 min-w-0">
                <div ref="mobiletalents" class="min-w-0 overflow-clip"><build-code :build="build" :hero="inputhero" show="talents" align="start" :popup-hoverable="false"></build-code></div>
                <div class="flex flex-wrap items-end gap-x-8 gap-y-2 text-sm">
                  <span class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Games') }}</span><span class="font-semibold tabular-nums">{{ build.games_played.toLocaleString('en-US') }}</span></span>
                  <span class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Win chance') }}</span><span class="font-semibold tabular-nums">{{ build.win_rate !== null ? build.win_rate.toFixed(2) + '%' : '-' }}</span></span>
                  <build-code v-if="!build.removed" class="ml-auto" :build="build" :hero="inputhero" show="code" align="end" :copy-only="true"></build-code>
                </div>
              </div>
            </div>
            <table v-if="topBuilds.length" class="w-full rounded-table max-md:hidden">
              <thead>
                <tr>
                  <th class="text-left">{{ $t('Build') }}</th>
                  <th class="text-center">{{ $t('Games') }}</th>
                  <th class="text-center whitespace-nowrap">
                    {{ $t('Win chance') }}
                  </th>
                  <th><span class="sr-only">{{ $t('Copy build') }}</span></th>
                </tr>
              </thead>
              <tbody class="text-center">
                <tr v-for="(build, index) in topBuilds" :key="index">
                  <td><build-code :build="build" :hero="inputhero" show="talents" align="start"></build-code></td>
                  <td class="tabular-nums">{{ build.games_played.toLocaleString('en-US') }}</td>
                  <td><stat-bar v-if="build.win_rate !== null" class="min-w-[9rem]" :value="build.win_rate.toFixed(2)" suffix="%" :color="$winRateColor(build.win_rate)"></stat-bar><template v-else>-</template></td>
                  <td><build-code v-if="!build.removed" :build="build" :hero="inputhero" show="code" align="center" :copy-only="true"></build-code></td>
                </tr>
              </tbody>
            </table>
          </panel-box>
        </div>
      </div>
    </div>
    <!-- The page's layout in grey while it loads, the message on the first card's tab -->
    <div v-else-if="isLoading" class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
      <panel-box class="relative md:!rounded-tl-none">
        <loading-component :compact="true" :tab="true" :textoverride="true">{{ $t('Loading hero stats...') }}</loading-component>
        <div class="grid xl:grid-cols-2 gap-6">
          <panel-box :inner="true" title="All-Time" subtitle="Every patch since launch, mirror matches excluded" link-text="Abilities & Talents" :skeleton="true">
            <overview-stats :loading="true" :count="6"></overview-stats>
          </panel-box>
          <panel-box :inner="true" title="Latest Patch" :subtitle="$t('Patch :patch', { patch: '2.55.3.94176' })" :skeleton="true">
            <overview-stats :loading="true" :count="6"></overview-stats>
          </panel-box>
        </div>
      </panel-box>

      <div class="grid xl:grid-cols-2 2xl:grid-cols-4 gap-6">
        <panel-box v-for="card in [[$t('Best Maps'), 'Latest Maps'], [$t('Worst Maps'), 'Latest Maps'], [$t('Teammates'), 'Latest Matchups'], [$t('Opponents'), 'Latest Matchups']]" :key="card[0]" :title="card[0]" :link-text="card[1]" :skeleton="true">
          <div class="flex flex-col gap-2">
            <skeleton-box v-for="row in 5" :key="row" class="h-[4.25rem] rounded-control"></skeleton-box>
          </div>
        </panel-box>
      </div>

      <panel-box :title="$t('Win Rate Per Patch')" subtitle="Every patch since launch, for the selected game types" :skeleton="true">
        <template #right>
          <skeleton-box class="h-9 w-80 max-w-full rounded-control"></skeleton-box>
        </template>
        <skeleton-box class="aspect-[3.1] max-md:aspect-[1.2] rounded-control"></skeleton-box>
      </panel-box>

      <panel-box title="Average Stats" subtitle="Per game over every patch. Pick a stat to see it per patch." :skeleton="true">
        <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-5 gap-3">
          <skeleton-box v-for="tile in 10" :key="tile" class="h-[4.5rem] rounded-control"></skeleton-box>
        </div>
        <skeleton-box class="aspect-[3.6] max-md:aspect-[1.2] rounded-control"></skeleton-box>
      </panel-box>

      <div class="grid xl:grid-cols-2 gap-6">
        <panel-box v-for="title in [$t('Best Patches'), $t('Worst Patches')]" :key="title" :title="title" :subtitle="$t('Patches with at least :games games', { games: '500' })" :skeleton="true">
          <table-skeleton :bare="true" :rows="5" :columns="['name', 'bar', 'stat', 'stat']"></table-skeleton>
        </panel-box>
      </div>

      <div class="grid xl:grid-cols-2 gap-6">
        <panel-box title="Pick & ban order" :subtitle="$t('How often :hero is picked or banned at each draft slot, and how the team does afterwards.', { hero: $heroName(inputhero) })" link-text="Latest Draft" :skeleton="true">
          <table-skeleton :bare="true" :rows="16" :columns="['pill', 'bar', 'stat', 'stat']"></table-skeleton>
        </panel-box>
        <div class="flex flex-col gap-6 min-w-0">
          <panel-box title="Party Size" :subtitle="$t('Win rate by the size of the party playing :hero', { hero: $heroName(inputhero) })" :skeleton="true">
            <table-skeleton :bare="true" :rows="5" :columns="['name', 'stat', 'bar', 'stat']"></table-skeleton>
          </panel-box>
          <panel-box class="flex-1" title="Top Builds" subtitle="The most played builds since launch" link-text="Latest Talents" :skeleton="true">
            <table-skeleton :bare="true" :rows="5" :columns="['talents', 'stat', 'bar', 'copy']"></table-skeleton>
          </panel-box>
        </div>
      </div>
    </div>
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <div v-else-if="data" class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-6">
      <panel-box>
        <p class="text-subtext">{{ $t('No games for :hero in these filters.', { hero: $heroName(inputhero) }) }}</p>
      </panel-box>
    </div>
  </div>
</template>

<script>
import { layoutMedia, layoutPx } from '../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import { formatDuration } from '../../../utils/formatDuration';
import { scaleTableToFit } from '../../../utils/scaleTable';

// Every per-game average the player Heroes page offers. game_length and combined_healing are worked out from other sums.
const STATS = [
  ['assists', 'Avg Assists'],
  ['clutch_heals', 'Avg Clutch Heals'],
  ['creep_damage', 'Avg Creep Damage'],
  ['damage_taken', 'Avg Damage Taken'],
  ['deaths', 'Avg Deaths'],
  ['escapes', 'Avg Escapes'],
  ['experience_contribution', 'Avg Experience Contribution'],
  ['first_to_ten', 'Avg First to Ten'],
  ['game_length', 'Avg Game Length'],
  ['healing', 'Avg Healing'],
  ['hero_damage', 'Avg Hero Damage'],
  ['highest_kill_streak', 'Avg Highest Kill Streak'],
  ['kills', 'Avg Kills'],
  ['merc_camp_captures', 'Avg Merc Camp Captures'],
  ['minion_damage', 'Avg Minion Damage'],
  ['multikill', 'Avg Multikill'],
  ['outnumbered_deaths', 'Avg Outnumbered Deaths'],
  ['physical_damage', 'Avg Physical Damage'],
  ['protection_allies', 'Avg Protection Allies'],
  ['regen_globes', 'Avg Regen Globes'],
  ['rooting_enemies', 'Avg Rooting Enemies'],
  ['self_healing', 'Avg Self Healing'],
  ['siege_damage', 'Avg Siege Damage'],
  ['silencing_enemies', 'Avg Silencing Enemies'],
  ['spell_damage', 'Avg Spell Damage'],
  ['structure_damage', 'Avg Structure Damage'],
  ['stunning_enemies', 'Avg Stunning Enemies'],
  ['summon_damage', 'Avg Summon Damage'],
  ['takedowns', 'Avg Takedowns'],
  ['teamfight_damage_taken', 'Avg Teamfight Damage Taken'],
  ['teamfight_escapes', 'Avg Teamfight Escapes'],
  ['teamfight_healing', 'Avg Teamfight Healing'],
  ['teamfight_hero_damage', 'Avg Teamfight Hero Damage'],
  ['time_cc_enemy_heroes', 'Avg Time CC Enemy Heroes'],
  ['time_on_fire', 'Avg Time on Fire'],
  ['time_spent_dead', 'Avg Time Spent Dead'],
  ['town_kills', 'Avg Town Kills'],
  ['vengeance', 'Avg Vengeance'],
  ['watch_tower_captures', 'Avg Watch Tower Captures'],
  ['combined_healing', 'Avg Total Healing'],
].map(([key, label]) => ({ key, label }));

const DEFAULT_STATS = ['kills', 'deaths', 'assists', 'hero_damage', 'siege_damage', 'healing', 'damage_taken', 'experience_contribution', 'time_spent_dead', 'game_length'];
const DURATION_STATS = ['game_length', 'time_spent_dead', 'time_cc_enemy_heroes', 'time_on_fire'];

// What the per-patch chart can show; their names are in chartNames
const CHART_STATS = [{ key: 'win_rate' }, { key: 'pick_rate' }, { key: 'ban_rate' }, { key: 'popularity' }];

// The draft's four phases and their pick_numbers, as on the Draft page
const DRAFT_PHASES = [
  { label: 'First ban phase', slots: [[0, 'Ban', 1], [1, 'Ban', 2], [2, 'Ban', 3], [3, 'Ban', 4]] },
  { label: 'First pick phase', slots: [[4, 'Pick', 1], [5, 'Pick', 2], [6, 'Pick', 3], [7, 'Pick', 4], [8, 'Pick', 5]] },
  { label: 'Second ban phase', slots: [[9, 'Ban', 5], [10, 'Ban', 6]] },
  { label: 'Second pick phase', slots: [[11, 'Pick', 6], [12, 'Pick', 7], [13, 'Pick', 8], [14, 'Pick', 9], [15, 'Pick', 10]] },
];

// The first build of the beta and of the live game, from the first and last games seen on each early patch (the
// closed beta began January 13, 2015; launch was June 2, 2015, with its build out the day before), and of 2.0, the
// first 2.x version (April 25, 2017, as on the Activity graph). Everything before the beta is the technical alpha.
const STAGES = [
  { build: '33684', text: 'Beta' },
  { build: '35702', text: 'Launch' },
  { build: '52860', text: '2.0' },
];

// The Party page's names for each party size
const PARTY_LABELS = { 1: 'Solo', 2: 'Duo', 3: 'Trio', 4: 'Quad', 5: '5-Stack' };

// Best and worst patches need this many games; Teammates and Opponents this many, as on the Matchups page
const MIN_PATCH_GAMES = 500;
const MIN_MATCHUP_GAMES = 40;

// The per-patch charts' Minimum Games choices; 0 is All
const CHART_MIN_GAMES = [0, 10, 100, 500, 1000, 5000, 10000];
import globalPage from '../../../utils/globalPage';

export default {
  name: 'GlobalHeroOverview',
  mixins: [globalPage],
  props: {
    inputhero: Object,
    heroes: Array,
    filters: { type: Object, required: true },
    gametypedefault: Array,
    advancedfiltering: Boolean,
    patreonUser: Boolean,
    urlparameters: Object,
    // Made-up numbers in the endpoint's shape (/Global/Hero/DataVisualization); shown instead of fetching
    sample: { type: Object, default: null },
  },
  data() {
    return {
      region: null,
      // No timeframe is every patch since launch; one narrows every card to it
      timeframetype: 'major',
      timeframe: [],
      // The saved Multi-Select Game Type (Storm League for guests); the sample shows every game type
      gametype: this.sample
        ? (this.filters.game_types_full || []).map(gameType => gameType.code)
        : (this.gametypedefault || []).filter(Boolean).length ? this.gametypedefault.filter(Boolean) : ['sl'],
      // /Global/Hero's filters; any of them reads every game instead of the per-patch totals, so it's slower
      herolevel: null,
      gamemap: null,
      playerrank: null,
      herorank: null,
      rolerank: null,
      maprank: null,
      mirrormatch: 0,
      groupsize: [],
      ranksource: 'hp',
      slrank: null,
      slowFilterKeys: ['Map', 'HP Player Rank', 'HP Hero Rank', 'HP Role Rank', 'HP Map Rank', 'Hero Level', 'Group Size', 'Mirror Matches', 'Rank Source', 'SL Rank'],
      data: null,
      isLoading: false,
      loadError: null,
      selectedStat: 'kills',
      // What the per-patch chart shows: win_rate or one of the rates
      chartStat: 'win_rate',
      // Top Builds hides builds with removed talents unless ticked, as on the player Talents page
      showOldTalents: false,
      // The column chooser's list; the ticked ones show as tiles
      stats: STATS.map(stat => ({ name: stat.label, value: stat.key, selected: DEFAULT_STATS.includes(stat.key) })),
      // Index after the right-most patch shown; null = the latest
      patchWindowEnd: null,
      // How far the per-patch charts are zoomed out: 1, 2 or 4 times the usual window, or 'all' patches
      zoom: 1,
      // Patches in view picked with the zoom bar; null while the zoom buttons decide
      customWidth: null,
      // What a point on the per-patch charts is: a major patch (2.49), a major sub patch (2.49.0) or each build
      // (minor, 2.49.0.88210), as the site's timeframe types
      grouping: 'major_grouped',
      // Points on the per-patch charts with fewer games than this are left out
      minGames: 0,
      // How far each per-patch chart's plot sits in from its edges, so the controls line up with the plot
      chartInset: { left: 0, right: 0 },
      statInset: { left: 0, right: 0 },
      phone: layoutMedia('(max-width: 767px)').matches,
      // Up to 1666 the Minimum Games label is shortened to Min. Games, so the chart's controls stay on one line
      laptop: layoutMedia('(max-width: 1666px)').matches,
    };
  },
  computed: {
    // With a timeframe picked, its first and last patch ("2.55.0 – 2.57.1") for the cards that otherwise say all-time
    rangeLabel() {
      const patches = this.data?.patches || [];
      if (!this.timeframe.length || !patches.length) {
        return null;
      }
      const first = patches[0].x_label;
      const last = patches[patches.length - 1].x_label;
      return first === last ? first : `${first} – ${last}`;
    },
    // Every patch the hero was played on, oldest first
    patches() {
      return this.data?.patches || [];
    },
    // The patches added together at the chosen grouping, oldest first, with their rates worked out again
    allGroups() {
      const keyOf = patch => {
        if (this.grouping === 'minor') {
          return patch.version;
        }
        return this.grouping === 'major' ? patch.x_label.split('.').slice(0, 2).join('.') : patch.x_label;
      };
      const groups = new Map();
      this.patches.forEach((patch, index) => {
        const key = keyOf(patch);
        if (!groups.has(key)) {
          // A group is dated by its first build; first and last are its builds' places in patches, so a zoomed
          // stretch can be found again at another grouping
          groups.set(key, { version: key, x_label: key, date: patch.date, first: index, last: index, builds: [], games_played: 0, scored_games: 0, wins: 0, bans: 0, replays: 0, replays_with_bans: 0, game_time: 0, first_to_ten_games: 0, sums: {} });
        }
        const group = groups.get(key);
        group.last = index;
        ['games_played', 'wins', 'bans', 'replays', 'replays_with_bans', 'game_time', 'first_to_ten_games'].forEach(field => { group[field] += patch[field]; });
        group.scored_games += this.scoredGames(patch);
        group.builds.push(patch.version.split('.').pop());
        Object.entries(patch.sums).forEach(([stat, value]) => { group.sums[stat] = (group.sums[stat] || 0) + value; });
      });
      let previous = null;
      return [...groups.values()].map(group => {
        const pickRate = group.replays ? group.games_played / group.replays * 100 : 0;
        const banRate = group.replays_with_bans ? group.bans / group.replays_with_bans * 100 : 0;
        const winRate = group.games_played ? group.wins / group.games_played * 100 : 0;
        const result = {
          ...group,
          win_rate: Math.round(winRate * 100) / 100,
          pick_rate: Math.round(pickRate * 100) / 100,
          ban_rate: Math.round(banRate * 100) / 100,
          popularity: Math.round((pickRate + banRate) * 100) / 100,
          change: previous ? Math.round((winRate - previous) * 100) / 100 : null,
        };
        previous = winRate;
        return result;
      });
    },
    // What the per-patch charts show: the groups with at least the chosen number of games
    groups() {
      return this.allGroups.filter(group => group.games_played >= this.minGames);
    },
    minGamesOptions() {
      return CHART_MIN_GAMES.map(count => (count
        ? { code: String(count), name: String(count), label: count.toLocaleString('en-US') }
        : { code: '0', name: 'All' }));
    },
    // Dashed lines on the per-patch charts where the beta and the live game begin, on whichever point holds that build
    stageMarkers() {
      const text = { Beta: this.$t('Beta'), Launch: this.$t('Launch'), '2.0': '2.0' };
      return STAGES
        .map(stage => ({ group: this.groups.find(group => group.builds.includes(stage.build)), text: text[stage.text] }))
        .filter(stage => stage.group)
        .map(stage => ({ label: stage.group.x_label, text: stage.text }));
    },
    groupingTabs() {
      return [{ key: 'major', text: this.$t('Major Patch') }, { key: 'major_grouped', text: this.$t('Major Sub Patch') }, { key: 'minor', text: this.$t('Minor Patch') }];
    },
    latest() {
      return this.patches[this.patches.length - 1];
    },
    // The chart starts 5 points under its lowest patch, down to a multiple of 5, and ends 10 points over
    // its highest, up to a multiple of 5
    chartFloor() {
      if (!this.chartPatches.length) {
        return 0;
      }
      return Math.max(0, Math.floor((Math.min(...this.chartPatches.map(patch => patch.value)) - 5) / 5) * 5);
    },
    chartCeiling() {
      if (!this.chartPatches.length) {
        return 100;
      }
      return Math.min(100, Math.ceil((Math.max(...this.chartPatches.map(patch => patch.value)) + 10) / 5) * 5);
    },
    allTime() {
      const wins = this.patches.reduce((sum, patch) => sum + patch.wins, 0);
      const games = this.patches.reduce((sum, patch) => sum + patch.games_played, 0);
      return { wins, losses: games - wins, games, win_rate: games ? wins / games * 100 : 0 };
    },
    allTimeStats() {
      const qualifying = this.qualifyingPatches;
      const best = qualifying.length ? qualifying.reduce((a, b) => (b.win_rate > a.win_rate ? b : a)) : null;
      const worst = qualifying.length ? qualifying.reduce((a, b) => (b.win_rate < a.win_rate ? b : a)) : null;
      return [
        { label: 'Games', value: this.allTime.games.toLocaleString('en-US') },
        { label: 'Patches', value: this.allGroups.length.toLocaleString('en-US') },
        { label: 'Wins', value: this.allTime.wins.toLocaleString('en-US') },
        { label: 'Losses', value: this.allTime.losses.toLocaleString('en-US') },
        { label: this.$t('Best Patch'), value: best ? `${best.x_label} (${best.win_rate.toFixed(2)}%)` : '-' },
        { label: this.$t('Worst Patch'), value: worst ? `${worst.x_label} (${worst.win_rate.toFixed(2)}%)` : '-' },
      ];
    },
    current() {
      return this.latest;
    },
    currentLabel() {
      return this.$t('Patch :patch', { patch: this.latest.version });
    },
    currentStats() {
      const latest = this.latest;
      return [
        { label: 'Games', value: latest.games_played.toLocaleString('en-US') },
        { label: 'Win Rate Change', value: latest.change === null ? '-' : (latest.change > 0 ? '+' : '') + latest.change.toFixed(2) },
        { label: 'Pick Rate', value: latest.pick_rate.toFixed(2) + '%' },
        { label: 'Ban Rate', value: latest.ban_rate.toFixed(2) + '%' },
        { label: 'Popularity', value: latest.popularity.toFixed(2) + '%' },
        { label: 'Influence', value: latest.influence.toLocaleString('en-US') },
      ];
    },
    chartNames() {
      return {
        win_rate: { label: this.$t('Win Rate'), title: this.$t('Win Rate Per Patch') },
        pick_rate: { label: this.$t('Pick Rate'), title: this.$t('Pick Rate Per Patch') },
        ban_rate: { label: this.$t('Ban Rate'), title: this.$t('Ban Rate Per Patch') },
        popularity: { label: this.$t('Popularity'), title: this.$t('Popularity Per Patch') },
      };
    },
    chartTabs() {
      return CHART_STATS.map(stat => ({ key: stat.key, text: this.chartNames[stat.key].label }));
    },
    selectedChart() {
      return { key: this.chartStat, ...this.chartNames[this.chartStat] };
    },
    chartPatches() {
      return this.groups.map(patch => ({ x_label: patch.x_label, x_date: patch.date, games_played: patch.games_played, value: patch[this.chartStat] }));
    },
    draftPhases() {
      const bySlot = Object.fromEntries((this.data?.draft || []).map(row => [row.pick_number, row]));
      return DRAFT_PHASES.map(phase => ({
        label: phase.label,
        rows: phase.slots.map(([pickNumber, kind, number]) => {
          const row = bySlot[pickNumber];
          return { label: kind + number, ban: kind === 'Ban', number, rate: row ? row.all_time_rate : 0, win_rate: row ? row.all_time : null, games: row?.all_games ?? 0 };
        }),
      }));
    },
    maxSlotRate() {
      return Math.max(0, ...this.draftPhases.flatMap(phase => phase.rows.map(row => row.rate)));
    },
    partySizes() {
      return (this.data?.party || []).map(row => ({ ...row, label: PARTY_LABELS[row.party_size] }));
    },
    topBuilds() {
      return (this.data?.builds?.all || []).filter(build => this.showOldTalents || !build.removed).slice(0, 5);
    },
    // Each stat's per-game average on every patch
    statHistory() {
      return Object.fromEntries(STATS.map(stat => [stat.key, this.groups.map(patch => this.average(stat.key, patch))]));
    },
    // The ticked stats, in the list's order, on the latest patch and over every patch
    averageStats() {
      const totals = { games_played: this.allTime.games, scored_games: 0, game_time: 0, first_to_ten_games: 0, sums: {} };
      this.patches.forEach(patch => {
        totals.game_time += patch.game_time;
        totals.first_to_ten_games += patch.first_to_ten_games;
        totals.scored_games += this.scoredGames(patch);
        Object.entries(patch.sums).forEach(([key, value]) => { totals.sums[key] = (totals.sums[key] || 0) + value; });
      });
      return STATS
        .filter(stat => this.stats.find(item => item.value === stat.key).selected)
        .map(stat => ({ ...stat, current: this.average(stat.key, this.latest), allTime: this.average(stat.key, totals) }));
    },
    selectedStatLabel() {
      return STATS.find(stat => stat.key === this.selectedStat).label;
    },
    statPatches() {
      return this.groups.map((patch, index) => {
        const value = this.statHistory[this.selectedStat][index];
        return { x_label: patch.x_label, x_date: patch.date, value: value === null ? null : Math.round(value * 100) / 100 };
      });
    },
    qualifyingPatches() {
      return this.allGroups.filter(patch => patch.games_played >= MIN_PATCH_GAMES);
    },
    patchLists() {
      const sorted = this.qualifyingPatches.slice().sort((a, b) => b.win_rate - a.win_rate);
      return [
        { title: this.$t('Best Patches'), patches: sorted.slice(0, 5) },
        { title: this.$t('Worst Patches'), patches: sorted.slice(-5).reverse() },
      ];
    },
    mapLists() {
      const rows = (this.data?.maps || []).slice().sort((a, b) => b.win_rate - a.win_rate);
      return [
        { title: this.$t('Best Maps'), rows: rows.slice(0, 5) },
        { title: this.$t('Worst Maps'), rows: rows.slice(-5).reverse() },
      ];
    },
    // The hero's win rate with each teammate and against each opponent, over every patch
    matchupLists() {
      const heroes = Object.fromEntries(this.heroes.map(hero => [hero.id, hero]));
      const side = key => (this.data?.matchups?.[key] || [])
        .filter(row => heroes[row.hero_id] && row.games_played >= MIN_MATCHUP_GAMES)
        .map(row => ({ hero: heroes[row.hero_id], games_played: row.games_played, win_rate: row.win_rate }))
        .sort((a, b) => b.win_rate - a.win_rate);
      return [
        { title: this.$t('Teammates'), rows: side('ally').slice(0, 5) },
        { title: this.$t('Opponents'), rows: side('enemy').slice(-5).reverse() },
      ];
    },
    // Patches in view: the grouping's base times the zoom, or all of them
    windowSize() {
      if (this.customWidth) {
        return this.customWidth;
      }
      return this.zoom === 'all' ? Math.max(this.zoomBase, this.groups.length) : this.zoomBase * this.zoom;
    },
    // Patches in view before zooming out; fewer for major patches, which have far fewer points; half on phones
    zoomBase() {
      const base = { major: 8, major_grouped: 16, minor: 24 }[this.grouping];
      return this.phone ? Math.max(4, base / 2) : base;
    },
    zoomTabs() {
      return [1, 2, 4].map(times => ({ key: times, text: String(this.zoomBase * times) })).concat({ key: 'all', text: 'All' });
    },
    patchEnd() {
      return this.patchWindowEnd ?? this.groups.length;
    },
    // The zoom bar's handles: the first and last patch in view. Setting them sets the window, and no zoom button is lit
    sliderRange: {
      get() {
        const end = Math.min(this.patchEnd, this.groups.length) - 1;
        return [Math.max(0, end - this.windowSize + 1), end];
      },
      set([start, end]) {
        this.customWidth = Math.max(2, end - start + 1);
        this.patchWindowEnd = Math.max(end, start + 1) + 1;
        this.zoom = null;
      },
    },
    isZoomed() {
      return this.windowSize < this.groups.length;
    },
  },
  created() {
    if (this.sample) {
      this.data = this.sample;
      return;
    }
    this.startFilters();
    this.getData();
  },
  mounted() {
    this.fitMobileTalents();
    this.phoneQuery = layoutMedia('(max-width: 767px)');
    this.onPhoneChange = (event) => { this.phone = event.matches; };
    this.phoneQuery.addEventListener('change', this.onPhoneChange);
    this.laptopQuery = layoutMedia('(max-width: 1666px)');
    this.onLaptopChange = (event) => { this.laptop = event.matches; };
    this.laptopQuery.addEventListener('change', this.onLaptopChange);
  },
  updated() {
    this.fitMobileTalents();
  },
  beforeUnmount() {
    this.phoneQuery?.removeEventListener('change', this.onPhoneChange);
    this.laptopQuery?.removeEventListener('change', this.onLaptopChange);
    this.cancelTokenSource?.cancel('Request canceled');
  },
  methods: {
    layoutPx,
    // The page has no filters in its address, but the board passes them that way, by the names of the pages that do
    boardQuery() {
      const ranks = codes => codes?.map(code => this.filters.rank_tiers.find(tier => tier.code == code)?.name).filter(Boolean);
      const values = {
        timeframe_type: this.timeframetype,
        timeframe: this.timeframe,
        game_type: this.gametype,
        region: this.region,
        hero_level: this.herolevel,
        game_map: this.gamemap,
        league_tier: ranks(this.playerrank),
        hero_league_tier: ranks(this.herorank),
        role_league_tier: ranks(this.rolerank),
        map_league_tier: ranks(this.maprank),
        group_size: this.groupsize,
        rank_source: this.ranksource,
        sl_rank: this.slrank,
        mirror: this.mirrormatch,
      };
      return '?' + Object.entries(values).filter(([, value]) => value && String(value)).map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&');
    },
    startFilters() {
      if (!this.onBoard || !this.urlparameters) {
        return;
      }
      const value = key => this.urlparameters[key] || null;
      const list = key => value(key)?.split(',') || null;
      const ranks = key => list(key)?.map(name => this.filters.rank_tiers.find(tier => tier.name === name)?.code).filter(Boolean) || null;
      this.timeframetype = value('timeframe_type') || this.timeframetype;
      this.timeframe = list('timeframe') || this.timeframe;
      this.gametype = list('game_type') || this.gametype;
      this.region = list('region');
      this.herolevel = list('hero_level');
      this.gamemap = list('game_map');
      this.playerrank = ranks('league_tier');
      this.herorank = ranks('hero_league_tier');
      this.rolerank = ranks('role_league_tier');
      this.maprank = ranks('map_league_tier');
      this.groupsize = list('group_size') || [];
      this.ranksource = value('rank_source') || 'hp';
      this.slrank = list('sl_rank');
      this.mirrormatch = value('mirror') || 0;
    },
    reload() {
      this.getData();
    },
    // On the narrowest phones a build's talents are wider than its card; shrink that row to fit, as the Talents page does
    fitMobileTalents() {
      this.$nextTick(() => {
        if (!layoutMedia('(max-width: 767px)').matches) return;
        (this.$refs.mobiletalents || []).forEach(box => scaleTableToFit(box.firstElementChild, box));
      });
    },
    async getData() {
      if (this.noLoad) {
        return;
      }
      this.cancelTokenSource?.cancel('Request canceled');
      const source = this.$axios.CancelToken.source();
      // Kept out of data(): Vue would wrap it in a proxy, and the "still the latest request?" check below would
      // never match, leaving the page loading
      this.cancelTokenSource = source;
      this.isLoading = true;
      this.loadError = null;
      this.data = null;
      this.patchWindowEnd = null;
      this.customWidth = null;

      try {
        const isSLRank = this.ranksource === 'sl';
        const response = await this.pagePost('/api/v2/global/hero/overview', {
          hero: this.inputhero.name,
          game_type: this.gametype,
          region: this.region,
          timeframe_type: this.timeframe.length ? this.timeframetype : null,
          timeframe: this.timeframe.length ? this.timeframe : null,
          hero_level: this.herolevel,
          game_map: this.gamemap,
          league_tier: this.playerrank,
          hero_league_tier: this.herorank,
          role_league_tier: this.rolerank,
          map_league_tier: this.maprank,
          mirror: this.mirrormatch,
          groupsize: this.groupsize,
          rank_source: isSLRank ? 'sl' : null,
          sl_rank: isSLRank ? this.slrank : null,
        }, {
          cancelToken: source.token,
        });
        if (response.data.status == 'failure to validate inputs') {
          throw new Error('Failure to validate inputs');
        }
        this.data = response.data;
      } catch (error) {
        if (this.$axios.isCancel(error)) {
          return;
        }
        this.loadError = this.$loadError(error, () => this.getData());
      }
      if (toRaw(this.cancelTokenSource) === source) {
        this.cancelTokenSource = null;
        this.isLoading = false;
      }
    },
    changeHero(heroId) {
      const hero = this.heroes.find(item => item.id == heroId);
      if (hero && this.toponly) {
        this.$emit('pick', { hero: hero.name });
      } else if (hero && this.boardPick) {
        this.boardPick({ hero: hero.name });
      } else if (hero) {
        window.location.href = this.sample
          ? `/Global/Hero/DataVisualization?hero=${encodeURIComponent(hero.name)}`
          : `/Global/Hero/${encodeURIComponent(hero.name)}`;
      }
    },
    filterData(filteredData) {
      this.region = filteredData.multi.Regions ? Array.from(filteredData.multi.Regions) : null;
      this.gametype = filteredData.multi['Game Type'] ? Array.from(filteredData.multi['Game Type']) : this.gametype;
      this.timeframetype = filteredData.single['Timeframe Type'] || this.timeframetype;
      this.timeframe = filteredData.multi.Timeframes ? Array.from(filteredData.multi.Timeframes) : [];
      this.herolevel = filteredData.multi['Hero Level'] ? Array.from(filteredData.multi['Hero Level']) : null;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;
      this.playerrank = filteredData.multi['HP Player Rank'] ? Array.from(filteredData.multi['HP Player Rank']) : null;
      this.herorank = filteredData.multi['HP Hero Rank'] ? Array.from(filteredData.multi['HP Hero Rank']) : null;
      this.rolerank = filteredData.multi['HP Role Rank'] ? Array.from(filteredData.multi['HP Role Rank']) : null;
      this.maprank = filteredData.multi['HP Map Rank'] ? Array.from(filteredData.multi['HP Map Rank']) : null;
      this.mirrormatch = filteredData.single['Mirror Matches'] ? filteredData.single['Mirror Matches'] : this.mirrormatch;
      this.groupsize = filteredData.multi['Group Size'] ? Array.from(filteredData.multi['Group Size']) : [];
      this.ranksource = filteredData.single['Rank Source'] ? filteredData.single['Rank Source'] : 'hp';
      this.slrank = this.ranksource === 'sl' && filteredData.multi['SL Rank'] ? Array.from(filteredData.multi['SL Rank']) : null;
      if (this.toponly) {
        this.pageUrl(this.boardQuery());
      } else if (!this.sample) {
        this.getData();
      }
    },
    // Regrouping and a new minimum keep the same stretch of time in view
    setGrouping(grouping) {
      const span = this.viewSpan();
      this.grouping = grouping;
      this.restoreSpan(span);
    },
    setMinGames(eventPayload) {
      const span = this.viewSpan();
      this.minGames = Number(eventPayload.value) || 0;
      this.restoreSpan(span);
    },
    // The first and last build in view
    viewSpan() {
      if (!this.groups.length) {
        return null;
      }
      const [start, end] = this.sliderRange;
      return { from: this.groups[start].first, to: this.groups[end].last, newest: this.patchWindowEnd == null };
    },
    // A slider stretch comes back as the same builds; with a zoom button lit, the button's count of patches
    // ends on the same build
    restoreSpan(span) {
      if (!span || !this.groups.length) {
        this.setZoom(this.zoom ?? 1);
        return;
      }
      const end = Math.max(0, this.groups.findLastIndex(group => group.first <= span.to));
      if (this.zoom == null) {
        const start = this.groups.findIndex(group => group.last >= span.from);
        this.sliderRange = [start < 0 || start > end ? end : start, end];
        return;
      }
      this.customWidth = null;
      this.patchWindowEnd = span.newest ? null : Math.min(this.groups.length, Math.max(Math.min(this.windowSize, this.groups.length), end + 1));
    },
    // Zooming keeps the newest patch in view
    setZoom(zoom) {
      this.zoom = zoom;
      this.patchWindowEnd = null;
      this.customWidth = null;
    },
    // Back to every patch, as on the MMR graph
    resetZoom() {
      this.setZoom('all');
    },
    shiftPatches(step) {
      const length = this.groups.length;
      this.patchWindowEnd = Math.min(length, Math.max(Math.min(this.windowSize, length), this.patchEnd + step));
    },
    // A stat's per-game average from one patch's sums, or every patch's
    // Game length is always known; the score stats only over games with score data, null (a gap in the chart) without
    average(key, patch) {
      if (key === 'game_length') {
        return patch.games_played ? patch.game_time / patch.games_played : null;
      }
      // Only over the games that tracked it
      if (key === 'first_to_ten') {
        return patch.first_to_ten_games ? (patch.sums.first_to_ten || 0) / patch.first_to_ten_games : null;
      }
      const games = this.scoredGames(patch);
      if (!games) {
        return null;
      }
      if (key === 'combined_healing') {
        return ((patch.sums.healing || 0) + (patch.sums.self_healing || 0)) / games;
      }
      return (patch.sums[key] || 0) / games;
    },
    // Replays from some early patches (late 2015) have no score data, so every stat sum is 0; those games don't count
    // towards the averages
    scoredGames(patch) {
      if (patch.scored_games !== undefined) {
        return patch.scored_games;
      }
      return ['hero_damage', 'experience_contribution', 'damage_taken'].some(stat => patch.sums[stat] > 0) ? patch.games_played : 0;
    },
    percent(value) {
      return value === null || value === undefined ? '-' : value.toFixed(2) + '%';
    },
    applyStats(values) {
      this.stats.forEach(stat => { stat.selected = values.includes(stat.value); });
      if (!values.includes(this.selectedStat) && values.length) {
        this.selectedStat = this.averageStats[0].key;
      }
    },
    formatStat(key, value) {
      if (value === null) {
        return '-';
      }
      if (DURATION_STATS.includes(key)) {
        return formatDuration(value);
      }
      return value >= 1000 ? Math.round(value).toLocaleString('en-US') : value.toFixed(2);
    },
  },
};
</script>
