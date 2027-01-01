<template>
  <!-- A chart card: the title on the left, the legend on the right (click an entry to hide or show it), the chart under them -->
  <div class="bg-surface-1 rounded-control p-4 min-w-0">
    <div v-if="title || legendItems.length" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 mb-3">
      <h4 class="text-sm font-semibold">{{ title ? $t(title) : '' }}</h4>
      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-subtext">
        <button
          v-for="item in legendItems"
          :key="item.index"
          type="button"
          :class="['inline-flex items-center gap-1.5 hover:text-white transition-colors', { 'line-through opacity-50': hidden.includes(item.index) }]"
          @click="toggle(item.index)"
        >
          <span v-if="item.reference" class="w-3 h-2.5 rounded-sm border border-dashed border-gray-light"></span>
          <span v-else-if="item.dashed" class="w-3 border-t-2 border-dashed" :style="{ borderColor: item.color }"></span>
          <span v-else class="w-2 h-2 rounded-full" :style="{ backgroundColor: item.color }"></span>
          {{ item.label }}
        </button>
      </div>
    </div>
    <!-- Bars across the card are as tall as their rows need, not a share of the width -->
    <div :class="{ relative: rowsHeight }" :style="rowsHeight ? { height: layoutPx(rowsHeight) } : null">
      <canvas ref="canvas" width="1500" height="600"></canvas>
    </div>
  </div>
</template>

<script>
import { formatDuration } from '../../utils/formatDuration';
import { formatDate, formatGameDate } from '../../utils/formatGameDate';
import { boardFit, layoutMedia, layoutPx } from '../../utils/layoutWidth';
import { markRaw } from 'vue';
import { Chart, Tooltip, registerables } from 'chart.js';
Chart.register(...registerables);

// Tooltips beside the pointer along the bars, on the hovered row (or column) the other way, so a long bar's tooltip
// doesn't sit over the middle of it
Tooltip.positioners.pointer = function (elements, eventPosition) {
  if (!elements.length) {
    return false;
  }
  const average = key => elements.reduce((sum, element) => sum + element.element[key], 0) / elements.length;
  return this.chart.options.indexAxis === 'y'
    ? { x: eventPosition.x, y: average('y') }
    : { x: average('x'), y: eventPosition.y };
};

// Like LineChart, but several series on one axis (e.g. you vs global).
// series: [{ label, data: [numbers aligned with labels], color: 'teal' | 'yellow' | 'red' | 'blue' | 'green' | 'gray',
//            dashed?, hidden? (off until clicked in the legend), axis?: 'right' (own scale, y2Label),
//            n?: [games behind each value, shown in the tooltip],
//            colors?: [a colour name per value, for bars],
//            points?: [a colour name per value, drawn as a dot on a line, e.g. win/loss] }]
// format / y2Format: 'number' | 'count' (whole numbers) | 'decimal2' | 'percent' | 'mmss' | 'pts', for axis ticks and tooltips.
// reference: a dashed line across the chart at that value (50 for win rates, 0 for leads), named referenceLabel.
const COLORS = {
  teal: '0, 139, 139',
  yellow: '217, 140, 64',
  red: '179, 54, 22',
  blue: '49, 91, 182',
  green: '64, 160, 24',
  gray: '140, 140, 150',
  purple: '168, 85, 247',
};

const PHONE = '(max-width: 767px)';
// The axis values and axis titles, white on the dark chart cards
export const TICK_COLOR = '#ffffff';
// Grid lines and axis lines as LineChart draws them; Chart.js's own default is black, lost on the dark cards
export const GRID_COLOR = 'rgba(255, 255, 255, 0.08)';

