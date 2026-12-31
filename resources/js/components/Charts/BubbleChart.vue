<template>
  <div>
    <div v-if="!points" class="flex flex-wrap justify-center gap-2 mb-2">
      <custom-button text="All" alt="All" size="small" :disabled="selectedRoles.length > 0" :ignoreclick="true" @click="showAll"></custom-button>
      <custom-button
        v-for="role in roles"
        :key="role"
        :text="role"
        :alt="role"
        size="small"
        :disabled="!selectedRoles.includes(role)"
        :ignoreclick="true"
        @click="toggleRole(role)"
      ></custom-button>
    </div>
    <div id="hero-bubble-chart">
      <canvas ref="chartRef" width="1500" height="750"></canvas>
    </div>
  </div>
</template>

<script>
  import { Chart, BubbleController, CategoryScale, LinearScale, PointElement, Title, Tooltip } from 'chart.js';
  import { markRaw } from 'vue';
  import { formatTick, formatValue, GRID_COLOR, TICK_COLOR } from './MultiSeriesChart.vue';
  Chart.register(BubbleController, CategoryScale, LinearScale, PointElement, Title, Tooltip);

  export default {
    name: 'BubbleChart',
    props: {
      // Hero Stats' heroes: win rate against games
      heroData: { type: Array, default: () => [] },
      // Or any points instead, [{ label, x, y, image? }], with their own axes (MultiSeriesChart's formats)
      points: { type: Array, default: null },
      xLabel: { type: String, default: 'Win Rate' },
      yLabel: { type: String, default: 'Games' },
      xFormat: { type: String, default: 'number' },
      yFormat: { type: String, default: 'number' },
      // A point can be clicked: emits pick with its index
      pickable: { type: Boolean, default: false },
    },
    emits: ['pick'],
    data() {
      return {
        chartRef: null,
        roles: ['Bruiser', 'Healer', 'Melee Assassin', 'Ranged Assassin', 'Support', 'Tank'],
        // Empty means All
        selectedRoles: [],
      };
    },
    mounted() {
      this.chartRef = this.$refs.chartRef;
      const ctx = this.chartRef.getContext('2d');
      if (this.points) {
        this.drawPoints(ctx);
        return;
      }
      let images = {};
    // Preload images
      Promise.all(
        this.heroData.map((hero) => {
          return new Promise((resolve) => {
            const img = new Image();
            img.src = `/images/heroes/circular/${hero.short_name}.png`;
            let radius = this.calculateRadius(hero);
            img.height = radius;
            img.width = radius;
            img.style.borderRadius = "50%";

            img.onload = () => {
              images[hero.short_name] = img;
              resolve();
            };

          });
        })
        ).then(() => {
          const chartdata = this.heroData.map((hero) => ({
            label: hero.name,
            pointStyle: images[hero.short_name],
            radius: this.calculateRadius(hero),
            data: [
            {
              x: parseFloat(hero.win_rate).toFixed(2),
              y: hero.games_played,
              r: this.calculateRadius(hero)
            }
            ]
          }));

          // The images can finish loading after the page has moved on.
          if (this.unmounted) return;

          this.chart = new Chart(ctx, {
            type: 'bubble',
            data: {
              labels: "",
              datasets: chartdata
            },
            options: {
              responsive: true,
              legend: {
                display: false
              },
              title: {
                display: true,
                text: 'Games Played vs. Win Rate (Win Rate vs. Pick Rate vs. Ban Rate)'
              },
              scales: {
                x: {
                  title: {
                    display: true,
                    text: 'Win Rate'
                  }
                },
                y: {
                  title: {
                    display: true,
                    text: 'Games'
                  }
                }
              },
              plugins: {
                title: {
                  display: true,
                  text: 'Games Played vs. Win Rate (Win Rate vs. Pick Rate vs. Ban Rate)'
                },
                tooltip: {
                  mode: 'point',
                  displayColors: false
                },
                legend: {
                  display: false
                }
              }
            }
          });
          this.applyRoles();
        });
      },
      beforeUnmount() {
        this.unmounted = true;
        this.chart?.destroy();
      },
      methods: {
        async drawPoints(ctx) {
          const images = {};
          await Promise.all([...new Set(this.points.map(point => point.image).filter(Boolean))].map(src => new Promise(resolve => {
            const img = new Image(28, 28);
            img.onload = () => {
              images[src] = img;
              resolve();
            };
            // Without its picture it's a dot
            img.onerror = resolve;
            img.src = src;
          })));
          if (this.unmounted) return;

          const axis = (label, format) => ({
            title: { display: true, text: this.$t(label), color: TICK_COLOR },
            grid: { color: GRID_COLOR },
            border: { color: GRID_COLOR },
            ticks: { color: TICK_COLOR, callback: value => formatTick(value, format) },
          });
          this.chart = markRaw(new Chart(ctx, {
            type: 'bubble',
            data: {
              datasets: this.points.map(point => ({
                label: point.label,
                backgroundColor: 'rgba(0, 139, 139, 0.8)',
                borderColor: 'transparent',
                ...(images[point.image] ? { pointStyle: images[point.image] } : {}),
                data: [{ x: point.x, y: point.y, r: images[point.image] ? 14 : 6 }],
              })),
            },
            options: {
              responsive: true,
              onClick: event => {
                const [mark] = this.pickable ? this.chart.getElementsAtEventForMode(event, 'nearest', { intersect: true }, false) : [];
                if (mark) {
                  this.$emit('pick', mark.datasetIndex);
                }
              },
              scales: { x: axis(this.xLabel, this.xFormat), y: axis(this.yLabel, this.yFormat) },
              plugins: {
                legend: { display: false },
                tooltip: {
                  mode: 'point',
                  displayColors: false,
                  callbacks: { label: item => `${item.dataset.label}: ${formatValue(item.parsed.x, this.xFormat)} · ${formatValue(item.parsed.y, this.yFormat)}` },
                },
              },
            },
          }));
        },
        toggleRole(role) {
          this.selectedRoles = this.selectedRoles.includes(role)
            ? this.selectedRoles.filter(r => r !== role)
            : [...this.selectedRoles, role];
          // Picking every role is the same as All
          if (this.selectedRoles.length === this.roles.length) {
            this.selectedRoles = [];
          }

          this.applyRoles();
        },
        showAll() {
          this.selectedRoles = [];
          this.applyRoles();
        },
        applyRoles() {
          if (!this.chart) return;
          // One dataset per hero, in heroData order; hidden ones drop out of the axis range
          this.heroData.forEach((hero, index) => {
            this.chart.setDatasetVisibility(index, !this.selectedRoles.length || this.selectedRoles.includes(hero.role));
          });
          this.chart.update();
        },
        calculateRadius(hero) {
          //This works for initial load of page, but if the page is resized without a reload, the images dont change.  This can be fixed through recreating the chart any time the page changes size, but there are performance issues with this.

          const baseWidth = 1500;
          const baseHeight = 750;
          const currentWidth = this.chartRef.clientWidth;
          const currentHeight = this.chartRef.clientHeight;

          const scaleFactor = Math.min(currentWidth / baseWidth, currentHeight / baseHeight);

          let radius;

          if(hero.ban_rate > 0){
            radius = (((hero.win_rate + hero.pick_rate + hero.ban_rate) / 300) * 200) * scaleFactor;
          }else{


            radius = (((hero.win_rate + hero.pick_rate) / 250) * 200) * scaleFactor;


          }
          return parseFloat(radius.toFixed(2));
        }


      }
    }
  </script>

  <style scoped>
    #hero-bubble-chart {
      width: 100%;
      height: 100%;
      max-width: 93.75rem;
      max-height: 46.875rem;
      margin-left:auto;
      margin-right:auto;
    }
    #hero-bubble-chart canvas {
      width: 100% !important;
      height: 100% !important;
    }
  </style>
