<template>
  <!-- One piece of the Talent Builder page, for the build an arrow passes in; the Talent Picker is where one is made.
       Pieces showing the same build share one request -->
  <panel-box :title="cardType.title" :subtitle="subtitle" :loading="loading">
    <template v-if="piece === 'selected'" #title>
      <round-image class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
        <p class="font-normal">{{ $t('How often this exact build wins, and in how many games. Builds to level 20 read high, because teams that reach level 20 win more.') }}</p>
      </round-image>
    </template>
    <p v-if="error" class="text-subtext">{{ error }}</p>
    <p v-else-if="needsPick" class="text-subtext py-6 text-center">{{ $t('Waiting for :what from a linked card.', { what: $t('a build') }) }}</p>
    <div v-else-if="piece === 'replays' ? replays : data" :class="['min-w-0 transition-opacity', { 'opacity-60': loading }]">
      <div v-if="piece === 'pick'" :class="horizontal ? 'overflow-x-auto' : ''">
        <div :class="horizontal ? 'grid grid-cols-[repeat(7,minmax(7rem,1fr))] gap-2 items-start' : 'flex flex-col gap-2.5'">
          <talent-builder-column
            v-for="level in levels"
            :key="level"
            :data="data[String(level)]"
            :level="level"
            :hero="hero"
            :clicked-data="picks"
            :horizontal="horizontal"
            :reserve-stats="true"
            @talent-clicked="talent => pick(level, talent.talent_id)"
            @clear="pick(level, null)"
          ></talent-builder-column>
        </div>
      </div>
      <talent-builder-summary v-else-if="piece === 'selected'" :build="build" :picks="picks" :hero="hero"></talent-builder-summary>
      <talent-builder-replays v-else-if="piece === 'replays'" :replays="replays"></talent-builder-replays>
      <template v-else-if="piece === 'suggestions'">
        <talent-builder-suggestions v-if="suggestions.length" :items="suggestions"></talent-builder-suggestions>
        <p v-else class="text-subtext">{{ pickedCount === 7 ? $t('Every level has a talent picked.') : $t('No games match these talents.') }}</p>
      </template>
      <template v-else-if="piece === 'combinations'">
        <global-talent-builds-section v-if="combinations.length" class="dashboard-grows" :talentbuilddata="combinations" :raw-win-rate="true"></global-talent-builds-section>
        <p v-else class="text-subtext">{{ $t('No full builds match these talents.') }}</p>
      </template>
      <template v-else-if="piece === 'paths'">
        <div class="nodrag nopan flex flex-wrap items-center gap-x-6 gap-y-3 mb-4 text-sm font-medium text-subtext">
          <tab-button class="shrink-0" :tabs="rankTabs" :overridedefaultside="pathOptions.show" small dark @tab-click="setPathOptions({ show: $event })"></tab-button>
          <label class="flex items-center gap-2">{{ $t('Minimum games') }}
            <input :value="pathOptions.min_games" type="number" min="1" class="h-[2.5rem] w-28 rounded !bg-surface-3 px-3 text-white focus:outline-none" @change="setMinGames($event.target)">
          </label>
          <!-- Always there, so picking a talent doesn't move the diagram -->
          <span class="ml-auto flex items-center gap-4">
            <span v-if="pathsTotal" class="tabular-nums">{{ $t(':played games', { played: pathsTotal.games.toLocaleString('en-US') }) }} · {{ $t('Win rate') }} {{ pathsTotal.win_rate.toFixed(2) }}%</span>
            <button type="button" :class="['link-text text-lteal', { invisible: !pickedCount }]" :tabindex="pickedCount ? null : -1" :aria-hidden="pickedCount ? null : 'true'" @click="clear">{{ $t('Clear') }}</button>
          </span>
        </div>
        <talent-build-paths v-if="paths && paths.length" :data="data" :paths="paths" :master-paths="masterPaths" :hero="hero" :pickable="true" :picks="picks" :min-games="pathOptions.min_games" @pick="pick"></talent-build-paths>
        <p v-else class="text-subtext">{{ $t('No games match these talents.') }}</p>
      </template>
    </div>
    <dashboard-skeleton v-else-if="loading" :card="card" :card-type="cardType"></dashboard-skeleton>
  </panel-box>
</template>

<script>
import { TALENT_TIERS } from '../../utils/talentLevels';
import { pathsThrough, pathsTotal } from '../../utils/talentPaths';
import { fullBuilds, mostPlayedTalents, passedBuild } from '../../utils/talentBuilds';

const MASTER = 6;

const allLevels = talents => Object.fromEntries(TALENT_TIERS.map(level => [level, talents?.[level] ?? null]));

