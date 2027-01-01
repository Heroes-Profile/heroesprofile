<template>
  <!-- A viewer's report of a shared or published board -->
  <modal-box title="Report this board" width="max-w-[34rem]" @close="$emit('close')">
    <p v-if="done" class="text-center">{{ $t('Thanks. We\'ll look at this board.') }}</p>
    <p v-else-if="!loggedIn" class="text-center">{{ $t('Log in with Battle.net to report a board.') }}</p>
    <div v-else class="flex flex-col gap-3">
      <p class="text-subtext">{{ $t('For racism, lewd content, harassment, or anything else the Board Terms don\'t allow.') }} <a class="link-text" href="/Dashboard/Terms" target="_blank" rel="noopener">{{ $t('Read the Board Terms') }}</a></p>
      <textarea v-model="reason" rows="3" maxlength="500" :placeholder="$t('What\'s wrong with it, and where')" :aria-label="$t('What\'s wrong with it, and where')" class="w-full rounded !bg-surface-3 px-3 py-2 text-white placeholder:text-subtext focus:outline-none"></textarea>
      <p v-if="error" class="text-red">{{ error }}</p>
    </div>
    <template #footer>
      <div class="flex justify-center gap-4">
        <custom-button v-if="!done && loggedIn" color="red" text="Report" :ignoreclick="true" :disabled="sending || !reason.trim()" @click="send"></custom-button>
        <custom-button v-else-if="!done" color="teal" text="Log in" href="/Authenticate/Battlenet"></custom-button>
        <custom-button :text="done ? 'Close' : 'Cancel'" :ignoreclick="true" @click="$emit('close')"></custom-button>
      </div>
    </template>
  </modal-box>
</template>

<script>
export default {
  name: 'DashboardReport',
  props: {
    // Which board: shared/{token} or published/{id}
    path: { type: String, required: true },
    loggedIn: Boolean,
  },
  emits: ['close'],
  data() {
    return {
      reason: '',
      sending: false,
      done: false,
      error: null,
    };
  },
  methods: {
    async send() {
      if (this.sending || !this.reason.trim()) {
        return;
      }
      this.sending = true;
      this.error = null;
      try {
        await this.$axios.post(`/api/v2/dashboard/${this.path}/report`, { reason: this.reason.trim() });
        this.done = true;
      } catch (error) {
        this.error = error.response?.data?.message || this.$t('Your report could not be sent. Please try again.');
      } finally {
        this.sending = false;
      }
    },
  },
};
</script>
