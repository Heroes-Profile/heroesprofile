import { formatDate } from './formatGameDate';

// Dashboard recipes: what each step can use, given the steps before it (App\Support\Recipe checks the same on the server).
// options: cardTypes.recipes, from config/recipes.php

const hasHero = (options, groups) => groups.some(group => group === 'hero' || options.groups[group]?.hero);

// A build put together level by level shows, and goes along an arrow, as any build does
const asShown = (options, groups) => groups.map(group => (options?.groups[group]?.by_level ? 'build' : group));

// Groupings whose rows are heroes, by name
export const HERO_GROUPS = ['hero', 'ally', 'enemy'];

export const isByLevel = (options, groups) => groups.some(group => options.groups[group]?.by_level);

// With win chance the games are Talent Builds' own, so what's of the full builds alone says so, as the builds list has it
const WIN_CHANCE_TITLES = {
  games: 'Full Build Games',
  win_rate: 'Full Build Win Rate',
  confidence: 'Full Build Confidence',
  win_chance_games: 'Games',
  win_chance_confidence: 'Confidence',
};

// The options with the recipe's own calculated columns among the rest, by their names, and the titles its columns go by
export function withMath(options, steps) {
  const math = steps.filter(step => step.do === 'math');
  const titles = steps.some(step => step.do === 'work_out' && step.columns.includes('win_chance')) ? WIN_CHANCE_TITLES : {};
  const columns = Object.fromEntries(Object.entries(options.columns).map(([key, column]) => [key, titles[key] ? { ...column, title: titles[key] } : column]));
  return {
    ...options,
    columns: { ...columns, ...Object.fromEntries(math.map(step => [step.key, { title: step.name || 'My column', format: step.format || 'number', math: true }])) },
    compared: { ...options.compared, ...Object.fromEntries(math.map(step => [step.key, []])) },
  };
}

// Up is good: green above 0, red below
export const UP_IS_GOOD = ['vs_hero', 'mmr_change', 'diff_win_rate', 'diff_win_rate_low', 'diff_win_chance', 'diff_vs_hero', 'diff_mmr_change'];

// Signs as they're read; saved as + - * /
export const MATH_SIGNS = { '+': '+', '-': '−', '*': '×', '/': '÷', '(': '(', ')': ')' };

// Why a calculation can't be read, as { text, values } for $t, or null
export function mathProblem(options, parts, allowed) {
  if (!parts.length) {
    return { text: 'Add a column or number to start.' };
  }
  if (parts.length > options.max_math_parts) {
    return { text: 'Use up to :count columns, numbers and signs.', values: { count: options.max_math_parts } };
  }
  const gone = parts.find(part => part.col && !allowed.includes(part.col));
  if (gone) {
    return missingName(options, gone.col);
  }
  if (parts.some(part => 'num' in part && (part.num === '' || part.num === null || !Number.isFinite(Number(part.num)) || Math.abs(Number(part.num)) > 1e9))) {
    return { text: 'Enter a number.' };
  }
  // Whether a column, number or ( comes next, and the brackets open
  let value = true;
  let open = 0;
  for (const part of parts) {
    const opens = part.op === '(';
    if (opens || !part.op ? !value : value) {
      return { text: value ? 'A column or number is missing before ":sign".' : 'A sign is missing between two columns or numbers.', values: { sign: MATH_SIGNS[part.op] } };
    }
    open += opens ? 1 : (part.op === ')' ? -1 : 0);
    if (open < 0) {
      return { text: 'A ")" has no "(" before it.' };
    }
    value = opens || (!!part.op && part.op !== ')');
  }
  if (value) {
    return { text: 'Add a column or number to finish.' };
  }
  return open ? { text: 'A "(" isn\'t closed.' } : null;
}

function missingName(options, name) {
  const title = (options.columns[baseOf(name)] || options.groups[name])?.title;
  return title
    ? { text: '":name" can\'t be used here: pick again, or change the steps before.', values: { name: title } }
    : { text: 'This used a column that\'s gone: pick again.' };
}

// Compared, each column also has other_<column> (theirs) and diff_<column> (this less theirs), where they make sense
export function withCompared(options, columns, compare) {
  return compare ? columns.flatMap(key => [key, ...options.compared[key]]) : columns;
}

const baseOf = key => key.replace(/^(other|diff)_/, '');

export function columnFormat(options, key) {
  const { format } = options.columns[baseOf(key)];
  return key.startsWith('diff_') ? { percent: 'difference', number: 'signed', seconds: 'signed_seconds' }[format] || format : format;
}

