<template>
  <div>
    <page-heading :heading="'The 2026 Redesign'" :subheading="'What changed on Heroes Profile'"></page-heading>

    <div class="max-w-[120rem] mx-auto px-4 md:px-8 flex flex-col gap-10">
      <!-- The redesign itself, or the other things new in this update -->
      <div>
        <tab-button tab1text="2026 Redesign" tab2text="More" :ignoreclick="true" :overridedefaultside="more ? 'right' : 'left'" @tab-click="(side) => more = side === 'right'"></tab-button>
      </div>

      <panel-box v-if="more" title="New in this update and 2026"subtitle="Not just a new look: these came with it." :divider="false">
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
          <div v-for="feature in featureCards" :key="feature.key" class="rounded-control bg-surface-1 p-4 flex flex-col gap-3">
            <!-- Title and address one line each, an empty line where there's no page, so every card's sketch starts level -->
            <div class="min-w-0">
              <h3 class="text-lg font-bold truncate" :title="$t(feature.title)">{{ $t(feature.title) }}</h3>
              <!-- Which page it is, so cards on neighbouring pages (the hero stats and the hero guides) can't be mixed up -->
              <a v-if="feature.href" :href="feature.href" class="block text-xs text-subtext hover:text-white truncate" :title="'heroesprofile.com' + feature.href">heroesprofile.com{{ feature.href }}</a>
              <span v-else class="block text-xs" aria-hidden="true">&nbsp;</span>
            </div>
            <!-- A small sketch of each, in the site's own colours -->
            <div class="h-32 rounded-lg overflow-hidden bg-page p-2 text-2xs leading-tight select-none" aria-hidden="true">

              <div v-if="feature.key === 'analytics'" class="h-full grid grid-cols-[1fr_2fr] gap-1.5">
                <div class="flex flex-col gap-1">
                  <span v-for="tab in 5" :key="tab" :class="['flex-1 rounded-sm', tab === 2 ? 'bg-teal' : 'bg-surface']"></span>
                </div>
                <div class="rounded-sm bg-surface p-1.5 flex items-end gap-1">
                  <span v-for="(height, index) in [40, 65, 50, 85, 70, 55, 90]" :key="index" :class="['flex-1 rounded-t-sm', index === 6 ? 'bg-teal' : 'bg-surface-3']" :style="{ height: height + '%' }"></span>
                </div>
              </div>

              <div v-else-if="feature.key === 'replay'" class="h-full flex flex-col gap-1">
                <div class="h-1.5 rounded-sm flex overflow-hidden"><span class="w-[58%] bg-teal"></span><span class="flex-1 bg-red"></span></div>
                <div class="relative flex-1 rounded-sm bg-surface overflow-hidden">
                  <span v-for="dot in replayDots" :key="dot.x + '-' + dot.y" class="absolute w-2 h-2 rounded-full" :class="dot.blue ? 'bg-teal' : 'bg-red'" :style="{ left: dot.x + '%', top: dot.y + '%' }"></span>
                </div>
                <div class="h-1 rounded-sm bg-surface-3"><div class="h-full w-2/5 rounded-sm bg-white"></div></div>
              </div>

              <div v-else-if="feature.key === 'mapmmr'" class="h-full flex flex-col gap-1.5">
                <div v-for="map in sampleMaps" :key="map.name" class="flex items-center gap-2 rounded-control bg-surface px-2 py-1.5">
                  <span class="flex-1 truncate">{{ $mapName(map.name) }}</span><span class="tabular-nums font-bold">{{ map.mmr }}</span>
                  <span class="rounded-control px-1.5 py-0.5" :style="{ backgroundColor: map.colour }">{{ $t(map.league) }}</span>
                </div>
              </div>

              <!-- One map's board: its name, then the top players with their Map MMR -->
              <div v-else-if="feature.key === 'mapleaderboard'" class="h-full flex flex-col gap-1">
                <span class="rounded-sm bg-teal px-2 py-1 w-fit font-bold">{{ $mapName('Alterac Pass') }}</span>
                <div v-for="(player, index) in sampleMapLeaders" :key="player.name" class="flex-1 flex items-center gap-2 rounded-sm bg-surface px-2">
                  <span class="w-3 text-subtext tabular-nums">{{ index + 1 }}</span><span class="flex-1 truncate">{{ player.name }}</span>
                  <span class="tabular-nums font-bold">{{ player.mmr }}</span>
                </div>
              </div>

              <!-- The app's window: its replay list with each upload's status -->
              <div v-else-if="feature.key === 'uploader'" class="h-full rounded-sm bg-surface flex flex-col overflow-hidden">
                <div class="flex items-center gap-1 px-2 py-1 bg-surface-3">
                  <span v-for="dot in 3" :key="dot" class="w-1.5 h-1.5 rounded-full bg-subtext"></span>
                  <span class="ml-1 truncate">Heroes Profile Uploader</span>
                </div>
                <div class="flex-1 flex flex-col gap-1 p-1.5">
                  <div v-for="(upload, index) in sampleUploads" :key="index" class="flex-1 rounded-sm bg-surface-1 px-1.5 flex items-center gap-2">
                    <span class="flex-1 truncate">{{ $mapName(upload.map) }}</span>
                    <span :class="upload.done ? 'text-win' : 'text-subtext'">{{ upload.done ? $t('Uploaded') : $t('Uploading') }}</span>
                  </div>
                </div>
              </div>

              <div v-else-if="feature.key === 'realrank'" class="h-full flex flex-col gap-1.5">
                <div v-for="(player, index) in sampleRanks" :key="player.name" class="flex items-center gap-2 rounded-control bg-surface px-2 py-1.5">
                  <span class="w-3 text-subtext tabular-nums">{{ index + 1 }}</span><span class="flex-1 truncate">{{ player.name }}</span>
                  <span class="rounded-control px-1.5 py-0.5" :style="{ backgroundColor: player.colour }">{{ $t(player.league) }} {{ player.tier }}</span>
                </div>
              </div>

              <div v-else-if="feature.key === 'overview'" class="h-full rounded-sm bg-surface p-1.5">
                <svg viewBox="0 0 100 50" preserveAspectRatio="none" class="w-full h-full">
                  <polyline points="0,30 12,26 24,32 36,22 48,24 60,14 72,18 84,12 100,16 100,50 0,50" class="fill-teal/30"></polyline>
                  <polyline points="0,30 12,26 24,32 36,22 48,24 60,14 72,18 84,12 100,16" fill="none" class="stroke-teal" stroke-width="1.5" vector-effect="non-scaling-stroke"></polyline>
                </svg>
              </div>

              <div v-else-if="feature.key === 'heropages'" class="h-full flex flex-col gap-1.5">
                <div v-for="tier in [1, 4, 7]" :key="tier" class="flex items-center gap-1.5">
                  <span class="w-5 text-subtext tabular-nums">{{ tier }}</span>
                  <span v-for="talent in 3" :key="talent" :class="['w-6 h-6 rounded-sm', talent === 2 ? 'bg-teal' : 'bg-surface-3']"></span>
                </div>
                <div class="mt-auto h-1 rounded-sm bg-surface-3"><div class="h-full w-3/5 rounded-sm bg-teal"></div></div>
              </div>

              <div v-else-if="feature.key === 'help'" class="h-full flex flex-col justify-end gap-1.5">
                <span class="self-end max-w-[75%] rounded bg-teal px-2 py-1.5">{{ $t('How is HP Rating worked out?') }}</span>
                <span class="self-start max-w-[85%] rounded bg-surface-1 px-2 py-1.5">{{ $t('It compares your stats with other players on the same hero and map.') }}</span>
              </div>

              <div v-else-if="feature.key === 'languages'" class="h-full grid grid-cols-2 gap-1 content-start">
                <span v-for="language in languages" :key="language" class="rounded-sm bg-surface px-1.5 py-0.5 truncate">{{ language }}</span>
              </div>

              <div v-else-if="feature.key === 'timeframes'" class="h-full flex flex-col gap-1">
                <span class="text-subtext">{{ $t('Timeframes') }}</span>
                <span v-for="patch in ['2.55', '2.54', '2.53']" :key="patch" class="flex items-center gap-1.5 rounded-sm bg-surface px-1.5 py-1">
                  <span :class="['w-2.5 h-2.5 rounded-sm', patch === '2.53' ? 'bg-surface-3' : 'bg-teal']"></span>{{ patch }}
                </span>
              </div>

              <div v-else-if="feature.key === 'prediction'" class="h-full flex flex-col gap-1.5">
                <div class="grid grid-cols-2 gap-1.5">
                  <div class="rounded-control bg-surface px-2 py-1.5"><div class="text-subtext">{{ $t('Best streak this visit') }}</div><div class="text-base font-bold">7</div></div>
                  <div class="rounded-control bg-surface px-2 py-1.5"><div class="text-subtext">{{ $t('Win Rate') }}</div><div class="text-base font-bold">64%</div></div>
                </div>
                <div class="flex gap-1">
                  <span v-for="(hit, index) in [1, 1, 0, 1, 1, 1, 0, 1]" :key="index" :class="['flex-1 h-3 rounded-sm', hit ? 'bg-win' : 'bg-loss']"></span>
                </div>
              </div>

              <div v-else-if="feature.key === 'esports'" class="h-full flex flex-col gap-1">
                <div v-for="match in 4" :key="match" class="rounded-control bg-surface px-2 py-1 flex items-center gap-2">
                  <span class="w-3 h-3 rounded-sm bg-surface-3"></span><span class="flex-1 h-1 rounded bg-surface-3"></span>
                  <span class="tabular-nums">{{ match % 2 ? '2 - 1' : '0 - 2' }}</span>
                  <span class="flex-1 h-1 rounded bg-surface-3"></span><span class="w-3 h-3 rounded-sm bg-surface-3"></span>
                </div>
              </div>

              <!-- A bar per week day, then a strip of the day's hours shaded by win rate -->
              <div v-else-if="feature.key === 'timeofday'" class="h-full flex flex-col gap-2">
                <div class="flex-1 rounded-sm bg-surface p-1.5 flex items-end gap-1">
                  <span v-for="(rate, index) in [52, 48, 55, 50, 47, 58, 53]" :key="index" :class="['flex-1 rounded-t-sm', rate >= 50 ? 'bg-teal' : 'bg-red']" :style="{ height: (rate - 40) * 5 + '%' }"></span>
                </div>
                <div class="h-5 rounded-sm overflow-hidden flex gap-px">
                  <span v-for="(rate, hour) in hourRates" :key="hour" class="flex-1" :style="{ backgroundColor: rate >= 50 ? `rgba(0, 139, 139, ${0.3 + (rate - 50) / 10})` : `rgba(229, 70, 29, ${0.3 + (50 - rate) / 10})` }"></span>
                </div>
              </div>

              <!-- A card per person: portrait, name and role -->
              <div v-else-if="feature.key === 'team'" class="h-full grid grid-cols-3 gap-1.5">
                <div v-for="person in 3" :key="person" class="rounded-sm bg-surface flex flex-col items-center justify-center gap-1.5 p-1.5">
                  <span class="w-8 h-8 rounded-full bg-surface-3"></span>
                  <span class="w-4/5 h-1.5 rounded bg-surface-3"></span>
                  <span class="w-3/5 h-1 rounded bg-teal"></span>
                </div>
              </div>

              <div v-else-if="feature.key === 'settings'" class="h-full flex flex-col gap-1">
                <div v-for="setting in sampleSettings" :key="setting.label" class="flex-1 rounded-sm bg-surface px-2 flex items-center gap-2">
                  <span class="flex-1 truncate">{{ $t(setting.label) }}</span>
                  <span class="rounded-sm bg-surface-3 px-1.5 py-0.5">{{ setting.value }}</span>
                </div>
              </div>
            </div>
            <p class="text-sm text-subtext flex-1">{{ $t(feature.text, { count: languages.length }) }}</p>
            <a v-if="feature.href" :href="feature.href" class="inline-flex items-center w-fit text-lteal text-sm link-more">{{ $t('Open the page') }}</a>
          </div>
        </div>
      </panel-box>

      <!-- Server and backend work that came with the update -->
      <panel-box v-if="more" title="Under the hood" subtitle="Faster, steadier and safer behind the scenes." :divider="false">
        <div class="grid sm:grid-cols-2 xl:grid-cols-5 gap-4">
          <div v-for="item in backendCards" :key="item.title" class="rounded-control bg-surface-1 p-4 flex flex-col gap-2">
            <h3 class="text-lg font-bold">{{ $t(item.title) }}</h3>
            <p class="text-sm text-subtext">{{ $t(item.text) }}</p>
          </div>
        </div>
      </panel-box>

      <template v-else>
      <!-- The same pages screenshotted on the old site and the new one; drag the handle to wipe between them -->
      <panel-box :divider="false">
        <!-- The full width of the card, as the nav card and screenshot under it, so the toggle ends at their right edge -->
        <div class="w-full flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 class="text-2xl font-bold">{{ $t('Side by side') }}</h2>
            <p class="text-sm text-subtext mt-1">{{ $t('Browse the site with its own menus: each page shows on the old site and the new one. Drag the handle to compare.') }}</p>
          </div>
          <!-- Which screenshots: a desktop's or a phone's; starts on the visitor's own -->
          <tab-button tab1text="Desktop" tab2text="Phone" :ignoreclick="true" :overridedefaultside="phoneShots ? 'right' : 'left'" @tab-click="(side) => phoneShots = side === 'right'"></tab-button>
        </div>
        <!-- A copy of the site's nav, on the nav's own classes; its links pick a screenshot instead of leaving the page.
             Desktop opens menus on hover like the real nav, phones on a tap -->
        <nav class="main-navigation-wrapper w-full rounded bg-surface-1 px-4 md:px-6 py-1 flex max-md:flex-col md:items-center gap-x-6 text-sm" :aria-label="$t('Side by side')">
          <a href="#" :class="['flex shrink-0 items-center whitespace-nowrap font-logo text-xl max-md:self-center max-md:py-2']" @click.prevent="pickScreenshot('home')">
            Heroes<img class="w-8 shrink-0 mx-2" src="/images/logo/heroesprofilelogo.png" alt="" />Profile
          </a>
          <div class="flex max-md:flex-col md:space-x-5 md:mx-auto">
            <template v-for="menu in navMenus" :key="menu.label">
              <div v-if="menu.groups" class="relative group inline-block nav-item">
                <a href="#" :class="['cursor-pointer', { 'text-lteal': menuHas(menu, screenshot) }]" @click.prevent="openMenu = openMenu === menu.label ? null : menu.label">
                  {{ menu.label === 'Zemill' ? menu.label : $t(menu.label) }}<basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon>
                </a>
                <div :class="['nav-dropdown', { '!block': openMenu === menu.label, 'nav-dropdown-flip': menu.wide }]">
                  <!-- Other: its groups stacked into four columns of about the same length, each a plain list -->
                  <div v-if="menu.wide" class="nav-dropdown-inner-wrapper md:grid md:grid-cols-4 md:gap-x-2 md:items-start md:w-max">
                    <div v-for="(column, index) in wideColumns(menu.groups)" :key="index" class="flex flex-col gap-4">
                      <div v-for="group in column" :key="group.label" class="flex flex-col">
                        <span class="nav-dropdown-label !mt-0 !pt-2 !border-t-0">{{ $t(group.label) }}</span>
                        <a v-for="item in group.items" :key="item.key" href="#" :class="['whitespace-nowrap', { 'bg-teal': screenshot === item.key }]" @click.prevent="pickScreenshot(item.key)">{{ item.name ? $heroName(item.name) : $t(item.label) }}</a>
                      </div>
                    </div>
                  </div>
                  <div v-else class="nav-dropdown-inner-wrapper">
                    <template v-for="group in menu.groups" :key="group.label || 'items'">
                      <span v-if="group.label" class="nav-dropdown-label">{{ $t(group.label) }}</span>
                      <template v-for="item in group.items" :key="item.key || item.label">
                        <!-- A flyout like the nav's hero, map and role lists: clicking its heading opens the All page, as on the site; hovering opens the list -->
                        <div v-if="item.flyout" class="nav-flyout-wrapper">
                          <a href="#" :class="['flex justify-between items-center', { 'bg-teal': item.flyout.some((entry) => entry.key === screenshot) }]" @click.prevent="pickScreenshot(item.flyout[0].key)">{{ $t(item.label) }} <span class="nav-flyout-arrow ml-2">›</span></a>
                          <div class="nav-flyout">
                            <div class="nav-dropdown-inner-wrapper rounded-b rounded-r flex flex-col">
                              <a v-for="entry in item.flyout" :key="entry.key" href="#" :class="['whitespace-nowrap', { 'bg-teal': screenshot === entry.key }]" @click.prevent="pickScreenshot(entry.key)">{{ entry.name ? $mapName($heroName(entry.name)) : $t(entry.label) }}</a>
                            </div>
                          </div>
                        </div>
                        <a v-else href="#" :class="{ 'bg-teal': screenshot === item.key }" @click.prevent="pickScreenshot(item.key)">{{ $t(item.label) }}</a>
                      </template>
                    </template>
                  </div>
                </div>
              </div>
              <a v-else href="#" class="nav-item" @click.prevent="pickScreenshot(menu.key)"><span :class="{ 'text-lteal': screenshot === menu.key }">{{ $t(menu.label) }}</span></a>
            </template>
          </div>
        </nav>
        <div :class="['relative w-full mx-auto rounded overflow-hidden select-none bg-surface-1', phoneShots ? 'max-w-[24rem] aspect-[390/844]' : 'aspect-video']" :style="{ '--wipe': wipe + '%' }">
          <!-- The new shot only on its own side of the handle, so a rounding pixel under the old one can't show it -->
          <img :src="`/images/redesign/2026/${screenshot}-after${shotSuffix}.jpg?v=${shotVersion}`" :alt="$t('After')" class="absolute inset-0 w-full h-full object-cover object-top" :class="afterOnly.includes(screenshot) ? '' : phoneShots ? '[clip-path:inset(var(--wipe)_0_0_0)]' : '[clip-path:inset(0_0_0_var(--wipe))]'" draggable="false" />
          <!-- A page with no old version (new, or unreachable on the old site) shows the new shot alone -->
          <template v-if="!afterOnly.includes(screenshot)">
          <img :src="`/images/redesign/2026/${screenshot}-before${shotSuffix}.jpg?v=${shotVersion}`" :alt="$t('Before')" class="absolute inset-0 w-full h-full object-cover object-top" :class="phoneShots ? '[clip-path:inset(0_0_calc(100%-var(--wipe))_0)]' : '[clip-path:inset(0_calc(100%-var(--wipe))_0_0)]'" draggable="false" />
          <!-- One label in the middle, naming whichever side shows more -->
          <span class="absolute z-10 top-3 left-1/2 -translate-x-1/2 rounded px-5 py-2 text-xl font-bold pointer-events-none" :class="wipe >= 50 ? 'bg-surface' : 'bg-teal'">{{ wipe >= 50 ? $t('Before') : $t('After') }}</span>
          <!-- Desktop wipes left to right; the tall phone shots wipe top to bottom, the old page above the line -->
          <span :class="['absolute bg-white pointer-events-none', phoneShots ? 'inset-x-0 h-0.5 top-[var(--wipe)]' : 'inset-y-0 w-0.5 left-[var(--wipe)]']">
            <span class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-teal flex items-center justify-center shadow-lg"><i :class="['fas', phoneShots ? 'fa-arrows-alt-v' : 'fa-arrows-alt-h']"></i></span>
          </span>
          <input type="range" min="0" max="100" step="0.1" v-model.number="wipe" :aria-label="$t('Drag the handle to compare.')" :class="['absolute inset-0 w-full h-full opacity-0', phoneShots ? 'cursor-ns-resize [writing-mode:vertical-lr]' : 'cursor-ew-resize']" />
          </template>
          <span v-else class="absolute top-3 left-1/2 -translate-x-1/2 rounded px-5 py-2 text-xl font-bold pointer-events-none bg-teal">{{ $t('New in the redesign') }}</span>
        </div>
      </panel-box>

      <panel-box title="About the redesign" :divider="false">
        <div class="flex flex-col gap-3 max-w-[60rem] text-sm text-subtext">
          <p>{{ $t('In late 2026 every page on Heroes Profile was rebuilt to a new design: darker, calmer and the same from page to page, so the stats are easier to read on any screen.') }}</p>
          <p>{{ $t('The new look was designed by Bluray and built by the Heroes Profile team. Below is what changed, with small examples of each part before and after.') }}</p>
        </div>
      </panel-box>

      <!-- By the numbers -->
      <panel-box title="By the numbers" subtitle="How much work went into the new design." :divider="false">
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4">
          <stat-box v-for="stat in numbers" :key="stat.title" class="!m-0 !min-w-0" :title="stat.title" :value="stat.value"></stat-box>
        </div>
      </panel-box>

      <!-- The look and the site shell; one toggle flips every example -->
      <panel-box title="The look" subtitle="The parts every page shares." :divider="false">
        <template #right>
          <tab-button tab1text="Before" tab2text="After" :overridedefaultside="after ? 'right' : 'left'" @tab-click="(side) => after = side === 'right'"></tab-button>
        </template>
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
          <div v-for="card in lookCards" :key="card.key" class="rounded-control bg-surface-1 p-4 flex flex-col gap-3">
            <h3 class="text-lg font-bold">{{ $t(card.title) }}</h3>
            <!-- A small slice of the site; Before is drawn in the old colours, After in the site's own -->
            <div class="h-40 rounded-lg overflow-hidden text-2xs leading-tight select-none" aria-hidden="true">

              <div v-if="card.key === 'palette'" class="h-full grid grid-rows-2 gap-1">
                <div class="grid grid-flow-col auto-cols-fr gap-1">
                  <span v-for="colour in after ? palette.after : palette.before" :key="colour" class="rounded-lg" :style="{ backgroundColor: colour }"></span>
                </div>
                <div class="grid grid-flow-col auto-cols-fr gap-1">
                  <span v-for="colour in after ? palette.after : palette.before" :key="'t' + colour" class="flex items-center justify-center text-subtext tabular-nums">{{ colour }}</span>
                </div>
              </div>

              <div v-else-if="card.key === 'nav'" :class="['h-full p-2 flex flex-col gap-2', after ? 'bg-page' : 'bg-black']">
                <div v-if="!after" class="flex items-center gap-2 px-2 py-2 bg-[#333] uppercase tracking-[0.14em]">
                  <span class="font-logo">HP</span><span>Players</span><span>Global</span><span>Tools</span>
                  <span class="ml-auto px-2 py-1 rounded bg-blue">API</span>
                </div>
                <div v-else class="flex items-center gap-2 px-2 py-2 rounded-lg bg-surface">
                  <img src="/images/logo/heroesprofilelogo.png" alt="" class="h-4 w-auto" />
                  <span class="-my-1 px-1.5 py-1 rounded bg-teal flex items-center gap-1">{{ $t('Global Stats') }}<basil-icon name="arrow" class="-rotate-90 text-[0.5rem]"></basil-icon></span><span>{{ $t('Tools') }}</span>
                  <span class="ml-auto flex-1 max-w-[6rem] rounded-lg bg-field px-2 py-1 text-subtext">{{ $t('Search') }}</span>
                  <span class="px-2 py-1 rounded-lg bg-teal">API</span>
                </div>
                <div v-if="!after" class="flex-1"></div>
                <!-- The open Global Stats menu, with the Talent Stats flyout beside it: teal marks the open path -->
                <div v-else class="flex-1 flex items-start gap-0.5 pl-5">
                  <div class="w-24 rounded bg-surface-1 py-1 flex flex-col shadow-[0_0_0.5rem_rgba(0,0,0,0.4)]">
                    <span v-for="item in navMenu" :key="item.label" :class="['mx-1 px-1.5 py-1 rounded flex justify-between', { 'bg-teal': item.open }]">{{ $t(item.label) }}<span v-if="item.flyout">›</span></span>
                  </div>
                  <div class="w-20 rounded bg-surface-4 p-1 flex flex-col shadow-[0_0_0.5rem_rgba(0,0,0,0.4)]">
                    <span class="rounded bg-field px-1.5 py-1 text-subtext">{{ $t('Search') }}</span>
                    <span v-for="hero in [$t('All Heroes'), $heroName('Abathur'), $heroName('Alarak')]" :key="hero" class="px-1.5 py-1">{{ hero }}</span>
                  </div>
                </div>
              </div>

              <div v-else-if="card.key === 'headings'" :class="['h-full flex flex-col gap-2', after ? 'bg-page p-2' : 'bg-black']">
                <div v-if="!after" class="bg-teal px-4 py-3 text-base uppercase tracking-[0.14em]">Hero Statistics</div>
                <!-- The page title and its grey subtext, with the filter bar beside it -->
                <div v-else class="h-full flex items-center gap-2">
                  <div class="shrink-0 max-w-[50%]">
                    <div class="text-lg font-bold leading-tight">{{ $t('Hero Stats') }}</div>
                    <div class="mt-0.5 uppercase text-gray-medium">{{ $t('Global') }} · {{ $t('Tier List and Win Rates') }}</div>
                  </div>
                  <div class="flex-1 min-w-0 rounded-lg bg-surface p-1.5 flex items-end gap-1">
                    <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                      <span class="text-subtext">{{ $t('Game Type') }}</span>
                      <span class="h-5 rounded bg-surface-3 px-1.5 flex items-center font-bold"><span class="truncate">{{ $t('Storm League') }}</span></span>
                    </div>
                    <span class="w-5 h-5 shrink-0 rounded bg-surface-3 text-subtext flex items-center justify-center"><i class="fas fa-sliders"></i></span>
                    <span class="h-5 shrink-0 rounded bg-blue px-1.5 flex items-center font-semibold">{{ $t('Filter') }}</span>
                  </div>
                </div>
              </div>

              <div v-else-if="card.key === 'tables'" :class="['h-full', after ? 'bg-surface p-2' : 'bg-black']">
                <div :class="after ? 'rounded-lg overflow-hidden' : ''">
                  <div :class="['grid grid-cols-[1fr_auto_auto] gap-3 px-2 py-1.5', after ? 'bg-surface-3' : 'bg-teal uppercase tracking-[0.14em]']">
                    <span>{{ $t('Hero') }}</span><span :class="after ? 'text-lteal' : ''">{{ $t('Win Rate') }}</span><span>{{ $t('Games') }}</span>
                  </div>
                  <div v-for="(row, index) in sampleRows" :key="row.hero"
                    :class="['grid grid-cols-[1fr_auto_auto] gap-3 px-2 py-1.5', after ? (index % 2 ? 'bg-surface-2' : 'bg-surface-1') : (index % 2 ? 'bg-[#242424]' : 'bg-[#333]')]">
                    <span>{{ $heroName(row.hero) }}</span><span class="tabular-nums">{{ row.winRate }}</span><span class="tabular-nums">{{ row.games }}</span>
                  </div>
                </div>
              </div>

              <div v-else-if="card.key === 'filters'" :class="['h-full flex flex-col gap-2', after ? 'bg-surface-3' : 'bg-black p-2']">
                <!-- The real Timeframes dropdown on Global Hero, its patches grouped with the dates they ran -->
                <img v-if="after" :src="`/images/redesign/2026/timeframes-dropdown.png?v=${shotVersion}`"alt="" class="w-full h-full object-cover object-left-top" draggable="false" />
                <template v-else>
                  <div class="flex flex-wrap gap-1">
                    <span v-for="filter in ['Game Type', 'Rank', 'Map']" :key="filter" class="px-2 py-1 rounded bg-teal uppercase tracking-[0.14em]">{{ $t(filter) }}</span>
                  </div>
                  <div class="rounded bg-[#333] p-2 flex flex-col gap-1">
                    <span>Storm League</span><span>Quick Match</span>
                  </div>
                </template>
              </div>

              <div v-else-if="card.key === 'loading'" :class="['h-full p-2', after ? 'bg-surface' : 'bg-black flex items-center justify-center']">
                <img v-if="!after" src="/images/logo/heroesprofilelogo.png" alt="" class="logo-spin h-14 w-auto" />
                <!-- The site's loading line (spinning logo and message) over a row of cards and text lines, as on its pages -->
                <div v-else class="h-full flex flex-col gap-2">
                  <loading-component :compact="true" :textoverride="true" class="[&_img]:!h-5 !text-2xs">{{ $t('Loading hero stats...') }}</loading-component>
                  <div class="grid grid-cols-3 gap-1.5">
                    <skeleton-box v-for="box in 3" :key="box" class="h-10 rounded-lg"></skeleton-box>
                  </div>
                  <skeleton-box class="h-2 w-full mt-1"></skeleton-box>
                  <skeleton-box class="h-2 w-4/5"></skeleton-box>
                  <skeleton-box class="h-2 w-3/5"></skeleton-box>
                </div>
              </div>

              <div v-else-if="card.key === 'popups'" :class="['h-full p-2 relative', after ? 'bg-page flex items-center justify-center' : 'bg-black']">
                <div v-if="!after" class="w-32 rounded bg-[#333] p-2">
                  <div class="font-bold uppercase">{{ $heroName('Abathur') }}</div>
                  <div>Win Rate: 51.2</div><div>Games: 10432</div>
                </div>
                <div v-else class="w-40 rounded bg-surface-3 p-2 flex flex-col gap-1 shadow-lg">
                  <div class="flex items-center gap-2"><img src="/images/heroes/abathur.png" alt="" class="w-6 h-6 rounded" /><span class="font-bold text-xs">{{ $heroName('Abathur') }}</span></div>
                  <span class="rounded-lg bg-surface-1 py-0.5 text-center text-gold">{{ $t('Patreon Subscriber') }}</span>
                  <div class="h-px bg-surface-4"></div>
                  <div class="flex justify-between"><span class="text-subtext">{{ $t('Win Rate') }}</span><span>51.2%</span></div>
                  <div class="flex justify-between"><span class="text-subtext">{{ $t('Games') }}</span><span>10,432</span></div>
                </div>
              </div>

              <div v-else-if="card.key === 'mobile'" :class="['h-full flex items-center justify-center', after ? 'bg-page' : 'bg-black']">
                <div class="w-20 h-36 rounded border-2 border-surface-4 overflow-hidden flex flex-col gap-1 p-1">
                  <template v-if="!after">
                    <div class="bg-teal h-3"></div>
                    <div class="flex-1 bg-[#333] overflow-hidden"><div class="w-[200%] h-full bg-[repeating-linear-gradient(90deg,#333_0,#333_0.75rem,#242424_0.75rem,#242424_0.8rem)]"></div></div>
                  </template>
                  <template v-else>
                    <div class="h-3 rounded-sm bg-surface"></div>
                    <div v-for="card in 3" :key="card" class="flex-1 rounded-sm bg-surface flex items-center gap-1 px-1">
                      <span class="w-3 h-3 rounded-sm bg-surface-3"></span><span class="flex-1 h-1 rounded bg-surface-3"></span>
                    </div>
                  </template>
                </div>
              </div>
            </div>
            <p class="text-sm text-subtext">{{ $t(card.text) }}</p>
          </div>
        </div>
      </panel-box>

      <!-- Page by page; Before is the old site's one layout (a teal banner over a light table) -->
      <panel-box title="Page by page" subtitle="Most pages used to share one layout: a banner over a table. Now each has a layout of its own." :divider="false">
        <template #right>
          <tab-button tab1text="Before" tab2text="After" :overridedefaultside="after ? 'right' : 'left'" @tab-click="(side) => after = side === 'right'"></tab-button>
        </template>
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
          <div v-for="page in pageCards" :key="page.key" class="rounded-control bg-surface-1 p-4 flex flex-col gap-3">
            <h3 class="text-lg font-bold">{{ $t(page.title) }}</h3>
            <div class="h-32 rounded-lg overflow-hidden select-none" aria-hidden="true">
              <div v-if="!after" class="h-full bg-black flex flex-col">
                <div class="bg-teal h-6"></div>
                <div class="flex-1 m-2 bg-[#333] flex flex-col">
                  <div class="h-3 bg-teal"></div>
                  <div v-for="row in 5" :key="row" :class="['flex-1', row % 2 ? 'bg-[#333]' : 'bg-[#242424]']"></div>
                </div>
              </div>
              <!-- Each page's own shape, in blocks -->
              <div v-else class="h-full bg-surface p-3 grid gap-1.5" :style="{ gridTemplateAreas: page.layout.areas, gridTemplateColumns: page.layout.columns }">
                <span v-for="block in page.layout.blocks" :key="block.area" :class="['rounded-[0.25rem]', block.class || 'bg-surface-3']" :style="{ gridArea: block.area }"></span>
              </div>
            </div>
            <p class="text-sm text-subtext flex-1">{{ $t(page.text) }}</p>
            <a v-if="page.href" :href="page.href" target="_blank" rel="noopener" class="inline-flex items-center w-fit text-lteal text-sm link-more">{{ $t('Open the page') }}</a>
          </div>
        </div>
      </panel-box>

      <!-- The classic design, kept as it was (the footer links each page to it too) -->
      <panel-box :divider="false">
        <h2 class="text-2xl font-bold">{{ $t('The classic design') }}</h2>
        <p class="max-w-[60rem]">{{ $t('The classic design stays up for a while, as it was, for anyone who still needs it. Every page has a link to its classic version in the footer.') }}</p>
        <a href="/Design/classic" class="inline-flex items-center w-fit text-lteal link-more">{{ $t('Open the classic design') }}</a>
      </panel-box>

      <!-- Credits -->
      <panel-box :divider="false">
        <h2 class="text-2xl font-bold">{{ $t('Thanks') }}</h2>
        <!-- The name copies the designer's Discord username, as in the footer credit; the sentence is split around it so
             the name can sit anywhere in a translation -->
        <p class="max-w-[60rem]">
          <template v-for="(part, index) in thanksParts" :key="index">
            <button v-if="part === null" type="button" class="inline-flex items-center gap-1.5 font-semibold text-white hover:underline" :title="copiedDiscord ? $t('Copied') : $t('Copy Discord username')" @click="copyDiscord">Bluray<i :class="copiedDiscord ? 'fas fa-check' : 'fab fa-discord'"></i></button>
            <template v-else>{{ part }}</template>
          </template>
        </p>
        <a href="/Team" class="inline-flex items-center w-fit text-lteal link-more">{{ $t('Meet the team') }}</a>
      </panel-box>
      </template>
    </div>
  </div>
