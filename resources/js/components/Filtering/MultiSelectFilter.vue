<template>
  <div id="filter-label" class="relative" :class="[compact ? 'min-w-0 w-full' : 'max-md:w-[40%]', { 'bg-red': highlighttimesframes }]">
    <div @click="showOptions = !showOptions" class="flex flex-col text-sm font-medium text-gray-700 cursor-pointer transition-colors" :class="compact ? 'p-0' : 'p-2'">
      <span class="relative">
        <span class="relative">{{ this.text }}
          <round-image v-if="infolink" class="mt-2" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true" :hidedelay="1000" style="position:absolute; bottom:0; right:-25px;">
            <div>
              <p class="max-sm:text-xs">Timeframes correspond to game patches. <a :href="infolink" target="_blank" class="link">View the full patch & season history.</a></p>
            </div>
          </round-image>
          <round-image v-if="showrankinfo" class="mt-2"  size="small"    icon="fas fa-info"   title="info"  popupsize="large" mobileClick="true" style="position:absolute; bottom:0; right:-25px;">
            <slot>
              <div>
                <p class="max-sm:text-xs">Heroes Profile Rank is based on a custom MMR algorithm developed by Heroes Profile for approximating a player's skill. This rank does not correlate to in-game rank but the distribution of players in the Heroes Profile dataset. Wood rank is players who have played less than 50 games and cannot be accurately ranked.</p>
              </div>
            </slot>
          </round-image>
        </span>
      </span>



      
      <span class="h-[40px] overflow-hidden hover:bg-teal border-solid border-[1px] border-white bg-blue p-2 flex relative" :class="compact ? 'min-w-0 w-full' : 'md:min-w-[200px]'">
        <span v-if="toggletabs" class="uppercase whitespace-nowrap font-bold px-1 flex no-wrap">{{ toggleside === 'right' ? toggletabs[1] : toggletabs[0] }}</span>
        <span v-if="selectedOptions.length <= 3" v-for="name in selectedOptionsName" class="uppercase whitespace-nowrap  font-bold  bg-teal rounded px-1 mx-1 flex no-wrap">{{ name }}</span>
        <span v-else-if="selectedOptions.length > 3" class="uppercase whitespace-nowrap  font-bold  bg-teal rounded px-1 mx-1 flex no-wrap">{{ selectedOptions.length }} of {{ values.length }} selected</span>
      </span>
    </div>
    <!-- I added a z-index here to make sure the dropdown was selectable, in case this breaks something later for you -->
    <div v-if="showOptions" class="absolute left-0 mt-2 w-full bg-white border border-gray-300 rounded shadow-lg expandable-dropdown z-50">
      <div class="space-y-2 p-2">
        <div v-if="toggletabs" class="flex justify-center">
          <tab-button :tab1text="toggletabs[0]" :tab2text="toggletabs[1]" :ignoreclick="true" :small="true"
            :overridedefaultside="toggleside"
            @tab-click="handleToggle"
          ></tab-button>
        </div>
        <div class="whitespace-nowrap">
          <input 
          type="checkbox" 
          id="select-all" 
          :checked="selectedOptions.length === selectableValues.length"
          @click="toggleAll"
          class="form-checkbox h-5 w-5 text-indigo-600"
          >
          <label for="select-all" class="ml-2 text-sm variable-text">Select All</label>
        </div>
        <div class="max-h-80 overflow-y-auto"> 
          <div v-for="value in values" :key="value.code" class="whitespace-nowrap" :class="{ 'md:flex md:items-center md:py-[3px]': hasPatchDates, 'opacity-40': !isSelectable(value.code) }" :title="!isSelectable(value.code) ? grouplimittext : null">
            <input
            type="checkbox"
            :id="value.code"
            :value="value.code"
            :checked="selectedOptions.includes(value.code)"
            @change="toggleOption(value.code, $event)"
            class="form-checkbox h-5 w-5 text-indigo-600"
            >
            <label :for="value.code" class="ml-2 text-sm variable-text">{{ value.name }}</label>
            <span v-if="value.date_added" class="max-md:hidden ml-auto pl-4 pr-1 text-xs variable-text opacity-60" :title="'Added ' + patchDate(value.date_added)">{{ patchAge(value.date_added) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Asked before a pick reaches a second group, or swaps out the first group picked -->
    <!-- The site's popup look (LeaderboardPopup's modal-mask and modal-container) -->
    <div v-if="pendingSelection" class="fixed inset-0 z-[9998] h-[100dvh] bg-[rgba(0,0,0,0.9)] flex items-center justify-center p-5" @click.self="pendingSelection = null">
      <div class="bg-blue rounded-lg p-10 max-md:p-4 max-w-[34rem] w-[90%] text-sm shadow-[0_2px_8px_rgba(0,0,0,0.33)]">
        <h3 class="text-lg font-bold mb-4 text-center">{{ pendingSelection.title }}</h3>
        <p class="mb-6 text-center">{{ pendingSelection.text }}</p>
        <div class="flex flex-wrap justify-center gap-3">
          <custom-button :ignoreclick="true" :alt="'Cancel'" @click="pendingSelection = null">Cancel</custom-button>
          <custom-button class="font-semibold" :ignoreclick="true" :alt="'Continue'" @click="confirmSelection">Continue</custom-button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import { patchAge, patchDate } from '../../utils/patchAge';

  export default {
    name: 'MultiSelectFilter',
    components: {
    },
    props: {
      compact: { type: Boolean, default: false },
      values: Array,
      text: String,
      defaultValue: Array,
      trackclosure: Boolean,
      showrankinfo: Boolean,
      infolink: String,
      // Returns an option's group from its code. Once one is picked, the other groups grey out.
      groupby: Function,
      // How many groups can be picked from at once
      maxgroups: { type: Number, default: 1 },
      // Hover text on a greyed-out option
      grouplimittext: String,
      // Confirmation text when a greyed-out pick deselects the first group picked; given that group
      groupswaptext: Function,
      // When set, picking into a second group asks for confirmation with this text
      groupwarningtext: String,
      // Name sent with input-changed when it differs from the label
      field: String,
      // Two labels for a switch at the top of the dropdown; flipping it clears the selection and emits toggle-click
      toggletabs: Array,
      toggleside: { type: String, default: 'left' },
    },
    data(){
      return {
        showOptions: false,
        selectedOptions: this.defaultValue || [],
        // A pick waiting on the second-group warning
        pendingSelection: null,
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
      selectedOptionsName() {
        return this.selectedOptions.map(code => {
          const value = this.values.find(v => v.code === code);
          return value ? value.name : '';
        });
      },
      highlighttimesframes(){
        if(this.text === "Timeframes" || this.text === "Game Type"){
          if(this.selectedOptions.length == 0){
            return true
          }
        }
        return false;
      },
      hasPatchDates() {
        return (this.values || []).some(value => value.date_added);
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
      inputWidth() {
        return this.selectedOptions.length > 3 ? 'auto' : '200px';
      },
    },
    watch: {
      defaultValue: function (newVal) {
        this.selectedOptions = [...newVal];
      },
      selectedOptions: function (newVal) {
        this.$emit('input-changed', { field: this.field || this.text, value: newVal, type: 'multi' });
      },
      showOptions: function (newVal) {
      if(this.trackclosure && !newVal){
          this.$emit('dropdown-closed', newVal);
        }
      if(this.trackclosure && newVal){
        this.$emit('dropdown-opened');
      }
      },
    },
    methods: {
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
      valuesInGroup(group) {
        return this.values.filter(value => this.groupby(value.code) === group);
      },
      isSelectable(code) {
        return this.selectableValues.some(value => value.code === code);
      },
      groupsOf(codes) {
        return [...new Set(codes.map(code => this.groupby(code)))];
      },
      // Holds a pick that reaches a second group, or one past maxgroups (which deselects the
      // first group picked), until it's confirmed; the clicked checkbox goes back until then
      setSelection(next, event) {
        let pending = null;
        if(this.groupby && this.groupsOf(next).length > this.maxgroups){
          const first = this.groupby(this.selectedOptions[0]);
          pending = {
            title: 'Too many major patches',
            text: this.groupswaptext ? this.groupswaptext(first) : this.grouplimittext,
            selection: next.filter(code => this.groupby(code) !== first),
          };
        } else if(this.groupwarningtext && this.groupby && this.groupsOf(next).length > 1 && this.groupsOf(this.selectedOptions).length <= 1){
          pending = { title: 'Lots of data', text: this.groupwarningtext, selection: next };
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
      toggleAll() {
        let selectable = this.selectableValues;

        // Nothing picked yet, so Select All takes the first option's group
        if(this.groupby && this.selectedOptions.length === 0 && this.values.length > 0){
          selectable = this.valuesInGroup(this.groupby(this.values[0].code));
        }

        if (this.selectedOptions.length === selectable.length) {
          this.selectedOptions = [];
        } else {
          this.selectedOptions = selectable.map(value => value.code);
        }
      },
    }
  }
</script>