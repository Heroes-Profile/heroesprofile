<template>
  <div>
    <!-- Heading descriptions hidden site-wide for now; may be added back somewhere else on the page. :infoText1="data ? (data.game_map || 'Unknown map') + ' - ' + clock(data.length_s) : 'Loading game'" :infoText2="'Alpha: this is in very early development. Things will change, and some of what you see may be wrong or missing.'" -->
    <page-heading :heading="'Replay Viewer'">
      <template #subheading>{{ $t('Alpha') }}<template v-if="data && !error"> · {{ clock(data.length_s) }} · {{ winningTeam === 0 ? $t('Blue Victory, Red Defeat') : $t('Blue Defeat, Red Victory') }}</template></template>
    </page-heading>

    <!-- The loaded viewer's blocks in grey, at its sizes -->
    <div v-if="loading" class="max-w-[120rem] mx-auto px-4 md:px-8 mt-4">
      <!-- Where the intro text goes, so the viewer doesn't jump when it loads. Phones: less the loading line, which sits
           inside the first card there -->
      <div class="h-[6.25rem] md:h-[1.25rem] mb-4"></div>
      <div class="flex flex-wrap gap-6 md:gap-8">
        <div class="flex-1 min-w-0 basis-[60%]">
          <!-- Win chance and the commentary, then the map with its controls. The loading message sits on a tab of it, as on
               the other pages' skeletons; the tab overlaps the card's top 1rem, so on desktop the grey bars start below it -->
          <div class="relative bg-surface rounded-panel md:!rounded-tl-none p-4 md:pt-[1.375rem]">
            <loading-component :compact="true" :tab="true" :textoverride="preparing">{{ $t('Preparing replay, usually under a minute...') }}</loading-component>
            <div class="h-[2.875rem] md:h-[2.5rem] mb-4 flex flex-col justify-between">
              <div class="flex justify-between"><skeleton-box class="w-14 h-3"></skeleton-box><skeleton-box class="w-14 h-3"></skeleton-box></div>
              <skeleton-box class="w-full h-2"></skeleton-box>
            </div>
            <!-- The speech bubble, the two lines before it and the note -->
            <div class="mb-4 h-[10.125rem] md:h-[9.375rem] flex flex-col gap-2">
              <div class="flex items-center gap-3">
                <skeleton-box class="w-12 h-12 shrink-0 !rounded-full"></skeleton-box>
                <skeleton-box class="flex-1 h-12 !rounded-lg"></skeleton-box>
              </div>
              <skeleton-box class="w-64 max-w-full h-3 mt-auto"></skeleton-box>
            </div>
            <!-- Phones: five heroes a side and the clock -->
            <div class="flex md:hidden justify-center items-center gap-1 mb-4 h-[2.0625rem]">
              <skeleton-box v-for="hero in 5" :key="'blue' + hero" class="w-6 h-6 shrink-0"></skeleton-box>
              <skeleton-box class="w-10 h-6 mx-2 shrink-0"></skeleton-box>
              <skeleton-box v-for="hero in 5" :key="'red' + hero" class="w-6 h-6 shrink-0"></skeleton-box>
            </div>
            <!-- Minimap: from 1024px wide the bar's strip, then the map capped at 56vh -->
            <skeleton-box class="w-full aspect-[15/7] max-h-[56vh] md:aspect-auto md:max-h-none md:h-[calc(6.25rem+min(31.75rem,56vh))] !rounded-2xl"></skeleton-box>
            <!-- Timeline: play, the speeds, the event marks and the slider -->
            <div class="mt-4 mb-4 h-[5rem] md:h-[5.875rem] flex flex-col justify-center gap-3">
              <div class="flex flex-wrap items-center gap-2">
                <skeleton-box class="w-14 h-8 rounded"></skeleton-box>
                <skeleton-box class="w-20 h-4"></skeleton-box>
                <skeleton-box class="w-52 h-8 rounded"></skeleton-box>
              </div>
              <skeleton-box class="w-full h-2"></skeleton-box>
            </div>
            <!-- The buttons and the movement switch -->
            <div class="h-[18.125rem] md:h-[4.15625rem] flex flex-wrap content-start items-center gap-3">
              <skeleton-box class="w-24 h-8 rounded"></skeleton-box>
              <skeleton-box class="w-20 h-8 rounded"></skeleton-box>
              <skeleton-box class="w-56 h-8 rounded"></skeleton-box>
              <skeleton-box class="w-96 max-w-full h-4"></skeleton-box>
            </div>
          </div>
          <!-- Team XP: header, legend, then the compact chart (DualLineChart: 16.25rem, 18.875rem from 1024px wide) -->
          <div class="bg-surface rounded-panel p-4 md:px-8 md:py-7 mt-6 h-[calc(16.25rem+16.5rem)] md:h-[calc(18.875rem+10.75rem)] flex flex-col gap-2">
            <div class="flex justify-between"><skeleton-box class="w-24 h-5"></skeleton-box><skeleton-box class="w-36 h-10 rounded"></skeleton-box></div>
            <skeleton-box class="w-72 max-w-full h-3 mt-2"></skeleton-box>
            <skeleton-box class="flex-1 w-full mt-2"></skeleton-box>
          </div>
        </div>

        <div class="w-[26.25rem] max-md:w-full flex flex-col gap-6">
          <!-- Players, under their title in two team groups -->
          <div class="bg-surface rounded-panel p-4 md:p-6 h-[47.25rem] md:h-[48.1875rem] flex flex-col gap-1">
            <div class="flex justify-between items-center mb-2"><skeleton-box class="w-20 h-5"></skeleton-box><skeleton-box class="w-28 h-3"></skeleton-box></div>
            <template v-for="team in 2" :key="'team' + team">
              <skeleton-box class="w-24 h-3 my-1.5"></skeleton-box>
              <div v-for="player in 5" :key="player" class="flex items-center gap-2 px-3 flex-1">
                <skeleton-box class="w-8 h-8 shrink-0 !rounded-full"></skeleton-box>
                <skeleton-box class="flex-1 max-w-[8rem] h-4"></skeleton-box>
                <skeleton-box class="w-10 h-4 ml-auto"></skeleton-box>
              </div>
            </template>
          </div>
          <!-- Selected player -->
          <div class="bg-surface rounded-panel p-4 md:p-6 h-[9.5rem] md:h-[9.25rem] flex flex-col gap-2">
            <skeleton-box class="w-40 h-4"></skeleton-box>
            <skeleton-box class="w-28 h-3"></skeleton-box>
            <skeleton-box class="w-full h-3"></skeleton-box>
          </div>
          <!-- Events, down to the bottom of the column on desktop as the loaded card is -->
          <div class="bg-surface rounded-panel p-4 md:p-6 h-[18.125rem] md:h-auto md:flex-1 flex flex-col gap-3">
            <skeleton-box class="w-16 h-5"></skeleton-box>
            <skeleton-box class="w-10 h-3"></skeleton-box>
            <skeleton-box class="w-full h-10 rounded"></skeleton-box>
            <skeleton-box class="w-full flex-1 rounded"></skeleton-box>
          </div>
        </div>
      </div>
    </div>

    <div v-else class="max-w-[120rem] mx-auto px-4 md:px-8 mt-4">
      <p v-if="error" class="text-center text-red">{{ error }}</p>
      <template v-else>
      <!-- Processed at an older version: what it's missing, and the way to update it -->
      <p v-if="!sample && data && missing.length" class="text-center text-sm mb-2">
        {{ $t('This game was processed before Analytics added :missing.', { missing: missing.join('; ') }) }}
        <custom-button
          class="ml-2"
          @click="updateGame"
          :text="updating ? $t('Updating') : $t('Update this game')"
          :alt="'Process this game again with the newest version'"
          size="small"
          :loading="updating"
          :disabled="updating"
          :ignoreclick="true"
        ></custom-button>
      </p>
      <infobox class="mb-4" :input="'Watch the game play out on the minimap, with the in-game top bar, each team\'s win chance and a feed of events. Replays only record exact hero positions now and then, so hero positions between those moments are estimates.'"></infobox>
      <div class="flex flex-wrap gap-6 md:gap-8">
        <!-- Map and controls -->
        <div class="flex-1 min-w-0 basis-[60%]">
          <!-- The map with its controls -->
          <!-- Win chance and the commentary on top, then the map -->
          <div class="bg-surface rounded-panel p-4">
            <analytics-replay-announcer :data="data" :events="events" :t="second">
              <!-- Phones: the top bar above the map -->
              <analytics-replay-scoreboard class="mt-4 md:hidden" :data="data" :t="second" :selected="selected" @select="selected = $event"></analytics-replay-scoreboard>
              <div class="relative mt-4">
                <!-- The in-game top bar across the map's top edge, clear of the zoom buttons -->
                <div class="max-md:hidden absolute top-0 inset-x-16 z-[11] pointer-events-none">
                  <analytics-replay-scoreboard :overlay="true" :data="data" :t="second" :selected="selected" @select="selected = $event"></analytics-replay-scoreboard>
                </div>
                <analytics-replay-map
                  :bar-space="true"
                  :data="data"
                  :tracks="tracks"
                  :t="t"
                  :selected="selected"
                  :minimap="minimap"
                  :walk-grid="walkGrid"
                  @select="selected = $event"
                ></analytics-replay-map>
              </div>
              <analytics-replay-timeline
                :t="t"
                :length="data.length_s"
                :playing="playing"
                :speed="speed"
                :markers="markers"
                @toggle="toggle"
                @seek="seek"
                @speed="speed = $event"
              ></analytics-replay-timeline>
              <div class="flex flex-wrap items-center gap-x-6 gap-y-3 mt-4 pt-1 text-sm">
                <!-- Shows or hides the team XP graph below; the box as CheckRow draws it -->
                <label class="inline-flex items-center gap-2 font-medium cursor-pointer select-none">
                  <input v-model="showXp" type="checkbox" class="sr-only peer">
                  <span :class="['w-9 h-9 shrink-0 rounded-lg flex items-center justify-center text-xl peer-focus-visible:ring-2 peer-focus-visible:ring-lteal', showXp ? 'bg-teal' : 'bg-surface-4']">
                    <basil-icon v-if="showXp" name="check"></basil-icon>
                  </span>
                  {{ $t('XP Graph') }}
                </label>
                <span class="inline-flex items-center gap-3">
                  <span class="inline-flex items-center gap-1 text-subtext">
                    {{ $t('Movement') }}
                    <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
                      <slot><p class="text-sm p-2 text-left">{{ $t('Replays only record exact positions now and then (position updates, spawns, globe pickups, deaths). Follow move orders walks heroes toward where they were ordered to move, faster while mounted and around walls; Smooth glides them between exact positions, also around walls. Follow is the more accurate of the two.') }}</p></slot>
                    </round-image>
                  </span>
                  <tab-button :tabs="modeOptions.map(o => ({ key: o.key, text: o.label }))" :ignoreclick="true" :overridedefaultside="mode" @tab-click="mode = $event"></tab-button>
                </span>
                <span class="flex-1 min-w-[12rem] text-[max(0.8125rem,12px)] text-subtext">
                  {{ mode === 'follow' ? $t("Between the game's own position updates, heroes walk along their move orders.") : $t("Between the game's own position updates, heroes glide straight to the next one.") }}
                </span>
              </div>
            </analytics-replay-announcer>
          </div>
          <!-- Teams: level, takedowns, XP over the game -->
          <div v-show="showXp" ref="xp" class="bg-surface rounded-panel p-4 md:px-8 md:py-7 mt-6 text-sm scroll-mt-4">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
              <div>
                <h3 class="text-2xl font-semibold">{{ $t('XP Graph') }}</h3>
                <div class="text-[max(0.8125rem,12px)] text-subtext mt-1">{{ $t('Team XP: :xplead', { xplead: xpLead }) }}</div>
              </div>
              <div class="flex gap-2">
                <div v-for="team in [0, 1]" :key="'team' + team" class="bg-surface-1 rounded-xl px-4 py-2.5">
                  <div class="text-xs font-semibold" :style="{ color: teamColor(team) }">
                    {{ team === 0 ? $t('Blue') : $t('Red') }}{{ yourTeam === team ? ' ' + $t('(your team)') : '' }}
                  </div>
                  <div>{{ $t('Level :level', { level: levelAt(team) }) }} &middot; {{ $t(':count takedowns', { count: killsAt(team) }) }}</div>
                </div>
              </div>
            </div>
            <!-- The chart's own legend is off; squares are the XP leads, dashes the levels -->
            <div class="flex flex-wrap gap-x-6 gap-y-2 mb-5 text-[max(0.8125rem,12px)] text-subtext">
              <span v-for="team in [0, 1]" :key="'lead' + team" class="inline-flex items-center gap-2"><span class="w-3 h-3 rounded-sm" :style="{ background: teamColor(team) }"></span>{{ team === 0 ? $t('Blue Exp. Lead') : $t('Red Exp. Lead') }}</span>
              <span v-for="team in [0, 1]" :key="'level' + team" class="inline-flex items-center gap-2"><span class="w-4 h-[0.1875rem] rounded-sm" :style="{ background: teamColor(team) }"></span>{{ team === 0 ? $t('Blue Level') : $t('Red Level') }}</span>
            </div>
            <!-- The match page's experience chart, in this page's team colours and names -->
            <div class="w-full">
              <dual-line-chart :data="experience" :winner="winningTeam" :team-colors="[teamColor(0), teamColor(1)]" :team-names="['Blue', 'Red']" :compact="true"></dual-line-chart>
            </div>
          </div>
        </div>

        <!-- Panels -->
        <div class="w-[26.25rem] max-md:w-full flex flex-col gap-6 text-sm">
          <!-- Players -->
          <div class="bg-surface rounded-panel p-4 md:p-6 flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2 pb-3">
              <h3 class="text-2xl font-semibold">{{ $t('Players') }}</h3>
              <span class="text-[max(0.8125rem,12px)] text-subtext">{{ $t('takedowns / deaths') }}</span>
            </div>
            <!-- Grouped by team as How each player played is; rows alternate shades down the whole list -->
            <template v-for="team in [0, 1]" :key="'players' + team">
              <div class="pb-1 text-xs font-semibold uppercase tracking-[0.06em]" :class="{ 'pt-3': team === 1 }" :style="{ color: teamColor(team) }">
                {{ $t(team === 0 ? 'Blue' : 'Red') + (yourTeam === team ? ' ' + $t('(your team)') : '') + ' · ' + (winningTeam === team ? $t('Victory') : $t('Defeat')) }}
              </div>
              <div
                v-for="(p, index) in playersOn(team)"
                :key="p.idx"
                class="flex items-center gap-3 py-2 pl-3 pr-4 rounded-2xl cursor-pointer hover:bg-surface-4"
                :class="[(team === 0 ? index : playersOn(0).length + index) % 2 ? 'bg-surface-1' : 'bg-surface-3', { 'outline outline-2 -outline-offset-2 outline-teal': p.idx === selected }]"
                @click="selected = p.idx"
              >
                <span class="w-1 h-9 shrink-0 rounded-sm" :style="{ background: teamColor(team) }"></span>
                <div class="shrink-0" :style="{ opacity: aliveAt(p.idx) ? 1 : 0.35 }">
                  <hero-image-wrapper v-if="p.short_name" :hero="{ name: p.hero, short_name: p.short_name }" :size="'small'"></hero-image-wrapper>
                </div>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                  <span class="text-[max(0.9375rem,14px)] font-semibold truncate">{{ p.battletag || $heroName(p.hero) }}<span v-if="p.you" class="text-yellow"> {{ $t('(you)') }}</span></span>
                  <span v-if="p.battletag" class="text-[max(0.8125rem,12px)] text-subtext truncate">{{ $heroName(p.hero) }}</span>
                </span>
                <span class="shrink-0 text-[max(0.9375rem,14px)] font-medium">{{ takedownsAt(p.idx) }} / {{ deathsAt(p.idx) }}</span>
              </div>
            </template>
          </div>

          <!-- Selected player -->
          <div v-if="selectedPlayer" class="bg-surface rounded-panel p-4 md:p-6">
            <div class="font-bold mb-2">{{ $heroName(selectedPlayer.hero) }}{{ selectedPlayer.battletag ? ' - ' + selectedPlayer.battletag : '' }}</div>
            <div class="flex flex-wrap gap-2 mb-2">
              <div v-for="pick in talentsAt(selected)" :key="pick.tier" class="flex flex-col items-center">
                <talent-image-wrapper :talent="pick.talent" :size="'small'"></talent-image-wrapper>
                <span class="text-xs text-subtext">{{ clock(pick.t) }}</span>
              </div>
              <span v-if="talentsAt(selected).length === 0" class="text-subtext">{{ $t('No talents picked yet') }}</span>
            </div>
            <div>{{ $t('Globes picked up: :globesat', { globesat: globesAt(selected) }) }}</div>
            <div v-if="disconnectedAt(selected)" class="text-red">{{ $t('Disconnected') }}</div>
            <div class="text-subtext mt-1">{{ $t('The white box on the map is roughly where their camera is.') }}</div>
          </div>

          <!-- Event feed: newest first, up to the current game time; click one to jump just before it. On desktop the
               card runs to the bottom of the column and the list scrolls inside it -->
          <div class="bg-surface rounded-panel p-4 md:p-6 md:flex-1 md:min-h-0 flex flex-col">
            <h3 class="text-2xl font-semibold mb-4">{{ $t('Events') }}</h3>
            <multi-select-filter
              class="mb-4"
              :values="eventTypes"
              :text="'Show'" :nosearch="true"
              :compact="true"
              :defaultValue="defaultTypes"
              @input-changed="shownTypes = $event.value"
            ></multi-select-filter>
            <div class="max-h-80 md:max-h-none md:flex-1 md:basis-0 md:min-h-0 overflow-y-auto">
              <div
                v-for="(e, index) in feed"
                :key="index"
                class="flex gap-3 cursor-pointer hover:bg-surface-2 rounded px-1"
                @click="seek(Math.max(0, e.t - 5))"
              >
                <span class="text-subtext">{{ clock(e.t) }}</span>
                <span :style="{ color: e.color }">{{ e.label }}</span>
              </div>
              <div v-if="feed.length === 0" class="h-full min-h-[6rem] flex flex-col items-center justify-center gap-1 text-center bg-surface-1 rounded-2xl px-3 py-8">
                <span class="text-[max(0.9375rem,14px)] font-semibold">{{ $t('Nothing yet') }}</span>
                <span class="text-[max(0.8125rem,12px)] text-subtext">{{ $t('Kills, objectives and camps appear here as the game plays.') }}</span>
              </div>
            </div>
          </div>

        </div>
      </div>

      <!-- How each player played, against the same hero on the same map -->
      <template v-if="!sample || performanceAllowed">
        <analytics-replay-performance
          id="analytic-performance"
          class="scroll-mt-4"
          :replay-id="replayId"
          :data-url="sample ? '/Analytics/Sample/Match/Single/Performance' : null"
          :players="data.players"
          :selected="selected"
          :allowed="performanceAllowed"
          :patreon-linked="patreonLinked"
          :trial-available="trialAvailable"
          :trial-stage="trialStage"
          :trial-days="trialDays"
          :analytics-url="!sample && performanceAllowed && yourTeam !== null ? '/Analytics/Match/Single/' + replayId : null"
          @select="selected = $event"
        ></analytics-replay-performance>
        <analytics-paper v-if="performanceAllowed" class="mt-8" :tab="'performance'"></analytics-paper>
      </template>
      </template>
    </div>
  </div>
