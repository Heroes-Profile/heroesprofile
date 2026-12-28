<template>
  <!-- Closed until asked for; inside, a row per endpoint (changes to the API as a whole first), opened like the FAQ's -->
  <section id="changelog" class="bg-surface rounded-panel p-8 flex flex-col gap-5 scroll-mt-4">
    <button type="button" :aria-expanded="open" class="w-full text-left flex items-center gap-4 hover:text-lteal transition-colors" @click="open = !open">
      <h2 class="flex-1 min-w-0 text-3xl leading-[1.17] font-bold">{{ $t('Change log') }}</h2>
      <span class="px-3 py-1 rounded-lg bg-surface-2 text-sm font-medium text-subtext whitespace-nowrap">{{ $t(':count changes', { count: entries.length }) }}</span>
      <basil-icon name="arrow-small" :class="['text-sm shrink-0 transition-transform', open ? '-rotate-90' : 'rotate-90']"></basil-icon>
    </button>

    <transition name="drop">
      <div v-show="open" class="flex flex-col gap-5">
        <p class="text-[max(1.0625rem,16px)] leading-[1.55] text-subtext max-w-[70ch]">
          {{ $t('Changes that affect what you send or get back, by endpoint. Each endpoint below also lists its own at the bottom of its section.') }}
        </p>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
          <search-input v-model="search" placeholder="Search changes" class="w-full sm:w-[20rem]"></search-input>
          <!-- For feed readers and chat bots; the account page has the emails -->
          <span class="text-sm">
            <a href="/Api/Docs/changelog.atom" class="link-text text-lteal hover:text-white">{{ $t('Atom feed') }}</a>
            <span class="text-subtext"> · </span>
            <a href="/Api/Account#change-emails" class="link-text text-lteal hover:text-white">{{ $t('Get these by email') }}</a>
          </span>
        </div>

        <!-- Which kinds of change to show, as the account page's change emails choose them -->
        <api-change-filter v-model="kinds"></api-change-filter>

        <p v-if="!filteredGroups.length" class="text-sm text-gray-medium">{{ $t('Nothing matches ":search".', { search: search }) }}</p>

        <div class="flex flex-col">
          <template v-for="(group, index) in filteredGroups" :key="group.key">
            <div v-if="index > 0 && !isOpen(group.key) && !isOpen(filteredGroups[index - 1].key)" class="h-px bg-gray-dark"></div>
            <div :class="isOpen(group.key) ? 'bg-surface-2 rounded-xl border-l-4 border-teal p-5 flex flex-col gap-4' : ''">
              <button type="button" :aria-expanded="isOpen(group.key)" @click="toggle(group.key)"
                :class="['w-full text-left flex flex-wrap items-center gap-x-4 gap-y-1', isOpen(group.key) ? 'font-semibold' : 'font-medium py-4 hover:text-lteal transition-colors']">
                <span v-if="group.path" class="flex-1 min-w-0 font-mono text-lg break-all">{{ group.path }}</span>
                <span v-else class="flex-1 min-w-0 text-lg">{{ $t('The whole API') }}</span>
                <span class="text-sm font-normal text-subtext whitespace-nowrap">{{ $t(':count changes, latest :date', { count: group.entries.length, date: $formatDate(group.entries[0].date) }) }}</span>
                <basil-icon name="arrow-small" :class="['text-sm shrink-0 transition-transform', isOpen(group.key) ? '-rotate-90' : 'rotate-90']"></basil-icon>
              </button>
              <transition name="drop">
                <div v-show="isOpen(group.key)" class="flex flex-col gap-4">
                  <api-change-list :entries="group.entries"></api-change-list>
                  <a v-if="group.anchor" :href="'#' + group.anchor" class="link-text text-lteal hover:text-white text-sm self-start">{{ $t('Go to :path', { path: group.path }) }}</a>
                </div>
              </transition>
            </div>
          </template>
        </div>
      </div>
    </transition>
  </section>
</template>

<script>
import { TYPE_LABELS } from './ApiChangeFilter.vue';

export default {
  name: 'ApiChangelog',
  props: {
    // config/api_changelog.php, newest first
    entries: {
      type: Array,
      default: () => [],
    },
    // The endpoints on the page, so each group can link to its section
    operations: {
      type: Array,
      default: () => [],
    },
  },
  data() {
    return {
      open: window.location.hash === '#changelog',
      search: '',
      openGroups: {},
      kinds: { types: Object.keys(TYPE_LABELS), breaking_only: false },
    }
  },
  computed: {
    groups() {
      const byPath = {};
      const general = [];

      this.entries.forEach(entry => {
        if (!entry.endpoints || !entry.endpoints.length) {
          general.push(entry);
          return;
        }
        entry.endpoints.forEach(path => (byPath[path] = byPath[path] || []).push(entry));
      });

      const anchors = {};
      this.operations.forEach(op => (anchors[op.path] = anchors[op.path] || op.id));

      const groups = Object.keys(byPath).sort().map(path => ({ key: path, path, anchor: anchors[path] || null, entries: byPath[path] }));

      return general.length ? [{ key: 'general', path: null, anchor: null, entries: general }, ...groups] : groups;
    },

    // The kinds filter first; then a search keeps the endpoints whose path or changes match, showing only the changes
    // that do unless the path itself matched
    filteredGroups() {
      const term = this.search.trim().toLowerCase();
      const kind = entry => this.kinds.types.includes(entry.type) && (!this.kinds.breaking_only || entry.breaking);

      return this.groups
        .map(group => {
          const shown = group.entries.filter(kind);
          if (!term || (group.path && group.path.toLowerCase().includes(term))) return shown.length ? { ...group, entries: shown } : null;
          const entries = shown.filter(entry => entry.text.toLowerCase().includes(term) || this.$t(entry.text).toLowerCase().includes(term));
          return entries.length ? { ...group, entries } : null;
        })
        .filter(Boolean);
    },
    filtering() {
      return !!this.search.trim() || this.kinds.breaking_only || this.kinds.types.length < Object.keys(TYPE_LABELS).length;
    },
  },
  methods: {
    // Everything found is shown open while searching or filtering
    isOpen(key) {
      return this.filtering || !!this.openGroups[key];
    },
    toggle(key) {
      this.openGroups = { ...this.openGroups, [key]: !this.openGroups[key] };
    },
    // The sidebar's Change log link opens it
    show() {
      this.open = true;
    },
  },
}
</script>
