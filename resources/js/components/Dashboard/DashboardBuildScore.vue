<template>
  <!-- Make Your Own Builds: what makes a build good, and which talent levels tell two builds apart -->
  <div class="nodrag nopan bg-surface-1 rounded-control p-4 flex flex-col gap-4 [contain:inline-size]">
    <div class="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] gap-4">
      <level-slider v-for="(title, key) in weights" :key="key" :label="title" unit="%" :max="100" :model-value="score.weights[key]" @update:model-value="change({ weights: { ...score.weights, [key]: $event } })"></level-slider>
      <level-slider label="Trust in builds with few games" unit="%" :max="100" :model-value="score.trust" @update:model-value="change({ trust: $event })"></level-slider>
    </div>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3 text-sm font-medium text-subtext">
      <div class="flex flex-wrap items-center gap-2">{{ $t('One build for each set of talents at') }}
        <button v-for="level in levels" :key="level" type="button" :aria-pressed="score.levels.includes(level)" :class="['min-w-[2.5rem] h-[2.5rem] px-2.5 rounded-lg text-white', score.levels.includes(level) ? 'bg-teal' : 'bg-surface-3 hover:bg-surface-4']" @click="toggle(level)">{{ talentLevel(hero, level) }}</button>
      </div>
      <label class="flex items-center gap-2">{{ $t('Minimum games') }}
        <input :value="score.min_games" type="number" :min="lowest" :class="[inputClass, 'w-28']" @change="setMinGames($event.target)">
      </label>
    </div>
    <p class="text-sm text-subtext">{{ $t('Each build gets 0 to 100 for win rate, popularity and Master picks, against this hero\'s 200 most played builds. The sliders say how much each one counts. The less you trust few games, the closer those builds\' win rates are pulled to the average.') }}</p>
    <p v-if="noMaster" class="text-sm text-subtext">{{ $t('Master players don\'t have enough games on any of these builds, so their picks don\'t count here.') }}</p>
    <div v-if="canSave" class="flex flex-wrap items-center gap-3 text-sm font-medium text-subtext">
      <div v-if="savedNames.length" class="w-64"><single-select-filter :key="savedNames.map(item => item.code).join()" text="Saved recipes" :hidelabel="true" :compact="true" placeholder="Use one you saved" :values="savedNames" @input-changed="useSaved($event.value)"></single-select-filter></div>
      <input v-model="name" type="text" maxlength="60" :aria-label="$t('Name')" :placeholder="$t('Name it to save it')" :class="[inputClass, 'w-64']">
      <custom-button :text="sameName ? 'Replace saved recipe' : 'Save recipe'" :ignoreclick="true" :disabled="!name.trim()" :loading="saving" loading-label="Saving" @click="save"></custom-button>
      <p v-if="note" :class="note.error ? 'text-red' : ''">{{ note.text }}</p>
    </div>
  </div>
</template>

<script>
import { TALENT_TIERS, talentLevel } from '../../utils/talentLevels';

export default {
  name: 'DashboardBuildScore',
  inject: ['dashboardCanvas'],
  props: {
    // The card's, with its name and score
    recipe: { type: Object, required: true },
    // utils/buildScore.js
    score: { type: Object, required: true },
    // Its name; Chromie's levels are two lower
    hero: { type: String, default: null },
    lowest: { type: Number, required: true },
    noMaster: { type: Boolean, default: false },
  },
  // change: a new score, and the recipe's name when it's saved or a saved one is used
  emits: ['change'],
  data() {
    return {
      levels: TALENT_TIERS,
      weights: { win_rate: 'Win rate', games: 'Popularity', master: 'Picked by Master players' },
      inputClass: 'h-[2.5rem] rounded !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none',
      canSave: !!window.loggedIn,
      name: '',
      saving: false,
      // How the last save went: { text, error }
      note: null,
    };
  },
  computed: {
    // Those made on a card like this one
    saved() {
      return (this.dashboardCanvas.savedRecipes || []).filter(item => item.recipe.score);
    },
    savedNames() {
      return this.saved.map(item => ({ code: item.id, name: item.name, label: item.name }));
    },
    // Saving replaces it
    sameName() {
      const name = this.name.trim().toLowerCase();
      return this.saved.find(item => item.name.toLowerCase() === name) || null;
    },
  },
  async created() {
    const error = this.canSave && await this.dashboardCanvas.loadRecipes();
    if (error) {
      this.note = { text: error, error: true };
    }
  },
  methods: {
    talentLevel,
    change(patch) {
      this.$emit('change', { ...this.score, ...patch });
    },
    toggle(level) {
      this.change({ levels: this.levels.filter(item => (item === level) !== this.score.levels.includes(item)) });
    },
    setMinGames(input) {
      const games = Math.min(1000000, Math.max(this.lowest, Math.round(Number(input.value)) || this.lowest));
      input.value = games;
      this.change({ min_games: games });
    },
    useSaved(id) {
      const item = this.saved.find(other => other.id === id);
      if (item) {
        this.name = item.name;
        this.note = null;
        this.$emit('change', item.recipe.score, item.name);
      }
    },
    async save() {
      if (this.saving) {
        return;
      }
      this.saving = true;
      const name = this.name.trim();
      const error = await this.dashboardCanvas.saveRecipe({ id: this.sameName?.id, name, recipe: { ...this.recipe, name, score: this.score }, forPlayer: false });
      this.saving = false;
      this.note = { text: error || this.$t('Saved'), error: !!error };
      if (!error) {
        this.$emit('change', this.score, name);
      }
    },
  },
};
</script>
