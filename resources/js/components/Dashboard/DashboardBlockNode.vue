<template>
  <!-- A site block: a table, panel, tabs, stat box or button drawn as the site draws them. In Customize a picked block has
       a toolbar above it (and a form for its text), its right edge sets the width, and a table's cells edit on double-click -->
  <div class="relative" :style="{ width: card.width + 'px' }">
    <Handle v-for="side in sides" :id="side" :key="side" type="source" :position="side" class="dashboard-handle"></Handle>

    <!-- Screen-sized whatever the zoom, as on cards -->
    <div
      v-if="toolbarShown"
      class="nodrag nopan nowheel cursor-default absolute bottom-full left-0 pb-3 origin-bottom-left w-max"
      :style="{ transform: `scale(${1 / canvas.zoom})` }"
    >
      <div class="flex flex-col gap-2 items-start">
        <form v-if="formOpen" class="w-96 flex flex-col gap-3 dashboard-settings p-3" @submit.prevent>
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
          <button v-if="['block_panel', 'block_stat', 'block_button', 'block_tabs'].includes(kind)" type="button" :class="[tool, formOpen ? 'text-white' : '']" :title="$t('Edit')" @click="formOpen = !formOpen">{{ $t('Edit') }}</button>
          <button type="button" class="text-subtext hover:text-white p-2" :title="$t('Remove')" :aria-label="$t('Remove')" :disabled="canvas.saving" @click="canvas.removeCard(card)">
            <basil-icon name="cross"></basil-icon>
          </button>
        </div>
      </div>
    </div>

    <!-- Pickers: a hero, player, timeframes, game types, maps or roles that every arrow out of this block passes on; picked any time, not only in Customize -->
    <panel-box v-if="kind === 'block_hero'" :title="$t('Hero')">
      <!-- The portrait is as tall as the dropdown, so this picker is as tall as the others -->
      <div class="nodrag nopan nowheel flex items-center gap-3">
        <hero-image-wrapper v-if="heroRow" class="shrink-0" :hero="heroRow"></hero-image-wrapper>
        <single-select-filter text="Hero" :compact="true" :hidelabel="true" :values="heroOptions" :default-value="content.hero || ''" @input-changed="pickHero($event.value)"></single-select-filter>
      </div>
    </panel-box>
    <panel-box v-else-if="kind === 'block_player'" :title="$t('Player')">
      <div class="nodrag nopan flex flex-col gap-3">
        <span v-if="content.player" class="font-semibold text-white">{{ content.player.battletag }} <span class="text-subtext">({{ regionsmap[content.player.region] }})</span></span>
        <div class="flex">
          <input v-model="search" type="text" :placeholder="$t('Enter BattleTag')" class="flex-1 min-w-0 h-[2.5rem] rounded-l !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none" @keydown.enter.prevent="lookup">
          <button type="button" class="no-press-scale h-[2.5rem] shrink-0 rounded-r bg-blue hover:bg-lblue text-white font-semibold px-3" @click="lookup">{{ $t('Find Player') }}</button>
        </div>
      </div>
      <modal-box v-if="pickerOpen" :title="$t('Find a player')" width="max-w-[56rem]" @close="pickerOpen = false">
        <table-search :key="query" :query="query" :results="results" :picker="true" @select="pickPlayer"></table-search>
      </modal-box>
    </panel-box>

    <panel-box v-else-if="kind === 'block_timeframe'" :title="$t('Timeframes')">
      <div class="nodrag nopan nowheel">
        <dashboard-timeframes :timeframe="content.timeframe" :type="content.timeframe_type" :hidelabel="true" :on-close="true" @change="set($event)"></dashboard-timeframes>
      </div>
    </panel-box>
    <panel-box v-else-if="listPicker" :title="$t(listPicker.text)">
      <div class="nodrag nopan nowheel">
        <!-- Kept once the list closes, not at every tick, as the Timeframe Picker -->
        <multi-select-filter
          :text="listPicker.text"
          :compact="true"
          :hidelabel="true"
          :nosearch="listPicker.values.length < 10"
          :values="listPicker.values"
          :default-value="content[listPicker.key]"
          :trackclosure="true"
          @input-changed="pickFromList($event.value)"
          @dropdown-opened="listOpen = true"
          @dropdown-closed="listOpen = false; saveList()"
        ></multi-select-filter>
      </div>
    </panel-box>

    <!-- Table: the site's table markup; Customize edits a cell on double-click -->
    <div v-else-if="kind === 'block_table'" class="bg-surface rounded-panel p-4">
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

    <panel-box v-else-if="kind === 'block_panel'" :title="content.title">
      <p class="whitespace-pre-wrap break-words">{{ content.body || (canvas.editing ? $t('Edit to add text') : '') }}</p>
    </panel-box>

    <div v-else-if="kind === 'block_tabs'" class="flex flex-col gap-3">
      <tab-button :tabs="tabButtons" :overridedefaultside="String(activeTab)" small @tab-click="activeTab = Number($event)"></tab-button>
      <panel-box>
        <p class="whitespace-pre-wrap break-words">{{ activeTabData?.body || (canvas.editing ? $t('Edit to add text') : '') }}</p>
      </panel-box>
    </div>

    <stat-box v-else-if="kind === 'block_stat'" class="!m-0 w-full" :title="content.title" :value="content.value" :caption="content.caption"></stat-box>

    <!-- In Customize a button is only something to move -->
    <div v-else-if="kind === 'block_button'" :class="canvas.editing ? 'pointer-events-none' : ''">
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

