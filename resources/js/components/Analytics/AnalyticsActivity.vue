<template>
  <div class="flex flex-col gap-6">
    <!-- The answers first -->
    <div class="flex flex-wrap gap-4">
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Orders/Min'" :value="num(ordersPerMinute('you'))" :secondstat="num(ordersPerMinute('global'))" :secondcaption="'global'"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Lvl 10 Talent'" :value="clock(talentRow('you', 3).avg_seconds)" :secondstat="clock(talentRow('global', 3).avg_seconds)" :secondcaption="'global'"></stat-box>
      <stat-box :inline="true" class="!m-0 !min-w-0 flex-1 max-md:basis-[calc(50%-0.5rem)]" :title="'Lvl 20 Talent'" :value="clock(talentRow('you', 6).avg_seconds)" :secondstat="clock(talentRow('global', 6).avg_seconds)" :secondcaption="'global'"></stat-box>
    </div>

    <analytics-heading :title="'Activity over the game'" :takeaway="apmTakeaway">
      <template #info>
        {{ $t("Everything on this tab comes from the orders saved in your replays: each ability key press, attack order and talent pick, with the game time it happened. Replays don't record what happened on screen, such as each auto-attack or whether an ability hit. Global is a sample of other players' games under the same filters.") }}
        <br /><br />
        {{ $t('This chart is the average number of orders given in each game minute, over the games still running at that minute. An order is anything with an ability attached: ability key presses, attack, stop, mount and hearth. Plain move clicks and other mouse movement are not counted. Late minutes come from only a few long games, so they jump around more.') }}
      </template>
      <multi-series-chart
        :labels="minuteLabels"
        :title="'Orders per minute over the game'"
        :yLabel="'Orders per minute'"
        :series="apmSeries"
      ></multi-series-chart>
    </analytics-heading>
    <analytics-heading :title="'When you pick talents'" :takeaway="talentTakeaway">
      <template #info>
        {{ $t("Average game time when the talent for each tier was chosen. That's when you clicked the talent, which can be later than when your team reached the level. Choose a hero in the filters to compare like for like.") }}
      </template>
      <multi-series-chart
        type="bar"
        format="mmss"
        :title="'Game time when you pick each talent tier'"
        :labels="tierLabels"
        :yLabel="'Game time'"
        :series="talentSeries"
      ></multi-series-chart>
    </analytics-heading>
    <analytics-heading :title="'Ability usage'">
      <template #info>
        {{ $t("Presses count every time you pressed an ability's key or gave that order. Casts estimate how many times you actually used it: a press within 2 seconds of the previous press is the same cast, and for single-charge abilities with a known cooldown, a press before 60% of the base cooldown has passed isn't a new cast. Attack shows the difference best: you give hundreds of attack orders a game, but casts roughly count separate bursts of attacking, since the auto-attacks themselves aren't in replays. Per game figures average over all your games on that hero, including games where you never pressed it.") }}
      </template>
      <!-- As on the Talents page: pick a hero from the grid (the heroes you played with ability data); once picked, All heroes goes
           back to the grid and the hero's name switches to another -->
      <p v-if="!pickableHeroes.length" class="text-center text-gray-light">{{ $t('No ability data for these filters yet.') }}</p>
      <hero-selection v-else-if="abilityHero === null && pickableHeroes.length > 1" :heroes="pickableHeroes" :inner="true" :subtitle="'Pick a hero to see how you use their abilities.'" @hero-clicked="abilityHero = $event.id"></hero-selection>
      <div v-for="hero in abilityHeroes" :key="hero.id" class="flex flex-col gap-3">
        <div>
          <button v-if="pickableHeroes.length > 1" type="button" class="inline-flex items-center text-sm text-lteal link-back mb-2" @click="abilityHero = null">{{ $t('All heroes') }}</button>
          <h3 class="font-bold flex flex-wrap items-baseline gap-x-2">
            <hero-heading-select v-if="pickableHeroes.length > 1" :heroes="pickableHeroes" :value="hero.id" textclass="" @hero-changed="abilityHero = Number($event)"></hero-heading-select>
            <template v-else>{{ heroName(hero.id) }}</template>
            <span class="text-sm font-normal text-subtext">{{ $t('(:games games)', { games: hero.games }) }}</span>
          </h3>
          <p v-if="hero.takeaway" class="text-sm text-subtext">{{ hero.takeaway }}</p>
        </div>
        <multi-series-chart type="bar" :horizontal="true" :labels="hero.chart.labels" :title="$t(':hero · presses and casts per game', { hero: heroName(hero.id) })" :series="hero.chart.series"></multi-series-chart>
        <analytics-numbers :label="'Show every ability; click one for its usage over the game'">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th>{{ $t('Ability') }}</th>
                <th>
                  <span class="inline-flex items-center gap-1">
                    {{ $t('Presses per game') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t("Every key press or order for this ability, averaged over all your games on this hero. Pressing the key again while it's on cooldown still adds a press.") }}</p></slot>
                    </round-image>
                  </span>
                </th>
                <th>
                  <span class="inline-flex items-center gap-1">
                    {{ $t('Casts per game') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t("Presses grouped into estimated uses: repeats within 2 seconds count once, and presses while a single-charge ability is likely still on cooldown don't count. Abilities whose cooldown gets reduced or reset can be undercounted.") }}</p></slot>
                    </round-image>
                  </span>
                </th>
                <th>
                  <span class="inline-flex items-center gap-1">
                    {{ $t('Global presses') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t("The global columns are the same figures from a sample of other players' games on this hero, under the same filters.") }}</p></slot>
                    </round-image>
                  </span>
                </th>
                <th>{{ $t('Global casts') }}</th>
                <th>
                  <span class="inline-flex items-center gap-1">
                    {{ $t('Games used in') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t('Share of your games on this hero where you pressed this ability at least once.') }}</p></slot>
                    </round-image>
                  </span>
                </th>
                <th>{{ $t('Global games used in') }}</th>
                <th>
                  <span class="inline-flex items-center gap-1">
                    {{ $t('First use') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t('Average game time of your first press, over the games where you used it.') }}</p></slot>
                    </round-image>
                  </span>
                </th>
              </tr>
            </thead>
            <tbody>
              <template v-for="row in hero.abilities" :key="row.ability_id">
                <tr class="cursor-pointer" :class="{ 'font-bold': isSelected(hero.id, row) }" @click="selectAbility(hero.id, row)">
                  <td>
                    <div class="flex items-center gap-2">
                      <img v-if="row.icon" :src="`/images/talents/${row.icon}`" :alt="$gameText(row, 'name')" class="w-8 h-8" />
                      <span>{{ $gameText(row, 'name') }} <span class="text-sm text-gray-light">{{ slotLabel(row.slot) }}</span></span>
                    </div>
                  </td>
                  <td>{{ perGame(row.you) }}</td>
                  <td>{{ castsPerGame(row.you) }}</td>
                  <td>{{ perGame(row.global) }}</td>
                  <td>{{ castsPerGame(row.global) }}</td>
                  <td>{{ row.you ? share(row.you.games_used, row.you.games) : '-' }}</td>
                  <td>{{ row.global ? share(row.global.games_used, row.global.games) : '-' }}</td>
                  <td>{{ row.you ? clock(row.you.avg_first_use) : '-' }}</td>
                </tr>
                <!-- The clicked ability's graph opens right under it; clicking the row again closes it -->
                <tr v-if="isSelected(hero.id, row)">
                  <td colspan="8">
                    <loading-component v-if="timelineLoading" :compact="true"></loading-component>
                    <p v-else-if="timelineError" class="text-center text-gray-light">{{ timelineError }}</p>
                    <p v-else-if="timeline && !timelineHasData" class="text-center text-gray-light">{{ $t('Per-minute data for this ability is still being filled in for your games. Check back soon.') }}</p>
                    <template v-else-if="timeline">
                      <multi-series-chart
                        :labels="timelineMinutes.map(m => $t(':count min', { count: m }))"
                        :yLabel="'Per game, in that minute'"
                        :y2Label="'Deaths / takedowns per game, in that minute'"
                        :series="timelineSeries"
                      ></multi-series-chart>
                      <div class="text-sm text-subtext">
                        <span class="inline-flex items-center gap-1">
                          {{ $t(':row over the game. Click a legend item to show or hide it, e.g. your deaths and takedowns.', { row: $gameText(row, 'name') }) }}
                          <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                            <slot><p class="text-sm p-2 text-left">{{ $t("Per game is the average count in that game minute, over your games on this hero still running at that minute; games where you didn't press it count as 0. Your lines stop once fewer than 5 of your games were still running at that minute, since one or two games aren't a fair average. Deaths and takedowns use the right axis.") }}</p></slot>
                          </round-image>
                        </span>
                      </div>
                    </template>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </analytics-numbers>
      </div>
    </analytics-heading>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';
