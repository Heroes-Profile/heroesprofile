<template>
  <!-- The board: a canvas filling the window under the nav, panned and zoomed like a whiteboard -->
  <div :class="['relative flex-1 flex', listed ? '' : 'min-h-[30rem]']">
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
            :class="['mx-1 text-left rounded px-3 py-2 font-semibold flex items-center justify-between gap-2', catalogPage === page.key ? 'bg-teal text-white' : 'hover:bg-surface-2', page.count ? '' : 'text-subtext']"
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
          <template v-if="sectionOpen(panel.name)">
            <div v-for="(types, index) in alikeTypes(panel.types)" :key="index" class="grid grid-flow-row-dense items-start gap-2" :style="{ gridTemplateColumns: `repeat(${tileColumns}, minmax(0, 1fr))` }">
              <dashboard-catalog-tile
                v-for="type in types"
                :key="type.key"
                :type="type"
                :card-types="cardTypes"
                :hint="catalogHint(type)"
                :columns="tileColumns"
                @click="type.blueprint ? startBlueprint(type.key) : (cardTypes.items[type.key] ? addItem(type.key) : openSettings(type.key))"
              ></dashboard-catalog-tile>
            </div>
          </template>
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

    <!-- The zoom, for text that keeps its size on screen -->
    <div ref="canvasBox" class="relative flex-1 min-w-0" @click.capture="onLink" @pointerdown.capture="onPress" @wheel.capture.passive="stopFollowing" @auxclick.capture="onMiddleClick" :style="{ '--dashboard-zoom': flow.viewport.value.zoom }">
    <!-- Vue Flow's own CSS makes it relative at 100% height, so it fills this box rather than being placed itself -->
    <div class="absolute inset-0">
    <!-- In the public list: the cards picked for it side by side, only to look at -->
    <VueFlow
      v-if="listed"
      :id="flow.id"
      class="dashboard-canvas"
      :nodes-draggable="false"
      :elements-selectable="false"
      :nodes-connectable="false"
      :pan-on-drag="false"
      :pan-on-scroll="false"
      :zoom-on-scroll="false"
      :zoom-on-pinch="false"
      :zoom-on-double-click="false"
      :prevent-scrolling="false"
      :delete-key-code="null"
      :disable-keyboard-a11y="true"
      :min-zoom="minZoom"
      :max-zoom="maxZoom"
      @nodes-initialized="onListedReady"
    >
      <template #node-block="node">
        <dashboard-block-node :data="node.data"></dashboard-block-node>
      </template>
      <template #node-item="node">
        <dashboard-item-node :data="node.data"></dashboard-item-node>
      </template>
      <template #node-dashboard="node">
        <dashboard-card-node :data="node.data"></dashboard-card-node>
      </template>
    </VueFlow>
    <VueFlow
      v-else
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

      <template #zoom-pane>
        <dashboard-instructions
          v-if="instructionsShown && initialized"
          ref="instructions"
          :panels="instructions"
          :cards="cardList"
          :picked="editing ? flow.getSelectedNodes.value.map(node => node.id).filter(cardByKey) : []"
          :editing="editing"
          :rect-of="rect"
          :viewport="flow.viewport.value"
          :screen="flow.dimensions.value.height"
          @change="setInstructions"
          :video="!!boardVideo"
          :prompt-for="promptFor"
          @go="follow"
          @watch="openTutorials(boardVideo)"
        ></dashboard-instructions>
      </template>

      <Background variant="dots" :gap="unit" :size="1.5" pattern-color="rgba(255, 255, 255, 0.15)"></Background>

      <!-- Empty: one prompt over the canvas, under the toolbars and their menus (Vue Flow has those at 5) -->
      <div v-if="!cardList.length" class="absolute inset-0 flex items-center justify-center pointer-events-none p-4 z-[4]">
        <panel-box class="items-center text-center py-16 pointer-events-auto max-w-[40rem]">
          <p class="text-lg text-subtext">{{ readonly ? $t('This board is empty.') : $t('Your dashboard is empty. Add a card for any stat you want to keep an eye on.') }}</p>
          <custom-button v-if="!editing" color="teal" text="Add card" :ignoreclick="true" @click="setEditing(true)"></custom-button>
          <template v-if="!readonly">
            <p class="text-subtext">{{ $t('Or let an AI chat help: copy everything it needs to know about the dashboard, paste it into ChatGPT, Claude or another one, and add the question you want your board to answer.') }}</p>
            <custom-button :text="promptCopied ? 'Copied. Paste it into an AI chat' : 'Copy AI prompt'" :ignoreclick="true" @click="copyPrompt"></custom-button>
          </template>
        </panel-box>
      </div>

      <Panel position="top-left" class="flex flex-col gap-3 items-start max-w-[calc(100vw-2rem)]">
        <div class="flex flex-wrap items-center gap-3">
          <custom-button v-if="!readonly && !editing && !cardList.length" color="teal" text="Add card" :ignoreclick="true" @click="setEditing(true)"></custom-button>
          <custom-button v-if="editing && !sidebarOpen" color="teal" text="Add card" :ignoreclick="true" @click="sidebarOpen = true"></custom-button>
          <div v-if="editing" class="flex items-center gap-1 bg-surface-1 rounded px-1 py-1 shadow-lg">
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
          <!-- With several cards picked -->
          <div v-if="arrangeable.length > 1" class="flex items-center gap-1 bg-surface-1 rounded px-1 py-1 shadow-lg">
            <button
              v-for="tool in arrangeTools"
              :key="tool.key"
              type="button"
              class="text-subtext hover:text-white p-2 disabled:opacity-30 disabled:hover:text-subtext"
              :title="$t(tool.text)"
              :aria-label="$t(tool.text)"
              :disabled="saving || (tool.space && arrangeable.length < 3)"
              @click="arrange(tool)"
            >
              <svg class="block w-4 h-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><rect v-for="([x, y, width, height], index) in tool.icon" :key="index" :x="x" :y="y" :width="width" :height="height" rx="0.5"></rect></svg>
            </button>
          </div>
          <custom-button v-if="!readonly && (cardList.length || editing)" :text="editing ? 'Done' : 'Customize'" :ignoreclick="true" @click="setEditing(!editing)"></custom-button>
          <custom-button :text="navHidden ? 'Show nav' : 'Hide nav'" :ignoreclick="true" @click="toggleNav"></custom-button>
          <custom-button v-if="instructions.length" :color="instructions.length && !instructionsShown ? 'teal' : undefined" text="Instructions" :title="$t(instructionsShown ? 'Hide instructions' : 'Show instructions')" :ignoreclick="true" @click="toggleInstructions(!instructionsShown)"></custom-button>
          <custom-button v-if="Object.keys(cardTypes.tutorials?.videos || {}).length" text="Tutorials" :title="$t('Videos on using, building and managing dashboards')" :ignoreclick="true" @click="openTutorials()"></custom-button>
          <custom-button v-if="editing && instructions.length < 20" text="Add instructions" :title="$t('Pick a group or cards first to put them beside it')" :ignoreclick="true" @click="addInstructions"></custom-button>
          <custom-button v-if="reportPath" text="Report" :ignoreclick="true" @click="reportOpen = true"></custom-button>
          <template v-if="board?.published_id">
            <custom-button text="All boards" href="/Dashboard/Boards"></custom-button>
            <dashboard-vote :id="board.published_id" :votes="board.votes" :voted="board.voted" :own="board.own"></dashboard-vote>
            <custom-button v-if="!loggedIn" color="teal" text="Log in to save this board" href="/Authenticate/Battlenet"></custom-button>
            <!-- An example has its own, under this -->
            <custom-button v-else-if="!board.site" color="teal" text="Save to my boards" :ignoreclick="true" :disabled="saving" @click="copyPublished"></custom-button>
          </template>
          <custom-button v-if="board?.site && loggedIn" color="teal" text="Save to my boards" :ignoreclick="true" :disabled="saving" @click="copySite"></custom-button>
          <!-- Sharing: read-only by link, on or off, a new link, and a link to the current view -->
          <div v-if="!readonly" class="relative">
            <custom-button text="Share" :ignoreclick="true" @click="shareOpen = !shareOpen; boardMenuOpen = false"></custom-button>
            <div v-if="shareOpen" class="absolute top-full left-0 mt-2 w-96 max-w-[calc(100vw-2rem)] bg-surface-1 rounded-control shadow-lg p-4 flex flex-col gap-3 z-10">
              <p class="text-sm text-subtext">{{ shareText }}</p>
              <p v-if="boardInfo.share_token && boardInfo.share_found?.length" class="text-sm text-white">{{ $t('It stopped at:') }} {{ boardInfo.share_found.map(quote => `"${quote}"`).join(', ') }}</p>
              <dashboard-terms-box v-if="!termsAccepted" v-model="termsTicked"></dashboard-terms-box>
              <template v-if="boardInfo.share_token">
                <div v-if="!shareOff" class="flex gap-2">
                  <input :value="shareUrl" readonly class="flex-1 min-w-0 h-[2.25rem] rounded !bg-surface-3 px-2 text-white text-sm" @focus="$event.target.select()">
                  <custom-button color="teal" text="Copy" size="small" :ignoreclick="true" @click="copy(shareUrl)"></custom-button>
                </div>
                <div class="flex flex-wrap gap-2">
                  <!-- Shared before there were terms -->
                  <custom-button v-if="!termsAccepted" color="teal" text="Agree" size="small" :ignoreclick="true" :disabled="saving || !termsTicked" @click="setSharing(true)"></custom-button>
                  <template v-else-if="!shareOff">
                    <custom-button text="Copy link to this view" size="small" :ignoreclick="true" @click="copy(viewLink(shareUrl))"></custom-button>
                    <custom-button text="New link" size="small" :ignoreclick="true" :disabled="saving" @click="setSharing(true, true)"></custom-button>
                  </template>
                  <custom-button v-else-if="boardInfo.share_state === 'flagged'" color="teal" text="Check again" size="small" :ignoreclick="true" :disabled="saving" @click="setSharing(true)"></custom-button>
                  <custom-button text="Stop sharing" size="small" :ignoreclick="true" :disabled="saving" @click="setSharing(false)"></custom-button>
                </div>
              </template>
              <custom-button v-else color="teal" text="Turn on sharing" :ignoreclick="true" :disabled="saving || (!termsAccepted && !termsTicked)" @click="setSharing(true)"></custom-button>
              <p v-if="checking" class="text-sm text-subtext">{{ $t('Checking your board...') }}</p>
              <p v-if="error" class="text-sm text-red">{{ error }}</p>
              <p v-if="copied" class="text-sm text-win">{{ $t('Link copied.') }}</p>
              <!-- Publishing: in the list for everyone, once approved -->
              <div class="flex flex-col gap-3 border-t border-surface-3 pt-3">
                <p class="text-sm text-subtext">{{ publishText }}</p>
                <p v-if="boardInfo.published?.rejected && boardInfo.published.rejected_reason" class="text-sm text-white">{{ boardInfo.published.rejected_reason }}</p>
                <div class="flex flex-wrap gap-2">
                  <custom-button :color="boardInfo.published ? undefined : 'teal'" :text="boardInfo.published ? 'Publish again' : 'Publish'" size="small" :ignoreclick="true" @click="publishOpen = true; shareOpen = false; error = null"></custom-button>
                  <custom-button v-if="boardInfo.published?.live_at && !boardInfo.published.reported" text="Open it" size="small" :href="`/Dashboard/Boards/${boardInfo.published.id}`"></custom-button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <p v-if="error" class="text-red bg-surface-1 rounded-control px-3 py-2">{{ error }}</p>
      </Panel>

      <!-- Zoom: out, slider, in, the level (click for 100%), fit the board, and the controls legend -->
      <Panel position="bottom-center" class="flex flex-col items-center gap-2">
        <dashboard-contents v-if="contentsOpen" :cards="cardList" :spots="spots" @go="goToCard($event); contentsOpen = false"></dashboard-contents>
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
        <div class="flex flex-wrap justify-center items-stretch gap-3">
          <!-- The board, beside the zoom bar: its name opens the list of boards upwards; a shared board just shows its name -->
          <div class="relative flex">
            <span v-if="readonly && boardList.length < 2" class="flex items-center gap-2 bg-surface-1 rounded px-4 shadow-lg font-semibold">
              {{ boardInfo.name }} <span class="text-xs text-subtext font-normal">{{ board?.owner ? $t('By :name', { name: board.owner }) : $t('Read-only') }}</span>
            </span>
            <button
              v-else
              type="button"
              class="flex items-center gap-2 bg-surface-1 hover:bg-surface-2 rounded px-4 shadow-lg font-semibold whitespace-nowrap"
              :aria-expanded="boardMenuOpen"
              @click="boardMenuOpen = !boardMenuOpen; renaming = null; addingBoard = false; shareOpen = false; spotsOpen = false; legendOpen = false; contentsOpen = false"
            >
              {{ boardInfo.name }}
              <span v-if="readonly" class="text-sm text-subtext font-normal">{{ $t('Read-only') }}</span>
              <basil-icon name="arrow" :class="['text-xs transition-transform', boardMenuOpen ? '-rotate-90' : 'rotate-90']" aria-hidden="true"></basil-icon>
            </button>
            <!-- The boards: a click switches, the icons rename or delete, + adds one. As wide as the longest name -->
            <div v-if="boardMenuOpen" ref="boardMenu" class="absolute bottom-full left-0 md:left-1/2 md:-translate-x-1/2 mb-2 w-max min-w-[20rem] max-w-[calc(100vw-2rem)] max-h-[60vh] overflow-y-auto [scrollbar-gutter:stable] dashboard-settings z-10" @scroll="checkMoreBoards">
              <table class="w-full rounded-table !rounded-none">
                <tbody>
                  <template v-for="(item, index) in boardList" :key="item.id">
                    <!-- The example boards are in sections by what they do -->
                    <tr v-if="item.section && item.section !== boardList[index - 1]?.section" class="!bg-surface-1">
                      <td class="px-4 pt-4 pb-2 text-xs font-bold uppercase tracking-wider text-subtext">{{ item.section }}</td>
                    </tr>
                    <tr :class="item.id === boardInfo.id ? '!bg-teal' : 'odd:!bg-surface-3 even:!bg-surface-4 hover:brightness-125'">
                      <td v-if="renaming === item.id" class="!p-1">
                        <form class="flex items-center gap-1" @submit.prevent="renameBoard(item)">
                          <input ref="boardName" v-model="boardText" type="text" maxlength="50" :aria-label="$t('Board name')" :class="boardInput" @keydown.esc.stop="renaming = null">
                          <button type="submit" :class="boardIcon" :title="$t('Save')" :aria-label="$t('Save')"><i class="fa-solid fa-check"></i></button>
                          <button type="button" :class="boardIcon" :title="$t('Cancel')" :aria-label="$t('Cancel')" @click="renaming = null"><basil-icon name="cross"></basil-icon></button>
                        </form>
                      </td>
                      <td v-else class="!p-1">
                        <div class="flex items-center">
                          <a :href="(readonly ? '?board=' : '/Dashboard?board=') + item.id" :aria-current="item.id === boardInfo.id ? 'page' : null" :class="['flex-1 min-w-0 max-w-[36rem] truncate pr-3 py-1.5 font-semibold text-white', item.section ? 'pl-7' : 'pl-3']" @click="stayOn(item, $event)">{{ item.name }}</a>
                          <button v-if="!readonly" type="button" :class="[boardIcon, item.id === boardInfo.id ? '!text-white' : '']" :title="$t('Rename')" :aria-label="$t('Rename')" @click="startRename(item)"><i class="fa-solid fa-pen"></i></button>
                          <button v-if="!readonly && canRemove()" type="button" :class="[boardIcon, item.id === boardInfo.id ? '!text-white' : '']" :title="$t(boardList.length > 1 ? 'Delete' : 'Remove everything on it')" :aria-label="$t(boardList.length > 1 ? 'Delete' : 'Remove everything on it')" @click="askRemove(item)"><i class="fa-solid fa-trash"></i></button>
                        </div>
                      </td>
                    </tr>
                  </template>
                  <tr v-if="addingBoard" class="odd:!bg-surface-3 even:!bg-surface-4">
                    <td class="!p-1">
                      <form class="flex items-center gap-1" @submit.prevent="createBoard">
                        <input ref="boardName" v-model="boardText" type="text" maxlength="50" :placeholder="$t('New board name')" :aria-label="$t('New board name')" :class="boardInput" @keydown.esc.stop="addingBoard = false">
                        <button type="submit" :class="boardIcon" :title="$t('Add board')" :aria-label="$t('Add board')"><i class="fa-solid fa-check"></i></button>
                        <button type="button" :class="boardIcon" :title="$t('Cancel')" :aria-label="$t('Cancel')" @click="addingBoard = false"><basil-icon name="cross"></basil-icon></button>
                      </form>
                    </td>
                  </tr>
                  <tr v-else-if="!readonly && !(boardList.length >= cardTypes.max_boards)" class="odd:!bg-surface-3 even:!bg-surface-4 hover:brightness-125">
                    <td class="!p-1"><button type="button" class="w-full h-9 text-subtext hover:text-white" :title="$t('Add a board')" :aria-label="$t('Add a board')" @click="startAdding"><i class="fa-solid fa-plus"></i></button></td>
                  </tr>
                  <!-- Every board used: a lock saying how to get more -->
                  <tr v-else-if="cardTypes.more_boards" class="odd:!bg-surface-3 even:!bg-surface-4 hover:brightness-125">
                    <td class="!p-1"><button type="button" class="w-full h-9 text-subtext hover:text-white" :title="$t('How to get more boards')" :aria-label="$t('How to get more boards')" @click="moreBoardsOpen = true; boardMenuOpen = false"><i class="fa-solid fa-lock"></i></button></td>
                  </tr>
                </tbody>
              </table>
              <a v-if="!readonly" href="/Dashboard/Boards" class="block px-4 py-3 text-sm text-subtext hover:text-white">{{ $t('See boards other people made') }}</a>
              <!-- Boards further down: fades the last ones, with a button to scroll there -->
              <div v-if="boardsBelow" class="sticky bottom-0 h-20 -mt-20 flex items-end justify-center pb-2 pointer-events-none" :style="{ background: 'linear-gradient(to top, rgba(15, 18, 29, 0.95), rgba(15, 18, 29, 0))' }">
                <button type="button" class="pointer-events-auto flex items-center gap-2 rounded bg-blue hover:bg-lblue text-white text-sm font-semibold px-4 h-9 drop-shadow-md" @click="$refs.boardMenu.scrollBy({ top: $refs.boardMenu.clientHeight * 0.8, behavior: 'smooth' })">
                  {{ $t('More below') }}
                  <basil-icon name="arrow-small" class="rotate-90" aria-hidden="true"></basil-icon>
                </button>
              </div>
            </div>
          </div>
          <!-- An example board like a page of the site, or as a workflow with arrows. Its tabs fill the toolbar's height, so the gap around the picked one is even -->
          <tab-button v-if="board?.styles" :tabs="[{ key: 'manual', text: 'Manual' }, { key: 'workflow', text: 'Workflow' }]" :overridedefaultside="board.style" dark :class="['shadow-lg', { 'draft-pulse-teal': styleGlow }]" @tab-click="setStyle"></tab-button>
          <div class="flex items-center gap-1 bg-surface-1 rounded px-2 py-1 shadow-lg">
            <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Zoom out')" :aria-label="$t('Zoom out')" @click="flow.zoomOut({ duration: 150 })">
              <i class="fa-solid fa-minus"></i>
            </button>
            <span class="relative w-32 md:w-40 h-[1.375rem]">
              <span class="absolute inset-x-0 top-1/2 -translate-y-1/2 h-2 rounded-[0.25rem] bg-surface-4"></span>
              <span class="absolute left-0 top-1/2 -translate-y-1/2 h-2 rounded-l-[0.25rem] bg-teal" :style="{ width: zoomFill + '%' }"></span>
              <input
                type="range"
                class="level-slider-input absolute inset-0 w-full appearance-none bg-transparent cursor-pointer"
                :min="minZoom * 100" :max="maxZoom * 100" step="1"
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
            <!-- Contents: everything on the board by name -->
            <button
              type="button"
              :class="['p-2 hover:text-white', contentsOpen ? 'text-white' : 'text-subtext']"
              :title="$t('Contents')"
              :aria-label="$t('Contents')"
              :aria-expanded="contentsOpen"
              @click="contentsOpen = !contentsOpen; spotsOpen = false; legendOpen = false; boardMenuOpen = false"
            >
              <i class="fa-solid fa-list"></i>
            </button>
            <!-- The map: what connects to what -->
            <button v-if="cardList.length" type="button" class="p-2 text-subtext hover:text-white" :title="$t('Map')" :aria-label="$t('Map')" @click="mapOpen = true; contentsOpen = false; spotsOpen = false; legendOpen = false; boardMenuOpen = false">
              <i class="fa-solid fa-circle-nodes"></i>
            </button>
            <!-- Saved spots: named views to jump to, each with its own link -->
            <button
              type="button"
              :class="['p-2 hover:text-white', spotsOpen ? 'text-white' : 'text-subtext']"
              :title="$t('Saved spots')"
              :aria-label="$t('Saved spots')"
              @click="spotsOpen = !spotsOpen; legendOpen = false; boardMenuOpen = false; contentsOpen = false"
            >
              <i class="fa-solid fa-crosshairs"></i>
            </button>
            <button type="button" :class="['p-2 hover:text-white', legendOpen ? 'text-white' : 'text-subtext']" :title="$t('Controls')" :aria-label="$t('Controls')" @click="legendOpen = !legendOpen; boardMenuOpen = false; contentsOpen = false">
              <i class="fa-solid fa-question"></i>
            </button>
          </div>
        </div>
      </Panel>
    </VueFlow>
    </div>

    <!-- Alignment guides, over the canvas -->
    <div v-for="(guide, index) in guides" :key="index" class="absolute pointer-events-none z-10 bg-[#ff4f8b]" :style="guideStyle(guide)"></div>
    </div>


    <!-- A blueprint's hero and player, asked before it's laid out -->
    <dashboard-tutorials v-if="tutorialsOpen" :tutorials="cardTypes.tutorials" :start="tutorial" @close="tutorialsOpen = false"></dashboard-tutorials>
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

    <modal-box v-if="resetOpen" title="Remove everything on this board?" @close="resetOpen = false">
      <p class="text-center">{{ $t('Every card, note and arrow on ":name" will be removed. The board itself stays. Ctrl+Z brings them back until you leave the page.', { name: boardInfo.name }) }}</p>
      <template #footer>
        <div class="flex justify-center gap-4">
          <custom-button color="red" text="Remove everything" :ignoreclick="true" @click="resetBoard"></custom-button>
          <custom-button text="Cancel" :ignoreclick="true" @click="resetOpen = false"></custom-button>
        </div>
      </template>
    </modal-box>
    <dashboard-report v-if="reportOpen" :path="reportPath" :logged-in="loggedIn" @close="reportOpen = false"></dashboard-report>
    <dashboard-publish
      v-if="publishOpen"
      :name="boardInfo.name"
      :published="boardInfo.published"
      :options="cardTypes.publish"
      :choices="listChoices"
      :terms-accepted="termsAccepted"
      :saving="saving"
      :save-error="error"
      @publish="publishBoard"
      @close="publishOpen = false"
    ></dashboard-publish>
    <modal-box v-if="deletingBoard" title="Delete this board?" @close="deletingBoard = null">
      <p class="text-center">{{ $t('":name" and everything on it will be deleted. This can\'t be undone.', { name: deletingBoard.name }) }}</p>
      <p class="text-center text-subtext">{{ $t('If you published it, the public copy stays up.') }}</p>
      <template #footer>
        <div class="flex justify-center gap-4">
          <custom-button color="red" text="Delete board" :ignoreclick="true" @click="deleteBoard"></custom-button>
          <custom-button text="Cancel" :ignoreclick="true" @click="deletingBoard = null"></custom-button>
        </div>
      </template>
    </modal-box>

    <dashboard-map v-if="mapOpen" :cards="cardList" :arrows="arrowList" :spots="spots" @go="goToCard($event); mapOpen = false" @close="mapOpen = false"></dashboard-map>
    <modal-box v-if="moreBoardsOpen" @close="moreBoardsOpen = false">
      <analytics-subscribe
        :title="$t('Get up to :count boards', { count: cardTypes.more_boards.limit })"
        :text="$t('You can have :count boards. Patreon supporters and paid API plans can have :more.', { count: cardTypes.max_boards, more: cardTypes.more_boards.limit })"
        :patreon-linked="cardTypes.more_boards.patreon_linked"
      ></analytics-subscribe>
    </modal-box>

    <!-- A new card's settings, or a saved card's from Customize -->
    <dashboard-card-settings
      v-if="settings"
      :card-type="cardTypes.cards[settings.type]"
      :initial="settings.card ? settings.card.filters : (cardTypes.cards[settings.type].default_filters || {})"
      :filters="filters"
      :max-subjects="subjectLimit(cardTypes.cards[settings.type])"
      :own-player="ownPlayer"
      :linked="settings.card ? linkedKeys(settings.card) : []"
      :save-text="settings.card ? 'Save' : 'Add card'"
      :saving="saving"
      :save-error="error"
      @save="saveSettings"
      @close="settings = null"
    ></dashboard-card-settings>
    <!-- The player being dragged, at the pointer -->
    <Teleport to="body">
      <div v-if="draggedPlayer" ref="draggedPlayer" class="fixed left-0 top-0 z-[100] pointer-events-none rounded-control bg-teal text-white font-semibold px-3 py-2 shadow-lg">{{ draggedPlayer.battletag }}</div>
    </Teleport>
  </div>
