<template>
  <!-- A site block: a table, panel, tabs, stat box, button or piece of the home page drawn as the site draws them. In Customize a picked block has
       a toolbar above it (and a form for its text), its right edge sets the width, and a table's cells edit on double-click -->
  <div v-bind="canvas.dropSpot(card)" :class="['relative', canvas.pushOf(card) ? 'dashboard-pushed' : '']" :style="{ width: card.width + 'px', marginTop: canvas.pushOf(card) + 'px' }">
    <Handle v-for="side in sides" :id="side" :key="side" type="source" :position="side" class="dashboard-handle" :style="side === 'top' ? topHandle : null"></Handle>

    <!-- Screen-sized whatever the zoom, as on cards -->
    <div
      v-if="toolbarShown"
      class="nodrag nopan nowheel cursor-default absolute bottom-full left-0 pb-3 origin-bottom-left w-max"
      :style="{ transform: `scale(${1 / canvas.zoom})` }"
    >
      <div class="flex flex-col gap-2 items-start">
        <form v-if="formOpen" ref="form" class="w-96 flex flex-col gap-3 dashboard-settings p-3" @submit.prevent>
          <template v-if="kind === 'block_panel'">
            <input :value="content.title" maxlength="100" :placeholder="$t('Title')" :class="field" @input="set({ title: $event.target.value })">
            <textarea :value="content.body" maxlength="5000" rows="5" :placeholder="$t('Text')" :class="field" @input="set({ body: $event.target.value })"></textarea>
          </template>
          <template v-else-if="kind === 'block_stat'">
            <input :value="content.title" maxlength="100" :placeholder="$t('Title')" :class="field" @input="set({ title: $event.target.value })">
            <input :value="content.value" maxlength="60" :placeholder="$t('Value')" :class="field" @input="set({ value: $event.target.value })">
            <input :value="content.caption" maxlength="100" :placeholder="$t('Caption')" :class="field" @input="set({ caption: $event.target.value })">
          </template>
          <template v-else-if="kind === 'block_button'">
            <input :value="content.text" maxlength="60" :placeholder="$t('Button text')" :class="field" @input="set({ text: $event.target.value })">
            <input :value="content.href" maxlength="300" :placeholder="$t('Link: https://… or /Global/Hero')" :class="field" @input="setLink($event.target.value)">
            <p v-if="linkError" class="text-sm text-red">{{ $t('A link starts with https:// or / (a page of this site).') }}</p>
            <tab-button :tabs="colorTabs" :overridedefaultside="content.color" small dark @tab-click="set({ color: $event })"></tab-button>
          </template>
          <template v-else-if="kind === 'block_feature'">
            <div class="grid grid-cols-6 gap-2">
              <button
                v-for="icon in canvas.cardTypes.feature_icons"
                :key="icon"
                type="button"
                :class="['h-10 rounded hover:bg-surface-3', content.icon === icon ? 'bg-teal' : 'bg-surface-4']"
                :title="icon"
                :aria-label="icon"
                @click="set({ icon })"
              >
                <i :class="['fa-solid', 'fa-' + icon]"></i>
              </button>
            </div>
            <input :value="content.title" maxlength="100" :placeholder="$t('Title')" :class="field" @input="set({ title: $event.target.value })">
            <textarea :value="content.body" maxlength="500" rows="3" :placeholder="$t('Text')" :class="field" @input="set({ body: $event.target.value })"></textarea>
            <div v-for="index in [0, 1]" :key="index" class="flex gap-2">
              <input :value="content.buttons[index]?.text" maxlength="60" :placeholder="$t('Button text')" :class="field" @input="setButton(index, { text: $event.target.value })">
              <input :value="content.buttons[index]?.href" maxlength="300" :placeholder="$t('Link')" :class="field" @input="setButton(index, { href: $event.target.value })">
            </div>
            <p v-if="linkError" class="text-sm text-red">{{ $t('A link starts with https:// or / (a page of this site).') }}</p>
          </template>
          <template v-else-if="kind === 'block_tabs' && activeTabData">
            <input :value="activeTabData.label" maxlength="40" :placeholder="$t('Tab name')" :class="field" @input="setTab({ label: $event.target.value })">
            <textarea :value="activeTabData.body" maxlength="3000" rows="5" :placeholder="$t('Text')" :class="field" @input="setTab({ body: $event.target.value })"></textarea>
          </template>
        </form>
        <div class="flex items-center gap-1 dashboard-settings px-2 py-1 whitespace-nowrap">
          <span class="font-semibold px-2">{{ canvas.cardTitle(card) }}</span>
          <template v-if="kind === 'block_table'">
            <button type="button" :class="tool" :title="$t('Add a row')" @click="addRow">+ {{ $t('Row') }}</button>
            <button type="button" :class="tool" :title="$t('Remove the last row')" :disabled="rows.length <= 1" @click="removeRow">− {{ $t('Row') }}</button>
            <button type="button" :class="tool" :title="$t('Add a column')" :disabled="columns >= 10" @click="addColumn">+ {{ $t('Column') }}</button>
            <button type="button" :class="tool" :title="$t('Remove the last column')" :disabled="columns <= 1" @click="removeColumn">− {{ $t('Column') }}</button>
            <button type="button" :class="[tool, content.header ? 'text-white' : '']" :title="$t('Header row')" @click="set({ header: !content.header })">{{ $t('Header') }}</button>
          </template>
          <template v-else-if="kind === 'block_tabs'">
            <button type="button" :class="tool" :title="$t('Add a tab')" :disabled="tabs.length >= 10" @click="addTab">+ {{ $t('Tab') }}</button>
            <button type="button" :class="tool" :title="$t('Remove this tab')" :disabled="tabs.length <= 1" @click="removeTab">− {{ $t('Tab') }}</button>
          </template>
          <button v-else-if="kind === 'block_search'" type="button" :class="[tool, content.button ? 'text-white' : '']" :title="$t('A button until it\'s clicked')" @click="set({ button: !content.button })">{{ $t('Button') }}</button>
          <button v-if="['block_panel', 'block_stat', 'block_button', 'block_tabs', 'block_feature'].includes(kind)" type="button" :class="[tool, formOpen ? 'text-white' : '']" :title="$t('Edit')" @click="formOpen = !formOpen">{{ $t('Edit') }}</button>
          <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Remove')" :aria-label="$t('Remove')" :disabled="canvas.saving" @click="canvas.removeCard(card)">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- Pickers: a hero, player, timeframes, game types, maps or roles that every arrow out of this block passes on; picked any time, not only in Customize -->
    <panel-box v-if="pickerTitle" class="page-piece" :style="fitted" :title="$t(pickerTitle)">
      <dashboard-picker-input class="nodrag nopan nowheel" :card="card" :stacked="kind !== 'block_ngs_team'"></dashboard-picker-input>
    </panel-box>

    <!-- Which of Hero and Team League a player's Storm League MMR started from -->
    <panel-box v-else-if="kind === 'block_old_league'" class="page-piece" :style="fitted" :title="$t('Starting League')">
      <template #title>
        <round-image :popup-hoverable="true" class="text-base" size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
          <p class="font-normal">{{ $t('Storm League replaced Hero League and Team League, so a player\'s Storm League MMR starts from their MMR in one of them: the one they played more. This card finds which, and passes it on as a game type, so a graph can show both as one.') }}</p>
          <a href="/FAQ#storm-league-start" class="inline-flex items-center mt-2 font-normal link-more" target="_blank">{{ $t('Read more in the FAQ') }}</a>
        </round-image>
      </template>
      <div class="nodrag nopan flex flex-col gap-4">
        <p v-if="!leaguePlayer" class="text-subtext">{{ $t('Draw an arrow into it from a player, or put it in a group with one.') }}</p>
        <template v-else>
          <span class="font-semibold text-white">{{ leaguePlayer.battletag }} <span class="text-subtext">({{ regionsmap[leaguePlayer.region] }})</span></span>
          <p v-if="!league" class="text-subtext">{{ $t('Loading data...') }}</p>
          <p v-else-if="!league.game_type" class="text-subtext">{{ $t('No Hero League or Team League games.') }}</p>
          <div v-else class="flex flex-wrap gap-2">
            <span v-for="(name, key) in { hl: 'Hero League', tl: 'Team League' }" :key="key" :class="['px-3 py-2 rounded-control bg-surface-2 font-semibold', key === league.game_type ? 'text-white outline outline-2 outline-teal' : 'text-subtext']">{{ $t(name) }}: {{ $t(':count games', { count: (league.games[key] || 0).toLocaleString('en-US') }) }}</span>
          </div>
        </template>
        <tab-button class="self-start" :tabs="stormTabs" :overridedefaultside="content.storm ? 'with' : 'alone'" small dark @tab-click="set({ storm: $event === 'with' })"></tab-button>
      </div>
    </panel-box>

    <!-- Several lists in, one out -->
    <panel-box v-else-if="combination" :title="$t('Combine')" class="page-piece" :style="fitted">
      <div class="nodrag nopan flex flex-col gap-4">
        <tab-button class="self-start" :tabs="howTabs" :overridedefaultside="content.how" small dark @tab-click="set({ how: $event })"></tab-button>
        <ol v-if="combination.inputs.length" class="flex flex-col gap-1 text-sm text-subtext">
          <li v-for="(input, index) in combination.inputs" :key="input.key"><span class="font-semibold text-white">{{ index + 1 }}.</span> {{ input.title }} ({{ input.values ? input.values.length : $t('Waiting') }})</li>
        </ol>
        <p v-else class="text-subtext">{{ $t('Draw two or more arrows into it, from cards with heroes, maps or roles.') }}</p>
        <div v-if="combination.items && combination.items.length" class="flex flex-wrap gap-2">
          <component
            :is="passing ? 'button' : 'span'"
            v-for="item in combination.items"
            :key="item"
            :type="passing ? 'button' : null"
            :class="['px-3 py-2 rounded-control bg-surface-2 font-semibold text-white', passing ? 'hover:brightness-125' : '', passing && item === combinePicked ? 'outline outline-2 outline-teal' : '']"
            @click="passing && (picked = item)"
          >
            <dashboard-recipe-key :group="combination.kind" :value="item" :text="combination.kind === 'map' ? $mapName(item) : $t(item)" :hero="heroNamed(item)"></dashboard-recipe-key>
          </component>
        </div>
        <p v-else-if="combination.items" class="text-subtext">{{ $t(noneTexts[content.how]) }}</p>
      </div>
    </panel-box>

    <dashboard-friends v-else-if="kind === 'block_friends'" class="page-piece" :style="fitted" :card="card"></dashboard-friends>
    <dashboard-match-players v-else-if="kind === 'block_match_players'" class="page-piece" :style="fitted" :card="card" :content="content" @change="set($event)"></dashboard-match-players>
    <dashboard-tracked v-else-if="kind === 'block_tracked'" class="page-piece" :style="fitted"></dashboard-tracked>

    <!-- Several cards' numbers in one table or chart -->
    <dashboard-mix v-else-if="kind === 'block_mix'" class="page-piece" :style="fitted" :card="card" :content="content" @change="set($event)"></dashboard-mix>

    <!-- The top of the site's player pages, their own heading and filters: whoever's picked and the filters go to the cards its arrows feed -->
    <div v-else-if="kind === 'block_player_top'" class="dashboard-page-top page-piece" :style="fitted">
      <!-- As the page's: on a tab above its first panel -->
      <div v-if="playerLoad && !page" class="absolute left-8 top-full w-[60rem] pointer-events-none">
        <!-- Fills the panel's rounded corner under the tab, which the page squares -->
        <div v-if="canvas.panelUnder(card)" class="absolute left-0 top-0 w-6 h-6 bg-surface"></div>
        <loading-component :compact="true" :tab="true" :textoverride="true">{{ playerLoad === 'polling' ? $t('This is taking longer than expected. A background task is computing your results. Please be patient.') : $t('Loading data...') }}</loading-component>
      </div>
      <player-page-top>
        <template #heading>
          <div v-if="!player || changing" class="nodrag nopan w-[28rem] px-8 flex flex-col gap-2">
            <h2 class="text-2xl font-bold">{{ $t('Find a player') }}</h2>
            <dashboard-player-search @pick="changing = false; set({ player: $event })"></dashboard-player-search>
          </div>
          <div v-else class="group relative">
            <page-heading :key="player.blizz_id" :class="canvas.editing ? 'pointer-events-none' : ''" :heading="content.title" :battletag="player.battletag" :region="String(player.region)" :blizzid="player.blizz_id" :regionstring="regionsmap[player.region]" :is-patreon="patreon" :is-owner="isOwner">
              <template v-if="heroView && pageHero" #aboveHeading>
                <hero-heading-select class="nodrag nopan nowheel" :heroes="dashboardPageDefaults.heroes" :value="pageHero.id" @hero-changed="setPageHero($event)"></hero-heading-select>
              </template>
            </page-heading>
            <div class="absolute bottom-full left-8 pb-1 flex gap-4 text-sm text-subtext opacity-0 group-hover:opacity-100 focus-within:opacity-100">
              <button type="button" class="nodrag nopan hover:text-white" @click="changing = true">{{ $t('Change player') }}</button>
              <!-- Its own pick, where a bigger group or an arrow has one for it -->
              <button v-if="content.player && canvas.linkedPlayer(card)" type="button" class="nodrag nopan hover:text-white" @click="set({ player: null })">{{ $t('Use linked player') }}</button>
            </div>
          </div>
        </template>
        <!-- Talents has none until a hero is picked -->
        <div v-if="!heroView || pageHero" class="w-full nodrag nopan nowheel">
          <filters
            :key="filterRun"
            :on-filter="pickFilters"
            :filters="dashboardFilters"
            :is-loading="!!playerLoad"
            :gametypedefault="gameTypes"
            :defaultseasons="content.season"
            :includegametypefull="true"
            :includemultiseason="true"
            :includegamedaterange="true"
            :hideadvancedfilteringbutton="true"
            v-bind="pageFilters"
          ></filters>
        </div>
      </player-page-top>
    </div>

    <!-- The top of a global page: the page's own heading and filters, which go to its card as the page's URL has them -->
    <div v-else-if="kind === 'block_global_top' && globalPage" class="dashboard-page-top page-piece" :style="fitted">
      <!-- Built once it's near the screen: a board can hold every page of the site -->
      <component :is="globalPage.component" v-if="near" :key="filterRun" v-bind="globalProps" :toponly="true" :toploading="canvas.topBusy(card)" @pick="pickGlobal"></component>
      <div v-else class="h-[12rem]"></div>
    </div>

    <!-- Table: the site's table markup; Customize edits a cell on double-click -->
    <div v-else-if="kind === 'block_table'" :style="fitted" class="page-piece bg-surface rounded-panel p-4">
      <table class="w-full rounded-table">
        <thead v-if="content.header">
          <tr>
            <th v-for="(cell, column) in rows[0]" :key="column" class="py-2 px-3" @dblclick.stop="editCell(0, column)">
              <input v-if="isEditing(0, column)" ref="cell" v-model="cellDraft" class="nodrag nopan w-full bg-transparent outline-none" @blur="saveCell" @keydown.enter="saveCell" @keydown.esc="editingCell = null">
              <template v-else>{{ cell }}</template>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in bodyRows" :key="index">
            <td v-for="(cell, column) in row" :key="column" class="py-2 px-3" @dblclick.stop="editCell(index + bodyStart, column)">
              <input v-if="isEditing(index + bodyStart, column)" ref="cell" v-model="cellDraft" class="nodrag nopan w-full bg-transparent outline-none" @blur="saveCell" @keydown.enter="saveCell" @keydown.esc="editingCell = null">
              <template v-else>{{ cell || (canvas.editing ? '·' : '') }}</template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <panel-box v-else-if="kind === 'block_panel'" class="page-piece" :style="fitted" :title="content.title">
      <p class="whitespace-pre-wrap break-words">{{ content.body || (canvas.editing ? $t('Edit to add text') : '') }}</p>
    </panel-box>

    <div v-else-if="kind === 'block_tabs'" :style="fitted" class="page-piece flex flex-col gap-3">
      <tab-button :tabs="tabButtons" :overridedefaultside="String(activeTab)" small @tab-click="activeTab = Number($event)"></tab-button>
      <panel-box>
        <p class="whitespace-pre-wrap break-words">{{ activeTabData?.body || (canvas.editing ? $t('Edit to add text') : '') }}</p>
      </panel-box>
    </div>

    <stat-box v-else-if="kind === 'block_stat'" :style="fitted" class="page-piece !m-0 w-full" :title="content.title" :value="content.value" :caption="content.caption"></stat-box>

    <!-- Its top corners fit a page background's -->
    <site-nav v-else-if="kind === 'block_nav'" :class="['rounded-t-panel', canvas.editing ? 'pointer-events-none' : '']" class="page-piece" :style="fitted"></site-nav>
    <!-- The home page's pieces; the title fills its width -->
    <site-title v-else-if="kind === 'block_title'" class="text-white" :style="{ fontSize: card.width / 11 + 'px' }"></site-title>
    <replay-ticker
      v-else-if="kind === 'block_ticker'"
      class="page-piece" :style="fitted"
      :ticker="dashboardPageDefaults.replays?.ticker"
      :maxreplayid="dashboardPageDefaults.replays?.max"
      :latestgamedate="dashboardPageDefaults.replays?.latest_game"
      :stale-minutes="dashboardPageDefaults.replays?.stale_minutes"
    ></replay-ticker>
    <!-- As a button it turns into the search, as on the home page -->
    <div v-else-if="kind === 'block_search' && content.button && !searchOpen" class="page-piece" :style="{ ...fitted, height: fitted.minHeight }" :class="['flex items-end', canvas.editing ? 'pointer-events-none' : '']">
      <custom-button :text="'Find Player'" :alt="'Find Player'" color="teal" :ignoreclick="true" class="flex-1 font-semibold" @click="openSearch"></custom-button>
    </div>
    <!-- On a board with the profile page, the player found is shown there -->
    <div v-else-if="kind === 'block_search' && canvas.hasPlayerPage" class="page-piece" :style="{ ...fitted, height: fitted.minHeight }" :class="['flex items-end', canvas.editing ? 'pointer-events-none' : '']">
      <dashboard-player-search ref="playerSearch" class="w-full" @pick="searchOpen = false; canvas.openPlayer($event)"></dashboard-player-search>
    </div>
    <search-component v-else-if="kind === 'block_search'" ref="playerSearch" class="page-piece" :style="fitted" type="alt" :class="['!mt-0 !py-0', canvas.editing ? 'pointer-events-none' : 'nodrag nopan']"></search-component>
    <feature-card v-else-if="kind === 'block_feature'" class="page-piece" :style="fitted" :class="canvas.editing ? 'pointer-events-none' : ''" :icon="'fa-solid fa-' + content.icon" :title="content.title || ''">
      {{ content.body }}
      <template #buttons>
        <custom-button v-for="(button, index) in shownButtons" :key="index" class="grow basis-auto font-semibold" :text="button.text" :href="button.href" color="teal" :ignoreclick="!button.href"></custom-button>
      </template>
    </feature-card>

    <!-- In Customize a button is only something to move -->
    <div v-else-if="kind === 'block_button'" class="page-piece" :style="fitted" :class="canvas.editing ? 'pointer-events-none' : ''">
      <custom-button :text="content.text || $t('Button')" :href="safeHref" :color="content.color" :ignoreclick="!safeHref"></custom-button>
    </div>

    <div
      v-if="canvas.editing && selected"
      class="nodrag nopan absolute top-1/2 -right-4 -translate-y-1/2 w-2 h-16 rounded-full bg-surface-3 hover:bg-teal cursor-ew-resize touch-none"
      :title="$t('Drag to resize')"
      :aria-label="$t('Drag to resize')"
      @pointerdown.stop.prevent="canvas.startResize(card, $event)"
    ></div>
  </div>
