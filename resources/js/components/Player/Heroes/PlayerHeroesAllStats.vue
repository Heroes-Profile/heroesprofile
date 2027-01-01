<template>
  <div>
    <player-page-top v-if="!bodyonly">
      <template #heading>
      <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="'All Heroes data for ' + battletag + '. Click a hero to see individual hero statistics'" -->
      <page-heading v-if="esport" :heading="'Hero Stats'" :battletag="battletag" :esport="esport" :heading-image="league.headingImage" :heading-image-url="league.headingImageUrl"></page-heading>
      <page-heading v-else :heading="'Hero Stats'" :battletag="battletag" :region="region" :blizzid="blizzid" :regionstring="regionsmap[region]" :isPatreon="isPatreon" :isOwner="isOwner"></page-heading>
      </template>
      <div class="w-full">
      <filters v-if="!esport"
        :onFilter="filterData"  
        :filters="filters" 
        :isLoading="isLoading"
        :gametypedefault="gametype"
        :minimumgamesdefault="String(minimumgames)"
        :includegametypefull="true"
        :includeminimumgames="true"
        :hideadvancedfilteringbutton="true"
        :includegamemap="true"
        :includemultiseason="true"
        :defaultseasons="season"
        :includegamedaterange="true"
        :includehero="true"
        :heroinput="heroInputId"
        :includerole="true"
        :roleinput="role"
        :gamemapinput="gamemap"
        >
      </filters>
      <filters v-else-if="esport"
        :filters="filters"
        :isLoading="isLoading"
        :onFilter="() => getNgsData()"
        :onChange="ngsFilterChange"
        :extrafilters="[
          { text: 'Seasons', values: ngsFilterOptions?.seasons || [], defaultValue: ngsSeason },
          { text: 'Divisions', values: ngsFilterOptions?.divisions || [], defaultValue: ngsDivision, show: esport == 'NGS' },
          { text: 'Teams', values: ngsTeamOptions, defaultValue: ngsTeam },
        ]"
        :excludetimeframes="true"
        :excludegametype="true"
        :hideadvancedfilteringbutton="true"
      >
      </filters>
      </div>
    </player-page-top>
    
    <div v-if="data" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <panel-box title="All Heroes" :subtitle="$t(':count heroes · averages are per game', { count: data.length })">
        <template #right>
          <!-- A phone fits two columns after Win Rate, Games one of the choices; turning on a third swaps out the last one turned on -->
          <column-chooser v-if="phone" key="phone" :stats="phoneChooserStats" :max="2" :replace-at-cap="true" :selected-order="phoneColumns" note="Hero and Win Rate are always visible" @apply="phoneColumns = $event"></column-chooser>
          <column-chooser v-else key="wide" :stats="stats" note="Hero, Win Rate, Games, KDA and KDR are always visible" @apply="applyColumns"></column-chooser>
        </template>
      <div id="table-container" ref="tablecontainer" class="overflow-clip">

        <table class="w-full rounded-table relative" ref="responsivetable">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left text-sm leading-4">
              <div class="relative flex items-center gap-2">
                <search-input v-model="heroSearch" :placeholder="$t('Search hero')" :collapsible="true" class="w-40"></search-input>
                <span class="cursor-pointer" @click="sortTable('name')" tabindex="0" @keydown.enter.prevent="sortTable('name')" @keydown.space.prevent="sortTable('name')">{{ $t('Hero') }}<sort-indicator :column="'name'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator></span>
              </div>
            </th>    
            <th @click="sortTable('win_rate')" tabindex="0" @keydown.enter.prevent="sortTable('win_rate')" @keydown.space.prevent="sortTable('win_rate')" class="py-2 px-3  text-left text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'win_rate' }">
              {{ $t('Win Rate') }}<sort-indicator column="win_rate" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
            </th>
            <th v-if="showGames" @click="sortTable('games_played')" tabindex="0" @keydown.enter.prevent="sortTable('games_played')" @keydown.space.prevent="sortTable('games_played')" class="py-2 px-3  text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'games_played' }">
              {{ $t('Total Games') }}<sort-indicator column="games_played" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
            </th>
            <th @click="sortTable('kda')" tabindex="0" @keydown.enter.prevent="sortTable('kda')" @keydown.space.prevent="sortTable('kda')" class="max-md:hidden py-2 px-3  text-left text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'kda' }">
              <div class="">
                {{ $t('KDA') }}
              </div><sort-indicator :column="'kda'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
            </th>  
            <th @click="sortTable('kdr')" tabindex="0" @keydown.enter.prevent="sortTable('kdr')" @keydown.space.prevent="sortTable('kdr')" class="max-md:hidden py-2 px-3  text-left text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === 'kdr' }">
              <div class="">
                {{ $t('KDR') }}
              </div><sort-indicator :column="'kdr'" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
            </th>
            <template   v-for="stat in shownStats" :key="stat.value">
              <th @click="sortTable(stat.value)" tabindex="0" @keydown.enter.prevent="sortTable(stat.value)" @keydown.space.prevent="sortTable(stat.value)" class="py-2 px-3  text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortKey === stat.value }">
                {{ $t(stat.name) }}<sort-indicator :column="stat.value" :sort-key="sortKey" :sort-dir="sortDir"></sort-indicator>
              </th>
            </template> 
         
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in shownData" :key="row.id">
            <td class="py-2 px-3"><a class="flex items-center link-row" :href="getPlayerHeroPageUrl(row.name)"><hero-image-wrapper :hero="row.hero" :href="getPlayerHeroPageUrl(row.name)" link-text="View Hero"></hero-image-wrapper><span class="hidden md:block ml-2">{{ $heroName(row.hero) }}</span></a></td>
            <td class="py-2 px-3"><div class="min-w-[8em]"><div class="text-sm font-semibold text-header tabular-nums mb-1.5">{{ row.win_rate }}<span class="text-xs">%</span></div><stat-bar :value="row.win_rate" display-text="" :color="getWinRateColor(row.win_rate)"></stat-bar></div></td>
            <td v-if="showGames" class="py-2 px-3 text-center">{{ (row.wins + row.losses) }}</td>
            <td class="max-md:hidden py-2 px-3 ">{{ row.kda }}</td>
            <td class="max-md:hidden py-2 px-3 ">{{ row.kdr }}</td>
            
            <template v-for="stat in shownStats" :key="stat.value">
              <td
                :class="{ flash: stat.flash }"
                class="py-2 px-3 text-center">
                <div v-if="statContainsMax(stat) && !esport">
                  <a class="inline-flex items-center text-header cursor-pointer link-row" role="button" @click="navigateToMaxStatMatch(row.hero, stat.value, row[stat.value])" :title="$t('Navigate to this match')">{{ showStatValue(stat.value, row[stat.value]) }}</a>
                </div>
                <div v-else-if="statisranktier(stat)">
                  {{ row[stat.value] }}
                </div>
                <div v-else>
                  {{ stat.value !== null ? showStatValue(stat.value, row[stat.value]) : '' }}
                </div>
              </td>
            </template>

    
          </tr>
        </tbody>
      </table>
      <!-- The filters matched no games: say so rather than leave a bare header row -->
      <p v-if="!shownData.length" class="text-center text-subtext py-6">{{ $t('No games match these filters.') }}</p>
      </div>
      </panel-box>
    </div>
    <!-- The load failed: the error page's card in place of the data -->
    <div v-else-if="loadError" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <!-- The same card in grey while the heroes load, the message on its tab -->
    <div v-else-if="isLoading || asyncLoading" class="max-w-[120rem] mx-auto px-4 md:px-8">
      <panel-box title="All Heroes" subtitle="00 heroes · averages are per game" :skeleton="true" class="relative md:!rounded-tl-none">
        <loading-component v-if="asyncLoading" :compact="true" :tab="true" :textoverride="true" :overrideimage="league?.loaderImage">{{ $t('This is taking longer than expected. A background task is computing your results. Please be patient.') }}</loading-component>
        <loading-component v-else :compact="true" :tab="true" :textoverride="true" :overrideimage="league?.loaderImage">{{ esport ? $t('Large amount of data. Please be patient.') : $t('Loading hero stats...') }}</loading-component>
        <template #right>
          <div class="relative">
            <custom-button class="invisible min-w-[11.75rem]" text="Choose columns" alt="" :ignoreclick="true" aria-hidden="true"></custom-button>
            <skeleton-box class="absolute inset-0"></skeleton-box>
          </div>
        </template>
        <table-skeleton :bare="true" :rows="10" :columns="['icon', 'bar', 'stat', 'text', 'text', 'stat', 'stat', 'stat', 'stat', 'stat', 'stat', 'stat']" :mobile-columns="['icon', 'bar', 'stat', 'stat']"></table-skeleton>
      </panel-box>
    </div>
    <!-- Over the window, not the card, on the dashboard -->
    <teleport to="body" :disabled="!bodyonly">
      <match-lookup v-if="matchIsLoading" :text="matchLookupText"></match-lookup>
      <div v-if="matchNotFound" class="fixed bottom-4 max-md:bottom-24 left-1/2 -translate-x-1/2 bg-red text-white px-4 py-2 rounded z-50">
        {{ $t("Couldn't find the match for that value.") }}
      </div>
    </teleport>
  </div>
