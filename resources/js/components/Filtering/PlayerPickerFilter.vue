<template>
  <div id="filter-label" class="relative">
    <div class="flex flex-col gap-1.5 text-sm font-medium text-subtext p-2">
      <span>{{ $t(text) }}</span>
      <div class="relative flex">
        <input
          type="text"
          v-model="search"
          :placeholder="$t('Enter BattleTag')"
          class="flex-1 min-w-0 w-full h-[2.5rem] rounded-l-control !bg-surface-3 p-2 text-white focus:outline-none"
          @keydown.enter.prevent="lookup"
          @input="results = []; error = null"
        />
        <button type="button" class="h-[2.5rem] rounded-r-control bg-blue hover:bg-lblue border-l border-darken text-white px-3" :disabled="loading" @click="lookup">{{ loading ? '...' : $t('Add') }}</button>

        <div v-if="results.length > 1" class="absolute left-0 top-full z-50 bg-gray-dark border border-white/20 rounded shadow-lg" style="min-width:17.5rem; max-height:21.25rem; overflow-y:auto;">
          <div
            v-for="result in results"
            :key="result.blizz_id + '-' + result.region"
            class="bg-blue hover:bg-lblue p-3 mb-1 rounded flex flex-col items-center cursor-pointer text-sm"
            @click="add(result)"
          >
            <div>{{ result.battletagShort }} ({{ result.regionName }})</div>
            <div>{{ $t('Games Played: :totalgamesplayed', { totalgamesplayed: result.totalGamesPlayed }) }}</div>
            <div v-if="result.latestHero">
              <hero-image-wrapper :hero="result.latestHero"></hero-image-wrapper>
            </div>
          </div>
        </div>
      </div>
      <p v-if="error" class="text-red text-xs mt-1">{{ $t(error) }}</p>
      <div v-if="selected.length > 1" class="flex items-center gap-2 mt-1">
        <tab-button tab1text="OR" tab2text="AND" :ignoreclick="true" @tab-click="setMatch" :overridedefaultside="match === 'all' ? 'right' : 'left'"></tab-button>
        <span class="text-xs">{{ match === 'all' ? $t('Games with every player') : $t('Games with any player') }}</span>
      </div>
      <div v-if="selected.length" class="flex flex-wrap gap-1 mt-1 max-w-[16.25rem]">
        <span v-for="player in selected" :key="player.blizz_id + '-' + player.region" class="uppercase font-bold bg-teal rounded px-1 flex items-center gap-1">
          {{ player.battletagShort }} ({{ player.regionName }})
          <button type="button" class="leading-none" :aria-label="$t('Remove')" @click="remove(player)">x</button>
        </span>
      </div>
    </div>
  </div>
</template>

<script>
  export default {
    name: 'PlayerPickerFilter',
    components: {
    },
    props: {
      text: String,
    },
    data(){
      return {
        search: '',
        results: [],
        selected: [],
        match: 'any',
        error: null,
        loading: false,
      }
    },
    created(){
    },
    mounted() {
    },
    computed: {
    },
    watch: {
    },
    methods: {
      async lookup() {
        if (!this.search.trim() || this.loading) return;

        this.results = [];
        this.error = null;
        this.loading = true;
        this.$emit('searching', true);
        try {
          // Private and banned accounts are already left out of this search
          const response = await this.$axios.post('/api/v1/battletag/search', {
            userinput: this.search.trim(),
          });
          const results = Object.values(response.data);
          if (results.length === 0) {
            this.error = 'No player found.';
          } else if (results.length === 1) {
            this.add(results[0]);
          } else {
            this.results = results;
          }
        } catch {
          this.error = 'Search failed. Please try again.';
        } finally {
          this.loading = false;
          this.$emit('searching', false);
        }
      },
      add(result) {
        if (!this.selected.some(player => player.blizz_id == result.blizz_id && player.region == result.region)) {
          this.selected = [...this.selected, {
            blizz_id: result.blizz_id,
            region: result.region,
            battletagShort: result.battletagShort,
            regionName: result.regionName,
          }];
          this.emitChange();
        }
        this.search = '';
        this.results = [];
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
