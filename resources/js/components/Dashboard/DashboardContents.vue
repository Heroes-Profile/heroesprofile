<template>
  <!-- What's on the board, by name: each group or page with the cards on it. A click goes there -->
  <div class="bg-surface-1 rounded-control p-4 shadow-lg text-sm w-96 max-w-[calc(100vw-2rem)] flex flex-col gap-3">
    <h4 class="font-bold">{{ $t('Contents') }}</h4>
    <search-input v-model="search" placeholder="Search this board"></search-input>
    <p v-if="!rows.length" class="text-subtext">{{ $t(cards.length ? 'Nothing matches that search.' : 'This board is empty.') }}</p>
    <!-- nowheel: scrolls the list and not the board -->
    <ul v-else class="nowheel max-h-[50vh] overflow-y-auto flex flex-col">
      <li v-for="row in rows" :key="row.card.key" class="flex items-center rounded hover:bg-surface-2" :style="{ paddingLeft: row.depth * 1.25 + 'rem' }">
        <button
          v-if="row.inside.length"
          type="button"
          class="w-7 h-8 shrink-0 text-subtext hover:text-white"
          :aria-expanded="row.open"
          :title="$t(row.open ? 'Hide its cards' : 'Show its cards')"
          :aria-label="$t(row.open ? 'Hide its cards' : 'Show its cards')"
          @click="toggled[row.card.key] = !row.open"
        >
          <basil-icon name="arrow" :class="['text-xs transition-transform', row.open ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon>
        </button>
        <span v-else class="w-7 shrink-0"></span>
        <button type="button" :class="['flex-1 min-w-0 text-left truncate py-1.5 pr-2 hover:text-teal', row.area ? 'font-semibold' : '']" :title="row.name" @click="$emit('go', row.card)">
          {{ row.name }} <span v-if="row.inside.length" class="text-subtext font-normal">{{ row.inside.length }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>

<script>
import { boardTree } from '../../utils/boardTree';

export default {
  name: 'DashboardContents',
  inject: ['dashboardCanvas'],
  props: {
    cards: { type: Array, required: true },
    // The site boards' pages by name
    spots: { type: Array, default: () => [] },
  },
  emits: ['go'],
  data() {
    return {
      search: '',
      // Rows opened or closed by hand
      toggled: {},
    };
  },
  computed: {
    tree() {
      // A shape or note with nothing written on it has no name to find it by
      const named = items => items.filter(item => item.name).map(item => ({ ...item, inside: named(item.inside) }));
      return named(boardTree(this.cards, this.spots, this.dashboardCanvas, this.$t));
    },
    // A search opens everything it finds something in; short boards start open
    rows() {
      const search = this.fold(this.search.trim());
      const short = this.cards.length <= 20;
      const list = (items, depth, found) => items.flatMap(item => {
        const match = found || !search || this.fold(item.name).includes(search);
        const open = search ? !match || (this.toggled[item.card.key] ?? false) : (this.toggled[item.card.key] ?? short);
        const inside = open ? list(item.inside, depth + 1, match && !!search) : [];
        return match || inside.length ? [{ ...item, depth, open }, ...inside] : [];
      });
      return list(this.tree, 0, false);
    },
  },
  methods: {
    fold(text) {
      return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    },
  },
};
</script>
