<template>
  <div id="filter-label" class="relative" :class="compact ? 'min-w-0 w-full' : fit ? 'filter-fit max-md:w-full' : 'filter-fill max-md:w-full md:w-[12.5rem]'" data-filter-kind="single" :data-filter="text" :data-value="selectedOptions ?? ''" @keydown.esc="closeOptions">
    <!-- data-filter / data-value: the browser tests find each filter and read what it holds -->
    <div ref="trigger" @click="showOptions = !showOptions" class="flex flex-col gap-1.5 text-sm font-medium text-subtext cursor-pointer transition-colors" :class="compact ? 'p-0' : 'p-2'" @keydown="handleKeyPress" tabindex="0" role="button" aria-haspopup="listbox" :aria-expanded="showOptions ? 'true' : 'false'">
      <span v-if="!hidelabel" class="relative">
        <!-- The info icon sits beside the label, so a longer or larger label pushes it along instead of under it -->
        <span class="relative inline-flex items-center gap-1.5">{{ $t(label || text) }}
          <round-image v-if="showrankinfo" size="small"    icon="fas fa-info"   title="info"  popupsize="large" mobileClick="true">
            <slot>
              <div>
                <p class="max-sm:text-xs">{{ $t(rankInfo) }}</p>
              </div>
            </slot>
          </round-image>
        </span>
      </span> 
      <span :class="['overflow-hidden rounded bg-surface-3 hover:bg-surface-4 text-white flex items-center gap-2 min-w-0 w-full', large ? 'h-[3.125rem] px-3 text-xl' : 'h-[2.5rem] p-2', { 'ring-1 ring-teal': showOptions }]">
        <!-- fit: every option sits invisibly in the same cell, so the box is as wide as the longest one -->
        <!-- 1px down: Roboto sits its capitals 1px above centre -->
        <span class="grid min-w-0 relative top-[0.0625em]">
          <span class="font-bold px-1 text-nowrap truncate min-w-0 [grid-area:1/1]" v-if="selectedOptionsName !== ''">{{ selectedOptionsName }}</span>
          <span v-else-if="placeholder" class="px-1 text-nowrap truncate min-w-0 text-subtext [grid-area:1/1]">{{ $t(placeholder) }}</span>
          <template v-if="fit && !compact">
            <span v-for="value in values" :key="value.code" aria-hidden="true" class="font-bold px-1 text-nowrap invisible h-0 [grid-area:1/1]">{{ value.label || $t(value.name) }}</span>
          </template>
        </span>
        <basil-icon name="arrow" class="rotate-90 ml-auto shrink-0 text-xs transition-transform" :class="{ '-rotate-90': showOptions }"></basil-icon>
      </span>
    </div>
    <!-- I added a z-index here to make sure the dropdown was selectable, in case this breaks something later for you -->
    <!-- As wide as its longest option, lined up under the box, 0.375rem below it like the nav's menus -->
    <div v-if="showOptions" class="absolute w-max max-w-[calc(100vw-2rem)] overflow-hidden expandable-dropdown z-50 flex flex-col gap-2" :class="[compact ? 'left-0' : 'left-2', openUp ? 'bottom-full mb-1.5' : compact ? 'mt-1.5' : '-mt-0.5', { '!min-w-0': !nosearch }]">
      <input v-if="!nosearch" v-model="searchQuery" type="text" :placeholder="$t('Search')" class="w-full"/>
      <!-- The list scrolls under the dropdown's bottom padding, so options are cut at its edge -->
      <div class="max-h-80 overflow-y-auto overflow-x-hidden [scrollbar-gutter:stable] last:-mb-2 last:pb-2">
        <div class="flex flex-col gap-1" :class="{ 'pr-4 whitespace-nowrap': text === 'Stat Filter' }">
          <!-- The whole row picks its option: the label is tied to the radio -->
          <label v-for="value in filteredValues" :key="value.code" :for="idPrefix + value.code" class="select-none group flex items-center gap-3 px-3 py-2 rounded-[0.25rem] hover:bg-surface-3 transition-colors cursor-pointer" :class="{ 'whitespace-nowrap': hasPatchDates }">
            <input
              type="radio"
              :id="idPrefix + value.code"
              :value="value.code"
              :checked="isChecked(value.code)"
              @click="toggleSelectedOptions(value.code)"
              class="form-checkbox"
              :disabled="disabled"
            >
            <!-- A short code before the name, as in the login's regions -->
            <span v-if="value.badge" class="px-2 py-0.5 rounded-[0.375rem] bg-surface-1 text-sm font-bold text-white">{{ value.badge }}</span>
            <span :class="['text-sm transition-colors', isChecked(value.code) ? 'text-white' : 'text-subtext group-hover:text-white']">{{ value.detail ? $t(value.detail) : (value.label || $t(value.name)) }}</span>
            <span v-if="value.date_added" class="max-md:hidden ml-auto pl-4 pr-1 text-xs variable-text opacity-60" :title="$t('Added :date', { date: patchDate(value.date_added) })">{{ patchAge(value.date_added) }}</span>
          </label>
        </div>
      </div>
    </div>
  </div>