export function formatValue(value, format) {
  if (value === null || value === undefined || Number.isNaN(value)) return '-';
  // As Analytics shows them: percentages with one decimal (21.0%), other numbers with two (21.20)
  if (format === 'percent') return Number(value).toFixed(1) + '%';
  if (format === 'count') return Number(value).toLocaleString('en-US', { maximumFractionDigits: 0 });
  if (format === 'decimal2') return Number(value).toFixed(2);
  if (format === 'duration') return formatDuration(value);
  if (format === 'pts') return (value > 0 ? '+' : '') + round(value) + ' pts';
  if (format === 'mmss') {
    const sign = value < 0 ? '-' : '';
    const s = Math.round(Math.abs(value));
    return sign + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  }
  return Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Axis ticks stay plain (10%, 0.4, 1,000): the decimals are for the values themselves
export function formatTick(value, format) {
  if (format === 'percent') return round(value) + '%';
  if (format === 'pts') return (value > 0 ? '+' : '') + round(value) + ' pts';
  if (format === 'mmss' || format === 'duration') return formatValue(value, format);
  return round(value).toLocaleString('en-US');
}

// Each stacked bar's share written inside it, where there's room
function stackLabels(format) {
  return {
    id: 'stackLabels',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      ctx.save();
      ctx.font = '600 11px ' + Chart.defaults.font.family;
      ctx.fillStyle = '#ffffff';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      chart.data.datasets.forEach((set, i) => {
        if (set.reference || !chart.isDatasetVisible(i)) return;
        chart.getDatasetMeta(i).data.forEach((bar, j) => {
          const value = set.data[j];
          if (!value || Math.abs(bar.x - bar.base) < 32) return;
          ctx.fillText(formatValue(value, format), (bar.x + bar.base) / 2, bar.y);
        });
      });
      ctx.restore();
    },
  };
}

// How many dates to name along a chart of games
const DATES = 14;

function round(value) {
  return Math.round(value * 10) / 10;
}

