<template>
  <div>
    <page-heading
      :heading="'Analytics'"
      :subheading="trialEnded ? (trialStage || 'Alpha') : $t(':trialstage · Try it free for :trialdays days', { trialstage: trialStage || 'Alpha', trialdays: trialDays })"
    ></page-heading>

    <div class="max-w-[120rem] mx-auto px-4 md:px-8 mb-10 grid md:grid-cols-[1.6fr_1fr] gap-6">
      <!-- What Analytics is, and the sample -->
      <panel-box :title="'Your games, broken down'" :subtitle="'Player Analytics breaks down your own season games (from Oct 2, 2026) from their replays and compares you with a sample of all games.'" :divider="false">
        <div class="flex flex-col gap-3">
          <div v-for="feature in features" :key="feature.text" class="bg-surface-1 rounded-control px-4 py-3 flex items-center gap-3 text-sm">
            <span class="w-8 h-8 shrink-0 rounded-full bg-surface-2 flex items-center justify-center text-lteal"><i :class="feature.icon"></i></span>
            <span>{{ $t(feature.text) }}</span>
          </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-4 mt-auto pt-2">
          <p class="text-sm text-subtext">{{ $t("See what it looks like on a sample of Zemill's games.") }}</p>
          <custom-button :href="'/Analytics/Sample'" :text="'See a sample'" :alt="'See a sample of Player Analytics'"></custom-button>
        </div>
      </panel-box>

      <div class="flex flex-col gap-6">
        <!-- The free trial: once per Battle.net account, started by the player -->
        <div v-if="!trialEnded" class="bg-surface rounded-panel border-2 border-teal p-4 md:p-6 flex flex-col gap-4">
          <span class="self-start bg-teal text-white text-xs font-bold uppercase rounded px-2 py-0.5">{{ trialStage }}</span>
          <div>
            <h3 class="text-2xl font-bold">{{ $t('Free trial: :trialdays days', { trialdays: trialDays }) }}</h3>
            <p class="text-sm text-subtext mt-1">
              {{ $t('Player Analytics is in :value, and every Battle.net account gets a free :trialdays-day trial of it. The trial starts when you press the button, not before, and free processing covers your newest :freegames games. Each new stage of development (alpha, beta and on) comes with a new free trial, so you can come back and see what changed.', { value: (trialStage || '').toLowerCase(), trialdays: trialDays, freegames: freeGames }) }}
            </p>
          </div>
          <custom-button
            v-if="loggedIn"
            :text="$t('Start my :days-day free trial', { days: trialDays })"
            :alt="'Start your free trial of Player Analytics'"
            :color="'teal'"
            :loading="starting"
            :disabled="starting"
            :ignoreclick="true"
            @click="startTrial"
          ></custom-button>
          <custom-button v-else :href="'/Authenticate/Battlenet'" :text="'Log in to start your free trial'" :alt="'Log in with Battle.net'" :color="'teal'"></custom-button>
          <p v-if="error" class="text-red">{{ error }}</p>
        </div>
        <panel-box v-else :title="'Your free trial has ended'" :divider="false">
          <p class="text-sm text-subtext">
            {{ $t('Your :value free trial has ended. Your processed games are kept, so everything is there again as soon as you subscribe, and the next stage of development will come with a new free trial.', { value: (trialStage || '').toLowerCase() }) }}
          </p>
        </panel-box>

        <!-- Keeping it: Patreon, or a paid API plan; it grows so both columns end level -->
        <panel-box :title="'Keep using it'" :divider="false" class="flex-1">
          <p class="text-sm text-subtext -mt-2">
            {{ trialEnded ? $t('To keep using Player Analytics') : $t('After the trial, to keep using it') }}{{ $t(', subscribe on Patreon at any tier, then link your Patreon account to your Heroes Profile account.') }}
          </p>
          <p v-if="patreonLinked" class="text-sm">
            {{ $t("Your Patreon account is linked, but we don't see an active subscription on it yet.") }}
          </p>
          <div class="grid sm:grid-cols-2 gap-3">
            <custom-button :href="'https://www.patreon.com/heroesprofile'" :text="'Subscribe on Patreon'" :alt="'Subscribe on Patreon'" :color="'teal'" :targetblank="true"></custom-button>
            <custom-button v-if="!patreonLinked" :href="'/authenticate/patreon'" :text="loggedIn ? $t('Link Patreon') : $t('Log in and link Patreon')" :alt="'Link Patreon'"></custom-button>
          </div>
          <p class="text-xs text-subtext">
            {{ $t('For new subscribers, it may take 10-15 minutes for the site to recognize your subscription.') }}
          </p>
          <p class="bg-surface-1 rounded-control p-4 text-xs text-subtext">
            {{ $t('Building something with our data? Any paid') }} <a class="link-text" href="/Api">{{ $t('Heroes Profile API') }}</a> {{ $t('plan includes Player Analytics too: link your Battle.net account on your') }}
            <a class="link-text" href="/Api/Account#analytics">{{ $t('API account page') }}</a>.
          </p>
        </panel-box>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'AnalyticsInfo',
  props: {
    loggedIn: Boolean,
    patreonLinked: Boolean,
    // The account hasn't started its one free trial yet / started it and it has run out
    trialAvailable: Boolean,
    trialEnded: Boolean,
    trialDays: { type: Number, default: 7 },
    // Games processed free per stage (config analytics.free_games)
    freeGames: { type: Number, default: 100 },
    // The development stage the trial is for (Alpha, Beta...); each stage has its own trial
    trialStage: String,
  },
  data() {
    return {
      // What Analytics shows, as a short list beside the trial
      features: [
        { icon: 'fas fa-skull', text: this.$t('Where and how you die') },
        { icon: 'fas fa-map', text: this.$t('Where you spend your time on each map') },
        { icon: 'fas fa-stream', text: this.$t('How you do when your team is ahead or behind') },
        { icon: 'fas fa-chalkboard-teacher', text: this.$t('Coaching on your habits') },
        { icon: 'fas fa-list', text: this.$t('A replay viewer for every game') },
      ],
      starting: false,
      error: '',
    };
  },
  methods: {
    async startTrial() {
      this.starting = true;
      this.error = '';
      try {
        await this.$axios.post('/Analytics/Trial');
        window.location.reload();
      } catch (e) {
        this.error = this.$t('Could not start your trial. Please try again in a minute.');
        this.starting = false;
      }
    },
  },
}
</script>
