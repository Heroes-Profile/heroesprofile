<template>
  <!-- Laid out and searched like Match History's Friend or Foe Player: the box with Find Player beside it,
       the matches in a popup. Each pick is added under the box; several use OR / AND -->
  <div id="filter-label" class="filter-fill relative max-md:w-full !min-w-[min(100%,18rem)]">
    <div class="flex flex-col gap-1.5 text-sm font-medium text-subtext p-2">
      <span>{{ $t(text) }}</span>
      <div class="flex">
        <div class="relative flex-1 min-w-0">
          <basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-subtext pointer-events-none"></basil-icon>
          <input
            type="text"
            v-model="search"
            :placeholder="$t('Enter BattleTag')"
            class="w-full h-[2.5rem] rounded-l !bg-surface-3 pl-9 pr-2 text-white placeholder:text-subtext focus:outline-none"
            @input="error = null"
            @keydown.enter.prevent="lookup"
          />
        </div>
        <button type="button" class="no-press-scale h-[2.5rem] shrink-0 rounded-r bg-blue hover:bg-lblue text-white font-semibold px-3 whitespace-nowrap" @click="lookup">{{ $t('Find Player') }}</button>
      </div>
      <!-- Under the box without adding to its height, so the row's boxes stay level -->
      <p v-if="error" class="absolute left-2 top-full -mt-1 text-red text-xs whitespace-nowrap">{{ $t(error) }}</p>
      <div v-if="selected.length > 1" class="flex items-center gap-2 mt-1">
        <tab-button tab1text="OR" tab2text="AND" :small="true" :ignoreclick="true" @tab-click="setMatch" :overridedefaultside="match === 'all' ? 'right' : 'left'"></tab-button>
        <span class="text-xs">{{ match === 'all' ? $t('Games with every player') : $t('Games with any player') }}</span>
      </div>
      <div v-if="selected.length" class="flex flex-wrap gap-1 mt-1 max-w-[18rem]">
        <span v-for="player in selected" :key="player.blizz_id + '-' + player.region" class="font-semibold text-white bg-teal rounded px-1.5 py-0.5 flex items-center gap-1">
          {{ player.battletagShort }} ({{ player.regionName }})
          <button type="button" class="leading-none" :aria-label="$t('Remove')" @click="remove(player)">x</button>
        </span>
      </div>
    </div>

    <!-- The matches: one is picked for you, several to choose from -->
    <modal-box v-if="open" :title="$t('Find a player')" width="max-w-[56rem]" @close="open = false">
      <p v-if="noMatch" class="text-center text-subtext">{{ $t('No player found for :searchedfor.', { searchedfor: query }) }}</p>
      <table-search v-else :key="query + run" :query="query" :results="results" :picker="true" @select="add" @none="noMatch = true"></table-search>
    </modal-box>
  </div>
</template>

<script>
  export default {
    name: 'PlayerPickerFilter',
    props: {
      text: String,
      // One player, a new pick in place of the last
      single: Boolean,
      // Picked already: [{ blizz_id, region, battletagShort, regionName }]
      initial: { type: Array, default: () => [] },
    },
    data(){
      return {
        search: '',
        query: '',
        run: 0,
        open: false,
        noMatch: false,
        results: null,
        selected: [...this.initial],
        match: 'any',
        error: null,
      }
    },
    methods: {
      // Looks the typed name up in every region, in a popup
      async lookup() {
        const query = this.search.trim();
        if (!query) {
          this.error = 'Enter a BattleTag first.';
          return;
        }
        this.error = null;
        this.query = query;
        this.run += 1;
        this.noMatch = false;
        this.results = null;
        this.open = true;
        try {
          // Private and banned accounts are already left out of this search
          const response = await this.$axios.post('/api/v1/battletag/search', { userinput: query });
          this.results = Array.isArray(response.data) ? response.data : Object.values(response.data || {}).filter(item => item && item.blizz_id);
        } catch {
          this.results = [];
        }
      },
      add(result) {
        if (!this.selected.some(player => player.blizz_id == result.blizz_id && player.region == result.region)) {
          this.selected = [...(this.single ? [] : this.selected), {
            blizz_id: result.blizz_id,
            region: result.region,
            battletagShort: result.battletagShort,
            regionName: result.regionName,
          }];
          this.emitChange();
        }
        this.search = '';
        setTimeout(() => { this.open = false; }, 400);
      },
      remove(player) {
        this.selected = this.selected.filter(item => !(item.blizz_id == player.blizz_id && item.region == player.region));
        this.emitChange();
      },
      // 'left' = OR, 'right' = AND, matching the tab button
      setMatch(side) {
        this.match = side === 'right' ? 'all' : 'any';
        this.$emit('input-changed', { field: this.text + ' Match', value: this.match, type: 'single' });
      },
      emitChange() {
        this.$emit('input-changed', { field: this.text, value: this.selected, type: 'multi' });
      },
    }
  }
</script>