export default {
  name: 'MultiSeriesChart',
  props: {
    type: { type: String, default: 'line' },
    labels: Array,
    series: Array,
    title: String,
    xLabel: String,
    yLabel: String,
    y2Label: String,
    format: { type: String, default: 'number' },
    y2Format: { type: String, default: 'number' },
    reference: { type: Number, default: null },
    referenceLabel: { type: String, default: '' },
    stacked: { type: Boolean, default: false },
    horizontal: { type: Boolean, default: false },
    // Fixed value axis bounds, e.g. 0-100 for stacked percentages
    min: { type: Number, default: null },
    max: { type: Number, default: null },
    // A line through games, each as wide as the next: labels are their times (ms), and each value is
    // { x: its place in labels, y, played: the date and time in its tooltip }, by x
    byGame: { type: Boolean, default: false },
    // Off: a line stops at a label it has no value for
    spanGaps: { type: Boolean, default: true },
    // Off where 0 is far from every value, as an MMR's
    fromZero: { type: Boolean, default: true },
    // A bar or dot can be clicked: emits pick with { index, series }
    pickable: { type: Boolean, default: false },
  },
  emits: ['pick'],
  data() {
    return {
      chart: null,
      // Datasets switched off from the legend
      hidden: this.series.map((s, i) => (s.hidden ? i : null)).filter(i => i !== null),
    };
  },
  computed: {
    rowsHeight() {
      if (!this.horizontal) return null;
      const row = this.stacked ? 44 : this.series.length > 1 ? 36 : 26;
      return (this.labels || []).length * row + 60;
    },
    legendItems() {
      const items = this.series.map((s, index) => ({ index, label: s.label, dashed: !!s.dashed, color: `rgb(${COLORS[s.color] || COLORS.teal})` }));
      if (this.reference !== null && !this.horizontal && this.referenceLabel) {
        items.unshift({ index: this.series.length, label: this.$t(this.referenceLabel), reference: true });
      }
      return items.filter(item => item.label);
    },
    // What the chart draws, so a parent re-render with the same numbers doesn't redraw it
    content() {
      return JSON.stringify([this.labels, this.series, this.reference]);
    },
  },
  mounted() {
    const phone = layoutMedia(PHONE).matches;
    // A chart across a whole panel is drawn lower, so it doesn't fill the screen
    const wide = this.$el.clientWidth * boardFit() > 1100;
    const aspectRatio = phone ? 1.3 : (wide ? 4.5 : 2.5);
    const valueAxis = this.horizontal ? 'x' : 'y';
    const categoryAxis = this.horizontal ? 'y' : 'x';
    const format = this.format;
    const y2Format = this.y2Format;
    const scales = {
      [categoryAxis]: {
        stacked: this.stacked,
        grid: { display: true, color: GRID_COLOR },
        border: { color: GRID_COLOR },
        ticks: { display: true, color: TICK_COLOR, ...(phone && !this.horizontal ? { maxRotation: 0, autoSkip: true, maxTicksLimit: 6 } : {}) },
        title: { display: !!this.xLabel, text: this.xLabel, color: TICK_COLOR },
      },
      [valueAxis]: {
        stacked: this.stacked,
        // Counts never go negative; also keeps an all-zero series from centring on 0
        beginAtZero: this.fromZero,
        ...(this.min !== null ? { min: this.min } : {}),
        ...(this.max !== null ? { max: this.max } : {}),
        grid: { display: true, color: GRID_COLOR },
        border: { color: GRID_COLOR },
        ticks: { display: true, color: TICK_COLOR, callback: value => formatTick(value, format) },
        title: { display: !!this.yLabel, text: this.$t(this.yLabel || ''), color: TICK_COLOR },
      },
    };
    if (this.byGame) {
      Object.assign(scales.x, {
        type: 'linear',
        bounds: 'data',
        afterBuildTicks: axis => {
          const step = Math.max(1, Math.ceil(this.labels.length / DATES));
          axis.ticks = this.labels.map((date, value) => ({ value })).filter(({ value }) => value % step === 0);
        },
      });
      Object.assign(scales.x.ticks, { autoSkip: true, maxRotation: 0, callback: value => formatDate(new Date(this.labels[value])) });
    }
    if (!this.horizontal) {
      scales.y2 = {
        display: this.series.some(s => s.axis === 'right'),
        position: 'right',
        beginAtZero: true,
        grid: { display: false },
        ticks: { color: TICK_COLOR, callback: value => formatTick(value, y2Format) },
        title: { display: !!this.y2Label, text: this.$t(this.y2Label || ''), color: TICK_COLOR },
      };
    }
    this.chart = markRaw(new Chart(this.$refs.canvas.getContext('2d'), {
      type: this.type,
      data: { labels: this.labels, datasets: this.datasets() },
      options: {
        responsive: true,
        // Phones: a taller plot so it isn't a thin strip
        aspectRatio,
        maintainAspectRatio: !this.rowsHeight,
        indexAxis: this.horizontal ? 'y' : 'x',
        onClick: event => this.clicked(event),
        // Horizontal bars: the row under the pointer (y), so moving between rows switches straight away
        interaction: { mode: this.byGame ? 'nearest' : 'index', intersect: false, axis: this.horizontal ? 'y' : 'x' },
        plugins: {
          // The card draws the title and legend
          title: { display: false },
          legend: { display: false },
          tooltip: {
            // Jumps to the new row instead of gliding over from the last one
            animation: { duration: 0 },
            position: 'pointer',
            filter: item => !item.dataset.reference,
            callbacks: {
              ...(this.byGame ? { title: items => (items.length ? formatGameDate(items[0].raw.played) : '') } : {}),
              label: item => {
                const value = this.horizontal ? item.parsed.x : item.parsed.y;
                const n = item.dataset.n ? item.dataset.n[item.dataIndex] : null;
                const f = item.dataset.yAxisID === 'y2' ? y2Format : format;
                return item.dataset.label + ': ' + formatValue(value, f) + (n !== null && n !== undefined ? ' (' + n.toLocaleString('en-US') + ' games)' : '');
              },
            },
          },
        },
        scales,
      },
      plugins: this.stacked && this.horizontal ? [stackLabels(format)] : [],
    }));
  },
  watch: {
    content() {
      if (!this.chart) {
        return;
      }
      this.chart.data.labels = this.labels;
      this.chart.data.datasets = this.datasets();
      this.chart.update();
    },
  },
  beforeUnmount() {
    this.chart?.destroy();
  },
  methods: {
    layoutPx,
    clicked(event) {
      if (!this.pickable) {
        return;
      }
      // Not the reference line, which runs through every bar
      const mark = this.chart.getElementsAtEventForMode(event, 'nearest', { intersect: this.series.length > 1, axis: this.horizontal ? 'y' : 'x' }, false)
        .find(item => item.datasetIndex < this.series.length);
      if (mark) {
        this.$emit('pick', { index: mark.index, series: mark.datasetIndex });
      }
    },
    // The first and last segment showing in this stack (switched-off and empty ones left out) get the round corners
    stackRadius(context) {
      const { chart, dataIndex, datasetIndex } = context;
      const shown = chart.data.datasets
        .map((dataset, index) => index)
        .filter(index => !chart.data.datasets[index].reference && chart.isDatasetVisible(index) && Number(chart.data.datasets[index].data[dataIndex]) > 0);
      const start = shown[0] === datasetIndex ? 4 : 0;
      const end = shown[shown.length - 1] === datasetIndex ? 4 : 0;
      return this.horizontal
        ? { topLeft: start, bottomLeft: start, topRight: end, bottomRight: end }
        : { bottomLeft: start, bottomRight: start, topLeft: end, topRight: end };
    },
    toggle(index) {
      const visible = this.hidden.includes(index);
      this.hidden = visible ? this.hidden.filter(i => i !== index) : [...this.hidden, index];
      this.chart?.setDatasetVisibility(index, visible);
      this.chart?.update();
    },
    datasets() {
      // Line charts mark each value with a dot, unless there are too many to tell apart. With gaps, one alone is only a dot
      const dots = this.type === 'line' && (this.labels || []).length <= (this.spanGaps ? 30 : 60);
      const sets = this.series.map(s => {
        const rgb = COLORS[s.color] || COLORS.teal;
        return {
          label: s.label,
          data: s.data,
          n: s.n || null,
          backgroundColor: s.colors ? s.colors.map(c => `rgb(${COLORS[c] || rgb})`) : `rgba(${rgb}, ${this.type === 'bar' ? 1 : 0.2})`,
          borderColor: `rgba(${rgb}, 1)`,
          borderWidth: this.type === 'bar' ? 0 : 2,
          // Bars round their outer end by 4px; a stack rounds only its two outer ends, not the joins inside it
          ...(this.type === 'bar' ? (this.stacked ? { borderRadius: this.stackRadius, borderSkipped: false } : { borderRadius: 4, borderSkipped: 'start' }) : {}),
          pointRadius: s.points || dots ? 4 : 0,
          pointHoverRadius: s.points || dots ? 5 : 3,
          pointBackgroundColor: `rgba(${rgb}, 1)`,
          pointBorderColor: `rgba(${rgb}, 1)`,
          ...(s.points ? { pointBackgroundColor: s.points.map(c => `rgba(${COLORS[c] || rgb}, 1)`), pointBorderColor: s.points.map(c => `rgba(${COLORS[c] || rgb}, 1)`) } : {}),
          spanGaps: this.spanGaps,
          borderDash: s.dashed ? [6, 4] : [],
          hidden: this.hidden.includes(this.series.indexOf(s)),
          ...(this.horizontal ? {} : { yAxisID: s.axis === 'right' ? 'y2' : 'y' }),
        };
      });
      if (this.reference !== null && !this.horizontal) {
        sets.push({
          type: 'line',
          reference: true,
          label: this.$t(this.referenceLabel),
          data: (this.labels || []).map((label, x) => (this.byGame ? { x, y: this.reference } : this.reference)),
          borderColor: 'rgba(160, 160, 170, 0.8)',
          borderWidth: 1,
          borderDash: [4, 4],
          pointRadius: 0,
          pointHoverRadius: 0,
          fill: false,
          yAxisID: 'y',
          order: -1,
        });
      }
      return sets;
    },
  },
};
</script>