</template>

<script>
import { Handle } from '@vue-flow/core';
import { globalPageProps } from '../../utils/globalPageProps';
import { LIST_PICKERS } from '../../utils/pickers';

// A web address or a page of this site, nothing else (no javascript: links)
const SAFE_LINK = /^(https?:\/\/|\/)/i;

export default {
  name: 'DashboardBlockNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas', 'dashboardFetch', 'dashboardFilters', 'dashboardPageDefaults', 'regionsmap'],
  props: {
    // Vue Flow's node data: { card }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
  },
  data() {
    return {
      sides: ['top', 'right', 'bottom', 'left'],
      formOpen: false,
      // A global page's top has come near the screen
      near: false,
      // Goes up when its filters are set from outside it, to start its dropdowns again
      filterRun: 0,
      // Times Filter was pressed on a global page's top: the same filters load again too
      runs: 0,
      searchOpen: false,
      activeTab: 0,
      // [row, column] of the table cell being typed into
      editingCell: null,
      cellDraft: '',
      linkError: false,
      // The page top's player search, over its name
      changing: false,
      patreon: false,
      // The one clicked in a Combine
      picked: null,
      inView: false,
      howTabs: [
        { key: 'all', text: 'In all' },
        { key: 'any', text: 'In any' },
        { key: 'first', text: 'Only in the first' },
      ],
      noneTexts: { all: 'Nothing is in all of them.', any: 'All of them are empty.', first: 'Everything in the first is in the others too.' },
      field: 'nodrag nopan nowheel w-full rounded !bg-surface-3 px-2 py-1.5 text-white placeholder:text-subtext focus:outline-none',
      tool: 'nodrag text-subtext hover:text-white px-2 py-1 text-sm font-semibold disabled:opacity-40',
      colorTabs: [
        { key: 'teal', text: 'Teal' },
        { key: 'blue', text: 'Blue' },
        { key: 'red', text: 'Red' },
      ],
    };
  },
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
    card() {
      return this.data.card;
    },
    kind() {
      return this.card.card_type;
    },
    content() {
      return { ...this.canvas.cardTypes.items[this.kind]?.content, ...this.card.content };
    },
    // A piece of a page, the size it is in a window 2560 wide
    fitted() {
      const zoom = this.canvas.fit;
      return { zoom, width: this.card.width / zoom + 'px', minHeight: this.card.height ? this.card.height / zoom + 'px' : null };
    },
    // A player page's top has an empty strip above its filters (PlayerPageTop's padding): arrows join under it
    topHandle() {
      return this.kind === 'block_player_top' ? { top: `calc(2.75rem * ${this.canvas.fit})` } : null;
    },
    toolbarShown() {
      return this.canvas.editing && this.selected && this.canvas.selectedCount === 1;
    },
    rows() {
      return this.content.rows || [['']];
    },
    columns() {
      return Math.max(...this.rows.map(row => row.length));
    },
    bodyStart() {
      return this.content.header ? 1 : 0;
    },
    bodyRows() {
      return this.rows.slice(this.bodyStart);
    },
    tabs() {
      return this.content.tabs || [];
    },
    tabButtons() {
      return this.tabs.map((tab, index) => ({ key: String(index), text: tab.label || '…' }));
    },
    activeTabData() {
      return this.tabs[Math.min(this.activeTab, this.tabs.length - 1)] || null;
    },
    // The pickers that are one list to tick
    listPicker() {
      return LIST_PICKERS[this.kind] || null;
    },
    pickerTitle() {
      return { block_hero: 'Hero', block_player: 'Player', block_timeframe: 'Timeframes', block_ngs_team: 'Their Team' }[this.kind] || this.listPicker?.text || null;
    },
    combination() {
      return this.kind === 'block_combine' ? this.canvas.combined(this.card) : null;
    },
    // The first until another's clicked, or once that one's gone
    combinePicked() {
      const items = this.combination?.items || [];
      return items.includes(this.picked) ? this.picked : items[0] ?? null;
    },
    passing() {
      return !this.canvas.editing && this.canvas.hasOutbound(this.card.key);
    },
    // What's in it comes from other cards
    gathers() {
      return ['block_combine', 'block_mix'].includes(this.kind);
    },
    // Seen and readable, so the cards it takes from load
    reads() {
      return this.gathers && this.inView && this.canvas.placed && this.canvas.readable(this.card);
    },
    // As text: the same list again is nothing new
    combineText() {
      return this.combination && JSON.stringify([this.combination.kind, this.combination.items, this.combinePicked]);
    },
    // A feature card's buttons that have text
    shownButtons() {
      return (this.content.buttons || []).filter(button => button.text).map(button => ({ text: button.text, href: SAFE_LINK.test(button.href || '') ? button.href : undefined }));
    },
    // As the player pages: the account's own choice, else all of them
    gameTypes() {
      const linked = this.linkedTypes?.types;
      return this.content.game_type || (linked && (this.byType ? linked.slice(0, 1) : linked)) || this.dashboardPageDefaults[this.byType ? 'mmr_game_types' : 'player_game_types'] || [];
    },
    // Until game types are picked: what a picker or Starting League passes it, if one does
    linkedTypes() {
      return this.kind === 'block_player_top' && !this.content.game_type ? this.canvas.linkedTypes(this.card) : null;
    },
    leaguePlayer() {
      return this.kind === 'block_old_league' ? this.canvas.linkedPlayer(this.card) : null;
    },
    league() {
      return this.leaguePlayer && this.canvas.oldLeague(this.leaguePlayer);
    },
    leagueTypes() {
      return this.kind === 'block_old_league' ? JSON.stringify(this.canvas.startingTypes(this.card).types) : null;
    },
    stormTabs() {
      return [{ key: 'with', text: this.$t('With Storm League') }, { key: 'alone', text: this.$t('Alone') }];
    },
    // Its cards wait for that, so they don't load twice
    typesReady() {
      return !this.linkedTypes || !this.player || this.linkedTypes.ready;
    },
    startTypes() {
      return this.linkedTypes && this.typesReady ? this.gameTypes.join() : null;
    },
    // Loading of the cards it feeds
    playerLoad() {
      return this.kind === 'block_player_top' && this.player ? this.canvas.playerLoad(this.player, this.content.page) : null;
    },
    // A page top's own player, or the one its bigger group or an arrow gives it
    player() {
      return this.content.player || (this.kind === 'block_player_top' ? this.canvas.linkedPlayer(this.card) : null);
    },
    filterText() {
      const { player, title, ...filters } = this.content;
      return JSON.stringify(filters);
    },
    // Which player page it's the top of (config player_pages), for the filters that page has; the profile's have none more
    page() {
      return this.canvas.cardTypes.player_pages[this.content.page] || null;
    },
    // Which global page it's the top of (config global_pages)
    globalPage() {
      return this.canvas.cardTypes.global_pages[this.content.page] || null;
    },
    globalProps() {
      const { query, hero, ally_enemy: allyEnemy } = this.content;
      return {
        ...globalPageProps(this.globalPage, { filters: this.dashboardFilters, defaults: this.dashboardPageDefaults, query, hero, allyEnemy }),
        ...(this.content.page === 'ngs_scouting_report' ? { teamcard: this.canvas.hasTeamCard(this.card) } : {}),
      };
    },
    reportTeam() {
      const top = this.kind === 'block_ngs_team' && this.canvas.reportTop(this.card);
      return top ? new URLSearchParams(top.content?.query || '').get('team') : null;
    },
    // What it passes on: its page takes the query, and any other global card the timeframes and game types in it
    globalPass() {
      if (this.kind !== 'block_global_top' || !this.globalPage) {
        return null;
      }
      const { query, hero, ally_enemy: allyEnemy } = this.content;
      const values = this.globalProps.urlparameters;
      const list = key => values[key]?.split(',').filter(Boolean) || [];
      return {
        hero: hero || values.hero || null,
        page_filters: { page_query: query || '', run: this.runs, ...(allyEnemy ? { ally_enemy: allyEnemy } : {}) },
        timeframe: { timeframe: list('timeframe'), timeframe_type: values.timeframe_type || null },
        game_type: list('game_type').length ? list('game_type') : this.globalProps.gametypedefault,
      };
    },
    // The MMR page: one game type, and a player's, hero's, role's or map's MMR
    byType() {
      return !!this.page?.props?.playerheroroletype;
    },
    // The Talents page: a hero's once one is picked, above its heading instead of in the filters
    heroView() {
      return !!this.page?.hero_view;
    },
    pageHero() {
      return (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === this.content.more?.hero) || null;
    },
    pageFilters() {
      if (!this.page) {
        return {};
      }
      const { hero, role, game_map: map, minimumgames, groupsize, result, ff_battletag: ffBattletag, ff_blizzid: ffBlizzid, ff_region: ffRegion } = this.content.more || {};
      const has = key => this.page.filters.includes(key);
      const ids = (Array.isArray(hero) ? hero : [hero]).map(name => this.dashboardFilters.heroes.find(item => item.name === name)?.code).filter(Boolean);
      const many = this.page.props?.multiheroandrole;
      return {
        ...(this.page.props || {}),
        includehero: has('hero') && !this.byType && !this.heroView,
        heroinput: many ? ids : ids[0],
        includerole: has('role') && !this.byType,
        roleinput: role,
        includegamemap: has('game_map') && !this.byType,
        gamemapinput: map,
        ...(this.byType ? { gamemapinput: null, mapinput: map?.[0], playertypeinput: (hero && 'Hero') || (role && 'Role') || (map?.length && 'Map') || 'Player' } : {}),
        includeminimumgames: has('minimumgames'),
        minimumgamesdefault: String(minimumgames || 0),
        includegroupsize: has('groupsize'),
        ...(has('groupsize') ? { groupSizeDefaultValue: groupsize || 'All' } : {}),
        includeresult: has('result'),
        resultinput: result,
        ...(has('ff_battletag') ? { matchhistorybattletagsearch: true, ffbattletaginput: ffBattletag, ffblizzidinput: ffBlizzid, ffregioninput: ffRegion, ffprofileblizzid: this.player?.blizz_id } : {}),
      };
    },
    isOwner() {
      const { battletag, blizz_id: blizzId, region } = this.player;
      return battletag === 'Zemill' && Number(blizzId) === 67280 && Number(region) === 1;
    },
    safeHref() {
      return SAFE_LINK.test(this.content.href || '') ? this.content.href : undefined;
    },
  },
  watch: {
    // A picker offers its hero (player) to the cards its arrows feed
    'content.hero': {
      handler(hero) {
        if (this.kind === 'block_hero' && hero) {
          this.canvas.publish(this.card, 'hero', hero);
        }
      },
      immediate: true,
    },
    combineText: {
      handler(text) {
        if (text) {
          const [kind, items, picked] = JSON.parse(text);
          ['hero', 'map', 'role'].forEach(each => {
            this.canvas.publish(this.card, each, each === kind ? picked : null);
            this.canvas.publish(this.card, `all_${each}`, each === kind ? items : null);
          });
        }
      },
      immediate: true,
    },
    reads(reads) {
      this.canvas.setActive(this.card.key, reads);
    },
    globalPass: {
      handler(pass) {
        Object.entries(pass || {}).forEach(([kind, value]) => this.canvas.publish(this.card, kind, value));
      },
      immediate: true,
    },
    player: {
      handler(player, before) {
        if (['block_player', 'block_player_top'].includes(this.kind) && (player || before) && JSON.stringify(player) !== JSON.stringify(before)) {
          if (this.typesReady) {
            this.canvas.publish(this.card, 'player', player);
          }
          if (player) {
            this.loadFlair(player);
          }
        }
      },
      immediate: true,
    },
    'content.friend': {
      handler(friend, before) {
        if (this.kind === 'block_friends' && (friend || before)) {
          this.canvas.publish(this.card, 'player', friend);
        }
      },
      immediate: true,
    },
    // Their team in the report it's joined to, which its arrow shows
    reportTeam: {
      handler(team) {
        if (this.kind === 'block_ngs_team') {
          this.canvas.publish(this.card, 'ngs_team', team);
        }
      },
      immediate: true,
    },
    leaguePlayer: {
      handler(player) {
        if (player && !this.league) {
          this.canvas.loadOldLeague(player);
        }
      },
      immediate: true,
    },
    leagueTypes: {
      handler(types) {
        if (types) {
          this.canvas.publish(this.card, 'game_type', JSON.parse(types));
        }
      },
      immediate: true,
    },
    // Known now, another player's, or no longer passed to it
    startTypes(types) {
      if (this.typesReady && (types !== null || !this.content.game_type)) {
        this.canvas.publish(this.card, 'game_type', this.gameTypes.length ? this.gameTypes : null);
        this.canvas.publish(this.card, 'player', this.player);
        this.filterRun += 1;
      }
    },
    // Nothing picked is passed on too: the latest timeframe. No game type, map or role isn't: the cards wait, or use their own
    'card.content': {
      handler() {
        if (this.kind === 'block_timeframe') {
          this.canvas.publish(this.card, 'timeframe', { timeframe: this.content.timeframe || [], timeframe_type: this.content.timeframe_type || null });
        }
        if (this.kind === 'block_player_top') {
          // Set from outside it (a link with filters, undo): its dropdowns start again on them
          if (this.pickedText !== undefined && this.pickedText !== this.filterText) {
            this.filterRun += 1;
          }
          this.pickedText = this.filterText;
          const { season, start_date: from, end_date: to } = this.content;
          if (this.typesReady) {
            this.canvas.publish(this.card, 'game_type', this.gameTypes.length ? this.gameTypes : null);
          }
          this.canvas.publish(this.card, 'season', season?.length ? season : null);
          const more = Object.entries(this.content.more || {}).filter(([, value]) => value !== null && value !== '' && !(Array.isArray(value) && !value.length));
          this.canvas.publish(this.card, 'page_filters', more.length ? Object.fromEntries(more) : null);
          this.canvas.publish(this.card, 'dates', from || to ? { ...(from ? { start_date: from } : {}), ...(to ? { end_date: to } : {}) } : null);
        }
        if (this.kind === 'block_global_top') {
          // Set from outside it: the page's own component starts again on it
          if (this.pickedText !== undefined && this.pickedText !== this.globalText() && !this.globalPage?.live) {
            this.filterRun += 1;
          }
          this.pickedText = this.globalText();
        }
        if (this.listPicker) {
          const picked = this.content[this.listPicker.key];
          this.canvas.publish(this.card, this.listPicker.pass, picked?.length ? picked : null);
        }
      },
      immediate: true,
    },
    formOpen(open) {
      if (open) {
        this.$nextTick(() => this.canvas.showForm(this.$refs.form));
      }
    },
    toolbarShown(shown) {
      if (!shown) {
        this.formOpen = false;
      }
    },
  },
  mounted() {
    if (this.gathers) {
      this.nearObserver = new IntersectionObserver(entries => {
        this.inView = entries[entries.length - 1].isIntersecting;
      }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '200px' });
      this.nearObserver.observe(this.$el);
      return;
    }
    if (this.kind !== 'block_global_top') {
      return;
    }
    this.nearObserver = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        this.nearObserver.disconnect();
        this.near = true;
      }
    }, { root: this.$el.closest('.vue-flow__viewport'), rootMargin: '1000px' });
    this.nearObserver.observe(this.$el);
  },
  beforeUnmount() {
    this.nearObserver?.disconnect();
    if (this.reads) {
      this.canvas.setActive(this.card.key, false);
    }
  },
  methods: {
    heroNamed(name) {
      return (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === name) || null;
    },
    // Matchup Talents' heroes are picked in its card, and its top has nothing of them
    globalText() {
      return JSON.stringify([this.content.query || '', this.globalPage?.pair ? null : this.content.hero || null]);
    },
    pickGlobal(patch) {
      if ('query' in patch) {
        this.runs += 1;
      }
      const next = { ...this.content, ...patch };
      this.pickedText = JSON.stringify([next.query || '', this.globalPage.pair ? null : next.hero || null]);
      this.set(patch);
    },
    openSearch() {
      this.searchOpen = true;
      this.$nextTick(() => this.$refs.playerSearch?.$refs.input?.focus());
    },
    set(patch) {
      this.canvas.setContent(this.card, patch);
    },
    pickFilters({ single, multi, ffBattletag, ffBlizzid, ffRegion }) {
      const name = id => this.dashboardFilters.heroes.find(hero => hero.code === id)?.name;
      // Group Size, Result and Minimum Games only come once they're changed; until then the picked ones stand
      const kept = (key, field, none) => (single[field] === undefined ? this.content.more?.[key] ?? null : (single[field] && String(single[field]) !== none ? single[field] : null));
      const ofType = (type, value) => (!this.byType || single.Type === type ? value : null);
      const picks = {
        hero: () => (this.heroView ? this.pageHero?.name || null : ofType('Hero', this.page.props?.multiheroandrole ? (multi.Heroes || []).map(name).filter(Boolean) : name(single.Heroes) || null)),
        role: () => ofType('Role', this.page.props?.multiheroandrole ? [...(multi.Role || [])] : single.Role || null),
        game_map: () => (this.byType ? [ofType('Map', single.Map)].filter(Boolean) : [...(multi.Map || [])]),
        minimumgames: () => kept('minimumgames', 'Minimum Games', '0'),
        groupsize: () => kept('groupsize', 'Group Size', 'All'),
        result: () => kept('result', 'Result', ''),
        ff_battletag: () => ffBattletag || null,
        ff_blizzid: () => ffBlizzid || null,
        ff_region: () => ffRegion || null,
      };
      const patch = {
        game_type: this.byType ? [single['Game Type']].filter(Boolean) : [...(multi['Game Type'] || [])],
        season: [...(multi.Season || [])],
        start_date: single['From Date'] || null,
        end_date: single['To Date'] || null,
        ...(this.page ? { more: Object.fromEntries(this.page.filters.map(key => [key, picks[key]()])) } : {}),
      };
      // The same ones it started on: another player still gets their own
      if (this.linkedTypes && [...patch.game_type].sort().join() === [...this.gameTypes].sort().join()) {
        patch.game_type = null;
      }
      const { player, title, ...before } = this.content;
      this.pickedText = JSON.stringify({ ...before, ...patch });
      this.set(patch);
    },
    setPageHero(id) {
      this.set({ more: { ...this.content.more, hero: this.dashboardPageDefaults.heroes.find(hero => hero.id === id)?.name || null } });
    },
    // The star beside a Patreon subscriber's name
    async loadFlair(player) {
      if (this.kind !== 'block_player_top') {
        return;
      }
      this.patreon = false;
      const flair = await this.dashboardFetch('/api/v2/dashboard/flair', { blizz_id: player.blizz_id, region: player.region }).catch(() => null);
      this.patreon = !!flair?.patreon && player.blizz_id === this.player?.blizz_id;
    },
    setLink(href) {
      this.linkError = href !== '' && !SAFE_LINK.test(href);
      if (!this.linkError) {
        this.set({ href });
      }
    },
    setButton(index, patch) {
      this.linkError = !!patch.href && !SAFE_LINK.test(patch.href);
      if (!this.linkError) {
        this.set({ buttons: [0, 1].map(at => ({ text: '', href: '', ...this.content.buttons[at], ...(at === index ? patch : {}) })) });
      }
    },
    // Table
    setRows(rows) {
      this.set({ rows });
    },
    addRow() {
      if (this.rows.length < 30) {
        this.setRows([...this.rows, Array(this.columns).fill('')]);
      }
    },
    removeRow() {
      this.setRows(this.rows.slice(0, -1));
    },
    addColumn() {
      this.setRows(this.rows.map(row => [...row, '']));
    },
    removeColumn() {
      this.setRows(this.rows.map(row => row.slice(0, -1)));
    },
    isEditing(row, column) {
      return this.editingCell?.[0] === row && this.editingCell?.[1] === column;
    },
    editCell(row, column) {
      if (!this.canvas.editing) {
        return;
      }
      this.editingCell = [row, column];
      this.cellDraft = this.rows[row]?.[column] || '';
      this.$nextTick(() => {
        const input = Array.isArray(this.$refs.cell) ? this.$refs.cell[0] : this.$refs.cell;
        input?.focus();
      });
    },
    saveCell() {
      if (!this.editingCell) {
        return;
      }
      const [row, column] = this.editingCell;
      this.editingCell = null;
      if ((this.rows[row]?.[column] || '') !== this.cellDraft) {
        this.setRows(this.rows.map((cells, index) => (index === row ? cells.map((cell, at) => (at === column ? this.cellDraft.slice(0, 200) : cell)) : cells)));
      }
    },
    // Tabs
    setTab(patch) {
      const index = Math.min(this.activeTab, this.tabs.length - 1);
      this.set({ tabs: this.tabs.map((tab, at) => (at === index ? { ...tab, ...patch } : tab)) });
    },
    addTab() {
      this.set({ tabs: [...this.tabs, { label: `Tab ${this.tabs.length + 1}`, body: '' }] });
      this.activeTab = this.tabs.length;
    },
    removeTab() {
      const index = Math.min(this.activeTab, this.tabs.length - 1);
      this.set({ tabs: this.tabs.filter((tab, at) => at !== index) });
      this.activeTab = Math.max(0, index - 1);
    },
  },
};
</script>
