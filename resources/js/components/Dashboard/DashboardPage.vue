<template>
  <!-- The board: a canvas filling the window under the nav, panned and zoomed like a whiteboard; the minimap top right, opposite the toolbar -->
  <div class="relative flex-1 min-h-[30rem] flex">
    <!-- Customize: every page of the site down the left, in the nav's groups; the picked page's panels and stats beside it -->
    <aside v-if="editing && sidebarOpen" class="dashboard-sidebar shrink-0 flex bg-surface max-md:absolute max-md:inset-y-0 max-md:left-0 max-md:z-20 max-md:max-w-full">
      <nav class="w-56 shrink-0 overflow-y-auto p-2 flex flex-col gap-2 border-r border-surface-3" :aria-label="$t('Pages')">
        <!-- Each group a bar of its own, folded shut until opened -->
        <div v-for="group in catalogPages" :key="group.key" class="flex flex-col gap-1 rounded-control bg-surface-1">
          <button
            type="button"
            class="flex items-center justify-between gap-2 px-3 py-2.5 rounded-control text-sm font-bold uppercase hover:bg-surface-2"
            :aria-expanded="!!openGroups[group.key]"
            @click="openGroups[group.key] = !openGroups[group.key]"
          >
            <span>{{ $t(group.name) }} <span class="text-subtext font-normal normal-case">{{ group.pages.length }}</span></span>
            <basil-icon name="arrow" :class="['text-xs transition-transform', openGroups[group.key] ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon>
          </button>
          <template v-if="openGroups[group.key]">
          <button
            v-for="page in group.pages"
            :key="page.key"
            type="button"
            :class="['mx-1 text-left rounded-control px-3 py-2 font-semibold flex items-center justify-between gap-2', catalogPage === page.key ? 'bg-teal text-white' : 'hover:bg-surface-2', page.count ? '' : 'text-subtext']"
            @click="catalogPage = page.key; catalogSearch = ''"
          >
            <span>{{ $t(page.name) }}</span>
            <span v-if="page.count" class="text-xs opacity-75">{{ page.count }}</span>
          </button>
          <span class="h-1"></span>
          </template>
        </div>
      </nav>
      <div class="relative shrink-0 overflow-y-auto p-4 flex flex-col gap-6 max-md:!w-64" :style="{ width: sidebarWidth + 'px' }">
        <div class="flex items-center justify-between gap-2">
          <h3 class="text-xl font-bold">{{ $t(cardTypes.pages[catalogPage]?.name || '') }}</h3>
          <button type="button" class="text-subtext hover:text-white p-1" :title="$t('Hide pages')" :aria-label="$t('Hide pages')" @click="sidebarOpen = false">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
        <div v-if="pagePanels.length" class="relative">
          <basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-subtext pointer-events-none"></basil-icon>
          <input
            v-model="catalogSearch"
            type="text"
            :placeholder="$t('Search this page')"
            :aria-label="$t('Search this page')"
            class="w-full h-[2.5rem] rounded !bg-surface-3 pl-9 pr-2 text-white placeholder:text-subtext focus:outline-none"
          />
        </div>
        <p v-if="!pagePanels.length" class="text-subtext">{{ $t('Nothing from this page can be added yet.') }}</p>
        <p v-else-if="!catalogPanels.length" class="text-subtext">{{ $t('Nothing matches that search.') }}</p>
        <!-- One section per panel of the page, folded shut until opened unless it's the only one; a search opens every section it finds something in -->
        <div v-for="panel in catalogPanels" :key="panel.name" class="flex flex-col gap-2">
          <button
            type="button"
            class="flex items-center justify-between gap-2 font-bold text-left hover:text-white"
            :aria-expanded="sectionOpen(panel.name)"
            @click="toggleSection(panel.name)"
          >
            <span>{{ $t(panel.name) }} <span class="text-subtext font-normal text-sm">{{ panel.types.length }}</span></span>
            <basil-icon name="arrow" :class="['text-xs transition-transform', sectionOpen(panel.name) ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon>
          </button>
          <div v-if="sectionOpen(panel.name)" class="grid grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] gap-2">
            <button
              v-for="type in panel.types"
              :key="type.key"
              type="button"
              class="bg-surface-1 hover:bg-surface-2 rounded-control p-3 text-left flex flex-col gap-1"
              @click="type.blueprint ? startBlueprint(type.key) : (cardTypes.items[type.key] ? addItem(type.key) : openSettings(type.key))"
            >
              <span class="font-semibold">{{ $t(type.title) }}</span>
              <span class="text-sm text-subtext">{{ catalogHint(type) }}</span>
            </button>
          </div>
        </div>
      </div>
      <!-- Width: drag the edge; wider shows the tiles in more columns -->
      <div
        class="w-1.5 shrink-0 cursor-col-resize bg-surface-3 hover:bg-teal touch-none max-md:hidden"
        :title="$t('Drag to resize')"
        :aria-label="$t('Drag to resize')"
        @pointerdown.prevent="startSidebarResize"
      ></div>
    </aside>

    <div ref="canvasBox" class="relative flex-1 min-w-0">
    <!-- Vue Flow's own CSS makes it relative at 100% height, so it fills this box rather than being placed itself -->
    <div class="absolute inset-0">
    <VueFlow
      id="dashboard"
      :class="['dashboard-canvas', editing ? 'dashboard-editing' : '', arrowPicked ? 'dashboard-arrow-picked' : '']"
      :nodes-draggable="editing && !saving"
      :elements-selectable="editing"
      :nodes-connectable="editing"
      :edges-updatable="editing"
      connection-mode="loose"
      :connection-line-style="{ stroke: '#ffffff', strokeWidth: 2 }"
      :min-zoom="minZoom"
      :max-zoom="maxZoom"
      :pan-on-scroll="true"
      :zoom-on-scroll="false"
      :zoom-on-pinch="true"
      :zoom-on-double-click="false"
      :delete-key-code="null"
      :disable-keyboard-a11y="true"
      @nodes-initialized="onNodesInitialized"
      @node-drag-start="onDragStart"
      @node-drag="onDrag"
      @node-drag-stop="onDragStop"
      @selection-drag-start="onDragStart"
      @selection-drag="onDrag"
      @selection-drag-stop="onDragStop"
      @connect-start="onConnectStart"
      @connect="onConnect"
      @connect-end="onConnectEnd"
      :connect-on-click="false"
      @edge-update-start="onEdgeUpdateStart"
      @edge-update="onEdgeUpdate"
      @edge-double-click="onEdgeDoubleClick"
    >
      <template #node-point>
        <dashboard-point-node></dashboard-point-node>
      </template>
      <template #edge-arrow="edge">
        <dashboard-arrow-edge v-bind="edge"></dashboard-arrow-edge>
      </template>
      <template #node-block="node">
        <dashboard-block-node :data="node.data" :selected="node.selected"></dashboard-block-node>
      </template>
      <template #node-item="node">
        <dashboard-item-node :data="node.data" :selected="node.selected"></dashboard-item-node>
      </template>
      <template #node-dashboard="node">
        <dashboard-card-node :data="node.data" :selected="node.selected"></dashboard-card-node>
      </template>

      <Background variant="dots" :gap="unit" :size="1.5" pattern-color="rgba(255, 255, 255, 0.15)"></Background>
      <MiniMap position="top-right" pannable zoomable :node-color="minimapColour" mask-color="rgba(0, 0, 0, 0.55)" class="dashboard-minimap"></MiniMap>

      <Panel position="top-left" class="flex flex-col gap-3 items-start max-w-[calc(100vw-2rem)]">
        <div class="flex flex-wrap items-center gap-3">
          <custom-button v-if="!readonly && !editing && !cardList.length" color="teal" text="Add card" :ignoreclick="true" @click="setEditing(true)"></custom-button>
          <custom-button v-if="editing && !sidebarOpen" color="teal" text="Add card" :ignoreclick="true" @click="sidebarOpen = true"></custom-button>
          <div v-if="editing" class="flex items-center gap-1 bg-surface-1 rounded-control px-1 py-1 shadow-lg">
            <button
              v-for="tool in itemTools"
              :key="tool.key"
              type="button"
              class="text-subtext hover:text-white p-2"
              :title="$t(tool.text)"
              :aria-label="$t(tool.text)"
              :disabled="saving"
              @click="addItem(tool.key)"
            >
              <i :class="['fa-solid', tool.icon]"></i>
            </button>
          </div>
          <custom-button v-if="!readonly && (cardList.length || editing)" :text="editing ? 'Done' : 'Customize'" :ignoreclick="true" @click="setEditing(!editing)"></custom-button>
          <custom-button :text="navHidden ? 'Show nav' : 'Hide nav'" :ignoreclick="true" @click="toggleNav"></custom-button>
          <!-- Sharing: read-only by link, on or off, a new link, and a link to the current view -->
          <div v-if="!readonly" class="relative">
            <custom-button text="Share" :ignoreclick="true" @click="shareOpen = !shareOpen; boardMenuOpen = false"></custom-button>
            <div v-if="shareOpen" class="absolute top-full left-0 mt-2 w-96 max-w-[calc(100vw-2rem)] bg-surface-1 rounded-control shadow-lg p-4 flex flex-col gap-3 z-10">
              <p class="text-sm text-subtext">{{ boardInfo.share_token ? $t('Anyone with the link can view this board. They can\'t change it.') : $t('Turn on sharing to give anyone a read-only link to this board.') }}</p>
              <template v-if="boardInfo.share_token">
                <div class="flex gap-2">
                  <input :value="shareUrl" readonly class="flex-1 min-w-0 h-[2.25rem] rounded !bg-surface-3 px-2 text-white text-sm" @focus="$event.target.select()">
                  <custom-button color="teal" text="Copy" size="small" :ignoreclick="true" @click="copy(shareUrl)"></custom-button>
                </div>
                <div class="flex flex-wrap gap-2">
                  <custom-button text="Copy link to this view" size="small" :ignoreclick="true" @click="copy(viewLink(shareUrl))"></custom-button>
                  <custom-button text="New link" size="small" :ignoreclick="true" @click="setSharing(true, true)"></custom-button>
                  <custom-button text="Stop sharing" size="small" :ignoreclick="true" @click="setSharing(false)"></custom-button>
                </div>
              </template>
              <custom-button v-else color="teal" text="Turn on sharing" :ignoreclick="true" @click="setSharing(true)"></custom-button>
              <p v-if="copied" class="text-sm text-win">{{ $t('Link copied.') }}</p>
            </div>
          </div>
        </div>
        <p v-if="error" class="text-red bg-surface-1 rounded-control px-3 py-2">{{ error }}</p>
      </Panel>

      <!-- Zoom: out, slider, in, the level (click for 100%), fit the board, and the controls legend -->
      <Panel position="bottom-center" class="flex flex-col items-center gap-2">
        <div v-if="spotsOpen" class="bg-surface-1 rounded-control p-4 shadow-lg text-sm w-96 max-w-[calc(100vw-2rem)] flex flex-col gap-2">
          <h4 class="font-bold">{{ $t('Saved spots') }}</h4>
          <p v-if="!spots.length" class="text-subtext">{{ readonly ? $t('This board has no saved spots.') : $t('Save the current view as a spot to jump back to it, or share a link to it.') }}</p>
          <div v-for="spot in spots" :key="spot.id" class="flex items-center gap-2">
            <button type="button" class="flex-1 min-w-0 text-left truncate font-semibold hover:text-teal" @click="goTo(spot)">{{ spot.name }}</button>
            <button v-if="shareUrl || !readonly" type="button" class="text-subtext hover:text-white p-1" :title="$t('Copy link')" :aria-label="$t('Copy link')" @click="copy(spotLink(spot))">
              <i class="fa-solid fa-copy"></i>
            </button>
            <button v-if="!readonly" type="button" class="text-subtext hover:text-white p-1" :title="$t('Remove')" :aria-label="$t('Remove')" @click="removeSpot(spot)">
              <basil-icon name="cross"></basil-icon>
            </button>
          </div>
          <form v-if="!readonly" class="flex gap-2 pt-1" @submit.prevent="saveSpot">
            <input v-model="spotName" type="text" maxlength="60" :placeholder="$t('Name this view')" class="flex-1 min-w-0 h-[2.25rem] rounded !bg-surface-3 px-2 text-white placeholder:text-subtext focus:outline-none">
            <custom-button color="teal" text="Save spot" size="small" :ignoreclick="true" @click="saveSpot"></custom-button>
          </form>
          <p v-if="copied" class="text-win">{{ $t('Link copied.') }}</p>
        </div>
        <div v-if="legendOpen" class="bg-surface-1 rounded-control p-4 shadow-lg text-sm w-80 max-w-[calc(100vw-2rem)]">
          <h4 class="font-bold mb-2">{{ $t('Controls') }}</h4>
          <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            <dt class="text-subtext">{{ $t('Drag empty space') }}</dt><dd>{{ $t('Move around') }}</dd>
            <dt class="text-subtext">{{ $t('Scroll') }}</dt><dd>{{ $t('Move around') }}</dd>
            <dt class="text-subtext">{{ $t('Ctrl + scroll, or pinch') }}</dt><dd>{{ $t('Zoom') }}</dd>
            <dt class="text-subtext">{{ $t('Click a card') }}</dt><dd>{{ $t('Select it (Customize)') }}</dd>
            <dt class="text-subtext">{{ $t('Drag a card') }}</dt><dd>{{ $t('Move it (Customize)') }}</dd>
            <dt class="text-subtext">{{ $t('Drag its right edge') }}</dt><dd>{{ $t('Change its width (Customize)') }}</dd>
            <dt class="text-subtext">{{ $t('Shift + drag') }}</dt><dd>{{ $t('Select several (Customize)') }}</dd>
            <dt class="text-subtext">{{ $t('Ctrl + click') }}</dt><dd>{{ $t('Add to the selection (Customize)') }}</dd>
          </dl>
        </div>
        <div class="flex items-stretch gap-3">
          <!-- The board, beside the zoom bar: its name opens the list of boards (New, Rename, Delete) upwards; a shared board just shows its name -->
          <div class="relative flex">
            <span v-if="readonly" class="flex items-center gap-2 bg-surface-1 rounded-control px-4 shadow-lg font-semibold">
              {{ boardInfo.name }} <span class="text-xs text-subtext font-normal">{{ $t('Read-only') }}</span>
            </span>
            <button
              v-else
              type="button"
              class="flex items-center gap-2 bg-surface-1 hover:bg-surface-2 rounded-control px-4 shadow-lg font-semibold"
              :aria-expanded="boardMenuOpen"
              @click="boardMenuOpen = !boardMenuOpen; shareOpen = false; spotsOpen = false; legendOpen = false"
            >
              {{ boardInfo.name }}
              <basil-icon name="arrow" :class="['text-xs transition-transform', boardMenuOpen ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon>
            </button>
            <div v-if="boardMenuOpen" class="absolute bottom-full left-0 mb-2 w-80 bg-surface-1 rounded-control shadow-lg p-2 flex flex-col gap-1 z-10">
              <a
                v-for="item in boardList"
                :key="item.id"
                :href="'/Dashboard?board=' + item.id"
                :class="['rounded-control px-3 py-2 font-semibold', item.id === boardInfo.id ? 'bg-teal text-white' : 'hover:bg-surface-2']"
              >{{ item.name }}</a>
              <div class="border-t border-surface-3 my-1"></div>
              <form class="grid grid-cols-[1fr_6.5rem] gap-2 px-1" @submit.prevent="createBoard">
                <input v-model="newBoardName" type="text" maxlength="100" :placeholder="$t('New board name')" class="min-w-0 h-[2.25rem] rounded !bg-surface-3 px-2 text-white placeholder:text-subtext focus:outline-none">
                <custom-button color="teal" text="New" size="small" class="w-full text-center" :ignoreclick="true" @click="createBoard"></custom-button>
              </form>
              <form class="grid grid-cols-[1fr_6.5rem] gap-2 px-1" @submit.prevent="renameBoard">
                <input v-model="renameText" type="text" maxlength="100" :placeholder="$t('Rename this board')" class="min-w-0 h-[2.25rem] rounded !bg-surface-3 px-2 text-white placeholder:text-subtext focus:outline-none">
                <custom-button text="Rename" size="small" class="w-full text-center" :ignoreclick="true" @click="renameBoard"></custom-button>
              </form>
              <button type="button" class="text-left rounded-control px-3 py-2 text-loss hover:bg-surface-2" @click="resetOpen = true; boardMenuOpen = false">{{ $t('Reset this board') }}</button>
              <button v-if="boardList.length > 1" type="button" class="text-left rounded-control px-3 py-2 text-loss hover:bg-surface-2" @click="deleteOpen = true; boardMenuOpen = false">{{ $t('Delete this board') }}</button>
            </div>
          </div>
          <div class="flex items-center gap-1 bg-surface-1 rounded-control px-2 py-1 shadow-lg">
            <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Zoom out')" :aria-label="$t('Zoom out')" @click="flow.zoomOut({ duration: 150 })">
              <i class="fa-solid fa-minus"></i>
            </button>
            <span class="relative w-32 md:w-40 h-[1.375rem]">
              <span class="absolute inset-x-0 top-1/2 -translate-y-1/2 h-2 rounded-[0.25rem] bg-surface-4"></span>
              <span class="absolute left-0 top-1/2 -translate-y-1/2 h-2 rounded-l-[0.25rem] bg-teal" :style="{ width: zoomFill + '%' }"></span>
              <input
                type="range"
                class="level-slider-input absolute inset-0 w-full appearance-none bg-transparent cursor-pointer"
                :min="minZoom * 100" :max="maxZoom * 100" step="5"
                :value="zoomPercent"
                :aria-label="$t('Zoom')"
                @input="flow.zoomTo(Number($event.target.value) / 100)"
              >
            </span>
            <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Zoom in')" :aria-label="$t('Zoom in')" @click="flow.zoomIn({ duration: 150 })">
              <i class="fa-solid fa-plus"></i>
            </button>
            <button type="button" class="font-semibold tabular-nums w-14 hover:text-teal" :title="$t('Zoom to 100%')" @click="flow.zoomTo(1, { duration: 150 })">{{ zoomPercent }}%</button>
            <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Fit the board')" :aria-label="$t('Fit the board')" @click="flow.fitView({ padding: 0.1, duration: 300 })">
              <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
            </button>
            <!-- Home view: sets where the board opens; once set, the same house with a cross takes it off again. Read-only: goes there -->
            <button
              v-if="readonly"
              type="button"
              class="p-2 text-subtext hover:text-white"
              :title="$t('Go to home view')"
              :aria-label="$t('Go to home view')"
              @click="goHome"
            >
              <i class="fa-solid fa-house"></i>
            </button>
            <button
              v-else
              type="button"
              :class="['relative p-2 hover:text-white', homeView ? 'text-white' : 'text-subtext']"
              :title="$t(homeView ? 'Unset home view' : 'Set as home view')"
              :aria-label="$t(homeView ? 'Unset home view' : 'Set as home view')"
              @click="homeView ? unsetHome() : setHome()"
            >
              <i class="fa-solid fa-house"></i>
              <span v-if="homeView" class="absolute top-0.5 right-0.5 w-3.5 h-3.5 rounded-full bg-loss text-white flex items-center justify-center text-[0.5rem]"><i class="fa-solid fa-xmark"></i></span>
            </button>
            <!-- Saved spots: named views to jump to, each with its own link -->
            <button
              type="button"
              :class="['p-2 hover:text-white', spotsOpen ? 'text-white' : 'text-subtext']"
              :title="$t('Saved spots')"
              :aria-label="$t('Saved spots')"
              @click="spotsOpen = !spotsOpen; legendOpen = false; boardMenuOpen = false"
            >
              <i class="fa-solid fa-crosshairs"></i>
            </button>
            <button type="button" :class="['p-2 hover:text-white', legendOpen ? 'text-white' : 'text-subtext']" :title="$t('Controls')" :aria-label="$t('Controls')" @click="legendOpen = !legendOpen; boardMenuOpen = false">
              <i class="fa-solid fa-question"></i>
            </button>
          </div>
        </div>
      </Panel>
    </VueFlow>
    </div>

    <!-- Alignment guides, over the canvas -->
    <div v-for="(guide, index) in guides" :key="index" class="absolute pointer-events-none z-10 bg-[#ff4f8b]" :style="guideStyle(guide)"></div>

    <!-- Empty: one prompt over the canvas -->
    <div v-if="!cardList.length" class="absolute inset-0 flex items-center justify-center pointer-events-none p-4">
      <panel-box class="items-center text-center py-16 pointer-events-auto max-w-[40rem]">
        <p class="text-lg text-subtext">{{ readonly ? $t('This board is empty.') : $t('Your dashboard is empty. Add a card for any stat you want to keep an eye on.') }}</p>
        <custom-button v-if="!editing" color="teal" text="Add card" :ignoreclick="true" @click="setEditing(true)"></custom-button>
      </panel-box>
    </div>
    </div>


    <!-- A blueprint's hero and player, asked before it's laid out -->
    <modal-box v-if="blueprint && blueprint.asks.length" :title="cardTypes.blueprints[blueprint.key].title" :width="blueprint.asks.includes('hero') ? 'max-w-[90rem]' : undefined" @close="blueprint = null">
      <div class="flex flex-col gap-4">
        <p class="text-subtext">{{ $t(cardTypes.blueprints[blueprint.key].description) }}</p>
        <p v-if="blueprint.asks.includes('player')" class="text-subtext">{{ $t('Player') }}: <span class="text-white font-semibold">{{ blueprint.player ? blueprint.player.battletag : $t('none') }}</span> {{ $t('(change it later with the Player picker)') }}</p>
        <!-- Clicking a hero adds the workflow, as a hero click opens the hero on the site's pages -->
        <hero-selection
          v-if="blueprint.asks.includes('hero')"
          :heroes="pageDefaults.heroes || []"
          :inner="true"
          subtitle="Pick a hero to add the workflow for them."
          @hero-clicked="addBlueprint(blueprint.key, { hero: $event.name, player: blueprint.player })"
        ></hero-selection>
      </div>
      <template #footer>
        <div class="flex justify-center gap-4">
          <custom-button v-if="!blueprint.asks.includes('hero')" color="teal" text="Add workflow" :ignoreclick="true" @click="addBlueprint(blueprint.key, { player: blueprint.player })"></custom-button>
          <custom-button text="Cancel" :ignoreclick="true" @click="blueprint = null"></custom-button>
        </div>
      </template>
    </modal-box>

    <modal-box v-if="resetOpen" title="Reset this board?" @close="resetOpen = false">
      <p class="text-center">{{ $t('Every card, note and arrow on ":name" will be removed. Ctrl+Z brings them back until you leave the page.', { name: boardInfo.name }) }}</p>
      <template #footer>
        <div class="flex justify-center gap-4">
          <custom-button color="red" text="Reset board" :ignoreclick="true" @click="resetBoard"></custom-button>
          <custom-button text="Cancel" :ignoreclick="true" @click="resetOpen = false"></custom-button>
        </div>
      </template>
    </modal-box>
    <modal-box v-if="deleteOpen" title="Delete this board?" @close="deleteOpen = false">
      <p class="text-center">{{ $t('":name" and everything on it will be deleted. This can\'t be undone.', { name: boardInfo.name }) }}</p>
      <template #footer>
        <div class="flex justify-center gap-4">
          <custom-button color="red" text="Delete board" :ignoreclick="true" @click="deleteBoard"></custom-button>
          <custom-button text="Cancel" :ignoreclick="true" @click="deleteOpen = false"></custom-button>
        </div>
      </template>
    </modal-box>

    <!-- A new card's settings, or a saved card's from Customize -->
    <dashboard-card-settings
      v-if="settings"
      :card-type="cardTypes.cards[settings.type]"
      :initial="settings.card ? settings.card.filters : (cardTypes.cards[settings.type].default_filters || {})"
      :filters="filters"
      :max-subjects="subjectLimit(cardTypes.cards[settings.type])"
      :own-player="ownPlayer"
      :save-text="settings.card ? 'Save' : 'Add card'"
      :saving="saving"
      :save-error="error"
      @save="saveSettings"
      @close="settings = null"
    ></dashboard-card-settings>
  </div>
