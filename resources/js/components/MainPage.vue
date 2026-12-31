<template>
  <div class="flex-1 flex flex-col">

    <div v-if="showPopup">
      <new-user-popup @popupclosed="showPopup = false"></new-user-popup>
    </div>


    <div class="flex-[1_1_0] min-h-12 max-md:hidden"></div>

    <div class="text-center px-4 max-md:hidden">
      <h1 class="text-4xl md:text-8xl">
        <site-title></site-title>
      </h1>
      <replay-ticker class="mt-6" :ticker="replayTicker" :maxreplayid="maxreplayid" :latestgamedate="latestgamedate" :stale-minutes="parsingStaleMinutes" @refreshed="refreshed"></replay-ticker>
    </div>

    <!-- Wider than the gaps inside each group, so the logo and the cards read as two groups -->
    <div class="flex-[1.5_1_0] min-h-28 max-md:min-h-0"></div>

    <!-- md+: one row of cards that shrink to fit; below md the two wrappers keep the mobile order -->
    <!-- Full width on desktop with the outer cards on its edges, so they line up with the nav above -->
    <div class="flex flex-wrap md:flex-nowrap justify-center md:justify-between gap-x-10 md:gap-x-6 2xl:gap-x-10 gap-y-16 w-full max-w-[120rem] mx-auto px-4 md:px-8 max-md:pt-8">
      <div class="flex flex-wrap justify-center gap-x-10 gap-y-16 max-w-[120rem] md:contents">
      <feature-card :class="cardClasses" icon="fas fa-address-card" title="Player Profiles">
        <!-- Laptop widths (to 1666, where the root stops at 12.5px) get the short text -->
        <span class="max-md:hidden min-[1667px]:hidden">{{ $t('All your stats in one profile: heroes, maps, match history, rank and comparisons.') }}</span><span class="md:max-[1666px]:hidden">{{ $t('See all player stats in one place.  See data for individual maps or heroes played, match history, real in-game Storm League rank and comparisons all from within a streamlined profile.') }}</span>
        <template #buttons>
          <!-- Turns into the header's BattleTag search, ready to type in -->
          <search-component v-if="showPlayerSearch" ref="playerSearch" :type="'alt'" :buttonText="'Find Player'" :labelText="'Enter a BattleTag'" class="flex-1 !mt-0 !py-0"></search-component>
          <custom-button v-else :text="'Find Player'" :alt="'Find Player'" :color="'teal'" :ignoreclick="true" class="flex-1 font-semibold" @click="openPlayerSearch"></custom-button>
        </template>
      </feature-card>
      <feature-card :class="cardClasses" icon="fas fa-chart-line" title="Player Analytics">
        <span class="max-md:hidden min-[1667px]:hidden">{{ $t('Deep analysis of your season replays, with coaching and a replay viewer. Alpha: try it free.') }}</span><span class="md:max-[1666px]:hidden">{{ $t('Deep analysis of your season replays: where and how you die, time spent, performance ahead or behind, habit coaching, and a replay viewer for every game. Alpha: try it free, then keep it with Patreon or any paid API plan.') }}</span>
        <template #buttons>
          <custom-button v-if="analyticsAllowed" :href="'/Analytics'" :text="'Open Analytics'" :alt="'Open Analytics'" :color="'teal'" class="flex-1 font-semibold"></custom-button>
          <custom-button v-else :href="'/Analytics'" :text="'Try It Free'" :alt="'Try Player Analytics free'" :color="'teal'" class="flex-1 font-semibold"></custom-button>
        </template>
      </feature-card>
      <feature-card :class="cardClasses" class="max-md:order-first" icon="fa-solid fa-globe" title="Global Stats">
        <span class="max-md:hidden min-[1667px]:hidden">{{ $t('Global hero, talent, build, composition, draft and matchup stats.') }}</span><span class="md:max-[1666px]:hidden">{{ $t('Variety of Heroes of the Storm stats, including global stats for heroes, talent stats, overall stats, builds, compositions, draft, matchups, and more.') }}</span>
        <template #buttons>
          <custom-button :href="'/Global/Hero'" :text="'Hero Stats'" :alt="'Hero Stats'" :color="'teal'" class="grow basis-auto font-semibold"></custom-button>
          <custom-button :href="'/Global/Talents'" :text="'Talent Stats'" :alt="'Talent Stats'" :color="'teal'" class="grow basis-auto font-semibold"></custom-button>
        </template>
      </feature-card>