</template>

<script>
import { markRaw } from 'vue';
import analytics from '../../utils/analyticsFormat.js';
import { translate } from '../../utils/translate';
import { buildTracks, positionAt } from '../../utils/replayTracks.js';
import { loadWalkable, minimapFor, teamColor, MAP_SHORTCUT_EXITS, MAP_REGIONS } from '../../utils/mapAssets.js';
import { loadWalkGrid } from '../../utils/replayPathing.js';

// The replay viewer's event feed and timeline markers, built once per game from its extract doc.
// Each event is { t, type, color, label, team }; `type` is one of EVENT_TYPES' codes and `team` is the
// team it helps (null when neither, e.g. a disconnect).

const EVENT_TYPES = [
  { code: 'kills', name: translate('Kills'), on: true },
  { code: 'multikills', name: translate('First blood & multi-kills'), on: true },
  { code: 'wipes', name: translate('Team wipes'), on: true },
  { code: 'structures', name: translate('Forts, keeps & cores'), on: true },
  { code: 'defenses', name: translate('Towers, walls, gates & wells'), on: false },
  { code: 'camps', name: translate('Merc camps'), on: true },
  { code: 'objectives', name: translate('Map objectives'), on: true },
  { code: 'levels', name: translate('Talent levels'), on: true },
  { code: 'talents', name: translate('Talent picks'), on: true },
  { code: 'xp', name: translate('XP lead swaps'), on: true },
  { code: 'globes', name: translate('Regen globes'), on: false },
  { code: 'disconnects', name: translate('Disconnects'), on: true },
];

