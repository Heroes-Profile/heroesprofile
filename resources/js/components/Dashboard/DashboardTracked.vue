<template>
  <!-- The players the viewer keeps track of. Kept with their account and not the board, so whoever opens the board sees their own -->
  <panel-box :title="$t('Tracked Players')" :subtitle="$t('Only you can see this list')">
    <div class="nodrag nopan nowheel flex flex-col gap-3">
      <p v-if="!loggedIn" class="text-subtext">{{ $t('Log in to keep track of players.') }}</p>
      <template v-else>
        <p v-if="tracked.error" class="text-lred">{{ tracked.error }}</p>
        <p v-if="players && !players.length" class="text-subtext">{{ $t('Drag a player here from Match Players or Friends to keep track of them.') }}</p>
        <template v-else-if="players || !tracked.error">
          <search-input v-model="search" placeholder="Search player"></search-input>
          <p v-if="players && !shown.length" class="text-subtext">{{ $t('No players found.') }}</p>
          <div v-else class="max-h-[44rem] overflow-y-auto">
            <table class="w-full rounded-table">
              <thead class="sticky top-0 z-10">
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Player') }}</th>
                  <th class="py-2 px-3 text-center text-sm">{{ $t('Games Seen In') }}</th>
                  <th class="py-2 px-3 text-center text-sm">{{ $t('Score') }}</th>
                  <th class="py-2 px-3"></th>
                </tr>
              </thead>
              <tbody v-if="players">
                <template v-for="player in shown" :key="player.id">
                <tr class="cursor-grab select-none" @pointerdown="press(player, $event)">
                  <td class="py-2 px-3 font-semibold text-white break-words">
                    {{ player.battletag }}
                    <!-- The newest, until they're all open under it -->
                    <span v-if="player.comments.length && open !== player.id" class="block text-sm font-normal text-subtext line-clamp-2">{{ player.comments[0].text }}</span>
                  </td>
                  <td class="py-2 px-3 text-center">
                    <span class="font-semibold text-white">{{ (player.together + player.against).toLocaleString('en-US') }}</span>
                    <span class="block text-sm text-subtext">{{ $t(':with with, :against against', { with: player.together.toLocaleString('en-US'), against: player.against.toLocaleString('en-US') }) }}</span>
                  </td>
                  <td class="py-2 px-3">
                    <div class="flex items-center justify-center gap-2">
                      <button type="button" class="p-2 text-subtext hover:text-lteal disabled:opacity-40" :disabled="voting[player.id]" :title="$t('Upvote')" :aria-label="$t('Upvote')" @click="vote(player, true)"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i></button>
                      <span :class="['min-w-[2.5rem] text-center font-semibold', scoreColor(player.score)]">{{ signed(player.score) }}</span>
                      <button type="button" class="p-2 text-subtext hover:text-lred disabled:opacity-40" :disabled="voting[player.id]" :title="$t('Downvote')" :aria-label="$t('Downvote')" @click="vote(player, false)"><i class="fa-solid fa-thumbs-down" aria-hidden="true"></i></button>
                    </div>
                  </td>
                  <td class="py-2 px-3 text-right whitespace-nowrap">
                    <span v-if="removing === player.id" class="inline-flex gap-2">
                      <custom-button text="Remove" size="small" color="red" :ignoreclick="true" @click="remove(player)"></custom-button>
                      <custom-button text="Cancel" size="small" :ignoreclick="true" @click="removing = null"></custom-button>
                    </span>
                    <template v-else>
                      <button type="button" :class="['p-2 hover:text-white', open === player.id ? 'text-white' : 'text-subtext']" :title="$t('Comments')" :aria-label="$t('Comments')" :aria-expanded="open === player.id" @click="toggle(player)"><i class="fa-solid fa-comment" aria-hidden="true"></i><span v-if="player.comments.length" class="ml-1.5 text-sm">{{ player.comments.length }}</span></button>
                      <button type="button" class="p-2 text-subtext hover:text-white" :title="$t('Remove')" :aria-label="$t('Remove')" @click="removing = player.id"><basil-icon name="cross"></basil-icon></button>
                    </template>
                  </td>
                </tr>
                <tr v-if="open === player.id">
                  <td colspan="4" class="py-3 px-3">
                    <div class="flex flex-col gap-3">
                      <div class="flex items-end gap-3">
                        <textarea v-model="draft" rows="2" maxlength="500" :placeholder="$t('Add a comment')" :aria-label="$t('Add a comment')" class="flex-1 min-w-0 rounded !bg-surface-3 px-3 py-2 text-white placeholder:text-subtext focus:outline-none"></textarea>
                        <custom-button color="teal" text="Add" size="small" :ignoreclick="true" :disabled="saving || !draft.trim()" @click="comment(player)"></custom-button>
                      </div>
                      <div v-for="item in player.comments" :key="item.id" class="flex items-start gap-3">
                        <div class="flex-1 min-w-0">
                          <span class="block text-sm text-subtext">{{ formatDate(item.at) }}</span>
                          <p class="whitespace-pre-wrap break-words text-white">{{ item.text }}</p>
                        </div>
                        <button type="button" class="p-2 text-subtext hover:text-white disabled:opacity-40" :disabled="saving" :title="$t('Delete')" :aria-label="$t('Delete')" @click="uncomment(player, item)"><basil-icon name="cross"></basil-icon></button>
                      </div>
                    </div>
                  </td>
                </tr>
                </template>
              </tbody>
              <tbody v-else>
                <tr v-for="row in 6" :key="row">
                  <td v-for="column in 4" :key="column" class="py-2 px-3"><skeleton-box class="h-8 w-full"></skeleton-box></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </template>
    </div>
  </panel-box>