</div>
<div class="flex flex-wrap justify-center gap-x-10 gap-y-16 max-w-[120rem] md:contents">
      <feature-card :class="cardClasses" icon="fa-solid fa-grip" title="Drafter">
        <span class="max-md:hidden min-[1667px]:hidden">{{ $t('Ban and pick suggestions at every step of a Storm League draft.') }}</span><span class="md:max-[1666px]:hidden">{{ $t('Get ban and pick suggestions at every step of a Storm League draft, based on how often heroes are taken at that point, their win rates and bans, and the team compositions they fit into.') }}</span>
        <template #buttons>
          <custom-button :href="'/Drafter'" :text="'Drafter'" :alt="'Drafter'" :color="'teal'" class="flex-1 font-semibold"></custom-button>
        </template>
      </feature-card>
      <feature-card :class="cardClasses" class="max-md:order-first" icon="fas fa-list-ol" title="Leaderboards">
        <span class="max-md:hidden min-[1667px]:hidden">{{ $t('Player, hero and role leaderboards by Heroes Profile Rating and real Storm League rank.') }}</span><span class="md:max-[1666px]:hidden">{{ $t("View leaderboards based on Player, Hero, or Role using Heroes Profile Rating, real in-game Storm League ranks, and the Match Prediction game. Get talent builds, and navigate directly to player's profiles.") }}</span>
        <template #buttons>
          <custom-button :href="'/Global/Leaderboard'" :text="'View Leaderboards'" :alt="'View Leaderboards'" :color="'teal'" class="flex-1 font-semibold"></custom-button>
        </template>
      </feature-card>
    </div>

</div>
    <div class="flex-[0.5_1_0] min-h-12 max-md:min-h-12"></div>

    <div class="bg-surface-2 text-xs px-4 md:px-8 py-6">
      <div class="max-w-[116rem] mx-auto space-y-2">
        <p>{{ $t('Heroes Profile uses data from the Heroes Profile API, a Heroes of the Storm replay database built from user-uploaded replays.') }}
          {{ $t('So far, Heroes Profile has pulled :count replays into its dataset, up to and including patch :patch and games played through :date.', { count: getValueLocal(maxReplayId), patch: latestpatch, date: formatGameDate(latestGame) }) }}</p>
        <p>{{ $t('For more information on the Heroes Profile API, visit') }} <a class="link-text" href="/Api">heroesprofile.com/Api</a></p>
      </div>
    </div>
  </div>
</template>

<script>
import Cookies from 'js-cookie';
import { formatGameDate } from '../utils/formatGameDate';


  export default {
    name: 'MainPage',
    components: {
    },
    props: {
      user: Object,
      patreonUser: Boolean,
      maxreplayid: Number,
      latestpatch: String,
      latestgamedate: String,
      // { count, rate }: rate is replays per second
      replayTicker: Object,
      // GlobalDataService::PARSING_STALE_MINUTES
      parsingStaleMinutes: {
        type: Number,
        default: 60,
      },
      // Whether the signed-in player can open Analytics (trial, Patreon or a paid API plan)
      analyticsAllowed: Boolean,
    },
    data(){
      return {
        // The Find Player button, swapped for the BattleTag search once clicked
        showPlayerSearch: false,
        showPopup: true,
        // The ticker sends newer ones when it checks on parsing
        latestGame: this.latestgamedate,
        maxReplayId: this.maxreplayid,
      }
    },
    created(){
      Cookies.remove('additional-battletags');

      if (typeof localStorage !== 'undefined' && localStorage !== null) {
        if (localStorage.getItem('newUserPopup')) {
          this.showPopup = false;
        }
      } else {
        this.showPopup = false;
      }
    },
    computed: {
      cardClasses() {
        return 'w-[21.0625rem] md:w-auto md:flex-1 md:min-w-0 md:max-w-[21.0625rem]';
      },
    },
    methods: {
      refreshed({ latestGame, maxReplayId }) {
        this.latestGame = latestGame;
        this.maxReplayId = maxReplayId;
      },
      openPlayerSearch() {
        this.showPlayerSearch = true;
        this.$nextTick(() => this.$refs.playerSearch?.$refs.input?.focus());
      },
      formatGameDate,
      getValueLocal(value){
        return value ? value.toLocaleString('en-US') : "";
      },
    }
  }
</script>