const TIERS = [4, 7, 10, 13, 16, 20];
const FIGHT_GAP = 10; // seconds between deaths that still count as the same fight
const STRUCTURE = [
  [/^TownTownHallL2/, translate('fort'), 'structures'],
  [/^TownTownHallL3/, translate('keep'), 'structures'],
  [/^(KingsCore|VanndarStormpike|DrekThar)/, translate('core'), 'structures'],
  [/^TownCannonTower/, translate('tower'), 'defenses'],
  [/^TownWall/, translate('wall'), 'defenses'],
  [/^TownGate/, translate('gate'), 'defenses'],
  [/^TownMoonwell/, translate('healing well'), 'defenses'],
];
const STREAK = { 3: translate('triple takedown'), 4: translate('quadruple takedown'), 5: translate('quintuple takedown') };

// Camp types are the game's own strings; one not listed here shows as it comes
const CAMPS = {
  'Siege Camp': translate('siege camp'),
  'Bruiser Camp': translate('bruiser camp'),
  'Boss Camp': translate('boss camp'),
  'Doubloons Camp': translate('doubloon camp'),
};

const PUNISHERS = { 1: translate('Bombard'), 2: translate('Arcane'), 3: translate('Frozen') };

// Map objectives, by the parser's TeamObjectiveType: what each one says in the feed. `v` is the number the type
// name ends with ("...WithSkullCount"), `who` the player's hero or null. null drops the line.
const OBJECTIVES = {
  // The camp line already says it; this one only adds who killed the boss
  BossCampCaptureWithCampID: (v, who, clock) => (who ? translate('Boss killed by :hero', { hero: who }) : null),
  FirstCatapultSpawn: () => translate('First catapult spawned'),
  BattlefieldOfEternityImmortalFightEndWithPowerPercent: v => translate('Won the Immortal fight (:value% power left)', { value: v }),
  BlackheartsBayGhostShipCapturedWithCoinCost: v => translate('Paid the ghost ship (:value doubloons)', { value: v }),
  CursedHollowTributeCollectedWithTotalTeamTributes: v => translate('Collected a tribute (:value in total)', { value: v }),
  DragonShireDragonKnightActivatedWithDragonDurationSeconds: (v, who, clock) => translate(':hero rode the Dragon Knight for :time', { hero: who || translate('Someone'), time: clock(v) }),
  GardenOfTerrorGardenTerrorActivatedWithGardenTerrorDurationSeconds: (v, who, clock) => translate(':hero controlled the Garden Terror for :time', { hero: who || translate('Someone'), time: clock(v) }),
  HauntedMinesGraveGolemSpawnedWithSkullCount: v => translate('Grave Golem spawned (:value skulls)', { value: v }),
  InfernalShrinesInfernalShrineCapturedWithLosingScore: v => translate('Won the shrine (the other team had :value of 40)', { value: v }),
  InfernalShrinesPunisherKilledWithPunisherType: v => translate(':type Punisher ended', { type: PUNISHERS[v] ?? '' }).trim(),
  InfernalShrinesPunisherKilledWithSiegeDamageDone: v => translate('doing :value siege damage', { value: v.toLocaleString('en-US') }),
  InfernalShrinesPunisherKilledWithHeroDamageDone: v => translate('and :value hero damage', { value: v.toLocaleString('en-US') }),
  SkyTempleShotsFiredWithSkyTempleShotsDamage: v => translate('Temple shots did :value damage', { value: v.toLocaleString('en-US') }),
  TombOfTheSpiderQueenSoulEatersSpawnedWithTeamScore: v => translate('Webweavers spawned (:value gems)', { value: v }),
  TowersOfDoomAltarCapturedWithTeamTownsOwned: v => translate('Fired an altar (:value forts held)', { value: v }),
  TowersOfDoomSixTownEventStartWithEventDurationSeconds: (v, who, clock) => translate('Held all six forts for :time', { time: clock(v) }),
  BraxisHoldoutZergRushWithLosingZergStrength: v => translate('Won the zerg wave (the other wave was at :value%)', { value: v }),
  WarheadJunctionNukeLaunch: (v, who) => (who ? translate(':hero launched a nuke', { hero: who }) : translate('Nuke launched')),
  EscapeFromBraxisCheckpoint: v => (v >= 9 ? translate('Victory') : translate('Reached stage :value', { value: v })),
  EscapeFromBraxisDifficulty: v => translate('Difficulty: :level', { level: v === 0 ? translate('Normal') : v === 1 ? translate('Hard') : translate('Other') }),
};

