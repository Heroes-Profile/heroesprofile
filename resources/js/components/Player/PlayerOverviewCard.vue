<template>
  <!-- The profile's first card: name and rank, account level, the overview stats and the top heroes and maps -->
  <panel-box ref="card" :inner="true" class="!gap-8 xl:shrink-0">
    <div class="flex items-center gap-3">
      <!-- shrink-0: a narrow card (phones) would otherwise squeeze the badge's box and the art would spill onto the name -->
      <icon-with-hover v-if="realRank && realRank.current && realRank.current.league != 'unranked'" class="shrink-0" popupsize="fit">
        <template #trigger>
          <!-- The name's height; the badge spills over it above and below, so the header keeps its height -->
          <div class="h-12 flex items-center shrink-0">
            <real-rank-badge :rank="realRank.current" :width="64"></real-rank-badge>
          </div>
        </template>
        <image-hover-box :title="$t('Storm League')"></image-hover-box>
        <real-rank-badge :rank="realRank.current" :width="96" label="below" label-class="text-subtext mt-1"></real-rank-badge>
      </icon-with-hover>
      <div class="flex flex-col">
        <h2 class="text-3xl font-bold">{{ battletag }}</h2>
        <region-tag :region="regionsmap[region]" :full="true"></region-tag>
      </div>
      <!-- Pinned to the top, so they sit in the corner the same distance from the top and the right, as in the redesign -->
      <div class="card-actions ml-auto self-start flex gap-2 text-header">
        <loading-component v-if="cardDownloading" :compact="true" :textoverride="true">{{ $t('Processing image for download...') }}</loading-component>
        <template v-else>
          <button v-if="canCopyImage" type="button" class="flex p-1.5 hover:text-lteal" :title="cardCopied ? $t('Copied') : $t('Copy card image')" @click="copyCard"><basil-icon class="text-2xl" :name="cardCopied ? 'check' : 'share'"></basil-icon></button>
          <button type="button" class="flex p-1.5 hover:text-lteal" :title="$t('Download card image')" @click="downloadCard"><basil-icon class="text-2xl" name="download"></basil-icon></button>
        </template>
      </div>
    </div>
    <div class="flex gap-8 max-sm:flex-col max-sm:items-center">
      <div class="flex flex-col items-center justify-between gap-1 shrink-0">
        <hero-image-wrapper :rectangle="true" :hero="portrait" :title="portrait.name" :excludehover="true" size="large"></hero-image-wrapper>
        <!-- Lined up with the portrait's left edge -->
        <div class="self-start text-xl font-semibold leading-[1.2] text-subtext">{{ $t('Level:') }} <span class="text-header">{{ data.account_level.toLocaleString('en-US') }}</span></div>
      </div>
      <overview-stats class="flex-1 min-w-0 w-full" :win-rate="data.win_rate" :stats="overviewStats"></overview-stats>
    </div>
    <div v-for="section in topSections" :key="section.title" class="flex flex-col gap-4 w-fit max-w-full">
      <div class="flex justify-between items-baseline">
        <h3 class="text-2xl font-bold">{{ $t(section.title) }}</h3>
        <a class="text-header whitespace-nowrap link-more" :href="profileUrl + section.allPath">{{ $t(section.allText) }}</a>
      </div>
      <div class="flex flex-wrap gap-6 max-md:justify-center">
        <group-box v-for="group in section.groups" :key="group.label" class="!m-0" :playerlink="true" :text="group.label" :data="group.data"></group-box>
      </div>
    </div>
    <!-- At the card's bottom and as tall as an HP MMR row (its rank pill's py-2 and 1.17 leading), so it lines up
         with ARAM in the card beside it -->
    <p class="mt-auto min-h-[calc(1.17em+1rem)] flex flex-wrap items-center gap-2"><span class="text-subtext">{{ $t('Total Time Played:') }}</span><span class="text-header">{{ formatDurationText(data.total_time_played) }}</span></p>
  </panel-box>
</template>

<script>
import { toBlob } from 'html-to-image';
import { formatDurationText } from '../../utils/formatDuration';