// A web address or a page of this site, nothing else (no javascript: links)
const SAFE_LINK = /^(https?:\/\/|\/)/i;

export default {
  name: 'DashboardBlockNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas', 'dashboardFilters', 'dashboardPageDefaults', 'regionsmap'],
  props: {
    // Vue Flow's node data: { card }
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
  },
  data() {
    return {
      sides: ['top', 'right', 'bottom', 'left'],
      formOpen: false,
      activeTab: 0,
      // [row, column] of the table cell being typed into
      editingCell: null,
      cellDraft: '',
      linkError: false,
      search: '',
      query: '',
      results: null,
      pickerOpen: false,
      // A list picker's ticks while its list is open
      listOpen: false,
      ticks: null,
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
    // The pickers that are one list to tick: their content's key, and what they pass on
    listPicker() {
      return {
        block_game_type: { key: 'game_type', pass: 'game_type', text: 'Game Type', values: this.dashboardFilters.game_types_full },
        block_map: { key: 'maps', pass: 'map', text: 'Maps', values: this.dashboardFilters.game_maps.map(map => ({ code: map.name, name: map.label || map.name })) },
        block_role: { key: 'roles', pass: 'role', text: 'Roles', values: this.dashboardFilters.role.map(role => ({ code: role.code, name: role.name })) },
      }[this.kind] || null;
    },
    heroOptions() {
      return this.dashboardFilters.heroes.map(hero => ({ code: hero.name, name: hero.label || hero.name }));
    },
    heroRow() {
      return this.content.hero ? (this.dashboardPageDefaults.heroes || []).find(hero => hero.name === this.content.hero) || null : null;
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
    'content.player': {
      handler(player) {
        if (this.kind === 'block_player' && player) {
          this.canvas.publish(this.card, 'player', player);
        }
      },
      immediate: true,
    },
    // Nothing picked is passed on too: the latest timeframe. No game type, map or role isn't: the cards wait, or use their own
    'card.content': {
      handler() {
        if (this.kind === 'block_timeframe') {
          this.canvas.publish(this.card, 'timeframe', { timeframe: this.content.timeframe || [], timeframe_type: this.content.timeframe_type || null });
        }
        if (this.listPicker) {
          const picked = this.content[this.listPicker.key];
          this.canvas.publish(this.card, this.listPicker.pass, picked?.length ? picked : null);
        }
      },
      immediate: true,
    },
    toolbarShown(shown) {
      if (!shown) {
        this.formOpen = false;
      }
    },
  },
  methods: {
    pickFromList(ticks) {
      this.ticks = [...ticks];
      if (!this.listOpen) {
        this.saveList();
      }
    },
    saveList() {
      const { key } = this.listPicker;
      if (this.ticks && JSON.stringify(this.ticks) !== JSON.stringify(this.content[key])) {
        this.set({ [key]: this.ticks });
      }
      this.ticks = null;
    },
    set(patch) {
      this.canvas.setContent(this.card, patch);
    },
    pickHero(hero) {
      this.set({ hero: hero || '' });
    },
    async lookup() {
      const query = this.search.trim();
      if (!query) {
        return;
      }
      this.query = query;
      this.results = null;
      this.pickerOpen = true;
      try {
        const response = await this.$axios.post('/api/v1/battletag/search', { userinput: query });
        this.results = Array.isArray(response.data) ? response.data : Object.values(response.data || {}).filter(item => item && item.blizz_id);
      } catch {
        this.results = [];
      }
    },
    pickPlayer(result) {
      this.set({ player: { battletag: result.battletagShort, blizz_id: Number(result.blizz_id), region: Number(result.region) } });
      this.search = '';
      setTimeout(() => { this.pickerOpen = false; }, 400);
    },
    setLink(href) {
      this.linkError = href !== '' && !SAFE_LINK.test(href);
      if (!this.linkError) {
        this.set({ href });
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
