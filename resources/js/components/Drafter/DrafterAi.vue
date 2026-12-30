<template>
  <div>
    <!-- Before the draft: the map, who bans first and your rank, then Start -->
    <div v-if="!started" data-testid="draft-setup" class="max-w-[60rem] mx-auto px-4 md:px-8 pb-6 pt-28 md:pt-2 flex flex-col items-center gap-6">
      <div class="flex flex-col items-center gap-2 text-center">
        <h1 class="text-4xl md:text-6xl font-bold">{{ $t('Drafter') }}</h1>
        <p class="text-subtext md:text-lg">{{ $t('Set up the draft, then get a suggestion at every ban and pick.') }}</p>
      </div>

      <div class="w-full bg-surface rounded-panel p-5 md:p-8 flex flex-col gap-8">
        <section class="flex flex-col items-center gap-4">
          <h2 :class="setupHeading"><i class="fas fa-map text-lteal" aria-hidden="true"></i>{{ $t('Map') }}</h2>
          <div class="w-full grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
            <button v-for="map in aiMaps" :key="map.code" type="button" data-testid="ai-map" :data-map="map.code" :aria-pressed="aiMap === map.code"
              :class="['group relative h-16 sm:h-24 rounded-control overflow-hidden bg-surface-1 border-2 transition-all flex items-end justify-center p-2 text-center', aiMap === map.code ? 'border-lteal shadow-[0_0_1rem_rgba(0,196,190,0.45)]' : 'border-transparent hover:border-gray-medium']"
              @click="setAiMap(map.code)">
              <span :class="['absolute inset-0 bg-cover bg-center transition-opacity', aiMap === map.code ? 'opacity-100' : aiMap ? 'opacity-35 group-hover:opacity-80' : 'opacity-70 group-hover:opacity-100']" :style="mapArt(map.code)"></span>
              <span class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/20 to-transparent"></span>
              <span v-if="aiMap === map.code" class="absolute top-1.5 right-1.5 w-5 h-5 rounded-full bg-lteal text-surface flex items-center justify-center text-2xs"><i class="fas fa-check" aria-hidden="true"></i></span>
              <span class="relative text-sm font-semibold leading-tight">{{ map.label || map.name }}</span>
            </button>
          </div>
        </section>

        <div class="grid md:grid-cols-2 gap-8">
          <section class="flex flex-col items-center gap-4">
            <h2 :class="setupHeading"><i class="fas fa-shield-halved text-lteal" aria-hidden="true"></i>{{ $t('Who bans first?') }}</h2>
            <div class="w-full grid grid-cols-2 gap-2.5">
              <button v-for="side in sideChoices" :key="side.key" type="button" :aria-pressed="firstPickTeam === side.key" :class="choiceClass(firstPickTeam === side.key)" @click="firstPickTeam = side.key">
                <i :class="['text-xl', side.icon, firstPickTeam === side.key ? (side.key === 'team1' ? 'text-lteal' : 'text-lred') : '']" aria-hidden="true"></i>{{ $t(side.text) }}
              </button>
            </div>
          </section>
          <section class="flex flex-col items-center gap-4">
            <h2 :class="setupHeading"><i class="fas fa-award text-lteal" aria-hidden="true"></i>{{ $t('Your rank') }}</h2>
            <div class="w-full grid grid-cols-3 gap-2.5">
              <button v-for="tier in skillChoices" :key="tier.key" type="button" :aria-pressed="skill === tier.key" :class="choiceClass(skill === tier.key)" @click="skill = tier.key">
                <span class="flex -space-x-2"><img v-for="image in tier.images" :key="image" :src="'/images/ranks/' + image + '.png'" alt="" class="w-9 h-9 object-contain"></span>
                <span class="text-xs sm:text-sm leading-tight">{{ $t(tier.text) }}</span>
              </button>
            </div>
          </section>
        </div>


        <section class="flex flex-col items-center gap-4">
          <h2 :class="setupHeading"><i class="fas fa-users text-lteal" aria-hidden="true"></i>{{ $t('Your team') }}<span class="font-normal normal-case tracking-normal text-subtext">{{ $t('optional') }}</span></h2>
          <p class="text-sm text-subtext text-center max-w-[44rem]">{{ $t('Type a name or a BattleTag. We look it up as you type and the suggestions then favour the heroes each player wins on.') }}</p>
          <div class="w-full grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-x-2.5 gap-y-3 items-start">
            <draft-player-slot v-for="(name, index) in allies" :key="index" v-model="allies[index]" :status="lobby.slots['a' + index]" :detail="accountDetail" testid="setup-ally" :class="lobby.slots['a' + index].kind === 'unselected' ? 'col-span-full' : ''"
              :label="index === 0 ? $t('You') : $t('Teammate :number', { number: index + 1 })" :placeholder="$t('Name or Name#1234')" @choose="choosePlayer('a' + index, $event)"></draft-player-slot>
          </div>
          <span v-if="matchError" class="text-sm text-lred">{{ matchError }}</span>
        </section>

        <div class="flex flex-col items-center gap-2 max-sm:sticky max-sm:bottom-3 z-10">
          <button type="button" data-testid="draft-start" :disabled="!aiMap"
            class="h-14 w-full sm:w-80 rounded-control max-sm:shadow-[0_0.5rem_1.5rem_rgba(0,0,0,0.6)] bg-teal hover:bg-lteal disabled:bg-surface-3 disabled:text-subtext disabled:cursor-not-allowed transition-colors text-lg font-bold text-white flex items-center justify-center gap-3"
            @click="startDraft"><i class="fas fa-play text-sm" aria-hidden="true"></i>{{ $t('Start draft') }}</button>
          <span :class="['text-sm text-subtext', { invisible: aiMap }]">{{ $t('Choose the map to start.') }}</span>
        </div>
      </div>
    </div>

    <!-- The draft: the step to take and the score, then your team, the suggestions over the hero board, and the enemy -->
    <div v-else class="max-w-[110rem] mx-auto px-4 md:px-8 pb-6 pt-28 md:pt-2 flex flex-col gap-4">
      <div data-testid="ai-panel" class="bg-surface rounded-panel px-4 md:px-6 py-4 flex flex-col gap-3">
        <div class="grid grid-cols-[1fr_auto] md:grid-cols-[1fr_auto_1fr] items-center gap-x-4 gap-y-2">
          <span class="flex items-center gap-x-4 gap-y-1 flex-wrap text-sm text-subtext min-w-0">
            <span class="flex items-center gap-2 min-w-0"><i class="fas fa-map" aria-hidden="true"></i><span class="truncate">{{ aiMapLabel }}</span></span>
          </span>
          <div class="max-md:order-last max-md:col-span-2 flex flex-col items-center gap-1 text-center">
            <span v-if="!draftComplete" :class="['inline-flex items-center gap-2 rounded-full px-3 py-0.5 text-xs font-bold uppercase tracking-wider', currentTeam === 'team1' ? 'bg-teal/25 text-lteal' : 'bg-red/25 text-lred']">
              <i :class="isBanStep ? 'fas fa-ban' : 'fas fa-user-plus'" aria-hidden="true"></i>{{ turnLabel }} · {{ currentPick + 1 }}/{{ pickOrder.length }}
            </span>
            <span class="text-2xl md:text-3xl font-bold leading-tight" role="heading" aria-level="1">{{ panelTitle }}</span>
          </div>
          <div class="flex items-center justify-end gap-2">
            <button v-if="isBanStep" type="button" :class="quietButton" @click="skipBan"><i class="fas fa-forward" aria-hidden="true"></i><span>{{ $t('No Ban') }}</span></button>
            <button type="button" :class="quietButton" :disabled="!draftStarted" @click="undo"><i class="fas fa-rotate-left" aria-hidden="true"></i><span>{{ $t('Undo') }}</span></button>
            <button v-if="!draftComplete" type="button" :class="quietButton" @click="newDraft"><i class="fas fa-plus" aria-hidden="true"></i><span>{{ $t('New draft') }}</span></button>
          </div>
        </div>
        <!-- Your team against the enemy as the draft stands -->
        <div :class="['grid grid-cols-2 sm:grid-cols-[1fr_auto_1fr] items-end gap-x-3 gap-y-1 -mb-2 transition-opacity', aiYourChance === null ? 'opacity-0' : '']">
          <span class="max-sm:col-span-2 sm:order-2 text-xs text-subtext text-center">{{ draftComplete ? $t('Estimated win chance') : $t('Estimated win chance now') }}</span>
          <span class="sm:order-1 text-2xs font-bold uppercase tracking-wider text-lteal whitespace-nowrap">{{ $t('Your team') }}</span>
          <span class="sm:order-3 text-2xs font-bold uppercase tracking-wider text-lred text-right whitespace-nowrap">{{ $t('Enemy team') }}</span>
        </div>
        <div data-testid="ai-meter" :class="['flex items-center gap-3 transition-opacity', aiYourChance === null ? 'opacity-0' : '']">
          <span class="w-16 text-xl font-bold tabular-nums text-lteal">{{ meterYou }}%</span>
          <span class="flex flex-1 gap-1">
            <span class="h-2 rounded-full bg-teal transition-[width] duration-500" :style="{ width: meterYou + '%' }"></span>
            <span class="h-2 rounded-full bg-red flex-1"></span>
          </span>
          <span class="w-16 text-right text-xl font-bold tabular-nums text-lred">{{ meterEnemy }}%</span>
        </div>
        <!-- Both teams at a glance where the full columns sit below the board -->
        <div class="xl:hidden grid sm:grid-cols-2 gap-x-6 gap-y-2" data-testid="team-strip">
          <div v-for="team in ['team1', 'team2']" :key="team" class="flex items-center gap-1.5 min-w-0">
            <a :href="'#draft-' + team" :class="['w-12 shrink-0 text-2xs font-bold uppercase tracking-wider', team === 'team1' ? 'text-lteal' : 'text-lred']" @click.prevent="showTeam(team)">{{ team === 'team1' ? $t('You') : $t('Enemy') }}</a>
            <button v-for="pick in [1, 2, 3, 4, 5]" :key="pick" type="button" :aria-label="(team === 'team1' ? $t('Your team') : $t('Enemy team')) + ': ' + (slotHero(team + '-pick' + pick) ? $heroName(slotHero(team + '-pick' + pick)) : $t('Pick :number', { number: pick }))" @click="showTeam(team)"
              :class="['w-8 h-8 rounded-full cursor-pointer shrink-0 bg-cover bg-center border-2', slotHero(team + '-pick' + pick) ? (team === 'team1' ? 'border-teal' : 'border-red') : isActive(team + '-pick' + pick) ? (team === 'team1' ? 'border-lteal bg-teal/25' : 'border-lred bg-red/25') : 'border-transparent bg-surface-1']" :style="slotStyle(team + '-pick' + pick)"></button>
            <span class="ml-auto flex items-center gap-1">
              <span v-for="ban in [1, 2, 3]" :key="ban" :title="slotHero(team + '-ban' + ban) ? $heroName(slotHero(team + '-ban' + ban)) : null"
                :class="['relative w-6 h-6 rounded-full shrink-0 flex items-center justify-center text-[0.6rem] text-subtext', isActive(team + '-ban' + ban) ? (team === 'team1' ? 'ring-2 ring-lteal bg-teal/25' : 'ring-2 ring-lred bg-red/25') : 'bg-surface-1']">
                <template v-if="slotHero(team + '-ban' + ban)">
                  <span class="absolute inset-0 rounded-full bg-cover bg-center opacity-60 grayscale" :style="slotStyle(team + '-ban' + ban)"></span>
                  <span :class="['absolute inset-0 rounded-full', team === 'team1' ? 'ban-strike-teal' : 'ban-strike-red']"></span>
                </template>
                <i v-else class="fas fa-ban" aria-hidden="true"></i>
              </span>
            </span>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-[20rem_minmax(0,1fr)_20rem] gap-4 items-start">
        <div v-for="team in ['team1', 'team2']" :key="team" :id="'draft-' + team" :class="['scroll-mt-24 bg-surface rounded-panel p-2.5 sm:p-4 flex flex-col items-stretch gap-4 min-w-0 border-t-4', team === 'team1' ? 'xl:order-1 border-teal' : 'xl:order-3 border-red']">
          <h2 class="text-lg font-bold text-center truncate">{{ team === 'team1' ? $t('Your team') : $t('Enemy team') }}</h2>
          <!-- The three bans -->
          <div class="flex justify-center gap-2.5">
            <span v-for="ban in [1, 2, 3]" :key="ban" :title="slotHero(team + '-ban' + ban) ? $heroName(slotHero(team + '-ban' + ban)) : slotTaken(team + '-ban' + ban) ? $t('No Ban') : $t('Ban :number', { number: ban })"
              :class="['relative w-11 h-11 rounded-full flex items-center justify-center text-sm', slotHero(team + '-ban' + ban) ? '' : isActive(team + '-ban' + ban) ? (team === 'team1' ? 'bg-teal/25 text-lteal ring-2 ring-lteal draft-pulse-teal' : 'bg-red/25 text-lred ring-2 ring-lred draft-pulse-red') : 'bg-surface-1 text-subtext']">
              <template v-if="slotHero(team + '-ban' + ban)">
                <span class="absolute inset-0 rounded-full bg-cover bg-center opacity-60 grayscale" :style="slotStyle(team + '-ban' + ban)"></span>
                <span :class="['absolute inset-0 rounded-full', team === 'team1' ? 'ban-strike-teal' : 'ban-strike-red']"></span>
              </template>
              <i v-else class="fas fa-ban" aria-hidden="true"></i>
            </span>
          </div>
          <div class="flex flex-col gap-2">
            <div v-for="pick in [1, 2, 3, 4, 5]" :key="pick"
              :class="['min-h-16 py-2 rounded-control px-2.5 sm:px-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 min-w-0 border-2 transition-colors', isActive(team + '-pick' + pick) ? (team === 'team1' ? 'border-lteal bg-teal/15 draft-pulse-teal' : 'border-lred bg-red/15 draft-pulse-red') : 'border-transparent bg-surface-1']">
              <template v-if="slotHero(team + '-pick' + pick)">
                <span :class="['w-11 h-11 shrink-0 rounded-full bg-cover bg-center border-2', team === 'team1' ? 'border-teal' : 'border-red']" :style="slotStyle(team + '-pick' + pick)"></span>
                <span class="flex-1 flex flex-col min-w-0 leading-tight">
                  <span class="font-semibold truncate">{{ $heroName(slotHero(team + '-pick' + pick)) }}</span>
                  <span class="flex items-center gap-1.5 text-sm text-subtext min-w-0"><img :src="roleIcon(slotHero(team + '-pick' + pick).new_role)" alt="" class="w-4 h-5 object-contain shrink-0"><span class="truncate">{{ $t(slotHero(team + '-pick' + pick).new_role) }}</span></span>
                </span>
                <!-- Who is on this hero: the best fit until the visitor says -->
                <label v-if="teamPlayers(team).length" class="basis-full flex items-center gap-2 h-8 -mb-0.5 rounded bg-surface-3/60 px-2 text-xs min-w-0">
                  <i :class="['fas shrink-0', pins[slotHero(team + '-pick' + pick).id] ? 'fa-thumbtack text-lteal' : 'fa-user text-subtext']" :title="pins[slotHero(team + '-pick' + pick).id] ? $t('Assigned by you') : null" aria-hidden="true"></i>
                  <select data-testid="slot-player" :value="pinValue(team, slotHero(team + '-pick' + pick).id)" :aria-label="$t('Who plays this hero?')" :title="$t('Who plays this hero?')" :class="['min-w-0 flex-1 bg-transparent truncate cursor-pointer outline-none', pins[slotHero(team + '-pick' + pick).id] ? 'text-white' : 'text-subtext']"
                    @change="pinPlayer(slotHero(team + '-pick' + pick).id, $event.target.value)">
                    <option value="">{{ guessLabel(slotHero(team + '-pick' + pick).id) }}</option>
                    <option v-for="player in teamPlayers(team)" :key="player.id" :value="player.id">{{ player.label }}</option>
                  </select>
                </label>
              </template>
              <template v-else>
                <span :class="['w-11 h-11 shrink-0 rounded-full flex items-center justify-center font-bold', isActive(team + '-pick' + pick) ? (team === 'team1' ? 'bg-teal/30 text-lteal' : 'bg-red/30 text-lred') : 'bg-surface-3 text-subtext']">{{ pick }}</span>
                <span :class="['text-sm truncate', isActive(team + '-pick' + pick) ? (team === 'team1' ? 'text-lteal font-semibold' : 'text-lred font-semibold') : 'text-subtext']">{{ isActive(team + '-pick' + pick) ? $t('Picking now...') : $t('Pick :number', { number: pick }) }}</span>
              </template>
            </div>
          </div>
        </div>

        <div class="sm:col-span-2 xl:col-span-1 max-xl:order-first xl:order-2 flex flex-col gap-4 min-w-0">
          <div v-if="draftComplete" class="bg-surface rounded-panel p-8 flex flex-col items-center gap-4 text-center">
            <i class="fas fa-flag-checkered text-4xl text-lteal" aria-hidden="true"></i>
            <template v-if="aiYourChance !== null">
              <span class="text-5xl font-bold tabular-nums text-lteal">{{ meterYou }}%</span>
              <span class="text-subtext">{{ $t('Estimated win chance for your team') }}</span>
            </template>
            <span v-else class="text-subtext">{{ $t('Every ban and pick is in.') }}</span>
            <custom-button :text="'Start a new draft'" :alt="'Start a new draft'" color="teal" :ignoreclick="true" @click="newDraft"></custom-button>
          </div>
          <template v-if="!draftComplete">
            <!-- One ranked list. Your turns: the heroes to take, best first. The other team's: what they're likely to take -->
            <div class="bg-surface rounded-panel p-4 md:p-5 flex flex-col gap-3">
              <div class="flex items-baseline justify-between gap-4 px-1">
                <h2 class="flex items-center gap-2.5 font-bold"><i :class="[currentTeam === 'team1' ? 'fas fa-wand-magic-sparkles text-lteal' : 'fas fa-eye text-lred']" aria-hidden="true"></i>{{ listTitle }}</h2>
                <span v-if="!aiError" class="text-xs font-semibold uppercase tracking-wider text-subtext">{{ listColumn }}</span>
              </div>
              <div v-if="aiError" class="flex flex-col items-center gap-3 text-center py-4" data-testid="ai-error">
                <i class="fas fa-triangle-exclamation text-2xl text-lred" aria-hidden="true"></i>
                <span class="text-sm">{{ aiError }}. {{ $t('You can still record bans and picks below.') }}</span>
                <button type="button" :class="quietButton" @click="retryAi"><i class="fas fa-rotate-left" aria-hidden="true"></i>{{ $t('Try again') }}</button>
              </div>
              <!-- Placeholders in the list's shape while it loads, so the board doesn't jump -->
              <div v-else-if="!aiReady" class="flex flex-col gap-1.5" aria-busy="true">
                <div v-for="n in listSize" :key="n" class="h-[3.25rem] rounded-control bg-surface-1 animate-pulse"></div>
              </div>
              <div v-else class="flex flex-col gap-1.5">
                <button v-for="row in panelRows" :key="row.hero.id" type="button" data-testid="ai-row" :data-hero="row.hero.short_name"
                  :title="rowTitle(row.hero)"
                  :class="['group flex items-center gap-3 h-[3.25rem] rounded-control px-3 text-left min-w-0 transition-colors border', row.best ? 'bg-teal/15 border-teal hover:bg-teal/25' : 'bg-surface-1 border-transparent hover:bg-surface-3']"
                  @click="pickHero(row.hero, 'list')">
                  <span :class="['w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold tabular-nums shrink-0', row.best ? 'bg-teal text-white' : 'bg-surface-3 text-subtext']">{{ row.place }}</span>
                  <img :src="'/images/heroes/' + row.hero.short_name + '.png'" alt="" class="w-10 h-10 rounded-full object-cover shrink-0">
                  <span class="font-semibold truncate">{{ $heroName(row.hero) }}</span>
                  <span class="flex items-center gap-1.5 text-sm text-subtext min-w-0 max-sm:hidden"><img :src="roleIcon(row.hero.new_role)" alt="" class="w-4 h-5 object-contain shrink-0"><span class="truncate">{{ $t(row.hero.new_role) }}</span></span>
                  <span v-if="row.note" class="hidden lg:flex items-center gap-1.5 rounded-full bg-surface-3 px-2.5 py-0.5 text-xs whitespace-nowrap min-w-0" :title="row.note.title">
                    <i class="fas fa-user text-subtext" aria-hidden="true"></i><span class="truncate">{{ row.note.player }}</span><span :class="['font-bold tabular-nums', row.note.points > 0 ? 'text-lteal' : 'text-lred']">{{ row.note.text }}</span>
                  </span>
                  <span class="ml-auto flex items-center gap-3 shrink-0">
                    <span class="w-16 text-right text-lg font-bold tabular-nums">{{ row.main }}</span>
                    <span v-if="currentTeam === 'team1'" :class="['w-14 h-8 rounded flex items-center justify-center text-xs font-bold uppercase tracking-wide opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 transition-opacity max-md:hidden', isBanStep ? 'bg-red text-white' : 'bg-teal text-white']">{{ isBanStep ? $t('Ban') : $t('Pick') }}</span>
                  </span>
                </button>
              </div>
              <span v-if="!aiError" class="text-xs text-subtext text-center">{{ panelHint }}</span>
            </div>
          </template>

            <!-- Who is playing: names from the draft screen, looked up as they are typed so the suggestions fit them -->
            <div data-testid="players" class="bg-surface rounded-panel flex flex-col min-w-0">
              <button type="button" class="flex items-center gap-3 px-5 h-14 text-left min-w-0" :aria-expanded="playersOpen" data-testid="players-toggle" @click="playersOpen = !playersOpen">
                <i class="fas fa-users text-lteal" aria-hidden="true"></i>
                <span class="font-bold">{{ $t('Players') }}</span>
                <span :class="['text-sm truncate', lobby.count ? 'text-lteal' : 'text-subtext']">{{ playersSummary }}</span>
                <i :class="['fas ml-auto text-subtext text-sm', playersOpen ? 'fa-chevron-up' : 'fa-chevron-down']" aria-hidden="true"></i>
              </button>
              <div v-if="playersOpen" class="px-4 md:px-5 pb-5 flex flex-col gap-4">
                <p class="text-sm text-subtext px-1">{{ $t('Type the names you see in the draft. A bare name is a best guess by region, rank and recent play, so check the account shown.') }}</p>
                <label class="flex items-center gap-2 text-sm text-subtext px-1">
                  {{ $t('Region') }}
                  <select v-model="playerRegion" class="h-9 rounded-control bg-surface-1 border border-transparent px-2 text-sm text-white">
                    <option value="">{{ $t('From your team') }}</option>
                    <option v-for="region in regionChoices" :key="region.key" :value="region.key">{{ region.text }}</option>
                  </select>
                </label>
                <span v-if="matchError" class="text-sm text-lred px-1">{{ matchError }}</span>
                <div class="grid md:grid-cols-2 gap-x-6 gap-y-4">
                  <div v-for="side in playerSides" :key="side.key" class="flex flex-col gap-2 min-w-0">
                    <span :class="['flex items-center gap-2 text-xs font-bold uppercase tracking-wider', side.key === 'a' ? 'text-lteal' : 'text-lred']"><i :class="side.key === 'a' ? 'fas fa-shield-halved' : 'fas fa-skull'" aria-hidden="true"></i>{{ $t(side.text) }}</span>
                    <draft-player-slot v-for="(name, index) in side.names" :key="index" v-model="side.names[index]" :status="lobby.slots[side.key + index]" :detail="accountDetail" :testid="'player-' + side.key + index"
                      :aria-label="$t(side.text) + ' ' + (index + 1)" :placeholder="$t('Name or Name#1234')" @choose="choosePlayer(side.key + index, $event)"></draft-player-slot>
                  </div>
                </div>
              </div>
            </div>

            <hero-board v-if="!draftComplete" ref="board" :heroes="boardHeroes" :pick-text="isBanStep ? 'Ban' : 'Pick'" @pick="pickHero"></hero-board>

        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { markRaw } from 'vue';