</template>


<script>
import { layoutWidth } from '../../utils/layoutWidth';
import { opensUp } from '../../utils/opensUp';
import { patchAge, patchDate } from '../../utils/patchAge';

// Shown beside the rank filters
const RANK_INFO = "Heroes Profile Rank is based on a custom MMR algorithm developed by Heroes Profile for approximating a player's skill. This rank does not correlate to in-game rank but the distribution of players in the Heroes Profile dataset. Wood rank is players who have played less than 50 games and cannot be accurately ranked.";

export default {
  name: 'SingleSelectFilter',
  components: {
  },
  props: {
    compact: { type: Boolean, default: false },
    // The 50px box with 20px text, for a form field beside a 50px button (the login card's Region)
    large: Boolean,
    // No label above the box, for rows that put it beside the box instead
    hidelabel: Boolean,
    values: Array,
    text: String,
    // What the box is called on screen, when it differs from text (the filter's key the pages read, e.g. Group Size shown as Party Size)
    label: String,
    defaultValue: {
      type: [String, Number, Boolean ]
    },
    trackclosure: Boolean,
    disabled: Boolean,
    showrankinfo: Boolean,
    disabledeselectfilters: Boolean,
    // No search box above the options, for short lists
    nosearch: Boolean,
    // Shown in the box until an option is picked
    placeholder: String,
    // As wide as the longest option instead of filling the row (Season, Group Size)
    fit: Boolean,
  },
  data(){
    return {
      showOptions: false,
      // On a dashboard, with no room under it
      openUp: false,
      selectedOptions: this.defaultValue || '',
      searchQuery: '',
    }
  },
  created(){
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
      return `single-${this.$.uid}-`;
    },
    rankInfo() {
      return RANK_INFO;
    },
    selectedOptionsName() {
      const selected = this.values.find(value => value.code === this.selectedOptions);
      return selected ? (selected.label || this.$t(selected.name)) : '';
    },
    filteredValues() {
      const query = this.searchText(this.searchQuery);
      return this.values.filter(value => {
        if (value.name && typeof value.name === 'string') {
          // Translated heroes and maps match on either name
          return this.searchText(`${value.name} ${value.label || this.$t(value.name)}`).includes(query);
        }
        return false;
      });
    },
    hasPatchDates() {
      return (this.values || []).some(value => value.date_added);
    },
  },
  watch: {
    selectedOptions: function (newVal) {
      this.$emit('input-changed', { field: this.text, value: newVal, type: 'single' });
    },
    showOptions: function (newVal) {
      this.openUp = false;
      if(newVal){
        this.$nextTick(() => { this.openUp = opensUp(this.$el); });
      }
      // Phones: a list opening below the screen is scrolled into view
      if(newVal && layoutWidth() < 1024){
        this.$nextTick(() => this.$el.querySelector('.expandable-dropdown')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
      }
      if(this.trackclosure && !newVal){
          this.$emit('dropdown-closed', newVal);
        }
      if(this.trackclosure && newVal){
        this.$emit('dropdown-opened');
      }
    }
  },
  methods: {
    // Lowercase, without accents or punctuation, so dva finds D.Va and etc finds E.T.C.
    searchText(text) {
      return text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\p{L}\p{N}\s]/gu, '').toLowerCase();
    },
    patchAge,
    patchDate,
    isChecked(value){
      if(value === this.selectedOptions){
        return true;
      }
      return false
    },
    handleClickOutside(event) {
      const dropdown = this.$el;
      if (dropdown && !dropdown.contains(event.target)) {
        this.showOptions = false;
      }
    },
    toggleSelectedOptions(value) {
      if(this.text === "Stat Filter"){
        this.selectedOptions = this.selectedOptions === value ? 'win_rate' : value;
      }else if ((this.text !== "Timeframe Type" && 
        this.text !== "Build Filter" && 
        this.text !== "Minimum Games" && 
        this.text !== "Mirror Matches" && 
        this.text !== "Talent Build Type" && 
        this.text !== "Type" && 
        this.text !== "Leaderboard Type") && !this.disabledeselectfilters
    ) {                                          
        this.selectedOptions = this.selectedOptions === value ? '' : value;
      } else {
        this.selectedOptions = value;
      }
    },
    closeOptions() {
      if (!this.showOptions) return;
      this.showOptions = false;
      this.$refs.trigger?.focus();
    },
    handleKeyPress(event) {
      // Enter, Space or Down opens the list and moves into it
      if (event.target !== event.currentTarget) return;
      if (['Enter', ' ', 'ArrowDown'].includes(event.key)) {
        event.preventDefault();
        this.showOptions = true;
        this.$nextTick(() => this.$el.querySelector('.expandable-dropdown input')?.focus());
        return;
      }
      const char = event.key;
      if (/^[a-z0-9]$/i.test(char)) {
        this.searchQuery += char;
      }
    },
  }
}
</script>

