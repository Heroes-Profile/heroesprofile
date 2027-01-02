<template>
  <!-- The cards a published board shows in the list, as they were when its snapshot was taken. Nothing is asked for until the row is on screen -->
  <div class="overflow-hidden flex pointer-events-none" aria-hidden="true" inert>
    <dashboard-page
      v-if="data"
      :board="data.board"
      :cards="data.cards"
      :arrows="data.arrows"
      :listed="data.listed"
      :readonly="true"
      :card-types="data.kit.cardTypes"
      :filters="data.kit.filters"
      :regionsmap="data.kit.regions"
      :own-player="data.own_player"
      :analytics="data.kit.analytics"
      :page-defaults="{ ...data.kit.pageDefaults, ...data.page_defaults }"
    ></dashboard-page>
    <p v-else-if="failed" class="m-auto text-subtext">{{ $t('This card could not load.') }}</p>
    <div v-else class="flex-1 rounded-panel bg-surface-1 animate-pulse"></div>
  </div>
</template>

<script>
import { playAnswers } from '../../utils/boardSnapshot';

export default {
  name: 'DashboardListed',
  props: {
    id: Number,
    // What every board's cards need, as a promise
    kit: Function,
    // In place of both, while a snapshot is being taken (DashboardSnapshots): the cards and what they need, without answers
    snapshot: Object,
  },
  data() {
    return {
      data: this.snapshot || null,
      failed: false,
    };
  },
  mounted() {
    if (this.snapshot) {
      return;
    }
    this.watcher = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.watcher.disconnect();
        this.load();
      }
    });
    this.watcher.observe(this.$el);
  },
  beforeUnmount() {
    this.watcher?.disconnect();
  },
  methods: {
    async load() {
      try {
        const [kit, { data }] = await Promise.all([this.kit(), this.$axios.get(`/api/v2/dashboard/published/${this.id}/cards`)]);
        playAnswers(data.answers);
        this.data = { ...data, kit };
      } catch {
        this.failed = true;
      }
    },
  },
};
</script>
