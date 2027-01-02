<template>
  <!-- Everyone in one match: the one typed in or clicked in a Match History card, or else a player's latest. A row is dragged onto Tracked Players
       to keep track of them, or onto a Player Picker to pick them there -->
  <panel-box :title="$t('Match Players')" :subtitle="match ? `${$mapName(match.game_map.name)} · ${$t(match.game_type)}` : ''">
    <div class="nodrag nopan nowheel flex flex-col gap-3">
      <form class="flex flex-wrap items-center gap-2" @submit.prevent="show">
        <input v-model="typed" type="text" inputmode="numeric" :placeholder="$t('Replay ID')" :aria-label="$t('Replay ID')" class="min-w-0 flex-1 min-h-[2.375rem] rounded !bg-surface-3 px-3 py-2 text-sm text-white placeholder:text-subtext focus:outline-none focus:ring-2 focus:ring-inset focus:ring-teal">
        <custom-button text="Show" size="small" :ignoreclick="true" @click="show"></custom-button>
        <custom-button v-if="content.replay_id" text="Latest Match" size="small" :ignoreclick="true" @click="$emit('change', { replay_id: null })"></custom-button>
      </form>
      <p v-if="!asked && near" class="text-subtext">{{ $t('Type a replay ID, or click a match in a Match History card.') }}</p>
      <p v-else-if="error" class="text-subtext">{{ error }}</p>
      <template v-else>
        <div v-if="match" class="flex flex-wrap items-center justify-between gap-2 text-sm text-subtext">
          <span>{{ formatGameDate(match.game_date) }}</span>
          <a :href="`/Match/Single/${matchId}`" data-new-tab class="inline-flex items-center link-more">{{ $t('Open match') }}</a>
        </div>
        <p class="text-sm text-subtext">{{ $t('Drag a player onto your Tracked Players to keep track of them.') }}</p>
        <table class="w-full rounded-table">
          <tbody v-if="!match">
            <tr v-for="row in 10" :key="row">
              <td v-for="column in 3" :key="column" class="py-2 px-3"><skeleton-box class="h-8 w-full"></skeleton-box></td>
            </tr>
          </tbody>
          <template v-else>
            <tbody v-for="(team, index) in teams" :key="index">
              <tr>
                <th colspan="3" class="py-2 px-3 text-left text-sm">{{ $t(index ? 'Team 2' : 'Team 1') }} · {{ $t(Number(match.winner) === index ? 'Win' : 'Loss') }}</th>
              </tr>
              <tr
                v-for="(player, spot) in team"
                :key="spot"
                :class="player.blizz_id ? 'cursor-grab select-none hover:brightness-125' : ''"
                @pointerdown="player.blizz_id && dashboardCanvas.pressPlayer(playerOf(player), $event)"
              >
                <td :class="['py-2 px-3 break-words', player.blizz_id ? 'font-semibold text-white' : 'text-subtext']">{{ player.battletag || $t('Private') }}</td>
                <td class="py-2 px-3"><dashboard-recipe-key group="hero" :value="player.hero.name" :hero="player.hero"></dashboard-recipe-key></td>
                <td class="py-2 px-3 text-right">
                  <span v-if="trackedAs(player)" :class="['whitespace-nowrap font-semibold', scoreColor(trackedAs(player).score)]" :title="$t('In your Tracked Players')"><i class="fa-solid fa-thumbs-up mr-2" aria-hidden="true"></i>{{ signed(trackedAs(player).score) }}</span>
                </td>
              </tr>
            </tbody>
          </template>
        </table>
      </template>
    </div>
  </panel-box>
</template>

<script>
import { formatGameDate } from '../../utils/formatGameDate';
import { scoreColor, signed } from '../../utils/trackedScore';

export default {
  name: 'DashboardMatchPlayers',
  inject: ['dashboardCanvas', 'dashboardPost'],
  props: {
    card: { type: Object, required: true },
    // { replay_id }: none is the player's latest match
    content: { type: Object, required: true },
  },
  emits: ['change'],
  data() {
    return {
      near: false,
      match: null,
      matchId: null,
      error: null,
      typed: '',
    };
  },
  computed: {
    player() {
      return this.dashboardCanvas.linkedPlayer(this.card) || this.dashboardCanvas.ownPlayer;
    },
    asked() {
      if (!this.near) {
        return null;
      }
      return this.content.replay_id ? `match-${this.content.replay_id}` : this.player && `latest-${this.player.blizz_id}-${this.player.region}`;
    },
    teams() {
      return Object.values(this.match.players).map(team => Object.values(team));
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
        if (window.loggedIn) {
          this.dashboardCanvas.loadTracked();
        }
      }
    }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
    this.nearObserver.observe(this.$el);
  },
  beforeUnmount() {
    this.nearObserver?.disconnect();
  },
  methods: {
    formatGameDate,
    scoreColor,
    signed,
    async load(asked) {
      this.match = null;
      this.error = null;
      this.typed = this.content.replay_id ? String(this.content.replay_id) : '';
      let failed = 'This card could not load.';
      try {
        let id = this.content.replay_id;
        if (!id) {
          const { battletag, blizz_id: blizzId, region } = this.player;
          id = (await this.dashboardPost('/api/v2/player/match/latest', { battletag, blizz_id: blizzId, region })).replayID;
          failed = id ? failed : 'No games uploaded for this player yet.';
        }
        const match = id && await this.dashboardPost('/api/v1/match/single', { replayID: id });
        if (id && !match?.game_map) {
          failed = 'No match with that replay ID.';
        }
        if (!match?.game_map) {
          throw new Error(failed);
        }
        if (asked === this.asked) {
          this.match = match;
          this.matchId = id;
        }
      } catch (error) {
        if (asked === this.asked) {
          this.error = this.$t(error?.response?.data?.status === 'private' ? 'This profile is private.' : failed);
        }
      }
    },
    show() {
      const id = Number(this.typed.trim());
      if (Number.isSafeInteger(id) && id > 0) {
        this.$emit('change', { replay_id: id });
      } else {
        this.error = this.$t('No match with that replay ID.');
      }
    },
    playerOf(player) {
      return { battletag: player.battletag, blizz_id: Number(player.blizz_id), region: Number(player.region) };
    },
    trackedAs(player) {
      return (player.blizz_id && this.dashboardCanvas.tracked.players?.find(other => other.blizz_id === Number(player.blizz_id) && other.region === Number(player.region))) || null;
    },
  },
};
</script>