</template>

<script>
import '../../utils/chartsOnBoard';
import { VueFlow, Panel, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import '@vue-flow/core/dist/style.css';
import Cookies from 'js-cookie';
import { aiPrompt } from '../../utils/aiPrompt';
import { analyticsAt } from '../../utils/analyticsTabs';
import { everyKind } from '../../utils/arrowPasses';
import { copyText } from '../../utils/copyText';
import { useBoardWidth } from '../../utils/layoutWidth';
import { SECTIONS } from '../../utils/esportsSections';
import { lineUp, spaceOut } from '../../utils/arrange';
import { recipeOutputs } from '../../utils/recipes';
import { isSpacerLink, spacing } from '../../utils/spacers';

// The snap grid, in canvas px
const UNIT = 20;
// A card's height before it's been measured
const UNMEASURED = 200;
// Room kept for a new card before it has loaded and shows its own height
const NEW_HEIGHT = 300;
// Zoomed out past this a card is too small to read: it shows its title, and asks for nothing
const READABLE_ZOOM = 0.3;
// How far the pointer goes before a press on a player is a drag
const PLAYER_DRAG_START = 5;
// Requests cards have going at once; one that takes longer than this many ms no longer holds the rest up
const MAX_RUNNING = 6;
const SLOW_REQUEST = 15000;
// Cards kept on the page while they're out of view or too small. The oldest past that are drawn again when needed
const MAX_HIDDEN = 60;
const MIN_WIDTH = 100;
const MAX_WIDTH = 32000;
// The smallest a note, text or shape can be made, either way
const MIN_ITEM = 40;
const MIN_GAP = 20;
// Between the cards in the public list
const LISTED_GAP = 40;
const MIN_ZOOM = 0.02;
// How long stat cards' asks wait for others before going out together, in ms
const STATS_BATCH_WAIT = 40;
// The page browser's second column, in px
const SIDEBAR_MIN = 260;
const SIDEBAR_MAX = 1200;
const SIDEBAR_WIDTH = 720;
// The pages beside it, and the board, which keeps at least 300px
const sidebarMost = () => Math.max(SIDEBAR_MIN, Math.min(SIDEBAR_MAX, window.innerWidth - 224 - 300));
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
// What several heroes, maps or roles go under in a card's filters, and one
const LISTS = { hero: 'heroes', map: 'maps', role: 'roles' };
const FIXED = { hero: 'hero', map: 'game_map', role: 'role' };
// Arrows start on a build but end on the card
const cardEnd = end => (buildRow(end.side) === null ? end : { ...end, side: 'right' });

export default {
  name: 'DashboardPage',
  components: { VueFlow, Panel, Background },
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
    // The account's boards, [{ id, name }]; an example board has a section too
    boards: { type: Array, default: () => [] },
    // A board shared by link: nothing can be changed
    readonly: { type: Boolean, default: false },
    // Analytics is its account's own data: false for a shared board's viewers other than its owner
    showAnalytics: { type: Boolean, default: true },
    // { maps, heroList } for Analytics cards
    analytics: { type: Object, default: () => ({}) },
    // The latest patch for global cards, and the props whole-page cards pass their pages' components
    pageDefaults: { type: Object, default: () => ({}) },
    // The ids of the cards its row in the public list shows, in place of the board
    listed: { type: Array, default: null },
  },
  setup(props) {
    return { flow: useVueFlow(props.listed ? `dashboard-${props.board.id}` : 'dashboard') };
  },
  provide() {
    const page = this;
    return {
      dashboardFetch: this.fetchShared,
      dashboardShow: this.showPart,
      dashboardOpen: this.openPath,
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
        get readonly() { return page.readonly; },
        // In its row in the public list, where only what a card gives fits
        listed: !!this.listed,
        // A shared board's viewers run its recipes with it
        viewToken: this.board.view_token || null,
        // As are an example board's, by its name
        siteBoard: this.board.site ? this.board.id : null,
        // And a published one's: its id and which copy
        publishedPath: this.board.published_path || null,
        get cardTypes() { return page.cardTypes; },
        // What's in a card grows and shrinks with the window and the board doesn't: scaled to their size in a window 2560
        // wide (a 4K screen at 150%), so they fill their cards the same in any
        get fit() { return 16.384 / page.rem; },
        openPlayer: this.openPlayer,
        linkedPlayer: this.linkedPlayer,
        get ownPlayer() { return page.ownPlayer; },
        // A player dragged from a list: where one can be dropped is outlined, the one under the pointer solid
        dropSpot: card => (['block_player', 'block_player_top', 'block_tracked'].includes(card.card_type) ? {
          'data-player-drop': card.key,
          class: page.playerDrag ? ['outline outline-teal rounded-panel', page.playerDrag.over === card.key ? 'outline-4' : 'outline-2 outline-dashed'] : null,
        } : {}),
        pressPlayer: this.pressPlayer,
        reportTop: this.reportTop,
        hasTeamCard: this.hasTeamCard,
        friendPicked: this.friendPicked,
        pickFriend: this.pickFriend,
        // The account's tracked players, once a card asks: { players, error }, players null until they're in
        get tracked() { return page.tracked; },
        loadTracked: this.loadTracked,
        voteTracked: this.voteTracked,
        commentTracked: this.commentTracked,
        uncommentTracked: this.uncommentTracked,
        removeTracked: this.removeTracked,
        // { game_type: 'hl', 'tl' or null for neither, games: { hl, tl } }; undefined until it's known
        oldLeague: player => page.oldLeagues[`${player.blizz_id}-${player.region}`],
        loadOldLeague: this.loadOldLeague,
        startingTypes: this.startingTypes,
        linkedTypes: this.linkedTypes,
        otherPlayer: this.otherPlayer,
        pickHero: this.pickHero,
        pickPage: this.pickPage,
        // Global pages' cards that are loading, for the Filter button on their tops
        setBusy: (key, busy) => { if (busy) { page.busyCards[key] = true; } else { delete page.busyCards[key]; } },
        topBusy: this.topBusy,
        // A player's cards loading: 'polling' once it's a background job. A page's top (config player_pages) goes by that
        // page's own data; any other by what the cards ask with the battletag, but not for those pages
        playerLoad: (player, key) => {
          const pages = page.cardTypes.player_pages;
          const own = pages[key] && [pages[key].endpoint].flat();
          const others = Object.values(pages).flatMap(item => item.endpoint);
          const loads = Object.values(page.loads).filter(({ endpoint, params }) => (own ? own.includes(endpoint) : params.battletag && !others.includes(endpoint))
            && Number(params.blizz_id) === Number(player.blizz_id) && Number(params.region) === Number(player.region));
          return loads.some(load => load.polling) ? 'polling' : (loads.length ? 'loading' : null);
        },
        hasPlayerPage: (this.board?.spots || []).some(spot => spot.top),
        get zoom() { return page.flow.viewport.value.zoom || 1; },
        get view() { const { x, y, zoom } = page.flow.viewport.value; return `${x} ${y} ${zoom}`; },
        get selectedCount() { return page.flow.getSelectedNodes.value.length; },
        cardTitle: this.cardTitle,
        cardComponent: this.cardComponent,
        openSettings: this.openSettings,
        // From inside the card, which has its key and not itself
        openFilters: key => this.openSettings(this.cardList.find(card => card.key === key).card_type, this.cardList.find(card => card.key === key)),
        // A recipe card's steps are changed in the card itself, which takes no clicks in Customize
        get stepsKey() { return page.stepsKey; },
        openSteps: card => {
          this.stepsKey = card.key;
          this.setEditing(false);
          if ((this.flow.viewport.value.zoom * card.scale) / 100 < READABLE_ZOOM) {
            this.flow.fitView({ nodes: [card.key], maxZoom: 1, padding: 0.1, duration: 300 });
          }
        },
        stepsOpened: () => { this.stepsKey = null; },
        // What a card or arrow's own controls change goes into the undo history first
        removeCard: card => { this.record(); this.removeCard(card); },
        // Big boards: which cards are drawn, and whose turn it is to load
        get placed() { return page.placed; },
        get autoKeys() { return page.autoKeys; },
        readable: card => !!page.listed || (page.flow.viewport.value.zoom * card.scale) / 100 >= READABLE_ZOOM,
        // A size kept at another width no longer fits
        sizeOf: card => (page.sizes[card.id]?.of === card.width ? page.sizes[card.id] : { width: card.width, height: NEW_HEIGHT }),
        keepSize: this.keepSize,
        // Cards in use load the ones whose arrows feed them too
        feeds: key => page.feeders.has(key),
        setActive: (key, active) => { if (active) { page.activeKeys[key] = true; } else { delete page.activeKeys[key]; } },
        askTurn: this.askTurn,
        leaveTurn: key => this.waiting.delete(key),
        cardDrawn: this.cardDrawn,
        cardHidden: this.cardHidden,
        cardGone: this.cardGone,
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
        showForm: this.showForm,
        setArrow: (arrow, patch) => { this.record(`arrow-${arrow.key}-${Object.keys(patch).join()}`); this.setArrow(arrow, patch); },
        publish: this.publish,
        // The account's saved recipes, once an editor asks; each call gives what went wrong, or null
        get savedRecipes() { return page.savedRecipes; },
        loadRecipes: this.loadRecipes,
        saveRecipe: this.saveRecipe,
        deleteRecipe: this.deleteRecipe,
        // What a note's values come from
        get recipeCards() { return page.cardList.filter(card => page.cardTypes.cards[card.card_type]?.kind === 'recipe'); },
        outputOf: (key, type) => page.outputs[key]?.[type] ?? null,
        // An arrow for what's clicked in the card; one from a build's own dot always passes that build
        hasOutbound: key => page.arrowList.some(arrow => arrow.pass && arrow.pass !== 'numbers' && !everyKind(arrow.pass) && arrow.source.key === key && buildRow(arrow.source.side) === null),
        maxBuildDots: MAX_BUILD_DOTS,
        buildDotsUsed: key => Math.max(0, ...page.arrowList.filter(arrow => arrow.source.key === key).map(arrow => (buildRow(arrow.source.side) ?? -1) + 1)),
        refreshDots: key => page.flow.updateNodeInternals([key]),
        flowFilters: this.flowFilters,
        areaHeight: this.areaHeight,
        pushOf: card => page.pushes[card.key] || 0,
        ofSpacer: arrow => isSpacerLink(arrow, this.cardByKey),
        panelUnder: this.panelUnder,
        overGroup: this.overGroup,
        passOptions: this.passOptions,
        arrowProblem: arrow => page.arrowProblems[arrow.key] || null,
        removeArrow: arrow => { this.record(); this.removeArrow(arrow); },
        editArrowLabel: this.editArrowLabel,
        pickArrow: this.pickArrow,
        arrowPath: key => page.arrowPaths[key] || null,
        setArrowPath: (key, d) => { if (d) { page.arrowPaths[key] = d; } else { delete page.arrowPaths[key]; } },
        branchArrow: this.branchArrow,
        toCanvas: (x, y) => page.flow.screenToFlowCoordinate({ x, y }),
        groupPasses: this.groupPasses,
        groupCompares: this.groupCompares,
        everyCount: this.everyCount,
        // Whether an arrow takes a card's numbers to a Mix, and a Mix's cards with theirs
        sendsNumbers: key => page.arrowList.some(arrow => arrow.pass === 'numbers' && arrow.source.key === key),
        mixInputs: this.mixInputs,
        combined: this.combined,
        // The group a dragged card would land in
        get dropGroup() { return page.dropGroup; },
      },
    };
  },
  created() {
    useBoardWidth(true);
    // Endpoint + params => the request's promise, so cards asking for the same data share one call
    this.requests = new Map();
    // Cards waiting for their turn to load (key => { card, load }), and the requests going
    this.waiting = new Map();
    this.running = new Set();
    // Cards just let through, whose requests haven't started
    this.turns = new Set();
    this.turnTimer = null;
    // The server's per-minute limit was reached: no more until then
    this.pausedUntil = 0;
    // Cards drawn now, and those kept hidden (key => what takes one off the page), longest hidden first
    this.drawn = new Set();
    this.hidden = new Map();
    // How big each card was when last drawn, so its outline is the same size next time
    this.sizesKey = `dashboardsizes-${this.board.id}`;
    try {
      this.sizes = JSON.parse(localStorage.getItem(this.sizesKey)) || {};
    } catch {
      this.sizes = {};
    }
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
    this.trackedLoading = false;
    // Stops the drag of a player that's going on
    this.endPlayerDrag = null;
  },
  data() {
    return {
      unit: UNIT,
      dropGroup: null,
      // { over }: the card a dragged player would go to
      playerDrag: null,
      draggedPlayer: null,
      tracked: { players: null, error: null },
      // Hero and Team League games by player (block_old_league)
      oldLeagues: {},
      // The board is at its first view: before that, cards in view are the wrong ones
      placed: false,
      // Every card measured, so the spacers can work out the gaps
      initialized: false,
      // The site's root font size, which grows with the window
      rem: 16,
      // Cards that are read now or always load (key => true)
      activeKeys: {},
      // Each arrow's line as drawn, by its key, for the arrows branching off it
      arrowPaths: {},
      minZoom: MIN_ZOOM,
      maxZoom: MAX_ZOOM,
      loggedIn: !!window.loggedIn,
      legendOpen: false,
      tutorialsOpen: false,
      // The video the tutorials open on
      tutorial: null,
      // Picked cards that are on a group or background picked with them
      pickedAlong: [],
      // icon: its bars, [x, y, width, height]
      arrangeTools: [
        { key: 'left', text: 'Line up left edges', icon: [[0, 0, 1.5, 16], [3, 2.5, 12, 4], [3, 9.5, 7, 4]] },
        { key: 'right', text: 'Line up right edges', icon: [[14.5, 0, 1.5, 16], [1, 2.5, 12, 4], [6, 9.5, 7, 4]] },
        { key: 'top', text: 'Line up tops', icon: [[0, 0, 16, 1.5], [2.5, 3, 4, 12], [9.5, 3, 4, 7]] },
        { key: 'bottom', text: 'Line up bottoms', icon: [[0, 14.5, 16, 1.5], [2.5, 1, 4, 12], [9.5, 6, 4, 7]] },
        { key: 'across', space: true, text: 'Space evenly across (3 or more cards)', icon: [[0, 0, 1.5, 16], [6, 3, 4, 10], [14.5, 0, 1.5, 16]] },
        { key: 'down', space: true, text: 'Space evenly down (3 or more cards)', icon: [[0, 0, 16, 1.5], [3, 6, 10, 4], [0, 14.5, 16, 1.5]] },
      ],
      itemTools: [
        { key: 'note', text: 'Add a sticky note', icon: 'fa-note-sticky' },
        { key: 'text', text: 'Add text', icon: 'fa-font' },
        { key: 'shape', text: 'Add a shape', icon: 'fa-shapes' },
        { key: 'pin', text: 'Add a pin', icon: 'fa-location-dot' },
        { key: 'group', text: 'Group: cards inside are linked. Pick cards first to put them in it', icon: 'fa-boxes' },
      ],
      // Back to front
      // key: the card's id on the board, fixed for its life; a new one gets its database id once saved
      cardList: this.cards.map(card => ({ ...card, key: `card-${card.id}`, content: this.contentFromServer(card.content) })),
      // Each end: { key, side } on a card (its board key), or { x, y } on the canvas
      arrowList: this.arrows.map(arrow => ({
        ...arrow,
        key: `arrow-${arrow.id}`,
        style: this.styleFromServer(arrow.style),
        source: this.endFromServer(arrow.source),
        target: this.endFromServer(arrow.target),
      })),
      editing: false,
      // null until an editor asks for them
      savedRecipes: null,
      // The page browser, open in Customize until hidden
      sidebarOpen: true,
      catalogSearch: '',
      sidebarWidth: Math.min(sidebarMost(), Math.max(SIDEBAR_MIN, Number(Cookies.get('dashboardcardswidth')) || SIDEBAR_WIDTH)),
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
      // How to use the board: panels of steps (DashboardInstructions), cards by their keys
      instructions: (this.board.instructions || []).map((panel, at) => ({
        ...panel,
        key: `panel-${at}`,
        cards: panel.cards.map(id => `card-${id}`),
        steps: panel.steps.map((step, index) => ({ key: `step-${at}-${index}`, text: step.text, cards: step.cards.map(id => `card-${id}`) })),
      })),
      // Open where a board has some, until closed
      instructionsOpen: Cookies.get('dashboardinstructions') !== 'closed' && window.innerWidth >= 768,
      boardMenuOpen: false,
      // The list of boards goes on past what shows
      boardsBelow: false,
      // The Manual/Workflow switch glows on a board just opened
      styleGlow: false,
      // Requests out now: { params, polling }
      loads: {},
      // Global pages' cards that are loading (key => true)
      busyCards: {},
      shareOpen: false,
      publishOpen: false,
      reportOpen: false,
      // The Board Terms: agreed to, and the box ticked in Share
      termsAccepted: !!this.cardTypes.terms_accepted,
      termsTicked: false,
      // Sharing is being turned on, which has the board checked
      checking: false,
      spotsOpen: false,
      contentsOpen: false,
      mapOpen: false,
      // The board Delete is asking about
      deletingBoard: null,
      // The board being renamed, by id, or one being added; either way what's typed
      renaming: null,
      addingBoard: false,
      // The recipe card whose steps are to open, by key, until it has
      stepsKey: null,
      // How to get more boards
      moreBoardsOpen: false,
      boardText: '',
      boardInput: 'flex-1 min-w-0 h-[2.25rem] rounded !bg-surface-1 px-3 text-white placeholder:text-subtext focus:outline-none',
      boardIcon: 'shrink-0 w-9 h-9 flex items-center justify-center text-subtext hover:text-white',
      spotName: '',
      copied: false,
      promptCopied: false,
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
    // This example board's tutorial, the same for both its styles
    boardVideo() {
      const key = this.board.site && 'use-' + this.board.id.replace(/-manual$/, '');
      return key && this.cardTypes.tutorials?.videos[key] ? key : null;
    },
    pickedKeys() {
      return this.editing ? this.flow.getSelectedNodes.value.map(node => node.id).sort().join() : '';
    },
    // The cards picked, without the ones that move along with a group or background picked too
    arrangeable() {
      return this.pickedKeys.split(',').filter(key => !this.pickedAlong.includes(key)).map(this.cardByKey).filter(Boolean);
    },
    instructionsShown() {
      return this.instructionsOpen && this.instructions.length > 0;
    },
    // The smallest first
    groups() {
      return this.cardList.filter(card => card.card_type === 'group').sort((a, b) => a.width * a.height - b.width * b.height);
    },
    // Each page's top with what's under it: in its group, else fed by its arrows
    tops() {
      return this.cardList.filter(card => ['block_player_top', 'block_global_top'].includes(card.card_type)).map(top => {
        const group = this.groupOf(top);
        const fed = group ? null : this.arrowList.filter(arrow => arrow.pass && arrow.source.key === top.key).map(arrow => arrow.target.key);
        const under = this.cardList.filter(card => card.y > top.y && (group || card.card_type !== 'group') && card.x < top.x + top.width && card.x + card.width > top.x
          && (group ? this.groupsOf(card).includes(group) : fed.includes(card.key)));
        return { key: top.key, y: top.y, under: under.map(card => card.key), first: Math.min(...under.map(card => card.y)) };
      }).filter(top => top.under.length);
    },
    // How far down what's under a page's top is moved, by card key: its filters can take more than the row they were laid
    // out for (a narrower window, Match History's advanced ones), and on the site the page moves down with them
    pushes() {
      const pushes = {};
      if (this.listed) {
        return pushes;
      }
      this.tops.forEach(({ key, y, under, first }) => {
        const height = this.flow.findNode(key)?.dimensions?.height || 0;
        const push = height ? Math.round(y + height - first) : 0;
        if (push > 2) {
          under.forEach(card => { pushes[card] = push; });
        }
      });
      return pushes;
    },
    // How far the spacers move everything from where it's saved (utils/spacers.js), once the cards are measured
    spacing() {
      return this.initialized
        ? spacing(this.cardList, this.arrowList, card => this.flow.findNode(card.key)?.dimensions?.height || UNMEASURED, card => this.pushes[card.key] || 0)
        : { shifts: {}, heights: {}, saved: {} };
    },
    // The cards its row in the public list can show, top left first: { code, name }, numbered where two have the same title
    listChoices() {
      const { list_kinds: kinds } = this.cardTypes.publish || {};
      const cards = this.cardList.filter(card => {
        const type = this.cardTypes.cards[card.card_type];
        return card.id && (card.card_type === 'block_mix' || (type && kinds?.includes(type.kind) && !type.body));
      }).sort((a, b) => a.y - b.y || a.x - b.x);
      const seen = {};
      const total = {};
      const titles = cards.map(card => this.$t(this.cardTitle(card)));
      titles.forEach(title => { total[title] = (total[title] || 0) + 1; });
      return cards.map((card, index) => {
        const title = titles[index];
        seen[title] = (seen[title] || 0) + 1;
        return { code: card.id, name: total[title] > 1 ? `${title} (${seen[title]})` : title };
      });
    },
    shareUrl() {
      return this.boardInfo.share_token ? `${window.location.origin}/Dashboard/Shared/${this.boardInfo.share_token}` : null;
    },
    // Shared, but the link doesn't work
    shareOff() {
      return ['flagged', 'reported', 'blocked'].includes(this.boardInfo.share_state);
    },
    shareText() {
      if (!this.boardInfo.share_token) {
        return this.$t('Turn on sharing to give anyone a read-only link to this board.');
      }
      if (this.boardInfo.share_state === 'flagged') {
        return this.$t('This board\'s link is off: our check found something the Board Terms may not allow. Change it and check again, or wait for us to look at it.');
      }
      if (this.shareOff) {
        return this.boardInfo.share_state === 'reported' ? this.$t('This board\'s link is off because it was reported. We\'ll look at it.') : this.$t('We turned this board\'s link off. Contact us if you think we got it wrong.');
      }
      return this.$t('Anyone with the link can view this board. They can\'t change it.');
    },
    // A board someone else made, as its report goes to; not one's own published board
    reportPath() {
      if (this.board?.view_token) {
        return `shared/${this.board.view_token}`;
      }
      return this.board?.published_id && !this.board.own && !this.board.site ? `published/${this.board.published_id}` : null;
    },
    publishText() {
      const published = this.boardInfo.published;
      if (!published) {
        return this.$t('Publish this board to a list everyone can see. Each one is approved first.');
      }
      if (published.live_at && published.reported) {
        return this.$t('This board is off the list because it was reported. We\'ll look at it.');
      }
      if (published.rejected) {
        return published.live_at ? this.$t('Your last version wasn\'t approved. The one before it is still published.') : this.$t('This board wasn\'t approved.');
      }
      if (published.waiting_at) {
        return published.live_at ? this.$t('This board is published. Your new version is waiting for approval.') : this.$t('This board is waiting for approval.');
      }
      return this.$t('This board is published.');
    },
    // An arrow picked in Customize: its toolbar is drawn over the cards
    arrowPicked() {
      return this.editing && this.flow.getSelectedEdges.value.length > 0;
    },
    // What the active cards' arrows start from, and what those cards' arrows start from
    feeders() {
      const found = new Set();
      const from = keys => this.arrowList.forEach(({ pass, source, target }) => {
        if (pass && source.key && keys.has(target.key) && !found.has(source.key)) {
          found.add(source.key);
          from(new Set([source.key]));
        }
      });
      from(new Set(Object.keys(this.activeKeys)));
      return found;
    },
    // The first few set to always load
    autoKeys() {
      return this.cardList.filter(card => card.load_mode === 'auto').slice(0, this.cardTypes.max_auto).map(card => card.key);
    },
    // Your own board's arrows between two cards that can't pass anything (or no longer what they did): key => what the
    // second one could use, for the message
    arrowProblems() {
      const problems = {};
      (this.readonly ? [] : this.arrowList).forEach(arrow => {
        const from = arrow.source.key && this.cardByKey(arrow.source.key);
        const to = arrow.target.key && this.cardByKey(arrow.target.key);
        if (!from || !to || !this.usesData(from) || !this.usesData(to)) {
          return;
        }
        const options = this.passOptions(arrow);
        // One set to pass nothing is left alone: it could
        if (arrow.pass ? !options.includes(arrow.pass) : !options.length) {
          problems[arrow.key] = { from: from.card_type, to: to.card_type, loops: this.loops(arrow), takes: this.takesOf(to, arrow).filter(kind => !['compare', 'page_filters'].includes(kind)) };
        }
      });
      return problems;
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
      // Not one object: some blueprints have a card's key
      [this.cardTypes.cards, this.cardTypes.items, this.cardTypes.blueprints || {}].flatMap(Object.entries)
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
    // How many samples fit side by side in the card list
    tileColumns() {
      return Math.max(1, Math.floor(this.sidebarWidth / (13 * this.rem)));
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
  watch: {
    boardMenuOpen() {
      this.$nextTick(this.checkMoreBoards);
    },
    // As they're picked: lining up can put others on a group too
    pickedKeys(keys) {
      const picked = keys.split(',').map(this.cardByKey).filter(Boolean);
      this.pickedAlong = picked.length > 1 ? picked.filter(this.isArea).flatMap(this.cardsOn).map(card => card.key) : [];
    },
    // Not under a card being dragged; one being sized keeps its own place
    spacing() {
      if (!this.listed && (!this.moving || this.resizing)) {
        this.syncNodes(this.resizing?.card);
      }
    },
    // Their arrowheads turn red with them, and back
    arrowProblems(now, before) {
      this.arrowList.filter(arrow => !now[arrow.key] !== !before[arrow.key]).forEach(arrow => {
        const edge = this.flow.findEdge(arrow.key);
        if (edge) {
          Object.assign(edge, this.markers(arrow));
        }
      });
    },
  },
  mounted() {
    if (this.listed) {
      this.readRem();
      this.flow.setNodes(this.listedNodes());
      window.addEventListener('resize', this.fitListed);
      return;
    }
    this.flow.setNodes([
      ...this.cardList.map((card, index) => this.toNode(card, index)),
      ...this.arrowList.flatMap(arrow => this.pointNodes(arrow)),
    ]);
    this.flow.setEdges(this.arrowList.map(arrow => this.toEdge(arrow)));
    this.savedLayout = this.layoutKey();
    // An empty board has no view to open at; its first card shouldn't zoom the board to fit it
    this.initialized = !this.cardList.length && !this.arrowList.length;
    this.placed = this.initialized;
    window.addEventListener('keydown', this.onKeydown);
    window.addEventListener('pagehide', this.saveSizes);
    this.readRem();
    window.addEventListener('resize', this.readRem);
    // A reminder that there are two styles, but not to someone who just used the switch
    if (this.board?.styles && !sessionStorage.getItem('dashboard-style-set')) {
      this.styleGlow = true;
      this.glowTimer = setTimeout(() => {
        this.styleGlow = false;
      }, 6400);
    }
    sessionStorage.removeItem('dashboard-style-set');
  },
  beforeUnmount() {
    this.endPlayerDrag?.();
    Object.values(this.lookTimers).forEach(clearTimeout);
    this.stopFollowing();
    this.stopResizeListeners();
    window.removeEventListener('keydown', this.onKeydown);
    window.removeEventListener('pagehide', this.saveSizes);
    window.removeEventListener('resize', this.readRem);
    window.removeEventListener('resize', this.fitListed);
    useBoardWidth(false);
    clearTimeout(this.turnTimer);
    clearTimeout(this.glowTimer);
  },
  methods: {
    // The cards its row shows, side by side. What passes something to them is there too, far out of view
    listedNodes() {
      const shown = this.listed.map(this.cardById).filter(Boolean);
      const needed = new Set(shown);
      needed.forEach(card => {
        this.arrowList.filter(arrow => arrow.pass && arrow.target.key === card.key && arrow.source.key).forEach(arrow => needed.add(this.cardByKey(arrow.source.key)));
        // A group's own pickers, and for a group that passes something the cards in it
        const groups = this.groupsOf(card);
        groups.forEach(group => needed.add(group));
        groups.flatMap(this.cardsIn).filter(member => this.isItem(member)).forEach(member => needed.add(member));
        if (card.card_type === 'group') {
          this.cardsIn(card).filter(member => this.isItem(member) || this.arrowList.some(arrow => arrow.pass && arrow.source.key === card.key)).forEach(member => needed.add(member));
        }
      });
      let x = 0;
      const places = new Map(shown.map(card => {
        const at = x;
        x += card.width + LISTED_GAP;
        return [card, { x: at, y: 0 }];
      }));
      return [...needed].filter(Boolean).map((card, index) => ({ ...this.toNode(card, index), position: places.get(card) || { x: card.x - 1000000, y: card.y } }));
    },
    fitListed() {
      this.readRem();
      const shown = this.listed.map(this.cardById).filter(Boolean);
      const width = shown.reduce((sum, card) => sum + card.width, LISTED_GAP * (shown.length - 1));
      const room = this.$refs.canvasBox.clientWidth;
      const zoom = Math.min(1, room / width);
      this.flow.setViewport({ x: room - width * zoom, y: 0, zoom });
    },
    onListedReady() {
      if (!this.placed) {
        this.fitListed();
        setTimeout(() => { this.placed = true; }, 100);
      }
    },
    checkMoreBoards() {
      const list = this.$refs.boardMenu;
      this.boardsBelow = !!list && list.scrollHeight - list.scrollTop - list.clientHeight > 8;
    },
    readRem() {
      this.rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    },
    askTurn(card, load) {
      this.waiting.set(card.key, { card, load });
      this.nextTurn();
    },
    // Lets waiting cards load a few at a time, the nearest to the middle of the screen first. One that leaves the view
    // before its turn is no longer waiting (leaveTurn)
    nextTurn() {
      if (this.turnTimer || !this.waiting.size) {
        return;
      }
      this.turnTimer = setTimeout(() => {
        this.turnTimer = null;
        const box = this.$refs.canvasBox.getBoundingClientRect();
        const { x, y, zoom } = this.flow.viewport.value;
        const middle = { x: (box.width / 2 - x) / zoom, y: (box.height / 2 - y) / zoom };
        const away = card => Math.hypot(card.x + card.width / 2 - middle.x, this.shownTop(card) + this.cardHeight(card.key) / 2 - middle.y);
        const order = [...this.waiting.values()].sort((a, b) => away(a.card) - away(b.card));
        // Single stats go together: their asks are one request
        const stats = order.filter(({ card }) => this.cardTypes.cards[card.card_type]?.kind === 'stat');
        const free = Math.max(0, MAX_RUNNING - this.running.size - this.turns.size);
        const next = order.filter(item => !stats.includes(item)).slice(0, free);
        [...stats, ...next].forEach(({ card, load }) => {
          this.waiting.delete(card.key);
          load();
        });
        // Each holds its place until its request starts; one that asks for nothing gives it back
        next.forEach(() => {
          const turn = {};
          this.turns.add(turn);
          setTimeout(() => { if (this.turns.delete(turn)) this.nextTurn(); }, 400);
        });
      }, Math.max(50, this.pausedUntil - Date.now()));
    },
    // Counts a request until it's back or too slow to wait for. One the server's per-minute limit turns away tries again
    // when it's told to
    async track(send) {
      const token = {};
      const done = () => { if (this.running.delete(token)) this.nextTurn(); };
      this.running.add(token);
      const [turn] = this.turns;
      this.turns.delete(turn);
      const slow = setTimeout(done, SLOW_REQUEST);
      try {
        for (let tries = 0; ; tries++) {
          try {
            return await send();
          } catch (error) {
            if (error.response?.status !== 429 || tries === 3) {
              throw error;
            }
            const wait = Math.min(60, Number(error.response.headers?.['retry-after']) || 20);
            this.pausedUntil = Math.max(this.pausedUntil, Date.now() + wait * 1000);
            await new Promise(resolve => setTimeout(resolve, wait * 1000 + Math.random() * 1000));
          }
        }
      } finally {
        clearTimeout(slow);
        done();
      }
    },
    cardDrawn(key) {
      this.hidden.delete(key);
      this.drawn.add(key);
    },
    // take: takes it off the page, or null if it can't be
    cardHidden(card, take) {
      this.drawn.delete(card.key);
      if (take) {
        this.hidden.set(card.key, take);
      }
      [...this.hidden].slice(0, Math.max(0, this.hidden.size - MAX_HIDDEN)).forEach(([key, takeOff]) => {
        this.hidden.delete(key);
        takeOff();
      });
    },
    cardGone(key) {
      this.waiting.delete(key);
      this.hidden.delete(key);
      this.drawn.delete(key);
      delete this.activeKeys[key];
    },
    keepSize(card) {
      const { width, height } = this.flow.findNode(card.key)?.dimensions || {};
      if (card.id && width && height) {
        this.sizes[card.id] = { width, height: height - (this.pushes[card.key] || 0), of: card.width };
      }
    },
    saveSizes() {
      this.cardList.filter(card => this.drawn.has(card.key)).forEach(this.keepSize);
      const sizes = Object.fromEntries(this.cardList.filter(card => this.sizes[card.id]).map(card => [card.id, this.sizes[card.id]]));
      try {
        localStorage.setItem(this.sizesKey, JSON.stringify(sizes));
      } catch {
        // Full or turned off: outlines start at a set size
      }
    },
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
        const request = this.track(() => this.$axios.post(endpoint, params)).then(response => response.data);
        request.catch(() => this.requests.delete(key));
        this.requests.set(key, request);
      }
      return this.requests.get(key);
    },
    fetchShared(endpoint, params, options = {}) {
      const key = endpoint + JSON.stringify(params);
      // Not the answer it has: that one said to ask again
      if (options.again && !this.loads[key]) {
        this.requests.delete(key);
      }
      if (!this.requests.has(key)) {
        this.loads[key] = { endpoint, params, polling: false };
        const request = this.track(() => this.$globalAsyncPost(endpoint, params, {
          onLoadStatus: (status, meta) => {
            if (meta.phase === 'polling' && this.loads[key]) {
              this.loads[key].polling = true;
            }
            options.onLoadStatus?.(status, meta);
          },
        })).then(response => response.data).finally(() => { delete this.loads[key]; });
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
        position: { x: card.x, y: this.shownTop(card) },
        data: { card },
        // A group or background is always behind the cards on it
        zIndex: this.isArea(card) ? -1 : index + 1,
        class: this.isArea(card) ? 'dashboard-' + card.card_type : undefined,
      };
    },
    cardByKey(key) {
      return this.cardList.find(card => card.key === key);
    },
    cardById(id) {
      return this.cardList.find(card => card.id === Number(id));
    },
    // Nodes back in line with the cards: places and stacking order
    syncNodes(except = null) {
      this.cardList.forEach((card, index) => {
        const node = this.flow.findNode(card.key);
        if (node && card !== except) {
          node.position = { x: card.x, y: this.shownTop(card) };
          node.zIndex = this.isArea(card) ? -1 : index + 1;
        }
      });
    },
    // Where a card is with the spacers in, which may not be where it's saved
    shownTop(card) {
      return card.y + (this.spacing.shifts[card.key] || 0);
    },
    // What the spacers did becomes the layout, before anything on it is changed
    settle() {
      const { shifts, saved } = this.spacing;
      this.cardList.filter(card => shifts[card.key] || saved[card.key]).forEach(card => {
        card.y += shifts[card.key] || 0;
        card.height = saved[card.key] || card.height;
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
          this.goTo(start, 0);
        } else {
          this.flow.fitView({ padding: 0.1 });
        }
        // Once the cards know whether they're in that view
        setTimeout(() => { this.placed = true; }, 100);
      });
    },
    startSidebarResize(event) {
      const startX = event.clientX;
      const startWidth = this.sidebarWidth;
      const max = sidebarMost();
      const move = moveEvent => {
        this.sidebarWidth = Math.min(max, Math.max(SIDEBAR_MIN, startWidth + moveEvent.clientX - startX));
      };
      const stop = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', stop);
        Cookies.set('dashboardcardswidth', String(Math.round(this.sidebarWidth)), { expires: 365, path: '/' });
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
    // A group or background: made to have cards on it
    isArea(card) {
      return ['group', 'background'].includes(card.card_type);
    },
    // A pin sizes to its label, so it's measured; everything else is the width it was given, or its table's if that's wider
    cardWidth(card) {
      const measured = this.flow.findNode(card.key)?.dimensions?.width || card.width;
      if (card.card_type === 'pin') {
        return measured;
      }
      return this.resizing?.card === card ? card.width : Math.max(card.width, measured);
    },
    // A note, text or shape is the height it was given (ahead of the measure while resizing); a card follows its content
    // A background inside a bigger group is drawn in front of it, so it can be picked
    overGroup(area) {
      const x = area.x + area.width / 2;
      const y = area.y + area.height / 2;
      return this.cardList.some(group => group.card_type === 'group' && group.width * group.height > area.width * area.height
        && x > group.x && x < group.x + group.width && y > group.y && y < group.y + group.height);
    },
    // A group's or background's height as drawn: its own, or as far as the cards on it reach (a player with more games,
    // a longer list). Notes and other pieces with a set size don't stretch it
    areaHeight(area) {
      if (this.spacing.heights[area.key]) {
        return this.spacing.heights[area.key];
      }
      const room = area.card_type === 'group' ? 18 : 26;
      // A page's top that grew has moved this area down with the cards on it
      const moved = this.pushes[area.key] || 0;
      const inner = this.cardList.filter(card => card.card_type === 'group' && this.isInside(card, area)).map(group => group.y - area.y + this.areaHeight(group) + room);
      return this.cardList.reduce((height, card) => {
        const x = card.x + card.width / 2;
        const y = card.y + 30;
        if (!this.cardTypes.cards[card.card_type] || x < area.x || x > area.x + area.width || y < area.y || y > area.y + area.height) {
          return height;
        }
        const measured = this.flow.findNode(card.key)?.dimensions?.height || 0;
        return Math.max(height, Math.round(card.y + measured - area.y + room - moved));
      }, Math.max(area.height, ...inner));
    },
    // Whether a panel starts right under a page's top, lined up with its heading
    panelUnder(top) {
      const bottom = this.shownTop(top) + (this.flow.findNode(top.key)?.dimensions?.height || 0);
      return this.cardList.some(card => card.card_type === 'background' && card.content?.look === 'panel'
        && Math.abs(card.x - top.x - 33) < 10 && Math.abs(this.shownTop(card) + (this.pushes[card.key] || 0) - bottom) < 10);
    },
    // A group inside a bigger one
    isInside(card, area) {
      return area.card_type === 'group' && card !== area && card.width * card.height < area.width * area.height
        && card.x >= area.x && card.x + card.width <= area.x + area.width && card.y >= area.y && card.y <= area.y + area.height;
    },
    cardHeight(key) {
      const card = this.cardByKey(key);
      if (card && card.height && card.card_type !== 'pin') {
        return this.isArea(card) ? this.areaHeight(card) : card.height;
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
      // A group or background takes the cards on it along
      const followers = this.cardList.filter(card => this.isArea(card) && ids.includes(card.key)).flatMap(group => (
        this.cardsOn(group).filter(card => !ids.includes(card.key)).map(card => ({ key: card.key, group: group.key, x: card.x - group.x, y: card.y - group.y }))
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
      const moved = [...ids, ...(this.moving.followers || []).map(({ key }) => key)];
      this.settle();
      this.moving = null;
      this.dropGroup = null;
      this.guides = [];
      this.movePoints(ids);
      this.cardList.filter(card => moved.includes(card.key)).forEach(card => {
        const node = this.flow.findNode(card.key);
        if (node) {
          card.x = Math.round(node.position.x);
          card.y = Math.round(node.position.y);
        }
      });
      // One linked to a spacer goes back to its gap
      this.settle();
      this.syncNodes();
      this.saveLayout();
    },

    openTutorials(key = null) {
      this.tutorial = key;
      this.tutorialsOpen = true;
    },

    // The cards picked, lined up or evenly spaced; a group takes the cards on it along
    arrange(tool) {
      this.record();
      const cards = this.arrangeable;
      const boxes = cards.map(card => ({ key: card.key, ...this.rect(card) }));
      const places = tool.space ? spaceOut(boxes, tool.key === 'across') : lineUp(boxes, tool.key);
      const moves = cards.map((card, index) => ({
        cards: [card, ...(this.isArea(card) ? this.cardsOn(card).filter(other => !cards.includes(other)) : [])],
        x: Math.round(places[card.key].left - boxes[index].left),
        y: Math.round(places[card.key].top - boxes[index].top),
      }));
      moves.forEach(({ cards: moved, x, y }) => moved.forEach(card => {
        card.x += x;
        card.y += y;
      }));
      // One linked to a spacer keeps its gap
      this.settle();
      this.syncNodes();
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

    // Size: a card's right edge (width), or one edge or a corner (both) of a note, text, shape or group, dragged in snap-grid steps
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
        startWidth: this.cardWidth(card),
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
      const least = card.card_type === 'spacer' ? MIN_GAP : MIN_ITEM;
      const clampHeight = height => Math.min(MAX_WIDTH, Math.max(least, height));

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
          top = Math.min(snap(startTop + dy), bottom - least);
          card.height = clampHeight(bottom - top);
        } else if (edge.includes('b')) {
          card.height = clampHeight(snap(bottom + dy) - startTop);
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
    toggleInstructions(open) {
      this.instructionsOpen = open;
      Cookies.set('dashboardinstructions', open ? 'open' : 'closed', { expires: 365, path: '/' });
    },
    // A panel beside the cards picked, or in the middle of the view with none
    addInstructions() {
      const cards = this.flow.getSelectedNodes.value.map(node => node.id).filter(this.cardByKey).slice(0, 20);
      const at = cards.length ? {} : this.viewCentre(384);
      this.toggleInstructions(true);
      this.tempCount += 1;
      this.setInstructions([...this.instructions, { key: `new-panel-${this.tempCount}`, cards, ...at, steps: [{ key: `new-step-${this.tempCount}`, text: '', cards: [] }] }]);
    },
    setInstructions(steps) {
      this.instructions = steps;
      this.saveInstructions();
    },
    saveInstructions() {
      clearTimeout(this.lookTimers.instructions);
      this.lookTimers.instructions = setTimeout(() => {
        delete this.lookTimers.instructions;
        const ids = keys => keys.map(key => this.cardByKey(key)?.id).filter(Boolean);
        this.saveBoard({ instructions: this.instructions.map(({ cards, x, y, steps }) => ({ x, y, cards: ids(cards), steps: steps.map(step => ({ text: step.text, cards: ids(step.cards) })) })) });
      }, 600);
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
    // A view; the site dashboard's spots are areas ({ box }), shown whole on any screen
    // An example board's part with the instructions beside it
    withPanels({ x, y, width, height }) {
      const panels = this.$refs.instructions ? Object.values(this.$refs.instructions.boxes).filter(box => box.top < y + height && box.bottom > y && box.right > x - 450 && box.left < x + width + 450) : [];
      const left = Math.min(x, ...panels.map(box => box.left - 16));
      const right = Math.max(x + width, ...panels.map(box => box.right + 16));
      return { x: left, y, width: right - left, height };
    },
    goTo(view, duration = 300) {
      if (view.box) {
        this.flow.fitBounds(this.withPanels(view.box), { padding: 0, duration });
        return;
      }
      this.flow.setViewport({ x: view.x, y: view.y, zoom: view.zoom }, { duration });
    },
    // A card or area from the contents: whole if it stays readable, else its width with its top in view
    goToCard(card) {
      this.goToCards([card]);
    },
    // Several at once: all of them in view
    goToCards(cards) {
      this.follow(() => cards.map(this.rect).filter(Boolean));
    },
    // Goes there, and again when cards loading on the way grow and push it along, until someone moves the board themselves
    follow(rects) {
      this.stopFollowing();
      this.goToRects(rects());
      const unwatch = this.$watch(() => JSON.stringify(rects()), () => this.goToRects(rects()));
      const timer = setTimeout(this.stopFollowing, 15000);
      this.unfollow = () => {
        unwatch();
        clearTimeout(timer);
      };
    },
    stopFollowing() {
      this.unfollow?.();
      this.unfollow = null;
    },
    goToRects(rects) {
      if (!rects.length) {
        return;
      }
      const rect = { left: Math.min(...rects.map(item => item.left)), right: Math.max(...rects.map(item => item.right)), top: Math.min(...rects.map(item => item.top)), bottom: Math.max(...rects.map(item => item.bottom)) };
      rect.centreX = (rect.left + rect.right) / 2;
      rect.centreY = (rect.top + rect.bottom) / 2;
      const box = this.$refs.canvasBox.getBoundingClientRect();
      const wide = Math.min(1, (box.width * 0.9) / (rect.right - rect.left));
      const high = (box.height * 0.9) / (rect.bottom - rect.top);
      const zoom = Math.max(this.minZoom, high >= wide / 2 ? Math.min(wide, high) : wide);
      const y = high >= wide / 2 ? box.height / 2 - rect.centreY * zoom : box.height * 0.05 - rect.top * zoom;
      this.goTo({ x: box.width / 2 - rect.centreX * zoom, y, zoom });
    },
    onPress(event) {
      this.stopFollowing();
      this.pressedAt = { x: event.clientX, y: event.clientY };
    },
    // The middle button moves the board too: let go on a link after that, it isn't a click on it
    onMiddleClick(event) {
      if (event.button === 1 && this.pressedAt && Math.hypot(event.clientX - this.pressedAt.x, event.clientY - this.pressedAt.y) > 4) {
        event.preventDefault();
        event.stopPropagation();
      }
    },
    // A card's link: on the site dashboard, to a page that's on the board, goes there; any other opens in a new tab, so the
    // board stays. The site's buttons open their page themselves, so theirs is opened here
    onLink(event) {
      const link = event.target.closest('a[href]');
      // One that leaves the board, wherever its page is
      if (link?.hasAttribute('data-new-tab')) {
        link.target = '_blank';
        return;
      }
      if (!link || event.ctrlKey || event.metaKey || event.shiftKey || !link.closest('.vue-flow__node') || !/^https?:$/.test(link.protocol) || link.getAttribute('href').startsWith('#') || link.hasAttribute('download')) {
        return;
      }
      let path = link.pathname;
      try {
        path = decodeURIComponent(path);
      } catch {
        // A name with a bare % in it stays as it is
      }
      const onBoard = link.origin === window.location.origin && (this.goToPage(path, link.search) || this.showMatchPlayers(path, link));
      if (!onBoard && link.getAttribute('role') !== 'button') {
        link.target = '_blank';
        return;
      }
      if (!onBoard) {
        window.open(link.href, '_blank');
      }
      event.preventDefault();
      event.stopPropagation();
    },
    // A match clicked in another card, in the Match Players cards in its group, or else all of them
    showMatchPlayers(path, link) {
      const replayId = Number(path.match(/^\/Match\/Single\/(\d+)\/?$/)?.[1]);
      const cards = replayId ? this.cardList.filter(card => card.card_type === 'block_match_players') : [];
      const from = cards.length && this.cardByKey(link.closest('.vue-flow__node').dataset.id);
      const near = from ? cards.filter(card => this.groupOf(card) === this.groupOf(from)) : [];
      (near.length ? near : cards).forEach(card => {
        this.record();
        this.setContent(card, { replay_id: replayId });
      });
      return cards.length > 0;
    },
    // The board's own page for an address, false when it isn't on the board. A player's address (/Player/{battletag}/
    // {blizz_id}/{region}) also puts that player on the page, and one with filters (?hero=, ?ff_battletag=) sets the page's
    goToPage(path, search = '') {
      // /Global/Hero/Maps ahead of /Global/Hero/{hero}, and /Esports/HeroesInternational?tournament=main ahead of the page without it
      const given = new URLSearchParams(search);
      const blanks = address => address.split('{').length;
      const analytics = path.startsWith('/Analytics') ? analyticsAt(path) : {};
      if (!analytics) {
        return false;
      }
      const spots = this.spots.flatMap(item => (item.path ? [item.path].flat().map(address => {
        const [route, needs] = address.split('?');
        return { ...item, path: route, needs: [...new URLSearchParams(needs || '')] };
      }) : [])).filter(spot => spot.needs.every(([key, value]) => given.get(key) === value)).sort((a, b) => blanks(a.path) - blanks(b.path) || b.needs.length - a.needs.length);
      for (const spot of spots) {
        const names = [];
        const pageTop = this.cardList.find(card => card.id === spot.top);
        const page = this.cardTypes.player_pages[pageTop?.content?.page];
        const pattern = new RegExp('^' + spot.path.replace(/\{(\w+)\}/g, (all, name) => { names.push(name); return '([^/]+)'; }) + (page?.hero_view ? '(?:/([^/]+))?' : '') + '/?$');
        const match = path.match(pattern);
        if (match) {
          const player = Object.fromEntries(names.map((name, index) => [name, match[index + 1]]));
          // The one the page takes its player from, so its other pages change with it
          const top = player.blizz_id && pageTop?.card_type !== 'block_global_top' && this.playerSource(pageTop);
          if (top) {
            this.setContent(top, { player: { battletag: player.battletag, blizz_id: Number(player.blizz_id), region: Number(player.region) } });
          }
          // A global page: the hero and filters in the address, else as the page opens
          if (pageTop?.card_type === 'block_global_top') {
            const query = new URLSearchParams(search);
            Object.entries(analytics).forEach(([key, value]) => query.set(key, value));
            // An esports team, player, division or series
            (this.cardTypes.global_pages[pageTop.content.page]?.address || []).forEach(key => player[key] && query.set(key, player[key]));
            // One with every section open stays so
            if (new URLSearchParams(pageTop.content.query || '').get('tab') === 'all') {
              query.set('tab', 'all');
            }
            this.setContent(pageTop, { hero: player.hero || null, ally_enemy: player.ally_enemy || null, query: query.toString() });
          }
          // A match, or a player's latest one
          if (this.cardTypes.cards[pageTop?.card_type]?.latest_match) {
            this.setLook(pageTop, 'filters', { ...pageTop.filters, replay_id: Number(player.replay_id) || undefined });
          }
          // A hero in the address (/Talents/Abathur)
          const hero = page?.hero_view ? match[names.length + 1] || null : null;
          if (page?.hero_view) {
            this.setContent(pageTop, { more: { ...pageTop.content.more, hero } });
          }
          if (page && search) {
            const query = new URLSearchParams(search);
            const list = key => query.get(key)?.split(',').filter(Boolean) || null;
            const names = { game_map: 'map', minimumgames: 'minimum_games', groupsize: 'group_size' };
            const lists = page.props?.multiheroandrole ? ['game_map', 'hero', 'role'] : ['game_map'];
            this.setContent(pageTop, {
              game_type: list('game_type'),
              season: (list('season') || []).map(Number).filter(Boolean),
              start_date: null,
              end_date: null,
              more: Object.fromEntries(page.filters.map(key => [key, lists.includes(key) ? list(names[key] || key) || [] : (key === 'hero' && hero) || query.get(names[key] || key)])),
            });
          }
          this.goTo(spot);
          return true;
        }
      }
      return false;
    },
    // A hero picked in a page's card: its top's, so the page's filters stay, or the card's own when nothing feeds it
    pickHero(key, hero) {
      const card = this.cardByKey(key);
      const groups = card ? this.groupsOf(card) : [];
      const top = card && [...this.arrowList.filter(arrow => arrow.pass && arrow.target.key === key).map(arrow => this.cardByKey(arrow.source.key)), ...groups.flatMap(this.groupMembers)]
        .find(other => this.cardTypes.player_pages[other?.content?.page]?.hero_view);
      if (top) {
        this.setContent(top, { more: { ...top.content.more, hero } });
      } else if (card) {
        this.setLook(card, 'filters', { ...card.filters, hero: hero || undefined });
      }
    },
    // The same in a global page's card: { hero, ally_enemy, query }
    pickPage(key, patch) {
      const card = this.cardByKey(key);
      const groups = card ? this.groupsOf(card) : [];
      const page = this.cardTypes.cards[card?.card_type]?.global_page;
      const top = page && [...this.arrowList.filter(arrow => arrow.pass && arrow.target.key === key).map(arrow => this.cardByKey(arrow.source.key)), ...groups.flatMap(this.groupMembers)]
        .find(other => other?.card_type === 'block_global_top' && other.content?.page === page);
      if (top) {
        this.setContent(top, patch);
      } else if (card) {
        const { query, ...rest } = patch;
        this.setLook(card, 'filters', { ...card.filters, ...rest, ...(query === undefined ? {} : { page_query: query }) });
      }
    },
    // Whether what a global page's top feeds is loading
    topBusy(top) {
      const group = this.groupOf(top);
      return Object.keys(this.busyCards).map(key => this.cardByKey(key)).filter(Boolean).some(card => (group && this.groupsOf(card).includes(group))
        || this.arrowList.some(arrow => arrow.pass && arrow.source.key === top.key && arrow.target.key === card.key));
    },
    // Moves the board so part of a page is at the top
    showPart(element) {
      const board = this.flow.vueFlowRef.value;
      if (element && board) {
        const { x, y, zoom } = this.flow.viewport.value;
        this.flow.setViewport({ x, y: y - (element.getBoundingClientRect().top - board.getBoundingClientRect().top - 24), zoom }, { duration: 300 });
      }
    },
    openPlayer(player) {
      this.openPath(`/Player/${player.battletag}/${player.blizz_id}/${player.region}`);
    },
    // A page of the site: the board's copy of it, or a new tab
    openPath(path) {
      const [route, search] = path.split('?');
      if (!this.goToPage(route, search)) {
        window.open(path, '_blank');
      }
    },
    // Boards
    // Its row turns into a box to type in
    typeBoard(text) {
      this.boardText = text;
      this.$nextTick(() => {
        const box = [this.$refs.boardName].flat()[0];
        box?.focus();
        box?.select();
      });
    },
    startRename(item) {
      this.addingBoard = false;
      this.renaming = item.id;
      this.typeBoard(item.name);
    },
    startAdding() {
      this.renaming = null;
      this.addingBoard = true;
      this.typeBoard('');
    },
    // The board already open: nothing to switch to
    stayOn(item, event) {
      if (item.id === this.boardInfo.id && !event.ctrlKey && !event.metaKey) {
        event.preventDefault();
        this.boardMenuOpen = false;
      }
    },
    // The only board can't be deleted, only emptied
    canRemove() {
      return this.boardList.length > 1 || this.cardList.length > 0 || this.arrowList.length > 0;
    },
    askRemove(item) {
      this.boardMenuOpen = false;
      if (this.boardList.length > 1) {
        this.deletingBoard = item;
      } else {
        this.resetOpen = true;
      }
    },
    // The site's board as one of the user's own, opening on the same views in their window
    setStyle(style) {
      if (style !== this.board.style) {
        sessionStorage.setItem('dashboard-style-set', '1');
        window.location.href = '?board=' + this.board.styles[style];
      }
    },
    async copySite() {
      const data = await this.request(() => this.$axios.post(`/api/v2/dashboard/site/${this.board.id}/copy`));
      if (!data?.board) {
        return;
      }
      const { width, height } = this.$refs.canvasBox.getBoundingClientRect();
      // Clear of the buttons at the top and the bar at the bottom
      const bars = 80;
      const spots = this.spots.filter(spot => !spot.part).map(({ id, name, box: part }) => {
        const box = this.withPanels(part);
        const zoom = Math.min(width / box.width, (height - 2 * bars) / box.height, this.maxZoom);
        return { id, name, x: Math.round(width / 2 - (box.x + box.width / 2) * zoom), y: Math.round(height / 2 - (box.y + box.height / 2) * zoom), zoom: Math.round(zoom * 1000) / 1000 };
      });
      const { x, y, zoom } = spots[0];
      await this.send(() => this.$axios.patch('/api/v2/dashboard/boards/' + data.board.id, { home: { x, y, zoom }, spots }));
      window.location.href = '/Dashboard?board=' + data.board.id;
    },
    async copyPublished() {
      const data = await this.request(() => this.$axios.post(`/api/v2/dashboard/published/${this.board.published_id}/copy`));
      if (data?.board) {
        window.location.href = '/Dashboard?board=' + data.board.id;
      }
    },
    async createBoard() {
      const name = this.boardText.trim();
      if (!name || this.saving) {
        return;
      }
      const data = await this.request(() => this.$axios.post('/api/v2/dashboard/boards', { name }));
      if (data?.board) {
        window.location.href = '/Dashboard?board=' + data.board.id;
      }
    },
    async renameBoard(item) {
      const name = this.boardText.trim();
      if (!name) {
        return;
      }
      this.renaming = null;
      if (name === item.name) {
        return;
      }
      const data = await this.send(() => this.$axios.patch(`/api/v2/dashboard/boards/${item.id}`, { name }));
      if (data?.board) {
        item.name = data.board.name;
        if (item.id === this.boardInfo.id) {
          this.boardInfo.name = data.board.name;
        }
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
      const board = this.deletingBoard;
      this.deletingBoard = null;
      const data = await this.request(() => this.$axios.delete(`/api/v2/dashboard/boards/${board.id}`));
      if (data && board.id === this.boardInfo.id) {
        window.location.href = '/Dashboard';
      } else if (data) {
        this.boardList = this.boardList.filter(item => item.id !== board.id);
      }
    },
    // Sharing
    async setSharing(enabled, newLink = false) {
      // A double click would check twice
      if (this.saving) {
        return;
      }
      this.checking = enabled;
      const data = await this.request(() => this.$axios.post(`/api/v2/dashboard/boards/${this.boardInfo.id}/share`, { enabled, new_link: newLink, accept_terms: this.termsTicked }));
      this.checking = false;
      if (data?.board) {
        const { share_token, share_state, share_found } = data.board;
        Object.assign(this.boardInfo, { share_token, share_state, share_found });
        this.termsAccepted = this.termsAccepted || enabled;
      }
    },
    async publishBoard(form) {
      // The server copies what it has saved
      if (this.deleting || this.layoutSaving || [...this.cardList, ...this.arrowList].some(item => item.pending)) {
        this.error = this.$t('Your last change is still saving. Try again in a moment.');
        return;
      }
      const data = await this.request(() => this.$axios.post(`/api/v2/dashboard/boards/${this.boardInfo.id}/publish`, form));
      if (data) {
        this.boardInfo.published = data.published;
        this.termsAccepted = true;
        this.publishOpen = false;
        this.shareOpen = true;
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
        await copyText(text);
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
      // A shared board's viewer picks for themselves only
      if (this.readonly) {
        return;
      }
      // Not saved yet: sent along once it has its id
      if (card.pending) {
        card.unsaved = [...new Set([...(card.unsaved || []), key])];
        return;
      }
      const timer = `${card.key}-${key}`;
      clearTimeout(this.lookTimers[timer]);
      this.lookTimers[timer] = setTimeout(async () => {
        delete this.lookTimers[timer];
        await this.send(() => this.$axios.patch(`/api/v2/dashboard/cards/${card.id}`, { [key]: key === 'content' ? this.contentToServer(card[key]) : card[key] }));
      }, 400);
    },
    // A section's stats of one kind together: whole panels and numbers (times last), then percentages from
    // a new row
    alikeTypes(types) {
      const isStat = type => ['stat', 'value'].includes(type.kind);
      const isTime = type => ['duration', 'seconds'].includes(type.format) ? 1 : 0;
      const percents = types.filter(type => isStat(type) && type.format === 'percent');
      const numbers = types.filter(type => isStat(type) && type.format !== 'percent').sort((a, b) => isTime(a) - isTime(b));
      const panels = types.filter(type => !isStat(type));
      return numbers.length ? [[...panels, ...numbers], percents].filter(group => group.length) : [[...panels, ...percents]];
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
      return { stat: 'dashboard-stat-card', page: 'dashboard-page-panel', analytics: 'dashboard-analytics-panel', analytics_stat: 'dashboard-analytics-stat', fetch: 'dashboard-fetch-panel', talent_builder: 'dashboard-talent-builder-panel', recipe: 'dashboard-recipe-panel', value: 'dashboard-value-card' }[type.kind] || type.component;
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
    // count, nor groups and backgrounds: they're made to have cards on them
    freeSpot(start, width, height) {
      const gap = UNIT * 2;
      const snap = value => Math.round(value / UNIT) * UNIT;
      const taken = this.cardList.filter(card => !['shape', 'pin'].includes(card.card_type) && !this.isArea(card)).map(this.rect).filter(Boolean);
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
    // A block's form (a note's colours or values) opens above it: the board moves down when that's off the top or under the buttons
    showForm(form) {
      const over = this.$refs.canvasBox.getBoundingClientRect().top + 80 - form.getBoundingClientRect().top;
      if (over > 0) {
        const { x, y, zoom } = this.flow.getViewport();
        this.flow.setViewport({ x, y: y + over, zoom }, { duration: 300 });
      }
    },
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
        payload.content = this.contentToServer(fields.content);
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
      // A step can be linked to it already, or undo has brought it back with a new id
      if (this.instructions.some(panel => [panel, ...panel.steps].some(({ cards }) => cards.includes(card.key)))) {
        this.saveInstructions();
      }
      card.pending = false;
      const saved = JSON.parse(this.savedLayout);
      saved.push([data.card.id, data.card.x, data.card.y, data.card.width, data.card.height ?? null]);
      this.savedLayout = JSON.stringify(saved);
      // Whatever was changed meanwhile
      (card.unsaved || []).forEach(key => this.setLook(card, key, card[key]));
      card.unsaved = [];
      // Undo brought it back under a new id: the notes showing its values, and Mixes of its numbers, are saved with it
      this.cardList.filter(other => [...(other.content?.values || []), ...(other.content?.inputs || [])].some(value => value.card === card.key)).forEach(note => this.setLook(note, 'content', note.content));
      this.saveLayout();
      this.flushArrows();
    },
    addItem(kind) {
      this.record();
      const item = this.cardTypes.items[kind];
      const fields = { card_type: kind, width: item.width, height: item.height, filters: null, content: { ...item.content } };
      // A group or background goes around the cards picked, with room for a name
      const picked = this.isArea(fields) ? this.flow.getSelectedNodes.value.map(node => this.cardByKey(node.id)).filter(card => card && !this.isArea(card)) : [];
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
    // A note's values and a Mix's inputs name their card by its key on the board, and by its id when saved
    contentFromServer(content) {
      // PHP's empty list, for a block with no settings
      if (Array.isArray(content)) {
        return {};
      }
      return this.withCards(content, id => `card-${id}`);
    },
    contentToServer(content) {
      return this.withCards(content, key => this.cardByKey(key)?.id || 0);
    },
    withCards(content, name) {
      const lists = ['values', 'inputs'].filter(key => content?.[key]);
      return lists.length ? { ...content, ...Object.fromEntries(lists.map(key => [key, content[key].map(value => ('card' in value ? { ...value, card: name(value.card) } : value))])) } : content;
    },
    recipeError(error) {
      return error.response?.data?.message || this.$t('That change could not be saved. Please try again.');
    },
    async loadRecipes() {
      if (this.savedRecipes) {
        return null;
      }
      try {
        this.savedRecipes = (await this.$axios.get('/api/v2/dashboard/recipes')).data.recipes;
        return null;
      } catch {
        return this.$t('Your saved recipes could not load.');
      }
    },
    // id: the saved one it replaces, if any
    async saveRecipe({ id = null, name, recipe, forPlayer }) {
      try {
        const { data } = id
          ? await this.$axios.patch(`/api/v2/dashboard/recipes/${id}`, { name, recipe })
          : await this.$axios.post('/api/v2/dashboard/recipes', { name, recipe, for_player: forPlayer });
        if (this.savedRecipes) {
          this.savedRecipes = [...this.savedRecipes.filter(item => item.id !== data.recipe.id), data.recipe].sort((a, b) => a.name.localeCompare(b.name));
        }
        return null;
      } catch (error) {
        return this.recipeError(error);
      }
    },
    async deleteRecipe(id) {
      try {
        await this.$axios.delete(`/api/v2/dashboard/recipes/${id}`);
        this.savedRecipes = this.savedRecipes.filter(item => item.id !== id);
        return null;
      } catch (error) {
        return this.recipeError(error);
      }
    },
    cardTitle(card) {
      const type = this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type];
      if (card.card_type === 'block_mix' && card.content?.name) {
        return card.content.name;
      }
      // A recipe's own name
      if (type?.kind === 'recipe' && card.filters?.recipe?.name) {
        return card.filters.recipe.name;
      }
      // One section of a league's page, or of Analytics
      if (type?.body && SECTIONS[card.filters?.section]) {
        return `${this.$t(type.title)}: ${this.$t(SECTIONS[card.filters.section].title)}`;
      }
      const pieces = this.cardTypes.global_pages[type?.global_page]?.section_titles;
      if (pieces?.[card.filters?.section]) {
        return `${this.$t(type.title)}: ${this.$t(pieces[card.filters.section])}`;
      }
      if (type?.body && card.filters?.section) {
        return this.$t(Object.values(this.cardTypes.cards).find(other => other.kind === 'analytics' && other.tab === card.filters.section)?.title || type.title);
      }
      return type ? this.$t(type.title) : this.$t('Card unavailable');
    },
    // What an AI chat needs to help with the board a panel of instructions is about, or without one, to start a new board
    promptFor(panel) {
      const names = { $t: this.$t, $heroName: this.$heroName, $mapName: this.$mapName, dashboardFilters: this.filters };
      return aiPrompt(names, {
        guide: this.cardTypes.guide, boardName: this.boardInfo.name, takes: this.takes, passes: type => this.offers(type), panel,
        cards: this.cardList, arrows: this.arrowList, cardTypes: this.cardTypes, titleOf: this.cardTitle, groupsOf: this.groupsOf,
      });
    },
    async copyPrompt() {
      try {
        await copyText(this.promptFor());
      } catch {
        this.error = this.$t('That could not be copied. Reload the page and try again.');
        return;
      }
      this.error = null;
      this.promptCopied = true;
      setTimeout(() => { this.promptCopied = false; }, 4000);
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
    offers(type, card = null) {
      if (!type) {
        return [];
      }
      if (card?.card_type === 'block_combine') {
        return this.combineKinds(card);
      }
      if (card?.card_type === 'block_mix') {
        return this.mixKinds(card);
      }
      const offers = [...(type.outputs || []), ...(type.kind === 'recipe' ? recipeOutputs(card?.filters.recipe, this.cardTypes.recipes) : [])];
      if (type.kind === 'stat') {
        offers.push(type.subject, ...(type.group ? [type.group] : []));
      }
      return [...new Set(offers.filter(kind => ['hero', 'map', 'role', 'player', 'build', 'timeframe', 'game_type', 'season', 'dates', 'ngs_team'].includes(kind)))];
    },
    takes(type) {
      if (!type) {
        return [];
      }
      const filters = type.filters || [];
      const takes = [...(type.takes || [])];
      if (type.subject === 'hero' || type.group === 'hero' || filters.includes('hero')) takes.push('hero');
      if (type.subject === 'map' || type.group === 'map' || filters.includes('game_map')) takes.push('map');
      if (type.subject === 'role' || type.group === 'role' || filters.includes('role')) takes.push('role');
      if (type.subject === 'player' || filters.includes('player')) takes.push('player');
      if (filters.includes('friend')) takes.push('friend');
      if (type.kind === 'talent_builder') takes.push('build');
      if (filters.includes('timeframe')) takes.push('timeframe');
      if (filters.includes('game_type')) takes.push('game_type');
      if (filters.includes('season')) takes.push('season');
      if (filters.includes('start_date')) takes.push('dates');
      // A page's cards take the rest of its top's filters: hero, map, minimum games...
      if (type.body) takes.push('page_filters');
      // A card with one hero and a list of heroes as rows (Matchups) takes a hero for each: 'hero' the one, 'compare' a row
      if (this.comparesKind(type)) takes.push('compare');
      return takes;
    },
    comparesKind(type) {
      const fixed = { hero: 'hero', map: 'game_map', role: 'role' };
      return type && type.kind === 'stat' && fixed[type.subject] && (type.filters || []).includes(fixed[type.subject]) ? type.subject : null;
    },
    // The kinds a card has a row for each of, all of which an arrow can pass at once
    offersEvery(card) {
      const type = this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type];
      return ['block_combine', 'block_mix'].includes(card.card_type) || ['stat', 'recipe'].includes(type?.kind) ? this.offers(type, card).filter(kind => LISTS[kind]) : [];
    },
    // The kinds a card type can use several of: its rows, or what a recipe's games are of
    takesEvery(type) {
      return Object.keys(LISTS).filter(kind => type && (type.subject === kind || type.group === kind || (type.kind === 'recipe' && (type.filters || []).includes(FIXED[kind]))));
    },
    // What an arrow between two cards could pass
    // A group takes what any card in it does: an arrow into it is one to each of them
    takesOf(card, arrow = null) {
      if (card?.card_type === 'block_combine') {
        return this.combineKinds(card, arrow);
      }
      // From another top, only its player
      if (card?.card_type === 'block_player_top' && this.picksSeveral(this.cardByKey(arrow?.source.key))) {
        return ['player'];
      }
      if (card?.card_type === 'block_player') {
        return this.cardByKey(arrow?.source.key)?.card_type === 'block_friends' ? ['player'] : [];
      }
      if (this.isReportTop(card)) {
        return this.cardByKey(arrow?.source.key)?.card_type === 'block_ngs_team' ? ['ngs_team'] : [];
      }
      if (card?.card_type === 'group') {
        return [...new Set(this.cardsIn(card).flatMap(member => this.takes(this.cardTypes.cards[member.card_type])))];
      }
      return this.takes(card && (this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type]));
    },
    // The arrows that pass something to a card: its groups', the biggest first, then its own, which win
    arrowsInto(card) {
      return [...this.groupsOf(card)].reverse().concat(card).flatMap(this.arrowsTo);
    },
    // The ones to itself; a group's from inside it don't count
    arrowsTo(card) {
      return this.arrowList.filter(arrow => {
        const from = arrow.pass && arrow.target.key === card.key && this.cardByKey(arrow.source.key);
        return from && !(card.card_type === 'group' && this.groupsOf(from).includes(card));
      });
    },
    // A card, a picker, or a group with either in it; not a note, a shape or a site block
    usesData(card) {
      if (card.card_type === 'group') {
        return this.cardsIn(card).some(member => this.usesData(member));
      }
      return !!this.cardTypes.cards[card.card_type] || !!this.cardTypes.items[card.card_type]?.outputs?.length || ['block_combine', 'block_mix'].includes(card.card_type);
    },
    passOptions(arrow) {
      const from = arrow.source.key && this.cardByKey(arrow.source.key);
      const to = arrow.target.key && this.cardByKey(arrow.target.key);
      if (!from || !to) {
        return [];
      }
      const typeOf = card => this.cardTypes.cards[card.card_type] || this.cardTypes.items[card.card_type];
      const takes = this.takesOf(to, arrow);
      if (this.loops(arrow)) {
        return [];
      }
      // Rows and their numbers, all at once
      if (to.card_type === 'block_mix') {
        return ['stat', 'recipe'].includes(this.cardTypes.cards[from.card_type]?.kind) ? ['numbers'] : [];
      }
      // Into the group it's in itself, it would pass on to itself
      if (to.card_type === 'group' && (from.card_type === 'group' || this.groupsOf(from).includes(to))) {
        return [];
      }
      // A block of several pickers passes all of them that the card can use, as a group does
      if (this.picksSeveral(from)) {
        const friend = takes.includes('friend') && typeOf(from).outputs.includes('player');
        return takes.some(kind => typeOf(from).outputs.includes(kind)) ? ['group', ...(friend ? ['friend'] : [])] : [];
      }
      // A group passes on all its pickers that the card can use
      if (from.card_type === 'group') {
        if (to.card_type === 'block_combine') {
          return !this.groupsOf(to).includes(from) && this.listedIn(from).some(kind => takes.includes(kind)) ? ['group'] : [];
        }
        const compares = this.comparesKind(this.cardTypes.cards[to.card_type]);
        const holds = compares && this.groupMembers(from).some(card => (this.cardTypes.items[card.card_type]?.outputs || []).includes(compares));
        return this.takes(this.cardTypes.cards[to.card_type]).length ? ['group', ...(holds ? ['compare'] : [])] : [];
      }
      const offers = this.offers(typeOf(from), from);
      const compares = this.comparesKind(typeOf(to));
      // A player can be who the card is about, or who their games are with
      const friend = takes.includes('friend') && offers.includes('player');
      // A build's own dot passes that build's hero alone
      const several = to.card_type === 'group' ? this.cardsIn(to).flatMap(member => this.takesEvery(this.cardTypes.cards[member.card_type]))
        : (to.card_type === 'block_combine' ? takes : this.takesEvery(this.cardTypes.cards[to.card_type]));
      const every = buildRow(arrow.source.side) === null ? this.offersEvery(from).filter(kind => several.includes(kind)).map(kind => `all_${kind}`) : [];
      return [...offers.filter(kind => takes.includes(kind)), ...every, ...(friend ? ['friend'] : []), ...(compares && offers.includes(compares) ? ['compare'] : [])];
    },
    publish(card, kind, value) {
      if (JSON.stringify(this.outputs[card.key]?.[kind] ?? null) === JSON.stringify(value ?? null)) {
        return;
      }
      this.outputs = { ...this.outputs, [card.key]: { ...(this.outputs[card.key] || {}), [kind]: value } };
    },
    // Groups. A card is in the smallest one its title is on: its own height, which changes as it loads, doesn't count
    groupOf(card) {
      return card.card_type === 'group' ? null : this.groupsOf(card)[0] || null;
    },
    // Every one around a card or a smaller group, the smallest first
    groupsOf(card) {
      const x = card.x + card.width / 2;
      const y = card.y + 30;
      const size = card.card_type === 'group' ? card.width * card.height : 0;
      return this.groups.filter(group => group.width * group.height > size && x >= group.x && x <= group.x + group.width && y >= group.y && y <= group.y + group.height);
    },
    // A page's top: its player and filters
    picksSeveral(card) {
      return (this.cardTypes.items[card?.card_type]?.outputs || []).length > 1;
    },
    // Every card in a group, and in the smaller groups in it
    cardsIn(group) {
      return this.cardList.filter(card => card.card_type !== 'group' && this.groupsOf(card).includes(group));
    },
    groupMembers(group) {
      if (this.picksSeveral(group)) {
        return [group];
      }
      // A friend clicked only goes along the card's own arrows: as one of the group's players they'd be in every card
      const members = this.cardList.filter(card => this.groupOf(card) === group && card.card_type !== 'block_friends');
      // A Starting League's game types are where a page top in the group starts, and the top passes on the ones picked
      return members.some(card => card.card_type === 'block_player_top') ? members.filter(card => card.card_type !== 'block_old_league') : members;
    },
    // The cards on a background, by their titles as in a group; also the smaller backgrounds
    cardsOn(area) {
      const size = card => card.width * card.height;
      return this.cardList.filter(card => {
        const x = card.x + card.width / 2;
        const y = card.y + 30;
        return card !== area && x >= area.x && x <= area.x + area.width && y >= area.y && y <= area.y + area.height
          && (!this.isArea(card) || size(card) < size(area));
      });
    },
    // What its pickers have picked, [{ kind, value }]. Several heroes, maps, roles or players come as a list, top left
    // first: a card with rows shows them all, one about a single hero the first. Of anything else, the first
    // An NGS Team Picker's report: the top its arrow goes to, or the one in a group with it
    isReportTop(card) {
      return card?.card_type === 'block_global_top' && card.content?.page === 'ngs_scouting_report';
    },
    reportTop(card) {
      const linked = this.arrowList.filter(arrow => arrow.pass === 'ngs_team' && arrow.source.key === card.key).map(arrow => this.cardByKey(arrow.target.key));
      return [...linked, ...this.groupsOf(card).flatMap(this.groupMembers)].find(this.isReportTop) || null;
    },
    hasTeamCard(top) {
      return this.cardList.some(card => card.card_type === 'block_ngs_team' && this.reportTop(card)?.key === top.key);
    },
    // A Player Picker's only arrows in are from a Friends card
    friendArrows(card) {
      return this.arrowList.filter(arrow => arrow.pass === 'player' && arrow.source.key === card.key);
    },
    isPlayerPicker(card) {
      return ['block_player', 'block_player_top'].includes(card?.card_type);
    },
    // The friend clicked: the one in the picker its arrow goes to, or kept with the card
    friendPicked(card) {
      const picker = this.friendArrows(card).map(arrow => this.cardByKey(arrow.target.key)).find(this.isPlayerPicker);
      return (picker || card).content?.[picker ? 'player' : 'friend'] || null;
    },
    pickFriend(card, player) {
      const targets = this.friendArrows(card).map(arrow => this.cardByKey(arrow.target.key));
      this.record();
      targets.filter(this.isPlayerPicker).forEach(picker => this.setContent(picker, { player }));
      if (targets.some(target => !this.isPlayerPicker(target))) {
        this.setContent(card, { friend: player });
      }
    },
    // A press on a player's row, dragged onto a card that takes one
    pressPlayer(player, event) {
      // A finger scrolls the list
      if (event.button || event.pointerType === 'touch') {
        return;
      }
      this.endPlayerDrag?.();
      const move = ({ clientX, clientY }) => {
        if (!this.playerDrag && Math.hypot(clientX - event.clientX, clientY - event.clientY) < PLAYER_DRAG_START) {
          return;
        }
        const over = document.elementFromPoint(clientX, clientY)?.closest('[data-player-drop]')?.dataset.playerDrop || null;
        if (!this.playerDrag || this.playerDrag.over !== over) {
          this.playerDrag = { over };
          this.draggedPlayer = player;
        }
        this.$nextTick(() => {
          if (this.$refs.draggedPlayer) {
            this.$refs.draggedPlayer.style.transform = `translate(${clientX + 12}px, ${clientY + 12}px)`;
          }
        });
      };
      const drop = () => {
        const card = this.playerDrag && this.cardByKey(this.playerDrag.over);
        if (this.playerDrag) {
          // Let go on the row it started on isn't a click
          const stop = click => { click.stopPropagation(); click.preventDefault(); };
          window.addEventListener('click', stop, { capture: true, once: true });
          setTimeout(() => window.removeEventListener('click', stop, { capture: true }));
        }
        this.endPlayerDrag();
        if (card?.card_type === 'block_tracked') {
          this.addTracked(player);
        } else if (card) {
          this.record();
          this.setContent(card, { player });
        }
      };
      const cancel = ({ type, key }) => {
        if (type !== 'keydown' || key === 'Escape') {
          this.endPlayerDrag();
        }
      };
      const listeners = { pointermove: move, pointerup: drop, pointercancel: cancel, keydown: cancel };
      Object.entries(listeners).forEach(([name, listener]) => window.addEventListener(name, listener));
      this.endPlayerDrag = () => {
        Object.entries(listeners).forEach(([name, listener]) => window.removeEventListener(name, listener));
        this.playerDrag = null;
        this.draggedPlayer = null;
        this.endPlayerDrag = null;
      };
    },
    // Tracked players are the account's, not the board's: nothing of them goes in its cards or its undo history
    async loadTracked() {
      if (this.tracked.players || this.trackedLoading) {
        return;
      }
      this.trackedLoading = true;
      try {
        this.tracked = { players: (await this.$axios.get('/api/v2/dashboard/tracked')).data.players, error: null };
      } catch (error) {
        this.tracked = { players: null, error: this.$t('This card could not load.') };
      } finally {
        this.trackedLoading = false;
      }
    },
    async changeTracked(call) {
      try {
        const { data } = await call();
        this.tracked.error = null;
        return data;
      } catch (error) {
        this.tracked.error = this.$t(error.response?.data?.message || 'That change could not be saved. Please try again.');
        return null;
      }
    },
    async addTracked(player) {
      const isThem = other => other.blizz_id === Number(player.blizz_id) && other.region === Number(player.region);
      if (!this.tracked.players || this.tracked.players.some(isThem)) {
        return;
      }
      const data = await this.changeTracked(() => this.$axios.post('/api/v2/dashboard/tracked', { blizz_id: player.blizz_id, region: player.region }));
      if (data?.player && !this.tracked.players.some(isThem)) {
        this.tracked.players.unshift(data.player);
      }
    },
    async voteTracked(player, up) {
      const data = await this.changeTracked(() => this.$axios.post(`/api/v2/dashboard/tracked/${player.id}/vote`, { up }));
      if (data) {
        player.score = data.score;
      }
    },
    // Whether it was saved
    async commentTracked(player, text) {
      return this.setComments(player, await this.changeTracked(() => this.$axios.post(`/api/v2/dashboard/tracked/${player.id}/comments`, { text })));
    },
    async uncommentTracked(player, id) {
      return this.setComments(player, await this.changeTracked(() => this.$axios.delete(`/api/v2/dashboard/tracked/${player.id}/comments/${id}`)));
    },
    setComments(player, data) {
      if (data) {
        player.comments = data.comments;
      }
      return !!data;
    },
    async removeTracked(player) {
      if (await this.changeTracked(() => this.$axios.delete(`/api/v2/dashboard/tracked/${player.id}`))) {
        this.tracked.players = this.tracked.players.filter(other => other.id !== player.id);
      }
    },
    // The card a page top or player picker has its player from: itself, one whose arrow passes it a player, or the first
    // with one in a bigger group around it. So one pick at the top of a group is every page's in it
    playerSource(card, seen = []) {
      if (!card || seen.includes(card)) {
        return null;
      }
      if (card.content?.player) {
        return card;
      }
      // The friend clicked in it
      if (card.card_type === 'block_friends' && card.content?.friend) {
        return { ...card, content: { player: card.content.friend } };
      }
      const into = this.arrowsInto(card).filter(arrow => ['player', 'group'].includes(arrow.pass));
      const own = arrow => arrow.target.key === card.key;
      const from = [...into.filter(own), ...into.filter(arrow => !own(arrow))]
        .map(arrow => this.playerSource(this.cardByKey(arrow.source.key), [...seen, card])).find(Boolean);
      if (from) {
        return from;
      }
      const [x, y] = [card.x + card.width / 2, card.y + 30];
      const size = group => group.width * group.height;
      return this.cardList
        .filter(group => group.card_type === 'group' && x >= group.x && x <= group.x + group.width && y >= group.y && y <= group.y + group.height)
        .sort((a, b) => size(a) - size(b))
        .map(group => this.cardsOn(group).filter(other => other.key !== card.key && other.content?.player).sort((a, b) => a.x - b.x || a.y - b.y)[0])
        .find(Boolean) || null;
    },
    // The player a top with none of its own shows
    linkedPlayer(card) {
      return this.playerSource({ ...card, content: { ...card.content, player: null, friend: null } }, [card])?.content.player || null;
    },
    async loadOldLeague(player) {
      const answer = await this.fetchShared('/api/v2/dashboard/old-league', { battletag: player.battletag, blizz_id: player.blizz_id, region: player.region }).catch(() => null);
      this.oldLeagues[`${player.blizz_id}-${player.region}`] = answer || { game_type: null, games: {} };
    },
    // What a Starting League card passes on: { ready, types }
    startingTypes(card) {
      const player = this.linkedPlayer(card);
      if (!player) {
        return { ready: true, types: null };
      }
      const league = this.oldLeagues[`${player.blizz_id}-${player.region}`];
      const { storm } = { ...this.cardTypes.items.block_old_league.content, ...card.content };
      const types = [storm && 'sl', league?.game_type].filter(Boolean);
      return { ready: !!league, types: league && types.length ? types : null };
    },
    // The game types a page top starts on: one picker's by its arrow, or a Starting League card's in a group with it
    linkedTypes(card) {
      const arrow = this.arrowsTo(card).find(({ pass }) => pass === 'game_type');
      const from = arrow ? this.cardByKey(arrow.source.key) : this.groupsOf(card).flatMap(this.cardsIn).find(other => other.card_type === 'block_old_league');
      if (!from) {
        return null;
      }
      return from.card_type === 'block_old_league' ? this.startingTypes(from) : { ready: true, types: this.sentValue(arrow) ?? null };
    },
    // The player an Analytics card's group or arrow is about, when it isn't the viewer: Analytics is the viewer's own
    // games, which would pass for that player's
    otherPlayer(key) {
      const player = this.ownPlayer && this.playerSource(this.cardByKey(key))?.content.player;
      return player && ['blizz_id', 'region'].some(id => Number(player[id]) !== Number(this.ownPlayer[id])) ? player : null;
    },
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
    // Combine. The kinds of list a group's or page top's pickers have
    listedIn(card) {
      return this.groupMembers(card).flatMap(member => this.cardTypes.items[member.card_type]?.outputs || []).filter(kind => LISTS[kind]);
    },
    // The kind of list an arrow into one brings
    listKind(arrow) {
      return arrow.pass === 'group' ? this.listedIn(this.cardByKey(arrow.source.key))[0] : [everyKind(arrow.pass), arrow.pass].find(kind => LISTS[kind]);
    },
    // Heroes, maps or roles, by the first arrow drawn into it; any of them until then. before: that arrow itself can still be any
    combineKinds(card, before = null) {
      const into = this.arrowsTo(card);
      const at = before ? into.findIndex(arrow => arrow.key === before.key) : -1;
      const kind = (at === -1 ? into : into.slice(0, at)).map(this.listKind).find(Boolean);
      return kind ? [kind] : Object.keys(LISTS);
    },
    // Mix. Its cards, top left first: { key, title, table }, the table null until the card has loaded
    mixInputs(card) {
      return this.mixCards(card).map(from => ({ key: from.key, title: this.cardTitle(from), table: this.outputs[from.key]?.numbers ?? null }));
    },
    mixCards(card) {
      const from = this.arrowsTo(card).filter(arrow => arrow.pass === 'numbers' && !this.loops(arrow)).map(arrow => this.cardByKey(arrow.source.key));
      return [...new Set(from)].sort((a, b) => a.y - b.y || a.x - b.x);
    },
    // What its rows can pass on, as its cards' can
    mixKinds(card) {
      return Object.keys(LISTS).filter(kind => this.mixCards(card).some(from => this.offers(this.cardTypes.cards[from.card_type], from).includes(kind)));
    },
    // An arrow that would bring a Combine or Mix its own rows back, through whatever it feeds
    // A Starting League only takes the player, so its game types going back to the page top aren't a circle
    loops({ source, target }) {
      const startsTop = (from, to) => this.cardByKey(from)?.card_type === 'block_old_league' && this.cardByKey(to)?.card_type === 'block_player_top';
      if (startsTop(source.key, target.key) || !source.key || !target.key || ![source.key, target.key].some(key => ['block_combine', 'block_mix'].includes(this.cardByKey(key)?.card_type))) {
        return false;
      }
      const found = new Set();
      const next = [target.key];
      while (next.length) {
        const key = next.pop();
        if (key === source.key) {
          return true;
        }
        if (!found.has(key)) {
          found.add(key);
          const card = this.cardByKey(key);
          next.push(...this.arrowList.filter(arrow => arrow.pass && arrow.source.key === key && arrow.target.key && !startsTop(key, arrow.target.key)).map(arrow => arrow.target.key),
            ...(card?.card_type === 'group' ? this.cardsIn(card).map(member => member.key) : []));
        }
      }
      return false;
    },
    // { kind, inputs: [{ key, title, values }], items }: its lists, top left first, and what they make. A list not in yet is null,
    // and so is what they make until all are
    combined(card) {
      const { how } = { ...this.cardTypes.items.block_combine.content, ...card.content };
      const [kind] = this.combineKinds(card);
      const inputs = this.arrowsTo(card).filter(arrow => this.listKind(arrow) === kind && !this.loops(arrow))
        .map(arrow => ({ arrow, from: this.cardByKey(arrow.source.key) }))
        .sort((a, b) => a.from.y - b.from.y || a.from.x - b.from.x)
        .map(({ arrow, from }) => {
          const value = arrow.pass === 'group' ? this.groupValues(from).find(entry => entry.kind === kind)?.value : this.sentValue(arrow);
          return { key: arrow.key, title: (from.card_type === 'group' && from.content?.text) || this.cardTitle(from), values: value == null ? null : [value].flat() };
        });
      if (!inputs.length || inputs.some(({ values }) => !values)) {
        return { kind, inputs, items: null };
      }
      const [first, ...others] = inputs.map(({ values }) => values);
      const items = {
        all: () => first.filter(item => others.every(list => list.includes(item))),
        any: () => [first, ...others].flat(),
        first: () => first.filter(item => !others.some(list => list.includes(item))),
      }[how]();
      return { kind, inputs, items: [...new Set(items)] };
    },
    // How many rows an arrow is passing, and how many there are; null while its card has none ready
    everyCount(arrow) {
      const [list, card] = [this.outputs[arrow.source.key]?.[arrow.pass], this.cardByKey(arrow.target.key)];
      const type = this.cardTypes.cards[card?.card_type];
      const kind = everyKind(arrow.pass);
      return list ? { sent: type && (type.subject === kind || type.group === kind) ? Math.min(list.length, this.subjectLimit(type)) : list.length, of: list.length } : null;
    },
    // What one card's arrow is passing. From a build's own dot, that build, or its hero alone
    sentValue(arrow) {
      const from = this.outputs[arrow.source.key];
      const row = ['build', 'hero'].includes(arrow.pass) ? buildRow(arrow.source.side) : null;
      return row === null ? from?.[arrow.pass] : (arrow.pass === 'hero' ? from?.builds?.[row]?.hero : from?.builds?.[row]);
    },
    // The kinds an arrow out of a group is passing to its card
    groupPasses(arrow) {
      const [group, card] = [this.cardByKey(arrow.source.key), this.cardByKey(arrow.target.key)];
      const takes = this.takesOf(card, arrow);
      return group?.card_type === 'group' || this.picksSeveral(group) ? this.groupValues(group).map(({ kind }) => kind).filter(kind => takes.includes(kind)) : [];
    },
    // The heroes a compare arrow out of a group adds as rows
    groupCompares(arrow) {
      const [group, card] = [this.cardByKey(arrow.source.key), this.cardByKey(arrow.target.key)];
      const kind = card && this.comparesKind(this.cardTypes.cards[card.card_type]);
      return kind && group?.card_type === 'group' ? this.groupValues(group).find(entry => entry.kind === kind)?.value || [] : [];
    },
    // A card's filters with what its groups and arrows pass into it in place of its own: from the biggest group to the
    // smallest, whose picks win, then its own arrows. In each, an arrow from one card comes last, so it wins over a group's
    flowFilters(card) {
      const type = this.cardTypes.cards[card.card_type];
      const filters = { ...card.filters };
      if (!type) {
        return filters;
      }
      const takes = this.takes(type);
      let compared = null;
      const pass = arrow => {
        // A group's arrow only gives a card what it takes
        if (arrow.target.key === card.key || takes.includes(everyKind(arrow.pass) || arrow.pass)) {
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
          if (arrow.pass === 'friend') {
            const [friend] = [this.outputs[arrow.source.key]?.player ?? []].flat();
            if (friend) {
              filters.friend = friend;
            }
            return;
          }
          const value = this.sentValue(arrow);
          const from = this.outputs[arrow.source.key];
          if (value != null && everyKind(arrow.pass)) {
            this.fillEvery(type, filters, everyKind(arrow.pass), value);
          } else if (value != null) {
            this.fill(type, filters, arrow.pass, value);
          } else if (buildRow(arrow.source.side) !== null && ['build', 'hero'].includes(arrow.pass) && from?.builds?.[0]?.hero) {
            // Fewer builds than that for this hero: the hero alone
            this.fill(type, filters, 'hero', from.builds[0].hero);
          }
        }
      };
      [...this.groupsOf(card)].reverse().concat(card).forEach(target => {
        const arrows = this.arrowsTo(target);
        const groups = arrows.filter(arrow => arrow.pass === 'group').map(arrow => this.cardByKey(arrow.source.key));
        [...(target === card ? [] : [target]), ...groups].forEach(group => {
          this.groupValues(group).filter(({ kind }) => takes.includes(kind)).forEach(({ kind, value }) => this.fillFromGroup(card, type, filters, kind, value));
        });
        arrows.forEach(pass);
      });
      delete filters.nth;
      if (compared) {
        this.filled(filters, this.comparesKind(type));
        filters[LISTS[this.comparesKind(type)]] = compared.slice(0, this.subjectLimit(type));
      }
      // Its player as a page's top has it, from the first pick in a bigger group: Single Match has no top of its own
      if (type.latest_match && !filters.players?.length) {
        const player = this.playerSource(card)?.content.player;
        if (player) {
          filters.players = [player];
        }
      }
      return filters;
    },
    // The filters its arrows and groups are setting now, whatever its own are: what they make of a card with none
    linkedKeys(card) {
      const type = this.cardTypes.cards[card.card_type];
      const { nth, arrow } = card.filters;
      const filters = this.flowFilters({ ...card, filters: { ...(nth && { nth }), ...(arrow && { arrow }) } });
      const nothing = (filters.nothing || []).map(kind => (type.subject === kind || type.group === kind ? LISTS[kind] : FIXED[kind]));
      const set = value => value != null && value !== '' && !(Array.isArray(value) && !value.length);
      // No timeframe passed is the latest one, in place of the card's
      const latest = set(card.filters.timeframe) && !set(this.flowFilters(card).timeframe) ? ['timeframe'] : [];
      return [...Object.keys(filters).filter(key => !['nth', 'arrow', 'nothing'].includes(key) && set(filters[key])), ...nothing, ...latest];
    },
    // A group's picks: as from one card, but several of a kind can each have a place
    fillFromGroup(card, type, filters, kind, value) {
      if (kind === 'player' && type.subject !== 'player') {
        // One player: the first picked, or the second for a card about them ('nth'). A card waiting for a friend has the other
        const { nth = 1, arrow = [] } = card.filters || {};
        const player = value[nth - 1];
        const friend = arrow.includes('friend') && value.find(other => other !== player);
        if (friend) {
          filters.friend = friend;
        }
        if (player) {
          this.fill(type, filters, kind, player);
        }
        return;
      }
      this.fill(type, filters, kind, value);
      // Matchups: the first hero is the one it's about, the others its rows
      if (kind === this.comparesKind(type) && value.length > 1) {
        filters[LISTS[kind]] = value.slice(1, this.subjectLimit(type) + 1);
      }
    },
    // Every row of a linked card: a row each, as many as it takes, or all of a recipe's games
    fillEvery(type, filters, kind, value) {
      if (!this.takesEvery(type).includes(kind)) {
        return;
      }
      this.filled(filters, kind);
      if (!value.length) {
        // Not left to pass for all of them: the card says so instead (DashboardCardNode)
        filters.nothing = [...(filters.nothing || []), kind];
      } else if (type.subject === kind || type.group === kind) {
        filters[LISTS[kind]] = value.slice(0, this.subjectLimit(type));
      } else {
        filters[FIXED[kind]] = value.length === 1 ? value[0] : [...value];
      }
    },
    // It has one of these now, whatever an arrow before had none of
    filled(filters, kind) {
      const nothing = (filters.nothing || []).filter(other => other !== kind);
      delete filters.nothing;
      if (nothing.length) {
        filters.nothing = nothing;
      }
    },
    // A hero, map, role, player or build into a card's filters, where that card type takes it
    fill(type, filters, kind, value) {
      if (LISTS[kind]) {
        this.filled(filters, kind);
      }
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
      } else if (kind === 'season') {
        const one = (type.selects || []).some(select => select.key === 'season' && !select.multi);
        filters.season = one ? value[0] : [...value];
      } else if (kind === 'dates') {
        Object.assign(filters, value);
      } else if (kind === 'page_filters') {
        Object.assign(filters, Object.fromEntries(Object.entries(value).filter(([key]) => type.filters.includes(key))));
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
      } else if ((type.filters || []).includes(FIXED[kind])) {
        // Before the rows: a Matchups card's hero is the one its rows are matched with
        filters[FIXED[kind]] = Array.isArray(value) ? value[0] : value;
      } else if (type.subject === kind || type.group === kind) {
        // The Map and Role Pickers send several: a row each, or the first for a card about one
        filters[LISTS[kind]] = (Array.isArray(value) ? value : [value]).slice(0, this.subjectLimit(type));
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
        return { left: entry.x, top: entry.y, right: entry.x + (entry.width || type.width || type.default_width || 400), bottom: entry.y + (entry.height || type.height || NEW_HEIGHT) };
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
          if (['block_player', 'block_player_top'].includes(entry.type) && answers.player && entry.fill !== false) {
            content.player = answers.player;
          }
          return this.create({ card_type: entry.type, width: entry.width || item.width, height: entry.height || item.height, filters: null, content }, at);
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
        return this.create({ card_type: entry.type, width: entry.width || type.default_width || 400, height: entry.height || null, filters, content: null }, at);
      });
      (blueprint.arrows || []).forEach(([from, to, pass, sides, style]) => {
        // The sides it names; or left to right, or into the right side from a card beyond it
        const back = blueprint.cards[from].x > blueprint.cards[to].x;
        const arrow = this.createArrow({ key: placed[from].key, side: sides?.[0] || (back ? 'left' : 'right') }, { key: placed[to].key, side: sides?.[1] || (back ? 'right' : 'left') }, style);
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
      const marker = { type: 'arrowclosed', color: this.arrowProblems[arrow.key] ? this.cardTypes.colors.lred : (this.cardTypes.colors[style.color] || '#ffffff'), width: 16, height: 16 };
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
      if (this.cardByKey(target.key)?.card_type === 'spacer') {
        target = { ...target, side: this.spacerSide(target.key, source) };
      }
      if (this.isSpacer(source) || this.isSpacer(target)) {
        style = { ...style, dashed: true, heads: 'none', color: 'soft' };
      }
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
    isSpacer(end) {
      return this.cardByKey(end.key)?.card_type === 'spacer';
    },
    // Which side of a spacer an arrow drawn to it goes on: from a card's bottom it's above it, from its top below
    spacerSide(key, from) {
      if (['top', 'bottom'].includes(from.side)) {
        return from.side === 'bottom' ? 'top' : 'bottom';
      }
      const [spacer, card] = [key, from.key].map(end => this.rect(this.cardByKey(end)));
      return spacer && card && card.centreY > spacer.centreY ? 'bottom' : 'top';
    },
    // Another arrow from the same card, drawn from a point on this one to the side of a card nearest the pointer
    branchArrow(arrow, at, key, pointer) {
      const side = this.sideNear(key, pointer);
      if (side && key !== arrow.source.key) {
        this.joinCards({ ...arrow.source }, { key, side }, { branch: { key: arrow.key, at } });
      }
    },
    sideNear(key, pointer) {
      const card = this.cardByKey(key);
      const rect = card && this.rect(card);
      if (!rect) {
        return null;
      }
      const point = this.flow.screenToFlowCoordinate({ x: pointer.clientX, y: pointer.clientY });
      const gaps = { left: point.x - rect.left, right: rect.right - point.x, top: point.y - rect.top, bottom: rect.bottom - point.y };
      return Object.keys(gaps).sort((a, b) => gaps[a] - gaps[b])[0];
    },
    // The card let go on and its nearest side. Not the inside of a group or background: an arrow can end there
    cardUnder(pointer) {
      const key = document.elementsFromPoint(pointer.clientX, pointer.clientY).map(element => element.closest('.vue-flow__node')?.dataset.id).find(id => this.cardByKey(id));
      return key && !this.isArea(this.cardByKey(key)) ? { key, side: this.sideNear(key, pointer) } : null;
    },
    // Let go off a dot: joined to the card there, or on empty canvas a free end, a new arrow's or the one being moved. A click isn't a drag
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
      const card = this.cardUnder(pointer);
      if (start.arrow) {
        // Vue Flow is holding on to the end that stays
        const stays = start.arrow.source.key === start.key || this.pointKey(start.arrow, 'source') === start.key ? 'source' : 'target';
        const moved = stays === 'source' ? 'target' : 'source';
        // Both ends can't be on one card
        const joins = card && card.key !== start.arrow[stays].key;
        this.record();
        this.setArrow(start.arrow, { [moved]: joins ? (moved === 'target' ? cardEnd(card) : card) : point });
        this.redrawArrow(start.arrow);
        return;
      }
      if (!this.cardByKey(start.key)) {
        return;
      }
      if (card && card.key !== start.key) {
        this.joinCards({ key: start.key, side: start.side }, card);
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
      const open = this.passOptions(arrow).filter(kind => !this.arrowList.some(other => other.source.key === source.key && other.target.key === target.key && other.pass === kind));
      // Every row to or from a Combine, or from a Mix; between two cards that's picked on the arrow
      const every = [source, target].some(end => ['block_combine', 'block_mix'].includes(this.cardByKey(end.key)?.card_type)) ? open.filter(everyKind) : [];
      const options = open.filter(kind => !everyKind(kind))
        // A friend is picked on the arrow, or by a second one between the two
        .filter((kind, index, all) => kind !== 'friend' || all.length === 1);
      const compares = options.includes('compare') && this.comparesKind(this.cardTypes.cards[this.cardByKey(target.key)?.card_type]);
      if (every.length === 1) {
        [arrow.pass] = every;
      } else if (compares) {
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
      this.settle();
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
        payload.content = this.contentToServer(card.content);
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
/* A card drawing a table grows to cover it when it's wider than the card */
.dashboard-canvas .vue-flow__node:has(.dashboard-grows) > div {
  min-width: min-content;
}
/* The window's height, so a long card list scrolls by itself instead of the page getting taller */
#app:has(.dashboard-canvas) {
  height: 100vh;
}
/* Picked or not, a group stays behind its cards */
.dashboard-canvas .vue-flow__node.dashboard-group,
.dashboard-canvas .vue-flow__node.dashboard-group:focus-within {
  z-index: -2 !important;
}
/* A background is behind the groups too, and a whole page's behind the panels and strips on it */
.dashboard-canvas .vue-flow__node.dashboard-background,
.dashboard-canvas .vue-flow__node.dashboard-background:focus-within {
  z-index: -3 !important;
}
.dashboard-canvas .vue-flow__node.dashboard-background:has(> div > .page-background) {
  z-index: -4 !important;
}
/* One inside a bigger group is in front of it, or a click would pick the group */
.dashboard-canvas .vue-flow__node.dashboard-background:has(> div > .over-group),
.dashboard-canvas .vue-flow__node.dashboard-background:has(> div > .over-group):focus-within {
  z-index: -1 !important;
}
/* Moved down by a page's top: the room above it is the top's, to click */
.dashboard-canvas .vue-flow__node:has(> .dashboard-spacer-off),
.dashboard-canvas .vue-flow__node:has(> .dashboard-pushed) {
  pointer-events: none !important;
}
.dashboard-canvas .vue-flow__node > .dashboard-pushed {
  pointer-events: auto;
}
/* The nav's open menu is drawn over the cards under it, the one last clicked included. It stays open for a moment with
   the pointer gone (utils/navMenuAim.js) */
.dashboard-canvas .vue-flow__node:has(.site-nav):hover,
.dashboard-canvas .vue-flow__node:has(.site-nav .nav-open) {
  z-index: 2600 !important;
}
.dashboard-canvas .vue-flow__node:has(.dashboard-page-top):hover {
  z-index: 2400 !important;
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
  border-radius: 0.75rem;
}
/* Cards, groups and backgrounds have a panel's corners */
.dashboard-canvas .vue-flow__node-dashboard.selected > div,
.dashboard-canvas .vue-flow__node.dashboard-group.selected > div,
.dashboard-canvas .vue-flow__node.dashboard-background.selected > div {
  border-radius: 1.75rem;
}
</style>
