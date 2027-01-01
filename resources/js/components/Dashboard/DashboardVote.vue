<template>
  <!-- A published board's upvotes, and the button to add or take back yours. Logged out it goes to the login -->
  <custom-button
    :size="size"
    :color="mine ? 'teal' : 'blue'"
    :disabled="own"
    :ignoreclick="loggedIn"
    :href="loggedIn ? undefined : '/Authenticate/Battlenet'"
    :title="error || title"
    :aria-label="`${title}: ${count}`"
    :aria-pressed="mine"
    @click="toggle"
  ><i class="fa-solid fa-thumbs-up mr-2" aria-hidden="true"></i>{{ count.toLocaleString() }}</custom-button>
</template>

<script>
export default {
  name: 'DashboardVote',
  props: {
    id: { type: Number, required: true },
    votes: { type: Number, default: 0 },
    voted: Boolean,
    // The viewer's own board, which they can't upvote
    own: Boolean,
    size: String,
  },
  data() {
    return {
      count: this.votes,
      mine: this.voted,
      loggedIn: !!window.loggedIn,
      saving: false,
      error: null,
    };
  },
  computed: {
    title() {
      if (this.own) {
        return this.$t('Upvotes of your board');
      }
      if (!this.loggedIn) {
        return this.$t('Log in with Battle.net to upvote');
      }
      return this.mine ? this.$t('Take back your upvote') : this.$t('Upvote');
    },
  },
  methods: {
    async toggle() {
      if (!this.loggedIn || this.own || this.saving) {
        return;
      }
      this.saving = true;
      this.error = null;
      try {
        const { data } = await this.$axios.post(`/api/v2/dashboard/published/${this.id}/vote`, { up: !this.mine });
        this.count = data.votes;
        this.mine = data.voted;
      } catch (error) {
        this.error = error.response?.data?.message || this.$t('Your upvote could not be saved. Please try again.');
      } finally {
        this.saving = false;
      }
    },
  },
};
</script>
