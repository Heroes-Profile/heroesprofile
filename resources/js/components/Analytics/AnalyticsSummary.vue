<template>
  <div class="flex flex-col gap-6">
    <analytics-heading :title="'What are Heroes Profile Analytics'" :takeaway="$t('Your own season games, read from their replays and compared with everyone else.')">
      <template #info>
        {{ $t('Every number comes from your processed replays (games from Oct 2, 2026 on). Pick a section below, or use the filters to narrow everything to a game type, map or hero.') }}
      </template>
      <div class="grid md:grid-cols-2 xl:grid-cols-4 gap-4 text-sm">
        <div class="bg-surface-1 rounded-control p-5">
          <h3 class="font-semibold mb-2">{{ $t('You vs global') }}</h3>
          <p class="text-subtext">{{ $t("Each section compares your games with every game under the same filters, or a fixed sample of about 150,000 once the season has more. Every game is analysed, whoever played it, so the comparison isn't tilted towards people who use Analytics.") }}</p>
        </div>
        <div class="bg-surface-1 rounded-control p-5">
          <h3 class="font-semibold mb-2">{{ $t('One match at a time') }}</h3>
          <p class="text-subtext">{{ $t('Pick a match from the Match list at the top, from Match History, or from the replay viewer. Every section then shows that match alone, against your usual on the same hero and against everyone on the same hero, map and mode.') }}</p>
        </div>
        <div class="bg-surface-1 rounded-control p-5">
          <h3 class="font-semibold mb-2">{{ $t("How it's worked out") }}</h3>
          <p class="text-subtext">{{ $t("Each section ends with its methodology: what the data is, how each number is calculated, and what it can't tell you. Replays record exact positions only now and then, so position-based numbers are estimates.") }}</p>
        </div>
        <div class="bg-surface-1 rounded-control p-5">
          <h3 class="font-semibold mb-2">{{ $t('Keeping Analytics') }}</h3>
          <p class="text-subtext">{{ $t('Analytics is in alpha, with a free trial for every Battle.net account, and a new one with each stage of development. To keep it, subscribe on') }} <a class="link-text" href="https://www.patreon.com/heroesprofile" target="_blank">Patreon</a> {{ $t('at any tier, or hold any paid') }} <a class="link-text" href="/Api">{{ $t('API plan') }}</a> {{ $t('and link your Battle.net account on your API account page.') }}</p>
        </div>
      </div>
    </analytics-heading>

    <!-- One card per section -->
    <analytics-heading :title="'Sections'" :takeaway="$t('Open a section to see that part of your games. Each section has filters for game type, map and hero.')">
      <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        <div v-for="section in sections" :key="section.tab" class="bg-surface-1 rounded-control p-5 flex flex-col gap-4">
          <div class="flex items-center gap-3">
            <span class="w-11 h-11 shrink-0 rounded-full bg-surface-2 flex items-center justify-center text-lteal"><i :class="section.icon"></i></span>
            <h3 class="text-xl font-semibold">{{ $t(section.title) }}</h3>
          </div>
          <p class="text-sm text-subtext">{{ $t(section.text) }}</p>
          <custom-button
            :href="pathFor(section.tab)"
            :text="$t('Open :section', { section: section.title })"
            :alt="$t('Open :section', { section: section.title })"
            class="mt-auto w-full"
            :color="'teal'"
            :ignoreclick="true"
            @click="$emit('open', section.tab)"
          ></custom-button>
        </div>
      </div>
    </analytics-heading>
  </div>
</template>

<script>
// The /Analytics landing page: what Analytics is, how comparisons work, and a card per section
export default {
  name: 'AnalyticsSummary',
  props: {
    pathFor: Function,
  },
  emits: ['open'],
  data() {
    return {
      sections: [
        { tab: 'deaths', title: this.$t('Deaths'), icon: 'fas fa-skull', text: this.$t('Where and when you die, who kills you, whether you were ganked or lost a teamfight, and how often you die on the enemy half.') },
        { tab: 'map', title: this.$t('Map & Positions'), icon: 'fas fa-map', text: this.$t('Heatmaps of where you spend your time on each map and where you send your hero, and how you split your time between lanes.') },
        { tab: 'positioning', title: this.$t('Positioning'), icon: 'fas fa-crosshairs', text: this.$t('Whether your positioning is good: how you use lanes all game, where you stand when fights start, and whether you get to objectives and camps in time.') },
        { tab: 'timelines', title: this.$t('Timelines & Objectives'), icon: 'fas fa-stream', text: this.$t('How your games unfold: level leads, comebacks, talent tier races, objectives, camps and forts, experience sources and kill participation.') },
        { tab: 'activity', title: this.$t('Activity'), icon: 'fas fa-mouse-pointer', text: this.$t('How busy you are over a game, when you pick talents, and how you use each of your hero\'s abilities.') },
        { tab: 'sessions', title: this.$t('Sessions'), icon: 'fas fa-clock', text: this.$t('Whether you play worse the longer you play, how you do after a win or a loss, by time of day, game length and disconnects.') },
        { tab: 'coaching', title: this.$t('Coaching'), icon: 'fas fa-chalkboard-teacher', text: this.$t('Habits that go with winning and losing, like overstaying lost fights or missing objectives, with what to work on and examples from your replays.') },
        { tab: 'stacks', title: this.$t('Party'), icon: 'fas fa-users', text: this.$t('How you do solo and in a party, against parties, and what the teams that beat bigger parties do differently.') },
        { tab: 'games', title: this.$t('Match History'), icon: 'fas fa-list', text: this.$t('Every season match, with a replay viewer for each one and a button to see all of Analytics for that single match.') },
      ],
    };
  },
};
</script>
