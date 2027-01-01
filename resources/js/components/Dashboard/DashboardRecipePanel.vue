<template>
  <!-- A recipe: its steps, listed and changed in the card, and what they give -->
  <panel-box :title="canvas.cardTitle({ card_type: card.card_type, filters: card.filters })" :subtitle="subtitle" :loading="loading">
    <template v-if="!canvas.readonly && !recipe.score" #right>
      <button v-if="!changing && !canvas.editing" type="button" class="link-more" @click="changing = true">{{ $t('Change steps') }}</button>
    </template>
    <!-- A shared board's viewer can keep a copy -->
    <template v-else-if="canSave && !recipe.score" #right>
      <span v-if="copy === 'saved'" class="text-subtext">{{ $t('Saved to your recipes') }}</span>
      <button v-else type="button" class="link-more" :disabled="copy === 'saving'" @click="saveCopy">{{ $t('Save recipe') }}</button>
    </template>
    <p v-if="copyError" class="text-red">{{ copyError }}</p>

    <dashboard-build-score v-if="recipe.score" :recipe="recipe" :score="score" :hero="oneHero" :lowest="floor.lowest" :no-master="noMaster" @change="setScore"></dashboard-build-score>
    <dashboard-recipe-editor
      v-else-if="changing"
      :recipe="recipe"
      :one-hero="!!oneHero"
      :player="card.filters.player"
      :for-player="ofPlayer"
      :friend="card.filters.friend"
      :floor="floor"
      :error="updateError"
      :updating="updating"
      :sample="data && data.rows[0]"
      :hero-of="rowHero"
      :games-from="gamesFrom"
      @filters="canvas.openFilters(card.key)"
      @update="update"
      @close="closeEditor"
    ></dashboard-recipe-editor>
    <p v-if="!changing" class="text-sm text-subtext"><span class="font-semibold text-white">{{ $t('Games from') }}</span> {{ gamesFrom }}</p>
    <ol v-if="!changing && !recipe.score" class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-subtext">
      <li v-for="(line, index) in lines" :key="index"><span class="font-semibold text-white">{{ index + 1 }}.</span> {{ line }}</li>
    </ol>

    <p v-if="error" class="text-subtext">{{ error }}</p>
    <!-- With the steps open, the last answer stays while the changed ones run -->
    <dashboard-skeleton v-else-if="loading && !(changing && data)" :card="card" :card-type="cardType"></dashboard-skeleton>
    <p v-else-if="data && !data.rows.length" class="text-subtext">{{ narrowed ? $t('Nothing here fits what these steps keep.') : $t('Nothing here has at least :count games.', { count: data.min_games.toLocaleString('en-US') }) }}</p>
    <template v-else-if="data">
      <global-talent-builds-section
        v-if="display === 'builds'"
        class="dashboard-grows"
        :talentbuilddata="builds"
        :raw-win-rate="!winChance"
        :column-info="false"
        :stat-columns="buildColumns"
        :pickable="passing"
        :picked-build="builds[picked]"
        @pick="pick(builds.indexOf($event))"
      ></global-talent-builds-section>
      <!-- The first row only: what it is, then its numbers -->
      <div v-else-if="display === 'number'" class="flex flex-col gap-3">
        <div v-if="keyColumns.length" class="flex flex-wrap items-center gap-x-6 gap-y-2 font-semibold text-white">
          <dashboard-recipe-key v-for="group in keyColumns" :key="group" :group="group" :value="data.rows[0].keys[group]" :text="keyText(group, data.rows[0].keys[group])" :hero="rowHero(data.rows[0], group)"></dashboard-recipe-key>
        </div>
        <div class="flex flex-wrap gap-3">
          <stat-box v-for="column in columns" :key="column.key" :title="column.title" :value="formatted(data.rows[0].values[column.key], column.format)" :inline="true" :inner="true"></stat-box>
        </div>
      </div>
      <dashboard-recipe-chart
        v-else-if="['bars', 'lines', 'heatmap', 'scatter'].includes(display)"
        :key="chartKey"
        :options="recipes"
        :data="data"
        :display="display"
        :recipe="recipe"
        :name="card.filters.player?.battletag"
        :label-of="labelOf"
        :image-of="imageOf"
        :seasons="lineSeasons"
        :passing="passing"
        :picked="picked"
        @pick="pick"
      ></dashboard-recipe-chart>
      <dashboard-recipe-design
        v-else-if="display === 'design'"
        :options="recipes"
        :design="recipe.design || { as: 'grid' }"
        :rows="designed"
        :items="shownRows"
        :compare="compare"
        :hero-of="rowHero"
        :passing="passing"
        :picked="picked"
        @pick="pick"
      ></dashboard-recipe-design>
      <table v-else class="w-full rounded-table dashboard-grows">
        <thead>
          <tr>
            <th v-for="group in keyColumns" :key="group" class="py-2 px-4 text-left text-sm leading-4">{{ $t(group === 'build' && builtByLevel ? 'Build' : recipes.groups[group].title) }}</th>
            <th v-for="column in columns" :key="column.key" class="py-2 px-4 text-center text-sm leading-4">{{ column.title }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in shownRows" :key="index" :class="passing ? ['cursor-pointer hover:brightness-125', index === picked ? 'outline outline-2 -outline-offset-2 outline-teal' : ''] : null" @click="passing && pick(index)">
            <td v-for="group in keyColumns" :key="group" class="py-2.5 px-4">
              <dashboard-recipe-key :group="group" :value="row.keys[group]" :text="keyText(group, row.keys[group])" :hero="rowHero(row, group)"></dashboard-recipe-key>
            </td>
            <td v-for="column in columns" :key="column.key" class="py-2.5 px-4 text-center tabular-nums whitespace-nowrap">
              <stat-bar v-if="['win_rate', 'win_chance'].includes(column.stat) && row.values[column.key] !== null" class="min-w-[9rem]" :value="row.values[column.key]" :display-text="row.values[column.key].toFixed(2)" suffix="%" :color="$winRateColor(row.values[column.key])"></stat-bar>
              <span v-else :class="BETTER.includes(column.stat) && row.values[column.key] !== null ? ['font-semibold', row.values[column.key] >= 0 ? 'text-win' : 'text-loss'] : ''">{{ formatted(row.values[column.key], column.format, column.key) }}</span>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="['table', 'design'].includes(display) && data.rows.length > shownRows.length" class="text-sm text-subtext">{{ $t('Showing the first :count of :total rows.', { count: shownRows.length.toLocaleString('en-US'), total: data.rows.length.toLocaleString('en-US') }) }}</p>
    </template>
  </panel-box>
</template>

<script>
import { TALENT_TIERS } from '../../utils/talentLevels';
import { LEVEL_KEYS, passedBuild } from '../../utils/talentBuilds';
import { scoreBuilds } from '../../utils/buildScore';
import { cleanCompare, columnFormat, columnTitle, comparedRanks, compareName, formatRecipeValue, HERO_GROUPS, isByLevel, MATH_SIGNS, onlyText, recipeGroups, recipeKeyText, recipeOutputs, recipeParams, recipeShownAs, runRecipe, statOf, UP_IS_GOOD, designRows, visibleColumns, withMath } from '../../utils/recipes';

// Shown by the builds list in its own columns
const BUILD_COLUMNS = ['win_rate', 'confidence', 'win_chance', 'win_chance_confidence', 'win_chance_games'];

export default {
  name: 'DashboardRecipePanel',
  inject: ['dashboardPageDefaults', 'dashboardFetch', 'dashboardCanvas', 'dashboardFilters'],
  props: {
    card: { type: Object, required: true },
    // Its filters in words, besides those in the subtitle
    options: { type: String, default: '' },
    cardType: { type: Object, required: true },
  },
  data() {
    return {
      BETTER: UP_IS_GOOD,
      // The server's
      answer: null,
      // A viewer's own sliders, on a board they can't change
      ownScore: null,
      loading: false,
      error: null,
      changing: false,
      updating: false,
      updateError: null,
      canSave: window.loggedIn,
      // Keeping a copy of a shared board's: null, saving or saved
      copy: null,
      copyError: null,
      // The row sent on: the first until another is clicked
      picked: 0,
      // The steps the answer is from
      answeredSteps: [],
      // Answers so far
      answers: 0,
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    // The answer, or the best of its builds by the card's own score
    data() {
      return this.answer && this.score ? { ...this.answer, min_games: this.score.min_games, rows: scoreBuilds(this.answer.rows, this.score) } : this.answer;
    },
    // Make Your Own Builds' sliders, null on every other recipe
    score() {
      return this.recipe.score ? this.ownScore || this.recipe.score : null;
    },
    scoreText() {
      return JSON.stringify(this.score);
    },
    noMaster() {
      return !!this.answer?.rows.length && this.answer.rows.every(row => !row.values.other_share);
    },
    // With the calculated columns of the answer on show, which stays while a changed recipe loads
    recipes() {
      return withMath(this.canvas.cardTypes.recipes, [...this.answeredSteps, ...this.recipe.steps]);
    },
    // The one its games are of; every row of a linked card can be several
    oneHero() {
      const { hero } = this.card.filters;
      return Array.isArray(hero) ? null : hero || null;
    },
    // One player's games, not everyone's
    ofPlayer() {
      return (this.cardType.filters || []).includes('player');
    },
    // Minimum games: { default, lowest }
    floor() {
      return this.recipes.min_games[this.ofPlayer ? 'player' : 'global'];
    },
    compare() {
      return cleanCompare(this.recipes, this.recipe.compare, recipeGroups(this.recipe));
    },
    // The answer's, with their titles
    columns() {
      return visibleColumns(this.answeredSteps, this.data.columns).map(key => ({ key, stat: statOf(key), title: columnTitle(this.$t, this.recipes, key, this.recipe.compare), format: columnFormat(this.recipes, key) }));
    },
    // name, steps, min_games, show, value, across, compare
    recipe() {
      return this.card.filters.recipe || { steps: [], show: 'table' };
    },
    // As text, so a new name or display alone doesn't run it again
    paramsText() {
      return JSON.stringify(this.paramsFor(this.recipe));
    },
    subtitle() {
      return [this.$t('Recipe'), ...this.about].join(' · ');
    },
    about() {
      const { player, friend, hero, game_map: map, role } = this.card.filters;
      // Every row of a linked card can be many: the first few by name, else how many
      const named = (value, name, count) => {
        const list = [value || []].flat();
        return list.length > 3 ? this.$t(count, { count: list.length }) : list.map(name).join(', ');
      };
      return [player && player.battletag, friend && this.$t('with :player', { player: friend.battletag }), named(hero, this.$heroName, ':count heroes'), named(map, this.$mapName, ':count maps'), named(role, item => this.$t(item), ':count roles')].filter(Boolean);
    },
    // The games it works everything out from
    gamesFrom() {
      return [...this.about, this.options].filter(Boolean).join(' · ');
    },
    // The seasons a line over them names, with games or not: the picked ones, else from their first to the latest. None
    // when dates or a Keep step leave some out
    lineSeasons() {
      const { season, start_date: from, end_date: to } = this.card.filters;
      if (!this.data?.groups?.includes('season') || from || to || this.recipe.steps.some(step => step.do === 'keep')) {
        return [];
      }
      const picked = [season ?? []].flat().map(Number);
      const first = Math.min(...this.data.rows.map(row => Number(row.keys.season)));
      return picked.length ? picked : (this.dashboardFilters.seasons || []).map(item => Number(item.code)).filter(id => id >= first);
    },
    // Each step in words
    lines() {
      const name = key => columnTitle(this.$t, this.recipes, key, this.compare);
      const names = keys => (keys || []).map(name).join(', ');
      const lines = this.recipe.steps.map(step => {
        if (step.do === 'group') return this.$t('Group by :names', { names: names(step.by) });
        if (step.do === 'work_out') return this.$t('Work out :names', { names: names(step.columns) });
        if (step.do === 'math') return `${step.name} = ${step.parts.map(part => part.col ? name(part.col) : (part.op ? MATH_SIGNS[part.op] : part.num)).join(' ')}`;
        if (step.do === 'only') return this.$t('Only in :games (:which): :names', { games: step.name, which: onlyText(this, this.recipes, step), names: step.columns.map(name).join(', ') });
        if (step.do === 'each_level') return this.$t(step.direction === 'asc' ? 'Best at each level by :name, low first' : 'Best at each level by :name, high first', { name: name(step.by) });
        if (step.do === 'sort') return this.$t(step.direction === 'asc' ? 'Sort by :name, low first' : 'Sort by :name, high first', { name: name(step.by) });
        if (step.how === 'top') return this.$t('Keep the top :count', { count: step.count });
        if (step.how === 'most_played') return this.$t('Keep every row of the :count most played (:name)', { count: step.count, name: name(step.of) });
        if (step.how === 'one_per') return this.$t('Keep the first for each :names', { names: names(step.by) });
        return this.$t(step.how === 'at_least' ? 'Keep :name of at least :value' : 'Keep :name of at most :value', { name: name(step.column), value: step.value });
      });
      return [...(recipeGroups(this.recipe).includes('game') ? [] : [this.$t('At least :count games', { count: this.recipe.min_games ?? this.floor.default })]), ...(this.compare ? [this.compareLine] : []), ...lines];
    },
    // Compare with Everyone (2.57, Storm League)
    compareLine() {
      const { who, filters } = this.compare;
      const lists = this.dashboardFilters;
      const names = (options, value) => [value || []].flat().map(code => {
        const option = (options || []).find(item => String(item.code) === String(code));
        return option ? option.label || this.$t(option.name) : code;
      }).join(', ');
      const picks = [
        filters.hero && this.$heroName(filters.hero),
        // Everyone's beside a player's are the latest patch's unless picked
        (filters.timeframe || (filters.previous_patch && this.data?.compared_timeframe) || (who === 'everyone' && this.ofPlayer ? this.dashboardPageDefaults.timeframe : [])).join(', '),
        names(lists.seasons, filters.season),
        filters.start_date || filters.end_date ? [filters.start_date, filters.end_date].map(date => date || '…').join(' – ') : '',
        names(lists.game_types_full, filters.game_type),
        // Already its name
        comparedRanks(this.compare).length ? '' : names(lists.rank_tiers, filters.league_tier),
        names(lists.regions, filters.region),
      ].filter(Boolean).join(', ');
      return this.$t('Compare with :name', { name: compareName(this.$t, this.compare) + (picks ? ` (${picks})` : '') });
    },
    // What the answer's rows are: the last answer's grouping, not a recipe still loading
    display() {
      return recipeShownAs(this.recipes, this.data.groups, this.data.columns, this.recipe.show);
    },
    // Its builds can stop before level 20
    builtByLevel() {
      return isByLevel(this.recipes, recipeGroups({ steps: this.answeredSteps }));
    },
    // Talents or builds of several heroes are listed
    needsHero() {
      const { groups } = this.data;
      return !this.oneHero && !groups.includes('hero') && groups.some(group => this.recipes.groups[group].hero);
    },
    // A table of thousands would hold up the page
    shownRows() {
      return this.data.rows.slice(0, 1000);
    },
    // The rows of pieces each of its rows is drawn with
    designed() {
      return designRows(this.recipes, this.recipe.design, this.data.groups, this.data.columns, this.columns.map(({ key }) => key), !!this.oneHero);
    },
    // Its steps leave out rows by a number, besides the minimum games
    narrowed() {
      return this.answeredSteps.some(step => step.do === 'keep' && ['at_least', 'at_most'].includes(step.how));
    },
    keyColumns() {
      return [...(this.needsHero ? ['hero'] : []), ...this.data.groups];
    },
    // A chart is drawn afresh for another answer or look
    chartKey() {
      const { show, value, values, highlight, across } = this.recipe;
      return JSON.stringify([this.answers, show, value, values, highlight, across]);
    },
    winChance() {
      return this.data.columns.includes('win_chance');
    },
    // As the builds list takes them: with win chance the numbers Talent Builds shows, else those of the full builds
    builds() {
      return this.data.rows.map(({ keys, values }) => ({
        ...keys.build,
        ...values,
        hero: this.heroRow(keys.hero) || { name: keys.hero },
        games_played: this.winChance ? values.win_chance_games : values.games,
        win_rate: this.winChance ? values.win_chance : values.win_rate,
        ...(this.winChance ? { confidence_interval: values.win_chance_confidence, full_build_games: values.games, full_build_win_rate: values.win_rate, full_build_confidence: values.confidence } : { confidence_interval: values.confidence }),
      }));
    },
    // Whatever else it works out: beside win chance, the compared games' own first, then what's of the full builds alone
    buildColumns() {
      if (this.score) {
        return [
          { key: 'score', label: this.$t('Score'), format: value => (value === null ? '-' : value.toFixed(0)) },
          ...this.columns.filter(column => ['share', 'other_share'].includes(column.key)).map(({ key, title, format }) => ({ key, label: title, format: value => this.formatted(value, format, key) })),
        ];
      }
      const ofFull = this.winChance ? ['games', 'win_rate', 'confidence'] : [];
      const theirs = column => /^(other|diff)_win_chance/.test(column.key);
      return [
        ...this.columns.filter(theirs),
        ...this.columns.filter(column => ofFull.includes(column.key)).map(column => ({ ...column, key: `full_build_${column.key}`, of: column.key })),
        ...this.columns.filter(column => column.key !== 'games' && !BUILD_COLUMNS.includes(column.key) && !theirs(column)),
      ].map(({ key, title, format, of }) => ({ key, label: title, format: value => this.formatted(value, format, of || key) }));
    },
    passing() {
      return !this.canvas.editing && this.canvas.hasOutbound(this.card.key);
    },
    // Its rows and columns, for a Mix; null while there's no answer
    numbers() {
      if (!this.canvas.sendsNumbers(this.card.key) || !(this.data || this.error)) {
        return null;
      }
      if (!this.data) {
        return { groups: [], columns: [], rows: [], failed: true };
      }
      return {
        groups: this.keyColumns,
        about: [...(this.ofPlayer ? [] : [this.$t('Everyone')]), ...this.about].join(', '),
        columns: this.columns.map(column => ({ ...column, base: column.stat })),
        rows: this.data.rows.map(({ keys, values }) => ({ keys: Object.fromEntries(this.keyColumns.map(group => [group, keys[group]])), values })),
      };
    },
  },
  watch: {
    // Change steps, clicked on its toolbar in Customize
    'canvas.stepsKey': {
      handler(key) {
        if (key === this.card.key) {
          this.changing = true;
          this.canvas.stepsOpened();
        }
      },
      immediate: true,
    },
    // A slider moves through many builds; the linked cards get the one it stops on
    scoreText() {
      this.picked = 0;
      clearTimeout(this.pickLater);
      this.pickLater = setTimeout(() => this.data && this.pick(0), 400);
    },
    numbers: {
      handler(numbers) {
        if (numbers) {
          this.canvas.publish(this.card, 'numbers', numbers);
        }
      },
      immediate: true,
    },
    paramsText: {
      handler() {
        this.load();
      },
      immediate: true,
    },
  },
  beforeUnmount() {
    clearTimeout(this.pickLater);
  },
  methods: {
    setScore(score, name = null) {
      if (this.canvas.readonly) {
        this.ownScore = score;
      } else {
        this.canvas.setFilter(this.card.key, 'recipe', { ...this.recipe, ...(name ? { name } : {}), score });
      }
    },
    paramsFor(recipe) {
      return recipeParams(this.recipes, recipe, this.card.filters, this.ofPlayer, this.dashboardPageDefaults);
    },
    run(params) {
      return runRecipe(this.dashboardFetch, this.canvas, this.card.key, params);
    },
    errorText(error, retry) {
      if (error?.response?.status === 403 && error.response.data?.status === 'private') {
        return this.$t('A player in this recipe has a private profile.');
      }
      const refused = error?.response?.status === 422 && error.response.data?.message;
      return refused || this.$loadError(error, retry)?.message || this.$t('This card could not load.');
    },
    async load() {
      if (this.ofPlayer && !this.card.filters.player) {
        this.answer = null;
        this.error = this.$t('Pick a player.');
        return;
      }
      // One left to a linked card with none yet, or the player's own card: all their games would pass for the ones together
      const { player, friend, arrow } = this.card.filters;
      if (friend ? ['blizz_id', 'region'].every(id => Number(friend[id]) === Number(player?.[id])) : (arrow || []).includes('friend')) {
        this.answer = null;
        this.error = this.$t('Pick a friend.');
        return;
      }
      const params = this.paramsText;
      this.loading = true;
      this.error = null;
      try {
        const data = await this.run(JSON.parse(params));
        // Only the newest load writes its answer
        if (params === this.paramsText) {
          this.answeredSteps = this.recipe.steps;
          this.answer = data;
          this.answers += 1;
          this.pick(0);
        }
      } catch (error) {
        if (params === this.paramsText) {
          this.answer = null;
          this.error = this.errorText(error, () => this.load());
        }
      } finally {
        if (params === this.paramsText) {
          this.loading = false;
        }
      }
    },
    // Runs it first: one that doesn't work is never saved
    async update(recipe, thenClose = false) {
      this.updating = true;
      this.updateError = null;
      try {
        await this.run(this.paramsFor(recipe));
        this.canvas.setFilter(this.card.key, 'recipe', recipe);
        if (thenClose) {
          this.closeEditor();
        }
      } catch (error) {
        this.updateError = this.errorText(error, () => {});
      } finally {
        this.updating = false;
      }
    },
    async saveCopy() {
      this.copy = 'saving';
      this.copyError = await this.canvas.saveRecipe({ name: this.canvas.cardTitle(this.card), recipe: this.recipe, forPlayer: this.ofPlayer });
      this.copy = this.copyError ? null : 'saved';
    },
    closeEditor() {
      this.changing = false;
      this.updateError = null;
    },
    heroRow(name) {
      return this.dashboardPageDefaults.heroes.find(hero => hero.name === name) || null;
    },
    // A row's hero, or the ally or enemy it's for
    rowHero(row, group) {
      return this.heroRow(['ally', 'enemy'].includes(group) ? row.keys[group] : row.keys.hero || this.oneHero);
    },
    keyText(group, value) {
      return recipeKeyText(this, group, value);
    },
    // A row's hero, talent, map... in words, for a chart
    labelOf(row, group) {
      const text = String(this.keyText(group, row.keys[group]));
      return group.startsWith('talent_') && this.needsHero ? `${text} (${this.$heroName(row.keys.hero)})` : text;
    },
    imageOf(row) {
      const group = HERO_GROUPS.find(key => this.data.groups.includes(key));
      const hero = group && this.heroRow(row.keys[group]);
      return hero ? `/images/heroes/circular/${hero.short_name}.png` : null;
    },
    formatted(value, format, key = null) {
      return formatRecipeValue(value, format, key);
    },
    // A row's hero, map, role or build, to the cards this one's arrows feed
    pick(index) {
      this.picked = index;
      const { rows } = this.data;
      const { hero: heroPicked, ...filters } = this.card.filters;
      const value = row => ({
        build: () => passedBuild(row.keys.hero, Object.fromEntries(TALENT_TIERS.map((level, tier) => [level, row.keys.build?.[LEVEL_KEYS[tier]]?.talent_id ?? null])), filters),
        hero: () => row.keys[this.needsHero ? 'hero' : HERO_GROUPS.find(group => this.data.groups.includes(group)) || 'hero'],
        map: () => row.keys.map,
        role: () => row.keys.role,
      });
      const kinds = recipeOutputs({ steps: [{ do: 'group', by: this.data.groups }] }, this.recipes);
      this.canvas.publish(this.card, 'builds', kinds.includes('build') ? rows.slice(0, this.canvas.maxBuildDots).map(row => value(row).build()) : null);
      ['build', 'hero', 'map', 'role'].forEach(kind => this.canvas.publish(this.card, kind, rows[index] && kinds.includes(kind) ? value(rows[index])[kind]() ?? null : null));
      ['hero', 'map', 'role'].forEach(kind => this.canvas.publish(this.card, `all_${kind}`, kinds.includes(kind) ? [...new Set(rows.map(row => value(row)[kind]()).filter(Boolean))] : null));
    },
  },
};
</script>