// t: the component's $t. A comparison's columns say whose they are
export function columnTitle(t, options, key, compare) {
  if (options.columns[key]?.math) {
    return options.columns[key].title;
  }
  const item = options.columns[baseOf(key)] || options.groups[key];
  const title = item?.of ? `${t(item.stat_title)} (${t(item.of)})` : t(item?.title || key);
  if (options.columns[key] || !options.columns[baseOf(key)]) {
    return title;
  }
  return `${title} (${key.startsWith('diff_') ? t('Difference') : compareName(t, compare)})`;
}

// Everyone's games of some ranks go by the ranks, when that's all that sets them apart
export function comparedRanks(compare) {
  const { league_tier: ranks, ...rest } = compare?.filters || {};
  return compare?.who === 'everyone' && picked(ranks) && !Object.values(rest).some(picked) ? [ranks].flat().map(rank => RANKS[rank]).filter(Boolean) : [];
}

export function compareName(t, compare) {
  const ranks = comparedRanks(compare);
  if (ranks.length) {
    return ranks.map(rank => t(rank)).join(', ');
  }
  if (compare?.filters?.previous_patch) {
    return t('Patch before');
  }
  return compare?.who === 'player' ? compare.player?.battletag || t('Another player') : t(compare?.who === 'same' ? 'Other games' : 'Everyone');
}

const picked = value => value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && !value.length);

// What a comparison's games can differ in. Another hero only where the rows aren't heroes or their talents
export function compareKeysFor(options, compare, groups) {
  return options.compare_filters[compare.who === 'everyone' ? 'everyone' : 'player'].filter(key => key !== 'hero' || !hasHero(options, groups));
}

// As saved and sent, or null
export function cleanCompare(options, compare, groups) {
  if (!compare) {
    return null;
  }
  const filters = Object.fromEntries(compareKeysFor(options, compare, groups).filter(key => picked(compare.filters?.[key])).map(key => [key, compare.filters[key]]));
  return { who: compare.who, ...(compare.who === 'player' ? { player: compare.player } : {}), filters };
}

// What the first `count` steps leave to work with
function stateAfter(options, steps, count) {
  const state = { groups: [], columns: ['games', 'win_rate'], rowsLeft: null };
  steps.slice(0, count).forEach(step => {
    if (step.do === 'group') {
      state.groups = step.by;
    } else if (step.do === 'work_out') {
      state.columns = [...new Set([...state.columns, ...step.columns])];
    } else if (step.do === 'math') {
      state.columns = [...state.columns, step.key];
    } else if (step.do === 'keep' && step.how === 'top') {
      state.rowsLeft = Math.min(state.rowsLeft ?? Infinity, Number(step.count) || Infinity);
    }
  });
  return state;
}

// The names step `index` can pick from: columns to work out, columns and groupings to sort by, columns to keep by, and
// what "one per" can be
export function stepChoices(options, steps, index, oneHero, compare = null, ofPlayer = false) {
  const { groups: grouped, columns, rowsLeft } = stateAfter(options, steps, index);
  const groups = asShown(options, grouped);
  const hero = hasHero(options, groups);
  const againstHero = hero ? !(groups.length === 1 && groups[0] === 'hero') : oneHero && groups.length > 0;
  const winChance = grouped.length === 1 && grouped[0] === 'build' && rowsLeft !== null && rowsLeft <= options.max_win_chance_rows;
  const per = groups.includes('build') ? Object.keys(options.groups).filter(group => group.startsWith('talent_')) : [];
  return {
    columns: Object.keys(options.columns).filter(key => !options.columns[key].math && (key !== 'vs_hero' || againstHero) && (!options.columns[key].win_chance || winChance)
      && (!options.columns[key].player || ofPlayer) && (!options.columns[key].of || !isByLevel(options, grouped))),
    sort: [...withCompared(options, columns, compare), ...groups.filter(group => options.groups[group].ordered)],
    keep: withCompared(options, columns, compare),
    per: [...new Set([...(hero ? ['hero'] : []), ...groups.filter(group => group !== 'build'), ...per])],
  };
}

