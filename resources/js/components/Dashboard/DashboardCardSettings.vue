<template>
  <!-- A card's players or heroes and its filters, when it's added and from Customize -->
  <!-- The card colour, not a popup's: that one is the filters' hover colour -->
  <modal-box :title="cardType.title" width="max-w-[40rem]" container-class="bg-surface rounded-2xl p-10 max-md:p-4" :scroll-page="true" @close="$emit('close')">
    <div class="flex flex-col gap-6">
      <!-- Players: searched like the Friend or Foe filter, each pick listed under the box. Also the one player a hero, map or role card is about -->
      <div v-if="(kind === 'player' && !noSubject) || fixedPlayer" class="flex flex-col gap-1.5">
        <div class="flex items-center justify-between gap-3">
          <span class="text-sm font-medium text-subtext">{{ playerLimit === 1 ? $t('Player') : $t('Players') }} <span v-if="!isLinked(playerKey)" class="font-normal">{{ players.length }} / {{ playerLimit }}</span></span>
          <toggle-chip text="Use linked card" v-bind="linkChip(playerKey)" @update:model-value="setFromArrow(playerKey, $event)"></toggle-chip>
        </div>
        <p v-if="isLinked(playerKey)" :class="arrowBox">{{ $t('Set by a linked card') }}</p>
        <template v-else>
          <div class="flex">
            <div class="relative flex-1 min-w-0">
              <basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-subtext pointer-events-none"></basil-icon>
              <input
                v-model="search"
                type="text"
                :placeholder="$t('Enter BattleTag')"
                class="w-full h-[2.5rem] rounded-l !bg-surface-3 pl-9 pr-2 text-white placeholder:text-subtext focus:outline-none"
                @input="error = null"
                @keydown.enter.prevent="lookup"
              />
            </div>
            <button type="button" class="no-press-scale h-[2.5rem] shrink-0 rounded-r bg-blue hover:bg-lblue text-white font-semibold px-3 whitespace-nowrap" @click="lookup">{{ $t('Find Player') }}</button>
          </div>
          <div v-if="players.length" class="flex flex-wrap gap-1">
            <span v-for="player in players" :key="player.blizz_id + '-' + player.region" class="font-semibold text-white bg-teal rounded-[0.25rem] px-1.5 py-0.5 flex items-center gap-1">
              {{ player.battletag }} ({{ regionsmap[player.region] }})
              <button type="button" class="leading-none" :aria-label="$t('Remove')" @click="removePlayer(player)">x</button>
            </span>
          </div>
        </template>
      </div>

      <!-- Only games on the same team as this player -->
      <div v-if="cardType.filters.includes('friend')" class="relative">
        <toggle-chip class="absolute right-0 -top-2 z-10" text="Use linked card" v-bind="linkChip('friend')" @update:model-value="setFromArrow('friend', $event)"></toggle-chip>
        <div v-if="isLinked('friend')" class="flex flex-col gap-1.5">
          <span class="text-sm font-medium text-subtext">{{ $t('Played With') }}</span>
          <p :class="arrowBox">{{ $t('Set by a linked card') }}</p>
        </div>
        <player-picker-filter v-else class="-m-2" text="Played With" :single="true" :initial="pickedFriend" @input-changed="pickFriend"></player-picker-filter>
      </div>

      <!-- Heroes, maps or roles: the filters' lists; also the ones a players card is about (the combined stats query) -->
      <div v-if="(kind !== 'player' && !noSubject) || groupKind" class="flex flex-col gap-1.5">
        <div class="flex items-center justify-between gap-3">
          <span class="text-sm font-medium text-subtext">{{ $t(subjectText) }} <span v-if="!isLinked(listKey)" class="font-normal">{{ groupKind ? groupList.length : subjectList.length }} / {{ maxSubjects }}</span></span>
          <toggle-chip text="Use linked card" v-bind="linkChip(listKey)" @update:model-value="setFromArrow(listKey, $event)"></toggle-chip>
        </div>
        <p v-if="isLinked(listKey)" :class="arrowBox">{{ $t('Set by a linked card') }}</p>
        <multi-select-filter
          v-else
          :text="subjectText"
          :hidelabel="true"
          :compact="true"
          :values="subjectOptions"
          :default-value="groupKind ? groupList : subjectList"
          @input-changed="groupKind ? (groupList = $event.value) : (subjectList = $event.value)"
        ></multi-select-filter>
      </div>

      <!-- The one hero, map or role a player card is about -->
      <div v-for="fixed in fixedFilters" :key="fixed.key" class="flex flex-col gap-1.5">
        <div class="flex items-center justify-between gap-3">
          <span class="text-sm font-medium text-subtext">{{ $t(fixed.text) }}</span>
          <toggle-chip text="Use linked card" v-bind="linkChip(fixed.key)" @update:model-value="setFromArrow(fixed.key, $event)"></toggle-chip>
        </div>
        <p v-if="isLinked(fixed.key)" :class="arrowBox">{{ $t('Set by a linked card') }}</p>
        <single-select-filter
          v-else
          :text="fixed.text"
          :hidelabel="true"
          :compact="true"
          :values="fixed.options"
          :default-value="values[fixed.key] || ''"
          @input-changed="values[fixed.key] = $event.value"
        ></single-select-filter>
      </div>

      <!-- Its label comes with the filter, for the info icon beside it -->
      <div v-if="timeframes" class="relative">
        <toggle-chip class="absolute right-0 -top-2 z-10" text="Use linked card" v-bind="linkChip('timeframe')" @update:model-value="setFromArrow('timeframe', $event)"></toggle-chip>
        <div v-if="isLinked('timeframe')" class="flex flex-col gap-1.5">
          <span class="text-sm font-medium text-subtext">{{ $t('Timeframes') }}</span>
          <p :class="arrowBox">{{ $t('Set by a linked card') }}</p>
        </div>
        <dashboard-timeframes v-else :timeframe="values.timeframe" :type="values.timeframe_type" @change="Object.assign(values, $event)"></dashboard-timeframes>
      </div>

      <!-- The card's own filters, full width like the picks above; only From and To share a row. The dates' own padding off,
           to line up with the rest -->
      <div v-if="hasFilters" class="grid sm:grid-cols-2 gap-4 [&_#filter-label]:!p-0">
        <!-- One of its own (Current MMR takes a single one) or the usual list -->
        <div v-if="cardType.filters.includes('game_type')" class="relative sm:col-span-2">
          <toggle-chip class="absolute right-0 -top-2 z-10" text="Use linked card" v-bind="linkChip('game_type')" @update:model-value="setFromArrow('game_type', $event)"></toggle-chip>
          <div v-if="isLinked('game_type')" class="flex flex-col gap-1.5">
            <span class="text-sm font-medium text-subtext">{{ $t('Game Type') }}</span>
            <p :class="arrowBox">{{ $t('Set by a linked card') }}</p>
          </div>
          <single-select-filter
            v-else-if="gameTypeSelect"
            :text="'Game Type'"
            :compact="true"
            :values="gameTypeSelect.options"
            :default-value="values.game_type ?? ''"
            @input-changed="values.game_type = $event.value"
          ></single-select-filter>
          <multi-select-filter
            v-else
            :text="'Game Type'"
            :compact="true"
            :values="filters.game_types_full"
            :default-value="values.game_type || []"
            :optional="true"
            @input-changed="values.game_type = $event.value"
          ></multi-select-filter>
        </div>
        <multi-select-filter
          v-if="builtin('season')"
          class="sm:col-span-2"
          :text="'Season'"
          :compact="true"
          :values="filters.seasons"
          :default-value="values.season || []"
          :groupbyyear="true"
          :optional="true"
          @input-changed="values.season = $event.value"
        ></multi-select-filter>
        <!-- A type's own dropdowns (config selects): a league's season, NGS division, timeframe... -->
        <template v-for="select in selects.filter(item => item !== gameTypeSelect)" :key="select.key">
          <multi-select-filter
            v-if="select.multi"
            class="sm:col-span-2"
            :text="select.text"
            :compact="true"
            :placeholder="select.placeholder"
            :values="select.options"
            :default-value="values[select.key] || []"
            :optional="!select.required"
            @input-changed="values[select.key] = $event.value"
          ></multi-select-filter>
          <single-select-filter
            v-else
            class="sm:col-span-2"
            :text="select.text"
            :compact="true"
            :placeholder="select.placeholder"
            :values="select.options"
            :default-value="values[select.key] ?? ''"
            @input-changed="values[select.key] = $event.value"
          ></single-select-filter>
        </template>
        <date-range-filter
          v-if="builtin('start_date')"
          :start-date="values.start_date"
          :end-date="values.end_date"
          @input-changed="setDate"
        ></date-range-filter>
      </div>

      <p v-if="error" class="text-red">{{ $t(error) }}</p>
      <p v-else-if="saveError" class="text-red">{{ saveError }}</p>
    </div>

    <template #footer>
      <div class="flex justify-center gap-4">
        <custom-button color="teal" :text="saveText" :ignoreclick="true" :loading="saving" loading-label="Saving" @click="save"></custom-button>
        <custom-button text="Cancel" :ignoreclick="true" @click="$emit('close')"></custom-button>
      </div>
    </template>

    <!-- The search's matches: one is picked for you, several to choose from -->
    <modal-box v-if="pickerOpen" :title="$t('Find a player')" width="max-w-[56rem]" @close="pickerOpen = false">
      <p v-if="noMatch" class="text-center text-subtext">{{ $t('No player found for :searchedfor.', { searchedfor: query }) }}</p>
      <table-search v-else :key="query + run" :query="query" :results="results" :picker="true" @select="addPlayer" @none="noMatch = true"></table-search>
    </modal-box>
  </modal-box>
