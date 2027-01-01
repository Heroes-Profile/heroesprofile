<template>
  <!-- The dashboard's tutorial videos (config/dashboard_tutorials.php): a searchable list, and the one picked playing over it -->
  <modal-box title="Tutorials" width="max-w-[90rem]" @close="$emit('close')">
    <div v-if="video" class="flex flex-col gap-4">
      <button type="button" class="link-more self-start" @click="picked = null">{{ $t('All tutorials') }}</button>
      <video :key="picked" ref="player" :src="fileOf(picked, 'mp4')" :poster="fileOf(picked, 'jpg')" controls autoplay muted playsinline class="w-full max-h-[65vh] rounded-control bg-black" @error="broken = true" @playing="broken = false"></video>
      <p v-if="broken" class="text-red">{{ $t('This video couldn\'t be loaded. Try again in a moment.') }}</p>
      <div>
        <h4 class="text-2xl font-bold">{{ $t(video.title) }}</h4>
        <p class="text-subtext mt-1">{{ $t(video.description) }}</p>
      </div>
      <!-- A long one's parts: a click skips to it -->
      <div v-if="video.chapters" class="flex flex-wrap gap-3">
        <custom-button v-for="chapter in video.chapters" :key="chapter.at" :text="`${lengthOf(chapter.at)} ${$t(chapter.text)}`" :ignoreclick="true" @click="skipTo(chapter.at)"></custom-button>
      </div>
      <!-- An example board has a video on using it and one on building it -->
      <div v-if="video.board" class="flex flex-wrap gap-3">
        <custom-button v-for="other in others" :key="other.key" :text="other.title" :ignoreclick="true" @click="picked = other.key"></custom-button>
        <custom-button text="Open this board" color="teal" :href="'/Dashboard/Examples?board=' + video.board"></custom-button>
      </div>
    </div>
    <template v-else>
      <search-input v-model="search" placeholder="Search tutorials" class="w-full max-w-[30rem] mx-auto mb-6"></search-input>
      <p v-if="!shown.length" class="text-center text-subtext">{{ $t('Nothing matches that search.') }}</p>
      <section v-for="category in shown" :key="category.key" class="mb-8">
        <h4 class="text-xl font-bold mb-3">{{ $t(category.name) }}</h4>
        <div class="grid grid-cols-4 max-lg:grid-cols-3 max-md:grid-cols-1 gap-4">
          <button v-for="item in category.videos" :key="item.key" type="button" class="group text-left bg-surface-3 rounded-control overflow-hidden flex flex-col" @click="picked = item.key">
            <span class="relative block w-full">
              <img :src="fileOf(item.key, 'jpg')" alt="" loading="lazy" class="block w-full aspect-[1920/976] object-cover bg-surface-1">
              <span class="absolute right-2 bottom-2 bg-black/70 rounded-[0.25rem] px-1.5 text-sm">{{ lengthOf(item.seconds) }}</span>
            </span>
            <span class="p-3 flex flex-col gap-1">
              <span class="font-semibold group-hover:text-teal">{{ $t(item.title) }}</span>
              <span class="text-sm text-subtext">{{ $t(item.description) }}</span>
            </span>
          </button>
        </div>
      </section>
    </template>
  </modal-box>
</template>

<script>
export default {
  name: 'DashboardTutorials',
  props: {
    // { url, categories: { key: name }, videos: { key: { category, title, description, keywords, seconds, version, board, chapters: [{ text, at }] } } }
    tutorials: { type: Object, required: true },
    // The video to open on
    start: String,
  },
  emits: ['close'],
  data() {
    return { picked: this.start || null, search: '', broken: false };
  },
  computed: {
    video() {
      return this.tutorials.videos[this.picked];
    },
    others() {
      return Object.entries(this.tutorials.videos)
        .filter(([key, video]) => key !== this.picked && video.board === this.video.board)
        .map(([key, video]) => ({ key, title: video.category === 'build' ? 'See how it\'s built' : 'See how to use it' }));
    },
    // Each category's videos with every word searched for, in any order
    shown() {
      const words = this.search.toLowerCase().split(/\s+/).filter(Boolean);
      const videos = Object.entries(this.tutorials.videos).map(([key, video]) => ({ key, ...video })).filter(video => {
        const text = [this.$t(video.title), this.$t(video.description), this.$t(this.tutorials.categories[video.category]), video.title, video.keywords].join(' ').toLowerCase();
        return words.every(word => text.includes(word));
      });
      return Object.entries(this.tutorials.categories)
        .map(([key, name]) => ({ key, name, videos: videos.filter(video => video.category === key) }))
        .filter(category => category.videos.length);
    },
  },
  watch: {
    picked() {
      this.broken = false;
    },
  },
  methods: {
    fileOf(key, type) {
      return `${this.tutorials.url}/${key}.${type}?v=${this.tutorials.videos[key].version}`;
    },
    skipTo(at) {
      this.$refs.player.currentTime = at;
      this.$refs.player.play().catch(() => {});
    },
    lengthOf(seconds) {
      return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    },
  },
};
</script>
