import { compareKeys, gamesKey, HERO_GROUPS, mathProblem, recipeDisplays } from './recipes';

// Mix: the rows and numbers of several cards, lined up by what they share, with columns worked out from any of them.
// A card's table: { groups, about, columns: [{ key, title, format, base }], rows: [{ keys, values }] }; base is the stat it is.
// An input is { key, title, as, table }: as is its letter, and its columns are '<letter>_<column>'

const LETTERS = [...'abcdefghijklmnopqrstuvwxyz'];
const MAX_DRAWN = 6;

// The letters saved with it stay with their cards; a new card gets one that was never used
export function withLetters(inputs, saved = []) {
  const known = new Map(saved.map(({ card, as }) => [card, as]));
  const free = LETTERS.filter(letter => !saved.some(({ as }) => as === letter));
  return inputs.map(input => ({ ...input, as: known.get(input.key) || free.shift() })).filter(({ as }) => as);
}

// What makes two rows' heroes, talents, builds or players the same one
function idOf(value) {
  if (value === null || typeof value !== 'object') {
    return String(value);
  }
  if ('blizz_id' in value) {
    return `${value.blizz_id}-${value.region}`;
  }
  return String(value.talent_id ?? Object.values(value).map(talent => talent?.talent_id ?? 0));
}

const placeOf = (keys, groups) => JSON.stringify(groups.map(group => idOf(keys[group])));

// An ally or enemy is a hero like any other, unless a card has two of them to a row
function asHeroes(inputs) {
  if (inputs.some(({ table }) => table.groups.filter(group => HERO_GROUPS.includes(group)).length > 1)) {
    return inputs;
  }
  const name = group => (HERO_GROUPS.includes(group) ? 'hero' : group);
  return inputs.map(input => ({
    ...input,
    table: {
      ...input.table,
      groups: input.table.groups.map(name),
      rows: input.table.rows.map(row => ({ ...row, keys: Object.fromEntries(Object.entries(row.keys).map(([group, value]) => [name(group), value])) })),
    },
  }));
}

// { groups, rows, misfits, flat }. The card with the most groupings sets the rows, and cards with the same ones add theirs.
// One with fewer (heroes beside heroes on each map) goes on every row it fits, and a single number on all of them (flat).
// misfits: the cards whose rows have nothing to go by
export function lineUp(given) {
  const inputs = asHeroes(given);
  const several = inputs.filter(({ table }) => table.rows.length > 1);
  const [base] = [...(several.length ? several : inputs)].sort((a, b) => b.table.groups.length - a.table.groups.length);
  const groups = base?.table.groups || [];
  const rows = new Map();
  const same = ({ table }) => table.groups.length === groups.length && table.groups.every(group => groups.includes(group));
  const put = (row, { as, table }, values) => table.columns.forEach(({ key }) => { row.values[`${as}_${key}`] ??= values[key] ?? null; });

  inputs.filter(same).forEach(input => input.table.rows.forEach(({ keys, values }) => {
    const place = placeOf(keys, groups);
    if (!rows.has(place)) {
      rows.set(place, { keys: Object.fromEntries(groups.map(group => [group, keys[group]])), values: {} });
    }
    put(rows.get(place), input, values);
  }));

  const misfits = [];
  const flat = [];
  inputs.filter(input => !same(input)).forEach(input => {
    const { table, key } = input;
    const shared = table.groups.filter(group => groups.includes(group));
    if (shared.length < table.groups.length && table.rows.length > 1) {
      misfits.push(key);
      return;
    }
    if (!shared.length && table.rows.length) {
      flat.push(key);
    }
    const found = new Map(table.rows.map(row => [placeOf(row.keys, shared), row.values]).reverse());
    rows.forEach(row => put(row, input, found.get(placeOf(row.keys, shared)) || {}));
  });

  // Every row has every column
  const list = [...rows.values()];
  inputs.filter(same).forEach(input => list.forEach(row => put(row, input, {})));
  return { groups, rows: list, misfits, flat };
}