</template>

<script>
export default {
  name: 'DashboardCardSettings',
  inject: ['regionsmap'],
  props: {
    cardType: { type: Object, required: true },
    // The card's saved filters, or the type's defaults for a new card
    initial: { type: Object, default: () => ({}) },
    filters: { type: Object, required: true },
    maxSubjects: { type: Number, required: true },
    // Where a new player card starts
    ownPlayer: Object,
    // The filter keys an arrow or group is setting now
    linked: { type: Array, default: () => [] },
    saveText: { type: String, default: 'Save' },
    saving: Boolean,
    // The server's reply when saving failed
    saveError: String,
  },
  emits: ['save', 'close'],
  data() {
    const { players, heroes, maps, roles, player, arrow, ...values } = this.initial;
    const kind = ['hero', 'map', 'role'].includes(this.cardType.subject) ? this.cardType.subject : 'player';
    const startPlayers = this.ownPlayer ? [{ ...this.ownPlayer }] : [];
    return {
      // A player card's players, or a hero/map/role card's one player
      players: players ? [...players] : (player ? [{ ...player }] : startPlayers),
      subjectList: [...({ hero: heroes, map: maps, role: roles }[kind] || [])],
      // A players card's picked heroes, maps or roles
      groupList: [...({ hero: heroes, map: maps, role: roles }[this.cardType.group] || [])],
      // A new card's selects start on their defaults (a league's latest season)
      values: {
        ...Object.fromEntries((this.cardType.selects || []).filter(select => select.default !== undefined).map(select => [
          select.key,
          // @first: the list's first option, e.g. a league's newest season
          select.default === '@first' ? (select.options || this.filters[select.list] || [])[0]?.code : select.default,
        ])),
        ...values,
      },
      // Picks left for an arrow to fill (a workflow): their filter keys
      arrowKeys: [...(arrow || [])],
      // In a picker's place while it's left for an arrow: a filter's box with nothing picked
      arrowBox: 'h-[2.5rem] rounded bg-surface-3 px-3 flex items-center text-sm font-medium text-subtext',
      search: '',
      query: '',
      run: 0,
      pickerOpen: false,
      noMatch: false,
      results: null,
      error: null,
    };
  },
  computed: {
    kind() {
      return ['hero', 'map', 'role'].includes(this.cardType.subject) ? this.cardType.subject : 'player';
    },
    // Not about any player, hero, map or role: a league's panel, your own Analytics
    noSubject() {
      return this.cardType.subject === 'none';
    },
    // A hero, map or role card about one player
    fixedPlayer() {
      return (this.kind !== 'player' || this.noSubject) && this.cardType.filters.includes('player');
    },
    playerLimit() {
      return this.kind === 'player' && !this.noSubject ? this.maxSubjects : 1;
    },
    hasFilters() {
      return this.selects.length || ['game_type', 'season', 'start_date'].some(key => this.builtin(key));
    },
    gameTypeSelect() {
      return this.selects.find(select => select.key === 'game_type') || null;
    },
    timeframes() {
      return (this.cardType.selects || []).some(select => select.list === 'timeframes');
    },
    // config selects: { key, text, list (a filter list's name) or options, multi, required, default }
    selects() {
      return (this.cardType.selects || []).filter(select => select.list !== 'timeframes').map(select => ({
        ...select,
        options: (select.options || this.filters[select.list] || []).map(option => ({ code: option.code, name: option.label || option.name })),
      }));
    },
    heroOptions() {
      return this.filters.heroes.map(hero => ({ code: hero.name, name: hero.label || hero.name }));
    },
    mapOptions() {
      return this.filters.game_maps.map(map => ({ code: map.name, name: map.label || map.name }));
    },
    roleOptions() {
      return this.filters.role.map(role => ({ code: role.code, name: this.$t(role.name) }));
    },
    groupKind() {
      return ['hero', 'map', 'role'].includes(this.cardType.group) ? this.cardType.group : null;
    },
    subjectText() {
      return { hero: 'Heroes', map: 'Maps', role: 'Roles' }[this.groupKind || this.kind];
    },
    subjectOptions() {
      return { hero: this.heroOptions, map: this.mapOptions, role: this.roleOptions }[this.groupKind || this.kind];
    },
    // The player pick's key: a players card's list, or the one player
    playerKey() {
      return this.kind === 'player' && !this.noSubject ? 'players' : 'player';
    },
    pickedFriend() {
      const { friend } = this.values;
      return friend ? [{ ...friend, battletagShort: friend.battletag, regionName: this.regionsmap[friend.region] }] : [];
    },
    // The heroes, maps or roles list's key: the card's rows, or a players card's picked ones
    listKey() {
      return { hero: 'heroes', map: 'maps', role: 'roles' }[this.groupKind || this.kind];
    },
    subjectKey() {
      return { player: 'players', hero: 'heroes', map: 'maps', role: 'roles' }[this.kind];
    },
    // A player card's one hero, map or role
    fixedFilters() {
      return [
        { key: 'hero', text: 'Hero', options: this.heroOptions },
        { key: 'game_map', text: 'Map', options: this.mapOptions },
        { key: 'role', text: 'Role', options: this.roleOptions },
      ].filter(fixed => this.cardType.filters.includes(fixed.key))
        // Required unless the type lists it as optional (Analytics: all heroes and maps by default)
        .map(fixed => ({ ...fixed, required: !(this.cardType.optional || []).includes(fixed.key) }));
    },
  },
  methods: {
    fromArrow(key) {
      return this.arrowKeys.includes(key);
    },
    isLinked(key) {
      return this.fromArrow(key) || this.linked.includes(key);
    },
    // On, and not to be turned off, while a link sets it; the card's own pick is kept for when the link is gone
    linkChip(key) {
      const linked = this.linked.includes(key);
      return { modelValue: this.isLinked(key), disabled: linked, title: linked ? this.$t('A linked card is setting this. Remove the arrow, or move the card out of its group, to pick it here.') : null };
    },
    setFromArrow(key, on) {
      this.arrowKeys = on ? [...new Set([...this.arrowKeys, key])] : this.arrowKeys.filter(other => other !== key);
      this.error = null;
    },
    // The usual player filter for this key, unless the type has its own dropdown for it (an esports season)
    builtin(key) {
      return this.cardType.filters.includes(key) && !(this.cardType.selects || []).some(select => select.key === key);
    },
    // Looks the typed name up in every region, like PlayerPickerFilter
    async lookup() {
      const query = this.search.trim();
      if (!query) {
        this.error = 'Enter a BattleTag first.';
        return;
      }
      this.error = null;
      this.query = query;
      this.run += 1;
      this.noMatch = false;
      this.results = null;
      this.pickerOpen = true;
      try {
        // Private and banned accounts are already left out of this search
        const response = await this.$axios.post('/api/v1/battletag/search', { userinput: query });
        this.results = Array.isArray(response.data) ? response.data : Object.values(response.data || {}).filter(item => item && item.blizz_id);
      } catch {
        this.results = [];
      }
    },
    addPlayer(result) {
      const player = { battletag: result.battletagShort, blizz_id: Number(result.blizz_id), region: Number(result.region) };
      const known = this.players.some(other => other.blizz_id === player.blizz_id && other.region === player.region);
      if (!known) {
        // A one-player card swaps its player
        this.players = this.playerLimit === 1 ? [player] : [...this.players, player];
      }
      this.search = '';
      setTimeout(() => { this.pickerOpen = false; }, 400);
    },
    pickFriend({ value }) {
      const [player] = value;
      this.values.friend = player ? { battletag: player.battletagShort, blizz_id: Number(player.blizz_id), region: Number(player.region) } : null;
    },
    removePlayer(player) {
      this.players = this.players.filter(other => !(other.blizz_id === player.blizz_id && other.region === player.region));
    },
    setDate(event) {
      this.values[event.field === 'From Date' ? 'start_date' : 'end_date'] = event.value;
    },
    save() {
      const subjects = this.kind === 'player' ? this.players : this.subjectList;
      const names = { player: 'player', hero: 'hero', map: 'map', role: 'role' };
      // Left for an arrow: nothing to check, nothing saved but that
      const subjectArrow = this.fromArrow(this.kind === 'player' ? 'players' : this.subjectKey);
      const groupArrow = this.groupKind && this.fromArrow(this.listKey);
      if (this.noSubject || subjectArrow) {
        // nothing to pick
      } else if (!subjects.length) {
        this.error = `Pick at least one ${names[this.kind]}, or choose Use linked card.`;
        return;
      }
      if (!this.noSubject && !subjectArrow && subjects.length > this.maxSubjects) {
        this.error = `Too many ${names[this.kind]}s picked for this card.`;
        return;
      }
      if (this.groupKind && !groupArrow && !this.groupList.length) {
        this.error = `Pick at least one ${this.groupKind}, or choose Use linked card.`;
        return;
      }
      if (this.groupKind && this.groupList.length > this.maxSubjects) {
        this.error = `Too many ${this.groupKind}s picked for this card.`;
        return;
      }
      if (this.fixedPlayer && !this.fromArrow('player') && !this.players.length) {
        this.error = 'Pick the player, or choose Use linked card.';
        return;
      }
      const missing = [...this.fixedFilters, ...this.selects].filter(fixed => fixed.required && !this.fromArrow(fixed.key)).find(fixed => this.values[fixed.key] === undefined || this.values[fixed.key] === null || this.values[fixed.key] === '' || (Array.isArray(this.values[fixed.key]) && !this.values[fixed.key].length));
      if (missing) {
        this.error = `Pick the ${missing.text.toLowerCase()}${this.fixedFilters.some(fixed => fixed.key === missing.key) ? ', or choose Use linked card' : ''}.`;
        return;
      }
      // Empty picks aren't saved, so the endpoint uses its own default (all)
      const values = Object.fromEntries(Object.entries(this.values).filter(([key, value]) => !this.fromArrow(key.replace(/_type$/, '') === 'timeframe' ? 'timeframe' : key) && value !== null && value !== '' && !(Array.isArray(value) && !value.length)));
      if (this.fixedPlayer && !this.fromArrow('player')) {
        values.player = this.players[0];
      }
      if (this.groupKind && !groupArrow) {
        values[this.listKey] = this.groupList;
      }
      if (this.arrowKeys.length) {
        values.arrow = [...this.arrowKeys];
      }
      this.$emit('save', this.noSubject || subjectArrow ? values : { ...values, [this.subjectKey]: subjects });
    },
  },
};
</script>
