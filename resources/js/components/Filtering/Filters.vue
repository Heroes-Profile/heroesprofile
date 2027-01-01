<template>
  <div :class="compact ? 'px-4' : 'max-w-[120rem] mx-auto md:px-8 mb-6'">
    <button v-if="!compact" class="md:hidden p-2 bg-blue w-full" @click="showMobile">{{ $t('Show Filters') }}</button>
    <div v-show="compact || showNav" :class="compact ? 'bg-lighten rounded p-3' : 'bg-surface md:rounded-panel p-4 md:p-6 max-md:fixed max-md:inset-0 max-md:z-[54] max-md:h-[100dvh] max-md:overflow-y-auto max-md:flex max-md:flex-col'">
      <button v-if="!compact" class="md:hidden ml-auto text-2xl min-w-[2.75rem] min-h-[2.75rem]" :aria-label="$t('Close filters')" @click="showMobile">x</button>
      <!-- Laid out by layoutFilterRow: one line when everything fits, otherwise the fewest rows with the boxes spread evenly, Filter last -->
      <div ref="mainrow" :class="compact ? 'flex flex-wrap items-end gap-3' : 'filter-row'">
        <div :class="compact ? 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] flex-1 basis-[50rem] gap-2 min-w-0' : 'contents'">
          <!-- A page's own pickers (esports seasons, divisions, teams, ...): { text, values, defaultValue, show } -->
          <template v-for="extra in extrafilters" :key="extra.text">
            <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="extra.show !== false"
              :values="extra.values"
              :text="extra.text"
              :defaultValue="extra.defaultValue"
              @input-changed="handleExtraChange"
            ></single-select-filter>
          </template>
          <!--Hero or Role -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeherorole"
            :values="filters.hero_role" 
            :text="'Hero or Role'" 
            @input-changed="handleInputChange"
            :defaultValue="'Hero'"
          ></single-select-filter>

          <!-- Leaderboard -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="leaderboardfiltertype"
            :values="filters.leaderboard_type" 
            :text="'Leaderboard Type'"
            :class="leaderboardOrder('Leaderboard Type')"
            @input-changed="handleInputChange" 
            :defaultValue="leaderboardtypeinput || 'Player'"
            :disabledeselectfilters="disabledeselectfilters"
          ></single-select-filter>

          <!--<single-select-filter v-if="includecharttype" :values="filters.chart_type" :text="'Chart Type'" @input-changed="handleInputChange" :defaultValue="'Account Level'"></single-select-filter>-->

          <!-- Timeframes: builds under their major and sub patch. What's ticked decides the timeframe type sent. -->
          <!-- Remounted on a rank source switch so a dropped pre-in-game timeframe isn't left selected -->
          <!-- Wide enough to show a whole build number -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includetimeframe" class="md:!min-w-[17rem]"
            :key="rankSourceSL ? 'timeframes-sl' : 'timeframes-hp'"
            :groupby="timeframeGroupOf"
            :maxgroups="timeframeMaxGroups"
            :selectall="true"
            :grouplimittext="$t('Only 2 major patches of data can be picked at a time unless you log in with Battle.net. Picking this one deselects the first major patch you picked.')"
            :groupswaptext="patch => $t('Only 2 major patches of data can be picked at a time unless you log in with Battle.net. Picking this one deselects :patch, the first major patch you picked.', { patch })"
            :selectalllimittext="$t('Only 2 major patches of data can be picked at a time unless you log in with Battle.net. Select All picks 2: any you already picked, then the newest.')"
            :headings="timeframeHeadingsOf"
            :values="timeframes"
            :text="'Timeframes'"
            :optional="excludetimeframes"
            :defaultValue="timeframeDefault"
            :selectedlabel="timeframe.join(', ')"
            @input-changed="handleInputChange"
            infolink="/FAQ#patch-history"
          ></multi-select-filter>

          <!-- Current Game Type Multiselect-->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludegametype"
            :values="globalGameTypes" 
            :text="'Game Type'" :nosearch="true" 
            @input-changed="handleInputChange" 
            :defaultValue="gametype"
          ></multi-select-filter>

          <!-- All Game Types Multiselect -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includegametypefull" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
            :values="filters.game_types_full" 
            :text="'Game Type'" :nosearch="true" 
            @input-changed="handleInputChange" 
            :defaultValue="gametype"
          ></multi-select-filter>

          <!-- Esports leagues searched as well as the site's replays (Replay Search); none picked, none searched -->
          <multi-select-filter :compact="compact" placeholder="None" v-bind="autoApplyBindings" v-if="includeesports"
            :values="filters.esports || []"
            :text="'Esports'" :nosearch="true"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <!-- All Game Types Multiselect -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includegametypefullcustom"
            :values="filters.game_types_full_add_custom" 
            :text="'Game Type'" :nosearch="true" 
            @input-changed="handleInputChange" 
            :defaultValue="gametype"
          ></multi-select-filter>

          

          <!-- Group Size, shown as Party Size (the site's name for it); the key stays Group Size -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludegroupsize && !groupsizeadvanced && !groupsizemulti" :fit="true"
            :values="filters.group_size"
            :text="'Group Size'" :label="'Party Size'"
            :class="leaderboardOrder('Group Size')"
            @input-changed="handleInputChange"
            :defaultValue="modifiedGroupSizeDefaultValue"
            :disabledeselectfilters="disabledeselectfilters"
          ></single-select-filter>

          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludegroupsize && !groupsizeadvanced && groupsizemulti" :fit="true"
            :values="groupSizeOptions"
            :text="'Group Size'" :nosearch="true" :label="'Party Size'"
            :class="leaderboardOrder('Group Size')"
            @input-changed="handleInputChange"
            :defaultValue="modifiedGroupSizeDefaultValue"
          ></multi-select-filter>

          <!-- Leaderboard Game Type Excluding UD -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includesinglegametypeleaderboard && selectedSingleFilters['Leaderboard Type'] != 'SL Rank'"
            :values="leaderboardGameTypes" 
            :text="'Game Type'" 
            :class="leaderboardOrder('Game Type')"
            @input-changed="handleInputChange" 
            :defaultValue="gametype[0]"
            :disabledeselectfilters="disabledeselectfilters"
          ></single-select-filter>

          <!-- Current Game Type Single -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includesinglegametype"
            :values="filters.game_types" 
            :text="'Game Type'" 
            @input-changed="handleInputChange" 
            :defaultValue="gametype[0]"
          ></single-select-filter>


          <!-- All Game Type Single -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includesinglegametypefull"
            :values="filters.game_types_full"
            :text="'Game Type'"
            @input-changed="handleInputChange"
            :defaultValue="gametype[0]"
          ></single-select-filter>

          <!-- Type (Player / Hero / Role), after Game Type -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="playerheroroletype"
            :values="filters.type"
            :text="'Type'"
            @input-changed="handleInputChange"
            :defaultValue="playertypeinput || 'Player'"
          ></single-select-filter>

          <!-- Heroes Swap: the hero or role picked by Type (MMR) or Leaderboard Type; the leaderboard places it with order classes -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludeheroes && swapHeroesFilter"
            :values="filters.heroes"
            :text="'Heroes'"
            :class="leaderboardOrder('Heroes')"
            :defaultValue="hero"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Map Swap: the map picked by Type = Map (MMR) or Leaderboard Type -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="(playerheroroletype || leaderboardfiltertype) && swapMapFilter"
            :values="filters.game_maps"
            :text="'Map'"
            :class="leaderboardOrder('Map')"
            :defaultValue="selectedSingleFilters['Map']"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Role Swap -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincluderole && swapRolesFilter"
            :values="filters.role"
            :text="'Role'"
            :class="leaderboardOrder('Role')"
            :defaultValue="role"
            @input-changed="handleInputChange"
          ></single-select-filter>
          
          <!-- Regions Multiselect-->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeregion && !regionadvanced"
            :values="filters.regions" 
            :text="'Regions'" :nosearch="true" 
            :defaultValue="region"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <!-- Regions Single-->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includesingleregion"
            :values="filters.regions" 
            :text="'Region'"
            :class="leaderboardOrder('Region')"
            :defaultValue="region"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- SL Rank League -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="leaderboardfiltertype && selectedSingleFilters['Leaderboard Type'] == 'SL Rank' && filters.sl_leagues"
            :values="filters.sl_leagues"
            :text="'League'"
            :class="leaderboardOrder('League')"
            :defaultValue="leagueinput"
            @input-changed="handleInputChange"
          ></single-select-filter>




          <!-- Role, then Heroes; several of each where the page allows it -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="multiheroandrole && modifiedincluderole && !swapRolesFilter"
            :values="filters.role"
            :text="'Role'" :nosearch="true"
            :defaultValue="selectedMultiFilters['Role']"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="multiheroandrole && modifiedincludeheroes && !swapHeroesFilter"
            :values="filters.heroes"
            :text="'Heroes'"
            :defaultValue="selectedMultiFilters['Heroes']"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="!multiheroandrole && modifiedincluderole && !swapRolesFilter"
            :values="filters.role"
            :text="'Role'"
            :defaultValue="role"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Heroes -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="!multiheroandrole && modifiedincludeheroes && !swapHeroesFilter"
            :values="filters.heroes"
            :text="'Heroes'"
            :defaultValue="heroinput"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Season, then the dates: one group, so they wrap onto a new row together -->
          <div :class="!compact && includegamedaterange ? 'filter-group' : 'contents'">
          <!-- Season -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludeseason" ref="seasonfilter" :fit="true"
            :values="seasons" 
            :text="'Season'" 
            :class="leaderboardOrder('Season')"
            @input-changed="handleInputChange" 
            :defaultValue="defaultSeason"
            :disabledeselectfilters="disabledeselectfilters"
          ></single-select-filter>

          <!-- Match Prediction Seasons -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludematchpredictionseason" :fit="true"
            :values="this.filters.match_prediction_seasons" 
            :text="'Match Prediction Season'" 
            :class="leaderboardOrder('Match Prediction Season')"
            @input-changed="handleInputChange" 
            :defaultValue="defaultpredictionseason"
          ></single-select-filter>


          <!-- All Seasons -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeseasonwithall" :fit="true"
            :values="seasonsWithAll" 
            :text="'Season'" 
            @input-changed="handleInputChange" 
            :defaultValue="defaultSeason"
          ></single-select-filter>

          <!-- Seasons Multiselect -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includemultiseason"
            :values="seasons"
            :groupbyyear="true"
            :fit="true"
            :text="'Season'"
            :defaultValue="multiSeasonValue"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <!-- Game Date Range -->
          <date-range-filter v-if="includegamedaterange"
            :startDate="selectedStartDate"
            :endDate="selectedEndDate"
            @input-changed="handleDateRangeChange"
          ></date-range-filter>
          </div>

          <!-- Heroes Multiselect -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includemultihero"
            :values="filters.heroes"
            :text="'Heroes'"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <div v-if="includemultihero && selectedMultiFilters['Heroes'] && selectedMultiFilters['Heroes'].length > 1" class="flex flex-col text-sm font-medium p-2">
            <span>{{ $t('Heroes Match') }}</span>
            <tab-button :tab1text="$t('OR')" :tab2text="$t('AND')" :ignoreclick="true"
              @tab-click="(side) => handleInputChange({ field: 'Heroes Match', value: side === 'right' ? 'all' : 'any', type: 'single' })"
              :overridedefaultside="selectedSingleFilters['Heroes Match'] === 'all' ? 'right' : 'left'"
            ></tab-button>
          </div>


          <!-- Players -->
          <player-picker-filter v-if="includeplayerpicker"
            :text="'Players'"
            @input-changed="handleInputChange"
          ></player-picker-filter>

          <!-- Game Version Multiselect: builds under their major and sub patch, as Timeframes -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includegameversion" class="md:!min-w-[17rem]" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
            :headings="timeframeHeadingsOf"
            :values="filters.timeframes"
            :text="'Game Version'" :label="'Patch'"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <!-- Game Map Multiselect -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includegamemap"
            :values="filters.game_maps" 
            :text="'Map'" 
            :defaultValue="gamemap"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <!-- Game Map Single -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includesinglegamemap"
            :values="filters.game_maps" 
            :text="'Map'" 
            :defaultValue="gamemap ? gamemap[0] : null"
            @input-changed="handleInputChange"
          ></single-select-filter>


          <!-- Tier Single -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludetier && !tieradvanced"
            :values="filters.rank_tiers" 
            :text="'HP Rank'" 
            :label="tierFilterLabel"
            :class="leaderboardOrder('HP Rank')"
            :showrankinfo="true"
            :defaultValue="tierrank"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Player Rank; with includeranksource, an HP | In-Game switch picks HP tiers or in-game SL ranks -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeplayerrank"
            :values="rankSourceSL ? filters.sl_leagues : filters.rank_tiers"
            :text="includeranksource ? $t('Player Rank') : $t('HP Player Rank')"
            :field="rankSourceSL ? 'SL Rank' : 'HP Player Rank'"
            :showrankinfo="true"
            :toggletabs="includeranksource ? ['HP', 'In-Game'] : null"
            :toggleside="rankSourceSL ? 'right' : 'left'"
            :defaultValue="playerRankDefault"
            @input-changed="handleInputChange"
            @toggle-click="(side) => handleInputChange({ field: 'Rank Source', value: side === 'right' ? 'sl' : 'hp', type: 'single' })"
          >
            <!-- Replaces the HP rank explanation while In-Game is on -->
            <div v-if="rankSourceSL">
              <p class="max-sm:text-xs">{{ $t(inGameRankInfo) }}</p>
            </div>
          </multi-select-filter>




          <!-- Minimum Games: in the advanced row on pages that have one -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeminimumgames && hideadvancedfilteringbutton"
            :values="filters.minimum_games" 
            :text="'Minimum Games'" 
            @input-changed="handleInputChange" 
            :defaultValue="modifiedminimumgamedefault"
          ></single-select-filter>



          <!--<single-select-filter v-if="modifiedincludeminimumaccountlevel" :values="filters.minimum_account_level" :text="'Min. Account Level'" @input-changed="handleInputChange" :defaultValue="'100'"></single-select-filter>-->
          <!--<single-select-filter v-if="modifiedincludexaxisincrements" :values="filters.x_axis_increments" :text="'X Axis Increments'" @input-changed="handleInputChange" :defaultValue="'25'"></single-select-filter>-->



          <!-- Game Date -->
          <div v-if="includegamedate" id="filter-label" class="relative">
            <div v-if="includegamedate" class="flex items-end  text-sm font-medium cursor-pointer p-2  transition-colors">
              <div class="flex flex-col"><span>{{ $t('From Date') }}</span>
              <input type="date" 
                v-model="selectedGameDate" 
                @input="handleGameDateChange"
                @blur="handleDateInputBlur"
                class="w-[12.5rem] h-[2.5rem] overflow-hidden hover:bg-teal border-solid border-[1px] border-white bg-blue p-2 text-white"
              ></div>
              <button class="h-[2.5rem] bg-blue p-2 border-r-[1px] border-t-[1px] border-b-[1px] hover:bg-teal" @click="resetGameDate()">X</button>
            </div>
          </div>

          <slot></slot>
        </div>
        <!-- The advanced filters toggle and Filter, one item of the row. The toggle is lit while they're open; the dot means
             an advanced filter is set while they're hidden -->
        <div v-if="!compact" :class="['filter-actions flex items-end gap-4 p-2', leaderboardOrder('Filter')]">
          <!-- Hovering the toggle says what it does and that advanced filters can be slow -->
          <icon-with-hover v-if="!hideadvancedfilteringbutton" class="shrink-0" popupsize="fit">
            <template #trigger>
              <button type="button" :class="['relative h-10 w-10 shrink-0 rounded transition-colors', toggleExtraFilters ? 'bg-teal text-white hover:bg-lteal' : 'bg-surface-3 text-subtext hover:text-white']" :aria-label="toggleButtonText" :aria-expanded="!!toggleExtraFilters" @click.stop="setAdvancedFilters(!toggleExtraFilters)">
                <i class="fas fa-sliders"></i>
                <span v-if="advancedFiltersApplied" class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-teal"></span>
              </button>
            </template>
            <p class="font-semibold text-white">{{ toggleButtonText }}</p>
            <p>{{ $t(advancedfiltersinfo || 'Advanced filters may take longer to run.') }}</p>
          </icon-with-hover>
          <!-- Loading: the disabled colours, reading Filtering. to Filtering.... over and over; the label swaps with the
               site's drop transition and each dot fades in -->
          <!-- The slow-filter warning sits on the button's top right corner, like the toggle's dot -->
          <div v-if="!autoapply" class="relative flex-1 min-w-[7.5rem]">
            <button :disabled="disabledFilter" :aria-busy="isLoading" @click="applyFilter" :class="['btn bg-blue enabled:hover:bg-[#425a8e] font-semibold h-10 w-full disabled:bg-[#223562] disabled:text-[#b7b7bb]']">
              <!-- Always as wide as Filtering...., so the button doesn't change size when it starts loading -->
              <span class="grid">
                <span class="btn-label invisible [grid-area:1/1]" aria-hidden="true">{{ $t('Filtering') }}....</span>
                <transition name="drop" mode="out-in">
                  <span v-if="isLoading" key="loading" class="btn-label [grid-area:1/1]">{{ $t('Filtering') }}<span v-for="dot in 4" :key="dot" :class="['transition-opacity duration-200 ease-out', dot <= loadingDots ? 'opacity-100' : 'opacity-0']">.</span></span>
                  <span v-else key="filter" class="btn-label [grid-area:1/1]">{{ $t('Filter') }}</span>
                </transition>
              </span>
            </button>
            <!-- Wide timeframes (more than 2 major patches, or 2 with Quick Match) are slow the first time; after that they're saved -->
            <icon-with-hover v-if="slowFilters" class="!absolute -top-2 -right-2 z-10" popupsize="fit">
              <template #trigger>
                <span class="w-5 h-5 rounded-full bg-surface-3 flex items-center justify-center text-yellow text-xs" :aria-label="$t('May take longer')"><i class="fas fa-triangle-exclamation"></i></span>
              </template>
              <p class="font-semibold text-white">{{ $t('May take longer') }}</p>
              <p>{{ $t('This much data can take up to a minute to load the first time. After that it\'s saved.') }}</p>
            </icon-with-hover>
          </div>
        </div>
        <button v-else-if="!autoapply" :disabled="disabledFilter" :aria-busy="isLoading" @click="applyFilter" :class="['btn bg-blue enabled:hover:bg-[#425a8e] px-5 h-10 disabled:bg-[#223562] disabled:text-[#b7b7bb]']">
          <!-- Always as wide as Filtering...., so the button doesn't change size when it starts loading -->
          <span class="grid">
            <span class="btn-label invisible [grid-area:1/1]" aria-hidden="true">{{ $t('Filtering') }}....</span>
            <transition name="drop" mode="out-in">
              <span v-if="isLoading" key="loading" class="btn-label [grid-area:1/1]">{{ $t('Filtering') }}<span v-for="dot in 4" :key="dot" :class="['transition-opacity duration-200 ease-out', dot <= loadingDots ? 'opacity-100' : 'opacity-0']">.</span></span>
              <span v-else key="filter" class="btn-label [grid-area:1/1]">{{ $t('Filter') }}</span>
            </transition>
          </span>
        </button>

        
      </div>
      <!-- Advanced filters: their own row under a divider, laid out like the row above (the toggle beside Filter hides them) -->
      <div v-if="toggleExtraFilters && hasAdvancedFilters" :class="compact ? 'mt-3' : 'relative border-t border-surface-3 mt-4 pt-4'">
        <div ref="advancedrow" :class="compact ? 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-2 items-end' : 'filter-row'">
          <!-- Team One Party -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeteamoneparty && toggleExtraFilters"
            :values="filters.party_combinations" 
            :text="'Team One Party'" 
            :defaultValue="teamoneparty"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Team Two Party -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeteamtwoparty && toggleExtraFilters"
            :values="filters.party_combinations" 
            :text="'Team Two Party'" 
            :defaultValue="teamtwoparty"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- Minimum Games -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeminimumgames && !hideadvancedfilteringbutton && toggleExtraFilters"
            :values="filters.minimum_games"
            :text="'Minimum Games'"
            @input-changed="handleInputChange"
            :defaultValue="modifiedminimumgamedefault"
          ></single-select-filter>

          <!-- Stat Type Filter -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="showStatTypeFilter"
            :values="filters.stat_filter"
            :text="'Stat Filter'"
            :defaultValue="statfilter"
            :disabled="statfilterdisabled"
            :key="'statfilter-' + statfilterdisabled"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <!-- A page's own advanced filter (Hero Stats' and Talents' Stats box) -->
          <slot name="advanced"></slot>

          <!-- Hero Level -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeherolevel && toggleExtraFilters && !rankSourceSL"
            :values="filters.hero_level" 
            :text="'Hero Level'" :nosearch="true" 
            :defaultValue="herolevel"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <!-- HP MMR ranges and rank tiers (advanced) -->
          <template v-if="includemmrranges && toggleExtraFilters">
            <number-range-filter v-for="mmrType in ['HP Player MMR', 'HP Hero MMR', 'HP Role MMR', 'HP Map MMR']" :key="mmrType" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
              :text="mmrType"
              @input-changed="handleInputChange"
            ></number-range-filter>
            <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
              :values="rankTiersByMmr"
              :text="'HP Player Rank'" :nosearch="true"
              :showrankinfo="true"
              @input-changed="handleInputChange"
            ></multi-select-filter>
            <!-- Hero tiers are per hero, so this needs heroes to look up -->
            <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null" v-if="selectedMultiFilters['Heroes'] && selectedMultiFilters['Heroes'].length"
              :values="rankTiersByMmr"
              :text="'HP Hero Rank'" :nosearch="true"
              :showrankinfo="true"
              @input-changed="handleInputChange"
            ></multi-select-filter>
            <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
              :values="rankTiersByMmr"
              :text="'HP Role Rank'" :nosearch="true"
              :showrankinfo="true"
              @input-changed="handleInputChange"
            ></multi-select-filter>
            <!-- Map tiers are per map: the chosen maps, or every map -->
            <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" :class="{ 'opacity-40 pointer-events-none': esportsearch }" :aria-disabled="esportsearch ? 'true' : null"
              :values="rankTiersByMmr"
              :text="'HP Map Rank'" :nosearch="true"
              :showrankinfo="true"
              @input-changed="handleInputChange"
            ></multi-select-filter>
          </template>
          <!-- Hero Rank -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeherorank && toggleExtraFilters && !rankSourceSL"
            :values="filters.rank_tiers" 
            :text="'HP Hero Rank'" :nosearch="true" 
            :showrankinfo="true"
            :defaultValue="herorank"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <!-- Role Rank -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includerolerank && toggleExtraFilters && !rankSourceSL"
            :values="filters.rank_tiers" 
            :text="'HP Role Rank'" :nosearch="true" 
            :showrankinfo="true"
            :defaultValue="rolerank"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <!-- Map Rank -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includemaprank && toggleExtraFilters && !rankSourceSL"
            :values="filters.rank_tiers"
            :text="'HP Map Rank'" :nosearch="true"
            :showrankinfo="true"
            :defaultValue="maprank"
            @input-changed="handleInputChange"
          ></multi-select-filter>
          <!-- Talent built Type -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includetalentbuildtype && toggleExtraFilters"
            :values="filters.talent_build_types" 
            :text="'Talent Build Type'" 
            @input-changed="handleInputChange" 
            :defaultValue="talentbuildtype"
          ></single-select-filter>
          <!-- Mirror -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includemirror && toggleExtraFilters"
            :values="filters.mirror" 
            :text="'Mirror Matches'" 
            @input-changed="handleInputChange" 
            :defaultValue="mirrormatch"
          ></single-select-filter>
          <!-- Wins or losses -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeresult && toggleExtraFilters"
            :values="filters.match_result"
            :text="'Result'"
            @input-changed="handleInputChange"
            :defaultValue="result"
          ></single-select-filter>
          <!-- Group Size (advanced, global pages) -->
          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludegroupsize && groupsizeadvanced && toggleExtraFilters && !groupsizemulti"
            :values="filters.group_size"
            :text="'Group Size'" :label="'Party Size'"
            @input-changed="handleInputChange"
            :defaultValue="modifiedGroupSizeDefaultValue"
            :disabledeselectfilters="disabledeselectfilters"
          ></single-select-filter>

          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludegroupsize && groupsizeadvanced && toggleExtraFilters && groupsizemulti"
            :values="groupSizeOptions"
            :text="'Group Size'" :label="'Party Size'"
            @input-changed="handleInputChange"
            :defaultValue="modifiedGroupSizeDefaultValue"
          ></multi-select-filter>
          <!-- Friend/Foe Battletag Search -->
          <!-- Wide enough for the box and Find Player side by side; on a narrow row it takes a row of its own -->
          <!-- Regions and HP Rank (advanced, the leaderboard) -->
          <multi-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="includeregion && regionadvanced && toggleExtraFilters"
            :values="filters.regions" 
            :text="'Regions'" :nosearch="true" 
            :defaultValue="region"
            @input-changed="handleInputChange"
          ></multi-select-filter>

          <single-select-filter :compact="compact" placeholder="All" v-bind="autoApplyBindings" v-if="modifiedincludetier && tieradvanced && toggleExtraFilters"
            :values="filters.rank_tiers" 
            :text="'HP Rank'" 
            :label="tierFilterLabel"
            :showrankinfo="true"
            :defaultValue="tierrank"
            @input-changed="handleInputChange"
          ></single-select-filter>

          <div v-if="matchhistorybattletagsearch && toggleExtraFilters" id="filter-label" class="filter-fill relative max-md:w-full !min-w-[min(100%,18rem)]">
            <div class="flex flex-col gap-1.5 text-sm font-medium text-subtext p-2">
              <span>{{ $t('Friend or Foe Player') }}</span>
              <!-- Find Player looks the name up (in this profile's region) before Filter can use it -->
              <div class="flex">
                <div class="relative flex-1 min-w-0">
                  <basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-subtext pointer-events-none"></basil-icon>
                  <input
                    type="text"
                    v-model="ffBattletag"
                    :placeholder="$t('Enter BattleTag')"
                    :class="['w-full h-[2.5rem] rounded-l !bg-surface-3 pl-9 text-white placeholder:text-subtext focus:outline-none', ffBlizzid ? 'pr-8' : 'pr-2']"
                    @input="ffBlizzid = null; ffSearchError = null"
                    @keydown.enter.prevent="findFfPlayer"
                  />
                  <basil-icon v-if="ffBlizzid" name="check" class="absolute right-3 top-1/2 -translate-y-1/2 text-lteal" :title="$t('Player chosen')"></basil-icon>
                </div>
                <button type="button" class="no-press-scale h-[2.5rem] shrink-0 rounded-r bg-blue hover:bg-lblue text-white font-semibold px-3 whitespace-nowrap" @click="findFfPlayer">{{ $t('Find Player') }}</button>
              </div>
              <!-- Under the box without adding to its height, so the row's boxes stay level -->
              <p v-if="ffSearchError" class="absolute left-2 top-full -mt-1 text-red text-xs whitespace-nowrap">{{ $t(ffSearchError) }}</p>
            </div>
          </div>
          <button v-if="compact && !hideadvancedfilteringbutton" type="button" class="inline-flex items-center justify-center gap-1.5 text-sm font-medium text-lteal hover:text-white whitespace-nowrap h-10" :aria-expanded="true" @click="setAdvancedFilters(false)">{{ toggleButtonText }}<basil-icon name="arrow-small" class="text-xs -rotate-90"></basil-icon></button>
        </div>
      </div>
      <div v-if="compact" class="flex max-md:mb-auto" :class="$slots['compact-footer'] ? 'justify-between items-start' : 'justify-end'">
        <div v-if="$slots['compact-footer']" class="mt-2"><slot name="compact-footer"></slot></div>
        <button type="button" :class="['inline-flex items-center gap-1.5 text-sm font-medium text-lteal hover:text-white mt-2']" v-if="!hideadvancedfilteringbutton && !(toggleExtraFilters && hasAdvancedFilters)" :aria-expanded="!!toggleExtraFilters" @click="setAdvancedFilters(!toggleExtraFilters)" >{{ toggleButtonText }}<basil-icon name="arrow-small" :class="['text-xs', toggleExtraFilters ? '-rotate-90' : 'rotate-90']"></basil-icon></button>
      </div>
    </div>

    <!-- Friend or foe matches: one is picked for you, several to choose from -->
    <modal-box v-if="ffSearchOpen" :title="$t('Find a friend or foe')" width="max-w-[56rem]" @close="ffSearchOpen = false">
      <p v-if="ffNoMatch" class="text-center text-subtext">{{ ffprofileblizzid ? $t('You have never played with or against anyone named :query.', { query: ffSearchQuery }) : $t('No player found for :query in this region.', { query: ffSearchQuery }) }}</p>
      <table-search v-else :key="ffSearchQuery + ffSearchRun" :query="ffSearchQuery" :results="ffSearchResults" :show-region="false" :picker="true" :show-together="!!ffprofileblizzid" @select="selectFfResult" @none="ffNoMatch = true"></table-search>
    </modal-box>
  </div>
</template>

<script>
  import Cookies from 'js-cookie';

  export default {
    name: 'Filters',
    components: {
    },
    props: {
      compact: { type: Boolean, default: false },
      isLoading: Boolean,
      timeframetypeinput: String,
      timeframeinput: Array,
      gametypeinput: Array,
      regioninput: Array,
      statfilterinput: String,
      herolevelinput: Array,
      heroinput: [Number, Array],
      roleinput: [String, Array],
      // The map for Type = Map, by name
      mapinput: String,
      gamemapinput: Array,
      playerrankinput: Array,
      herorankinput: Array,
      rolerankinput: Array,
      maprankinput: Array,
      talentbuildtypeinput: String,
      mirrormatchinput: {
        type: [String, Number]
      },
      resultinput: String,
      teamonepartyinput: String,
      teamtwopartyinput: String,
      includesingleregion: Boolean,
      includeherorole: Boolean,
      playerheroroletype: Boolean,
      leaderboardfiltertype: Boolean,
      includegroupsize: Boolean,
      groupsizeadvanced: Boolean,
      regionadvanced: Boolean,
      tieradvanced: Boolean,
      includecharttype: Boolean,
      includetimeframe: Boolean,
      includeseason: Boolean,
      includeregion: Boolean,
      includestatfilter: Boolean,
      includeherolevel: Boolean,
      includerole: Boolean,
      includehero: Boolean,
      includegametype: Boolean,
      includegametypefull: Boolean,
      includegametypefullcustom: Boolean,
      includesinglegametype: Boolean,
      includesinglegametypeleaderboard: Boolean,
      includegamemap: Boolean,
      includesinglegamemap: Boolean,
      includeplayerrank: Boolean,
      includeherorank: Boolean,
      includerolerank: Boolean,
      includemaprank: Boolean,
      includemirror: Boolean,
      includeresult: Boolean,
      includetalentbuildtype: Boolean,
      includeminimumgames: Boolean,
      includeteamoneparty: Boolean,
      includeteamtwoparty: Boolean,
      includeminimumaccountlevel: Boolean,
      includexaxisincrements: Boolean,
      includesinglegametypefull: Boolean,
      minimumseason: Number,
      // The first season with in-game ranks, where the SL Rank leaderboard's list starts
      slrankminimumseason: Number,
      includegamedate: Boolean,
      hideadvancedfilteringbutton: Boolean,
      advancedfiltersinfo: String,
      // Filters (by name) that make the page's query slow whenever they're set, shown with the same warning as wide timeframes
      slowfilterkeys: { type: Array, default: () => [] },
      includeseasonwithall: Boolean,
      includemultiseason: Boolean,
      includegamedaterange: Boolean,
      includemultihero: Boolean,
      // Role and Heroes as multi-selects; heroinput and roleinput are then arrays
      multiheroandrole: Boolean,
      // Replay Search's Esports filter; with a league picked only esports games are searched, and the
      // filters they don't have (game type, game version, HP MMR, ranks) are greyed
      includeesports: Boolean,
      includemmrranges: Boolean,
      includeplayerpicker: Boolean,
      includegameversion: Boolean,
      defaultseasons: Array,
      overrideGroupSizeRemoval: Boolean,
      includetier: Boolean,
      // The leaderboard groups Hero, Role and Map boards by Player Rank: no HP Rank filter there
      includeranksource: Boolean,
      filters: {
        type: Object,
        required: true
      },
      onFilter: {
        type: Function,
        required: true,
      },
      onFfSearching: {
        type: Function,
        default: null,
      },
      gametypedefault: Array,
      minimumgamesdefault: {
        type: [String, Number]
      },
      defaultSeason: [String, Number],
      defaultpredictionseason: [String, Number],
      defaultPredictionSeason: String,
      advancedfiltering: Boolean,
      groupSizeDefaultValue: [String, Array],
      groupsizemulti: Boolean,
      leaderboardtypeinput: String,
      // Player, Hero or Role for the playerheroroletype Type filter
      playertypeinput: String,
      leagueinput: String,
      ranksourceinput: String,
      slrankinput: Array,
      tierrankinput: [String, Number],
      rolerequired: Boolean,
      excludetimeframes: Boolean,
      // For pages with no game type picker, like esports
      excludegametype: Boolean,
      extrafilters: { type: Array, default: () => [] },
      // Called with each extrafilters change, for pickers that depend on each other
      onChange: Function,
      disablefilter: Boolean,
      disabledeselectfilters: Boolean,
      matchhistorybattletagsearch: Boolean,
      ffbattletaginput: String,
      ffblizzidinput: [String, Number],
      ffregioninput: [String, Number],
      // The profile being filtered: Find Player only finds people who played with or against it
      ffprofileblizzid: [String, Number],
      // Apply each change as its dropdown closes instead of with the Filter button
      autoapply: Boolean,
    },
    data(){
      return {
        // How many dots follow "Filtering" while the page loads: 1 to 4, round and round
        loadingDots: 1,
        lastAppliedFilters: null,
        timeframetype: String,
        timeframe: Array,
        gametype: Array,
        region: Array,
        herolevel: Array,
        hero: Number,
        role: String,
        gamemap: Array,
        playerrank: Array,
        // Set once: the Player Rank switch clears its own selection
        playerRankDefault: null,
        tierrank: String,
        herorank: Array,
        rolerank: Array,
        maprank: Array,
        talentbuildtype: String,
        mirrormatch: {
          type: [String, Number]
        },

        selectedSingleFilters: {},
        selectedMultiFilters: {},
        defaultGameType: [],

        modifiedincluderegion: null,
        modifiedincludeminimumaccountlevel: null,
        modifiedincludexaxisincrements: null,
        modifiedincludegametype: null,
        modifiedminimumgamedefault: null,
        modifiedincludeheroes: null,
        selectedGameDate: null,
        selectedStartDate: null,
        selectedEndDate: null,
        multiSeasonValue: [],
        toggleExtraFilters: null,
        modifiedincluderole: null,
        modifiedincludegroupsize: null,
        showNav: true,
        desktopView: true,
        defaultRoleModified: null,
        modifiedGroupSizeDefaultValue: null,
        teamoneparty: null,
        teamtwoparty: null,
        result: null,
        statfilterdisabled: false,
        swapHeroesFilter: false,
        swapRolesFilter: false,
        swapMapFilter: false,
        // Ticked builds; timeframetype and timeframe are their shortest form
        timeframeBuilds: [],
        // What the dropdown starts on; only set on load and on a rank source switch
        timeframeDefault: [],
        seasonvalue: null,
        modifiedincludetier: null,
        modifiedincludeseason: null,
        rankSourceSL: false,
        ffBattletag: null,
        ffBlizzid: null,
        ffRegion: null,
        // null while a search runs
        ffSearchResults: null,
        ffSearchError: null,
        ffSearchLoading: false,
        ffSearchOpen: false,
        ffSearchQuery: '',
        ffSearchRun: 0,
        ffNoMatch: false,
      }
    },
    created(){
      this.timeframetype = this.timeframetypeinput && this.timeframeinput ? this.timeframetypeinput : 'major_grouped';
      this.timeframe = this.timeframetypeinput && this.timeframeinput ? this.timeframeinput : this.getDefaultMinorBasedOnTimeframeType();
      this.timeframeBuilds = this.buildsOf(this.timeframetype, this.timeframe);
      this.timeframeDefault = this.timeframeBuilds;
      this.gametype = this.gametypeinput ? this.gametypeinput : this.gametypedefault;
      this.region = this.regioninput ? this.regioninput : null;
      this.statfilter = this.statfilterinput ? this.statfilterinput : this.defaultStatType;
      this.herolevel = this.herolevelinput ? this.herolevelinput : null;
      this.hero = this.heroinput ? this.heroinput : null;
      this.role = this.roleinput ? this.roleinput : null;
      this.gamemap = this.gamemapinput ? this.gamemapinput : null;
      this.playerrank = this.playerrankinput ? this.playerrankinput : null;
      this.herorank = this.herorankinput ? this.herorankinput : null;
      this.rolerank = this.rolerankinput ? this.rolerankinput : null;
      this.maprank = this.maprankinput ? this.maprankinput : null;
      this.talentbuildtype = this.talentbuildtypeinput ? this.talentbuildtypeinput : "Popular";
      this.teamoneparty = this.teamonepartyinput || null;
      this.teamtwoparty = this.teamtwopartyinput || null;
      this.result = this.resultinput || null;
      this.mirrormatch = this.mirrormatchinput ? this.mirrormatchinput : this.filters.mirror[0].code;

      this.selectedSingleFilters = {
      };

      this.selectedMultiFilters = {
      };

      this.modifiedincludeminimumaccountlevel = this.includeminimumaccountlevel;
      this.modifiedincludexaxisincrements = this.includexaxisincrements;
      this.modifiedincludegametype = this.includegametype;
      this.modifiedincludeheroes = this.includehero;

      // The options are strings ("100"), so a page passing 100 still shows it
      this.modifiedminimumgamedefault = String(this.minimumgamesdefault ? this.minimumgamesdefault : 0);

      this.selectedSingleFilters["Timeframe Type"] = this.timeframetype;
      this.selectedMultiFilters["Game Type"] = this.gametype;
      this.selectedMultiFilters["Timeframes"] = this.timeframe;
      this.toggleExtraFilters = this.advancedfiltering;

      this.modifiedincluderole = this.includerole
      this.modifiedincludegroupsize = this.includegroupsize;
      this.modifiedincludetier = this.includetier;
      this.modifiedincludeseason = this.includeseason;

      if(this.includemultiseason && this.defaultseasons){
        this.multiSeasonValue = [...this.defaultseasons];
        this.selectedMultiFilters["Season"] = [...this.defaultseasons];
      }

      if(this.groupSizeDefaultValue){
        this.modifiedGroupSizeDefaultValue = this.groupSizeDefaultValue;
      } else {
        this.modifiedGroupSizeDefaultValue = this.groupsizemulti ? [] : "Solo";
      }

      if(this.groupsizeadvanced && this.groupSizeFilters(this.groupSizeDefaultValue)){
        this.statfilter = 'win_rate';
        this.statfilterdisabled = true;
      }

      this.selectedSingleFilters["Stat Filter"] = this.statfilter;

      if(this.tierrankinput != null && this.tierrankinput !== ''){
        this.tierrank = this.tierrankinput;
      }

      if(this.leaderboardfiltertype && this.leaderboardtypeinput){
        this.initializeLeaderboardFilters();
      }

      if(this.playerheroroletype && this.playertypeinput){
        this.initializePlayerTypeFilters();
      }

      // URL values the dropdowns show, so the next Filter press sends them too
      if(this.multiheroandrole){
        this.selectedMultiFilters['Heroes'] = this.heroinput ? [...this.heroinput] : [];
        this.selectedMultiFilters['Role'] = this.roleinput ? [...this.roleinput] : [];
      }else if(this.heroinput && this.modifiedincludeheroes && !this.swapHeroesFilter){
        this.selectedSingleFilters['Heroes'] = this.heroinput;
      }
      if(!this.multiheroandrole && this.roleinput && this.modifiedincluderole && !this.swapRolesFilter){
        this.selectedSingleFilters['Role'] = this.roleinput;
      }
      if(this.teamonepartyinput && this.includeteamoneparty){
        this.selectedSingleFilters['Team One Party'] = this.teamonepartyinput;
      }
      if(this.teamtwopartyinput && this.includeteamtwoparty){
        this.selectedSingleFilters['Team Two Party'] = this.teamtwopartyinput;
      }

      if(this.includeranksource){
        this.selectedSingleFilters['Rank Source'] = this.ranksourceinput || 'hp';
        if(this.ranksourceinput === 'sl'){
          this.setRankSource('sl');
          if(this.slrankinput){
            this.selectedMultiFilters['SL Rank'] = this.slrankinput;
          }
        }
      }
      this.playerRankDefault = this.rankSourceSL ? this.slrankinput : this.playerrank;

      this.ffBattletag = this.ffbattletaginput || null;
      this.ffBlizzid = this.ffblizzidinput || null;
      this.ffRegion = this.ffregioninput || null;
      // A friend or foe from the URL lives in the advanced row, so it opens
      if(this.matchhistorybattletagsearch && this.ffBattletag){
        this.toggleExtraFilters = true;
      }

      // Hidden on mobile, shown on desktop. Media query, not innerWidth, so a page wider than the phone can't open it
      this.desktopView = !this.isMobileView();
      this.showNav = this.desktopView;

      window.addEventListener('resize', this.checkScreenWidth);
    },
    mounted() {
      // After the initial selections are in, so opening and closing a dropdown untouched doesn't reload
      this.$nextTick(() => { this.lastAppliedFilters = this.filterSnapshot(); });
      // GlobalRefreshNotice's Reload: the page loads its data again, now from the rebuilt cache
      window.addEventListener('global-data-reload', this.reloadData);
      if(!this.compact){
        this.watchFilterRows();
      }

      if(this.playerrankinput && !this.rankSourceSL){
        this.selectedMultiFilters["HP Player Rank"] = this.playerrankinput;
      }

      if(this.herorankinput){
        this.selectedMultiFilters["HP Hero Rank"] = this.herorankinput;
      }

      if(this.rolerankinput){
        this.selectedMultiFilters["HP Role Rank"] = this.rolerankinput;
      }

      if(this.maprankinput){
        this.selectedMultiFilters["HP Map Rank"] = this.maprankinput;
      }

      if(this.regioninput){
        this.selectedMultiFilters["Regions"] = this.regioninput;
      }

      if(this.gamemapinput && this.includesinglegamemap){
        this.selectedSingleFilters["Map"] = this.gamemapinput[0];
      }else if(this.gamemapinput){
        this.selectedMultiFilters["Map"] = this.gamemapinput;
      }

      if(this.herolevelinput){
        this.selectedMultiFilters["Hero Level"] = this.herolevelinput;
      }
    },
    computed: {
      // The leaderboard's HP Rank filter is the chosen board's own rank
      tierFilterLabel() {
        const type = this.selectedSingleFilters['Leaderboard Type'];
        return ['Player', 'Hero', 'Role', 'Map'].includes(type) ? `HP ${type} Rank` : 'HP Rank';
      },
      // Battle.net login lifts the two-major-patch limit (checked again by the server)
      timeframeMaxGroups() {
        return window.loggedIn ? Infinity : 2;
      },
      inGameRankInfo() {
        return "In-game rank is the Storm League rank Blizzard shows on the loading screen, read by players using the Heroes Profile uploader's opt-in rank reader. Each player counts in the rank they had going into that game. Only players whose rank was read count, so sample sizes are smaller than HP rank.";
      },
      // Select All would otherwise tick `All` alongside every real size. Nothing
      // selected already means the unfiltered table, so the option is redundant.
      groupSizeOptions() {
        return (this.filters.group_size || []).filter(option => option.code !== 'All');
      },
      showStatTypeFilter(){
        return !!(this.includestatfilter && this.toggleExtraFilters);
      },
      // The timeframe spans more than 2 major patches, or 2 with Quick Match: measured as the slow ones
      slowFilters(){
        const majors = new Set((this.selectedMultiFilters['Timeframes'] || []).map(timeframe => this.timeframeGroupOf(timeframe))).size;
        const quickMatch = (this.selectedMultiFilters['Game Type'] || []).includes('qm');
        return majors > 2 || (majors === 2 && quickMatch) || this.slowfilterkeys.some(key => this.filterIsSet(key));
      },
      disabledFilter(){
        if(this.isLoading){
          return true;
        }

        if(!this.excludegametype && !this.selectedMultiFilters.hasOwnProperty('Game Type')){
          return true;
        }

        if(!this.excludetimeframes){
          if(!this.selectedMultiFilters.hasOwnProperty('Timeframes')){
            return true;
          }
        }

        if(this.disablefilter == true){
          return true;
        }
        return false;
      },
      defaultStatType(){
        return this.filters.stat_filter[0].code;
      },
      esportsearch(){
        return !!(this.includeesports && this.selectedMultiFilters['Esports']?.length);
      },
      timeframes(){
        const timeframes = this.filters.timeframes;

        // In-game rank data starts at its own patch
        if(timeframes && this.rankSourceSL && this.filters.real_rank_minimum_patch){
          return timeframes.filter(timeframe => this.atOrAfterPatch(timeframe.code, this.filters.real_rank_minimum_patch));
        }
        return timeframes;
      },
      seasons(){
        const minimum = this.selectedSingleFilters['Leaderboard Type'] == 'SL Rank' && this.slrankminimumseason ? this.slrankminimumseason : this.minimumseason;
        if(minimum){
          return this.filters.seasons.filter(season => season.code >= minimum);
        }
        return this.filters.seasons;
      },
      autoApplyBindings(){
        return this.autoapply ? { trackclosure: true, onDropdownClosed: this.autoApply } : {};
      },
      // An advanced filter the page was opened with (from the URL) while the advanced row is hidden
      advancedFiltersApplied(){
        if(this.toggleExtraFilters){
          return false;
        }
        const set = value => Array.isArray(value) ? value.length > 0 : value !== null && value !== undefined && value !== '';
        const groupSize = this.groupSizeDefaultValue;
        return !!((this.includestatfilter && set(this.statfilterinput) && this.statfilterinput !== 'win_rate')
          || (this.includeteamoneparty && set(this.teamonepartyinput))
          || (this.includeteamtwoparty && set(this.teamtwopartyinput))
          || (this.includeherolevel && set(this.herolevelinput))
          || (this.includeherorank && set(this.herorankinput))
          || (this.includerolerank && set(this.rolerankinput))
          || (this.includemaprank && set(this.maprankinput))
          || (this.includemirror && set(this.mirrormatchinput) && this.filters.mirror && String(this.mirrormatchinput) !== String(this.filters.mirror[0].code))
          || (this.includeresult && set(this.resultinput))
          || (this.includetalentbuildtype && set(this.talentbuildtypeinput) && this.talentbuildtypeinput !== 'Popular')
          || (this.modifiedincludegroupsize && this.groupsizeadvanced && set(groupSize) && ![].concat(groupSize).every(value => value === 'All'))
          || (this.includeregion && this.regionadvanced && set(this.regioninput))
          || (this.modifiedincludetier && this.tieradvanced && set(this.tierrankinput)));
      },
      // Whether this page has any filter that lives in the advanced row
      hasAdvancedFilters(){
        return !!(this.includestatfilter || this.includeteamoneparty || this.includeteamtwoparty || (this.includeminimumgames && !this.hideadvancedfilteringbutton) || this.includeherolevel || this.includemmrranges || this.includeherorank || this.includerolerank || this.includemaprank
          || this.includetalentbuildtype || this.includemirror || this.includeresult || (this.modifiedincludegroupsize && this.groupsizeadvanced)
          || (this.includeregion && this.regionadvanced) || (this.modifiedincludetier && this.tieradvanced)
          || this.matchhistorybattletagsearch || !!this.$slots.advanced);
      },
      toggleButtonText(){
        if(this.toggleExtraFilters){
          return this.$t('Hide advanced filters');
        }
        return this.$t('Show advanced filters');
      },
      // Wood is decided by games played, not MMR
      rankTiersByMmr() {
        return this.filters.rank_tiers.filter(tier => tier.name !== 'Wood');
      },
      seasonsWithAll() {
        const newValue = { code: 'All', name: 'All' };
        const updatedList = [...this.filters.seasons];
        updatedList.unshift(newValue);
        return updatedList;
      },
      // The global stats pages don't offer Unranked Draft
      // Every mode hp.games has, Hero League, Team League and Unranked Draft included (custom games never count)
      globalGameTypes(){
        return this.filters.game_types_full;
      },
      leaderboardGameTypes(){
        if(!this.seasonvalue || this.seasonvalue >= 26){
          return this.filters.game_types.filter(gameType => gameType.code !== 'ud');
        }
        return this.filters.game_types;
      }
    },
    watch: {
      isLoading: {
        handler(loading) {
          clearInterval(this.loadingDotsTimer);
          this.loadingDots = 1;
          if (loading) {
            this.loadingDotsTimer = setInterval(() => { this.loadingDots = this.loadingDots % 4 + 1; }, 400);
          }
        },
        immediate: true,
      },
      // The mobile panel covers the screen, so the page behind it shouldn't scroll
      showNav(open){
        if(!this.compact && this.isMobileView()){
          document.body.style.overflow = open ? 'hidden' : '';
        }
      },
      toggleExtraFilters(value){
        if(!value){
          // Reopened boxes start from these again, so they must match what's still picked: cleared ones empty,
          // the ones hiding doesn't clear on their last pick
          this.herolevel = null;
          this.herorank = null;
          this.rolerank = null;
          this.maprank = null;
          this.teamoneparty = null;
          this.teamtwoparty = null;
          this.mirrormatch = this.filters.mirror[0].code;
          this.result = this.selectedSingleFilters['Result'] ?? this.result;
          this.talentbuildtype = this.selectedSingleFilters['Talent Build Type'] ?? this.talentbuildtype;
          this.statfilter = this.selectedSingleFilters['Stat Filter'] ?? this.statfilter;
          if(!this.hideadvancedfilteringbutton){
            this.modifiedminimumgamedefault = this.selectedSingleFilters['Minimum Games'] ?? this.modifiedminimumgamedefault;
          }

          // Only filters that disappear with the advanced section; Map stays visible.
          delete this.selectedMultiFilters['Stat Filter'];
          delete this.selectedMultiFilters['Hero Level'];
          delete this.selectedMultiFilters['HP Hero Rank'];
          delete this.selectedMultiFilters['HP Role Rank'];
          delete this.selectedMultiFilters['HP Map Rank'];
          delete this.selectedSingleFilters['Mirror Matches'];
          delete this.selectedSingleFilters['Team One Party'];
          delete this.selectedSingleFilters['Team Two Party'];
          if(this.groupsizeadvanced){
            delete this.selectedSingleFilters['Group Size'];
            delete this.selectedMultiFilters['Group Size'];
            // The single box always has a pick, and a page keeps its old one when none is sent
            if(!this.groupsizemulti){
              this.selectedSingleFilters['Group Size'] = 'All';
            }
            this.modifiedGroupSizeDefaultValue = this.groupsizemulti ? [] : 'All';
            this.statfilterdisabled = false;
          }
          if(this.regionadvanced){
            delete this.selectedMultiFilters['Regions'];
            this.region = null;
          }
          if(this.tieradvanced){
            delete this.selectedSingleFilters['HP Rank'];
            this.tierrank = null;
          }
          if(this.matchhistorybattletagsearch){
            this.ffBattletag = null;
            this.ffBlizzid = null;
            this.ffRegion = null;
            this.ffSearchResults = null;
            this.ffSearchError = null;
          }

          if(this.includemmrranges){
            ['HP Player MMR', 'HP Hero MMR', 'HP Role MMR', 'HP Map MMR'].forEach(mmrType => {
              delete this.selectedSingleFilters[mmrType + ' Min'];
              delete this.selectedSingleFilters[mmrType + ' Max'];
            });
            delete this.selectedMultiFilters['HP Player Rank'];
            delete this.selectedMultiFilters['HP Hero Rank'];
            delete this.selectedMultiFilters['HP Role Rank'];
            delete this.selectedMultiFilters['HP Map Rank'];
          }
        }
      },
    },
    unmounted(){
      clearInterval(this.loadingDotsTimer);
      window.removeEventListener('global-data-reload', this.reloadData);
      window.removeEventListener('resize', this.checkScreenWidth);
      if(this.rowObservers){
        this.rowObservers.forEach(observer => observer.disconnect());
      }
      if(!this.compact && this.showNav && this.isMobileView()){
        document.body.style.overflow = '';
      }
    },
    methods: {
      // A filter picked away from its default; Mirror Matches and Rank Source always have a value, so only including
      // mirrors and in-game rank count
      filterIsSet(key) {
        const value = this.selectedMultiFilters[key] ?? this.selectedSingleFilters[key];
        if (key === 'Mirror Matches') {
          return String(value) === '1';
        }
        if (key === 'Rank Source') {
          return value === 'sl';
        }
        if (Array.isArray(value)) {
          return value.length > 0 && !value.every(item => item === 'All');
        }
        return value !== null && value !== undefined && value !== '';
      },
      // Lays the main and advanced rows out again whenever their size or their boxes change
      watchFilterRows() {
        const rows = () => ['mainrow', 'advancedrow'].map(name => this.$refs[name]).filter(Boolean);
        const relayout = () => rows().forEach(row => this.layoutFilterRow(row));
        const resize = new ResizeObserver(relayout);
        // Boxes come and go (the advanced row, SL rank, Heroes swapped for Type), and the advanced row itself
        const changes = new MutationObserver(() => {
          resize.disconnect();
          rows().forEach(row => resize.observe(row));
          relayout();
        });
        changes.observe(this.$el, { childList: true, subtree: true });
        rows().forEach(row => resize.observe(row));
        this.rowObservers = [resize, changes];
      },
      // Every filter bar follows the same rule: one line when all the boxes fit at their smallest, otherwise the
      // fewest rows that fit, the same number of boxes in each, and the boxes in a row the same width
      layoutFilterRow(row) {
        const items = [];
        const collect = parent => {
          Array.from(parent.children).forEach(child => {
            // Wrappers (dates, Season with the dates) give their boxes to the row
            if(child.classList.contains('filter-group')){
              child.style.display = 'contents';
            }
            const display = getComputedStyle(child).display;
            if(display === 'contents'){
              collect(child);
            }else if(display !== 'none'){
              items.push(child);
            }
          });
        };
        collect(row);
        if(!items.length){
          return;
        }
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const width = row.clientWidth;
        const actions = items.find(item => item.classList.contains('filter-actions'));
        const boxes = items.filter(item => item !== actions);

        // One line: the boxes share the space, Filter keeps its own width
        // Important, so it beats a box's own !min-w class (Timeframes)
        const size = (item, flex, minWidth = '', maxWidth = '') => {
          item.style.setProperty('flex', flex, flex ? 'important' : '');
          item.style.setProperty('min-width', minWidth, minWidth ? 'important' : '');
          item.style.setProperty('max-width', maxWidth, maxWidth ? 'important' : '');
        };
        items.forEach(item => size(item, ''));
        const minBox = 10 * rem;
        // No box narrower than it needs to show its value whole (Storm League), up to 16rem
        const needed = boxes.map(item => {
          const box = item.querySelector('[class*="h-[2.5rem]"]');
          if(!box){
            return 0;
          }
          const edges = item.offsetWidth - box.offsetWidth;
          box.style.width = 'max-content';
          const content = box.offsetWidth;
          box.style.width = '';
          return Math.min(Math.ceil(content + edges) + 1, 16 * rem);
        });
        const actionsWidth = actions ? actions.offsetWidth : 0;
        if(boxes.reduce((sum, item, i) => sum + Math.max(minBox, needed[i]), 0) + actionsWidth <= width){
          boxes.forEach((item, i) => size(item, '1 1 0', needed[i] ? `${needed[i]}px` : '0'));
          if(actions){
            size(actions, '0 0 auto');
          }
          // A box wider than its share (a long Season) can still push the line over
          const top = items[0].offsetTop;
          if(items.every(item => item.offsetTop === top)){
            return;
          }
        }

        // Rows: Filter counts as a box, and stays last
        const perRowMax = Math.max(1, Math.floor(width / minBox));
        const perRow = Math.ceil(items.length / Math.ceil(items.length / perRowMax));
        // Still one line: the boxes share what Filter leaves, rather than squeezing Filter to a box's width
        if(perRow >= items.length && actions){
          boxes.forEach((item, i) => size(item, '1 1 0', needed[i] ? `${needed[i]}px` : '0'));
          size(actions, '0 0 auto');
          return;
        }
        items.forEach(item => {
          const i = boxes.indexOf(item);
          size(item, `1 1 calc(${100 / perRow}% - 0.1px)`, i >= 0 && needed[i] ? `${needed[i]}px` : '0', '100%');
        });
        // With no Filter button (filters that apply themselves) the toggle takes only its own width; the boxes grow into the rest
        if(actions && this.autoapply){
          size(actions, '0 0 auto');
        }
      },
      // Show/Hide advanced filters, remembered for the next page: a cookie, and the account setting when logged in
      setAdvancedFilters(show) {
        this.toggleExtraFilters = show;
        Cookies.set('advancedfiltering', show ? 'true' : 'false', { expires: 365, path: '/' });
        this.$saveSettings({ advancedfiltering: show ? 1 : 0 });
      },
      // The leaderboard lays its filters out in the redesign's order; other pages keep the template order
      leaderboardOrder(name) {
        if (!this.leaderboardfiltertype) return '';
        return {
          'Season': 'order-1',
          'Match Prediction Season': 'order-1',
          'Leaderboard Type': 'order-2',
          'Heroes': 'order-3',
          'Role': 'order-3',
          'Map': 'order-3',
          'Group Size': 'order-4',
          'Game Type': 'order-5',
          'League': 'order-6',
          'HP Rank': 'order-6',
          'Region': 'order-6',
          'Filter': 'order-7',
        }[name];
      },
      // Whether a Group Size selection actually narrows anything. `All` means the
      // unfiltered table rather than a stack size, so it counts as no filter even
      // when picked alongside real sizes. Takes the string the single select emits
      // or the array the multi one does.
      groupSizeFilters(value) {
        const selected = Array.isArray(value) ? value : (value ? [value] : []);
        return selected.length > 0 && !selected.includes('All');
      },
      // SL Rank reads the real-rank tables: Storm League only, with no HP ranks, hero level or group size
      setRankSource(source) {
        this.rankSourceSL = (source === 'sl');
        this.modifiedincludegametype = this.rankSourceSL ? false : this.includegametype;
        this.modifiedincludegroupsize = this.rankSourceSL ? false : this.includegroupsize;

        if(this.rankSourceSL){
          this.selectedMultiFilters['Game Type'] = ['sl'];
          delete this.selectedMultiFilters['HP Player Rank'];
          delete this.selectedMultiFilters['HP Hero Rank'];
          delete this.selectedMultiFilters['HP Role Rank'];
          delete this.selectedMultiFilters['HP Map Rank'];
          delete this.selectedMultiFilters['Hero Level'];
          delete this.selectedSingleFilters['Group Size'];
          delete this.selectedMultiFilters['Group Size'];
          this.statfilterdisabled = false;

          // Drop timeframes from before in-game rank data; the newest one if nothing is left
          const minimum = this.filters.real_rank_minimum_patch;
          if(minimum){
            const kept = this.timeframeBuilds.filter(timeframe => this.atOrAfterPatch(timeframe, minimum));
            if(kept.length !== this.timeframeBuilds.length){
              this.setTimeframeBuilds(kept.length ? kept : this.timeframes.slice(0, 1).map(timeframe => timeframe.code));
              this.timeframeDefault = this.timeframeBuilds;
            }
          }
        }else{
          delete this.selectedMultiFilters['SL Rank'];

          // The HP dropdowns remount showing their inputs; Game Type sends its own. Player Rank stays mounted and clears itself.
          if(this.herorankinput){
            this.selectedMultiFilters['HP Hero Rank'] = this.herorankinput;
          }
          if(this.rolerankinput){
            this.selectedMultiFilters['HP Role Rank'] = this.rolerankinput;
          }
          if(this.maprankinput){
            this.selectedMultiFilters['HP Map Rank'] = this.maprankinput;
          }
          if(this.herolevelinput){
            this.selectedMultiFilters['Hero Level'] = this.herolevelinput;
          }
        }
      },
      // Opens on a hero or role, with its dropdown showing, the way choosing it under Type does
      initializePlayerTypeFilters() {
        this.selectedSingleFilters['Type'] = this.playertypeinput;
        if(this.playertypeinput === 'Hero' && this.heroinput){
          this.modifiedincludeheroes = true;
          this.swapHeroesFilter = true;
          this.selectedSingleFilters['Heroes'] = this.heroinput;
        }else if(this.playertypeinput === 'Role' && this.roleinput){
          this.modifiedincluderole = true;
          this.swapRolesFilter = true;
          this.selectedSingleFilters['Role'] = this.roleinput;
        }else if(this.playertypeinput === 'Map' && this.mapinput){
          this.swapMapFilter = true;
          this.selectedSingleFilters['Map'] = this.mapinput;
        }
      },
      initializeLeaderboardFilters() {
        const type = this.leaderboardtypeinput;
        this.selectedSingleFilters['Leaderboard Type'] = type;
        this.modifiedincludeseason = true;
        this.modifiedincludematchpredictionseason = false;
        this.modifiedincludegroupsize = true;
        this.modifiedincludetier = true;

        if(type === 'Player'){
          this.modifiedincludeheroes = false;
          this.modifiedincluderole = false;
          this.swapHeroesFilter = false;
          this.swapRolesFilter = false;
        }else if(type === 'Map'){
          this.modifiedincludeheroes = false;
          this.modifiedincluderole = false;
          this.swapHeroesFilter = false;
          this.swapRolesFilter = false;
          this.swapMapFilter = true;
          this.selectedSingleFilters['Map'] = this.mapinput || this.filters.game_maps[0]?.code;
        }else if(type === 'Hero'){
          this.modifiedincludeheroes = true;
          this.modifiedincluderole = false;
          this.swapHeroesFilter = true;
          this.swapRolesFilter = false;
          if(this.heroinput){
            this.hero = this.heroinput;
            this.selectedSingleFilters['Heroes'] = this.heroinput;
          }
        }else if(type === 'Role'){
          this.modifiedincludeheroes = false;
          this.modifiedincluderole = true;
          this.swapRolesFilter = true;
          this.swapHeroesFilter = false;
          if(this.roleinput){
            this.role = this.roleinput;
            this.selectedSingleFilters['Role'] = this.roleinput;
          }
        }else if(type === 'Match Prediction'){
          this.modifiedincludegroupsize = false;
          this.modifiedincludetier = false;
          this.modifiedincludeseason = false;
          this.modifiedincludematchpredictionseason = true;
        }else if(type === 'SL Rank'){
          this.modifiedincludegroupsize = false;
          this.modifiedincludetier = false;
          this.modifiedincludeheroes = false;
          this.modifiedincluderole = false;
        }

        if(this.modifiedGroupSizeDefaultValue){
          if(this.groupsizemulti){
            this.selectedMultiFilters['Group Size'] = this.modifiedGroupSizeDefaultValue;
          } else {
            this.selectedSingleFilters['Group Size'] = this.modifiedGroupSizeDefaultValue;
          }
        }

        if(this.defaultSeason){
          this.seasonvalue = this.defaultSeason;
          this.selectedSingleFilters['Season'] = this.defaultSeason;
        }

        if(this.defaultpredictionseason && type === 'Match Prediction'){
          this.selectedSingleFilters['Match Prediction Season'] = this.defaultpredictionseason;
        }

        if(this.gametype && this.gametype[0]){
          this.selectedSingleFilters['Game Type'] = this.gametype[0];
        }

        if(this.region){
          this.selectedSingleFilters['Region'] = this.region;
        }

        if(this.tierrank){
          this.selectedSingleFilters['HP Rank'] = this.tierrank;
        }

        if(this.leagueinput && type === 'SL Rank'){
          this.selectedSingleFilters['League'] = this.leagueinput;
        }
      },
      handleExtraChange(eventPayload) {
        if (eventPayload.value === '' || eventPayload.value === null) {
          delete this.selectedSingleFilters[eventPayload.field];
        } else {
          this.selectedSingleFilters[eventPayload.field] = eventPayload.value;
        }
        if (this.onChange) {
          this.onChange(eventPayload);
        }
      },
      handleInputChange(eventPayload) {
        if(eventPayload.field == "Timeframes"){
          this.setTimeframeBuilds(eventPayload.value);
          return;
        }

        if(eventPayload.type === 'single') {
          if (eventPayload.value === '') {
            delete this.selectedSingleFilters[eventPayload.field];
          } else {
            this.selectedSingleFilters[eventPayload.field] = eventPayload.value;
          }
        } else if(eventPayload.type === 'multi') {
          if(eventPayload.value.length == 0){
            delete this.selectedMultiFilters[eventPayload.field];
          }else{
            this.selectedMultiFilters[eventPayload.field] = eventPayload.value;
          }
        }


        if(eventPayload.field == "Rank Source"){
          this.setRankSource(eventPayload.value);
        }

        if(eventPayload.field == "Chart Type" && eventPayload.value == "Hero Level"){
          this.modifiedincludeminimumaccountlevel = false;
          this.modifiedincludexaxisincrements = false;
          this.modifiedincludegametype = true;
          this.modifiedincludeheroes = true;
          

        }else if(eventPayload.field == "Chart Type" && eventPayload.value == "Account Level"){
          this.modifiedincludeminimumaccountlevel = true;
          this.modifiedincludexaxisincrements = true;
          this.modifiedincludegametype = false;
          this.modifiedincludeheroes = false;
        }


        if(eventPayload.field == "Type" || eventPayload.field == "Leaderboard Type"){
          this.modifiedincludeheroes = (eventPayload.value == "Hero");
          this.modifiedincluderole = (eventPayload.value == "Role");

          if(eventPayload.field == "Leaderboard Type"){
            this.modifiedincludeseason = true;
            this.modifiedincludematchpredictionseason = false;
            this.modifiedincludegroupsize = true;
            this.modifiedincludetier = true;

            if(eventPayload.value != "SL Rank"){
              delete this.selectedSingleFilters['League'];
            }
          }
   

          if(eventPayload.value != "Map"){
            delete this.selectedSingleFilters['Map'];
            this.swapMapFilter = false;
          }

          if(eventPayload.value == "Player"){
            delete this.selectedSingleFilters['Heroes'];
            delete this.selectedSingleFilters['Role'];
            this.swapHeroesFilter = false;
            this.swapRolesFilter = false;
          }else if(eventPayload.value == "Map"){
            delete this.selectedSingleFilters['Heroes'];
            delete this.selectedSingleFilters['Role'];
            this.selectedSingleFilters["Map"] = this.filters.game_maps[0]?.code;
            this.swapMapFilter = true;
            this.swapHeroesFilter = false;
            this.swapRolesFilter = false;
          }else if(eventPayload.value == "Hero"){
            delete this.selectedSingleFilters['Role'];
            this.hero = 1;
            this.selectedSingleFilters.Heroes = 1;
            this.swapHeroesFilter = true;
            this.swapRolesFilter = false;
          }else if(eventPayload.value == "Role"){
            delete this.selectedSingleFilters['Heroes'];
            this.role = "Support";
            this.selectedSingleFilters["Role"] = "Support";
            this.swapRolesFilter = true;
            this.swapHeroesFilter = false;
          }else if(eventPayload.value == "Match Prediction"){
            this.modifiedincludegroupsize = false;
            this.modifiedincludetier = false;
            this.modifiedincludeseason = false;
            this.modifiedincludematchpredictionseason = true;

            delete this.selectedSingleFilters['Group Size'];
            delete this.selectedMultiFilters['Group Size'];
            delete this.selectedSingleFilters['Rank'];
            delete this.selectedSingleFilters['Season'];
            delete this.selectedSingleFilters['Heroes'];
            delete this.selectedSingleFilters['Role'];

          }else if(eventPayload.value == "SL Rank"){
            this.modifiedincludegroupsize = false;
            this.modifiedincludetier = false;

            delete this.selectedSingleFilters['Group Size'];
            delete this.selectedMultiFilters['Group Size'];
            delete this.selectedSingleFilters['HP Rank'];
            delete this.selectedSingleFilters['Heroes'];
            delete this.selectedSingleFilters['Role'];

            // The League dropdown remounts showing leagueinput
            if(this.leagueinput){
              this.selectedSingleFilters['League'] = this.leagueinput;
            }

            // An older season isn't in the list any more: move to the current one. Next tick, as Match Prediction hides the dropdown
            this.$nextTick(() => {
              const seasonfilter = this.$refs.seasonfilter;
              if(seasonfilter && this.seasons.length && !this.seasons.some(season => season.code == seasonfilter.selectedOptions)){
                seasonfilter.selectedOptions = (this.seasons.find(season => new Date(season.start_date) <= new Date()) ?? this.seasons[0]).code;
              }
            });
          }
        }
        if(eventPayload.field == "Group Size" && this.groupsizeadvanced){
          if(this.groupSizeFilters(eventPayload.value)){
            this.statfilter = 'win_rate';
            this.selectedSingleFilters['Stat Filter'] = 'win_rate';
            this.statfilterdisabled = true;
          } else {
            this.statfilterdisabled = false;
          }
        }

        if(eventPayload.field == "Season" && eventPayload.type === 'single' && this.includegroupsize){
          if(!this.overrideGroupSizeRemoval && this.selectedSingleFilters['Leaderboard Type'] != 'SL Rank'){
            this.modifiedincludegroupsize = (eventPayload.value >= 20);
          }
        }

        if(eventPayload.field == "Season" && eventPayload.type === 'single'){
          this.seasonvalue = eventPayload.value;
        }

        // Seasons and the date range are one or the other
        if(eventPayload.field == "Season" && eventPayload.type === 'multi' && eventPayload.value.length > 0 && this.includegamedaterange){
          this.selectedStartDate = null;
          this.selectedEndDate = null;
          delete this.selectedSingleFilters["From Date"];
          delete this.selectedSingleFilters["To Date"];
        }


      },
      handleGameDateChange() {
        this.selectedSingleFilters["From Date"] = this.selectedGameDate;
      },
      handleDateInputBlur() {
        if(this.selectedGameDate == ""){
          this.selectedGameDate = null;
        }
        this.selectedSingleFilters["From Date"] = this.selectedGameDate;
      },
      handleDateRangeChange({ field, value }) {
        if(field == "From Date"){
          this.selectedStartDate = value;
        }else{
          this.selectedEndDate = value;
        }

        if(value){
          this.selectedSingleFilters[field] = value;

          if(this.includemultiseason && this.selectedMultiFilters["Season"]){
            // New array so the season dropdown's watcher clears its selection
            this.multiSeasonValue = [];
            delete this.selectedMultiFilters["Season"];
          }
        }else{
          delete this.selectedSingleFilters[field];
        }
      },
      resetGameDate(){
        this.selectedGameDate = null;
        delete this.selectedSingleFilters["From Date"];
      },
      // Timeframes can be picked from at most two major patches
      // Builds sit under their sub patch, sub patches under their major patch
      timeframeHeadingsOf(timeframe) {
        const parts = String(timeframe).split('.');
        return [
          // short: the name without its type, for when the types are hidden
          { key: parts.slice(0, 2).join('.'), name: this.$t(':patch (Major)', { patch: parts.slice(0, 2).join('.') }), short: parts.slice(0, 2).join('.') },
          { key: parts.slice(0, 3).join('.'), name: this.$t(':patch (Sub Patch)', { patch: parts.slice(0, 3).join('.') }), short: parts.slice(0, 3).join('.') },
        ];
      },
      // A major or sub patch's builds; builds are themselves
      buildsOf(type, timeframes) {
        if(type == 'major' || type == 'major_grouped'){
          return this.filters.timeframes
            .map(timeframe => timeframe.code)
            .filter(code => timeframes.some(timeframe => String(code).startsWith(timeframe + '.')));
        }
        return [...timeframes];
      },
      // Sends whole major patches, else whole sub patches, else builds
      setTimeframeBuilds(builds) {
        this.timeframeBuilds = builds;

        const ticked = new Set(builds);
        const shortest = (depth) => {
          const groups = [...new Set(builds.map(build => String(build).split('.').slice(0, depth).join('.')))];
          const whole = groups.every(group => this.buildsOf('major', [group]).every(build => ticked.has(build)));
          return whole ? groups : null;
        };

        const majors = builds.length ? shortest(2) : null;
        const subs = builds.length && !majors ? shortest(3) : null;
        this.timeframetype = majors ? 'major' : (subs ? 'major_grouped' : 'minor');
        this.timeframe = majors || subs || [...builds];

        this.selectedSingleFilters['Timeframe Type'] = this.timeframetype;
        if(this.timeframe.length){
          this.selectedMultiFilters['Timeframes'] = this.timeframe;
        }else{
          delete this.selectedMultiFilters['Timeframes'];
        }
      },
      timeframeGroupOf(timeframe) {
        return String(timeframe).split('.').slice(0, 2).join('.');
      },
      // Whether a timeframe (build, sub patch or major patch) is on or after a minimum build: 2.57 counts for 2.57.0.98348
      atOrAfterPatch(timeframe, minimum) {
        const parts = String(timeframe).split('.').map(Number);
        const floor = String(minimum).split('.').map(Number).slice(0, parts.length);
        for(let i = 0; i < parts.length; i++){
          if(parts[i] !== floor[i]){
            return parts[i] > floor[i];
          }
        }
        return true;
      },
      getDefaultMinorBasedOnTimeframeType() {
        if(this.timeframetype == "minor"){
          return [this.filters.timeframes[0]?.code || ''];
        } else if(this.timeframetype == "major"){
          return [this.filters.timeframes_grouped[0]?.code || ''];
        }else if(this.timeframetype == "major_grouped"){
          return [this.filters.timeframes_sub_grouped[0]?.code || ''];
        }
        return '';
      },
      async applyFilter() {
        if ((this.excludetimeframes || this.selectedMultiFilters.hasOwnProperty('Timeframes')) && (this.excludegametype || this.selectedMultiFilters.hasOwnProperty('Game Type'))) {
          if (this.matchhistorybattletagsearch && this.ffBattletag && !this.ffBlizzid) {
            this.ffSearchError = 'Press Find Player to choose the player first.';
            return;
          }

          // Auto-apply keeps the mobile panel open so several filters can be changed in a row
          if(this.isMobileView() && !this.autoapply){
            this.showNav = false;
          }
          this.lastAppliedFilters = this.filterSnapshot();
          const allSelectedFilters = {
            single: this.selectedSingleFilters,
            multi: this.selectedMultiFilters,
            ffBattletag: this.ffBattletag || null,
            ffBlizzid: this.ffBlizzid || null,
            ffRegion: this.ffRegion || null,
          };
          this.onFilter(allSelectedFilters);
        }
      },
      reloadData(event) {
        event.detail.handled = true;
        this.applyFilter();
      },
      filterSnapshot() {
        return JSON.stringify({ single: this.selectedSingleFilters, multi: this.selectedMultiFilters });
      },
      autoApply() {
        if (this.filterSnapshot() !== this.lastAppliedFilters) {
          this.applyFilter();
        }
      },
      // Looks the typed name up in this profile's region, in a popup
      async findFfPlayer() {
        const query = (this.ffBattletag || '').trim();
        if (!query) {
          this.ffSearchError = 'Enter a BattleTag first.';
          return;
        }
        this.ffSearchError = null;
        this.ffSearchQuery = query;
        this.ffSearchRun += 1;
        this.ffNoMatch = false;
        this.ffSearchResults = null;
        this.ffSearchOpen = true;
        try {
          const response = await this.$axios.post('/api/v2/player/friendfoe/search', {
            userinput: query,
            region: this.ffregioninput,
            blizz_id: this.ffprofileblizzid || null,
          });
          this.ffSearchResults = Array.isArray(response.data) ? response.data : Object.values(response.data || {}).filter(item => item && item.blizz_id);
        } catch {
          this.ffSearchResults = [];
        }
      },
      selectFfResult(result) {
        this.ffBattletag = result.battletagShort;
        this.ffBlizzid = result.blizz_id;
        this.ffRegion = result.region;
        this.ffSearchError = null;
        setTimeout(() => { this.ffSearchOpen = false; }, 400);
      },
      showMobile(){
        this.showNav = !this.showNav;
      },
      isMobileView() {
        // Same breakpoint as Tailwind's md
        return !window.matchMedia('(min-width: 1024px)').matches;
      },
      checkScreenWidth() {
        // Show on desktop; close it when going back to mobile (e.g. rotating a phone) so it doesn't cover the page
        const desktop = !this.isMobileView();
        if (desktop) {
          this.showNav = true;
        } else if (this.desktopView) {
          this.showNav = false;
        }
        this.desktopView = desktop;
      },
    }
  };
</script>
