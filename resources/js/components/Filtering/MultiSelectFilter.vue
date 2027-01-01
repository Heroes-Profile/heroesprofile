<template>
  <div id="filter-label" class="relative" :class="[compact ? 'min-w-0 w-full' : fit ? 'filter-fit max-md:w-full' : 'filter-fill max-md:w-full md:min-w-[12.5rem]']" data-filter-kind="multi" :data-filter="field || text" :data-value="JSON.stringify(selectedOptions)" @keydown.esc="closeOptions">
    <!-- data-filter / data-value: the browser tests find each filter and read what it holds -->
    <div ref="trigger" @click="showOptions = !showOptions" class="flex flex-col gap-1.5 text-sm font-medium text-subtext cursor-pointer transition-colors" :class="compact ? 'p-0' : 'p-2'" tabindex="0" role="button" aria-haspopup="listbox" :aria-expanded="showOptions ? 'true' : 'false'" @keydown.self="openFromKey">
      <span v-if="!hidelabel" :class="['relative transition-colors', { 'text-red': missingRequired }]">
        <!-- The info icon sits beside the label, so a longer or larger label pushes it along instead of under it -->
        <span class="relative inline-flex items-center gap-1.5">{{ $t(label || text) }}
          <round-image :popup-hoverable="true" v-if="infolink" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
            <div>
              <p class="max-sm:text-xs">{{ $t('Timeframes correspond to game patches.') }} <a :href="infolink" target="_blank" class="inline-flex items-center link-more">{{ $t('View the full patch & season history') }}</a></p>
            </div>
          </round-image>
          <round-image v-if="showrankinfo" size="small"    icon="fas fa-info"   title="info"  popupsize="large" mobileClick="true">
            <slot>
              <div>
                <p class="max-sm:text-xs">{{ $t(rankInfo) }}</p>
              </div>
            </slot>
          </round-image>
        </span>
      </span>



      
      <span :class="['h-[2.5rem] overflow-hidden rounded bg-surface-3 hover:bg-surface-4 text-white p-2 flex items-center gap-2 relative min-w-0 w-full', missingRequired ? 'ring-1 ring-red' : { 'ring-1 ring-teal': showOptions }]">
        <span class="flex min-w-0 gap-1">
          <!-- 1px down: Roboto sits its capitals 1px above centre -->
          <span v-if="toggletabs" class="whitespace-nowrap font-bold px-1 shrink-0 relative top-[0.0625em]">{{ $t(toggleside === 'right' ? toggletabs[1] : toggletabs[0]) }}</span>
          <!-- fit: the options and the "6 of 6 selected" summary sit invisibly in the same cell, so the box is as wide as the longest -->
          <span class="grid min-w-0 relative top-[0.0625em]">
            <span v-if="selectedOptions.length" class="font-bold px-1 truncate min-w-0 [grid-area:1/1]">{{ selectedlabel || (allSelected ? $t('All') : selectedOptions.length <= 3 ? selectedOptionsName.join(', ') : $t(':selected of :total selected', { selected: selectedOptions.length, total: values.length })) }}</span>
            <!-- Nothing picked in a filter that needs a pick is none, not all -->
            <span v-else-if="placeholder || missingRequired" class="font-bold px-1 truncate min-w-0 [grid-area:1/1]">{{ $t(missingRequired ? 'None' : placeholder) }}</span>
            <template v-if="fit && !compact">
              <span v-for="label in fitLabels" :key="label" aria-hidden="true" class="font-bold px-1 whitespace-nowrap invisible h-0 [grid-area:1/1]">{{ label }}</span>
            </template>
          </span>
        </span>
        <!-- Clears the filter without opening it -->
        <button v-if="clearable" type="button" class="ml-auto shrink-0 w-5 h-5 -my-1 rounded-full flex items-center justify-center text-subtext hover:text-white hover:bg-surface-2 transition-colors" :aria-label="$t('Clear')" :title="$t('Clear')" @click.stop="clearSelection">
          <basil-icon name="cross" class="text-2xs"></basil-icon>
        </button>
        <basil-icon name="arrow" :class="['rotate-90 shrink-0 text-xs transition-transform', { 'ml-auto': !clearable, '-rotate-90': showOptions }]"></basil-icon>
      </span>
    </div>
    <!-- I added a z-index here to make sure the dropdown was selectable, in case this breaks something later for you -->
    <!-- As wide as its longest option, lined up under the box, 0.375rem below it like the nav's menus -->
    <div v-if="showOptions" class="absolute w-max max-w-[calc(100vw-2rem)] overflow-hidden expandable-dropdown z-50" :class="['!min-w-0', compact ? 'left-0' : 'left-2', openUp ? 'bottom-full mb-1.5' : compact ? 'mt-1.5' : '-mt-0.5']">
      <div class="flex flex-col gap-1">
        <!-- Across the dropdown, with a little more room before the search under it -->
        <div v-if="toggletabs" class="mb-1">
          <tab-button :tab1text="$t(toggletabs[0])" :tab2text="$t(toggletabs[1])" :ignoreclick="true" :small="true" :full="true"
            :overridedefaultside="toggleside"
            @tab-click="handleToggle"
          ></tab-button>
        </div>
        <input v-if="!nosearch" v-model="searchQuery" type="text" :placeholder="$t('Search')" class="w-full"/>
        <!-- Heading checkboxes stand in for Select All, unless selectall asks for both; with headings, Expand / Collapse all beside it -->
        <div v-if="((!headings || selectall) && !groupbyyear) || headingRows.length" class="flex items-center gap-2">
          <label v-if="(!headings || selectall) && !groupbyyear" :for="idPrefix + 'select-all'" class="flex-1 select-none whitespace-nowrap group flex items-center gap-3 px-3 py-2 rounded-[0.25rem] hover:bg-surface-3 transition-colors cursor-pointer">
            <input 
            type="checkbox" 
            :id="idPrefix + 'select-all'"
            :checked="selectAllChecked"
            @click="toggleAll"
            class="form-checkbox"
            >
            <span :class="['text-sm transition-colors', selectAllChecked ? 'text-white' : 'text-subtext group-hover:text-white']">{{ $t('Select All') }}</span>
          </label>
          <button v-if="headingRows.length" type="button" class="ml-auto h-7 px-3 flex items-center gap-2 text-xs text-subtext hover:text-white transition-colors whitespace-nowrap" @click.stop="setAllCollapsed(!anyCollapsed)">
            {{ anyCollapsed ? $t('Expand all') : $t('Collapse all') }}
            <basil-icon name="arrow-small" :class="['text-xs transition-transform', anyCollapsed ? 'rotate-90' : '-rotate-90']"></basil-icon>
          </button>
        </div>
        <!-- pr-3 keeps the longest option clear of the scrollbar -->
        <!-- Last in the dropdown, the list scrolls under its bottom padding, so options are cut at the dropdown's edge -->
        <!-- With dates: rows share the list's columns (name, date, fold button), so the dates line up after the longest name -->
        <div class="max-h-80 overflow-y-auto overflow-x-hidden [scrollbar-gutter:stable] pr-1 last:-mb-2 last:pb-2 flex flex-col gap-1" :class="{ 'grid grid-cols-[auto_auto_auto]': datesShown }">
          <template v-for="row in visibleRows" :key="row.key">
          <label v-if="row.heading" :for="idPrefix + row.key" class="select-none whitespace-nowrap group flex items-center gap-3 px-3 py-2 rounded-[0.25rem] hover:bg-surface-3 transition-colors cursor-pointer" :class="[indentClass(row.depth), rowColumnsClass, { 'opacity-40': !row.codes.some(code => isSelectable(code)) }]" :title="!row.codes.some(code => isSelectable(code)) ? grouplimittext : null">
            <!-- mr-8 widens the dropdown, leaving room between the names and the fold buttons -->
            <span class="flex items-center gap-3 mr-8">
            <input
            type="checkbox"
            :id="idPrefix + row.key"
            :checked="row.codes.every(code => selectedOptions.includes(code))"
            :indeterminate="row.codes.some(code => selectedOptions.includes(code)) && !row.codes.every(code => selectedOptions.includes(code))"
            @click="toggleHeading(row, $event)"
            class="form-checkbox"
            >
            <span class="text-sm font-bold text-white">{{ typesHidden && row.short ? row.short : $t(row.name) }}</span>
            </span>
            <!-- The dates its builds ran, as the age beside each build -->
            <span v-if="datesShown && headingRanges[row.key]" class="text-xs variable-text opacity-60" :title="headingRanges[row.key].title">{{ headingRanges[row.key].text }}</span>
            <!-- Folds the options under this heading away -->
            <button type="button" :class="{ 'col-start-3': datesShown }" class="ml-auto -my-1 -mr-1 w-7 h-7 shrink-0 rounded flex items-center justify-center text-subtext hover:text-white hover:bg-surface-4 transition-colors" :aria-expanded="!isCollapsed(row.key)" :title="isCollapsed(row.key) ? $t('Expand') : $t('Collapse')" @click.prevent.stop="toggleCollapsed(row.key)">
              <i :class="['fas text-xs', isCollapsed(row.key) ? 'fa-plus' : 'fa-minus']"></i>
            </button>
          </label>
          <label v-else :for="idPrefix + row.value.code" class="select-none whitespace-nowrap group flex items-center gap-3 px-3 py-2 rounded-[0.25rem] hover:bg-surface-3 transition-colors cursor-pointer" :class="[indentClass(row.depth), rowColumnsClass, { 'opacity-40': !isSelectable(row.value.code) }]" :title="!isSelectable(row.value.code) ? grouplimittext : null">
            <span class="flex items-center gap-3">
            <input
            type="checkbox"
            :id="idPrefix + row.value.code"
            :value="row.value.code"
            :checked="selectedOptions.includes(row.value.code)"
            @change="toggleOption(row.value.code, $event)"
            class="form-checkbox"
            >
            <!-- A short code in a chip, then what it covers (the regions) -->
            <span v-if="row.value.badge" class="px-2 py-0.5 rounded-[0.375rem] bg-surface-1 text-sm font-bold text-white">{{ row.value.badge }}</span>
            <span :class="['text-sm transition-colors', selectedOptions.includes(row.value.code) ? 'text-white' : 'text-subtext group-hover:text-white']">{{ groupbyyear ? seasonLabel(row.value.name) : (row.value.detail ? $t(row.value.detail) : (row.value.label || $t(row.value.name))) }}</span>
            </span>
            <span v-if="datesShown && row.value.date_added" class="pr-1 text-xs variable-text opacity-60" :title="$t('Added :date', { date: patchDate(row.value.date_added) })">{{ patchAge(row.value.date_added) }}</span>
            <!-- A season: the months it ran, as a timeframe heading's -->
            <span v-else-if="datesShown && row.value.start_date" class="pr-1 text-xs variable-text opacity-60" :title="seasonRange(row.value).title">{{ seasonRange(row.value).text }}</span>
          </label>
          </template>
        </div>
        <!-- The patch types and dates fold away, and stay that way, as the Tier List on Global Hero -->
        <div v-if="hasPatchDates || hasHeadingTypes" class="flex justify-end gap-4 px-3">
          <button v-if="hasHeadingTypes" type="button" class="h-7 flex items-center gap-2 text-xs text-subtext hover:text-white transition-colors" :aria-expanded="!typesHidden" @click.stop="toggleTypes">
            {{ typesHidden ? $t('Show types') : $t('Hide types') }}
            <basil-icon name="arrow-small" :class="['text-xs transition-transform', typesHidden ? 'rotate-90' : '-rotate-90']"></basil-icon>
          </button>
          <button v-if="hasPatchDates" type="button" class="h-7 flex items-center gap-2 text-xs text-subtext hover:text-white transition-colors" :aria-expanded="!datesHidden" @click.stop="toggleDates">
            {{ datesHidden ? $t('Show dates') : $t('Hide dates') }}
            <basil-icon name="arrow-small" :class="['text-xs transition-transform', datesHidden ? 'rotate-90' : '-rotate-90']"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- Asked before a pick swaps out the first group picked -->
    <modal-box v-if="pendingSelection" :title="pendingSelection.title" width="max-w-[34rem]" @close="pendingSelection = null">
      <p class="text-center">{{ pendingSelection.text }}</p>
      <template #footer>
        <div class="flex flex-wrap justify-center gap-3">
          <custom-button :ignoreclick="true" :alt="'Cancel'" @click="pendingSelection = null">{{ $t('Cancel') }}</custom-button>
          <custom-button class="font-semibold" :ignoreclick="true" :alt="'Continue'" @click="confirmSelection">{{ $t('Continue') }}</custom-button>
          <custom-button v-if="pendingSelection.login" :href="'/Authenticate/Battlenet'" :text="'Log in with Battle.net'" :alt="'Log in with Battle.net'" :color="'teal'"></custom-button>
        </div>
      </template>
    </modal-box>
  </div>