// Why a step can't run as it is, as { text, values } for $t, or null
export function stepProblem(options, steps, index, oneHero, compare = null, ofPlayer = false) {
  const step = steps[index];
  const choices = stepChoices(options, steps, index, oneHero, compare, ofPlayer);
  const missing = (names, allowed) => {
    const name = names.find(item => !allowed.includes(item));
    return name === undefined ? null : missingName(options, name);
  };
  if (step.do === 'group') {
    if (isByLevel(options, step.by) && (step.by.length > 1 || !oneHero)) {
      return step.by.length > 1
        ? { text: 'A build level by level has nothing else to group by.' }
        : { text: 'A build level by level is for one hero: pick it in the card\'s options, or link a Hero Picker.' };
    }
    const each = step.by.filter(group => options.groups[group].each);
    if (each.length > 1) {
      return { text: 'Group by allies or enemies, not both.' };
    }
    if (each.length && !oneHero && (!ofPlayer || compare?.who === 'everyone')) {
      return { text: 'Everyone\'s allies and enemies are for one hero: pick it in the card\'s options, or link a Hero Picker.' };
    }
    return step.by.length > options.max_groups ? { text: 'Pick up to :count things to group by.', values: { count: options.max_groups } } : null;
  }
  if (step.do === 'work_out') {
    return step.columns.length ? missing(step.columns, choices.columns) : { text: 'Pick something to work out.' };
  }
  if (step.do === 'math') {
    return step.name?.trim() ? mathProblem(options, step.parts, choices.keep) : { text: 'Name the column.' };
  }
  if ((step.do === 'sort' || ['top', 'most_played', 'one_per'].includes(step.how)) && steps.slice(index + 1).some(later => later.do === 'each_level')) {
    return { text: 'Move this after "Best at each level".' };
  }
  if (step.do === 'sort' || step.do === 'each_level') {
    return step.by ? missing([step.by], choices.sort) : { text: 'Pick what to sort by.' };
  }
  if (step.how === 'top') {
    const count = Number(step.count);
    return Number.isInteger(count) && count >= 1 && count <= options.max_rows ? null : { text: 'Keep the top 1 to :count.', values: { count: options.max_rows } };
  }
  if (step.how === 'most_played') {
    const count = Number(step.count);
    if (!Number.isInteger(count) || count < 1 || count > options.max_most_played) {
      return { text: 'Keep the 1 to :count most played.', values: { count: options.max_most_played } };
    }
    return step.of ? missing([step.of], choices.per) : { text: 'Pick what to keep the most played of.' };
  }
  if (step.how === 'one_per') {
    return step.by?.length ? missing(step.by, choices.per) : { text: 'Pick what to keep one for.' };
  }
  if (!step.column) {
    return { text: 'Pick what to compare.' };
  }
  return missing([step.column], choices.keep) || (step.value === '' || step.value === null || step.value === undefined || !Number.isFinite(Number(step.value)) ? { text: 'Enter a number.' } : null);
}

// The columns it shows, games always
export function shownColumns(options, steps, compare = null) {
  const worked = steps.flatMap(step => ({ work_out: step.columns, math: [step.key] }[step.do] || []));
  return withCompared(options, [...new Set(['games', ...(worked.length ? worked : ['win_rate'])])], compare);
}

// With win chance the full builds' own games stay out unless they're worked out too: its games are the ones to go by
export function visibleColumns(steps, columns) {
  const asked = !columns.includes('win_chance') || steps.some(step => step.do === 'work_out' && step.columns.includes('games'));
  return columns.filter(key => asked || !['games', 'other_games'].includes(key));
}

// The steps as saved and sent, always with the same fields in the same order. Grouping by nothing is no step at all
export function cleanSteps(steps) {
  return steps.filter(step => step.do !== 'group' || step.by.length).map(step => {
    if (step.do === 'group') return { do: 'group', by: [...step.by] };
    if (step.do === 'work_out') return { do: 'work_out', columns: [...step.columns] };
    if (step.do === 'math') return { do: 'math', key: step.key, name: step.name.trim(), format: step.format, parts: step.parts.map(part => ('num' in part ? { num: Number(part.num) } : { ...part })) };
    if (step.do === 'each_level') return { do: 'each_level', by: step.by, direction: step.direction === 'asc' ? 'asc' : 'desc' };
    if (step.do === 'sort') return { do: 'sort', by: step.by, direction: step.direction === 'asc' ? 'asc' : 'desc' };
    if (step.how === 'top') return { do: 'keep', how: 'top', count: Number(step.count) };
    if (step.how === 'most_played') return { do: 'keep', how: 'most_played', of: step.of, count: Number(step.count) };
    if (step.how === 'one_per') return { do: 'keep', how: 'one_per', by: [...step.by] };
    return { do: 'keep', how: step.how, column: step.column, value: Number(step.value) };
  });
}

export const recipeGroups = recipe => recipe?.steps?.find(step => step.do === 'group')?.by || [];