</template>

<script>
import { VueFlow, Panel, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { MiniMap } from '@vue-flow/minimap';
import '@vue-flow/core/dist/style.css';
import '@vue-flow/minimap/dist/style.css';
import Cookies from 'js-cookie';

// The snap grid, in canvas px
const UNIT = 20;
// A card's height before it's been measured
const UNMEASURED = 200;
// Room kept for a new card before it has loaded and shows its own height
const NEW_HEIGHT = 300;
const MIN_WIDTH = 100;
const MAX_WIDTH = 4000;
// The smallest a note, text or shape can be made, either way
const MIN_ITEM = 40;
const MIN_ZOOM = 0.1;
// How long stat cards' asks wait for others before going out together, in ms
const STATS_BATCH_WAIT = 40;
// The page browser's second column, in px
const SIDEBAR_MIN = 260;
const SIDEBAR_MAX = 1200;
// Half a free arrow end's dot
const POINT_RADIUS = 6;
const MAX_ZOOM = 2;
// How close, in screen px, an edge or centre has to come to another card's to snap to it
const GUIDE_REACH = 8;
// The same for a linked card's straight arrow, which wins over the edges
const STRAIGHT_REACH = 14;
// The shortest drag from a dot, in screen px, that draws an arrow
const MIN_ARROW = 20;
// Dots beside a builds list's builds, one each, at most this many
const MAX_BUILD_DOTS = 20;
// The build an arrow's end is on, from its side ('row-2' is the third); null for a side of the card
const buildRow = side => (/^row-\d+$/.test(side || '') ? Number(side.slice(4)) : null);
// Arrows start on a build but end on the card
const cardEnd = end => (buildRow(end.side) === null ? end : { ...end, side: 'right' });

export default {
  name: 'DashboardPage',
  components: { VueFlow, Panel, Background, MiniMap },
  props: {
    cards: { type: Array, default: () => [] },
    arrows: { type: Array, default: () => [] },
    // config/dashboard.php: { max_subjects, groups, pages, cards }
    cardTypes: { type: Object, required: true },
    // Filter options (game types, seasons, heroes) for the settings window
    filters: { type: Object, required: true },
    regionsmap: { type: Object, required: true },
    ownPlayer: Object,
    // { id, name, home, spots, share_token }: the board shown; home is { x, y, zoom } or null to fit the whole board
    board: { type: Object, required: true },
    // The site's nav and saved-players strip hidden on this page (a cookie and the account setting)
    hideNav: { type: Boolean, default: false },
    // The account's boards, [{ id, name }]
    boards: { type: Array, default: () => [] },
    // A board shared by link: nothing can be changed
    readonly: { type: Boolean, default: false },
    // Analytics is its account's own data: false for a shared board's viewers other than its owner
    showAnalytics: { type: Boolean, default: true },
    // { maps, heroList } for Analytics cards
    analytics: { type: Object, default: () => ({}) },
    // The latest patch for global cards, and the props whole-page cards pass their pages' components
    pageDefaults: { type: Object, default: () => ({}) },
  },
  setup() {
    return { flow: useVueFlow('dashboard') };
  },
  provide() {
    const page = this;
    return {
      dashboardFetch: this.fetchShared,
      regionsmap: this.regionsmap,
      // The site's filter lists, for page panels drawn in a card
      dashboardFilters: this.filters,
      dashboardAnalytics: this.analytics,
      dashboardPageDefaults: this.pageDefaults,
      dashboardPost: this.postShared,
      dashboardStats: this.statsRequest,
      // A shared board's viewers other than its owner see no Analytics data
      dashboardHideAnalytics: !this.showAnalytics,
      // For each card node; getters, so the nodes follow the page's state
      dashboardCanvas: {
        get editing() { return page.editing; },
        get saving() { return page.saving; },
        get cardTypes() { return page.cardTypes; },
        get zoom() { return page.flow.viewport.value.zoom || 1; },
        get view() { const { x, y, zoom } = page.flow.viewport.value; return `${x} ${y} ${zoom}`; },
        get selectedCount() { return page.flow.getSelectedNodes.value.length; },
        cardTitle: this.cardTitle,
        cardComponent: this.cardComponent,
        openSettings: this.openSettings,
        // What a card or arrow's own controls change goes into the undo history first
        removeCard: card => { this.record(); this.removeCard(card); },
        setLook: (card, key, value) => { this.record(`look-${card.key}-${key}`); this.setLook(card, key, value); },
        setContent: (card, patch) => { this.record(`content-${card.key}-${Object.keys(patch).join()}`); this.setContent(card, patch); },
        // Something picked in a card itself, kept with it; a shared board's viewer only changes what they see
        setFilter: (key, name, value) => {
          const card = this.cardByKey(key);
          if (!card || this.readonly) {
            return;
          }
          this.record(`filter-${key}-${name}`);
          const { [name]: was, ...filters } = card.filters;
          this.setLook(card, 'filters', value === null ? filters : { ...filters, [name]: value });
        },
        startResize: this.startResize,
        setArrow: (arrow, patch) => { this.record(`arrow-${arrow.key}-${Object.keys(patch).join()}`); this.setArrow(arrow, patch); },
        publish: this.publish,
        outputOf: (key, type) => page.outputs[key]?.[type] ?? null,
        // An arrow for what's clicked in the card; one from a build's own dot always passes that build
        hasOutbound: key => page.arrowList.some(arrow => arrow.pass && arrow.source.key === key && buildRow(arrow.source.side) === null),
        maxBuildDots: MAX_BUILD_DOTS,
        buildDotsUsed: key => Math.max(0, ...page.arrowList.filter(arrow => arrow.source.key === key).map(arrow => (buildRow(arrow.source.side) ?? -1) + 1)),
        refreshDots: key => page.flow.updateNodeInternals([key]),
        flowFilters: this.flowFilters,
        passOptions: this.passOptions,
        removeArrow: arrow => { this.record(); this.removeArrow(arrow); },
        editArrowLabel: this.editArrowLabel,
        pickArrow: this.pickArrow,
        arrowPath: key => page.arrowPaths[key] || null,
        setArrowPath: (key, d) => { if (d) { page.arrowPaths[key] = d; } else { delete page.arrowPaths[key]; } },
        branchArrow: this.branchArrow,
        toCanvas: (x, y) => page.flow.screenToFlowCoordinate({ x, y }),
        groupPasses: this.groupPasses,
        groupCompares: this.groupCompares,
        // The group a dragged card would land in
        get dropGroup() { return page.dropGroup; },
      },
    };
  },
  created() {
    // Endpoint + params => the request's promise, so cards asking for the same data share one call
    this.requests = new Map();
    this.lookTimers = {};
    // Stat cards' asks of the combined stats query, waiting to go out together
    this.statsQueue = [];
    // Board keys for new cards
    this.tempCount = 0;
    // Cards being deleted, and whether a layout is on its way
    this.deleting = 0;
    // A reset on its way, a promise
    this.resetting = null;
    this.layoutSaving = false;
    // Undo: the board as it was before each change, newest last; not reactive, nothing draws from it
    this.undoStack = [];
    this.redoStack = [];
    this.lastRecord = { tag: null, at: 0 };
    this.historyPaused = false;
    // The arrow whose end is being moved
    this.updating = null;
  },
  data() {
    return {
      unit: UNIT,
      dropGroup: null,
      // Each arrow's line as drawn, by its key, for the arrows branching off it
      arrowPaths: {},
      minZoom: MIN_ZOOM,
      maxZoom: MAX_ZOOM,
      legendOpen: false,
      itemTools: [
        { key: 'note', text: 'Add a sticky note', icon: 'fa-note-sticky' },
        { key: 'text', text: 'Add text', icon: 'fa-font' },
        { key: 'shape', text: 'Add a shape', icon: 'fa-shapes' },
        { key: 'pin', text: 'Add a pin', icon: 'fa-location-dot' },
        { key: 'group', text: 'Group: cards inside are linked. Pick cards first to put them in it', icon: 'fa-boxes' },
      ],
      // Back to front
      // key: the card's id on the board, fixed for its life; a new one gets its database id once saved
      cardList: this.cards.map(card => ({ ...card, key: `card-${card.id}` })),
      // Each end: { key, side } on a card (its board key), or { x, y } on the canvas
      arrowList: this.arrows.map(arrow => ({
        ...arrow,
        key: `arrow-${arrow.id}`,
        style: this.styleFromServer(arrow.style),
        source: this.endFromServer(arrow.source),
        target: this.endFromServer(arrow.target),
      })),
      editing: false,
      // The page browser, open in Customize until hidden
      sidebarOpen: true,
      catalogSearch: '',
      sidebarWidth: Math.min(SIDEBAR_MAX, Math.max(SIDEBAR_MIN, Number(Cookies.get('dashboardsidebarwidth')) || 320)),
      // Page and panel => open, for the sections in the page browser
      openSections: {},
      // Group => open, for the page browser's groups; all shut to start
      openGroups: {},
      catalogPage: Object.keys(this.cardTypes.pages)[0] || null,
      // { type, card }: card is null while adding
      settings: null,
      saving: false,
      error: null,
      boardInfo: { ...this.board },
      boardList: this.boards.map(item => ({ ...item })),
      homeView: this.board.home,
      spots: [...(this.board.spots || [])],
      boardMenuOpen: false,
      shareOpen: false,
      spotsOpen: false,
      deleteOpen: false,
      newBoardName: '',
      renameText: '',
      spotName: '',
      copied: false,
      // While dragging or resizing: { ids }
      moving: null,
      // Alignment guides showing while a card moves: { vertical, at, from, to } in canvas px
      guides: [],
      // Workflows: what each card offers right now, card key => { hero, map, role, player, build }
      outputs: {},
      // A blueprint being added: { key, hero, player, asks }
      resetOpen: false,
      navHidden: this.hideNav,
      blueprint: null,
      // The layout as last saved, to skip saves that change nothing
      savedLayout: null,
    };
  },
  computed: {
    shareUrl() {
      return this.boardInfo.share_token ? `${window.location.origin}/Dashboard/Shared/${this.boardInfo.share_token}` : null;
    },
    // An arrow picked in Customize: its toolbar is drawn over the cards
    arrowPicked() {
      return this.editing && this.flow.getSelectedEdges.value.length > 0;
    },
    zoomPercent() {
      return Math.round((this.flow.viewport.value.zoom || 1) * 100);
    },
    zoomFill() {
      return ((this.zoomPercent - MIN_ZOOM * 100) / ((MAX_ZOOM - MIN_ZOOM) * 100)) * 100;
    },
    // Every page under its group, with how many cards it offers
    catalogPages() {
      const types = [...Object.values(this.cardTypes.cards), ...Object.values(this.cardTypes.items), ...Object.values(this.cardTypes.blueprints || {})];
      return Object.entries(this.cardTypes.groups)
        .map(([key, name]) => ({
          key,
          name,
          pages: Object.entries(this.cardTypes.pages)
            .filter(([, page]) => page.group === key)
            .map(([pageKey, page]) => ({ key: pageKey, name: page.name, count: types.filter(type => type.page === pageKey).length })),
        }))
        .filter(group => group.pages.length);
    },
    // The picked page's cards under their panel headings, in config order; whole panels first in each
    pagePanels() {
      const panels = [];
      Object.entries({ ...this.cardTypes.cards, ...this.cardTypes.items, ...this.cardTypes.blueprints })
        .filter(([, type]) => type.page === this.catalogPage)
        .sort(([, a], [, b]) => (a.kind === 'stat' ? 1 : 0) - (b.kind === 'stat' ? 1 : 0))
        .forEach(([key, type]) => {
          let panel = panels.find(item => item.name === type.panel);
          if (!panel) {
            panel = { name: type.panel, types: [] };
            panels.push(panel);
          }
          panel.types.push({ key, ...type });
        });
      return panels;
    },
    // pagePanels as far as the search lets through: a panel's name or a card's title
    catalogPanels() {
      const search = this.catalogSearch.trim().toLowerCase();
      if (!search) {
        return this.pagePanels;
      }
      const matches = text => this.$t(text).toLowerCase().includes(search);
      return this.pagePanels
        .map(panel => ({ ...panel, types: matches(panel.name) ? panel.types : panel.types.filter(type => matches(type.title)) }))
        .filter(panel => panel.types.length);
    },
  },
  mounted() {
    this.flow.setNodes([
      ...this.cardList.map((card, index) => this.toNode(card, index)),
      ...this.arrowList.flatMap(arrow => this.pointNodes(arrow)),
    ]);
    this.flow.setEdges(this.arrowList.map(arrow => this.toEdge(arrow)));
    this.savedLayout = this.layoutKey();
    // An empty board has no view to open at; its first card shouldn't zoom the board to fit it
    this.initialized = !this.cardList.length && !this.arrowList.length;
    window.addEventListener('keydown', this.onKeydown);
  },
  beforeUnmount() {
    Object.values(this.lookTimers).forEach(clearTimeout);
    this.stopResizeListeners();
    window.removeEventListener('keydown', this.onKeydown);
  },
  methods: {
    // One stat card's ask of the combined stats query; asks made together go out as one request (one query)
    statsRequest(ask) {
      const key = 'stats:' + JSON.stringify(ask);
      if (!this.requests.has(key)) {
        const request = new Promise((resolve, reject) => {
          this.statsQueue.push({ ask, resolve, reject });
        });
        request.catch(() => this.requests.delete(key));
        this.requests.set(key, request);
        clearTimeout(this.statsTimer);
        this.statsTimer = setTimeout(this.sendStats, STATS_BATCH_WAIT);
      }
      return this.requests.get(key);
    },
    async sendStats() {
      const queue = this.statsQueue.splice(0);
      // The endpoint takes up to 200 asks at once
      for (let start = 0; start < queue.length; start += 200) {
        const part = queue.slice(start, start + 200);
        try {
          const response = await this.$axios.post('/api/v2/dashboard/stats', {
            requests: part.map((item, index) => ({ ...item.ask, id: String(index) })),
          });
          const results = response.data?.results || {};
          part.forEach((item, index) => item.resolve(results[String(index)] || {}));
        } catch (error) {
          part.forEach(item => item.reject(error));
        }
      }
    },
    // A plain POST (not the async global loader), shared the same way
    postShared(endpoint, params) {
      const key = 'post:' + endpoint + JSON.stringify(params);
      if (!this.requests.has(key)) {
        const request = this.$axios.post(endpoint, params).then(response => response.data);
        request.catch(() => this.requests.delete(key));
        this.requests.set(key, request);
      }
      return this.requests.get(key);
    },
    fetchShared(endpoint, params) {
      const key = endpoint + JSON.stringify(params);
      if (!this.requests.has(key)) {
        const request = this.$globalAsyncPost(endpoint, params).then(response => response.data);
        // A failed call isn't kept, so the next load tries again
        request.catch(() => this.requests.delete(key));
        this.requests.set(key, request);
      }
      return this.requests.get(key);
    },
    toNode(card, index) {
      return {
        id: card.key,
        type: this.cardTypes.items[card.card_type]?.block ? 'block' : (this.isItem(card) ? 'item' : 'dashboard'),
        position: { x: card.x, y: card.y },
        data: { card },
        // A group is always behind the cards on it
        zIndex: card.card_type === 'group' ? -1 : index + 1,
        class: card.card_type === 'group' ? 'dashboard-group' : undefined,
      };
    },
    cardByKey(key) {
      return this.cardList.find(card => card.key === key);
    },
    cardById(id) {
      return this.cardList.find(card => card.id === Number(id));
    },
    // Nodes back in line with the cards: places and stacking order
    syncNodes() {
      this.cardList.forEach((card, index) => {
        const node = this.flow.findNode(card.key);
        if (node) {
          node.position = { x: card.x, y: card.y };
          node.zIndex = card.card_type === 'group' ? -1 : index + 1;
        }
      });
    },
    onNodesInitialized() {
      if (this.initialized) {
        return;
      }
      this.initialized = true;
      this.$nextTick(() => {
        const query = new URLSearchParams(window.location.search);
        const spot = this.spots.find(item => item.id === query.get('spot'));
        const view = ['x', 'y', 'zoom'].every(key => query.has(key) && Number.isFinite(Number(query.get(key))))
          ? { x: Number(query.get('x')), y: Number(query.get('y')), zoom: Number(query.get('zoom')) }
          : null;
        const start = spot || view || this.homeView;
        if (start) {
          this.flow.setViewport({ x: start.x, y: start.y, zoom: start.zoom });
        } else {
          this.flow.fitView({ padding: 0.1 });
        }
      });
    },
    startSidebarResize(event) {
      const startX = event.clientX;
      const startWidth = this.sidebarWidth;
      // The board keeps at least 300px
      const max = Math.min(SIDEBAR_MAX, window.innerWidth - 224 - 300);
      const move = moveEvent => {
        this.sidebarWidth = Math.min(max, Math.max(SIDEBAR_MIN, startWidth + moveEvent.clientX - startX));
      };
      const stop = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', stop);
        Cookies.set('dashboardsidebarwidth', String(Math.round(this.sidebarWidth)), { expires: 365, path: '/' });
      };
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', stop);
    },
    sectionOpen(name) {
      // A page's only section starts open: there's nothing to choose between
      return !!this.catalogSearch.trim() || (this.openSections[`${this.catalogPage}|${name}`] ?? this.pagePanels.length === 1);
    },
    toggleSection(name) {
      const key = `${this.catalogPage}|${name}`;
      this.openSections[key] = !this.sectionOpen(name);
    },
    setEditing(editing) {
      this.editing = editing && !this.readonly;
      this.arrowList.filter(arrow => arrow.style?.branch).forEach(arrow => {
        const edge = this.flow.findEdge(arrow.key);
        if (edge) {
          edge.updatable = this.editing ? 'target' : false;
        }
      });
      if (!editing) {
        this.flow.removeSelectedNodes(this.flow.getSelectedNodes.value);
      }
    },

    // A sticky note, text, shape or pin rather than a card
    isItem(card) {
      return !!this.cardTypes.items[card.card_type];
    },
    // A pin sizes to its label, so it's measured; everything else is the width it was given
    cardWidth(card) {
      return card.card_type === 'pin' ? (this.flow.findNode(card.key)?.dimensions?.width || card.width) : card.width;
    },
    // A note, text or shape is the height it was given (ahead of the measure while resizing); a card follows its content
    cardHeight(key) {
      const card = this.cardByKey(key);
      if (card && card.height && card.card_type !== 'pin') {
        return card.height;
      }
      return this.flow.findNode(key)?.dimensions?.height || UNMEASURED;
    },
    toFront(ids) {
      const moved = this.cardList.filter(card => ids.includes(card.key));
      this.cardList = [...this.cardList.filter(card => !ids.includes(card.key)), ...moved];
      this.syncNodes();
    },
    onDragStart(event) {
      this.record();
      const ids = event.nodes.map(node => node.id);
      // A group takes the cards on it along
      const followers = this.cardList.filter(card => card.card_type === 'group' && ids.includes(card.key)).flatMap(group => (
        this.groupMembers(group).filter(card => !ids.includes(card.key)).map(card => ({ key: card.key, group: group.key, x: card.x - group.x, y: card.y - group.y }))
      ));
      this.moving = { ids, followers };
      this.toFront(ids);
      // syncNodes put the dragged ones back where they started; the drag carries on from there
    },
    onDrag() {
      if (this.moving) {
        this.alignMoved(this.moving.ids);
        (this.moving.followers || []).forEach(({ key, group, x, y }) => {
          const [node, lead] = [this.flow.findNode(key), this.flow.findNode(group)];
          if (node && lead) {
            node.position = { x: lead.position.x + x, y: lead.position.y + y };
          }
        });
        const card = this.cardByKey(this.moving.ids[0]);
        const node = card && this.flow.findNode(card.key);
        this.dropGroup = node ? this.groupOf({ ...card, ...node.position })?.key || null : null;
      }
    },
    onDragStop() {
      if (!this.moving) {
        return;
      }
      const ids = this.moving.ids;
      this.moving = null;
      this.dropGroup = null;
      this.guides = [];
      this.movePoints(ids);
      this.cardList.forEach(card => {
        const node = this.flow.findNode(card.key);
        if (node) {
          card.x = Math.round(node.position.x);
          card.y = Math.round(node.position.y);
        }
      });
      this.saveLayout();
    },

    // Alignment guides: a moved card's edges and centre snap to another card's when within a few screen px
    rect(card) {
      const node = this.flow.findNode(card.key);
      if (!node) {
        return null;
      }
      const height = this.cardHeight(card.key);
      const { x, y } = node.position;
      const width = this.cardWidth(card);
      return { left: x, centreX: x + width / 2, right: x + width, top: y, centreY: y + height / 2, bottom: y + height };
    },
    // The moved cards as one box, and every other card
    rects(ids) {
      const moved = this.cardList.filter(card => ids.includes(card.key)).map(this.rect).filter(Boolean);
      const along = (this.moving?.followers || []).map(follower => follower.key);
      const others = this.cardList.filter(card => !ids.includes(card.key) && !along.includes(card.key)).map(this.rect).filter(Boolean);
      if (!moved.length) {
        return null;
      }
      const left = Math.min(...moved.map(rect => rect.left));
      const right = Math.max(...moved.map(rect => rect.right));
      const top = Math.min(...moved.map(rect => rect.top));
      const bottom = Math.max(...moved.map(rect => rect.bottom));
      return { box: { left, centreX: (left + right) / 2, right, top, centreY: (top + bottom) / 2, bottom }, others };
    },
    // The smallest shift within reach that lines one of these up with one of the others' lines
    nearest(values, others, keys) {
      const reach = GUIDE_REACH / (this.flow.viewport.value.zoom || 1);
      let best = null;
      others.forEach(other => {
        keys.forEach(key => {
          values.forEach(value => {
            const shift = other[key] - value;
            if (Math.abs(shift) <= reach && (best === null || Math.abs(shift) < Math.abs(best))) {
              best = shift;
            }
          });
        });
      });
      return best;
    },
    // The shift that makes a moved card's arrow straight, when it's close: level for one between left and right sides,
    // upright for one between tops and bottoms. The dots are at the middle of each side, so that's centre to centre
    straighten(ids) {
      const reach = STRAIGHT_REACH / (this.flow.viewport.value.zoom || 1);
      const best = { x: null, y: null };
      const level = side => side === 'left' || side === 'right' || buildRow(side) !== null;
      const place = end => {
        const card = end.key && this.cardByKey(end.key);
        const rect = card && this.rect(card);
        if (!rect) {
          return { x: end.x, y: end.y };
        }
        // A builds list's dots on the right are by its title and its builds
        const dot = level(end.side) && this.flow.findNode(end.key)?.handleBounds?.source?.find(handle => handle.id === end.side);
        return { x: rect.centreX, y: dot ? rect.top + dot.y + dot.height / 2 : rect.centreY };
      };
      this.arrowList.forEach(arrow => {
        const moved = end => !!end.key && ids.includes(end.key);
        // A bent arrow isn't straight anyway, and a branch doesn't start on its card
        if (moved(arrow.source) === moved(arrow.target) || arrow.style?.bend || arrow.style?.branch) {
          return;
        }
        const [mine, other] = moved(arrow.source) ? [arrow.source, arrow.target] : [arrow.target, arrow.source];
        if (other.key && level(mine.side) !== level(other.side)) {
          return;
        }
        const axis = level(mine.side) ? 'y' : 'x';
        const shift = place(other)[axis] - place(mine)[axis];
        if (Math.abs(shift) <= reach && (best[axis] === null || Math.abs(shift) < Math.abs(best[axis]))) {
          best[axis] = shift;
        }
      });
      return best;
    },
    alignMoved(ids) {
      const found = this.rects(ids);
      if (!found) {
        return;
      }
      const { box, others } = found;
      // Linked cards go for a straight arrow before anything else, then other cards' edges and centres, then the grid.
      // Not Vue Flow's own grid: that also rounds every card as the board opens, moving the ones lined up off it
      const grid = value => Math.round(value / UNIT) * UNIT - value;
      const straight = this.straighten(ids);
      const dx = straight.x ?? this.nearest([box.left, box.centreX, box.right], others, ['left', 'centreX', 'right']) ?? grid(box.left);
      const dy = straight.y ?? this.nearest([box.top, box.centreY, box.bottom], others, ['top', 'centreY', 'bottom']) ?? grid(box.top);
      if (dx || dy) {
        ids.forEach(id => {
          const node = this.flow.findNode(id);
          if (node) {
            node.position = { x: node.position.x + dx, y: node.position.y + dy };
          }
        });
      }
      this.drawGuides(ids);
    },
    // Width: the right edge lines up with another card's edge or centre
    alignWidth(card) {
      const found = this.rects([card.key]);
      if (!found) {
        return;
      }
      const shift = this.nearest([found.box.right], found.others, ['left', 'centreX', 'right']);
      if (shift !== null && card.width + shift >= MIN_WIDTH && card.width + shift <= MAX_WIDTH) {
        card.width = Math.round(card.width + shift);
      }
      this.drawGuides([card.key], ['right']);
    },
    // A line for every edge or centre that now matches, running across both cards
    drawGuides(ids, movedXKeys = ['left', 'centreX', 'right']) {
      const found = this.rects(ids);
      const guides = {};
      if (found) {
        const { box, others } = found;
        const add = (vertical, at, from, to) => {
          const key = (vertical ? 'v' : 'h') + Math.round(at);
          const guide = guides[key] || { vertical, at, from, to };
          guide.from = Math.min(guide.from, from);
          guide.to = Math.max(guide.to, to);
          guides[key] = guide;
        };
        others.forEach(other => {
          movedXKeys.forEach(movedKey => ['left', 'centreX', 'right'].forEach(key => {
            if (Math.abs(other[key] - box[movedKey]) < 0.5) {
              add(true, other[key], Math.min(box.top, other.top), Math.max(box.bottom, other.bottom));
            }
          }));
          if (movedXKeys.length > 1) {
            ['top', 'centreY', 'bottom'].forEach(movedKey => ['top', 'centreY', 'bottom'].forEach(key => {
              if (Math.abs(other[key] - box[movedKey]) < 0.5) {
                add(false, other[key], Math.min(box.left, other.left), Math.max(box.right, other.right));
              }
            }));
          }
        });
      }
      this.guides = Object.values(guides);
    },
    // A guide in screen px over the canvas
    guideStyle(guide) {
      const { x, y, zoom } = this.flow.viewport.value;
      return guide.vertical
        ? { left: guide.at * zoom + x + 'px', top: guide.from * zoom + y + 'px', height: (guide.to - guide.from) * zoom + 'px', width: '1px' }
        : { top: guide.at * zoom + y + 'px', left: guide.from * zoom + x + 'px', width: (guide.to - guide.from) * zoom + 'px', height: '1px' };
    },

    // Size: a card's right edge (width), a note, text or shape's corner (both), or one edge of a group, dragged in snap-grid steps
    startResize(card, event, edge = 'r') {
      if (this.saving) {
        return;
      }
      this.record();
      const node = this.flow.findNode(card.key);
      this.moving = { ids: [card.key] };
      this.resizing = {
        card,
        edge,
        startX: event.clientX,
        startY: event.clientY,
        startWidth: card.width,
        startHeight: card.height || this.cardHeight(card.key),
        startLeft: node.position.x,
        startTop: node.position.y,
      };
      window.addEventListener('pointermove', this.onResizeMove);
      window.addEventListener('pointerup', this.onResizeEnd);
      window.addEventListener('pointercancel', this.onResizeEnd);
    },
    onResizeMove(event) {
      const { card, edge, startX, startY, startWidth, startHeight, startLeft, startTop } = this.resizing;
      const zoom = this.flow.viewport.value.zoom || 1;
      const dx = (event.clientX - startX) / zoom;
      const dy = (event.clientY - startY) / zoom;
      const snap = value => Math.round(value / UNIT) * UNIT;
      const clampWidth = width => Math.min(MAX_WIDTH, Math.max(MIN_ITEM, width));

      if (edge === 'r' && !card.height) {
        card.width = Math.min(MAX_WIDTH, Math.max(MIN_WIDTH, snap(startWidth + dx)));
        this.alignWidth(card);
      } else {
        const node = this.flow.findNode(card.key);
        const right = startLeft + startWidth;
        const bottom = startTop + startHeight;
        let left = startLeft;
        let top = startTop;
        if (edge.includes('l')) {
          left = Math.min(snap(startLeft + dx), right - MIN_ITEM);
          card.width = clampWidth(right - left);
        } else if (edge.includes('r')) {
          card.width = clampWidth(snap(right + dx) - startLeft);
        }
        if (edge.includes('t')) {
          top = Math.min(snap(startTop + dy), bottom - MIN_ITEM);
          card.height = clampWidth(bottom - top);
        } else if (edge.includes('b')) {
          card.height = clampWidth(snap(bottom + dy) - startTop);
        }
        node.position = { x: left, y: top };
      }
    },
    onResizeEnd() {
      this.stopResizeListeners();
      this.resizing = null;
      this.onDragStop();
    },
    stopResizeListeners() {
      window.removeEventListener('pointermove', this.onResizeMove);
      window.removeEventListener('pointerup', this.onResizeEnd);
      window.removeEventListener('pointercancel', this.onResizeEnd);
    },

    layoutKey() {
      return JSON.stringify(this.cardList.map(card => [card.id, card.x, card.y, card.width, card.height ?? null]));
    },
    async saveLayout() {
      // A new card still being saved has no real id, and a card being deleted is still on the server; either saves the
      // layout once it's done. One save at a time, and nothing to save on an empty board
      if (this.deleting || this.layoutSaving || !this.cardList.length || this.cardList.some(card => card.pending)) {
        return;
      }
      const key = this.layoutKey();
      if (key === this.savedLayout) {
        return;
      }
      const cards = this.cardList.map(card => ({ id: card.id, x: card.x, y: card.y, width: card.width, ...(card.height ? { height: card.height } : {}) }));
      this.layoutSaving = true;
      const data = await this.send(() => this.$axios.post('/api/v2/dashboard/cards/layout', { cards, board_id: this.boardInfo.id }));
      this.layoutSaving = false;
      if (data?.cards) {
        // With what was added or deleted meanwhile
        const sent = JSON.parse(key);
        const known = JSON.parse(this.savedLayout);
        const has = (list, id) => list.some(entry => entry[0] === id);
        this.savedLayout = JSON.stringify([...sent.filter(([id]) => has(known, id)), ...known.filter(([id]) => !has(sent, id))]);
        // Whatever moved while it was being saved
        if (this.layoutKey() !== key) {
          this.saveLayout();
        }
        return;
      }
      // Back where the server still has them, in its order; cards it hasn't been sent yet stay as they are
      const saved = JSON.parse(this.savedLayout);
      const placed = saved.map(([id, x, y, width, height]) => {
        const card = this.cardById(id);
        return card ? Object.assign(card, { x, y, width, height }) : null;
      }).filter(Boolean);
      this.cardList = [...placed, ...this.cardList.filter(card => !placed.includes(card))];
      this.syncNodes();
    },
    currentView() {
      const { x, y, zoom } = this.flow.getViewport();
      return { x: Math.round(x), y: Math.round(y), zoom: Math.round(zoom * 1000) / 1000 };
    },
    saveBoard(fields) {
      return this.send(() => this.$axios.patch(`/api/v2/dashboard/boards/${this.boardInfo.id}`, fields));
    },
    setHome() {
      this.homeView = this.currentView();
      this.saveBoard({ home: this.homeView });
    },
    unsetHome() {
      this.homeView = null;
      this.saveBoard({ home: null });
      this.flow.fitView({ padding: 0.1, duration: 300 });
    },
    goHome() {
      if (this.homeView) {
        this.goTo(this.homeView);
      } else {
        this.flow.fitView({ padding: 0.1, duration: 300 });
      }
    },
    goTo(view) {
      this.flow.setViewport({ x: view.x, y: view.y, zoom: view.zoom }, { duration: 300 });
    },
    // Boards
    async createBoard() {
      const name = this.newBoardName.trim();
      if (!name) {
        return;
      }
      const data = await this.request(() => this.$axios.post('/api/v2/dashboard/boards', { name }));
      if (data?.board) {
        window.location.href = '/Dashboard?board=' + data.board.id;
      }
    },
    async renameBoard() {
      const name = this.renameText.trim();
      if (!name) {
        return;
      }
      const data = await this.saveBoard({ name });
      if (data?.board) {
        this.boardInfo.name = data.board.name;
        const item = this.boardList.find(other => other.id === this.boardInfo.id);
        if (item) {
          item.name = data.board.name;
        }
        this.renameText = '';
      }
    },
    // Empty at once, deleted behind it; all back if the server won't. Undo puts it back too, as new cards
    async resetBoard() {
      this.resetOpen = false;
      this.record();
      const [cards, arrows, savedLayout] = [this.cardList, this.arrowList, this.savedLayout];
      Object.values(this.lookTimers).forEach(clearTimeout);
      this.lookTimers = {};
      // Still being saved: deleted once they have an id
      [...cards, ...arrows].filter(item => item.pending).forEach(item => { item.removed = true; });
      this.flow.setEdges([]);
      this.flow.setNodes([]);
      this.cardList = [];
      this.arrowList = [];
      this.outputs = {};
      this.savedLayout = '[]';

      // Cards added meanwhile are saved after it, or it would delete them too (saveNew)
      this.deleting += 1;
      this.resetting = this.send(() => this.$axios.post(`/api/v2/dashboard/boards/${this.boardInfo.id}/reset`));
      const data = await this.resetting;
      this.resetting = null;
      this.deleting -= 1;
      if (!data) {
        const kept = cards.filter(card => !card.pending && !this.cardByKey(card.key));
        this.cardList = [...kept, ...this.cardList];
        this.savedLayout = savedLayout;
        this.flow.addNodes(kept.map(card => this.toNode(card, this.cardList.indexOf(card))));
        this.syncNodes();
        this.restoreArrows(arrows.filter(arrow => !arrow.pending && !this.arrowList.some(other => other.key === arrow.key)));
      }
      this.saveLayout();
    },
    async deleteBoard() {
      const data = await this.request(() => this.$axios.delete(`/api/v2/dashboard/boards/${this.boardInfo.id}`));
      if (data) {
        window.location.href = '/Dashboard';
      }
    },
    // Sharing
    async setSharing(enabled, newLink = false) {
      const data = await this.send(() => this.$axios.post(`/api/v2/dashboard/boards/${this.boardInfo.id}/share`, { enabled, new_link: newLink }));
      if (data?.board) {
        this.boardInfo.share_token = data.board.share_token;
      }
    },
    // A link that opens at the current view: the share link for others, or this page for yourself
    viewLink(base) {
      const view = this.currentView();
      const url = new URL(base || `${window.location.origin}/Dashboard?board=${this.boardInfo.id}`);
      url.searchParams.set('x', view.x);
      url.searchParams.set('y', view.y);
      url.searchParams.set('zoom', view.zoom);
      return url.toString();
    },
    spotLink(spot) {
      const url = new URL(this.shareUrl || `${window.location.origin}/Dashboard?board=${this.boardInfo.id}`);
      url.searchParams.set('spot', spot.id);
      return url.toString();
    },
    async copy(text) {
      try {
        await navigator.clipboard.writeText(text);
        this.copied = true;
        setTimeout(() => { this.copied = false; }, 2000);
      } catch {
        window.prompt(this.$t('Copy this link'), text);
      }
    },
    // Saved spots
    saveSpot() {
      const name = this.spotName.trim();
      if (!name) {
        return;
      }
      this.spots = [...this.spots, { id: Math.random().toString(36).slice(2, 10), name, ...this.currentView() }];
      this.spotName = '';
      this.saveBoard({ spots: this.spots });
    },
    removeSpot(spot) {
      this.spots = this.spots.filter(other => other !== spot);
      this.saveBoard({ spots: this.spots });
    },
    // Opacity or scale; saved once the slider stops
    setLook(card, key, value) {
      card[key] = value;
      // Not saved yet: sent along once it has its id
      if (card.pending) {
        card.unsaved = [...new Set([...(card.unsaved || []), key])];
        return;
      }
      const timer = `${card.key}-${key}`;
      clearTimeout(this.lookTimers[timer]);
      this.lookTimers[timer] = setTimeout(async () => {
        delete this.lookTimers[timer];
        await this.send(() => this.$axios.patch(`/api/v2/dashboard/cards/${card.id}`, { [key]: card[key] }));
      }, 400);
    },
    catalogHint(type) {
      if (type.blueprint || type.description) {
        return this.$t(type.description);
      }
      if (type.block) {
        return this.$t('Site block: click to add');
      }
      if (type.kind === 'value') {
        return this.$t('One number');
      }
      if (type.kind === 'analytics_stat') {
        return this.$t('Stat, yours and everyone\'s');
      }
      if (type.kind !== 'stat') {
        return this.$t('Whole panel');
      }
      const count = this.subjectLimit(type);
      if (type.group) {
        return { hero: this.$t('Stat, for players on the heroes you pick'), map: this.$t('Stat, for players on the maps you pick'), role: this.$t('Stat, for players in the roles you pick') }[type.group];
      }
      return {
        hero: this.$t('Stat, for up to :count heroes', { count }),
        map: this.$t('Stat, for up to :count maps', { count }),
        role: this.$t('Stat, for up to :count roles', { count }),
      }[type.subject] || this.$t('Stat, for up to :count players', { count });
    },
    subjectLimit(type) {
      return type.max_subjects || this.cardTypes.max_subjects;
    },
    cardComponent(card) {
      const type = this.cardTypes.cards[card.card_type];
      // stat: one number across subjects; page: a page's own component; panel: drawn by its component (Profile's)
      return { stat: 'dashboard-stat-card', page: 'dashboard-page-panel', analytics: 'dashboard-analytics-panel', analytics_stat: 'dashboard-analytics-stat', fetch: 'dashboard-fetch-panel', talent_builder: 'dashboard-talent-builder-panel', value: 'dashboard-value-card' }[type.kind] || type.component;
    },
    openSettings(type, card = null) {
      this.error = null;
      this.settings = { type, card };
    },
    async saveSettings(filters) {
      const { type, card } = this.settings;
      this.record();
      // Not saved yet: its filters go along once it has an id
      if (card?.pending) {
        this.setLook(card, 'filters', filters);
        this.settings = null;
        return;
      }
      if (card) {
        const data = await this.request(() => this.$axios.patch(`/api/v2/dashboard/cards/${card.id}`, { filters }));
        if (data?.card) {
          card.filters = data.card.filters;
          this.settings = null;
        }
        return;
      }
      this.settings = null;
      const cardType = this.cardTypes.cards[type];
      // The type's defaults, but not for what a linked card sets
      const defaults = Object.fromEntries(Object.entries(cardType.default_filters || {}).filter(([key]) => key !== 'arrow' && !(filters.arrow || []).includes(key)));
      this.create({
        card_type: type,
        width: cardType.default_width || 400,
        height: null,
        filters: { ...defaults, ...filters },
        content: null,
      });
    },
    // A new card or item's spot: across the middle of the view, a third of the way down
    viewCentre(width) {
      const { x, y, zoom } = this.flow.getViewport();
      const rect = this.$refs.canvasBox.getBoundingClientRect();
      return {
        x: Math.round(((rect.width / 2 - x) / zoom - width / 2) / UNIT) * UNIT,
        y: Math.round(((rect.height / 3 - y) / zoom) / UNIT) * UNIT,
      };
    },
    // The free space nearest a spot for something this size, beside the cards already there. Shapes and pins don't
    // count, nor groups: they're made to have cards on them
    freeSpot(start, width, height) {
      const gap = UNIT * 2;
      const snap = value => Math.round(value / UNIT) * UNIT;
      const taken = this.cardList.filter(card => !['shape', 'pin', 'group'].includes(card.card_type)).map(this.rect).filter(Boolean);
      const free = (x, y) => taken.every(card => x + width <= card.left || x >= card.right || y + height <= card.top || y >= card.bottom);
      const xs = [start.x, ...taken.flatMap(card => [snap(card.right + gap), snap(card.left - gap - width)])];
      const ys = [start.y, ...taken.flatMap(card => [snap(card.bottom + gap), snap(card.top - gap - height)])];
      let best = null;
      xs.forEach(x => ys.forEach(y => {
        const distance = Math.hypot(x - start.x, y - start.y);
        if ((best === null || distance < best.distance) && free(x, y)) {
          best = { x, y, distance };
        }
      }));
      return best ? { x: best.x, y: best.y } : start;
    },
    // Moves the view, at the same zoom, to something added outside it
    bringIntoView(spot, width, height) {
      const { x, y, zoom } = this.flow.getViewport();
      const box = this.$refs.canvasBox.getBoundingClientRect();
      const inView = spot.x * zoom + x >= 0 && (spot.x + width) * zoom + x <= box.width
        && spot.y * zoom + y >= 0 && (spot.y + height) * zoom + y <= box.height;
      if (!inView) {
        this.flow.setCenter(spot.x + width / 2, spot.y + height / 2, { zoom, duration: 300 });
      }
    },
    // On the board at once and usable straight away, saved behind it; taken off again if the server won't have it
    create(fields, at = null) {
      // A card's height isn't known until it has loaded
      const height = fields.height || NEW_HEIGHT;
      const spot = at || this.freeSpot(this.viewCentre(fields.width), fields.width, height);
      this.cardList.push({ id: null, key: `new-${++this.tempCount}`, ...fields, x: spot.x, y: spot.y, opacity: 100, scale: 100, load_mode: 'smart', pending: true });
      const index = this.cardList.length - 1;
      const card = this.cardList[index];
      this.flow.addNodes([this.toNode(card, index)]);
      if (!at) {
        this.bringIntoView(spot, fields.width, height);
      }

      const payload = { card_type: fields.card_type, x: spot.x, y: spot.y, board_id: this.boardInfo.id };
      if (fields.filters) {
        payload.filters = fields.filters;
      }
      if (fields.content) {
        payload.content = fields.content;
      }
      this.saveNew(card, payload);
      return card;
    },
    async saveNew(card, payload) {
      await this.resetting;
      const data = await this.send(() => this.$axios.post('/api/v2/dashboard/cards', payload));

      // Removed while it was being saved
      if (card.removed) {
        if (data?.card) {
          this.send(() => this.$axios.delete(`/api/v2/dashboard/cards/${data.card.id}`));
        }
        return;
      }
      if (!data?.card) {
        this.flow.removeNodes([card.key]);
        this.cardList = this.cardList.filter(other => other !== card);
        this.dropArrowsOn(card.key);
        return;
      }

      // Its id; the server has it where it was put, with what it started with
      card.id = data.card.id;
      card.pending = false;
      const saved = JSON.parse(this.savedLayout);
      saved.push([data.card.id, data.card.x, data.card.y, data.card.width, data.card.height ?? null]);
      this.savedLayout = JSON.stringify(saved);
      // Whatever was changed meanwhile
      (card.unsaved || []).forEach(key => this.setLook(card, key, card[key]));
      card.unsaved = [];
      this.saveLayout();
      this.flushArrows();
    },
    addItem(kind) {
      this.record();
      const item = this.cardTypes.items[kind];
      const fields = { card_type: kind, width: item.width, height: item.height, filters: null, content: { ...item.content } };
      // A group goes around the cards picked, with room for its name
      const picked = kind === 'group' ? this.flow.getSelectedNodes.value.map(node => this.cardByKey(node.id)).filter(card => card && card.card_type !== 'group') : [];
      const around = picked.length ? this.rects(picked.map(card => card.key))?.box : null;
      if (around) {
        const snap = value => Math.round(value / UNIT) * UNIT;
        const at = { x: snap(around.left) - 40, y: snap(around.top) - 80 };
        const size = (from, to) => Math.min(MAX_WIDTH, snap(to - from) + 40);
        this.create({ ...fields, width: size(at.x, around.right), height: size(at.y, around.bottom) }, at);
        return;
      }
      this.create(fields);
    },
    // A note, text, shape or pin's text or look; saved once the changes stop
    setContent(card, patch) {
      this.setLook(card, 'content', { ...this.cardTypes.items[card.card_type]?.content, ...card.content, ...patch });
    },
    cardTitle(card) {
      const type = this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type];
      return type ? this.$t(type.title) : this.$t('Card unavailable');
    },
    // A save in the background: the board has already changed, nothing waits on it
    async send(call) {
      this.error = null;
      try {
        return (await call()).data;
      } catch (error) {
        this.error = error.response?.data?.message || this.$t('That change could not be saved. Please try again.');
        return null;
      }
    },
    // A save the settings window waits on
    async request(call) {
      this.saving = true;
      try {
        return await this.send(call);
      } finally {
        this.saving = false;
      }
    },
    // Off the board at once; back where it was if the server won't delete it
    async removeCard(card) {
      ['opacity', 'scale', 'load_mode', 'content'].forEach(key => clearTimeout(this.lookTimers[`${card.key}-${key}`]));
      const index = this.cardList.indexOf(card);
      this.flow.removeNodes([card.key]);
      this.cardList = this.cardList.filter(other => other !== card);
      // Its arrows go with it; the server deletes them along with the card
      const arrows = this.dropArrowsOn(card.key);
      if (!this.cardList.length) {
        this.setEditing(false);
      }

      // Still being saved: deleted once it has an id
      if (card.pending) {
        card.removed = true;
        return;
      }

      this.deleting += 1;
      const data = await this.send(() => this.$axios.delete(`/api/v2/dashboard/cards/${card.id}`));
      this.deleting -= 1;
      if (!data) {
        this.cardList.splice(Math.min(index, this.cardList.length), 0, card);
        this.flow.addNodes([this.toNode(card, this.cardList.indexOf(card))]);
        this.syncNodes();
        this.restoreArrows(arrows);
        this.saveLayout();
        return;
      }
      this.savedLayout = JSON.stringify(JSON.parse(this.savedLayout).filter(([id]) => id !== card.id));
      this.saveLayout();
    },

    // Workflows. What a card type offers (its rows' subjects, its config outputs) and takes (what it filters on)
    offers(type) {
      if (!type) {
        return [];
      }
      const offers = [...(type.outputs || [])];
      if (type.kind === 'stat') {
        offers.push(type.subject, ...(type.group ? [type.group] : []));
      }
      return [...new Set(offers.filter(kind => ['hero', 'map', 'role', 'player', 'build', 'timeframe', 'game_type'].includes(kind)))];
    },
    takes(type) {
      if (!type) {
        return [];
      }
      const filters = type.filters || [];
      const takes = [];
      if (type.subject === 'hero' || type.group === 'hero' || filters.includes('hero')) takes.push('hero');
      if (type.subject === 'map' || type.group === 'map' || filters.includes('game_map')) takes.push('map');
      if (type.subject === 'role' || type.group === 'role' || filters.includes('role')) takes.push('role');
      if (type.subject === 'player' || filters.includes('player')) takes.push('player');
      if (type.kind === 'talent_builder') takes.push('build');
      if (filters.includes('timeframe')) takes.push('timeframe');
      if (filters.includes('game_type')) takes.push('game_type');
      // A card with one hero and a list of heroes as rows (Matchups) takes a hero for each: 'hero' the one, 'compare' a row
      if (this.comparesKind(type)) takes.push('compare');
      return takes;
    },
    comparesKind(type) {
      const fixed = { hero: 'hero', map: 'game_map', role: 'role' };
      return type && type.kind === 'stat' && fixed[type.subject] && (type.filters || []).includes(fixed[type.subject]) ? type.subject : null;
    },
    // What an arrow between two cards could pass
    passOptions(arrow) {
      const from = arrow.source.key && this.cardByKey(arrow.source.key);
      const to = arrow.target.key && this.cardByKey(arrow.target.key);
      if (!from || !to) {
        return [];
      }
      const typeOf = card => this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type];
      // A group passes on all its pickers that the card can use
      if (from.card_type === 'group') {
        const compares = this.comparesKind(this.cardTypes.cards[to.card_type]);
        const holds = compares && this.groupMembers(from).some(card => (this.cardTypes.items[card.card_type]?.outputs || []).includes(compares));
        return this.takes(this.cardTypes.cards[to.card_type]).length ? ['group', ...(holds ? ['compare'] : [])] : [];
      }
      const takes = this.takes(typeOf(to));
      const offers = this.offers(typeOf(from));
      const compares = this.comparesKind(typeOf(to));
      return [...offers.filter(kind => takes.includes(kind)), ...(compares && offers.includes(compares) ? ['compare'] : [])];
    },
    publish(card, kind, value) {
      if (JSON.stringify(this.outputs[card.key]?.[kind] ?? null) === JSON.stringify(value ?? null)) {
        return;
      }
      this.outputs = { ...this.outputs, [card.key]: { ...(this.outputs[card.key] || {}), [kind]: value } };
    },
    // Groups. A card is in the smallest one its title is on: its own height, which changes as it loads, doesn't count
    groupOf(card) {
      if (card.card_type === 'group') {
        return null;
      }
      const x = card.x + card.width / 2;
      const y = card.y + 30;
      return this.cardList
        .filter(group => group.card_type === 'group' && x >= group.x && x <= group.x + group.width && y >= group.y && y <= group.y + group.height)
        .sort((a, b) => a.width * a.height - b.width * b.height)[0] || null;
    },
    groupMembers(group) {
      return this.cardList.filter(card => this.groupOf(card) === group);
    },
    // What its pickers have picked, [{ kind, value }]. Several heroes, maps, roles or players come as a list, top left
    // first: a card with rows shows them all, one about a single hero the first. Of anything else, the first
    groupValues(group) {
      const values = [];
      this.groupMembers(group).sort((a, b) => a.y - b.y || a.x - b.x).forEach(card => {
        (this.cardTypes.items[card.card_type]?.outputs || []).forEach(kind => {
          const value = this.outputs[card.key]?.[kind];
          if (value == null) {
            return;
          }
          const known = values.find(other => other.kind === kind);
          const listed = ['hero', 'map', 'role', 'player'].includes(kind);
          if (!known) {
            values.push({ kind, value: listed ? [value].flat() : value });
          } else if (listed) {
            [value].flat().filter(item => !known.value.some(other => JSON.stringify(other) === JSON.stringify(item))).forEach(item => known.value.push(item));
          }
        });
      });
      return values;
    },
    // The kinds an arrow out of a group is passing to its card
    groupPasses(arrow) {
      const [group, card] = [this.cardByKey(arrow.source.key), this.cardByKey(arrow.target.key)];
      const takes = this.takes(card && this.cardTypes.cards[card.card_type]);
      return group?.card_type === 'group' ? this.groupValues(group).map(({ kind }) => kind).filter(kind => takes.includes(kind)) : [];
    },
    // The heroes a compare arrow out of a group adds as rows
    groupCompares(arrow) {
      const [group, card] = [this.cardByKey(arrow.source.key), this.cardByKey(arrow.target.key)];
      const kind = card && this.comparesKind(this.cardTypes.cards[card.card_type]);
      return kind && group?.card_type === 'group' ? this.groupValues(group).find(entry => entry.kind === kind)?.value || [] : [];
    },
    minimapColour(node) {
      return node.data?.card?.card_type === 'group' ? 'rgba(0, 139, 139, 0.25)' : '#008b8b';
    },
    // A card's filters with what its group and arrows pass into it in place of its own. An arrow from one card comes
    // last, so it wins over a group's
    flowFilters(card) {
      const type = this.cardTypes.cards[card.card_type];
      const filters = { ...card.filters };
      if (!type) {
        return filters;
      }
      const takes = this.takes(type);
      const groups = this.arrowList.filter(arrow => arrow.pass === 'group' && arrow.target.key === card.key).map(arrow => this.cardByKey(arrow.source.key));
      [this.groupOf(card), ...groups].filter(Boolean).forEach(group => {
        this.groupValues(group).filter(({ kind }) => takes.includes(kind)).forEach(({ kind, value }) => this.fill(type, filters, kind, value));
      });
      const lists = { hero: 'heroes', map: 'maps', role: 'roles' };
      let compared = null;
      this.arrowList.forEach(arrow => {
        if (arrow.pass && arrow.target.key === card.key && arrow.source.key) {
          if (arrow.pass === 'compare') {
            // Each compare arrow a row, in place of the card's own rows
            const kind = this.comparesKind(type);
            const grouped = this.groupCompares(arrow);
            const values = grouped.length ? grouped : [(kind && this.outputs[arrow.source.key]?.[kind]) ?? []].flat();
            if (values.length) {
              compared = [...new Set([...(compared || []), ...values])];
            }
            return;
          }
          const from = this.outputs[arrow.source.key];
          const row = arrow.pass === 'build' ? buildRow(arrow.source.side) : null;
          const value = row === null ? from?.[arrow.pass] : from?.builds?.[row];
          if (value != null) {
            this.fill(type, filters, arrow.pass, value);
          } else if (row !== null && from?.builds?.[0]?.hero) {
            // Fewer builds than that for this hero: the hero alone
            this.fill(type, filters, 'hero', from.builds[0].hero);
          }
        }
      });
      if (compared) {
        filters[lists[this.comparesKind(type)]] = compared.slice(0, this.subjectLimit(type));
      }
      return filters;
    },
    // A hero, map, role, player or build into a card's filters, where that card type takes it
    fill(type, filters, kind, value) {
      const lists = { hero: 'heroes', map: 'maps', role: 'roles' };
      const fixed = { hero: 'hero', map: 'game_map', role: 'role' };
      if (kind === 'build') {
        filters.build = value.talents;
        if (value.hero) {
          this.fill(type, filters, 'hero', value.hero);
        }
        // What the build is from, for picks left to a linked card that nothing else has filled
        const waiting = key => (filters.arrow || []).includes(key) && !filters[key]?.length;
        if (value.gameType && waiting('game_type')) {
          this.fill(type, filters, 'game_type', value.gameType);
        }
        if (value.timeframe && waiting('timeframe')) {
          this.fill(type, filters, 'timeframe', value.timeframe);
        }
      } else if (kind === 'game_type') {
        // The first one, for a card that takes only one (Current MMR)
        const one = (type.selects || []).some(select => select.key === 'game_type' && !select.multi);
        filters.game_type = one ? value[0] : [...value];
      } else if (kind === 'timeframe') {
        // None is the latest one, whatever the card's own are
        delete filters.timeframe;
        delete filters.timeframe_type;
        if (value.timeframe.length) {
          Object.assign(filters, value);
        } else if (filters.arrow) {
          // The latest came through, so the card isn't waiting for one
          filters.arrow = filters.arrow.filter(key => key !== 'timeframe');
        }
      } else if (kind === 'player') {
        if (type.subject === 'player') {
          filters.players = [value].flat().slice(0, this.subjectLimit(type));
        } else if ((type.filters || []).includes('player')) {
          filters.player = [value].flat()[0];
        }
      } else if ((type.filters || []).includes(fixed[kind])) {
        // Before the rows: a Matchups card's hero is the one its rows are matched with
        filters[fixed[kind]] = Array.isArray(value) ? value[0] : value;
      } else if (type.subject === kind || type.group === kind) {
        // The Map and Role Pickers send several: a row each, or the first for a card about one
        filters[lists[kind]] = (Array.isArray(value) ? value : [value]).slice(0, this.subjectLimit(type));
      }
    },
    // Blueprints: a ready-made workflow's cards and arrows, laid out from the middle of the view, filled with the hero
    // and player picked for it
    addBlueprint(key, answers) {
      this.record();
      const blueprint = this.cardTypes.blueprints[key];
      // The whole workflow as one block, in free space
      const boxes = blueprint.cards.map(entry => {
        const type = this.cardTypes.items[entry.type] || this.cardTypes.cards[entry.type];
        return { left: entry.x, top: entry.y, right: entry.x + (entry.width || type.width || type.default_width || 400), bottom: entry.y + (type.height || NEW_HEIGHT) };
      });
      const left = Math.min(...boxes.map(box => box.left));
      const top = Math.min(...boxes.map(box => box.top));
      const width = Math.max(...boxes.map(box => box.right)) - left;
      const height = Math.max(...boxes.map(box => box.bottom)) - top;
      const centre = this.viewCentre(0);
      const block = this.freeSpot({ x: centre.x + left, y: centre.y + top }, width, height);
      const origin = { x: block.x - left, y: block.y - top };
      this.bringIntoView(block, width, height);
      const placed = blueprint.cards.map(entry => {
        const item = this.cardTypes.items[entry.type];
        const at = { x: origin.x + entry.x, y: origin.y + entry.y };
        if (item) {
          const content = { ...item.content, ...(entry.content || {}) };
          if (entry.type === 'block_hero' && answers.hero && entry.fill !== false) {
            content.hero = answers.hero;
          }
          if (entry.type === 'block_player' && answers.player) {
            content.player = answers.player;
          }
          return this.create({ card_type: entry.type, width: entry.width || item.width, height: item.height, filters: null, content }, at);
        }
        const type = this.cardTypes.cards[entry.type];
        const filters = { ...(type.default_filters || {}), ...(entry.filters || {}) };
        // '@all': every current map, as many as a card takes
        if (filters.maps === '@all') {
          filters.maps = (this.filters.game_maps || []).map(map => map.code).slice(0, type.max_subjects || this.cardTypes.max_subjects);
        }
        (type.selects || []).forEach(select => {
          if (filters[select.key] === undefined && select.default !== undefined) {
            filters[select.key] = select.default === '@first' ? (select.options || this.filters[select.list] || [])[0]?.code : select.default;
          }
        });
        if (answers.hero) {
          this.fill(type, filters, 'hero', answers.hero);
        }
        if (answers.player) {
          this.fill(type, filters, 'player', answers.player);
        }
        return this.create({ card_type: entry.type, width: entry.width || type.default_width || 400, height: null, filters, content: null }, at);
      });
      (blueprint.arrows || []).forEach(([from, to, pass]) => {
        // Left to right, or into the right side from a card beyond it
        const back = blueprint.cards[from].x > blueprint.cards[to].x;
        const arrow = this.createArrow({ key: placed[from].key, side: back ? 'left' : 'right' }, { key: placed[to].key, side: back ? 'right' : 'left' });
        if (pass && arrow) {
          arrow.pass = pass;
        }
      });
      this.blueprint = null;
    },
    startBlueprint(key) {
      const blueprint = this.cardTypes.blueprints[key];
      this.blueprint = { key, hero: null, player: this.ownPlayer ? { ...this.ownPlayer } : null, asks: blueprint.asks || [] };
      if (!this.blueprint.asks.length) {
        this.addBlueprint(key, {});
      }
    },

    // Arrows. An end on a card is { key, side }; a free end is { x, y }, drawn as a point node
    endFromServer(end) {
      return end.card_id ? { key: `card-${end.card_id}`, side: end.side } : { x: end.x, y: end.y };
    },
    // An arrow it branches off, by its key here and its id on the server
    styleFromServer(style) {
      return style?.branch ? { ...style, branch: { key: `arrow-${style.branch.id}`, at: style.branch.at } } : style;
    },
    // null while that arrow has no id yet; once it's gone, the branch is an ordinary arrow
    styleToServer(style) {
      if (!style?.branch) {
        return style;
      }
      const { branch, ...rest } = style;
      const trunk = this.arrowList.find(arrow => arrow.key === branch.key);
      if (trunk && !trunk.id) {
        return null;
      }
      return trunk ? { ...rest, branch: { id: trunk.id, at: branch.at } } : rest;
    },
    // null while its card has no id yet
    endToServer(end) {
      if (!end.key) {
        return { x: Math.round(end.x), y: Math.round(end.y) };
      }
      const card = this.cardByKey(end.key);
      return card?.id ? { card_id: card.id, side: end.side } : null;
    },
    pointKey(arrow, end) {
      return `${arrow.key}-${end}`;
    },
    pointNodes(arrow) {
      return ['source', 'target']
        .filter(end => !arrow[end].key)
        .map(end => ({
          id: this.pointKey(arrow, end),
          type: 'point',
          // The node's centre is the end
          position: { x: arrow[end].x - POINT_RADIUS, y: arrow[end].y - POINT_RADIUS },
          data: { arrow, end },
          zIndex: 2000,
        }));
    },
    markers(arrow) {
      const style = { ...this.cardTypes.arrows.style, ...arrow.style };
      const marker = { type: 'arrowclosed', color: this.cardTypes.colors[style.color] || '#ffffff', width: 16, height: 16 };
      return {
        markerEnd: style.heads === 'none' ? undefined : marker,
        markerStart: style.heads === 'both' ? marker : undefined,
      };
    },
    toEdge(arrow) {
      return {
        id: arrow.key,
        type: 'arrow',
        source: arrow.source.key || this.pointKey(arrow, 'source'),
        target: arrow.target.key || this.pointKey(arrow, 'target'),
        sourceHandle: arrow.source.key ? arrow.source.side : 'p',
        targetHandle: arrow.target.key ? arrow.target.side : 'p',
        data: { arrow },
        // A branch's start is on another arrow, so only its end is moved
        updatable: arrow.style?.branch ? (this.editing ? 'target' : false) : undefined,
        ...this.markers(arrow),
      };
    },
    // The edge and its points again, after an end changed
    redrawArrow(arrow) {
      this.flow.removeEdges([arrow.key]);
      this.flow.removeNodes(['source', 'target'].map(end => this.pointKey(arrow, end)));
      this.flow.addNodes(this.pointNodes(arrow));
      this.flow.addEdges([this.toEdge(arrow)]);
    },
    // An arrow's end grabbed to move it; Vue Flow then starts a connection from its other end, as for a new arrow
    onEdgeUpdateStart({ edge }) {
      this.updating = edge.data.arrow;
    },
    onConnectStart(params) {
      const pointer = params.event?.touches?.[0] || params.event;
      this.connecting = { key: params.nodeId, side: params.handleId, x: pointer?.clientX, y: pointer?.clientY, arrow: this.updating };
      this.updating = null;
      this.connected = false;
    },
    // Let go on another card's dot
    onConnect(connection) {
      this.connected = true;
      if (connection.source === connection.target || this.connecting?.arrow) {
        return;
      }
      this.joinCards({ key: connection.source, side: connection.sourceHandle }, { key: connection.target, side: connection.targetHandle });
    },
    joinCards(source, target, style = {}) {
      target = cardEnd(target);
      // A card shows one build, so another from the same list takes the place of the one it has
      const build = this.arrowList.find(arrow => arrow.pass === 'build' && arrow.source.key === source.key && arrow.target.key === target.key);
      if (build && build.source.side !== source.side && (buildRow(build.source.side) !== null || buildRow(source.side) !== null)) {
        this.record();
        const { branch, ...rest } = build.style || {};
        this.setArrow(build, { source, target, style: { ...rest, ...style } });
        this.redrawArrow(build);
        return;
      }
      // Joined already, with nothing else to pass between them: that arrow is picked rather than drawn over
      const twins = this.arrowList.filter(arrow => arrow.source.key === source.key && arrow.target.key === target.key);
      const options = this.passOptions({ source, target }).filter(kind => kind !== 'compare');
      if (twins.length >= Math.max(1, options.length)) {
        this.pickArrow(twins[0]);
        return;
      }
      this.record();
      this.createArrow(source, target, style);
    },
    // Another arrow from the same card, drawn from a point on this one to the side of a card nearest the pointer
    branchArrow(arrow, at, key, pointer) {
      const card = this.cardByKey(key);
      const rect = card && this.rect(card);
      if (!rect || key === arrow.source.key) {
        return;
      }
      const point = this.flow.screenToFlowCoordinate({ x: pointer.clientX, y: pointer.clientY });
      const gaps = { left: point.x - rect.left, right: rect.right - point.x, top: point.y - rect.top, bottom: rect.bottom - point.y };
      const side = Object.keys(gaps).sort((a, b) => gaps[a] - gaps[b])[0];
      this.joinCards({ ...arrow.source }, { key, side }, { branch: { key: arrow.key, at } });
    },
    // Let go on empty canvas: a free end there, a new arrow's or the one being moved. A click isn't a drag
    onConnectEnd(event) {
      const start = this.connecting;
      this.connecting = null;
      if (!start || this.connected || !event) {
        return;
      }
      const pointer = event.changedTouches?.[0] || event;
      if (Math.hypot(pointer.clientX - start.x, pointer.clientY - start.y) < MIN_ARROW) {
        return;
      }
      const { x, y } = this.flow.screenToFlowCoordinate({ x: pointer.clientX, y: pointer.clientY });
      const point = { x: Math.round(x), y: Math.round(y) };
      if (start.arrow) {
        // Vue Flow is holding on to the end that stays
        const stays = start.arrow.source.key === start.key || this.pointKey(start.arrow, 'source') === start.key ? 'source' : 'target';
        this.record();
        this.setArrow(start.arrow, { [stays === 'source' ? 'target' : 'source']: point });
        this.redrawArrow(start.arrow);
        return;
      }
      if (!this.cardByKey(start.key)) {
        return;
      }
      this.record();
      this.createArrow({ key: start.key, side: start.side }, point);
    },
    // An end dragged onto another dot
    onEdgeUpdate({ edge, connection }) {
      this.connected = true;
      const arrow = edge.data.arrow;
      const source = this.cardByKey(connection.source) ? { key: connection.source, side: connection.sourceHandle } : arrow.source;
      const target = this.cardByKey(connection.target) ? cardEnd({ key: connection.target, side: connection.targetHandle }) : arrow.target;
      // Back on its own dot, or both ends on one card
      if (JSON.stringify([source, target]) === JSON.stringify([arrow.source, arrow.target]) || (source.key && source.key === target.key)) {
        return;
      }
      this.record();
      this.setArrow(arrow, { source, target });
      this.redrawArrow(arrow);
    },
    // A click on its tag picks an arrow like one on its line
    pickArrow(arrow) {
      const edge = this.editing && this.flow.findEdge(arrow.key);
      if (edge) {
        this.flow.removeSelectedElements();
        this.flow.addSelectedEdges([edge]);
      }
    },
    onEdgeDoubleClick({ edge }) {
      if (this.editing) {
        this.editArrowLabel(edge.data.arrow);
      }
    },
    editArrowLabel(arrow) {
      arrow.typing = true;
    },
    // Free ends that were dragged: their new spots
    movePoints(ids) {
      this.arrowList.forEach(arrow => {
        const patch = {};
        ['source', 'target'].forEach(end => {
          const key = this.pointKey(arrow, end);
          const node = ids.includes(key) && this.flow.findNode(key);
          if (node) {
            patch[end] = { x: Math.round(node.position.x + POINT_RADIUS), y: Math.round(node.position.y + POINT_RADIUS) };
          }
        });
        if (Object.keys(patch).length) {
          this.setArrow(arrow, patch);
        }
      });
    },
    // On the board at once, saved behind it (once both its cards have ids)
    createArrow(source, target, style = {}) {
      const arrow = { id: null, key: `new-arrow-${++this.tempCount}`, source, target, label: null, pass: null, style: { ...this.cardTypes.arrows.style, ...style }, pending: true };
      // Between two cards with one thing in common to pass (a hero, a build...), the arrow passes it;
      // not what another arrow between the two passes already
      const options = this.passOptions(arrow).filter(kind => !this.arrowList.some(other => other.source.key === source.key && other.target.key === target.key && other.pass === kind));
      const compares = options.includes('compare') && this.comparesKind(this.cardTypes.cards[this.cardByKey(target.key)?.card_type]);
      if (compares) {
        // The first hero arrow into a Matchups card is its hero; the ones after, rows to compare
        const card = this.cardByKey(target.key);
        const home = this.groupOf(card);
        const taken = (home && this.groupValues(home).some(({ kind }) => kind === compares))
          || this.arrowList.some(other => other.target.key === target.key && (other.pass === compares || (other.pass === 'group' && this.groupPasses(other).includes(compares))));
        arrow.pass = taken ? 'compare' : (options.includes('group') ? 'group' : compares);
      } else if (options.length === 1) {
        arrow.pass = options[0];
      }
      this.arrowList.push(arrow);
      const added = this.arrowList[this.arrowList.length - 1];
      this.flow.addNodes(this.pointNodes(added));
      this.flow.addEdges([this.toEdge(added)]);
      this.saveArrow(added);
      return added;
    },
    async saveArrow(arrow) {
      const source = this.endToServer(arrow.source);
      const target = this.endToServer(arrow.target);
      const style = this.styleToServer(arrow.style);
      if (!source || !target || !style || arrow.saving) {
        return;
      }
      arrow.saving = true;
      const data = await this.send(() => this.$axios.post('/api/v2/dashboard/arrows', { source, target, label: arrow.label, pass: arrow.pass || null, style, board_id: this.boardInfo.id }));
      arrow.saving = false;
      if (arrow.removed) {
        if (data?.arrow) {
          this.send(() => this.$axios.delete(`/api/v2/dashboard/arrows/${data.arrow.id}`));
        }
        return;
      }
      if (!data?.arrow) {
        this.takeOffArrow(arrow);
        return;
      }
      arrow.id = data.arrow.id;
      arrow.pending = false;
      // Whatever was changed meanwhile
      const unsaved = arrow.unsaved || [];
      arrow.unsaved = [];
      if (unsaved.length) {
        this.setArrow(arrow, Object.fromEntries(unsaved.map(key => [key, arrow[key]])));
      }
      // Its branches: the new ones can be saved now, and the others need its new id if undo brought it back
      this.arrowList.filter(other => other.style?.branch?.key === arrow.key && !other.pending).forEach(other => this.setArrow(other, { style: other.style }));
      this.flushArrows();
    },
    // Arrows waiting on a card, or the arrow they branch off, that now has its id
    flushArrows() {
      this.arrowList.filter(arrow => arrow.pending).forEach(this.saveArrow);
    },
    // Style, label or ends; saved once the changes stop
    setArrow(arrow, patch) {
      Object.assign(arrow, patch);
      if (patch.style) {
        const edge = this.flow.findEdge(arrow.key);
        if (edge) {
          Object.assign(edge, this.markers(arrow));
        }
      }
      if (arrow.pending) {
        arrow.unsaved = [...new Set([...(arrow.unsaved || []), ...Object.keys(patch)])];
        return;
      }
      arrow.dirty = [...new Set([...(arrow.dirty || []), ...Object.keys(patch)])];
      clearTimeout(this.lookTimers[arrow.key]);
      this.lookTimers[arrow.key] = setTimeout(() => {
        delete this.lookTimers[arrow.key];
        const fields = {};
        arrow.dirty.forEach(key => {
          fields[key] = key === 'source' || key === 'target' ? this.endToServer(arrow[key]) : (key === 'style' ? this.styleToServer(arrow.style) : arrow[key]);
        });
        arrow.dirty = [];
        // An end on a card that's still being saved goes along with that card's arrows later
        if (fields.source === null || fields.target === null || fields.style === null) {
          return;
        }
        this.send(() => this.$axios.patch(`/api/v2/dashboard/arrows/${arrow.id}`, fields));
      }, 400);
    },
    takeOffArrow(arrow) {
      clearTimeout(this.lookTimers[arrow.key]);
      this.flow.removeEdges([arrow.key]);
      this.flow.removeNodes(['source', 'target'].map(end => this.pointKey(arrow, end)));
      this.arrowList = this.arrowList.filter(other => other !== arrow);
    },
    async removeArrow(arrow) {
      this.takeOffArrow(arrow);
      if (arrow.pending) {
        arrow.removed = true;
        return;
      }
      const data = await this.send(() => this.$axios.delete(`/api/v2/dashboard/arrows/${arrow.id}`));
      if (!data) {
        this.restoreArrows([arrow]);
      }
    },
    // The arrows ending on a card, taken off with it
    dropArrowsOn(key) {
      const arrows = this.arrowList.filter(arrow => arrow.source.key === key || arrow.target.key === key);
      arrows.forEach(arrow => {
        this.takeOffArrow(arrow);
        arrow.removed = arrow.pending;
      });
      return arrows;
    },
    restoreArrows(arrows) {
      arrows.forEach(arrow => {
        arrow.removed = false;
        this.arrowList.push(arrow);
        this.flow.addNodes(this.pointNodes(arrow));
        this.flow.addEdges([this.toEdge(arrow)]);
      });
    },

    // Undo and redo. The board (its cards, items and arrows) as text, kept before each change; undo puts it back,
    // saving again what was deleted and deleting what was added
    snapshot() {
      return JSON.stringify({
        cards: this.cardList.map(card => ({
          key: card.key, card_type: card.card_type, x: card.x, y: card.y, width: card.width, height: card.height ?? null,
          opacity: card.opacity, scale: card.scale, load_mode: card.load_mode, filters: card.filters ?? null, content: card.content ?? null,
        })),
        arrows: this.arrowList.map(arrow => ({
          key: arrow.key, source: arrow.source, target: arrow.target, label: arrow.label ?? null, pass: arrow.pass ?? null, style: arrow.style,
        })),
      });
    },
    // Before a change. One tag repeated within a second (a slider, typing) is one step
    record(tag = null) {
      if (this.readonly || this.historyPaused) {
        return;
      }
      const now = Date.now();
      if (tag && tag === this.lastRecord.tag && now - this.lastRecord.at < 1000) {
        this.lastRecord.at = now;
        return;
      }
      this.lastRecord = { tag, at: now };
      this.undoStack.push(this.snapshot());
      if (this.undoStack.length > 100) {
        this.undoStack.shift();
      }
      this.redoStack = [];
    },
    undo() {
      this.stepHistory(this.undoStack, this.redoStack);
    },
    redo() {
      this.stepHistory(this.redoStack, this.undoStack);
    },
    stepHistory(from, to) {
      const current = this.snapshot();
      // A step that changed nothing (a click that didn't move) is skipped
      while (from.length && from[from.length - 1] === current) {
        from.pop();
      }
      if (!from.length) {
        return;
      }
      to.push(current);
      this.lastRecord = { tag: null, at: 0 };
      this.applySnapshot(JSON.parse(from.pop()));
    },
    applySnapshot(board) {
      const copy = value => (value === null || value === undefined ? null : JSON.parse(JSON.stringify(value)));
      const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
      this.historyPaused = true;
      try {
        const cardKeys = new Set(board.cards.map(card => card.key));
        const arrowKeys = new Set(board.arrows.map(arrow => arrow.key));
        [...this.arrowList].filter(arrow => !arrowKeys.has(arrow.key)).forEach(this.removeArrow);
        [...this.cardList].filter(card => !cardKeys.has(card.key)).forEach(this.removeCard);

        board.cards.forEach(saved => {
          const card = this.cardByKey(saved.key);
          if (!card) {
            this.restoreCard(saved);
            return;
          }
          ['opacity', 'scale', 'load_mode', 'filters', 'content'].forEach(key => {
            if (!same(card[key], saved[key])) {
              this.setLook(card, key, copy(saved[key]));
            }
          });
          Object.assign(card, { x: saved.x, y: saved.y, width: saved.width, height: saved.height });
        });
        // Stacking order as it was
        const order = board.cards.map(saved => this.cardByKey(saved.key)).filter(Boolean);
        this.cardList = [...order, ...this.cardList.filter(card => !order.includes(card))];
        this.syncNodes();
        this.saveLayout();

        board.arrows.forEach(saved => {
          const arrow = this.arrowList.find(other => other.key === saved.key);
          if (!arrow) {
            this.restoreArrow(saved);
            return;
          }
          const patch = {};
          ['source', 'target', 'label', 'pass', 'style'].forEach(key => {
            if (!same(arrow[key], saved[key])) {
              patch[key] = copy(saved[key]);
            }
          });
          if (Object.keys(patch).length) {
            this.setArrow(arrow, patch);
            if (patch.source || patch.target) {
              this.redrawArrow(arrow);
            }
          }
        });
      } finally {
        this.historyPaused = false;
      }
    },
    // A deleted card back on the board under its old key (its arrows find it by that), saved again as a new card
    restoreCard(saved) {
      const looks = { opacity: 100, scale: 100, load_mode: 'smart' };
      this.cardList.push({
        ...JSON.parse(JSON.stringify(saved)),
        id: null,
        pending: true,
        unsaved: Object.keys(looks).filter(key => saved[key] !== looks[key]),
      });
      const index = this.cardList.length - 1;
      const card = this.cardList[index];
      this.flow.addNodes([this.toNode(card, index)]);
      const payload = { card_type: card.card_type, x: card.x, y: card.y, board_id: this.boardInfo.id };
      if (card.filters) {
        payload.filters = card.filters;
      }
      if (card.content) {
        payload.content = card.content;
      }
      this.saveNew(card, payload);
    },
    restoreArrow(saved) {
      this.arrowList.push({ ...JSON.parse(JSON.stringify(saved)), id: null, pending: true });
      const arrow = this.arrowList[this.arrowList.length - 1];
      this.flow.addNodes(this.pointNodes(arrow));
      this.flow.addEdges([this.toEdge(arrow)]);
      this.saveArrow(arrow);
    },
    // Ctrl+Z, Ctrl+Shift+Z or Ctrl+Y; typing in a box keeps the browser's own undo
    onKeydown(event) {
      if (!(event.ctrlKey || event.metaKey) || this.readonly) {
        return;
      }
      const target = event.target;
      if (target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) {
        return;
      }
      const key = event.key.toLowerCase();
      if (key === 'z' || key === 'y') {
        event.preventDefault();
        if (key === 'y' || event.shiftKey) {
          this.redo();
        } else {
          this.undo();
        }
      }
    },

    // The site's nav over the board, hidden or shown; kept like the site's other view toggles
    toggleNav() {
      this.navHidden = !this.navHidden;
      document.body.classList.toggle('dashboard-nav-hidden', this.navHidden);
      Cookies.set('dashboardhidenav', this.navHidden ? '1' : '0', { expires: 365, path: '/' });
      this.$saveSettings({ dashboardhidenav: this.navHidden });
    },
  },
};
</script>