function buildEvents(data, clock) {
  // Hero names in the chosen language, as $heroName does
  const heroName = name => window.gameStrings?.heroes?.[name] ?? name;
  const hero = idx => (data.players[idx] ? heroName(data.players[idx].hero) : '?');
  const team = idx => data.players[idx]?.team ?? 0;
  const side = t => (t === 0 ? translate('Blue') : translate('Red'));
  const names = list => list.map(hero).join(', ');
  const events = [];
  const add = (t, type, color, label, helps = null) => events.push({ t, type, color, label, team: helps });
  const deaths = [...data.deaths].sort((a, b) => a.t - b.t);

  // Kills, first blood
  deaths.forEach((d, i) => {
    const color = teamColor(1 - team(d.v));
    add(d.t, 'kills', color, translate(':killers killed :hero', { killers: names(d.k) || translate('Something'), hero: hero(d.v) }), 1 - team(d.v));
    if (i === 0) add(d.t, 'multikills', color, translate('First blood: :hero died', { hero: hero(d.v) }), 1 - team(d.v));
  });

  // Multi-takedowns: three or more of a hero's takedowns with no more than FIGHT_GAP between them (doubles
  // are in nearly every fight), at the end of the run
  data.players.forEach(p => {
    const times = deaths.filter(d => d.k.includes(p.idx)).map(d => d.t);
    chains(times).forEach(chain => {
      if (chain.length >= 3) {
        const streak = STREAK[chain.length] ?? translate(':count takedowns', { count: chain.length });
        add(chain[chain.length - 1], 'multikills', teamColor(p.team), heroName(p.hero) + ': ' + streak, p.team);
      }
    });
  });

  // Team wipes: 3+ heroes of one team down in one fight, all 5 is an ace
  [0, 1].forEach(t => {
    const times = deaths.filter(d => team(d.v) === t).map(d => d.t);
    chains(times).forEach(chain => {
      if (chain.length >= 5) add(chain[chain.length - 1], 'wipes', teamColor(1 - t), translate('Ace: :team wiped', { team: side(t) }), 1 - t);
      else if (chain.length >= 3) add(chain[chain.length - 1], 'wipes', teamColor(1 - t), translate(':team lost :count heroes in a fight', { team: side(t), count: chain.length }), 1 - t);
    });
  });

  // Structures, with who got the kill when there was one
  data.structures.buildings.forEach(b => {
    const match = STRUCTURE.find(([pattern]) => pattern.test(b.name));
    if (!match) return;
    const label = b.killer >= 0
      ? translate(':team :structure destroyed by :hero', { team: side(b.team), structure: match[1], hero: hero(b.killer) })
      : translate(':team :structure destroyed', { team: side(b.team), structure: match[1] });
    add(b.t, match[2], match[2] === 'structures' ? '#bbbbbb' : '#888888', label, 1 - b.team);
  });

  data.camps.forEach(c => {
    add(c.t, 'camps', '#d98c40', translate(':team took a :camp', { team: side(c.team), camp: CAMPS[c.type] ?? c.type.toLowerCase() }), c.team);
  });

  // Map objectives: the game reports several stats for one moment, so they're joined into one line
  const moments = new Map();
  // Objective types start with the map's name ('InfernalShrines...'), which an unknown type's fallback doesn't need
  const mapPrefix = (data.game_map || '').replace(/[^A-Za-z]/g, '');
  data.objectives.forEach(o => {
    const who = o.p >= 0 ? hero(o.p) : null;
    const known = OBJECTIVES[o.type];
    const text = known
      ? known(o.v, who, clock)
      : humanize(o.type.startsWith(mapPrefix) ? o.type.slice(mapPrefix.length) : o.type) + (o.v >= 0 ? ' ' + o.v.toLocaleString('en-US') : '') + (who ? ' (' + who + ')' : '');
    if (!text) return;
    const key = o.t + ':' + o.team;
    if (!moments.has(key)) moments.set(key, { t: o.t, team: o.team, parts: [] });
    moments.get(key).parts.push(text);
  });
  moments.forEach(m => add(m.t, 'objectives', teamColor(m.team), side(m.team) + ': ' + m.parts.join(', '), m.team));

  data.team_levels.filter(l => TIERS.includes(l.lvl)).forEach(l => {
    add(l.t, 'levels', '#f2b134', translate(':team reached level :level', { team: side(l.team), level: l.lvl }), l.team);
  });

  data.talents.forEach(pick => {
    const level = pick.talent?.level ?? [1, 4, 7, 10, 13, 16, 20][pick.tier];
    const talent = pick.talent ? (pick.talent.localized_name || pick.talent.title) : translate('a talent');
    add(pick.t, 'talents', teamColor(team(pick.p)), translate(':hero took :talent (level :level)', { hero: hero(pick.p), talent, level }), team(pick.p));
  });

  // XP lead swaps, from the periodic team XP totals
  const total = b => b.minion + b.creep + b.structure + b.hero + b.trickle;
  const byTime = new Map();
  data.xp_breakdown.forEach(b => {
    if (!byTime.has(b.t)) byTime.set(b.t, [null, null]);
    byTime.get(b.t)[b.team] = total(b);
  });
  let leader = null;
  [...byTime.entries()].sort((a, b) => a[0] - b[0]).forEach(([t, [blue, red]]) => {
    if (blue === null || red === null || blue === red) return;
    const now = blue > red ? 0 : 1;
    if (leader !== null && now !== leader) {
      add(t, 'xp', teamColor(now), translate(':team took the XP lead (+:xp)', { team: side(now), xp: Math.abs(blue - red).toLocaleString('en-US') }), now);
    }
    leader = now;
  });

  data.globe_points.forEach(([t, p]) => {
    add(t, 'globes', teamColor(team(p)), translate(':hero picked up a regen globe', { hero: hero(p) }), team(p));
  });

  // Leaving in the last few seconds is just the game ending
  data.disconnects.forEach(d => {
    if (d.left >= data.length_s - 10) return;
    add(d.left, 'disconnects', '#b33616', translate(':hero disconnected', { hero: hero(d.p) }));
    if (d.rejoined !== null) add(d.rejoined, 'disconnects', '#008b8b', translate(':hero reconnected (:time later)', { hero: hero(d.p), time: clock(d.rejoined - d.left) }));
  });

  return events.sort((a, b) => a.t - b.t);
}