</template>

<script>
import { layoutWidth } from '../../utils/layoutWidth';
  import { opensUp } from '../../utils/opensUp';
  import { patchAge, patchDate } from '../../utils/patchAge';
  import { formatDate } from '../../utils/formatGameDate';
  import Cookies from 'js-cookie';

// Shown beside the rank filters
const RANK_INFO = "Heroes Profile Rank is based on a custom MMR algorithm developed by Heroes Profile for approximating a player's skill. This rank does not correlate to in-game rank but the distribution of players in the Heroes Profile dataset. Wood rank is players who have played less than 50 games and cannot be accurately ranked.";

  export default {
    name: 'MultiSelectFilter',
    components: {
    },
    props: {
      // As wide as the longest option instead of filling the row (Season)
      fit: Boolean,
      compact: { type: Boolean, default: false },
      // No label above the box, for rows that put it beside the box instead
      hidelabel: Boolean,
      // Shown in the box while nothing is ticked
      placeholder: String,
      values: Array,
      text: String,
      // What the box is called on screen, when it differs from text (the filter's key the pages read, e.g. Group Size shown as Party Size)
      label: String,
      defaultValue: Array,
      trackclosure: Boolean,
      showrankinfo: Boolean,
      infolink: String,
      // Returns an option's group from its code. Once maxgroups are picked, the other groups grey out.
      groupby: Function,
      maxgroups: { type: Number, default: 1 },
      selectall: Boolean,
      // Hover text on a greyed-out option
      grouplimittext: String,
      // Confirmation text when a greyed-out pick deselects the first group picked; given that group
      groupswaptext: Function,
      // Shown when Select All stops at maxgroups
      selectalllimittext: String,
      // When set, picking into a second group asks for confirmation with this text
      // Returns an option's headings, outermost first: [{ key, name }]. Options are listed indented under them.
      headings: Function,
      // Lists "2026 Season 3"-style options under a heading per year
      groupbyyear: Boolean,
      // Replaces the closed dropdown's list of picked names
      selectedlabel: String,
      // A Timeframes or Game Type pick the page doesn't need: empty reads as the placeholder (All), not a red None
      optional: Boolean,
      // Name sent with input-changed when it differs from the label
      field: String,
      // Two labels for a switch at the top of the dropdown; flipping it clears the selection and emits toggle-click
      toggletabs: Array,
      toggleside: { type: String, default: 'left' },
      // No search box above the options, for short lists
      nosearch: Boolean,
    },
    data(){
      return {
        showOptions: false,
        // On a dashboard, with no room under it
        openUp: false,
        // Headings folded shut, by key; set the first time the list opens
        collapsed: null,
        datesHidden: Cookies.get('timeframeDatesHidden') !== 'false',
        typesHidden: Cookies.get('timeframeTypesHidden') === 'true',
        selectedOptions: this.defaultValue || [],
        // A pick waiting on the second-group warning
        pendingSelection: null,
        searchQuery: '',
      }
    },
    created(){
      if(this.text == "Timeframes" || this.text == "Game Type"){
        this.$emit('input-changed', { field: this.field || this.text, value: this.selectedOptions, type: 'multi' });
      }
    },
    mounted() {
      document.addEventListener("click", this.handleClickOutside);
    },
    beforeUnmount() {
      document.removeEventListener("click", this.handleClickOutside);
    },
    computed: {
      // Each filter's own ids, so two filters with the same codes don't share labels
      idPrefix() {
        return `multi-${this.$.uid}-`;
      },
      // Something picked. Emptying Timeframes or Game Type is allowed: they read None, turn red and Filter waits for a pick
      clearable() {
        return this.selectedOptions.length > 0;
      },
      rankInfo() {
        return RANK_INFO;
      },
      // The widest things the box can show, for fit
      fitLabels() {
        const names = this.values.map(value => (this.groupbyyear ? this.seasonLabel(value.name) : (value.label || this.$t(value.name))));
        return [...new Set([...names, this.$t(':selected of :total selected', { selected: this.values.length, total: this.values.length })])];
      },
      selectedOptionsName() {
        return this.selectedOptions.map(code => {
          const value = this.values.find(v => v.code === code);
          if (!value) return '';
          // Seasons are named "2026 Season 3"
          const season = this.groupbyyear && String(value.name).match(/^(\d{4}) Season (.+)$/);
          if (season) return this.$t(':year Season :season', { year: season[1], season: season[2] });
          return value.label || this.$t(value.name);
        });
      },
      // Timeframes and Game Type need at least one pick: empty, the label and box turn red and Filter is off
      missingRequired(){
        return !this.optional && (this.text === 'Timeframes' || this.text === 'Game Type') && this.selectedOptions.length == 0;
      },
      // Options with their headings in between, each heading holding the codes under it
      rows() {
        const headingsOf = this.headings
          || (this.groupbyyear ? code => this.yearHeadingOf(code) : null);
        if(!headingsOf){
          return (this.values || []).map(value => ({ key: 'value-' + value.code, value, depth: 0 }));
        }

        const rows = [];
        let open = [];
        (this.values || []).forEach(value => {
          const headings = headingsOf(value.code);
          headings.forEach((heading, depth) => {
            if(open[depth]?.key !== 'heading-' + heading.key){
              const row = { key: 'heading-' + heading.key, heading: true, name: heading.name, short: heading.short, depth, codes: [], parents: open.slice(0, depth).map(parent => parent.key) };
              rows.push(row);
              open = [...open.slice(0, depth), row];
            }
          });
          open.slice(0, headings.length).forEach(row => row.codes.push(value.code));
          rows.push({ key: 'value-' + value.code, value, depth: headings.length, parents: open.slice(0, headings.length).map(parent => parent.key) });
        });
        return rows;
      },
      // The codes matching the search, or null when nothing is typed
      matchingCodes() {
        const query = this.searchText(this.searchQuery);
        if(!query){
          return null;
        }
        return new Set((this.values || []).filter(value => {
          const shown = this.groupbyyear ? this.seasonLabel(value.name) : (value.detail ? this.$t(value.detail) : (value.label || this.$t(value.name)));
          // Translated heroes and maps match on either name
          return this.searchText(`${value.name} ${shown} ${value.badge || ''}`).includes(query);
        }).map(value => value.code));
      },
      // The rows not folded away under a collapsed heading; while searching, the matches and their headings
      visibleRows() {
        if(this.matchingCodes){
          return this.rows.filter(row => row.heading ? row.codes.some(code => this.matchingCodes.has(code)) : this.matchingCodes.has(row.value.code));
        }
        if(!this.collapsed){
          return this.rows;
        }
        return this.rows.filter(row => !(row.parents || []).some(key => this.collapsed[key]));
      },
      // Each heading's first build to the next heading's first build at its level, or Present for the newest
      headingRanges() {
        const added = {};
        (this.values || []).forEach(value => {
          if(value.date_added){
            added[value.code] = value.date_added;
          }
        });

        const starts = this.rows.filter(row => row.heading).map(row => {
          const dates = row.codes.map(code => added[code]).filter(Boolean).map(date => new Date(date)).filter(date => !isNaN(date.getTime()));
          return { row, start: dates.length ? new Date(Math.min(...dates)) : null };
        });

        const ranges = {};
        starts.forEach(({ row, start }) => {
          if(!start){
            return;
          }
          const later = starts.filter(other => other.row.depth === row.depth && other.start && other.start > start).map(other => other.start);
          const end = later.length ? new Date(Math.min(...later)) : null;
          const month = date => formatDate(date, { month: 'short', year: 'numeric' });
          const day = date => formatDate(date, { dateStyle: 'long' });
          ranges[row.key] = {
            text: end ? (month(start) === month(end) ? month(start) : month(start) + ' – ' + month(end)) : month(start) + ' – ' + this.$t('Present'),
            title: day(start) + ' – ' + (end ? day(end) : this.$t('Present')),
          };
        });
        return ranges;
      },
      datesShown() {
        return this.hasPatchDates && !this.datesHidden;
      },
      rowColumnsClass() {
        return this.datesShown ? 'grid grid-cols-subgrid col-span-3 gap-x-6' : '';
      },
      hasHeadingTypes() {
        return this.rows.some(row => row.heading && row.short);
      },
      hasPatchDates() {
        return (this.values || []).some(value => value.date_added || value.start_date);
      },
      headingRows() {
        return this.rows.filter(row => row.heading);
      },
      anyCollapsed() {
        return this.headingRows.some(row => this.isCollapsed(row.key));
      },
      // Every option ticked reads All, not "6 of 6 selected"
      allSelected() {
        return (this.values || []).length > 1 && this.selectedOptions.length === this.values.length;
      },
      selectableValues() {
        if(!this.groupby){
          return this.values;
        }

        const groups = this.groupsOf(this.selectedOptions);
        if(groups.length < this.maxgroups){
          return this.values;
        }

        return this.values.filter(value => groups.includes(this.groupby(value.code)));
      },
      // Select All covers the options the search shows
      selectAllValues() {
        return this.matchingCodes ? this.selectableValues.filter(value => this.matchingCodes.has(value.code)) : this.selectableValues;
      },
      selectAllChecked() {
        return this.selectAllValues.length > 0 && this.selectAllValues.every(value => this.selectedOptions.includes(value.code));
      },
      inputWidth() {
        return this.selectedOptions.length > 3 ? 'auto' : '200px';
      },
    },
    watch: {
      // Pages that pass back what this emits (Match History's Role and Heroes) would loop on a fresh copy
      defaultValue: function (newVal) {
        const next = newVal || [];
        if(next.length === this.selectedOptions.length && next.every(code => this.selectedOptions.includes(code))){
          return;
        }
        this.selectedOptions = [...next];
      },
      selectedOptions: function (newVal) {
        this.$emit('input-changed', { field: this.field || this.text, value: newVal, type: 'multi' });
      },
      showOptions: function (newVal) {
      this.openUp = false;
      // Phones: a list opening below the screen is scrolled into view
      if(newVal && layoutWidth() < 1024){
        this.$nextTick(() => this.$el.querySelector('.expandable-dropdown')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
      }
      if(newVal && this.collapsed === null){
        this.collapseUnused();
      }
      if(newVal){
        this.$nextTick(() => { this.openUp = opensUp(this.$el); });
      }
      if(this.trackclosure && !newVal){
          this.$emit('dropdown-closed', newVal);
        }
      if(this.trackclosure && newVal){
        this.$emit('dropdown-opened');
      }
      },
    },
    methods: {
      // Enter, Space or Down opens the list and moves into it
      openFromKey(event) {
        if (!this.nosearch && /^[a-z0-9]$/i.test(event.key)) {
          this.searchQuery += event.key;
          return;
        }
        if (!['Enter', ' ', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        this.showOptions = true;
        this.$nextTick(() => this.$el.querySelector('.expandable-dropdown input')?.focus());
      },
      closeOptions() {
        if (!this.showOptions) return;
        this.showOptions = false;
        this.$refs.trigger?.focus();
      },
      // Only the headings holding a picked option stay open, or the first ones when nothing is picked
      collapseUnused() {
        const headings = this.rows.filter(row => row.heading);
        const picked = headings.filter(row => row.codes.some(code => this.selectedOptions.includes(code)));
        const open = new Set(picked.length ? picked.map(row => row.key) : headings.filter((row, index) => headings.findIndex(other => other.depth === row.depth) === index).map(row => row.key));
        this.collapsed = Object.fromEntries(headings.filter(row => !open.has(row.key)).map(row => [row.key, true]));
      },
      isCollapsed(key) {
        return !!this.collapsed?.[key];
      },
      toggleCollapsed(key) {
        this.collapsed = { ...this.collapsed, [key]: !this.isCollapsed(key) };
      },
      setAllCollapsed(collapse) {
        this.collapsed = Object.fromEntries(this.headingRows.map(row => [row.key, collapse]));
      },
      // "2026 Season 3" under its year's heading: "Season 3", in the page's language
      seasonLabel(name) {
        const rest = String(name).split(' ').slice(1).join(' ');
        const numbered = rest.match(/^Season (.+)$/);
        return numbered ? this.$t('Season :season', { season: numbered[1] }) : this.$t(rest);
      },
      // Lowercase, without accents or punctuation, so dva finds D.Va and etc finds E.T.C.
      searchText(text) {
        return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\p{L}\p{N}\s]/gu, '').toLowerCase();
      },
      patchAge,
      patchDate,
      handleClickOutside(event) {
        const dropdown = this.$el;
        if (dropdown && !dropdown.contains(event.target)) {
          this.showOptions = false;
        }
      },
      handleToggle(side) {
        if(side === this.toggleside){
          return;
        }
        this.selectedOptions = [];
        this.$emit('toggle-click', side);
      },
      isSelectable(code) {
        return this.selectableValues.some(value => value.code === code);
      },
      yearHeadingOf(code) {
        const year = String(this.values.find(value => value.code === code)?.name || '').split(' ')[0];
        return year ? [{ key: 'year-' + year, name: year }] : [];
      },
      indentClass(depth) {
        // On top of the row's own px-3
        return ['', 'pl-9', 'pl-[3.75rem]'][depth] || '';
      },
      groupsOf(codes) {
        return [...new Set(codes.map(code => this.groupby(code)))];
      },
      // Holds a pick past maxgroups (which deselects the first group picked) until it's confirmed;
      // the clicked checkbox goes back until then
      setSelection(next, event) {
        let pending = null;
        if(this.groupby && this.groupsOf(next).length > this.maxgroups){
          const first = this.groupby(this.selectedOptions[0]);
          pending = {
            title: this.$t('Too many major patches'),
            text: this.groupswaptext ? this.groupswaptext(first) : this.grouplimittext,
            selection: next.filter(code => this.groupby(code) !== first),
            // Logging in lifts the limit
            login: !window.loggedIn,
          };
        }

        if(pending){
          if(event){
            event.target.checked = !event.target.checked;
          }
          this.pendingSelection = pending;
          return;
        }
        this.selectedOptions = next;
      },
      confirmSelection() {
        this.selectedOptions = this.pendingSelection.selection;
        this.pendingSelection = null;
      },
      toggleOption(code, event) {
        this.setSelection(this.selectedOptions.includes(code) ? this.selectedOptions.filter(picked => picked !== code) : [...this.selectedOptions, code], event);
      },
      toggleTypes() {
        this.typesHidden = !this.typesHidden;
        Cookies.set('timeframeTypesHidden', this.typesHidden ? 'true' : 'false', { expires: 365, path: '/' });
      },
      // Start to end month, or to Present while it runs
      seasonRange(value) {
        const start = new Date(value.start_date);
        const end = value.end_date ? new Date(value.end_date) : null;
        const running = !end || end > new Date();
        const month = date => formatDate(date, { month: 'short', year: 'numeric' });
        const day = date => formatDate(date, { dateStyle: 'long' });
        return {
          text: month(start) + ' – ' + (running ? this.$t('Present') : month(end)),
          title: day(start) + ' – ' + (running ? this.$t('Present') : day(end)),
        };
      },
      toggleDates() {
        this.datesHidden = !this.datesHidden;
        Cookies.set('timeframeDatesHidden', this.datesHidden ? 'true' : 'false', { expires: 365, path: '/' });
      },
      toggleHeading(row, event) {
        if(row.codes.every(code => this.selectedOptions.includes(code))){
          this.selectedOptions = this.selectedOptions.filter(code => !row.codes.includes(code));
          return;
        }

        this.setSelection([...this.selectedOptions, ...row.codes.filter(code => !this.selectedOptions.includes(code))], event);
      },
      clearSelection() {
        this.selectedOptions = [];
      },
      toggleAll() {
        if(this.matchingCodes){
          const codes = this.selectAllValues.map(value => value.code);
          this.selectedOptions = this.selectAllChecked
            ? this.selectedOptions.filter(code => !codes.includes(code))
            : [...this.selectedOptions, ...codes.filter(code => !this.selectedOptions.includes(code))];
          return;
        }

        let selectable = this.selectableValues;

        // The groups already picked, topped up in list order to maxgroups
        if(this.groupby){
          const groups = this.groupsOf(this.selectedOptions);
          for(const value of this.values){
            if(groups.length >= this.maxgroups) break;
            const group = this.groupby(value.code);
            if(!groups.includes(group)) groups.push(group);
          }
          selectable = this.values.filter(value => groups.includes(this.groupby(value.code)));
        }

        if (this.selectedOptions.length === selectable.length) {
          this.selectedOptions = [];
        } else if (this.groupby && this.selectalllimittext && this.groupsOf(this.values.map(value => value.code)).length > this.maxgroups) {
          this.pendingSelection = {
            title: this.$t('Too many major patches'),
            text: this.selectalllimittext,
            selection: selectable.map(value => value.code),
            login: !window.loggedIn,
          };
        } else {
          this.setSelection(selectable.map(value => value.code));
        }
      },
    }
  }
</script>