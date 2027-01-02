<template>
  <!-- A card to add, drawn as a small sample of itself: made-up numbers, nothing loaded -->
  <button
    type="button"
    :title="hint"
    :class="['text-left min-w-0 rounded-control text-sm', bare ? 'group flex items-center justify-center min-h-[6rem]' : 'bg-surface-1 hover:bg-surface-2 p-3 flex flex-col gap-2']"
    :style="{ gridColumn: `span ${span}` }"
  >
    <span v-if="!bare" class="font-semibold text-base leading-tight">{{ $t(type.title) }}</span>
    <!-- inert: its buttons and tabs are only pictures -->
    <span class="block w-full min-w-0" inert>
      <!-- What goes on the board as it is here -->
      <span v-if="look === 'note'" class="flex items-center justify-center h-24 rounded-control text-page font-semibold group-hover:brightness-110" :style="{ background: colors.lyellow }">{{ $t(type.title) }}</span>
      <span v-else-if="look === 'text'" class="block text-center text-2xl font-bold group-hover:text-teal">{{ $t(type.title) }}</span>
      <span v-else-if="look === 'shape'" class="flex items-center justify-center w-24 h-24 mx-auto rounded-full bg-teal font-semibold group-hover:brightness-110">{{ $t(type.title) }}</span>
      <span v-else-if="look === 'pin'" class="flex items-center justify-center gap-2 group-hover:brightness-110"><i class="fa-solid fa-location-dot text-4xl" :style="{ color: colors.lred }"></i><span class="bg-surface-1 rounded-control px-3 py-1">{{ $t(type.title) }}</span></span>
      <span v-else-if="look === 'group'" class="flex items-center justify-center h-24 rounded-control border-2 border-dashed border-teal bg-teal/20 font-semibold group-hover:bg-teal/30">{{ $t(type.title) }}</span>
      <span v-else-if="look === 'spacer'" class="flex items-center justify-center h-10 rounded-control border-2 border-dashed border-white/40 bg-white/10 text-subtext">{{ $t(type.title) }}</span>
      <span v-else-if="look === 'button'" class="flex justify-center"><custom-button color="teal" text="Button" :ignoreclick="true"></custom-button></span>
      <span v-else-if="look === 'background'" class="block h-16 rounded-control bg-page outline outline-2 outline-teal"></span>

      <span v-else-if="look === 'number'" class="block text-2xl font-bold text-header tabular-nums">{{ number }}</span>
      <stat-bar v-else-if="look === 'percent'" :value="percent.toFixed(2)" suffix="%" :color="$winRateColor(percent, type.split)"></stat-bar>
      <span v-else-if="look === 'versus'" class="flex gap-6">
        <span v-for="(value, index) in versus" :key="index" class="flex flex-col"><span class="text-xs text-subtext">{{ $t(index ? 'Everyone' : 'You') }}</span><span class="text-xl font-bold tabular-nums">{{ value }}</span></span>
      </span>
      <span v-else-if="look === 'tiles'" class="grid grid-cols-4 gap-2">
        <span v-for="[name, value] in tiles" :key="name" class="bg-surface-3 rounded-lg px-2.5 py-2 flex flex-col min-w-0"><span class="text-xs text-subtext truncate">{{ $t(name) }}</span><span class="font-semibold tabular-nums">{{ value }}</span></span>
      </span>
      <span v-else-if="look === 'rows'" class="flex flex-col gap-2">
        <span v-for="[name, value] in rows" :key="name" class="flex items-center gap-3"><span class="w-20 shrink-0 truncate">{{ $t(name) }}</span><stat-bar class="flex-1" :value="value.toFixed(2)" suffix="%" :color="$winRateColor(value)"></stat-bar></span>
      </span>

      <table v-else-if="look === 'table'" class="w-full text-left">
        <tbody>
          <tr class="text-xs text-subtext"><td v-for="name in table.columns" :key="name" class="px-1.5 py-1">{{ $t(name) }}</td></tr>
          <tr v-for="(row, index) in table.rows" :key="index" class="odd:bg-surface-3">
            <td v-for="(cell, at) in row" :key="at" class="px-1.5 py-1 whitespace-nowrap">
              <span v-if="cell.hero" class="flex items-center gap-1.5"><img :src="portrait(cell.hero)" alt="" loading="lazy" class="w-6 h-6 rounded-full">{{ $heroName(cell.hero) }}</span>
              <rank-tier-pill v-else-if="cell.tier" :tier="cell.tier" :small="true"></rank-tier-pill>
              <span v-else-if="cell.map">{{ $mapName(cell.map) }}</span>
              <span v-else-if="cell.result !== undefined" :class="['px-1.5 py-0.5 rounded-[0.25rem] text-2xs font-bold uppercase tracking-wider', cell.result ? 'bg-teal/20 text-lteal' : 'bg-loss/20 text-loss']">{{ $t(cell.result ? 'Win' : 'Loss') }}</span>
              <template v-else>{{ cell.word ? $t(cell.word) : cell }}</template>
            </td>
          </tr>
        </tbody>
      </table>

      <svg v-else-if="look === 'line'" class="w-full h-20" viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
        <polygon points="0,40 0,34 12,32 25,28 38,29 50,20 62,22 75,12 88,14 100,5 100,40" class="fill-teal/30"></polygon>
        <polyline points="0,34 12,32 25,28 38,29 50,20 62,22 75,12 88,14 100,5" class="fill-none stroke-lteal" stroke-width="2" vector-effect="non-scaling-stroke"></polyline>
      </svg>
      <span v-else-if="look === 'bars'" class="flex items-end gap-1.5 h-20"><span v-for="(height, index) in [35, 50, 42, 70, 88, 100, 64]" :key="index" class="flex-1 rounded-t bg-teal" :style="{ height: height + '%' }"></span></span>
      <span v-else-if="look === 'builds'" class="flex flex-col gap-1.5">
        <span v-for="(share, row) in ['56.41%', '54.87%', '53.20%']" :key="row" class="flex items-center gap-1">
          <img v-for="index in 7" :key="index" :src="talent(index + row)" alt="" loading="lazy" class="w-6 h-6 rounded-md">
          <span v-if="span > 1" class="ml-auto font-semibold tabular-nums">{{ share }}</span>
        </span>
      </span>
      <span v-else-if="look === 'talents'" class="grid grid-cols-7 gap-1.5"><img v-for="index in 14" :key="index" :src="talent(index)" alt="" loading="lazy" :class="['w-full rounded-md', index % 5 === 1 ? 'outline outline-2 outline-teal' : 'opacity-50']"></span>
      <span v-else-if="look === 'heroes'" class="flex flex-wrap gap-1.5"><img v-for="hero in heroes" :key="hero" :src="portrait(hero)" alt="" loading="lazy" class="w-9 h-9 rounded-full"></span>
      <!-- Two teams of five: a match, or a draft -->
      <span v-else-if="look === 'teams5'" class="flex items-center justify-between gap-2">
        <template v-for="(team, side) in [heroes.slice(0, 5), heroes.slice(5, 10)]" :key="side">
          <span v-if="side" class="text-xs text-subtext">{{ $t('vs') }}</span>
          <span class="flex gap-1"><img v-for="hero in team" :key="hero" :src="portrait(hero)" alt="" loading="lazy" :class="['w-7 h-7 rounded-full outline outline-2', side ? 'outline-red' : 'outline-lblue']"></span>
        </template>
      </span>
      <span v-else-if="look === 'comps'" class="flex flex-col gap-1.5">
        <span v-for="(share, row) in ['52.18%', '50.94%']" :key="row" class="flex items-center gap-1.5"><img v-for="(role, index) in roles[row]" :key="index" :src="`/images/roles/${role}.PNG`" alt="" loading="lazy" class="w-6 h-6"><span class="ml-auto font-semibold tabular-nums">{{ share }}</span></span>
      </span>
      <span v-else-if="look === 'map'" class="relative block h-24 rounded-lg overflow-hidden">
        <img src="/images/maps/match/match-cursed_hollow.jpg" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover opacity-60">
        <span v-for="([x, y, size], index) in [[22, 58, 14], [30, 40, 22], [47, 62, 18], [55, 34, 26], [70, 55, 16], [80, 38, 12]]" :key="index" class="absolute rounded-full bg-loss/60" :style="{ left: x + '%', top: y + '%', width: size + 'px', height: size + 'px' }"></span>
      </span>
      <span v-else-if="look === 'awards'" class="flex gap-2"><img v-for="award in ['mvp_bulwark', 'mvp_avenger', 'mvp_clutchhealer', 'mvp_combatmedic', 'mvp_daredevil']" :key="award" :src="`/images/awards/storm_ui_${award}_gold.png`" alt="" loading="lazy" class="w-10 h-10"></span>
      <span v-else-if="look === 'teams'" class="grid grid-cols-4 gap-2"><span v-for="(tint, index) in ['bg-teal', 'bg-lblue', 'bg-purple', 'bg-yellow']" :key="tint" class="flex flex-col items-center gap-1.5 bg-surface-3 rounded-lg py-2 text-xs"><span :class="['w-8 h-8 rounded-lg', tint]"></span>{{ $t('Team') }} {{ 'ABCD'[index] }}</span></span>

      <span v-else-if="look === 'select'" class="flex items-center gap-2 bg-surface-3 rounded px-3 h-[2.5rem]"><img v-if="picked.hero" :src="portrait(picked.hero)" alt="" class="w-6 h-6 rounded-full"><span class="truncate">{{ picked.text }}</span><basil-icon name="arrow" class="ml-auto rotate-90 text-xs"></basil-icon></span>
      <span v-else-if="look === 'search'" class="flex items-center gap-2 bg-surface-3 rounded px-3 h-[2.5rem] text-subtext"><basil-icon name="search"></basil-icon>{{ $t('Search') }}</span>
      <span v-else-if="look === 'filters'" class="flex items-center gap-3"><span class="text-lg font-bold truncate">{{ type.key === 'block_player_top' ? 'Zemill#1940' : $t('Hero Stats') }}</span><span v-for="width in ['w-20', 'w-24', 'w-16']" :key="width" :class="['h-7 rounded bg-surface-3', width]"></span><span class="ml-auto h-7 w-14 rounded bg-blue"></span></span>
      <span v-else-if="look === 'nav'" class="flex items-center gap-4 bg-surface-3 rounded-lg px-3 h-10 font-semibold"><span>Heroes Profile</span><span v-for="name in ['Global', 'Players', 'Esports', 'Tools']" :key="name" class="text-subtext">{{ $t(name) }}</span></span>
      <span v-else-if="look === 'title'" class="block text-3xl font-bold text-center">Heroes Profile</span>
      <span v-else-if="look === 'ticker'" class="flex justify-center gap-1"><span v-for="(digit, index) in '67075613'" :key="index" class="bg-surface-3 rounded px-1.5 py-1 text-lg font-bold tabular-nums">{{ digit }}</span></span>
      <span v-else-if="look === 'feature'" class="flex flex-col items-center gap-2"><i class="fa-solid fa-globe text-2xl text-teal"></i><span class="h-2 w-3/4 rounded bg-surface-4"></span><span class="h-6 w-20 rounded-lg bg-blue"></span></span>
      <span v-else-if="look === 'tabs'" class="flex flex-col gap-2"><tab-button :tabs="tabs" overridedefaultside="a" small dark></tab-button><span class="h-8 rounded-lg bg-surface-3"></span></span>
      <span v-else-if="look === 'panel'" class="flex flex-col gap-2 bg-surface-3 rounded-lg p-3"><span v-for="width in ['w-1/2', 'w-full', 'w-3/4']" :key="width" :class="['h-2 rounded bg-surface-4', width]"></span></span>

      <!-- A workflow's own cards, where they go; its pickers in teal -->
      <template v-else-if="look === 'layout'">
        <svg class="w-full h-36" :viewBox="layout.view" aria-hidden="true">
          <rect v-for="(box, index) in layout.boxes" :key="index" :x="box.x" :y="box.y" :width="box.width" :height="box.height" :rx="layout.corner" :class="box.fill"></rect>
        </svg>
        <span class="block mt-2 text-xs text-subtext">{{ (layout.boxes.length === 1 ? $t('1 card') : $t(':count cards', { count: layout.boxes.length })) }}</span>
      </template>
    </span>
  </button>
