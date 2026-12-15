<template>
  <!-- What a table's columns mean, behind a button by the table's title instead of info icons in the headers, opening
       over the table like the Leaderboard's requirements. The button keeps its width; the panel hangs left from its right
       edge. items: [{ title, text }], already translated, or the default slot for sections with links. buttonClass: its
       height beside other buttons. skeleton: the button in grey, for a loading card -->
  <span v-if="skeleton" :class="['rounded px-4 py-2 text-sm font-bold flex items-center skeleton-text', buttonClass]">{{ $t('What the columns mean') }}<basil-icon name="arrow" class="text-xs ml-3 rotate-90"></basil-icon></span>
  <!-- Phones: under the sticky header (z-40) as the page scrolls -->
  <div v-else class="max-md:w-full relative z-40 max-md:z-30">
    <button type="button" :class="['dropdown-head w-full bg-surface-1 rounded px-4 py-2 text-sm font-bold flex items-center justify-between gap-3 transition-colors', buttonClass, open ? 'is-open' : 'hover:bg-surface-3']" :aria-expanded="open" @click="open = !open">
      {{ $t('What the columns mean') }}<basil-icon name="arrow" :class="['text-xs transition-transform', open ? '-rotate-90' : 'rotate-90']"></basil-icon>
    </button>
    <transition name="drop" @leave="(el, done) => done()">
      <div v-if="open" class="dropdown-body md:absolute z-40 md:right-0 md:top-full w-full md:w-[56rem] md:max-w-[calc(100vw-2rem)] md:max-h-[75vh] md:overflow-y-auto md:rounded-tl flex flex-col gap-4 text-sm text-left font-normal">
        <slot>
          <div v-for="item in items" :key="item.title">
            <p class="font-bold">{{ item.title }}</p>
            <p>{{ item.text }}</p>
          </div>
        </slot>
      </div>
    </transition>
  </div>
</template>

<script>
export default {
  name: 'ColumnInfo',
  props: {
    items: { type: Array, default: () => [] },
    skeleton: { type: Boolean, default: false },
    buttonClass: { type: String, default: '' },
  },
  data() {
    return {
      open: false,
    };
  },
  mounted() {
    document.addEventListener('click', this.handleClickOutside);
  },
  beforeUnmount() {
    document.removeEventListener('click', this.handleClickOutside);
  },
  methods: {
    handleClickOutside(event) {
      if (this.open && !this.$el.contains(event.target)) {
        this.open = false;
      }
    },
  },
};
</script>
