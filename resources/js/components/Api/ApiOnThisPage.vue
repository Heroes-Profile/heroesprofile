<template>
  <!-- A page's sections, numbered, in a sidebar card (Figma: API Migrating to v1). The one being read is marked -->
  <nav class="hidden md:flex flex-col gap-5 w-[23.75rem] shrink-0 sticky top-4 max-h-[calc(100vh-2rem)] overflow-y-auto bg-surface rounded-panel px-4 py-6">
    <h3 class="pl-3 text-xs leading-[1.17] font-bold uppercase tracking-[0.08em] text-subtext">{{ $t('On this page') }}</h3>
    <div class="flex flex-col gap-0.5">
      <a v-for="(topic, index) in topics" :key="topic.id" :href="'#' + topic.id"
        :class="['flex items-start gap-3 px-3 py-[0.5625rem] rounded-lg leading-[1.17] transition-colors', activeId === topic.id ? 'bg-surface-1 text-teal' : 'hover:bg-surface-1']">
        <span :class="['text-[0.8125rem] font-bold shrink-0', activeId === topic.id ? '' : 'text-subtext']">{{ String(index + 1).padStart(2, '0') }}</span>
        <span :class="['text-[0.9375rem]', activeId === topic.id ? 'font-semibold' : 'text-white']">{{ $t(topic.label) }}</span>
      </a>
    </div>
  </nav>
</template>

<script>
export default {
  name: 'ApiOnThisPage',
  props: {
    // [{ id, label }] in page order; each id is a section on the page
    topics: { type: Array, default: () => [] },
  },
  data() {
    return {
      activeId: this.topics.length ? this.topics[0].id : null,
    };
  },
  mounted() {
    if (!window.IntersectionObserver) return;

    // The topmost section crossing the upper part of the screen is the one being read
    const visible = new Set();
    this.observer = new IntersectionObserver(entries => {
      entries.forEach(entry => (entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target)));
      const top = [...visible].sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
      if (top) this.activeId = top.id;
    }, { rootMargin: '0px 0px -70% 0px' });

    this.topics.forEach(topic => {
      const section = document.getElementById(topic.id);
      if (section) this.observer.observe(section);
    });
  },
  beforeUnmount() {
    if (this.observer) this.observer.disconnect();
  },
};
</script>