</template>

<script>
// A look, and how many columns it takes
const wide = (look, more = {}) => ({ look, span: 2, ...more });
const full = (look, more = {}) => ({ look, span: 3, ...more });

const PROFILE = { overview: full('tiles'), roles: wide('rows', { rows: 'roles' }), party: wide('rows', { rows: 'party' }), mmr: wide('table', { table: 'mmr' }), sl_rank: wide('line'), weekday: wide('bars'), matches: full('table', { table: 'matches' }) };

const COMPONENTS = {
  'player-mmr-panel': wide('table', { table: 'mmr' }),
  'player-party-size-panel': wide('rows', { rows: 'party' }),
  'player-season-win-rate-panel': wide('line'),
  'global-talent-builds-section': wide('builds'),
  'party-stats-display': wide('rows', { rows: 'party' }),
  'player-awards-panel': wide('awards'),
  'player-heroes-all-stats': full('table', { table: 'heroes' }),
  'player-maps-all-stats': full('table', { table: 'maps' }),
  'player-roles-all-stats': full('rows', { rows: 'roles' }),
  'player-party': full('rows', { rows: 'party' }),
  'friend-foe': full('table', { table: 'players' }),
  'player-match-history': full('table', { table: 'matches' }),
  'player-talents': full('builds'),
  'player-matchup': full('table', { table: 'heroes' }),
  'mmr-data': full('line'),
  'player-awards': full('awards'),
  'single-match': full('teams5'),
  'global-hero-stats': full('table', { table: 'heroes' }),
  'global-hero-overview': full('tiles'),
  'global-talents-stats': full('builds'),
  'global-talents-builder': full('talents'),
  'global-hero-map-stats': full('table', { table: 'maps' }),
  'global-matchups-stats': full('table', { table: 'heroes' }),
  'global-matchups-talents-stats': full('builds'),
  'compositions-stats': full('comps'),
  'global-party-stats': full('rows', { rows: 'party' }),
  'global-draft-stats': full('table', { table: 'draft' }),
  'global-leaderboard': full('table', { table: 'leaders' }),
  'dashboard-analytics-page': full('tiles'),
  drafter: full('teams5'),
  'activity-graphs': full('line'),
  'line-chart': wide('line'),
  'heroes-index': full('heroes'),
  'analytics-deaths': wide('map'),
  'analytics-positions': wide('map'),
  'analytics-positioning': wide('map'),
  'analytics-objectives': wide('rows', { rows: 'objectives' }),
  'analytics-timelines': wide('line'),
  'analytics-activity': wide('bars'),
  'analytics-sessions': wide('bars'),
  'analytics-coaching': wide('tiles'),
  'analytics-stacks': wide('rows', { rows: 'party' }),
  'analytics-games': wide('table', { table: 'matches' }),
  'ngs-standings': wide('table', { table: 'standings' }),
  'ngs-divisions': wide('teams'),
  'esports-teams': wide('teams'),
  'esports-organizations': wide('teams'),
  'esports-recent-matches': wide('teams5'),
  'esports-hero-stats': wide('table', { table: 'heroes' }),
  'dashboard-esports-page': full('teams'),
};

