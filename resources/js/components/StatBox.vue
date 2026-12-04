<template>
  <!-- inline: the label over a large value with its comparison beside it ("global 26.1"), as the Figma's KPI cards.
       A card on the page, or with inner one level up for a card inside a panel -->
  <div v-if="inline" :class="['flex flex-col gap-1.5 min-w-0 text-left', inner ? 'bg-surface-1 rounded-control px-5 py-4' : 'bg-surface rounded-panel px-6 py-5']">
    <span class="text-sm text-subtext truncate" :title="$t(title)">{{ $t(title) }}</span>
    <!-- When the value and its comparison don't both fit (half-width cards on phones), the comparison wraps under the
         value rather than the value being cut short -->
    <div class="flex flex-wrap items-baseline gap-x-3 min-w-0">
      <!-- #value: something in the value's place, e.g. a dropdown to change it -->
      <slot name="value"><span :class="['text-[1.75rem] font-bold leading-normal whitespace-nowrap truncate max-w-full', valueClass || 'text-header']">{{ value }}</span></slot>
      <span v-if="secondstat !== undefined && secondstat !== null && secondstat !== ''" class="text-sm text-subtext whitespace-nowrap">{{ $t(secondcaption) }} <span :class="['font-semibold', secondtype === 'mmrchange' ? changeClass : 'text-white']">{{ formattedChange }}</span></span>
    </div>
  </div>
  <div v-else :class="[
    'inline-block m-1 max-md:mx-0 min-w-[10em] rounded px-3 py-2 text-left',
    tier ? '' : inner ? 'bg-surface' : 'bg-surface-1',
    accentClass,
    {
      'min-w-[16em]' : secondstat
    }
  ]" :style="tier ? tierStyle(tier) : null">
    <div class="flex gap-6">
      <div :class="['flex min-w-0', valueFirst ? 'flex-col-reverse' : 'flex-col']">
        <!-- A label too long for its box (some translations) ends in dots; hovering shows it whole -->
        <span :class="['text-sm truncate', { 'text-subtext': !tier }]" :title="$t(title)">{{ $t(title) }}</span>
        <span v-if="valueTier" class="flex items-center gap-2 min-w-0"><span :class="['text-xl font-semibold truncate', valueClass || 'text-header']">{{ value }}</span><rank-tier-pill :small="true" :tier="valueTier"></rank-tier-pill></span>
        <span v-else :class="['text-xl font-semibold', valueClass || { 'text-header': !tier }]">{{ value }}</span>
        <span v-if="caption" class="text-xs text-subtext mt-1">{{ caption }}</span>
      </div>
      <div v-if="secondstat" class="flex flex-col min-w-0">
        <span class="text-sm text-subtext truncate" :title="$t(secondcaption)">{{ $t(secondcaption) }}</span>
        <span :class="['text-xl font-semibold', changeClass]">{{ formattedChange }}</span>
      </div>
    </div>
  </div>
</template>

<script>
import { tierStyle } from './RankTierPill.vue';

// The colour a page passes becomes a stripe down the left edge
const ACCENTS = {
  blue: 'border-l-4 border-blue',
  lblue: 'border-l-4 border-lblue',
  teal: 'border-l-4 border-teal',
  red: 'border-l-4 border-red',
  yellow: 'border-l-4 border-yellow',
  purple: 'border-l-4 border-purple',
  'gray-dark': 'border-l-4 border-gray-dark',
};

  export default {
    name: 'StatBox',
    components: {
    },
    props: {
      title: String,
      secondstat: {
        type: [String, Number]
      },
      secondtype: String,
      secondcaption: String,
      color: String,
      winner: Boolean,
      value: {
        type: [String, Number]
      },
      // A rank ("Platinum 3") fills the box with that tier's colour
      tier: String,
      // A rank shown as a small tag after the value
      valueTier: String,
      valueFirst: Boolean,
      // A small line under the value, and a colour for the value itself
      caption: String,
      valueClass: String,
      // The KPI card layout: comparison beside the value, not in its own column
      inline: Boolean,
      // With inline, a card inside a panel; otherwise a box on an inner card (panel-box inner), a level darker than it
      inner: Boolean,
    },
    methods: {
      tierStyle,
    },
    computed: {
      accentClass() {
        return ACCENTS[this.color] || '';
      },
      changeClass() {
        if(this.secondtype != 'mmrchange'){
          return 'text-header';
        }
        return Number(this.secondstat) >= 0 ? 'text-win' : 'text-red';
      },
      formattedChange() {
        if(this.secondtype == 'mmrchange'){
          return this.secondstat > 0 ? `+${this.secondstat}` : this.secondstat;
        }
        else{
          return this.secondstat;
        }
      },
    },
  }
</script>
