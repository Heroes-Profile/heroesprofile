<template>
  <!-- Publishing a board for everyone: what its row in the list says. It waits for approval first -->
  <modal-box :title="published ? 'Publish again' : 'Publish this board'" width="max-w-[40rem]" container-class="bg-surface rounded-2xl p-10 max-md:p-4" :scroll-page="true" @close="$emit('close')">
    <div class="flex flex-col gap-6">
      <p class="text-subtext">{{ $t('":name" goes in the list of boards everyone can see, once it\'s approved. Your BattleTag name is shown on it, without the number. What you change afterwards stays private until you publish again.', { name }) }}</p>
      <label class="flex flex-col gap-1.5 text-sm font-medium text-subtext">
        <span>{{ $t('Description') }} <span class="font-normal">{{ form.description.length }} / {{ options.description_length }}</span></span>
        <textarea v-model="form.description" rows="4" :maxlength="options.description_length" :placeholder="$t('What the board shows and who it\'s for')" class="w-full rounded !bg-surface-3 px-3 py-2 text-white placeholder:text-subtext focus:outline-none"></textarea>
      </label>
      <div class="flex flex-col gap-3">
        <span class="text-sm font-medium text-subtext">{{ $t('Tags') }} <span class="font-normal">{{ form.tags.length }} / {{ options.max_tags }}</span></span>
        <div v-for="group in options.tags" :key="group.name" class="flex flex-col gap-1.5">
          <span class="text-xs text-subtext">{{ $t(group.name) }}</span>
          <div class="flex flex-wrap gap-1.5">
            <toggle-chip v-for="(tag, key) in group.tags" :key="key" :text="tag.name" :model-value="form.tags.includes(key)" @update:model-value="setTag(key, $event)"></toggle-chip>
          </div>
        </div>
      </div>
      <div class="flex flex-col gap-1.5">
        <span class="text-sm font-medium text-subtext">{{ $t('Hero whose art it has in the list') }}</span>
        <single-select-filter :text="'Hero'" :hidelabel="true" :compact="true" :values="heroOptions" :default-value="form.hero" @input-changed="form.hero = $event.value"></single-select-filter>
      </div>
      <div class="flex flex-col gap-1.5">
        <label class="flex items-center gap-2 cursor-pointer">
          <input v-model="form.keep_players" type="checkbox" class="form-checkbox">
          <span>{{ $t('Keep the players picked on this board') }}</span>
        </label>
        <p class="text-sm text-subtext">{{ form.keep_players ? $t('Everyone sees the players you picked. For a board about a pro or a team.') : $t('Everyone sees their own player where you picked one.') }}</p>
      </div>
      <dashboard-terms-box v-if="!termsAccepted" v-model="form.accept_terms"></dashboard-terms-box>
    </div>
    <template #footer>
      <p v-if="tried && missing.length" class="text-red text-center" role="alert">{{ $t('Still needed: :list', { list: missing.map(text => $t(text)).join(', ') }) }}</p>
      <p v-else-if="saveError" class="text-red text-center">{{ saveError }}</p>
      <div class="flex justify-center gap-4">
        <custom-button color="teal" text="Send for approval" :ignoreclick="true" :disabled="saving" @click="send"></custom-button>
        <custom-button text="Cancel" :ignoreclick="true" @click="$emit('close')"></custom-button>
      </div>
    </template>
  </modal-box>
</template>

<script>
export default {
  name: 'DashboardPublish',
  props: {
    name: String,
    // What was last sent, if anything was
    published: Object,
    // config/dashboard.php's publish
    options: { type: Object, required: true },
    heroes: { type: Array, default: () => [] },
    // Agreed to the Board Terms before
    termsAccepted: Boolean,
    saving: Boolean,
    saveError: String,
  },
  emits: ['publish', 'close'],
  data() {
    return {
      form: {
        description: this.published?.description || '',
        tags: [...(this.published?.tags || [])],
        hero: this.published?.hero || '',
        keep_players: this.published?.keep_players || false,
        accept_terms: false,
      },
      // Sent with something missing: says what, until it's there
      tried: false,
    };
  },
  computed: {
    heroOptions() {
      return this.heroes.map(({ name }) => ({ code: name, name }));
    },
    // By the names they have in the form
    missing() {
      return [
        this.form.description.trim() === '' && 'Description',
        !this.form.tags.length && 'Tags',
        !this.form.hero && 'Hero whose art it has in the list',
        !this.termsAccepted && !this.form.accept_terms && 'Board Terms',
      ].filter(Boolean);
    },
  },
  methods: {
    setTag(key, on) {
      if (!on) {
        this.form.tags = this.form.tags.filter(tag => tag !== key);
      } else if (this.form.tags.length < this.options.max_tags) {
        this.form.tags.push(key);
      }
    },
    send() {
      this.tried = true;
      if (!this.missing.length && !this.saving) {
        this.$emit('publish', this.form);
      }
    },
  },
};
</script>