// Cards drawn by one component as different things, and what isn't a card
const KEYS = {
  esports_ngs_body: full('table', { table: 'standings' }),
  esports_series_body: full('teams5'),
  esports_player_body: full('table', { table: 'heroes' }),
  esports_division_body: full('table', { table: 'standings' }),
  match_search_body: full('search'),
  randomize_me_body: full('heroes'),
  hero_body: full('tiles'),
  recipe_player_compared: wide('table', { table: 'compared' }),
  block_mix: wide('table', { table: 'compared' }),
  global_talent_builder_page: wide('talents'),
  global_talent_builder_selected: { look: 'talents', span: 1 },
  global_talent_builder_combinations: wide('builds'),
  global_talent_builder_replays: wide('table', { table: 'matches' }),
  global_talent_builder_paths: wide('builds'),
  global_talent_builder_suggestions: { look: 'talents', span: 1 },
  group: wide('group'),
  block_table: wide('table', { table: 'heroes' }),
  block_stat: { look: 'number', span: 1 },
  block_nav: full('nav'),
  block_title: wide('title'),
  block_ticker: wide('ticker'),
  block_player_top: full('filters'),
  block_global_top: full('filters'),
  block_friends: full('table', { table: 'players' }),
  block_match_players: full('table', { table: 'players' }),
  block_tracked: full('table', { table: 'players' }),
};
const ITEMS = { note: 'note', text: 'text', shape: 'shape', pin: 'pin', background: 'background', spacer: 'spacer', block_button: 'button', block_tabs: 'tabs', block_panel: 'panel', block_search: 'search', block_feature: 'feature' };
// These are the thing itself, named by what's in them
const BARE = ['note', 'text', 'shape', 'pin', 'group', 'button'];