// html-to-image can't pull Roboto through app.css's @import, so the card image
// gets the latin Roboto faces embedded directly. Fetched once, on first use.
let cardFontCss = null;
function cardFonts() {
  cardFontCss ??= (async () => {
    const css = await (await fetch('https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap')).text();
    const faces = css.split('/* ').filter(block => block.startsWith('latin */')).map(block => block.slice('latin */'.length));
    const embedded = await Promise.all(faces.map(async face => {
      const url = face.match(/url\((.+?)\)/)[1];
      const blob = await (await fetch(url)).blob();
      const dataUrl = await new Promise(resolve => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.readAsDataURL(blob);
      });
      return face.replace(url, dataUrl);
    }));
    return embedded.join('\n');
  })().catch(() => {
    // Without the font the card still renders, in the fallback font
    cardFontCss = null;
    return '';
  });
  return cardFontCss;
}

export default {
  name: 'PlayerOverviewCard',
  props: {
    // The profile's data (/api/v2/player)
    data: { type: Object, required: true },
    battletag: String,
    blizzid: [String, Number],
    region: [String, Number],
    // /api/v2/player/realrank's answer, for the badge
    realRank: Object,
    regionsmap: Object,
  },
  data() {
    return {
      cardCopied: false,
      cardDownloading: false,
      canCopyImage: typeof window.ClipboardItem !== 'undefined' && !!(navigator.clipboard && navigator.clipboard.write),
      portrait: { name: 'Auto Select', short_name: 'autoselect3', icon: 'autoselect3.jpg' },
    };
  },
  computed: {
    profileUrl() {
      return `/Player/${this.battletag}/${this.blizzid}/${this.region}`;
    },
    overviewStats() {
      return [
        { label: 'First To Ten', value: this.data.first_to_ten_win_rate.toFixed(2) + '%' },
        { label: 'Second To Ten', value: this.data.second_to_ten_win_rate.toFixed(2) + '%' },
        { label: 'Wins', value: this.data.wins.toLocaleString('en-US') },
        { label: 'Losses', value: this.data.losses.toLocaleString('en-US') },
        { label: 'KDR', value: this.data.kdr },
        { label: 'KDA', value: this.data.kda },
        { label: 'MVP', value: this.data.mvp_rate.toFixed(2) + '%' },
        { label: 'AVG. Time On Fire', value: formatDurationText(this.data.average_time_on_fire) },
      ];
    },
    topSections() {
      return [
        { title: 'Heroes', allText: 'All Heroes', allPath: '/Hero', groups: [
          { label: 'Most Played', data: this.data.heroes_three_most_played },
          { label: 'Highest Win Rate', data: this.data.heroes_three_highest_win_rate },
          { label: 'Latest Played', data: this.data.heroes_three_latest_played },
        ] },
        { title: 'Maps', allText: 'All Maps', allPath: '/Map', groups: [
          { label: 'Most Played', data: this.data.maps_three_most_played },
          { label: 'Highest Win Rate', data: this.data.maps_three_highest_win_rate },
          { label: 'Latest Played', data: this.data.maps_three_latest_played },
        ] },
      ];
    },
  },
  methods: {
    formatDurationText,
    // The overview card as it is on the page, without its own buttons.
    async cardImage() {
      return toBlob(this.$refs.card.$el, {
        pixelRatio: 2,
        fontEmbedCSS: await cardFonts(),
        filter: (node) => !(node.classList && node.classList.contains('card-actions')),
      });
    },
    async downloadCard() {
      this.cardDownloading = true;
      // Shown for at least a second, so a fast download doesn't flash it
      const shown = new Promise(resolve => setTimeout(resolve, 1000));
      try {
        const blob = await this.cardImage();
        const link = document.createElement('a');
        link.download = `heroesprofile-${this.battletag}.png`;
        link.href = URL.createObjectURL(blob);
        link.click();
        URL.revokeObjectURL(link.href);
      } finally {
        await shown;
        this.cardDownloading = false;
      }
    },
    async copyCard() {
      try {
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': this.cardImage() })]);
        this.cardCopied = true;
        setTimeout(() => { this.cardCopied = false; }, 2000);
      } catch (e) {
        // clipboard refused the image
      }
    },
  },
};
</script>