</template>

<script>
// Grid areas for each page's After sketch: blocks named a-f placed on a small grid
const layout = (areas, columns, blocks) => ({ areas, columns, blocks });

export default {
  name: 'RedesignPage',
  props: {
    // Every site language with a few strings in it, from RedesignController
    locale: { type: String, default: 'en' },
    // Bluray's Discord username, from config/team.php
    discord: { type: String, default: null },
    // Every site language, in its own name, from config/app.php
    languages: { type: Array, default: () => [] },
  },
  data() {
    return {
      copiedDiscord: false,
      // The More tab: what else is new in this update
      more: false,
      // Cloudflare caches the screenshots by URL; change this whenever they're retaken so it fetches the new ones
      shotVersion: '2026-12-04',
      after: true,
      // Side by side: the page showing, and how far across the old screenshot reaches
      screenshot: 'home',
      wipe: 50,
      // Phone screenshots instead of desktop ones; a phone starts on them
      phoneShots: window.matchMedia('(max-width: 767px)').matches,
      // The nav replica's open menu on phones, where there's no hover
      openMenu: null,
      // The site nav's menus, in its order; each key has a before and after shot in public/images/redesign/2026
      // (design-review/redesign-shots.mjs). Pages that need a hero show Abathur, player pages Zemill
      navMenus: [
        { label: 'Global Hero Stats', groups: [{ items: [
          { label: 'Hero Stats', flyout: [{ key: 'herostats', label: 'All Heroes' }, { key: 'heroverview', name: 'Abathur' }] },
          { label: 'Talent Stats', flyout: [{ key: 'talentsall', label: 'All Heroes' }, { key: 'talents', name: 'Abathur' }] },
          { label: 'Map Stats', flyout: [{ key: 'heromapsall', label: 'All Heroes' }, { key: 'heromaps', name: 'Abathur' }] },
          { label: 'Matchup Stats', flyout: [{ key: 'matchupsall', label: 'All Heroes' }, { key: 'matchups', name: 'Abathur' }] },
          { key: 'talentmatchups', label: 'Matchup Talent Stats' },
          { key: 'compositions', label: 'Compositional Stats' },
          { label: 'Draft Stats', flyout: [{ key: 'draftall', label: 'All Heroes' }, { key: 'draft', name: 'Abathur' }] },
          { key: 'party', label: 'Party Stats' },
        ] }] },
        { key: 'leaderboards', label: 'Leaderboards' },
        { label: 'Tools', groups: [
          { label: 'Tools', items: [
            // The nav's Analytics sections; logged out each is the public sample's tab
            { label: 'Analytics - Alpha', flyout: [
              { key: 'analytics', label: 'Summary' },
              { key: 'analyticsdeaths', label: 'Deaths' },
              { key: 'analyticsmap', label: 'Map & Positions' },
              { key: 'analyticspositioning', label: 'Positioning' },
              { key: 'analyticstimelines', label: 'Timelines & Objectives' },
              { key: 'analyticsactivity', label: 'Activity' },
              { key: 'analyticssessions', label: 'Sessions' },
              { key: 'analyticscoaching', label: 'Coaching' },
              { key: 'analyticsstacks', label: 'Party' },
              { key: 'analyticsgames', label: 'Match History' },
            ] },
            { key: 'drafter', label: 'Drafter' },
            { key: 'search', label: 'Replay Search' },
            { key: 'upload', label: 'Replay Uploader' },
            { key: 'builder', label: 'Talent Builder' },
          ] },
          { label: 'Info', items: [
            { key: 'activity', label: 'Activity Graphs' },
            { label: 'Heroes', flyout: [{ key: 'heroes', label: 'All Heroes' }, { key: 'heropage', name: 'Abathur' }] },
            { key: 'twitch', label: 'Twitch Streamers (Beta)' },
          ] },
          { label: 'Fun', items: [
            { key: 'autobattler', label: 'Auto Battler' },
            { key: 'prediction', label: 'Match Prediction Game' },
            { key: 'randomize', label: 'Randomize Me' },
          ] },
        ] },
        { key: 'esports', label: 'Community Esports' },
        { label: 'Help', groups: [{ items: [
          { key: 'changelog', label: 'Change Log' },
          { key: 'faq', label: 'FAQ' },
          { key: 'contact', label: 'Contact Us' },
        ] }] },
        { key: 'api', label: 'API' },
        { label: 'Zemill', groups: [{ items: [
          { key: 'profile', label: 'Profile' },
          { key: 'friendfoe', label: 'Friends and Foes' },
          { key: 'playerparty', label: 'Party' },
          { label: 'Heroes', flyout: [{ key: 'playerheroes', label: 'All Heroes' }, { key: 'playerhero', name: 'Abathur' }] },
          { label: 'Roles', flyout: [
            { key: 'playerroles', label: 'All Roles' },
            { key: 'rolebruiser', label: 'Bruiser' },
            { key: 'rolehealer', label: 'Healer' },
            { key: 'rolemelee', label: 'Melee Assassin' },
            { key: 'roleranged', label: 'Ranged Assassin' },
            { key: 'rolesupport', label: 'Support' },
            { key: 'roletank', label: 'Tank' },
          ] },
          { label: 'Maps', flyout: [{ key: 'playermaps', label: 'All Maps' }, { key: 'playermap', name: 'Cursed Hollow' }] },
          { key: 'playermatchups', label: 'Matchups' },
          { label: 'Talents', flyout: [{ key: 'playertalentsall', label: 'All Talents' }, { key: 'playertalents', name: 'Abathur' }] },
          { key: 'mmr', label: 'HP MMR Breakdown' },
          { key: 'awards', label: 'Awards' },
          { key: 'history', label: 'Match History' },
          { key: 'latest', label: 'Latest Match' },
        ] }] },
        // Pages the nav doesn't link to directly
        { label: 'Other', wide: true, groups: [
          { label: 'Pages', items: [
            { key: 'prematch', label: 'Prematch' },
            { key: 'settings', label: 'Settings' },
            { key: 'team', label: 'Team' },
            { key: 'widget', label: 'Embed the Replay Uploader' },
          ] },
          { label: 'NGS', items: [
            { key: 'ngs', label: 'Overview' },
            { key: 'ngsstandings', label: 'Standings' },
            { key: 'ngsdivisions', label: 'Divisions' },
            { key: 'ngsteams', label: 'Teams' },
            { key: 'ngsplayersearch', label: 'Player Search' },
            { key: 'ngsrecent', label: 'Recent Matches' },
            { key: 'ngsherostats', label: 'Overall Hero Stats' },
            { key: 'ngstalentstats', label: 'Overall Talent Stats' },
            { key: 'ngsplayer', label: 'Player menu' },
          ] },
          { label: 'Esports', items: [
            { key: 'ccl', name: 'CCL' },
            { key: 'mastersclash', name: 'Masters Clash' },
            { key: 'nutcup', name: 'Nut Cup' },
            { key: 'heroesinternational', name: 'Heroes International' },
            { key: 'esportsother', label: 'Other Esports' },
          ] },
          { label: 'Sign in', items: [
            { key: 'login', label: 'Login' },
            { key: 'loginfailed', label: 'Battle.net login failed' },
            { key: 'patreonfailed', label: 'Patreon login failed' },
          ] },
          { label: 'Errors', items: [
            { key: 'error404', name: '404' },
            { key: 'error403', name: '403' },
            { key: 'error429', name: '429' },
            { key: 'error500', name: '500' },
          ] },
          { label: 'Legal & help', items: [
            { key: 'privacy', label: 'Privacy Policy' },
            { key: 'terms', label: 'Terms of Service' },
            { key: 'guidelines', label: 'Streamer Code of Conduct' },
          ] },
          { label: 'API', items: [
            { key: 'apilogin', label: 'Sign in' },
            { key: 'apiregister', label: 'Register' },
            { key: 'apidocs', label: 'Docs' },
          ] },
        ] },
      ],
      // Pages with no old screenshot: Team and the hero overview are new, and the old site has no way to show its 403,
      // 429 and 500 pages
      afterOnly: ['team', 'heroverview', 'error403', 'error429', 'error500'],
      // From git (the redesign branch against develop) and the page routes in routes/web.php, on 2026-12-03
      numbers: [
        { title: 'Commits', value: '465+' },
        { title: 'Files changed', value: '890+' },
        { title: 'Pages redesigned', value: '100+' },
        { title: 'Lines of code added or modified', value: '115,000+' },
        { title: 'Started', value: new Date(2026, 9, 1).toLocaleDateString(this.locale, { month: 'long', year: 'numeric' }) },
      ],
      palette: {
        before: ['#0F121D', '#333333', '#242424', '#008B8B', '#213D7A'],
        after: ['#141725', '#23252F', '#303340', '#008B8B', '#8CD9B8', '#E5461D'],
      },
      navMenu: [
        { label: 'Hero Stats' },
        { label: 'Talent Stats', flyout: true, open: true },
        { label: 'Map Stats', flyout: true },
        { label: 'Matchup Stats', flyout: true },
      ],
      sampleRows: [
        { hero: 'Abathur', winRate: '51.2%', games: '10,432' },
        { hero: 'Alarak', winRate: '49.8%', games: '8,915' },
        { hero: 'Anub\'arak', winRate: '52.6%', games: '12,004' },
      ],
      lookCards: [
        { key: 'palette', title: 'Colours', text: 'A black page and flat greys became layered dark surfaces with teal accents, all from one palette. The site is dark only now.' },
        { key: 'nav', title: 'Navigation', text: 'A slimmer nav with grouped menus, search built in and a language picker.' },
        { key: 'headings', title: 'Page headings', text: 'The teal banner became a heading with the page\'s filters beside it.' },
        { key: 'tables', title: 'Tables', text: 'Flat tables with cell borders became cards, with the sorted column highlighted and headers that stay in view.' },
        { key: 'filters', title: 'Filters', text: 'Grey filters, patches grouped with the dates they ran, a clear button on multi-selects, and advanced filters remembered across pages.' },
        { key: 'loading', title: 'Loading', text: 'Placeholders in the shape of the page replace the full-page spinner, so nothing jumps when the data arrives.' },
        { key: 'popups', title: 'Popups', text: 'Hover cards for heroes, players and talents, one at a time, closing as soon as you move away.' },
        { key: 'mobile', title: 'Phones', text: 'Every page was reworked for phones: cards in place of wide tables, columns that snap and full-screen menus.' },
      ],
      pageCards: [
        { key: 'profile', title: 'Player profile', text: 'Rank, recent matches, best heroes and maps, awards and week day win rates, each in its own card.', href: '/Player/Zemill/67280/1',
          layout: layout('"a a a" "b c c" "b d d"', '1fr 1fr 1fr', [{ area: 'a' }, { area: 'b' }, { area: 'c' }, { area: 'd' }]) },
        { key: 'match', title: 'Single match', text: 'Team cards, Match Scores sorted by HP Score, Draft Order, talents and each player\'s MMR change, map MMR included.', href: '/Match/Single/66811216',
          layout: layout('"a b" "c c" "d d"', '1fr 1fr', [{ area: 'a', class: 'bg-win' }, { area: 'b', class: 'bg-loss' }, { area: 'c' }, { area: 'd' }]) },
        { key: 'tierlist', title: 'Hero Stats', text: 'The tier list, a chart view, and the patch notes for the patch you picked.', href: '/Global/Hero',
          layout: layout('"a a" "b c" "b c"', '1fr 2fr', [{ area: 'a' }, { area: 'b' }, { area: 'c' }]) },
        { key: 'builder', title: 'Talent Builder', text: 'Pick talents tier by tier with their win rates, then find replays that used the build.', href: '/Global/Talents/Builder',
          layout: layout('"a a a a" "b b c c" "b b c c"', 'repeat(4, 1fr)', [{ area: 'a' }, { area: 'b' }, { area: 'c', class: 'bg-surface-3 border-t-2 border-teal' }]) },
        { key: 'heroes', title: 'Hero pages', text: 'Every hero\'s abilities and talents with a level slider, stats and lore.', href: '/Heroes',
          layout: layout('"a a b" "c c b" "c c b"', '1fr 1fr 1fr', [{ area: 'a' }, { area: 'b' }, { area: 'c' }]) },
        { key: 'leaderboards', title: 'Leaderboards', text: 'Leaderboards by map as well as by hero and role, and a card with your own HP Rating.', href: '/Global/Leaderboard',
          layout: layout('"a" "b" "b"', '1fr', [{ area: 'a' }, { area: 'b' }]) },
        { key: 'esports', title: 'Esports', text: 'CCL, Masters Clash, Heroes International and the other series now have the player, team and match pages NGS has, with standings and recent matches.', href: '/Esports',
          layout: layout('"a a a" "b c d" "b c d"', '1fr 1fr 1fr', [{ area: 'a' }, { area: 'b' }, { area: 'c' }, { area: 'd' }]) },
        { key: 'tools', title: 'Tools', text: 'The Drafter, Randomize Me, the Match Prediction Game and the Auto Battler, all redesigned.', href: '/Drafter',
          layout: layout('"a b c" "d d d" "d d d"', '1fr 1fr 1fr', [{ area: 'a', class: 'bg-teal' }, { area: 'b' }, { area: 'c', class: 'bg-red' }, { area: 'd' }]) },
        { key: 'analytics', title: 'Analytics', text: 'Every tab in panels and chart cards, with a summary first and a progress strip while games process.', href: '/Analytics/Sample',
          layout: layout('"a a a a" "b c c c" "b c c c"', 'repeat(4, 1fr)', [{ area: 'a' }, { area: 'b', class: 'bg-teal' }, { area: 'c' }]) },
        { key: 'replay', title: 'Replay viewer', text: 'One map card with the win chance, the commentary, the in-game top bar and a timeline, beside the events.', href: '/Analytics/Sample/Match/Single',
          layout: layout('"a a b" "a a b" "c c b"', '1fr 1fr 1fr', [{ area: 'a' }, { area: 'b' }, { area: 'c', class: 'bg-surface-3 border-t-2 border-teal' }]) },
        { key: 'overview', title: 'Hero overview', text: 'One hero over every patch since launch: rates per patch, maps, matchups, draft order and builds.', href: '/Global/Hero/Abathur',
          layout: layout('"a b c d" "e e e e" "e e e e"', 'repeat(4, 1fr)', [{ area: 'a' }, { area: 'b' }, { area: 'c' }, { area: 'd' }, { area: 'e' }]) },
      ],
      // The More tab's cards; the languages card fills in :count
      featureCards: [
        { key: 'analytics', title: 'Analytics', text: 'Deep stats from your own replays: positioning, objectives, deaths, coaching and more. Try it on a sample.', href: '/Analytics/Sample' },
        { key: 'replay', title: 'Replay viewer', text: 'Watch any analysed game play out on the map, with the win chance and a commentary as it goes.', href: '/Analytics/Sample/Match/Single' },
        { key: 'mapmmr', title: 'Map MMR', text: 'A rating for every map you play, on the MMR page, the leaderboards, the map pages and each match.', href: '/Player/Zemill/67280/1/MMR?game_type=qm&map=Alterac+Pass' },
        { key: 'mapleaderboard', title: 'Map MMR leaderboards', text: 'The top players on every map by their Map MMR, beside the leaderboards by player, hero and role.', href: '/Global/Leaderboard?type=Map&map=Alterac+Pass' },
        { key: 'uploader', title: 'A new Replay Uploader', text: 'Rebuilt for Windows, macOS and Linux: signed builds on all three, updates that install themselves, a window you can scale, and it lives in the tray.', href: '/Upload' },
        { key: 'realrank', title: 'Real rank tracking', text: 'Your Storm League rank as the game shows it, read from the loading screen by the Replay Uploader: on your profile, on its own leaderboard and as a filter for global stats.', href: '/Upload' },
        { key: 'overview', title: 'Hero overview', text: 'One hero over every patch since launch: win, pick and ban rates per patch, maps, matchups and builds.', href: '/Global/Hero/Abathur' },
        { key: 'heropages', title: 'Hero pages', text: 'Every hero\'s abilities and talents with a level slider, stats and lore.', href: '/Heroes' },
        { key: 'help', title: 'Help chat', text: 'Ask a question about the site from the help button at the bottom right and get an answer straight away.' },
        { key: 'languages', title: 'In your language', text: 'The whole site, hero, talent and map names included, in :count languages. Pick one from the globe in the nav.' },
        { key: 'timeframes', title: 'Any patches at once', text: 'Global stats can span any patches, by major patch, sub patch or each build. Log in with Battle.net for more than two major patches.', href: '/Global/Hero' },
        { key: 'prediction', title: 'Match Prediction streaks', text: 'Your record by season, a streak for each visit, and practice rounds you can skip.', href: '/Match/Prediction/Game' },
        { key: 'esports', title: 'Esports', text: 'CCL, Masters Clash, Heroes International and the other series now have the player, team and match pages NGS has, with standings and recent matches.', href: '/Esports' },
        { key: 'timeofday', title: 'Week day and time of day win rates', text: 'Your win rate on each day of the week and at each hour of the day, on your profile. Show them to everyone from your settings.', href: '/Player/Zemill/67280/1' },
        { key: 'team', title: 'Team page', text: 'Meet the people behind Heroes Profile and what each of them works on.', href: '/Team' },
        { key: 'settings', title: 'Profile settings', text: 'Show your Week Day and Time of Day Win Rates to everyone, keep the classic design if you prefer it, and your language is saved to your account.', href: '/Profile/Settings' },
      ],
      sampleMaps: [
        { name: 'Cursed Hollow', mmr: '2,814', league: 'Diamond', colour: '#2f6fb3' },
        { name: 'Towers of Doom', mmr: '2,611', league: 'Platinum', colour: '#3c8c86' },
        { name: 'Braxis Holdout', mmr: '2,398', league: 'Gold', colour: '#a8862f' },
      ],
      backendCards: [
        { title: 'Laravel 13 and PHP 8.4', text: 'The site moved up from Laravel 10 to 13 and onto PHP 8.4, the latest versions, for speed, security and support.' },
        { title: 'Faster pages', text: 'Each page loads only its own code, and the language files download once and stay cached.' },
        { title: 'Smarter caching', text: 'Player pages add each new game to what is stored instead of starting over, and global stats and leaderboards refresh in the background.' },
        { title: 'Steadier servers', text: 'Production settings, compiled code kept in memory, and workers that restart before memory builds up, so a heavy page can\'t take the site down.' },
        { title: 'Improved security', text: 'A security review of the entire site.' },
      ],
      // Made-up win rates for each hour, for the time of day sketch
      hourRates: [49, 51, 53, 47, 45, 48, 50, 52, 54, 55, 53, 51, 50, 49, 52, 56, 57, 55, 53, 51, 48, 46, 47, 50],
      sampleMapLeaders: [
        { name: 'Zemill', mmr: '3,214' },
        { name: 'Abathur', mmr: '3,102' },
        { name: 'Zeratul', mmr: '3,047' },
      ],
      sampleUploads: [
        { map: 'Cursed Hollow', done: true },
        { map: 'Towers of Doom', done: true },
        { map: 'Braxis Holdout', done: false },
      ],
      sampleRanks: [
        { name: 'Zemill', league: 'Master', tier: '', colour: '#8a4fb3' },
        { name: 'Abathur', league: 'Diamond', tier: '1', colour: '#2f6fb3' },
        { name: 'Zeratul', league: 'Diamond', tier: '3', colour: '#2f6fb3' },
      ],
      sampleSettings: [
        { label: 'Week Day Win Rates', value: this.$t('Everyone') },
        { label: 'Design', value: this.$t('New') },
        { label: 'Language', value: 'English' },
      ],
      // Heroes on the replay viewer sketch's map
      replayDots: [
        { x: 12, y: 30, blue: true }, { x: 22, y: 55, blue: true }, { x: 30, y: 40, blue: true },
        { x: 48, y: 50, blue: true }, { x: 55, y: 35, blue: false }, { x: 62, y: 60, blue: false },
        { x: 75, y: 45, blue: false }, { x: 85, y: 25, blue: false },
      ],
    };
  },
  computed: {
    // The screenshot files' ending for the chosen device
    shotSuffix() {
      return this.phoneShots ? '-phone' : '';
    },
    // The thanks sentence around the name; null is where the name goes
    thanksParts() {
      const marker = '\u0000';
      const [before, after = ''] = this.$t('Thanks to :name for the updated design.', { name: marker }).split(marker);
      return [before, null, after];
    },
  },
  methods: {
    // Each group, in order, joins the column with the fewest items so far
    wideColumns(groups) {
      const columns = [[], [], [], []];
      const sizes = [0, 0, 0, 0];
      groups.forEach((group) => {
        const shortest = sizes.indexOf(Math.min(...sizes));
        columns[shortest].push(group);
        sizes[shortest] += group.items.length + 1;
      });
      return columns;
    },
    async copyDiscord() {
      if (!this.discord) {
        return;
      }
      try {
        await navigator.clipboard.writeText(this.discord);
      } catch (error) {
        // The browser refused the clipboard
        return;
      }
      this.copiedDiscord = true;
      clearTimeout(this.copiedTimer);
      this.copiedTimer = setTimeout(() => { this.copiedDiscord = false; }, 2000);
    },
    pickScreenshot(key) {
      this.screenshot = key;
      this.openMenu = null;
    },
    menuHas(menu, key) {
      return menu.groups.some((group) => group.items.some((item) => item.key === key || (item.flyout || []).some((entry) => entry.key === key)));
    },
  },
};
</script>
