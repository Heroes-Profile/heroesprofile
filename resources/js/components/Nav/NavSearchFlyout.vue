<template>
  <!-- Opens on hover from app.css, like the menu's other flyouts, so utils/navMenuAim.js can hold it open. On phones
       and tablets a tap on the name opens the list underneath instead, as the menu's own headings do; its All row
       goes to the page -->
  <div :class="['nav-flyout-wrapper', { 'nav-flyout-expanded': expanded }]">
    <a :href="headingUrl || baseUrl + query" class="flex justify-between items-center" :aria-expanded="smallScreen ? expanded : null" @click="toggle">{{ $t(label) }}<span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" :class="['md:hidden text-xs ml-2 transition-transform', expanded ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon></a>

    <div class="nav-flyout">
      <div class="nav-dropdown-inner-wrapper !pt-0 rounded-b rounded-r flex flex-col" style="max-height: 26.25rem;">
        <!-- Inset and rounded like the rows under it (mx-1.5, rounded-lg), so it lines up with a hovered row -->
        <div class="px-1.5 pt-1.5 pb-1">
          <input
            v-model="search"
            type="text"
            :placeholder="$t('Search')"
            class="w-full px-2.5 py-2 text-sm bg-field text-white rounded-lg focus:outline-none"
            @click.stop
          />
        </div>
        <div class="nav-flyout-scroll overflow-y-auto flex-1">
          <a v-if="allLabel" :href="baseUrl + query" class="block px-4 py-2   hover:bg-lighten text-sm">{{ $t(allLabel) }}</a>
          <a
            v-for="item in filteredItems"
            :key="item.id"
            :href="baseUrl + '/' + encodeURIComponent(item.name) + query"
            class="block px-4 py-2  hover:bg-lighten text-sm whitespace-nowrap"
          >{{ displayName(item) }}</a>
          <div v-if="filteredItems.length === 0" class="px-4 py-2 text-xs">{{ $t('No results found') }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'NavSearchFlyout',
  props: {
    battletag: { type: String, default: '' },
    blizzId: { type: Number, default: 0 },
    region: { type: Number, default: 0 },
    // Either a list name from window.navLists (set once in the layout) or the items themselves.
    list: { type: String, default: '' },
    items: { type: Array, default: () => [] },
    label: { type: String, default: '' },
    subpath: { type: String, default: '' },
    allLabel: { type: String, default: '' },
    baseUrlOverride: { type: String, default: '' },
    // Added to every link, e.g. HI's ?tournament=
    query: { type: String, default: '' },
    // For lists with no "all" page: where the heading goes instead (leave allLabel empty to drop that row)
    headingUrl: { type: String, default: '' },
  },
  data() {
    return {
      search: '',
      // Phones and tablets: the list shows under the row after a tap on its name
      expanded: false,
      smallScreen: false,
    };
  },
  mounted() {
    // The nav's own breakpoint for its phone and tablet layout (MobileNavHack)
    this.smallQuery = window.matchMedia('(max-width: 1023.98px)');
    this.onSmallChange = event => {
      this.smallScreen = event.matches;
      this.expanded = false;
    };
    this.smallScreen = this.smallQuery.matches;
    this.smallQuery.addEventListener('change', this.onSmallChange);
  },
  beforeUnmount() {
    this.smallQuery?.removeEventListener('change', this.onSmallChange);
  },
  methods: {
    // Phones and tablets: open or close the list instead of following the link
    toggle(event) {
      if (!this.smallScreen) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      this.expanded = !this.expanded;
    },
    // Items are heroes or maps; a name is only ever one of the two.
    displayName(item) {
      return this.$mapName(this.$heroName(item.name));
    },
    normalize(str) {
      try {
        return str.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
      } catch {
        return str.toLowerCase();
      }
    },
  },
  computed: {
    baseUrl() {
      if (this.baseUrlOverride) return this.baseUrlOverride;
      return `/Player/${this.battletag}/${this.blizzId}/${this.region}/${this.subpath}`;
    },
    sourceItems() {
      if (this.list) return (window.navLists && window.navLists[this.list]) || [];
      return this.items;
    },
    filteredItems() {
      const q = this.normalize(this.search.trim());
      if (!q) return this.sourceItems;
      return this.sourceItems.filter(item => this.normalize(item.name).includes(q) || this.normalize(this.displayName(item)).includes(q));
    },
  },
};
</script>