import { talentLevels } from '../../utils/talentLevels';

// Fewest of your games still running for a minute to be drawn on the per-ability graph
const MIN_TIMELINE_GAMES = 5;

export default {
  name: 'AnalyticsActivity',
  mixins: [analytics],
  props: {
    data: Object,
    maps: Object,
    heroes: Array,
    // Full hero rows (portraits, roles), for the Ability usage hero picker
    heroList: { type: Array, default: () => [] },
    // The page's current filters as sent to /Analytics/Data
    filterParams: Object,
    // Where tab data comes from: /Analytics/Data/, or the public sample's
    dataUrl: { type: String, default: '/Analytics/Data/' },
  },
  data() {
    return {
      slotOrder: ['Basic', 'Trait', 'Heroic', 'Activable', 'Mount', 'Hearth'],
      // The hero Ability usage shows; null: the hero grid to pick one from
      abilityHero: null,
      selected: null,
      timeline: null,
      timelineLoading: false,
      timelineError: '',
      timelineCache: {},
    };
  },
  computed: {
    // The filtered hero's own levels, e.g. Chromie's
    tierLabels() {
      const hero = this.heroList.find(h => h.id == this.filterParams?.hero);
      return talentLevels(hero).map(level => this.$t('Level :level', { level }));
    },
    minutes() {
      return [...new Set(this.data.apm.map(r => r.minute))].sort((a, b) => a - b);
    },
    minuteLabels() {
      return this.minutes.map(m => this.$t(':count min', { count: m }));
    },
    apmSeries() {
      return this.whos().map(w => ({ label: this.whoLabel(w), data: this.apm(w), color: this.whoColor(w), n: this.apmGames(w) }));
    },
    talentSeries() {
      return this.whos().map(w => ({ label: this.whoLabel(w), data: this.talents(w), color: this.whoColor(w), n: this.talentPicks(w) }));
    },
    apmTakeaway() {
      const mine = this.ordersPerMinute('you');
      if (mine === null) return null;
      const count = this.num(mine);
      return (this.game ? this.$t('You gave :count orders a minute on average', { count }) : this.$t('You give :count orders a minute on average', { count })) + this.versus(mine, this.ordersPerMinute('global')) + '.';
    },
    talentTakeaway() {
      // Average gap to global over the tiers both have
      const you = this.talents('you');
      const global = this.talents('global');
      const gaps = you.map((v, i) => (v !== null && global[i] !== null ? v - global[i] : null)).filter(v => v !== null);
      if (!gaps.length) return null;
      const gap = gaps.reduce((a, b) => a + b, 0) / gaps.length;
      if (Math.abs(gap) < 3) return this.game ? this.$t('You picked talents at about the same time as most players.') : this.$t('You pick talents at about the same time as most players.');
      const time = this.clock(Math.abs(gap));
      if (gap > 0) return this.game ? this.$t('You picked talents :time later than most players, on average.', { time }) : this.$t('You pick talents :time later than most players, on average.', { time });
      return this.game ? this.$t('You picked talents :time sooner than most players, on average.', { time }) : this.$t('You pick talents :time sooner than most players, on average.', { time });
    },
    // Your heroes, most played first, each with its abilities paired you / global
    heroesPlayed() {
      return (this.data.hero_games || [])
        .filter(r => r.who === 'you')
        .sort((a, b) => b.games - a.games)
        .map(r => ({ id: r.hero_id, games: r.games }));
    },
    // The full hero rows (portraits, roles) of your heroes that have ability data, most played first: the picker's heroes
    pickableHeroes() {
      const withData = new Set((this.data.ability_usage || []).filter(r => r.who === 'you').map(r => Number(r.hero_id)));
      return this.heroesPlayed
        .filter(hero => withData.has(Number(hero.id)))
        .map(hero => (this.heroList || []).find(row => Number(row.id) === Number(hero.id)))
        .filter(Boolean);
    },
    // The picked hero; with only one hero to pick from, that one
    shownAbilityHero() {
      if (this.pickableHeroes.length === 1) return Number(this.pickableHeroes[0].id);
      return this.pickableHeroes.some(hero => Number(hero.id) === this.abilityHero) ? this.abilityHero : null;
    },
    abilityHeroes() {
      const rows = this.data.ability_usage || [];
      const shared = this.sharedAbilityNames();
      return this.heroesPlayed.filter(hero => Number(hero.id) === this.shownAbilityHero).map(hero => {
        const byAbility = {};
        rows.filter(r => r.hero_id === hero.id).forEach(r => {
          byAbility[r.ability_id] = byAbility[r.ability_id] || { ability_id: r.ability_id, name: r.name, localized_name: r.localized_name || shared[r.name], slot: r.slot, icon: r.icon };
          byAbility[r.ability_id][r.who] = r;
        });
        const abilities = Object.values(byAbility)
          .filter(a => a.you)
          .sort((a, b) => this.slotRank(a.slot) - this.slotRank(b.slot) || b.you.uses - a.you.uses);
        return { ...hero, abilities, chart: this.abilityChart(abilities), takeaway: this.abilityGap(abilities) };
      }).filter(hero => hero.abilities.length);
    },
    timelineMinutes() {
      return [...new Set((this.timeline || []).map(r => r.minute))].sort((a, b) => a - b);
    },
    // Games loaded before per-minute counts existed have none, which reads as all zeros
    timelineHasData() {
      return (this.timeline || []).some(r => Number(r.presses) > 0);
    },
    timelineSeries() {
      // Your lines stop where fewer than MIN_TIMELINE_GAMES of your games were still running: one or two games aren't an average
      const line = (who, field) => this.timelineMinutes.map(m => {
        const row = this.timeline.find(r => r.who === who && r.minute === m);
        if (!row || row[field] === null || (who === 'you' && Number(row.games) < MIN_TIMELINE_GAMES)) return null;
        return this.round(row[field], 2);
      });
      return [
        { label: this.$t('Your presses'), data: line('you', 'presses'), color: 'teal' },
        { label: this.$t('Your casts'), data: line('you', 'casts'), color: 'teal', dashed: true },
        { label: this.$t('Global presses'), data: line('global', 'presses'), color: 'yellow' },
        { label: this.$t('Global casts'), data: line('global', 'casts'), color: 'yellow', dashed: true },
        { label: this.$t('Your deaths'), data: line('you', 'deaths'), color: 'red', axis: 'right', hidden: true },
        { label: this.$t('Your takedowns'), data: line('you', 'takedowns'), color: 'blue', axis: 'right', hidden: true },
      ];
    },
  },
  methods: {
    apm(who) {
      return this.minutes.map(m => {
        const row = this.data.apm.find(r => r.who === who && r.minute === m);
        return row ? this.round(row.commands, 1) : null;
      });
    },
    apmGames(who) {
      return this.minutes.map(m => {
        const row = this.data.apm.find(r => r.who === who && r.minute === m);
        return row ? row.games : null;
      });
    },
    // Over every minute played, so long games' late minutes weigh in by how many games reached them
    ordersPerMinute(who) {
      const rows = this.data.apm.filter(r => r.who === who);
      const minutes = rows.reduce((sum, r) => sum + Number(r.games), 0);
      return minutes ? rows.reduce((sum, r) => sum + Number(r.commands) * Number(r.games), 0) / minutes : null;
    },
    talentRow(who, tier) {
      return this.data.talent_timing.find(r => r.who === who && r.tier === tier) || {};
    },
    talentPicks(who) {
      return [0, 1, 2, 3, 4, 5, 6].map(tier => this.talentRow(who, tier).picks ?? null);
    },
    // Top abilities by your presses, presses and casts side by side
    abilityChart(abilities) {
      const top = [...abilities].sort((a, b) => b.you.uses - a.you.uses).slice(0, 4);
      const labels = top.flatMap(a => [this.$t(':ability presses', { ability: this.$gameText(a, 'name') }), this.$t(':ability casts', { ability: this.$gameText(a, 'name') })]);
      const values = who => top.flatMap(a => [this.perGameValue(a[who]), this.castsValue(a[who])]);
      return {
        labels,
        series: [
          { label: this.$t('You'), data: values('you'), color: 'teal' },
          { label: this.$t('Global'), data: values('global'), color: 'yellow' },
        ],
      };
    },
    // The ability you cast most differently from other players
    abilityGap(abilities) {
      let best = null;
      abilities.forEach(a => {
        const mine = this.castsValue(a.you);
        const global = this.castsValue(a.global);
        if (mine === null || !global) return;
        const ratio = Math.abs(mine - global) / global;
        if (!best || ratio > best.ratio) best = { ratio, name: this.$gameText(a, 'name'), mine, global };
      });
      if (!best || best.ratio < 0.15) {
        if (!best) return null;
        return this.game ? this.$t('You used your abilities about as often as most players.') : this.$t('You use your abilities about as often as most players.');
      }
      const params = { ability: best.name, mine: this.num(best.mine), global: this.num(best.global) };
      if (this.game) {
        return best.mine > best.global
          ? this.$t('You cast :ability more than most players: :mine times vs :global a game.', params)
          : this.$t('You cast :ability less than most players: :mine times vs :global a game.', params);
      }
      return best.mine > best.global
        ? this.$t('You cast :ability more than most players: :mine times a game vs :global.', params)
        : this.$t('You cast :ability less than most players: :mine times a game vs :global.', params);
    },
    // Abilities with no hero page text: orders, map vehicles, mounts, and hero sub-abilities the hero pages don't list
    sharedAbilityNames() {
      return {
        'Attack': this.$t('Attack'),
        'Charge': this.$t('Charge'),
        'Dragon Breath': this.$t('Dragon Breath'),
        'Hearthstone': this.$t('Hearthstone'),
        'Leave Vehicle': this.$t('Leave Vehicle'),
        'Particle Cannon': this.$t('Particle Cannon'),
        'Particle Cannon (fire)': this.$t('Particle Cannon (fire)'),
        'Rocket Fist': this.$t('Rocket Fist'),
        'Savage Charge': this.$t('Savage Charge'),
        'Shield': this.$t('Shield'),
        'Sky Laser': this.$t('Sky Laser'),
        'Spell Shield - Disabled': this.$t('Spell Shield - Disabled'),
        'Spray': this.$t('Spray'),
        'Stop / Hold': this.$t('Stop / Hold'),
        'Summon Mount': this.$t('Summon Mount'),
        'Tactical Strikes': this.$t('Tactical Strikes'),
        'Tactical Strikes (stop)': this.$t('Tactical Strikes (stop)'),
        'Taunt / Dance': this.$t('Taunt / Dance'),
        'Unsummon Mount': this.$t('Unsummon Mount'),
        'Vehicle Attack': this.$t('Vehicle Attack'),
        'Voice Line': this.$t('Voice Line'),
        'Cancel Symbiote': this.$t('Cancel Symbiote'),
        'Carapace': this.$t('Carapace'),
        'Spike Burst': this.$t('Spike Burst'),
        'Stab': this.$t('Stab'),
        'Self-Destruct': this.$t('Self-Destruct'),
        'Cancel Ice Block': this.$t('Cancel Ice Block'),
        'Ice Block': this.$t('Ice Block'),
        'Explosive Rune': this.$t('Explosive Rune'),
        'Leave Molten Core': this.$t('Leave Molten Core'),
        'Molten Swing': this.$t('Molten Swing'),
        'Exit Bunker': this.$t('Exit Bunker'),
        'Pick Up Potion': this.$t('Pick Up Potion'),
      };
    },
    slotBase(slot) {
      return (slot || '').replace(' (sub)', '');
    },
    slotRank(slot) {
      const rank = this.slotOrder.indexOf(this.slotBase(slot));
      return rank === -1 ? this.slotOrder.length : rank;
    },
    slotLabel(slot) {
      const base = this.slotBase(slot);
      const labels = { Basic: this.$t('Basic'), Trait: this.$t('Trait'), Heroic: this.$t('Heroic'), Activable: this.$t('Active'), Mount: this.$t('Mount'), Hearth: this.$t('Hearth'),
        'Triglav Protector': this.$t('Triglav Protector'), 'Dragon Knight': this.$t('Dragon Knight'), Symbiote: this.$t('Symbiote'), 'Molten Core': this.$t('Molten Core') };
      return labels[base] || base;
    },
    castsPerGame(row) {
      return this.num(this.castsValue(row));
    },
    castsValue(row) {
      // A game loaded just before casts were recorded has none yet; scale from the games that do
      if (!row || !row.games || !row.casts_games) {
        return null;
      }
      return this.round((row.casts * (row.games_used / row.casts_games)) / row.games, 2);
    },
    isSelected(heroId, row) {
      return this.selected && this.selected.hero === heroId && this.selected.ability === row.ability_id;
    },
    async selectAbility(heroId, row) {
      if (this.isSelected(heroId, row)) {
        this.selected = null;
        return;
      }
      this.selected = { hero: heroId, ability: row.ability_id, name: this.$gameText(row, 'name') };
      const params = { ...this.filterParams, ability_hero: heroId, ability_id: row.ability_id };
      const key = JSON.stringify(params);
      this.timelineError = '';
      if (this.timelineCache[key]) {
        this.timeline = this.timelineCache[key];
        return;
      }
      this.timeline = null;
      this.timelineLoading = true;
      try {
        const response = await this.$axios.post(this.dataUrl + 'ability', params);
        this.timelineCache[key] = response.data.timeline;
        if (this.isSelected(heroId, row)) {
          this.timeline = response.data.timeline;
        }
      } catch (e) {
        this.timelineError = this.$t('Could not load this ability. Please try again in a minute.');
      } finally {
        this.timelineLoading = false;
      }
    },
    perGame(row) {
      return this.num(this.perGameValue(row));
    },
    perGameValue(row) {
      return row && row.games ? this.round(row.uses / row.games, 2) : null;
    },
    talents(who) {
      return [0, 1, 2, 3, 4, 5, 6].map(tier => {
        const row = this.talentRow(who, tier);
        return row.avg_seconds !== undefined && row.avg_seconds !== null ? Math.round(row.avg_seconds) : null;
      });
    },
  },
};
</script>