</template>

<script>
import { formatDate } from '../../utils/formatGameDate';
import { scoreColor, signed } from '../../utils/trackedScore';

export default {
  name: 'DashboardTracked',
  inject: ['dashboardCanvas'],
  data() {
    return {
      loggedIn: !!window.loggedIn,
      search: '',
      // By id, until the vote is saved
      voting: {},
      // The one asked about before it goes, as its votes go with it
      removing: null,
      // The one whose comments are open, and what's being written there
      open: null,
      draft: '',
      saving: false,
    };
  },
  computed: {
    tracked() {
      return this.dashboardCanvas.tracked;
    },
    players() {
      return this.tracked.players;
    },
    shown() {
      const text = this.search.trim().toLowerCase();
      return this.players.filter(player => player.battletag.toLowerCase().includes(text));
    },
  },
  mounted() {
    if (!this.loggedIn) {
      return;
    }
    this.nearObserver = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.nearObserver.disconnect();
        this.dashboardCanvas.loadTracked();
      }
    }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
    this.nearObserver.observe(this.$el);
  },
  beforeUnmount() {
    this.nearObserver?.disconnect();
  },
  methods: {
    formatDate: value => formatDate(value),
    scoreColor,
    signed,
    press(player, event) {
      if (!event.target.closest('button, a')) {
        this.dashboardCanvas.pressPlayer({ battletag: player.battletag, blizz_id: player.blizz_id, region: player.region }, event);
      }
    },
    async vote(player, up) {
      this.voting[player.id] = true;
      await this.dashboardCanvas.voteTracked(player, up);
      delete this.voting[player.id];
    },
    toggle(player) {
      this.open = this.open === player.id ? null : player.id;
      this.draft = '';
    },
    async comment(player) {
      this.saving = true;
      // Kept in the box if it wasn't saved
      if (await this.dashboardCanvas.commentTracked(player, this.draft.trim()) && this.open === player.id) {
        this.draft = '';
      }
      this.saving = false;
    },
    async uncomment(player, comment) {
      this.saving = true;
      await this.dashboardCanvas.uncommentTracked(player, comment.id);
      this.saving = false;
    },
    async remove(player) {
      await this.dashboardCanvas.removeTracked(player);
      this.removing = null;
    },
  },
};
</script>