// '<letter>_<column>' => { title, format, base, games, flat }. Two cards' same column also goes by whose it is, or its card.
// math: these titles are in the page's language already, as a calculated column's
export function mixColumns(inputs, flat = []) {
  const all = inputs.flatMap(input => input.table.columns.map(column => ({ input, column })));
  const taken = new Set();
  return Object.fromEntries(all.map(({ input, column }) => {
    const { as, table } = input;
    const twins = [...new Set(all.filter(other => other.column.title === column.title).map(other => other.input))];
    const differ = name => twins.every(name) && new Set(twins.map(name)).size === twins.length;
    const about = item => item.table.about;
    const name = twins.length < 2 ? '' : (differ(about) ? about(input) : (differ(item => item.title) ? input.title : [input.title, about(input)].filter(Boolean).join(', ')));
    const full = name ? `${column.title} (${name})` : column.title;
    let title = full;
    for (let count = 2; taken.has(title); count++) {
      title = `${full} ${count}`;
    }
    taken.add(title);
    // How many games are behind it, where its card says
    const games = gamesKey(column.key);
    const counted = games && column.key !== games && table.columns.some(({ key }) => key === games);
    return [`${as}_${column.key}`, { title, format: column.format, base: column.base || column.key, games: counted ? `${as}_${games}` : null, flat: flat.includes(input.key), math: true }];
  }));
}

export const mathColumns = steps => Object.fromEntries(steps.filter(step => step.do === 'math').map(step => [step.key, { title: step.name || 'My column', format: step.format || 'number', base: null, games: null, math: true }]));

// What a step can use: the cards' columns, and those calculated before it
export const columnsBefore = (columns, steps, index) => [...columns, ...steps.slice(0, index).filter(step => step.do === 'math').map(step => step.key)];

// Why a step can't run, as { text, values } for $t, or null. columns: the cards' own
export function mixStepProblem(options, steps, index, columns, groups) {
  const step = steps[index];
  const usable = columnsBefore(columns, steps, index);
  const gone = { text: 'This used a column that\'s gone: pick again.' };
  if (step.do === 'math') {
    return step.name?.trim() ? mathProblem(options, step.parts, usable) : { text: 'Name the column.' };
  }
  if (step.do === 'sort') {
    return !step.by ? { text: 'Pick what to sort by.' } : (usable.includes(step.by) || (groups.includes(step.by) && options.groups[step.by].ordered) ? null : gone);
  }
  if (step.how === 'complete') {
    return null;
  }
  if (step.how === 'top') {
    const count = Number(step.count);
    return Number.isInteger(count) && count >= 1 && count <= options.max_rows ? null : { text: 'Keep the top 1 to :count.', values: { count: options.max_rows } };
  }
  if (!step.column) {
    return { text: 'Pick what to compare.' };
  }
  return !usable.includes(step.column) ? gone : (step.value === '' || step.value === null || !Number.isFinite(Number(step.value)) ? { text: 'Enter a number.' } : null);
}

// As App\Support\RecipeMath reads them: × and ÷ first; dividing by zero, or a missing part, gives no value.
// Only for parts mathProblem has nothing against
export function calculate(parts, values) {
  let at = 0;
  const sign = signs => (signs.includes(parts[at]?.op) ? parts[at++].op : null);
  const single = () => {
    if (sign(['('])) {
      const inside = sum();
      at += 1;
      return inside;
    }
    const part = parts[at++];
    return 'num' in part ? Number(part.num) : values[part.col] ?? null;
  };
  const chain = (next, signs) => {
    let left = next();
    for (let op = sign(signs); op; op = sign(signs)) {
      const right = next();
      if (left === null || right === null || (op === '/' && right === 0)) {
        left = null;
      } else {
        left = { '+': left + right, '-': left - right, '*': left * right, '/': left / right }[op];
      }
    }
    return left;
  };
  const product = () => chain(single, ['*', '/']);
  const sum = () => chain(product, ['+', '-']);
  const value = sum();
  return Number.isFinite(value) ? value : null;
}