import { isModelMap, tierFromRankNames, TIER_RANKS } from '../../draft-ai/options';
import { resolveLobby, toResults } from '../../draft-ai/personal/lobby';
import { draftCoefs, REGION_NAMES } from '../../draft-ai/personal/card';

// The search and its models load with the page's first idle moment
const loadDraftAi = () => import('../../draft-ai/drafter');
// The loaded module, for the page's own sums (win chance with skill, who plays what)
let draftAi = null;

const TEAM_KEY = 'drafter-team';

function newId() {
  if (window.crypto?.randomUUID) return window.crypto.randomUUID();
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = Math.random() * 16 | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

const round4 = value => Math.round(value * 10000) / 10000;

const PICK_ORDER_TEAM1_FIRST = [
  'team1-ban1', 'team2-ban1', 'team1-ban2', 'team2-ban2',
  'team1-pick1', 'team2-pick1', 'team2-pick2', 'team1-pick2', 'team1-pick3',
  'team2-ban3', 'team1-ban3',
  'team2-pick3', 'team2-pick4', 'team1-pick4', 'team1-pick5', 'team2-pick5',
];
const PICK_ORDER_TEAM2_FIRST = PICK_ORDER_TEAM1_FIRST.map(slot => slot.startsWith('team1') ? slot.replace('team1', 'team2') : slot.replace('team2', 'team1'));

const CHO = 11;
const GALL = 18;

export default {
  name: 'DrafterAi',
  props: {
    heroes: {
      type: Array,
      required: true,
    },
    filters: {
      type: Object,
      required: true,
    },
    // The draft a link or a reload opens on, in the HP Draft Value drafter's own parameters
    urlparameters: Object,
    // config/drafter.php log_decisions
    logDecisions: {
      type: Boolean,
      default: false,
    },
  },
  data() {
    return {
      // The setup screen shows until Start draft
      started: false,
      // The AI's skill tier: low, mid or high
      skill: 'mid',
      // team1 is your team, team2 the enemy; this is whichever bans and picks first
      firstPickTeam: 'team1',
      picks: [],

      // The players: typed names, the last match of them, and the visitor's own choices among candidates
      allies: ['', '', '', '', ''],
      enemies: ['', '', '', '', ''],
      playerRegion: '',
      matchSnap: null,
      matchPicked: {},
      // Hero id -> the player id the visitor put on it
      pins: {},
      matching: false,
      playersOpen: false,
      matchTimer: null,
      matchSeq: 0,
      matchError: null,

      // AI: off until the page mounts, then loading, searching, ready or error
      aiStatus: 'off',
      aiError: null,
      // The search for the current position, tagged with the position it was run for
      aiResult: null,
      aiMap: null,
      aiFinal: null,
      aiModelVersion: null,
      aiInFlight: false,
      loggedComplete: null,
      aiPending: false,
      // Ids for the decision log
      sessionId: null,
      draftId: null,
    };
  },
  created() {
    this.sessionId = newId();
    this.draftId = newId();
    try {
      const saved = JSON.parse(localStorage.getItem(TEAM_KEY) || '[]');
      if (Array.isArray(saved)) this.allies = this.allies.map((_, index) => (typeof saved[index] === 'string' ? saved[index].slice(0, 19) : ''));
    } catch (error) { /* nothing saved */ }

    if (this.urlparameters) {
      this.setURLParameters();
    }
  },
  mounted() {
    this.startAi();
  },
  watch: {
    allies: {
      deep: true,
      handler(names) {
        try { localStorage.setItem(TEAM_KEY, JSON.stringify(names)); } catch (error) { /* private mode */ }
        this.matchSoon();
      },
    },
    enemies: { deep: true, handler() { this.matchSoon(); } },
    playerRegion() { this.matchSoon(0); },
    queryString(query) {
      history.replaceState(null, null, location.pathname + query);
    },
    aiPositionKey() {
      if (!this.draftComplete) this.aiFinal = null;
      this.runAi();
    },
  },
  computed: {
    // The draft in the address, written as the HP Draft Value drafter writes it: a reload, Back or a shared link opens
    // the same draft, on either drafter. A Cho'gall half filled in automatically isn't written; it comes back with the
    // half that brought it. Player names are never written
    queryString() {
      if (!this.started) return '';
      const params = [
        ['game_map', this.aiMap],
        ['league_tier', TIER_RANKS[this.skill]],
        ['first', this.firstPickTeam === 'team2' ? 'enemy' : null],
        ['draft', this.draftNames],
      ];
      return '?' + params
        .filter(([, value]) => value !== null && value !== undefined && !(Array.isArray(value) && !value.length))
        .map(([key, value]) => key + '=' + encodeURIComponent(Array.isArray(value) ? value.join(',') : value).replace(/%2C/g, ','))
        .join('&');
    },
    draftNames() {
      return this.picks.filter(pick => !pick.auto).map(pick => pick.heroId === null ? '-' : this.heroesById[pick.heroId]?.short_name);
    },
    hasDoublePick() {
      const nextSlot = this.pickOrder[this.currentPick + 1];
      return !this.isBanStep && (nextSlot?.startsWith(`${this.currentTeam}-pick`) ?? false);
    },
    pickOrder() {
      return this.firstPickTeam === 'team1' ? PICK_ORDER_TEAM1_FIRST : PICK_ORDER_TEAM2_FIRST;
    },
    currentTeam() {
      return (this.pickOrder[this.currentPick] || '').startsWith('team1') ? 'team1' : 'team2';
    },
    currentPick() {
      return this.picks.length;
    },
    draftStarted() {
      return this.picks.length > 0;
    },
    draftComplete() {
      return this.currentPick >= this.pickOrder.length;
    },
    isBanStep() {
      return this.pickOrder[this.currentPick]?.includes('-ban') ?? false;
    },
    pickedIds() {
      return this.picks.map(pick => pick.heroId).filter(heroId => heroId !== null);
    },
    heroesById() {
      return Object.fromEntries(this.heroes.map(hero => [hero.id, hero]));
    },
    sideChoices() {
      return [{ key: 'team1', text: 'Your team', icon: 'fas fa-shield-halved' }, { key: 'team2', text: 'Enemy team', icon: 'fas fa-skull' }];
    },
    skillChoices() {
      return [
        { key: 'low', text: 'Bronze / Silver', images: ['bronze_3', 'silver_3'] },
        { key: 'mid', text: 'Gold / Platinum', images: ['gold_3', 'platinum_3'] },
        { key: 'high', text: 'Diamond / Master', images: ['diamond_3', 'master'] },
      ];
    },
    playersSummary() {
      const waiting = Object.values(this.lobby.slots).filter(slot => slot.kind === 'unselected').length;
      if (waiting) return this.$t(':count to confirm', { count: waiting });
      if (this.lobby.count) return this.lobby.count === 1 ? this.$t('1 player matched') : this.$t(':count players matched', { count: this.lobby.count });
      return this.$t('Add players');
    },
    playerSides() {
      return [{ key: 'a', text: 'Your team', names: this.allies }, { key: 'e', text: 'Enemy team', names: this.enemies }];
    },
    regionChoices() {
      return Object.entries(REGION_NAMES).map(([key, text]) => ({ key, text }));
    },
    // Each slot against the last match, and the players that count
    lobby() {
      return resolveLobby(this.matchSnap, this.allies, this.enemies, this.playerRegion, this.matchPicked);
    },
    personal() {
      if (!this.lobby.count) return null;
      // A pin counts while its hero is picked by the team its player is on
      const fixedFor = (team, players) => {
        const fixed = {};
        this.picks.forEach((pick, index) => {
          const slot = this.pickOrder[index];
          const playerId = pick.heroId === null ? undefined : this.pins[pick.heroId];
          if (playerId && slot.startsWith(team + '-pick') && players.some(player => player.id === playerId)) fixed[this.heroesById[pick.heroId].name] = playerId;
        });
        return fixed;
      };
      return markRaw({ ours: this.lobby.ours, theirs: this.lobby.theirs, coefs: draftCoefs(), fixed: fixedFor('team1', this.lobby.ours), fixedTheirs: fixedFor('team2', this.lobby.theirs) });
    },
    // Picked hero id -> the id of the matched player on it
    whoPlays() {
      return this.personal && draftAi && this.aiStatus !== 'off' ? draftAi.whoPlays(this.aiPosition(), this.heroes, this.personal) : {};
    },
    setupHeading() {
      return 'flex items-center gap-2.5 text-sm font-bold uppercase tracking-wider text-soft';
    },
    quietButton() {
      return 'h-10 max-sm:h-11 px-3.5 max-sm:px-2 rounded-control bg-surface-1 hover:bg-surface-3 disabled:opacity-40 disabled:pointer-events-none transition-colors text-sm max-sm:text-2xs font-semibold flex max-sm:flex-col items-center justify-center gap-2 max-sm:gap-0.5 whitespace-nowrap';
    },
    aiTier() {
      return this.skill;
    },
    aiMaps() {
      return (this.filters.game_maps || []).filter(map => isModelMap(map.code));
    },
    aiMapLabel() {
      const map = this.aiMaps.find(entry => entry.code === this.aiMap);
      return map ? (map.label || map.name) : this.aiMap;
    },
    // Everything the search's answer depends on
    aiPositionKey() {
      return JSON.stringify([this.picks.map(pick => pick.heroId), this.firstPickTeam, this.aiMap, this.aiTier, this.started, this.lobby.ours.map(player => player.id), this.lobby.theirs.map(player => player.id), this.personal ? [this.personal.fixed, this.personal.fixedTheirs] : null]);
    },
    aiReady() {
      return this.aiResult !== null && this.aiResult.key === this.aiPositionKey;
    },
    // The order shown. Your turns: best win chance first. The other team's: most likely first
    aiDisplayOrder() {
      if (!this.aiReady) return [];
      if (this.aiResult.mode === 'enemy') return this.aiResult.suggestions;
      return this.aiResult.suggestions.slice().sort((a, b) => b.winProb - a.winProb);
    },
    // The whole list, in the order shown; the page shows its first listSize rows
    aiList() {
      return this.aiDisplayOrder.filter(suggestion => this.heroesById[suggestion.heroId] && this.canTake(suggestion.heroId));
    },
    // P(first-pick team wins) -> your team's
    aiYours() {
      return chance => (chance === null || chance === undefined ? null : this.firstPickTeam === 'team1' ? chance : 1 - chance);
    },
    // Your team's win chance before this step, from the search
    aiYourChance() {
      const skill = chance => (chance === null || !draftAi ? chance : draftAi.withSkill(chance, this.aiPosition(), this.heroes, this.personal));
      if (this.draftComplete) return skill(this.aiFinal);
      if (!this.aiReady) return null;
      if (this.aiResult.now !== null) return skill(this.aiYours(this.aiResult.now));
      // Before the first pick: the search's own value of the position
      return this.aiResult.mode === 'search' ? this.aiResult.value : null;
    },
    meterYou() {
      return ((this.aiYourChance ?? 0.5) * 100).toFixed(1);
    },
    meterEnemy() {
      return ((1 - (this.aiYourChance ?? 0.5)) * 100).toFixed(1);
    },
    // Translated here: literal $t() calls are what translations:strings finds
    turnLabel() {
      if (this.currentTeam === 'team1') return this.isBanStep ? this.$t('Your ban') : this.$t('Your pick');
      return this.isBanStep ? this.$t('Enemy ban') : this.$t('Enemy pick');
    },
    panelTitle() {
      if (this.draftComplete) return this.$t('Draft complete');
      if (this.currentTeam === 'team1') return this.isBanStep ? this.$t('Choose a hero to ban') : this.$t('Choose a hero to pick');
      return this.isBanStep ? this.$t('Which hero did the enemy ban?') : this.$t('Which hero did the enemy pick?');
    },
    listTitle() {
      if (this.currentTeam === 'team1') return this.isBanStep ? this.$t('Best bans') : this.$t('Best picks');
      return this.isBanStep ? this.$t('Likely enemy bans') : this.$t('Likely enemy picks');
    },
    listColumn() {
      return this.currentTeam !== 'team1' ? this.$t('How likely') : this.isBanStep ? this.$t('Win chance if banned') : this.$t('Win chance if picked');
    },
    listSize() {
      return 6;
    },
    panelHint() {
      if (this.aiStatus === 'loading') return this.$t('Loading the AI...');
      if (this.currentTeam === 'team2') return this.$t('Click the hero they took, or find it below.');
      return this.isBanStep ? this.$t('Your projected final win chance after each ban. Click a hero to ban it.') : this.$t('Your projected final win chance after each pick. Click a hero to pick it.');
    },
    // The heroes listed, best first: the hero, its place, its figure and a bar (0-1) against the list's best
    panelRows() {
      if (this.draftComplete || !this.aiReady) return [];
      const enemy = this.aiResult.mode === 'enemy';
      const list = this.aiList.slice(0, this.listSize);
      const figure = suggestion => (enemy ? suggestion.probability : suggestion.winProb);
      const top = Math.max(0, ...list.map(figure)) || 1;
      // Win chances sit close together, so their bars start from a floor under the list's lowest
      const floor = enemy ? 0 : Math.min(...list.map(figure)) - 0.02;
      // Your turns: the matched player each hero suits (your picks) or would be taken from (your bans)
      const notes = enemy || !draftAi ? {} : draftAi.skillNotes(this.aiPosition(), this.heroes, this.personal, list.map(suggestion => suggestion.heroId), this.isBanStep);
      const note = heroId => {
        const found = notes[heroId];
        if (!found) return null;
        const text = (found.points > 0 ? '+' : '') + found.points.toFixed(1);
        const title = this.isBanStep
          ? this.$t(':player wins :points points more than average on this hero', { player: found.player, points: found.points.toFixed(1) })
          : found.offRole ? this.$t(':player: :points points against average on this hero, in a role they rarely play', { player: found.player, points: text }) : this.$t(':player: :points points against average on this hero', { player: found.player, points: text });
        return { player: found.player, points: found.points, text, title };
      };
      return list.map((suggestion, index) => ({
        note: note(suggestion.heroId),
        hero: this.heroesById[suggestion.heroId],
        place: index + 1,
        best: !enemy && index === 0,
        bar: Math.max(0.04, (figure(suggestion) - floor) / (top - floor || 1)),
        main: enemy ? Math.round(suggestion.probability * 100) + '%' : (suggestion.winProb * 100).toFixed(1) + '%',
      }));
    },
    // Every hero A-Z, so each keeps its place through the draft; ones that can't be taken now are greyed
    boardHeroes() {
      return this.heroes
        .map(hero => (this.canTake(hero.id) ? hero : { ...hero, unavailable: true }))
        .sort((a, b) => this.$heroName(a).localeCompare(this.$heroName(b)));
    },
  },
  methods: {
    isActive(slotId) {
      return !this.draftComplete && this.pickOrder[this.currentPick] === slotId;
    },
    choiceClass(selected) {
      return ['min-h-[4.5rem] px-3 py-2.5 rounded-control border-2 font-semibold transition-colors flex flex-col items-center justify-center gap-1.5 text-center', selected ? 'border-lteal bg-teal/20 text-white' : 'border-transparent bg-surface-1 text-subtext hover:text-white hover:border-gray-medium'];
    },
    roleIcon(role) {
      return '/images/roles/' + role.toLowerCase() + '.PNG';
    },
    startDraft() {
      if (!this.aiMap) return;
      this.started = true;
      window.scrollTo({ top: 0 });
    },
    // Back to the setup screen, which keeps the last map and sides
    newDraft() {
      this.restartDraft();
      this.started = false;
    },
    undo() {
      this.goBackTo(this.currentPick - 1);
    },
    slotTaken(slotId) {
      return this.picks[this.pickOrder.indexOf(slotId)] !== undefined;
    },
    slotHero(slotId) {
      const pick = this.picks[this.pickOrder.indexOf(slotId)];
      return pick ? this.heroesById[pick.heroId] : null;
    },
    slotStyle(slotId) {
      const hero = this.slotHero(slotId);
      return hero ? { backgroundImage: 'url(/images/heroes/' + hero.short_name + '.png)' } : {};
    },
    // Picked or banned, or the other half of a Cho'gall that's gone
    isTaken(heroId) {
      if (this.pickedIds.includes(heroId)) return true;
      return (heroId === CHO || heroId === GALL) && (this.pickedIds.includes(CHO) || this.pickedIds.includes(GALL));
    },
    // Cho'gall takes two of a team's picks in a row, so it can only be picked where the team has two
    isExcluded(heroId) {
      return this.isTaken(heroId) || ((heroId === CHO || heroId === GALL) && !this.isBanStep && !this.hasDoublePick);
    },
    // Whether the hero can be banned or picked at this step
    canTake(heroId) {
      return !this.draftComplete && !this.isExcluded(heroId);
    },
    pickHero(hero, via = 'board') {
      if (!this.canTake(hero.id)) return;

      this.logDecision('choice', hero.id, via);
      this.addPick(hero.id);
      this.$refs.board?.clearSearch();
    },
    addPick(heroId) {
      const pairPick = !this.isBanStep && (heroId === CHO || heroId === GALL);
      this.picks.push({ heroId, auto: false });

      // Picking either half of Cho'gall fills the team's next slot with the other half
      if (pairPick) {
        this.picks.push({ heroId: heroId === CHO ? GALL : CHO, auto: true });
      }
    },
    // A link's or a reload's draft. The map, the rank and who bans first are read from the HP Draft Value drafter's
    // parameters, so a link opens the same draft on either drafter
    setURLParameters() {
      const list = key => this.urlparameters[key] ? String(this.urlparameters[key]).split(',') : null;

      const map = this.urlparameters.game_map ? String(this.urlparameters.game_map) : null;
      if (isModelMap(map)) this.aiMap = map;
      if (list('league_tier')) this.skill = tierFromRankNames(list('league_tier'));
      if (this.urlparameters.first === 'enemy') this.firstPickTeam = 'team2';

      // The draft's steps in order; anything that doesn't fit (an unknown or repeated hero, a skipped pick) ends it there
      const byShortName = Object.fromEntries(this.heroes.map(hero => [hero.short_name, hero.id]));
      for (const name of list('draft') || []) {
        if (this.currentPick >= this.pickOrder.length) break;
        if (name === '-') {
          if (!this.isBanStep) break;
          this.picks.push({ heroId: null, auto: false });
          continue;
        }
        const heroId = byShortName[name];
        if (heroId === undefined || this.isExcluded(heroId)) break;
        this.addPick(heroId);
      }

      // With a map the draft opens where it was; without one the setup screen asks for it first
      this.started = this.aiMap !== null;
    },
    skipBan() {
      if (!this.isBanStep) return;
      this.logDecision('skip_ban', null, 'skip');
      this.picks.push({ heroId: null, auto: false });
    },
    // Undo every step from this one on; a Cho'gall half filled in automatically goes back with the half that brought it
    goBackTo(index) {
      if (index < 0 || index >= this.currentPick) return;
      const keep = this.picks[index]?.auto ? index - 1 : index;
      this.logDecision('undo', null, null, keep);
      this.picks = this.picks.slice(0, keep);
      const kept = new Set(this.picks.map(pick => pick.heroId));
      this.pins = Object.fromEntries(Object.entries(this.pins).filter(([hero]) => kept.has(Number(hero))));
    },
    restartDraft() {
      if (this.picks.length) this.logDecision('undo', null, null, 0);
      this.picks = [];
      this.pins = {};
      this.aiFinal = null;
      this.draftId = newId();
    },
    // Loads the models (once) and searches the current position
    async startAi() {
      if (this.aiStatus !== 'off') return;
      this.aiStatus = 'loading';
      this.aiError = null;
      try {
        draftAi = await loadDraftAi();
        const manifest = await draftAi.loadDrafter(this.aiTier);
        this.aiModelVersion = manifest.model_version;
        this.aiStatus = 'ready';
        this.runAi();
      } catch (error) {
        console.error('[Drafter AI]', error);
        this.aiStatus = 'off';
        this.aiError = this.$t('The AI models could not be loaded');
      }
    },
    // One search at a time; a position that changed while searching is searched next
    async runAi() {
      if (this.aiStatus === 'off' || this.aiStatus === 'loading') return;
      if (this.aiInFlight) {
        this.aiPending = true;
        return;
      }
      if (this.draftComplete) {
        this.runAiFinal();
        return;
      }
      if (!this.started || !this.aiMap || this.aiReady) return;

      const key = this.aiPositionKey;
      const position = this.aiPosition();
      this.aiInFlight = true;
      this.aiStatus = 'searching';
      this.aiError = null;
      try {
        const draftAi = await loadDraftAi();
        const now = await draftAi.positionValue(position, this.heroes);
        if (this.currentTeam === 'team1') {
          const result = await draftAi.suggest(position, this.heroes, [], 15, this.personal);
          this.aiResult = { key, mode: 'search', now, ...result };
        } else {
          const started = performance.now();
          const guesses = await draftAi.enemyTurn(position, this.heroes);
          this.aiResult = { key, mode: 'enemy', now, suggestions: guesses, value: null, sims: null, ms: Math.round(performance.now() - started) };
        }
      } catch (error) {
        console.error('[Drafter AI]', error);
        this.aiError = this.$t('The AI search failed');
      } finally {
        this.aiInFlight = false;
        this.aiStatus = this.aiError ? 'error' : 'ready';
        if (this.aiPending || this.aiPositionKey !== key) {
          this.aiPending = false;
          this.runAi();
        }
      }
    },
    async runAiFinal() {
      const key = this.aiPositionKey;
      const draftId = this.draftId;
      let chance = null;
      if (this.aiMap) {
        try {
          const draftAi = await loadDraftAi();
          const firstWins = await draftAi.finalWinChance(this.aiPosition(), this.heroes);
          chance = this.firstPickTeam === 'team1' ? firstWins : 1 - firstWins;
        } catch (error) {
          console.error('[Drafter AI]', error);
        }
      }
      if (key === this.aiPositionKey) this.aiFinal = chance;
      // The chance as shown: with the matched players' skill
      const shown = chance === null || !draftAi ? chance : draftAi.withSkill(chance, this.aiPosition(), this.heroes, this.personal);
      if (draftId === this.draftId && this.draftComplete) this.logComplete(shown);
    },
    // Once per finished draft (going back and finishing again logs it again)
    logComplete(chance) {
      const key = this.draftId + this.aiPositionKey;
      if (this.loggedComplete === key) return;
      this.loggedComplete = key;
      this.logDecision('complete', null, null, this.currentPick, chance);
    },
    aiPosition() {
      return {
        picks: this.picks.map(pick => pick.heroId),
        firstPickTeam: this.firstPickTeam,
        map: this.aiMap,
        tier: this.aiTier,
      };
    },
    // Names are looked up a moment after the typing stops
    matchSoon(delay = 600) {
      clearTimeout(this.matchTimer);
      this.matchTimer = setTimeout(() => this.matchPlayers(), delay);
    },
    // Looks the typed names up. Nothing typed is stored: the names go to the site and the answer stays in the page
    async matchPlayers() {
      const inputs = {};
      this.allies.forEach((name, index) => { if (name.trim()) inputs['a' + index] = name.trim().normalize('NFC'); });
      this.enemies.forEach((name, index) => { if (name.trim()) inputs['e' + index] = name.trim().normalize('NFC'); });
      const names = [...new Set(Object.values(inputs))];
      this.matchError = null;
      const region = this.playerRegion;
      const before = this.matchSnap?.inputs || {};
      const kept = Object.fromEntries(Object.entries(this.matchPicked).filter(([key]) => inputs[key] !== undefined && inputs[key] === before[key]));
      if (Object.keys(kept).length !== Object.keys(this.matchPicked).length) this.matchPicked = kept;
      if (!names.length) {
        this.matchSnap = null;
        return;
      }
      // Nothing new to ask: the last answer already covers every name
      const known = this.matchSnap && this.matchSnap.region === region ? this.matchSnap.results : [];
      if (names.every(name => known.some(result => result.query === name))) {
        this.matchSnap = markRaw({ ...this.matchSnap, results: known, region, inputs });
        return;
      }
      const seq = ++this.matchSeq;
      this.matching = true;
      try {
        const response = await this.$axios.post('/api/v1/drafter/players', { names, region: region ? Number(region) : null });
        if (seq !== this.matchSeq) return;
        // Names answered before keep their answer (and the visitor's choice among them): a later lookup of the same
        // name can rank the accounts differently once more of the team is known
        const fresh = toResults(response.data.results || []);
        const results = names.map(name => known.find(result => result.query === name) || fresh.find(result => result.query === name)).filter(Boolean);
        this.matchSnap = markRaw({ results, region, inputs, contextRegion: response.data.context?.region ?? null });
        if (this.started && results.some(result => result.status === 'choose')) this.playersOpen = true;
      } catch (error) {
        if (seq !== this.matchSeq) return;
        this.matchError = error.response?.status === 429 ? this.$t('Too many lookups. Try again in a minute.') : this.$t('The players could not be looked up. Try again in a minute.');
      } finally {
        if (seq === this.matchSeq) this.matching = false;
      }
    },
    // Chooses among a name's accounts. The chosen account's BattleTag replaces the typed name, so it is exact from here on
    choosePlayer(key, index) {
      const slot = this.lobby.slots[key];
      const names = key[0] === 'a' ? this.allies : this.enemies;
      const account = index === null ? null : slot?.result?.candidates[index];
      if (!account) {
        this.matchPicked = { ...this.matchPicked, [key]: null };
        return;
      }
      const tag = account.name + '#' + account.discriminator;
      const results = [...this.matchSnap.results.filter(result => result.query !== tag), { query: tag, status: 'matched', candidates: [account] }];
      this.matchSnap = markRaw({ ...this.matchSnap, results, inputs: { ...this.matchSnap.inputs, [key]: tag } });
      const { [key]: dropped, ...picked } = this.matchPicked;
      this.matchPicked = picked;
      names[Number(key.slice(1))] = tag;
    },
    teamPlayers(team) {
      return team === 'team1' ? this.lobby.ours : this.lobby.theirs;
    },
    pinValue(team, heroId) {
      const playerId = this.pins[heroId];
      return playerId && this.teamPlayers(team).some(player => player.id === playerId) ? playerId : '';
    },
    // The unpinned choice: the best fit when there is one
    guessLabel(heroId) {
      const playerId = this.pins[heroId] ? null : this.whoPlays[heroId];
      const player = playerId && [...this.lobby.ours, ...this.lobby.theirs].find(entry => entry.id === playerId);
      if (this.pins[heroId]) return this.$t('Automatic');
      return player ? this.$t('Auto: :player', { player: player.label }) : this.$t('Assign player');
    },
    // Puts a player on a hero; a player already on another hero moves
    pinPlayer(heroId, playerId) {
      const pins = Object.fromEntries(Object.entries(this.pins).filter(([hero, player]) => Number(hero) !== heroId && player !== playerId));
      if (playerId) pins[heroId] = playerId;
      this.pins = pins;
    },
    // Below the wide layout the team cards sit under the board
    showTeam(team) {
      document.getElementById('draft-' + team)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    },
    retryAi() {
      this.aiError = null;
      this.aiStatus = 'off';
      this.startAi();
    },
    // "NA · 2,450 MMR · 312 games · Hero, Hero, Hero"
    accountDetail(account) {
      const heroes = account.topHeroes.map(name => { const hero = this.heroes.find(entry => entry.name === name); return hero ? this.$heroName(hero) : name; });
      return [
        REGION_NAMES[account.region] || '',
        account.mmr === null ? '' : this.$t(':mmr MMR', { mmr: account.mmr.toLocaleString('en-US') }),
        this.$t(':count games', { count: account.games.toLocaleString('en-US') }),
        heroes.join(', '),
      ].filter(Boolean).join(' · ');
    },
    setAiMap(map) {
      this.aiMap = map || null;
    },
    // The map's art, as the match rows use it
    mapArt(map) {
      const file = map.toLowerCase().replace(/'/g, '').replace(/[^a-z0-9]+/g, '_');
      return { backgroundImage: `url('/images/maps/match/match-${file}.jpg')` };
    },
    rowTitle(hero) {
      const name = this.$heroName(hero);
      return this.isBanStep ? this.$t('Ban :hero', { hero: name }) : this.$t('Pick :hero', { hero: name });
    },
    // One row per ban, pick, undo and finished draft, with what the list showed at that moment. The columns are
    // described in the drafter_ai_decisions migration. No name typed here is sent
    logDecision(event, heroId, via, step = this.currentPick, finalChance = null) {
      if (!this.logDecisions) return;
      // The list matters for a ban or pick; an undo or a finished draft only records the position
      const decision = event === 'choice' || event === 'skip_ban';
      const aiShown = this.aiReady && decision;
      const ai = aiShown ? this.aiResult : null;
      const list = ai ? this.aiList : null;
      const index = list && heroId !== null ? list.findIndex(suggestion => suggestion.heroId === heroId) : -1;
      const matched = this.lobby.count > 0;
      const payload = {
        session_id: this.sessionId,
        draft_id: this.draftId,
        event,
        step,
        acting_team: step < this.pickOrder.length ? (this.pickOrder[step].startsWith('team1') ? 'you' : 'enemy') : null,
        first_pick: this.firstPickTeam === 'team1' ? 'you' : 'enemy',
        draft: this.picks.map(pick => pick.heroId),
        hero_id: heroId,
        chosen_via: via,
        ai_rank: index >= 0 && index < 255 ? index + 1 : null,
        ai_status: event === 'complete' ? (finalChance !== null ? 'ready' : this.aiStatus === 'off' ? 'off' : 'error')
          : aiShown || (!decision && this.aiStatus !== 'off') ? 'ready' : this.aiStatus === 'off' ? 'off' : this.aiStatus === 'error' ? 'error' : 'searching',
        // In the order shown; win is always your team's win chance if the hero is taken
        ai_suggestions: !ai ? null : ai.mode === 'enemy'
          ? list.map(guess => ({ hero: guess.heroId, likely: round4(guess.probability), win: guess.after === null ? null : round4(this.aiYours(guess.after)) }))
          : list.map(suggestion => ({ hero: suggestion.heroId, win: round4(suggestion.winProb), share: round4(suggestion.visits) })),
        ai_shown: list ? Math.min(this.listSize, list.length) : null,
        // Your team's win chance as shown: before this step, or for the finished draft
        ai_value: event === 'complete' ? (finalChance === null ? null : round4(finalChance)) : ai && this.aiYourChance !== null ? round4(this.aiYourChance) : null,
        ai_sims: ai ? ai.sims : null,
        ai_ms: ai ? ai.ms : null,
        ai_map: this.aiMap,
        ai_tier: this.aiTier,
        model_version: this.aiModelVersion,
        // Whether names were typed, how many the suggestions knew (matched on each team), picks the visitor put on a
        // player, and the matched players' region
        players_entered: [...this.allies, ...this.enemies].some(name => name.trim() !== ''),
        players_yours: this.lobby.ours.length,
        players_enemy: this.lobby.theirs.length,
        players_pinned: this.personal ? Object.keys(this.personal.fixed).length + Object.keys(this.personal.fixedTheirs).length : 0,
        players_region: matched ? (Number(this.playerRegion) || this.matchSnap?.contextRegion || null) : null,
      };
      this.$axios.post('/api/v1/drafter/log', payload).catch(() => {});
    },
  },
};
</script>