// The ways its result can show, only the ones that fit what it groups by. columns: those it shows
export function recipeDisplays(options, grouped, columns) {
  const groups = asShown(options, grouped);
  const charted = groups.length > 0 && !groups.includes('build');
  return [
    // The builds list has all a table would
    groups.length === 1 && groups[0] === 'build' ? 'builds' : 'table',
    'number',
    ...(charted ? ['bars'] : []),
    ...(charted && groups.some(group => options.groups[group].ordered) ? ['lines'] : []),
    ...(charted && groups.length === 2 ? ['heatmap'] : []),
    ...(charted && columns.length > 1 ? ['scatter'] : []),
    'design',
  ];
}

// What a card's own design can show of a row: talents and builds come with their hero
export function designGroups(options, grouped) {
  const groups = asShown(options, grouped);
  return hasHero(options, groups) && !groups.includes('hero') ? ['hero', ...groups] : groups;
}

// A share of games that fills a bar, not a margin or difference
const isBar = (options, key) => columnFormat(options, key) === 'percent' && !key.endsWith('confidence');

// The pieces a design can use, each ready to add
export function designPieces(options, grouped, columns) {
  const groups = designGroups(options, grouped);
  return [
    ...groups.filter(group => HERO_GROUPS.includes(group) || group.startsWith('talent_')).map(of => ({ piece: 'picture', of })),
    ...groups.filter(group => group !== 'build').map(of => ({ piece: 'name', of, size: 'md' })),
    ...(groups.includes('build') ? [{ piece: 'talents' }] : []),
    ...columns.filter(key => isBar(options, key)).map(column => ({ piece: 'bar', column })),
    ...columns.map(column => ({ piece: 'number', column, size: 'md' })),
    { piece: 'text', text: '', size: 'md' },
  ];
}

export const samePiece = (a, b) => ['piece', 'of', 'column'].every(key => a[key] === b[key]);

// Where a design starts: pictures and names, then the first bar and the rest as numbers. A list has it all in one row
export function startingDesign(options, grouped, columns, as, oneHero) {
  // The hero in the card's title isn't repeated
  const named = !oneHero || grouped.includes('hero');
  const pieces = designPieces(options, grouped, columns).filter(({ of }) => named || of !== 'hero');
  const names = pieces.filter(({ piece }) => ['picture', 'name', 'talents'].includes(piece));
  const bar = pieces.find(({ piece, column }) => piece === 'bar' && column === 'win_chance') || pieces.find(({ piece }) => piece === 'bar');
  const numbers = pieces.filter(({ piece, column }) => piece === 'number' && column !== bar?.column);
  const rows = [names, bar ? [bar] : [], ...[0, 3].map(from => numbers.slice(from, from + 3))].filter(row => row.length);
  return as === 'list' ? [rows.flat()] : rows;
}

// As saved: only pieces that still fit, and no rows while it's the starting design
export function cleanDesign(options, design, grouped, columns) {
  const pieces = designPieces(options, grouped, columns);
  const rows = (design?.rows || [])
    .map(row => row.filter(piece => pieces.some(other => samePiece(piece, other)) && (piece.piece !== 'text' || piece.text.trim()))
      .map(piece => Object.fromEntries(['piece', 'of', 'column', 'text', 'size'].filter(key => piece[key] !== undefined).map(key => [key, piece[key]]))))
    .filter(row => row.length);
  return { as: design?.as === 'list' ? 'list' : 'grid', ...(rows.length ? { rows } : {}) };
}

// The rows it draws
export function designRows(options, design, grouped, columns, startColumns, oneHero) {
  const { as, rows } = cleanDesign(options, design, grouped, columns);
  return rows || startingDesign(options, grouped, startColumns, as, oneHero);
}

// The way picked, or the first that fits once it doesn't
export function recipeShownAs(options, grouped, columns, show) {
  const fits = recipeDisplays(options, grouped, columns);
  return fits.includes(show) ? show : fits[0];
}

// What a chart draws: value (up, or a heatmap's colour) and across (a scatter's bottom). A pick no longer worked out
// goes back to the first column that isn't games
export function chartColumns(recipe, columns) {
  return {
    value: columns.includes(recipe.value) ? recipe.value : columns.find(key => !['games', 'other_games'].includes(key)) || 'games',
    across: columns.includes(recipe.across) ? recipe.across : 'games',
  };
}

// By their first minute
const GAME_LENGTHS = { 0: 'Under 12 min', 12: '12-16 min', 16: '16-20 min', 20: '20-25 min', 25: '25+ min' };

const RANKS = ['Unranked', 'Bronze', 'Silver', 'Gold', 'Platinum', 'Diamond', 'Master'];

