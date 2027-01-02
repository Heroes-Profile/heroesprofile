<template>
  <!-- Takes the snapshots the public list is drawn from: each board's picked cards are loaded here, where they can be seen, and
       their answers saved with it -->
  <div v-if="board" class="mb-4">
    <p class="text-sm mb-2" aria-live="polite">{{ $t('Saving :name, :count of :total. Keep this page open and in front.', { name: board.name, count: done + 1, total }) }}</p>
    <div ref="box" class="h-[20rem] overflow-hidden flex pointer-events-none" inert>
      <dashboard-listed v-if="data" :key="board.id" :snapshot="data" class="flex-1"></dashboard-listed>
    </div>
  </div>
</template>

<script>
import { recordAnswers } from '../../utils/boardSnapshot';

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
// Cards ask one after the other, so nothing may be loading for this long
const QUIET = 3000;
// A global query's own limit, and a little more
const LONGEST = 12 * 60 * 1000;

export default {
  name: 'DashboardSnapshots',
  data() {
    return {
      board: null,
      data: null,
      done: 0,
      total: 0,
    };
  },
  beforeUnmount() {
    this.gone = true;
  },
  methods: {
    // The names of the ones that couldn't be
    async take(boards) {
      const failed = [];
      this.total = boards.length;
      for (this.done = 0; this.done < boards.length && !this.gone; this.done++) {
        this.board = boards[this.done];
        try {
          await this.takeOne(this.board.id);
        } catch {
          failed.push(this.board.name);
        }
        this.data = null;
        await this.$nextTick();
      }
      this.board = null;
      return failed;
    },
    // A card still loading. The ones only there to pass something on are far out of view, where they don't all load
    waiting() {
      const { left, right } = this.$refs.box.getBoundingClientRect();
      return [...this.$refs.box.querySelectorAll('.animate-pulse')].some(part => {
        const at = part.getBoundingClientRect();
        return at.right > left && at.left < right;
      });
    },
    async takeOne(id) {
      const path = `/api/v2/dashboard/published/${id}/snapshot`;
      const { data } = await this.$axios.get(path);
      const record = recordAnswers();
      try {
        this.data = data;
        await this.$nextTick();
        // Cards load once they're on screen
        this.$refs.box.scrollIntoView({ block: 'center' });
        const started = Date.now();
        for (let quiet = Date.now(); Date.now() - quiet < QUIET;) {
          await sleep(250);
          if (this.gone || Date.now() - started > LONGEST) {
            throw new Error('Not finished');
          }
          if (record.busy || this.waiting()) {
            quiet = Date.now();
          }
        }
      } finally {
        record.stop();
      }
      if (record.failed) {
        throw new Error('A card did not load');
      }
      await this.$axios.post(path, { answers: record.answers });
    },
  },
};
</script>