// Runs of times with no gap bigger than FIGHT_GAP
function chains(times) {
  const out = [];
  times.forEach(t => {
    const last = out[out.length - 1];
    if (last && t - last[last.length - 1] <= FIGHT_GAP) last.push(t);
    else out.push([t]);
  });
  return out;
}

// 'InfernalShrinesPunisherKilledWithSiegeDamageDone' -> 'Infernal shrines punisher killed with siege damage done'
function humanize(type) {
  const words = type.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/([A-Z]+)([A-Z][a-z])/g, '$1 $2').toLowerCase();
  return words.charAt(0).toUpperCase() + words.slice(1);
}


// One game played back on the minimap from its extract doc, with team and player panels.
export default {
  name: 'AnalyticsReplay',
  mixins: [analytics],
  props: {
    replayId: Number,
    urlparameters: { type: Object, default: () => ({}) },
    // The newest analytics version, and what each version added (for the update notice)
    latestExtractV: { type: Number, default: 0 },
    extractVersions: { type: Object, default: () => ({}) },
    // The public sample's game: already prepared, read from the sample files
    sample: Boolean,
    // Match performance: Patreon supporters only; everyone else sees it greyed out
    performanceAllowed: Boolean,
    patreonLinked: Boolean,
    // Without Analytics: whether this account can still start the current stage's free trial
    trialAvailable: Boolean,
    trialStage: String,
    trialDays: { type: Number, default: 7 },
  },
  data() {
    return {
      data: null,
      loading: true,
      showXp: true,
      error: '',
      tracks: markRaw(new Map()),
      walkable: null,
      walkGrid: null,
      mode: 'follow',
      modeOptions: [
        { key: 'follow', label: this.$t('Follow move orders') },
        { key: 'smooth', label: this.$t('Smooth') },
      ],
      t: 0,
      playing: false,
      speed: 4,
      selected: null,
      preparing: false,
      // Set when the free processing allowance is used up
      freeLimit: null,
      updating: false,
      stopWaiting: false,
      eventTypes: EVENT_TYPES.map(({ code, name }) => ({ code, name })),
      // The filter copies defaultValue whenever it changes and emits on every copy, so it gets a fixed
      // starting list; binding shownTypes there makes the two update each other forever
      defaultTypes: EVENT_TYPES.filter(type => type.on).map(type => type.code),
      shownTypes: EVENT_TYPES.filter(type => type.on).map(type => type.code),
      frame: null,
      lastFrame: null,
    };
  },
  async mounted() {
    window.addEventListener('keydown', this.onKey);
    try {
      if (!this.sample) {
        await this.ensureReady();
      }
      const response = await this.$axios.get(this.sample ? '/Analytics/Sample/Match/Single/Data' : '/Analytics/Match/Single/' + this.replayId + '/Data');
      this.data = response.data;
      this.selected = this.data.players.find(p => p.you)?.idx ?? null;
      [this.walkable, this.walkGrid] = await Promise.all([loadWalkable(this.minimap), loadWalkGrid(this.minimap)]);
      this.rebuild();
      // ?t= opens the game a few seconds before that moment (coaching examples link here)
      const start = Number((this.urlparameters || {}).t);
      if (start > 0) {
        this.t = Math.max(0, Math.min(start - 5, this.data.length_s));
      }
    } catch (e) {
      this.error = e.message === 'free limit'
        ? this.$t('Nobody has processed this replay yet, and you have used the :limit free games for this stage. Subscribe on Patreon or link a paid API plan to process more.', { limit: this.freeLimit })
        : e.message === 'could not start'
        ? this.$t('Could not start preparing this replay. Please try again in a minute.')
        : this.preparing
          ? this.$t('This replay is taking longer than usual to prepare. Please try again in a few minutes.')
          : this.$t('Could not load this game. Please try again in a minute.');
    } finally {
      this.loading = false;
    }
    // The section only exists once the replay has loaded
    if (window.location.hash === '#analytic-performance') {
      this.$nextTick(() => document.getElementById('analytic-performance')?.scrollIntoView());
    }
  },
  beforeUnmount() {
    this.stopWaiting = true;
    window.removeEventListener('keydown', this.onKey);
    cancelAnimationFrame(this.frame);
  },
  watch: {
    mode() {
      this.rebuild();
    },
  },
  computed: {
    // What later versions added that this game doesn't have yet
    missing() {
      const v = this.data?.extract_v || 0;
      return Object.keys(this.extractVersions).map(Number).filter(n => n > v && n <= this.latestExtractV).sort((x, y) => x - y).map(n => this.extractVersions[n]);
    },
    minimap() {
      return this.data ? minimapFor(this.data.game_map) : null;
    },
    yourTeam() {
      return this.data.players.find(p => p.you)?.team ?? null;
    },
    selectedPlayer() {
      return this.data.players.find(p => p.idx === this.selected) || null;
    },
    // Everything worth a marker or a feed line, in time order
    events() {
      return buildEvents(this.data, this.clock);
    },
    shownEvents() {
      return this.events.filter(e => this.shownTypes.includes(e.type));
    },
    markers() {
      return this.shownEvents;
    },
    // Whole game seconds, so the feed is rebuilt when the clock passes a second rather than every frame
    second() {
      return Math.floor(this.t);
    },
    feed() {
      return this.shownEvents.filter(e => e.t <= this.second).slice(-60).reverse();
    },
    xpSeries() {
      const total = b => b.minion + b.creep + b.structure + b.hero + b.trickle;
      return [0, 1].map(team => this.data.xp_breakdown.filter(b => b.team === team).map(b => [b.t, total(b)]));
    },
    winningTeam() {
      return this.data.players.find(p => p.winner)?.team ?? 0;
    },
    // Changes once a game minute, so the chart below only redraws then
    currentMinute() {
      return Math.floor(this.t / 60);
    },
    // Per-minute XP lead and level for each team, in the shape the match page's chart takes, up to
    // the current game time; later minutes stay on the axis but empty so the lines grow as it plays
    experience() {
      const byMinute = [{}, {}];
      const total = b => b.minion + b.creep + b.structure + b.hero + b.trickle;
      this.data.xp_breakdown.forEach(b => {
        byMinute[b.team][Math.floor(b.t / 60)] = { xp: total(b), level: b.lvl };
      });
      const minutes = [...new Set(Object.keys(byMinute[0]).concat(Object.keys(byMinute[1])).map(Number))].sort((a, b) => a - b);
      const xp = (team, m) => byMinute[team][m]?.xp ?? 0;
      const upTo = (m, value) => (m <= this.currentMinute ? value : null);
      return {
        x_axis_time: minutes,
        team_one_differences: minutes.map(m => upTo(m, Math.max(0, xp(0, m) - xp(1, m)))),
        team_two_differences: minutes.map(m => upTo(m, Math.max(0, xp(1, m) - xp(0, m)))),
        team_one_level: minutes.map(m => upTo(m, byMinute[0][m]?.level ?? null)),
        team_two_level: minutes.map(m => upTo(m, byMinute[1][m]?.level ?? null)),
      };
    },
    xpLead() {
      const at = this.xpSeries.map(series => {
        let value = 0;
        series.forEach(([t, xp]) => {
          if (t <= this.t) value = xp;
        });
        return value;
      });
      const lead = at[0] - at[1];
      if (lead === 0) return this.$t('even');
      return this.$t(':team ahead by :xp', { team: lead > 0 ? this.$t('Blue') : this.$t('Red'), xp: Math.abs(lead).toLocaleString('en-US') });
    },
  },
  methods: {
    teamColor,
    // A game nobody has processed yet: start it, then wait until it's parsed and loaded
    // Reprocess at the newest version, wait for it, then load the game again
    async updateGame() {
      const url = '/Analytics/Match/Single/' + this.replayId;
      this.updating = true;
      try {
        await this.$axios.post(url + '/Update');
        const giveUp = Date.now() + 5 * 60 * 1000;
        while (!this.stopWaiting && Date.now() < giveUp) {
          await new Promise(resolve => setTimeout(resolve, 3000));
          try {
            if ((await this.$axios.get(url + '/Status')).data.current) {
              this.data = (await this.$axios.get(url + '/Data')).data;
              this.rebuild();
              return;
            }
          } catch (e) {
            // Retried on the next check
          }
        }
        this.error = this.$t('Updating this game is taking longer than usual. Please try again in a few minutes.');
      } catch (e) {
        this.error = this.$t('Could not start updating this game. Please try again in a minute.');
      } finally {
        this.updating = false;
      }
    },
    async ensureReady() {
      const url = '/Analytics/Match/Single/' + this.replayId;
      if ((await this.$axios.get(url + '/Status')).data.ready) return;
      this.preparing = true;
      let response;
      try {
        response = await this.$axios.post(url + '/Process');
      } catch (e) {
        throw new Error('could not start');
      }
      if (response.data.limit_reached) {
        this.freeLimit = response.data.limit;
        throw new Error('free limit');
      }
      const giveUp = Date.now() + 5 * 60 * 1000;
      while (!this.stopWaiting) {
        await new Promise(resolve => setTimeout(resolve, 3000));
        try {
          if ((await this.$axios.get(url + '/Status')).data.ready) {
            this.preparing = false;
            return;
          }
        } catch (e) {
          // A failed check (a blip, a server restart) is retried on the next one
        }
        if (Date.now() > giveUp) throw new Error('timed out');
      }
    },
    rebuild() {
      if (!this.data) return;
      const shortcutExits = (this.minimap && MAP_SHORTCUT_EXITS[this.minimap.slug]) || [];
      const regionOf = (this.minimap && MAP_REGIONS[this.minimap.slug]) || null;
      this.tracks = markRaw(buildTracks(this.data, { mode: this.mode, walkable: this.walkable, walkGrid: this.walkGrid, shortcutExits, regionOf }));
    },
    toggle() {
      this.playing = !this.playing;
      if (this.playing) {
        if (this.t >= this.data.length_s) this.t = 0;
        this.lastFrame = null;
        this.frame = requestAnimationFrame(this.tick);
      } else {
        cancelAnimationFrame(this.frame);
      }
    },
    tick(now) {
      if (!this.playing) return;
      if (this.lastFrame !== null) {
        this.t = Math.min(this.data.length_s, this.t + (now - this.lastFrame) / 1000 * this.speed);
      }
      this.lastFrame = now;
      if (this.t >= this.data.length_s) {
        this.playing = false;
        return;
      }
      this.frame = requestAnimationFrame(this.tick);
    },
    seek(value) {
      this.t = Math.max(0, Math.min(this.data.length_s, value));
    },
    onKey(e) {
      if (!this.data || ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
      if (e.code === 'Space') {
        e.preventDefault();
        this.toggle();
      } else if (e.code === 'ArrowLeft') {
        this.seek(this.t - 5);
      } else if (e.code === 'ArrowRight') {
        this.seek(this.t + 5);
      }
    },
    playersOn(team) {
      return this.data.players.filter(p => p.team === team);
    },
    aliveAt(idx) {
      return positionAt(this.tracks.get(idx), this.t) !== null;
    },
    levelAt(team) {
      let level = 1;
      this.data.team_levels.forEach(l => {
        if (l.team === team && l.t <= this.t && l.lvl > level) level = l.lvl;
      });
      return level;
    },
    killsAt(team) {
      return this.data.deaths.filter(d => d.t <= this.t && this.data.players[d.v]?.team !== team).length;
    },
    takedownsAt(idx) {
      return this.data.deaths.filter(d => d.t <= this.t && d.k.includes(idx)).length;
    },
    deathsAt(idx) {
      return this.data.deaths.filter(d => d.t <= this.t && d.v === idx).length;
    },
    talentsAt(idx) {
      return this.data.talents.filter(talent => talent.p === idx && talent.t <= this.t);
    },
    globesAt(idx) {
      return this.data.globe_points.filter(g => g[1] === idx && g[0] <= this.t).length;
    },
    disconnectedAt(idx) {
      return this.data.disconnects.some(d => d.p === idx && d.left <= this.t && (d.rejoined === null || d.rejoined > this.t));
    },
  },
};
</script>
