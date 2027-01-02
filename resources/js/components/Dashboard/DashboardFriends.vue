<template>
  <!-- Who a player has been on a team with the most, as on their Friends and Foes page. A row is dragged onto a Player Picker or page top to pick them
       there; with an arrow out of the card, a click passes them on -->
  <panel-box :title="$t('Friends')" :subtitle="player ? `${player.battletag} (${regionsmap[player.region]})` : ''">
    <p v-if="!player" class="text-subtext">{{ $t('Draw an arrow into it from a player, or put it in a group with one.') }}</p>
    <p v-else-if="error" class="text-subtext">{{ error }}</p>
    <div v-else class="nodrag nopan nowheel flex flex-col gap-3">
      <p class="text-sm text-subtext">{{ $t(passing ? 'Click a friend to pick them, or drag them onto a player.' : 'Drag a friend onto a player to swap them.') }}</p>
      <search-input v-model="search" placeholder="Search player"></search-input>
      <p v-if="rows && !shown.length" class="text-subtext">{{ $t('No players found.') }}</p>
      <div v-else class="max-h-[44rem] overflow-y-auto">
        <table class="w-full rounded-table">
          <thead class="sticky top-0 z-10">
            <tr>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Player') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Favorite Hero') }}</th>
              <th class="py-2 px-3 text-center text-sm">{{ $t('Games') }}</th>
              <th class="py-2 px-3 text-center text-sm">{{ $t('Win Rate') }}</th>
            </tr>
          </thead>
          <tbody v-if="rows">
            <tr
              v-for="row in shown"
              :key="row.blizz_id"
              :class="['cursor-grab select-none hover:brightness-125', isPicked(row) ? '!bg-teal' : '']"
              @pointerdown="dashboardCanvas.pressPlayer(playerOf(row), $event)"
              @click="pick(row)"
            >
              <td class="py-2 px-3 font-semibold text-white break-words">{{ row.battletag }}</td>
              <td class="py-2 px-3"><dashboard-recipe-key group="hero" :value="row.hero" :hero="row.heroData.hero"></dashboard-recipe-key></td>
              <td class="py-2 px-3 text-center">{{ row.total_games_played.toLocaleString('en-US') }}</td>
              <td class="py-2 px-3 text-center">{{ row.win_rate.toFixed(2) }}</td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr v-for="row in 12" :key="row">
              <td v-for="column in 4" :key="column" class="py-2 px-3"><skeleton-box class="h-8 w-full"></skeleton-box></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </panel-box>
</template>

<script>
export default {
  name: 'DashboardFriends',
  inject: ['dashboardCanvas', 'dashboardFilters', 'dashboardPost', 'regionsmap'],
  props: {
    card: { type: Object, required: true },
  },
  data() {
    return {
      near: false,
      rows: null,
      error: null,
      search: '',
    };
  },
  computed: {
    // The one its arrow or group has, or the viewer
    player() {
      return this.dashboardCanvas.linkedPlayer(this.card) || this.dashboardCanvas.ownPlayer;
    },
    asked() {
      return this.near && this.player ? `${this.player.blizz_id}-${this.player.region}` : null;
    },
    shown() {
      const text = this.search.trim().toLowerCase();
      return (this.rows || []).filter(row => row.battletag.toLowerCase().includes(text));
    },
    passing() {
      return !this.dashboardCanvas.editing && this.dashboardCanvas.hasOutbound(this.card.key);
    },
  },
  watch: {
    asked: {
      handler(asked) {
        if (asked) {
          this.load(asked);
        }
      },
      immediate: true,
    },
  },
  mounted() {
    this.nearObserver = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.nearObserver.disconnect();
        this.near = true;
      }
    }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
    this.nearObserver.observe(this.$el);
  },
  beforeUnmount() {
    this.nearObserver?.disconnect();
  },
  methods: {
    async load(asked) {
      this.rows = null;
      this.error = null;
      const { blizz_id: blizzId, region } = this.player;
      try {
        // Without game types it finds nothing
        const rows = await this.dashboardPost('/api/v2/player/friendfoe', { blizz_id: blizzId, region, type: 'friend', game_type: this.dashboardFilters.game_types_full.map(type => type.code) });
        if (!Array.isArray(rows)) {
          throw new Error(rows?.status);
        }
        if (asked === this.asked) {
          // No BattleTag known, so no name to show or search for
          this.rows = rows.filter(row => row.battletag);
        }
      } catch (error) {
        if (asked === this.asked) {
          this.error = this.$t(error?.response?.status === 403 && error.response.data?.status === 'private' ? 'This profile is private.' : 'This card could not load.');
        }
      }
    },
    playerOf(row) {
      return { battletag: row.battletag, blizz_id: Number(row.blizz_id), region: Number(row.region) };
    },
    isPicked(row) {
      const friend = this.passing && this.dashboardCanvas.friendPicked(this.card);
      return !!friend && Number(friend.blizz_id) === Number(row.blizz_id) && Number(friend.region) === Number(row.region);
    },
    pick(row) {
      if (this.passing) {
        this.dashboardCanvas.pickFriend(this.card, this.playerOf(row));
      }
    },
  },
};
</script>
