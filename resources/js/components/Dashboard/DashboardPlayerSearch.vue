<template>
  <!-- A player looked up by name, picked from what's found in a popup -->
  <div>
    <div class="nodrag nopan flex">
      <input ref="input" v-model="search" type="text" :placeholder="$t('Enter BattleTag')" class="flex-1 min-w-0 h-[2.5rem] rounded-l !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none" @keydown.enter.prevent="lookup">
      <button type="button" class="no-press-scale h-[2.5rem] shrink-0 rounded-r bg-blue hover:bg-lblue text-white font-semibold px-3" @click="lookup">{{ $t('Find Player') }}</button>
    </div>
    <!-- The board is scaled, which would keep the popup inside the card -->
    <Teleport to="body">
    <modal-box v-if="open" :title="$t('Find a player')" width="max-w-[56rem]" @close="open = false">
      <table-search :key="query" :query="query" :results="results" :picker="true" @select="pick"></table-search>
    </modal-box>
    </Teleport>
  </div>
</template>

<script>
export default {
  name: 'DashboardPlayerSearch',
  // { battletag, blizz_id, region }
  emits: ['pick'],
  data() {
    return {
      search: '',
      query: '',
      results: null,
      open: false,
    };
  },
  methods: {
    async lookup() {
      const query = this.search.trim();
      if (!query) {
        return;
      }
      this.query = query;
      this.results = null;
      this.open = true;
      try {
        const response = await this.$axios.post('/api/v1/battletag/search', { userinput: query });
        this.results = Array.isArray(response.data) ? response.data : Object.values(response.data || {}).filter(item => item && item.blizz_id);
      } catch {
        this.results = [];
      }
    },
    pick(result) {
      this.search = '';
      // Long enough to see which one was picked
      setTimeout(() => {
        this.open = false;
        this.$emit('pick', { battletag: result.battletagShort, blizz_id: Number(result.blizz_id), region: Number(result.region) });
      }, 400);
    },
  },
};
</script>