export default {
  name: 'DashboardTalentBuilderPanel',
  inject: ['dashboardFetch', 'dashboardPageDefaults', 'dashboardCanvas'],
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php piece: pick, selected, combinations, replays, paths or suggestions
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      levels: TALENT_TIERS,
      // { level: talent_id }, null where nothing is picked
      picks: allLevels(null),
      data: null,
      build: null,
      paths: null,
      // Talent Paths' difference: Master's beside everyone's
      masterPaths: null,
      // A viewer's own settings, on a board they can't change
      ownPathOptions: null,
      rankTabs: [{ key: 'everyone', text: 'Everyone' }, { key: 'master', text: 'Master' }, { key: 'difference', text: 'Difference' }],
      replays: null,
      loading: false,
      error: null,
    };
  },
  computed: {
    piece() {
      return this.cardType.piece;
    },
    subtitle() {
      const { hero } = this.card.filters;
      return [this.$t(this.cardType.origin || this.cardType.panel), hero && this.$heroName(hero), this.options].filter(Boolean).join(' · ');
    },
    horizontal() {
      return this.card.filters.layout === 'horizontal';
    },
    hero() {
      return (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === this.card.filters.hero) || null;
    },
    // Talent Paths' own: whose games, and the fewest a build needs to be drawn
    pathOptions() {
      return { show: 'everyone', min_games: 1, ...(this.ownPathOptions || this.card.filters.paths) };
    },
    // Those through the picked talents, hidden ones too. Everyone's in the difference
    pathsTotal() {
      return pathsTotal(pathsThrough(this.paths || [], this.picks));
    },
    pickedCount() {
      return Object.values(this.picks).filter(id => id != null).length;
    },
    // These two say nothing about a hero without a talent picked
    needsPick() {
      return ['selected', 'replays'].includes(this.piece) && !this.pickedCount;
    },
    suggestions() {
      return mostPlayedTalents(this.data, this.picks);
    },
    combinations() {
      return fullBuilds(this.data, this.paths, this.hero);
    },
    // The build to start from: the one passed in, or the Talent Picker's own saved for this hero. As text, so the same
    // one again doesn't undo what was clicked since
    startText() {
      const { hero, build, picks } = this.card.filters;
      return JSON.stringify([hero, allLevels(build || (picks?.hero === hero ? picks.talents : null))]);
    },
    // What's asked for, besides the talents
    scope() {
      const { hero, game_type: gameType, timeframe, timeframe_type: timeframeType } = this.card.filters;
      const defaults = this.dashboardPageDefaults;
      return {
        hero,
        game_type: gameType?.length ? [gameType].flat() : ['sl'],
        timeframe: timeframe?.length ? timeframe : defaults.timeframe,
        timeframe_type: timeframe?.length ? timeframeType : defaults.timeframe_type,
      };
    },
    params() {
      return {
        ...this.scope,
        // Talent Paths has every path and filters them itself, so a click doesn't ask again
        selectedtalents: this.piece === 'paths' ? allLevels(null) : this.picks,
        mirror: 0,
        // The page's own request; with nothing picked the talents still show their win rates here
        ...(this.piece === 'replays' ? {} : { build_paths: true, ...(this.pickedCount && this.piece !== 'paths' ? {} : { win_rates: true }) }),
      };
    },
    // Usually one; Talent Paths asks for Master's too
    requests() {
      const master = { ...this.params, league_tier: [MASTER] };
      return this.piece === 'paths' ? { everyone: [this.params], master: [master], difference: [this.params, master] }[this.pathOptions.show] : [this.params];
    },
    paramsText() {
      return JSON.stringify(this.requests);
    },
  },
  watch: {
    // Both before the request, so a new hero is never asked for with the last one's talents
    startText: {
      handler(text) {
        this.picks = JSON.parse(text)[1];
      },
      immediate: true,
      flush: 'sync',
    },
    // Its request stays the same whatever is picked
    picks() {
      if (this.piece === 'paths') {
        this.offerBuild();
      }
    },
    paramsText: {
      handler() {
        this.offerBuild();
        this.load();
      },
      immediate: true,
    },
  },
  methods: {
    // The Talent Picker's or Talent Paths' build goes to the cards its arrows feed, with none picked too: then it's just the hero
    offerBuild() {
      if (['pick', 'paths'].includes(this.piece)) {
        this.dashboardCanvas.publish(this.card, 'build', passedBuild(this.card.filters.hero, { ...this.picks }, this.scope));
      }
    },
    setPathOptions(patch) {
      const options = { ...this.pathOptions, ...patch };
      if (this.dashboardCanvas.readonly) {
        this.ownPathOptions = options;
      } else {
        this.dashboardCanvas.setFilter(this.card.key, 'paths', options);
      }
    },
    setMinGames(input) {
      const games = Math.min(1000000, Math.max(1, Math.round(Number(input.value)) || 1));
      input.value = games;
      this.setPathOptions({ min_games: games });
    },
    pick(level, talentId) {
      this.setPicks({ ...this.picks, [level]: talentId });
    },
    clear() {
      this.setPicks(allLevels(null));
    },
    setPicks(picks) {
      this.picks = picks;
      // Saved with the card, unless the build is a linked card's
      if (!this.card.filters.build) {
        const talents = Object.fromEntries(Object.entries(this.picks).filter(([, id]) => id != null));
        this.dashboardCanvas.setFilter(this.card.key, 'picks', this.pickedCount ? { hero: this.card.filters.hero, talents } : null);
      }
    },
    async load() {
      if (this.needsPick || !this.card.filters.hero) {
        // Whatever is still on its way is for other talents
        this.asked = null;
        this.loading = false;
        this.error = null;
        return;
      }
      const asked = this.paramsText;
      this.asked = asked;
      this.loading = true;
      this.error = null;
      try {
        const [answer, master] = await Promise.all(this.requests.map(params => this.dashboardFetch(`/api/v1/global/talents/builder${this.piece === 'replays' ? '/replays' : ''}`, params)));
        // Other talents were picked meanwhile
        if (this.asked !== asked) {
          return;
        }
        if ([answer, master].some(one => one?.status === 'failure to validate inputs')) {
          throw new Error('Failure to validate inputs');
        }
        if (this.piece === 'replays') {
          this.replays = Array.isArray(answer) ? answer : [];
        } else {
          this.data = answer.talentData;
          this.build = answer.buildData || null;
          this.paths = answer.paths || [];
          this.masterPaths = master ? master.paths || [] : null;
        }
      } catch (error) {
        if (this.asked === asked) {
          this.error = this.$loadError(error, () => this.load())?.message || this.$t('This card could not load.');
        }
      } finally {
        if (this.asked === asked) {
          this.loading = false;
        }
      }
    },
  },
};
</script>