<style>
/* Vue Flow turns pointer events off on nodes that can't be dragged or picked, which outside Customize is every card:
   their hover popups and links have to keep working. Dragging across a card still pans the board */
.dashboard-canvas .vue-flow__node {
  pointer-events: all !important;
}
/* Arrow dots on each side of a card: hidden, shown on hover or when picked in Customize */
.dashboard-canvas .dashboard-handle {
  z-index: 10;
  width: 20px;
  height: 20px;
  background: #008b8b;
  border: 2px solid #ffffff;
  opacity: 0;
  pointer-events: none;
}
/* Room around it to grab, short of the arrow ends outside it */
.dashboard-canvas .dashboard-handle::after {
  content: '';
  position: absolute;
  inset: -6px;
}
/* A builds list: the whole list's dot is up by the title, so the rest of that side is for its builds' own */
.dashboard-canvas .dashboard-title-handle {
  top: 3rem;
}
.dashboard-canvas .dashboard-build-handle {
  width: 16px;
  height: 16px;
}
.dashboard-canvas .dashboard-build-handle::after {
  inset: -4px;
}
.dashboard-canvas .dashboard-idle-handle {
  visibility: hidden;
}
.dashboard-canvas.dashboard-editing .vue-flow__node:hover .dashboard-handle,
.dashboard-canvas.dashboard-editing .vue-flow__node.selected .dashboard-handle,
.dashboard-canvas.dashboard-editing .vue-flow__handle.connecting {
  opacity: 1;
  pointer-events: all;
}
/* Arrow labels sit under the cards, except while an arrow is picked: then its toolbar is over them */
.dashboard-canvas.dashboard-arrow-picked .vue-flow__edge-labels {
  z-index: 3000;
}
/* A free end meets its arrow at its centre */
.dashboard-canvas .dashboard-point-handle {
  top: 50%;
  left: 50%;
  width: 1px;
  height: 1px;
  min-width: 0;
  min-height: 0;
  opacity: 0;
  border: 0;
  transform: translate(-50%, -50%);
}
/* The settings that open over the board: the popups' colour and a teal edge, so they don't read as another card */
.dashboard-canvas .dashboard-settings {
  background: #393e4d;
  border: 1px solid #00c0c0;
  border-radius: 1rem;
  box-shadow: 0 0.75rem 2rem rgba(0, 0, 0, 0.6);
}
/* Picked or not, a group stays behind its cards */
.dashboard-canvas .vue-flow__node.dashboard-group,
.dashboard-canvas .vue-flow__node.dashboard-group:focus-within {
  z-index: -1 !important;
}
/* A picker's open list is drawn over the cards around it */
.dashboard-canvas .vue-flow__node:focus-within {
  z-index: 2500 !important;
}
/* In Customize a card is moved by dragging it; the selection box in teal */
.dashboard-canvas .vue-flow__node.draggable {
  cursor: move;
}
.dashboard-canvas .vue-flow__selection,
.dashboard-canvas .vue-flow__nodesselection-rect {
  background: rgba(0, 139, 139, 0.12);
  border: 1px dashed #008b8b;
}
/* TabButton's .selected is black everywhere, and it's Vue Flow's class for a picked card too */
.dashboard-canvas .vue-flow__node.selected {
  background: none;
}
.dashboard-canvas .vue-flow__node.selected > div {
  outline: 2px solid #008b8b;
  outline-offset: 4px;
  border-radius: 0.5rem;
}
.dashboard-minimap {
  background: rgba(20, 24, 36, 0.9);
  border-radius: 0.5rem;
}
</style>