// The rows after its steps. One that can't run is left out, and its problem said
export function runSteps(options, steps, lined, columns) {
  let rows = lined.rows.map(row => ({ keys: row.keys, values: { ...row.values } }));
  let problem = null;
  steps.forEach((step, index) => {
    const wrong = mixStepProblem(options, steps, index, columns, lined.groups);
    if (wrong) {
      problem ||= wrong;
      if (step.do === 'math') {
        rows.forEach(row => { row.values[step.key] = null; });
      }
    } else if (step.do === 'math') {
      rows.forEach(row => { row.values[step.key] = calculate(step.parts, row.values); });
    } else if (step.do === 'sort') {
      const group = lined.groups.includes(step.by) ? step.by : null;
      const value = row => (group ? row.keys[group] : row.values[step.by]);
      const way = step.direction === 'asc' ? 1 : -1;
      // Rows without one last, either way
      rows.sort((a, b) => {
        const [first, second] = [value(a) ?? null, value(b) ?? null];
        if (first === null || second === null) {
          return (first === null) - (second === null);
        }
        return way * (group ? compareKeys(group, first, second) : first - second);
      });
    } else if (step.how === 'top') {
      rows = rows.slice(0, Number(step.count));
    } else if (step.how === 'complete') {
      rows = rows.filter(row => columns.every(key => row.values[key] !== null));
    } else {
      rows = rows.filter(({ values }) => values[step.column] !== null && (step.how === 'at_least' ? values[step.column] >= Number(step.value) : values[step.column] <= Number(step.value)));
    }
  });
  return { rows, problem };
}

// The ways it can show. A chart has room for one or two groupings
export function mixDisplays(options, groups, columns) {
  return recipeDisplays(options, groups, columns)
    .filter(show => show !== 'design' && (groups.length < 3 || !['bars', 'lines'].includes(show)))
    .map(show => (show === 'builds' ? 'table' : show));
}

const isGames = (options, key) => /(^|_)games$/.test(options.columns[key].base || '');

// Percentages share an axis, and so does the same stat of two cards; MMR and kills don't
const unitOf = ({ format, base }) => (format === 'number' ? `number ${base}` : format);

// What a chart draws, as DashboardRecipeChart takes it: values, those of them on the right axis, one drawn as a line across
// bars, and a scatter's across. Until picked: its newest calculated column, or the first card's stat and the others' same one
export function mixDrawn(options, content, columns, groups, show) {
  const main = columns.filter(key => !isGames(options, key));
  const own = columns.filter(key => /^math_/.test(key)).pop();
  const first = own || main[0] || columns[0];
  if (!first) {
    return { values: [], value: null, right: [], line: null, across: null };
  }
  const picked = (content.up || []).filter(key => columns.includes(key));
  const { base } = options.columns[first] || {};
  const wanted = picked.length ? picked : (own || !base ? [first] : columns.filter(key => options.columns[key].base === base));
  const several = ['bars', 'lines'].includes(show) && groups.length === 1;
  const units = [...new Set(wanted.map(key => unitOf(options.columns[key])))].slice(0, 2);
  const values = several ? wanted.filter(key => units.includes(unitOf(options.columns[key]))).slice(0, MAX_DRAWN) : wanted.slice(0, 1);
  const right = values.filter(key => unitOf(options.columns[key]) === units[1]);
  const flat = show === 'bars' && values.find(key => options.columns[key].flat && !right.includes(key));
  const line = flat && values.some(key => key !== flat && !right.includes(key)) ? flat : null;
  return {
    values: values.filter(key => key !== line),
    value: values.find(key => key !== line),
    right,
    line,
    across: columns.includes(content.across) ? content.across : main.find(key => key !== values[0]) || columns.find(key => key !== values[0]) || values[0],
  };
}

// As saved, without what's gone
export function cleanMix(content, inputs, columns) {
  const all = [...columns, ...content.steps.filter(step => step.do === 'math').map(step => step.key)];
  return {
    name: content.name.trim(),
    ...(content.comment?.trim() ? { comment: content.comment.trim() } : {}),
    inputs: inputs.map(({ key, as }) => ({ card: key, as })),
    steps: content.steps.map(step => {
      if (step.do === 'math') return { do: 'math', key: step.key, name: step.name.trim(), format: step.format, parts: step.parts.map(part => ('num' in part ? { num: Number(part.num) } : { ...part })) };
      if (step.do === 'sort') return { do: 'sort', by: step.by, direction: step.direction };
      if (step.how === 'complete') return { do: 'keep', how: 'complete' };
      if (step.how === 'top') return { do: 'keep', how: 'top', count: Number(step.count) };
      return { do: 'keep', how: step.how, column: step.column, value: Number(step.value) };
    }),
    hidden: content.hidden.filter(key => all.includes(key)),
    show: content.show,
    up: content.up.filter(key => all.includes(key)),
    across: all.includes(content.across) ? content.across : null,
  };
}