// Ranks, levels, party sizes and patches in their own order, whatever the rows are sorted by
export function compareKeys(group, a, b) {
  if (group === 'rank') return RANKS.indexOf(a) - RANKS.indexOf(b);
  if (['day', 'week', 'month'].includes(group)) return String(a).localeCompare(String(b));
  if (group === 'patch') return String(a).localeCompare(String(b), 'en', { numeric: true });
  return parseInt(a) - parseInt(b);
}

// What its rows can pass along an arrow
export function recipeOutputs(recipe, options) {
  const groups = asShown(options, recipeGroups(recipe));
  return [
    ...(groups.includes('build') ? ['build'] : []),
    // Without a hero of their own, the ally or enemy
    ...(options && (hasHero(options, groups) || groups.some(group => HERO_GROUPS.includes(group))) ? ['hero'] : []),
    ...groups.filter(group => ['map', 'role'].includes(group)),
  ];
}

// Everything a recipe's answer depends on, as the server takes it. filters: the card's, with what arrows pass in
export function recipeParams(options, recipe, filters, ofPlayer, pageDefaults) {
  const { recipe: own, arrow, show_options: shown, game_map: map, ...rest } = filters;
  const compare = cleanCompare(options, recipe.compare, recipeGroups(recipe));
  return {
    filters: {
      ...(ofPlayer ? {} : { timeframe_type: pageDefaults.timeframe_type, timeframe: pageDefaults.timeframe }),
      ...rest,
      ...(map ? { game_map: [map].flat() } : {}),
    },
    // A calculated column's name and look aren't part of the question
    steps: cleanSteps(recipe.steps).map(step => (step.do === 'math' ? { do: step.do, key: step.key, parts: step.parts } : step)),
    min_games: recipe.min_games ?? options.min_games[ofPlayer ? 'player' : 'global'].default,
    ...(compare ? { compare } : {}),
  };
}

// Runs one on the board. A shared or example board's viewer sends only what's picked on the board; the server has the steps
export function runRecipe(fetcher, canvas, key, params) {
  const board = canvas.siteBoard ? `site/${canvas.siteBoard}` : `shared/${canvas.viewToken}`;
  return canvas.readonly
    ? fetcher(`/api/v2/dashboard/${board}/recipe/${key.replace('card-', '')}`, { filters: params.filters })
    : fetcher('/api/v2/dashboard/recipe', params);
}

export function formatRecipeValue(value, format, key = null) {
  if (value === null || value === undefined) {
    return '-';
  }
  if (format === 'percent') {
    return (['confidence', 'win_chance_confidence', 'other_win_chance_confidence'].includes(key) ? '±' : '') + Number(value).toFixed(2) + '%';
  }
  if (format === 'difference') {
    return (value >= 0 ? '+' : '−') + Math.abs(value).toFixed(2) + '%';
  }
  const sign = format.startsWith('signed') ? (value >= 0 ? '+' : '−') : '';
  const size = sign ? Math.abs(value) : value;
  if (format.endsWith('seconds')) {
    const seconds = Math.round(size);
    return `${sign}${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
  }
  return sign + Number(size).toLocaleString('en-US');
}

// A row's hero, map, talent... in words. vm: the component, for its translations
export function recipeKeyText(vm, group, value) {
  if (value === null || value === undefined) {
    return '-';
  }
  if (HERO_GROUPS.includes(group)) {
    return vm.$heroName(value);
  }
  if (group === 'map') {
    return vm.$mapName(value);
  }
  if (group.startsWith('talent_')) {
    return value.title || '-';
  }
  if (group === 'game_length') {
    return vm.$t(GAME_LENGTHS[value] || String(value));
  }
  if (['day', 'week'].includes(group)) {
    return formatDate(value);
  }
  if (group === 'month') {
    return formatDate(value, { month: 'short', year: 'numeric' });
  }
  if (['party_size', 'enemy_party'].includes(group)) {
    return vm.$t(['Solo', 'Duo', 'Trio', 'Quad', '5-Stack'][value - 1] || String(value));
  }
  if (group === 'season') {
    const season = (vm.dashboardFilters.seasons || []).find(item => Number(item.code) === value);
    return season ? season.label || season.name : '-';
  }
  return ['role', 'game_type', 'rank'].includes(group) ? vm.$t(value) : value;
}

// What a note can take from a recipe card's first row: its hero, map..., and its columns
export function rowValues(options, recipe) {
  return [...recipeGroups(recipe).filter(group => !['build', 'level_build'].includes(group)), ...shownColumns(options, cleanSteps(recipe.steps), cleanCompare(options, recipe.compare, recipeGroups(recipe)))];
}
