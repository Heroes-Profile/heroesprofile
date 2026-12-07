<template>
  <!-- The same table as Match History, 10 to a page with the pager in the header; Analyze picks that match -->
  <panel-box :title="'Pick a match to see it on its own'" :subtitle="'Every other tab then shows that single game, compared with your usual on the same hero.'" :divider="false">
    <template #right>
      <div class="flex flex-wrap items-center gap-4">
        <pagination-bar :current="page" :last="pages" @page="setPage"></pagination-bar>
        <button type="button" class="w-9 h-9 flex items-center justify-center rounded hover:bg-surface-3 transition-colors" :title="$t('Close')" :aria-label="$t('Close')" @click="$emit('close')"><basil-icon name="cross" class="text-xl"></basil-icon></button>
      </div>
    </template>
    <analytics-games-table :games="shown" :replay-link="replayLink" :row-class="row => ({ 'opacity-60': row.replayID === selected })">
      <template #actions="{ row }">
        <span class="relative inline-flex">
          <custom-button
            class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
            :text="'Analyze'"
            :alt="'See every Analytics section for this match'"
            size="small"
            :ignoreclick="true"
            @click="$emit('select', row.replayID)"
          ></custom-button>
          <analytics-nightly-warning v-if="row.in_nightly === false"></analytics-nightly-warning>
        </span>
        <custom-button
          v-if="replayLink(row.replayID)"
          class="!px-3.5 !py-1.5 !text-[max(0.8125rem,12px)] font-semibold !rounded-lg"
          :href="replayLink(row.replayID)"
          :text="'Watch'"
          :alt="'Watch this game in the replay viewer'"
          size="small"
        ></custom-button>
      </template>
    </analytics-games-table>
  </panel-box>
</template>

<script>

const PER_PAGE = 10;

// The Analytics pages' match picker: the player's processed matches, 10 to a page, shown like Match History
export default {
  name: 'AnalyticsMatchPicker',
  props: {
    games: Array,
    selected: { type: Number, default: null },
    replayLink: { default: () => replayId => '/Analytics/Match/Single/' + replayId + '/Replay' },
  },
  emits: ['select', 'close'],
  data() {
    return {
      page: 1,
    };
  },
  computed: {
    pages() {
      return Math.ceil(this.games.length / PER_PAGE);
    },
    shown() {
      return this.games.slice((this.page - 1) * PER_PAGE, this.page * PER_PAGE);
    },
  },
  methods: {
    setPage(page) {
      if (page >= 1 && page <= this.pages) {
        this.page = page;
      }
    },
  },
};
</script>
