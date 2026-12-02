<template>
  <!-- A hero's talent builds: the talents, how often and how well they're played, and the code to copy -->
  <div class="min-w-0">
  <!-- Phones: a card per build, its talents, numbers and copy button stacked, so nothing has to shrink to fit -->
  <div class="md:hidden flex flex-col gap-2">
    <!-- copyOnly: the talents and numbers side by side where they fit, and just the copy button, not the code -->
    <div v-for="(row, index) in talentbuilddata" :key="index" :class="['rounded-control bg-surface-3 p-3 flex gap-3 min-w-0', copyOnly ? 'flex-wrap items-center' : 'flex-col']">
      <!-- As wide as all seven talents; the numbers drop below when they don't fit beside them -->
      <div ref="mobiletalents" :class="['min-w-0 overflow-clip', { 'max-w-full': copyOnly }]"><build-code :build="row" :hero="row.hero" show="talents" align="start" :popup-hoverable="false"></build-code></div>
      <!-- Packed to the left, not spread over the card: inside the Global Hero table the card is as wide as the table -->
      <div class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
        <span class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Games') }}</span><span class="font-semibold tabular-nums">{{ getValueLocal(row.games_played) }}</span></span>
        <span class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Win chance') }}</span><span class="font-semibold tabular-nums">{{ (Number(row.win_rate) || 0).toFixed(2) }}%</span></span>
        <span v-if="heroWinRate != null" class="flex flex-col"><span class="text-xs text-subtext">{{ $t('vs hero avg') }}</span><span :class="['font-semibold tabular-nums', vsHero(row) >= 0 ? 'text-win' : 'text-loss']">{{ vsHeroText(row) }}</span></span>
        <span v-else class="flex flex-col"><span class="text-xs text-subtext">{{ $t('Confidence') }}</span><span class="tabular-nums text-subtext">{{ confidenceText(row) }}</span></span>
      </div>
      <span v-if="statfilter && statfilter != 'win_rate'" class="text-xs text-subtext">{{ statFilterLabel(statfilter) }}: {{ getValueLocal(row.total_filter_type) }}</span>
      <build-code :build="row" :hero="row.hero" show="code" :align="copyOnly ? 'end' : 'start'" :copy-only="copyOnly" :class="{ 'ml-auto': copyOnly }"></build-code>
    </div>
    <p v-if="copyOnly" class="text-xs text-subtext">{{ $t('Tap the copy button to put the build code in your clipboard, then paste it in game chat.') }}</p>
  </div>
  <div id="table-container2" ref="tablecontainer2" class="min-w-0 max-md:hidden">
    <table class="w-full rounded-table" ref="responsivetable2">
      <thead>
        <tr>
          <th class="py-2 px-4 text-left text-sm leading-4">{{ $t('Build') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ $t('Games') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5">
              {{ $t('Win chance') }}
              <round-image :popup-hoverable="true" class="hidden md:block" size="small" icon="fas fa-info" title="info" popupsize="large">
                <p class="font-normal whitespace-normal">{{ $t('Win Chance is our calculated probability that a full talent build leads to a win, from level 1 through level 20. It is not a simple win rate. Because many games end before level 20, we infer what build a player was heading toward from the talents they did pick, and factor in both games that reached level 20 and games that did not.') }}</p>
                <a href="/FAQ#win-chance" class="inline-flex items-center mt-2 font-normal link-more">{{ $t('Read more in the FAQ') }}</a>
              </round-image>
            </span>
          </th>
          <th v-if="heroWinRate != null" class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap" :title="$t('Win chance against the hero\'s win rate in these filters')">{{ $t('vs hero avg') }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap" :title="$t('How far the win chance could be off, from how many games it is based on (95% confidence)')">{{ $t('Confidence') }}</th>
          <th v-if="statfilter && statfilter != 'win_rate'" class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ statFilterLabel(statfilter) }}</th>
          <th class="py-2 px-4 text-center text-sm leading-4 whitespace-nowrap">{{ $t('Build code') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, index) in talentbuilddata" :key="index">
          <td class="py-2.5 px-4"><build-code :build="row" :hero="row.hero" show="talents" align="start" :popup-hoverable="false"></build-code></td>
          <td class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ getValueLocal(row.games_played) }}</td>
          <td class="py-2.5 px-4"><stat-bar class="min-w-[9rem]" :value="Number(row.win_rate) || 0" :display-text="(Number(row.win_rate) || 0).toFixed(2)" suffix="%" color="teal"></stat-bar></td>
          <td v-if="heroWinRate != null" :class="['py-2.5 px-4 text-center font-semibold tabular-nums whitespace-nowrap', vsHero(row) >= 0 ? 'text-win' : 'text-loss']">{{ vsHeroText(row) }}</td>
          <td class="py-2.5 px-4 text-center text-subtext tabular-nums whitespace-nowrap">{{ confidenceText(row) }}</td>
          <td v-if="statfilter && statfilter != 'win_rate'" class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">{{ getValueLocal(row.total_filter_type) }}</td>
          <td class="py-2.5 px-4 text-center"><build-code :build="row" :hero="row.hero" show="code" align="center"></build-code></td>
        </tr>
      </tbody>
    </table>
  </div>
  </div>
</template>

<script>
import { statFilterLabel } from '../../../utils/statFilterLabel';
import { scaleTableToFit } from '../../../utils/scaleTable';

export default {
  name: 'GlobalTalentBuildsSection',
  components: {
  },
  props: {
    talentbuilddata: {
      Type: Object|Array
    },
    buildtype: String,
    statfilter: String,
    talentimages: Array,
    // The hero's win rate in the same filters; with it, each build shows how far above or below it is
    heroWinRate: { type: Number, default: null },
    // Phones: each build's copy button only, without its code
    copyOnly: { type: Boolean, default: false },
  },
  data() {
    return {
      windowWidth: window.innerWidth,
    };
  },

  mounted() {
    this.fitMobileTalents();
  },
  updated() {
    this.fitMobileTalents();
  },
  computed: {
  },
  watch: {
  },
  methods: {
    statFilterLabel,
    // On the narrowest phones a build's seven talents are wider than its card; shrink that row to fit
    fitMobileTalents() {
      this.$nextTick(() => {
        if (!window.matchMedia('(max-width: 767px)').matches) return;
        (this.$refs.mobiletalents || []).forEach(box => scaleTableToFit(box.firstElementChild, box));
      });
    },
    vsHero(row) {
      return (Number(row.win_rate) || 0) - this.heroWinRate;
    },
    vsHeroText(row) {
      const diff = this.vsHero(row);
      return (diff >= 0 ? '+' : '−') + Math.abs(diff).toFixed(2) + '%';
    },
    // The 95% margin of error for a win rate from this many games
    confidenceText(row) {
      const games = Number(row.games_played) || 0;
      if (!games) return '—';
      const rate = Math.min(1, Math.max(0, (Number(row.win_rate) || 0) / 100));
      return '±' + (1.96 * Math.sqrt((rate * (1 - rate)) / games) * 100).toFixed(2) + '%';
    },
    getValueLocal(value){
      return value ? value.toLocaleString('en-US') : "";
    },
  }
}
</script>