</template>

<script>
import { layoutMedia, layoutWidth } from '../../../utils/layoutWidth';
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
import { scaleTableToFit } from '../../../utils/scaleTable';
import pageBody from '../../../utils/pageBody';
export default {
  name: 'PlayerHeroesAllStats',
  mixins: [pageBody],
  components: {
  },
  props: {
    filters: {
      type: Object,
      required: true
    },
    playerloadsetting: {
      type: [String, Boolean]
    },
    battletag: String,
    blizzid: String, 
    region: String,
    regionsmap: Object,
    urlparameters: [Object, Array],
    accountlevel: Number,
    isPatreon: Boolean,
    patreonUser: Boolean,
    gametypedefault: Array,
    // The league on its esports player pages (NGS, CCL, MastersClash, HeroesInternational, Other), with its filters from the URL
    esport: String,
    esportfilters: Object,
},
  data(){
    return {
      loadError: null,
      windowWidth: layoutWidth(),
      // A phone's two columns after Win Rate, in the order they were turned on
      phoneColumns: ['games_played', 'kda'],
      showOptions: false,
      isLoading: false,
      asyncLoading: false,
      matchIsLoading: false,
      matchLookupText: '',
      matchNotFound: false,
      cancelTokenSource: null,
      ngsSeason: this.esportfilters?.season ?? null,
      ngsDivision: this.esportfilters?.division ?? null,
      ngsTeam: this.esportfilters?.team ?? null,
      ngsFilterOptions: null,
infoText: "Select a hero below to view detailed stats for that hero. Use the search box above to filter the list of heroes. Or scroll down to the advanced section for table view.",
      gametype: null,
      data: null,
      sortKey: '',
      sortDir: 'desc',
      role: null,
      hero: null,
      minimumgames: 0,
      searchQuery: '',
      heroSearch: '',
      gamemap: null,
      season: null,
      startdate: null,
      enddate: null,
      stats: [
        { name: "Avg Assists", value: 'avg_assists', selected: true, flash: false},
        { name: "Avg Clutch Heals", value: 'avg_clutch_heals', selected: false, flash: false},
        { name: "Avg Creep Damage", value: 'avg_creep_damage', selected: false, flash: false},
        { name: "Avg Damage Taken", value: 'avg_damage_taken', selected: true, flash: false},
        { name: "Avg Deaths", value: 'avg_deaths', selected: true, flash: false},
        { name: "Avg Escapes", value: 'avg_escapes', selected: false, flash: false},
        { name: "Avg Experience Contribution", value: 'avg_experience_contribution', selected: true, flash: false},
        { name: "Avg First to Ten", value: 'avg_first_to_ten', selected: false, flash: false},
        { name: "Avg Game Length", value: 'avg_game_length', selected: false, flash: false},
        { name: "Avg Healing", value: 'avg_healing', selected: false, flash: false},
        { name: "Avg Hero Damage", value: 'avg_hero_damage', selected: true, flash: false},
        { name: "Avg Highest Kill Streak", value: 'avg_highest_kill_streak', selected: false, flash: false},
        { name: "Avg Kills", value: 'avg_kills', selected: true, flash: false},
        { name: "Avg Merc Camp Captures", value: 'avg_merc_camp_captures', selected: false, flash: false},
        { name: "Avg Minion Damage", value: 'avg_minion_damage', selected: false, flash: false},
        { name: "Avg Multikill", value: 'avg_multikill', selected: false, flash: false},
        { name: "Avg Outnumbered Deaths", value: 'avg_outnumbered_deaths', selected: false, flash: false},
        { name: "Avg Physical Damage", value: 'avg_physical_damage', selected: false, flash: false},
        { name: "Avg Protection Allies", value: 'avg_protection_allies', selected: false, flash: false},
        { name: "Avg Regen Globes", value: 'avg_regen_globes', selected: false, flash: false},
        { name: "Avg Rooting Enemies", value: 'avg_rooting_enemies', selected: false, flash: false},
        { name: "Avg Self Healing", value: 'avg_self_healing', selected: false, flash: false},
        { name: "Avg Siege Damage", value: 'avg_siege_damage', selected: true, flash: false},
        { name: "Avg Silencing Enemies", value: 'avg_silencing_enemies', selected: false, flash: false},
        { name: "Avg Spell Damage", value: 'avg_spell_damage', selected: false, flash: false},
        { name: "Avg Structure Damage", value: 'avg_structure_damage', selected: false, flash: false},
        { name: "Avg Stunning Enemies", value: 'avg_stunning_enemies', selected: false, flash: false},
        { name: "Avg Summon Damage", value: 'avg_summon_damage', selected: false, flash: false},
        { name: "Avg Takedowns", value: 'avg_takedowns', selected: false, flash: false},
        { name: "Avg Teamfight Damage Taken", value: 'avg_teamfight_damage_taken', selected: false, flash: false},
        { name: "Avg Teamfight Escapes", value: 'avg_teamfight_escapes', selected: false, flash: false},
        { name: "Avg Teamfight Healing", value: 'avg_teamfight_healing', selected: false, flash: false},
        { name: "Avg Teamfight Hero Damage", value: 'avg_teamfight_hero_damage', selected: false, flash: false},
        { name: "Avg Time CC Enemy Heroes", value: 'avg_time_cc_enemy_heroes', selected: false, flash: false},
        { name: "Avg Time on Fire", value: 'avg_time_on_fire', selected: false, flash: false},
        { name: "Avg Time Spent Dead", value: 'avg_time_spent_dead', selected: false, flash: false},
        { name: "Avg Town Kills", value: 'avg_town_kills', selected: false, flash: false},
        { name: "Avg Vengeance", value: 'avg_vengeance', selected: false, flash: false},
        { name: "Avg Watch Tower Captures", value: 'avg_watch_tower_captures', selected: false, flash: false},
        { name: "Avg Total Healing", value: 'combined_healing', selected: false, flash: false},
        { name: "KDA", value: 'kda', selected: false, flash: false},
        { name: "KDR", value: 'kdr', selected: false, flash: false},
        { name: "Losses", value: 'losses', selected: false, flash: false},
        { name: "Max Assists", value: 'max_assists', selected: false, flash: false},
        { name: "Max Clutch Heals", value: 'max_clutch_heals', selected: false, flash: false},
        { name: "Max Creep Damage", value: 'max_creep_damage', selected: false, flash: false},
        { name: "Max Damage Taken", value: 'max_damage_taken', selected: false, flash: false},
        { name: "Max Deaths", value: 'max_deaths', selected: false, flash: false},
        { name: "Max Escapes", value: 'max_escapes', selected: false, flash: false},
        { name: "Max Experience Contribution", value: 'max_experience_contribution', selected: false, flash: false},
        { name: "Max First to Ten", value: 'max_first_to_ten', selected: false, flash: false},
        { name: "Max Game Length", value: 'max_game_length', selected: false, flash: false},
        { name: "Max Healing", value: 'max_healing', selected: false, flash: false},
        { name: "Max Hero Damage", value: 'max_hero_damage', selected: false, flash: false},
        { name: "Max Highest Kill Streak", value: 'max_highest_kill_streak', selected: false, flash: false},
        { name: "Max Kills", value: 'max_kills', selected: false, flash: false},
        { name: "Max Merc Camp Captures", value: 'max_merc_camp_captures', selected: false, flash: false},
        { name: "Max Minion Damage", value: 'max_minion_damage', selected: false, flash: false},
        { name: "Max Multikill", value: 'max_multikill', selected: false, flash: false},
        { name: "Max Outnumbered Deaths", value: 'max_outnumbered_deaths', selected: false, flash: false},
        { name: "Max Physical Damage", value: 'max_physical_damage', selected: false, flash: false},
        { name: "Max Protection Allies", value: 'max_protection_allies', selected: false, flash: false},
        { name: "Max Regen Globes", value: 'max_regen_globes', selected: false, flash: false},
        { name: "Max Rooting Enemies", value: 'max_rooting_enemies', selected: false, flash: false},
        { name: "Max Self Healing", value: 'max_self_healing', selected: false, flash: false},
        { name: "Max Siege Damage", value: 'max_siege_damage', selected: false, flash: false},
        { name: "Max Silencing Enemies", value: 'max_silencing_enemies', selected: false, flash: false},
        { name: "Max Spell Damage", value: 'max_spell_damage', selected: false, flash: false},
        { name: "Max Structure Damage", value: 'max_structure_damage', selected: false, flash: false},
        { name: "Max Stunning Enemies", value: 'max_stunning_enemies', selected: false, flash: false},
        { name: "Max Summon Damage", value: 'max_summon_damage', selected: false, flash: false},
        { name: "Max Takedowns", value: 'max_takedowns', selected: false, flash: false},
        { name: "Max Teamfight Damage Taken", value: 'max_teamfight_damage_taken', selected: false, flash: false},
        { name: "Max Teamfight Escapes", value: 'max_teamfight_escapes', selected: false, flash: false},
        { name: "Max Teamfight Healing", value: 'max_teamfight_healing', selected: false, flash: false},
        { name: "Max Teamfight Hero Damage", value: 'max_teamfight_hero_damage', selected: false, flash: false},
        { name: "Max Time CC Enemy Heroes", value: 'max_time_cc_enemy_heroes', selected: false, flash: false},
        { name: "Max Time on Fire", value: 'max_time_on_fire', selected: false, flash: false},
        { name: "Max Time Spent Dead", value: 'max_time_spent_dead', selected: false, flash: false},
        { name: "Max Town Kills", value: 'max_town_kills', selected: false, flash: false},
        { name: "Max Vengeance", value: 'max_vengeance', selected: false, flash: false},
        { name: "Max Watch Tower Captures", value: 'max_watch_tower_captures', selected: false, flash: false},
        { name: "HP MMR Quick Match", value: 'qm_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier Quick Match", value: 'qm_rank_tier', selected: false, flash: false},
        { name: "HP MMR Unranked Draft", value: 'ud_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier Unranked Draft", value: 'ud_rank_tier', selected: false, flash: false},
        { name: "HP MMR Hero League", value: 'hl_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier Hero League", value: 'hl_rank_tier', selected: false, flash: false},
        { name: "HP MMR Team League", value: 'tl_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier Team League", value: 'tl_rank_tier', selected: false, flash: false},
        { name: "HP MMR Storm League", value: 'sl_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier Storm League", value: 'sl_rank_tier', selected: false, flash: false},
        { name: "HP MMR ARAM", value: 'ar_mmr_data', selected: false, flash: false},
        { name: "HP Rank Tier ARAM", value: 'ar_rank_tier', selected: false, flash: false},
        { name: "Wins", value: 'wins', selected: false, flash: false},

      ],
    }
  },
  created(){
    // The filters in the URL, as filterData writes them (?hero=, ?role= and ?map= also come from the single pages)
    const url = this.urlparameters;
    if (this.$urlValue(url, 'hero')) this.hero = this.$urlValue(url, 'hero');
    this.role = this.$urlList(url, 'role', this.filters.role.map(role => role.code))?.[0] ?? null;
    this.gamemap = this.$urlList(url, 'map', this.filters.game_maps.map(map => map.code));
    this.season = this.$urlList(url, 'season', this.filters.seasons.map(season => season.code))?.map(Number) ?? null;
    this.minimumgames = this.$urlList(url, 'minimum_games', this.filters.minimum_games.map(option => option.code))?.[0] ?? 0;
    // Phones start with fewer columns: kills, deaths, siege and hero damage
    if (layoutMedia('(max-width: 1023px)').matches) {
      this.stats.forEach(stat => {
        if (['avg_assists', 'avg_damage_taken', 'avg_experience_contribution'].includes(stat.value)) stat.selected = false;
      });
    }
    this.gametype = this.$urlList(url, 'game_type', this.filters.game_types_full.map(type => type.code)) || this.gametypedefault;
  },
  mounted() {
    // Phones and wider screens show different columns, so it follows the window
    this.onResize = () => { this.windowWidth = layoutWidth(); };
    window.addEventListener('resize', this.onResize);
    if(this.esport){
      this.getNgsData();
      return;
    }
if(this.playerloadsetting == null || this.playerloadsetting == true || this.playerloadsetting == "true"){
      this.getData();
    }
  },
  beforeUnmount() {
    window.removeEventListener('resize', this.onResize);
    this.cancelAxiosRequest();
  },

  beforeRouteLeave(to, from, next) {
    this.cancelAxiosRequest();
    next();
  },
  computed: {
    // The filter takes the hero's id; the page keeps its name
    heroInputId() {
      const match = this.hero ? this.filters.heroes.find(hero => hero.name === this.hero) : null;
      return match ? match.code : null;
    },
    league() {
      return this.esport ? this.$esportLeague(this.esport, this.esportfilters) : null;
    },
    ngsTeamOptions() {
      return [{ code: null, name: 'All' }, ...(this.ngsFilterOptions?.teams || []).map(name => ({ code: name, name: this.$ngsTeam(name).name }))];
    },
    ngsPlayerUrl() {
      return `${this.league.root}/Player/${this.battletag}/${this.blizzid}`;
    },
    filteredStats() {
      return this.stats.filter(stat => stat.name.toLowerCase().includes(this.searchQuery.toLowerCase()));
    },
    shownData() {
      const search = this.heroSearch.trim().toLowerCase();
      return search ? this.sortedData.filter(row => row.name.toLowerCase().includes(search) || this.$heroName(row.name).toLowerCase().includes(search)) : this.sortedData;
    },
    // Below the md breakpoint
    phone() {
      return this.windowWidth < 1024;
    },
    showGames() {
      return !this.phone || this.phoneColumns.includes('games_played');
    },
    // The stat columns the table shows: the chosen ones, or a phone's picks in the order they were turned on
    shownStats() {
      if (!this.phone) return this.selectedStats;
      return this.phoneColumns.map(value => this.stats.find(stat => stat.value === value)).filter(Boolean);
    },
    // The phone chooser's list: Games, then every stat, ticked when it's one of the two
    phoneChooserStats() {
      return [{ name: 'Games', value: 'games_played' }, ...this.stats].map(stat => ({ name: stat.name, value: stat.value, selected: this.phoneColumns.includes(stat.value) }));
    },
    selectedStatsCount() {
      return this.stats.filter(stat => stat.selected).length;
    },
    // Same order as the in-game scoreboard, then anything else picked
    selectedStats() {
      const order = ['avg_kills', 'avg_assists', 'avg_deaths', 'avg_siege_damage', 'avg_hero_damage', 'avg_damage_taken', 'avg_experience_contribution'];
      const rank = stat => (order.includes(stat.value) ? order.indexOf(stat.value) : order.length);
      return this.stats.filter(stat => stat.selected).sort((a, b) => rank(a) - rank(b));
    },
    sortedData() {
      if (!this.sortKey) return this.data;
      return this.data.slice().sort((a, b) => {
        const valA = a[this.sortKey];
        const valB = b[this.sortKey];
        if (this.sortDir === 'asc') {
          return valA < valB ? -1 : 1;
        } else {
          return valA > valB ? -1 : 1;
        }
      });
    },
    isOwner(){
      if(this.battletag == "Zemill" && this.blizzid == 67280 && this.region == 1){
        return true;
      }
      return false;
    },
  },
  watch: {
  },
  methods: {
    ngsParams(extra = {}) {
      return { ...this.league.params, battletag: this.battletag, blizz_id: this.blizzid, season: this.ngsSeason, division: this.ngsDivision, team: this.ngsTeam, ...extra };
    },
    ngsFilterChange(eventPayload) {
      const field = { Seasons: 'ngsSeason', Divisions: 'ngsDivision', Teams: 'ngsTeam' }[eventPayload.field];
      if (field) {
        this[field] = eventPayload.value;
      }
      const params = new URLSearchParams(this.league.params);
      if (this.ngsSeason) params.set('season', this.ngsSeason);
      if (this.ngsDivision) params.set('division', this.ngsDivision);
      if (this.ngsTeam) params.set('team', this.ngsTeam);
      const query = params.toString();
      history.pushState({}, '', window.location.pathname + (query ? `?${query}` : ''));
    },
    async getNgsData(){
      this.loadError = null;
      this.data = null;
      this.isLoading = true;
      try{
        const response = await this.$axios.post(`${this.league.api}/heroes`, this.ngsParams());
        this.ngsFilterOptions = response.data.filters;
        this.data = response.data.rows;
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getNgsData());
      }finally {
        this.isLoading = false;
        this.$nextTick(() => {
          const responsivetable = this.$refs.responsivetable;
          if (responsivetable && this.windowWidth < 1500) {
            scaleTableToFit(responsivetable, this.$refs.tablecontainer);
          }
        });
      }
    },
async getData(type){
  this.loadError = null;
      this.isLoading = true;

      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;

      try{
        const response = await this.pagePost("/api/v2/player/heroes/all", {
          battletag: this.battletag,
          blizz_id: this.blizzid,
          region: this.region,
          game_type: this.gametype,
          hero: this.hero,
          role: this.role,
          game_map: this.gamemap,
          minimumgames: this.minimumgames,
          type: "all",
          page: "hero",
          season: this.season,
          start_date: this.startdate,
          end_date: this.enddate,
        },
        {
          cancelToken: this.cancelTokenSource.token,
          onLoadStatus: (status, meta) => {
            if (meta.phase === 'polling') {
              this.asyncLoading = true;
            }
          },
        });
        this.data = response.data;
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());

      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
          this.isLoading = false;
          this.asyncLoading = false;
          this.$nextTick(() => {
          const responsivetable = this.$refs.responsivetable;
            if (responsivetable && this.windowWidth < 1500) {
              scaleTableToFit(responsivetable, this.$refs.tablecontainer);
            }
          });
        }
      }
    },
    cancelAxiosRequest() {
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled by user');
      }
    },
    filterData(filteredData){
      this.gametype = filteredData.multi["Game Type"] ? Array.from(filteredData.multi["Game Type"]) : this.gametype;
      this.role = filteredData.single["Role"] ? filteredData.single["Role"] : null;
      // The filter gives a hero id; the server takes the name.
      const hero = filteredData.single.Heroes
        ? this.filters.heroes.find(h => h.code === filteredData.single.Heroes)
        : null;
      this.hero = hero ? hero.name : null;
      this.minimumgames = filteredData.single["Minimum Games"] !== undefined ? (Number(filteredData.single["Minimum Games"]) ? filteredData.single["Minimum Games"] : 0) : this.minimumgames;
      this.gamemap = filteredData.multi.Map ? Array.from(filteredData.multi.Map) : null;


      this.season = filteredData.multi.Season ? Array.from(filteredData.multi.Season) : null;
      this.startdate = filteredData.single["From Date"] || null;
      this.enddate = filteredData.single["To Date"] || null;

      this.$setFilterUrl({ game_type: this.gametype, hero: this.hero, role: this.role, map: this.gamemap, season: this.season, minimum_games: Number(this.minimumgames) ? this.minimumgames : null });
      this.data = null;
      this.sortKey = '';
      this.sortDir ='asc';
      this.getData();
    },
    sortTable(key) {
      if (key === this.sortKey) {
        this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
      } else {
        this.sortDir = 'desc';
      }
      this.sortKey = key;
    },
    showGameTypeColumn(game_type){
      return this.gametype.includes(game_type);
    },
    getPlayerHeroPageUrl(hero){
      if (this.esport) {
        return `${this.ngsPlayerUrl}/Hero/${hero}${window.location.search}`;
      }
      return "/Player/" + this.battletag + "/" + this.blizzid + "/" + this.region + "/Hero/" + hero;
    },
    // The column picker's Apply: newly shown columns flash once
    applyColumns(values) {
      this.stats.forEach(stat => {
        const show = values.includes(stat.value);
        if (show && !stat.selected) {
          this.onCheckboxChange(stat);
        }
        stat.selected = show;
      });
    },
    isDisabled(stat) {
      return this.selectedStatsCount >= 15 && !stat.selected;
    },
    onCheckboxChange(inputStat) {
      inputStat.flash = true;
      setTimeout(() => {
            inputStat.flash = false;
          }, 1000);
    },
    showMatchNotFound() {
      this.matchNotFound = true;
      setTimeout(() => {
        this.matchNotFound = false;
      }, 3000);
    },
    statContainsMax(stat) {
      return stat.value.toLowerCase().includes('max');
    },
    statisranktier(stat){
      return stat.value.toLowerCase().includes('tier');
    },
    async navigateToMaxStatMatch(hero, stat, value){
      this.matchLookupText = `Finding replay with ${stat.replace(/_/g, ' ')} for hero ${hero.name}`;
      this.matchIsLoading = true;
      try{
        const response = await this.$axios.post("/api/v2/player/find/max/stat/match", {
          battletag: this.battletag,
          blizz_id: this.blizzid,
          region: this.region,
          game_type: this.gametype,
          hero: hero.name,
          role: this.role,
          game_map: this.gamemap,
          season: this.season,
          start_date: this.startdate,
          end_date: this.enddate,
          page: "hero",
          stat: stat,
          value: value,
          type: "all",
        });
        // A replay id, or null (or a failure body) when no match holds that value.
        const replayID = Number(response.data);

        if (Number.isInteger(replayID) && replayID > 0) {
          this.openMatch(replayID);
          return;
        } else {
          this.showMatchNotFound();
        }
      }catch(error){
        this.showMatchNotFound();
      }
      this.matchIsLoading = false;
    },
    showStatValue(stat, value) {
      var returnValue = null;
      if (value == null || value === undefined || isNaN(value)) {
        return 0;
      }
      
      if (value < 1000) {
        returnValue = value.toFixed(2);
      } else {
        returnValue = Math.round(value).toLocaleString('en-US');
      }
      if(stat == "avg_game_length" || stat == "max_game_length"){
        let valueInSeconds = value;
        const days = Math.floor(valueInSeconds / (24 * 3600));
        valueInSeconds %= 24 * 3600;
        const hours = Math.floor(valueInSeconds / 3600);
        valueInSeconds %= 3600;
        const minutes = Math.floor(valueInSeconds / 60);
        const secs = Math.floor(valueInSeconds % 60);

        let returnValue = "";

        if (days > 0) {
          returnValue += `${days} days, `;
        }
        if (hours > 0) {
          returnValue += `${hours} hours, `;
        }
        if (minutes > 0) {
          returnValue += `${minutes} minutes, `;
        }
        returnValue += `${secs} seconds`;

        return returnValue;

      }
      return returnValue;
    },
    getWinRateColor(win_rate){
      if(win_rate < 40){
        return "red";
      }else if(win_rate < 50){
        return "yellow";
      }
      return "blue";
    },
  }
}
</script>