const PICKED = { block_hero: { hero: 'Lúcio' }, block_player: { text: 'Zemill#1940' }, block_timeframe: { text: '2.55.17' }, block_game_type: { word: 'Quick Match' }, block_old_league: { word: 'Hero League' }, block_map: { map: 'Cursed Hollow' }, block_role: { word: 'Healer' }, block_combine: { word: 'In all' } };

const HEROES = ['Lúcio', 'Muradin', 'Jaina', 'Valla', 'Thrall', 'Johanna', 'Malfurion', 'Raynor', 'Diablo', 'Ana'];
const TALENTS = ['accelerando', 'ampitup', 'crossfade_a', 'crossfadehealing', 'crossfadespeed', 'highfive', 'mrbrightside'];
const ROLES = [['tank', 'bruiser', 'healer', 'ranged assassin', 'ranged assassin'], ['tank', 'bruiser', 'healer', 'melee assassin', 'ranged assassin']];
const ROWS = {
  roles: [['Tank', 54.12], ['Healer', 57.02], ['Bruiser', 48.35]],
  party: [['Solo', 49.18], ['Duo', 52.64], ['5-Stack', 58.9]],
  objectives: [['Bosses', 61.4], ['Objectives', 53.75], ['Camps', 47.6]],
};
const TILES = [['Win Rate', '52.31%'], ['Games', '8,064'], ['KDA', '3.42'], ['MVP Rate', '11.4%']];
const TABLES = {
  heroes: { columns: ['Hero', 'Win Rate', 'Games'], rows: [[{ hero: 'Lúcio' }, '53.10%', '1,284'], [{ hero: 'Muradin' }, '51.72%', '906'], [{ hero: 'Jaina' }, '49.63%', '744']] },
  maps: { columns: ['Map', 'Win Rate', 'Games'], rows: [[{ map: 'Cursed Hollow' }, '54.20%', '612'], [{ map: 'Sky Temple' }, '50.88%', '587'], [{ map: 'Infernal Shrines' }, '47.35%', '541']] },
  draft: { columns: ['Hero', 'Pick Rate', 'Ban Rate'], rows: [[{ hero: 'Lúcio' }, '18.40%', '6.12%'], [{ hero: 'Muradin' }, '22.75%', '31.08%'], [{ hero: 'Jaina' }, '15.31%', '12.60%']] },
  compared: { columns: ['Hero', 'You', 'Everyone', 'Difference'], rows: [[{ hero: 'Lúcio' }, '56.80%', '50.92%', '+5.88'], [{ hero: 'Muradin' }, '52.10%', '51.72%', '+0.38'], [{ hero: 'Jaina' }, '46.25%', '49.63%', '-3.38']] },
  mmr: { columns: ['Game Type', 'Rank', 'MMR'], rows: [[{ word: 'Quick Match' }, { tier: 'Diamond 4' }, '2,602'], [{ word: 'ARAM' }, { tier: 'Platinum 1' }, '2,411']] },
  matches: { columns: ['Hero', 'Map', 'Result'], rows: [[{ hero: 'Lúcio' }, { map: 'Cursed Hollow' }, { result: true }], [{ hero: 'Muradin' }, { map: 'Sky Temple' }, { result: false }]] },
  players: { columns: ['Player', 'Win Rate', 'Games'], rows: [['Player 1', '58.33%', '96'], ['Player 2', '51.02%', '49']] },
  leaders: { columns: ['Rank', 'Player', 'Win Rate'], rows: [['1', 'Player 1', '64.10%'], ['2', 'Player 2', '62.75%'], ['3', 'Player 3', '61.98%']] },
  standings: { columns: ['Team', 'Wins', 'Losses'], rows: [['Team A', '9', '1'], ['Team B', '7', '3'], ['Team C', '6', '4']] },
};

// A made-up number that fits the stat
const NUMBERS = [
  [/avg (kills|takedowns|deaths|assists)/i, '8.6'], [/kdr/i, '1.62'], [/kda/i, '3.42'], [/account level/i, '1,284'],
  [/damage|healing|siege|xp|experience|soak/i, '48,210'], [/wins|losses|games|matches|played|players|takedowns|kills/i, '4,218'],
];

export default {
  name: 'DashboardCatalogTile',
  inject: ['dashboardPageDefaults'],
  props: {
    // The card, item or workflow, with its key
    type: { type: Object, required: true },
    // Everything a board can have (cardTypes)
    cardTypes: { type: Object, required: true },
    hint: { type: String, default: '' },
    // How many the panel has room for
    columns: { type: Number, required: true },
  },
  data() {
    return {
      tabs: [{ key: 'a', text: 'Tab 1' }, { key: 'b', text: 'Tab 2' }],
    };
  },
  computed: {
    sample() {
      const { key, kind, component, section, format, cards } = this.type;
      if (cards) return { look: 'layout', span: 1 };
      if (KEYS[key]) return KEYS[key];
      if (ITEMS[key]) return { look: ITEMS[key], span: 1 };
      if (PICKED[key]) return { look: 'select', span: 1 };
      if (kind === 'analytics_stat') return { look: 'versus', span: 1 };
      if (kind === 'stat' || kind === 'value') return { look: format === 'percent' ? 'percent' : 'number', span: 1 };
      if (kind === 'recipe') return { look: this.type.default_filters.recipe.show === 'builds' ? 'builds' : 'table', table: 'heroes', span: 1 };
      return PROFILE[component === 'dashboard-profile-panel' ? section : null] || COMPONENTS[component] || wide('panel');
    },
    look() {
      return this.sample.look;
    },
    span() {
      return Math.min(this.sample.span, this.columns);
    },
    bare() {
      return BARE.includes(this.look);
    },
    colors() {
      return this.cardTypes.colors;
    },
    heroes() {
      return HEROES;
    },
    roles() {
      return ROLES;
    },
    rows() {
      return ROWS[this.sample.rows];
    },
    tiles() {
      return TILES;
    },
    // Two columns are all a narrow one has room for
    table() {
      const { columns, rows } = TABLES[this.sample.table];
      return this.span > 1 ? { columns, rows } : { columns: columns.slice(0, 2), rows: rows.map(row => row.slice(0, 2)) };
    },
    // Different from card to card, always the same for one
    seed() {
      return [...this.type.key].reduce((sum, letter) => sum + letter.charCodeAt(0), 0);
    },
    percent() {
      const { split } = this.type;
      return (split ? split[1] || 14 : 50) + (this.seed % 60) / 10 - 1.68;
    },
    number() {
      const { title, format } = this.type;
      if (format === 'duration' || format === 'seconds') {
        return /total/i.test(title) ? '162d 4h' : '1:24';
      }
      if (/mmr/i.test(title)) {
        return (1900 + (this.seed * 37) % 900).toLocaleString('en-US');
      }
      return NUMBERS.find(([name]) => name.test(title))?.[1] || '12.4';
    },
    versus() {
      return { ratio: ['34.2%', '31.8%'], seconds: ['1:24', '1:37'] }[this.type.format] || ['4.8', '5.3'];
    },
    picked() {
      const { hero, map, word, text } = PICKED[this.type.key];
      return { hero, text: (hero && this.$heroName(hero)) || (map && this.$mapName(map)) || (word && this.$t(word)) || text };
    },
    layout() {
      const cards = this.type.cards.filter(card => !['group', 'background', 'block_nav'].includes(card.type)).map(card => ({
        ...card,
        width: card.width || this.cardTypes.cards[card.type]?.default_width || this.cardTypes.items[card.type]?.width || 400,
      }));
      // Most have no height until they're drawn: down to the next card under it, or a usual one
      const boxes = cards.map(card => {
        const under = cards.filter(other => other.y > card.y && other.x < card.x + card.width && other.x + other.width > card.x).map(other => other.y - card.y - 40);
        return {
          x: card.x, y: card.y, width: card.width, height: card.height || Math.max(40, Math.min(900, ...under)),
          fill: card.type === 'text' ? 'fill-subtext/50' : (this.cardTypes.items[card.type] ? 'fill-teal' : 'fill-surface-4'),
        };
      });
      const left = Math.min(...boxes.map(box => box.x)), top = Math.min(...boxes.map(box => box.y));
      const width = Math.max(...boxes.map(box => box.x + box.width)) - left, height = Math.max(...boxes.map(box => box.y + box.height)) - top;
      return { boxes, view: `${left} ${top} ${width} ${height}`, corner: Math.max(width, height) / 100 };
    },
  },
  methods: {
    portrait(name) {
      const hero = (this.dashboardPageDefaults.heroes || []).find(item => item.name === name);
      return `/images/heroes/${hero?.short_name || name.normalize('NFD').replace(/[^a-z]/gi, '').toLowerCase()}.png`;
    },
    talent(index) {
      return `/images/talents/storm_ui_icon_lucio_${TALENTS[index % TALENTS.length]}.png`;
    },
  },
};
</script>
