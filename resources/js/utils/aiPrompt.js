// The text "Copy AI prompt" gives: how the dashboard works (config/dashboard_guide.php), what there is to add, and the board
// its instructions are about, or a new board's question. Names as they're shown to the user. Never whose games a card shows: it's pasted into another company's site.
import { everyKind, KIND_NAMES } from './arrowPasses';
import { columnTitle, recipeLines, withMath } from './recipes';

// Above this many, only the cards the instructions are about and what's joined to them
const MAX_CARDS = 60;
// Looks, not data
const DRAWINGS = ['note', 'text', 'shape', 'pin', 'background', 'spacer', 'group'];

// Compared with another player, without who
const nameless = recipe => (recipe.compare?.player ? { ...recipe, compare: { ...recipe.compare, player: { ...recipe.compare.player, battletag: '' } } } : recipe);

const list = (title, lines) => (lines.length ? `## ${title}\n${lines.join('\n')}` : '');

// takes, passes: what a card type can use and pass on, as kinds
export function catalogLines(t, cardTypes, takes, passes) {
  const kinds = names => names.map(kind => t(KIND_NAMES[kind])).join(', ');
  const panels = {};
  const types = [...Object.entries(cardTypes.cards), ...Object.entries(cardTypes.items)].filter(([key, type]) => type.title && cardTypes.pages[type.page] && (key === 'group' || !DRAWINGS.includes(key)));
  types.forEach(([, type]) => {
    const page = cardTypes.pages[type.page];
    const where = [cardTypes.groups[page.group], page.name, type.panel].filter(Boolean).map(name => t(name)).join(' > ');
    const can = [takes(type).length ? `takes ${kinds(takes(type))}` : '', passes(type).length ? `passes ${kinds(passes(type))}` : ''].filter(Boolean).join('; ');
    const same = ((panels[where] ||= {})[can] ||= []);
    same.push(t(type.title) + (type.description ? ` (${t(type.description).replace(/\.$/, '')})` : ''));
  });
  return Object.entries(panels).map(([where, sets]) => `- ${where}: ${Object.entries(sets).map(([can, titles]) => titles.join(', ') + (can ? ` [${can}]` : '')).join('; ')}`);
}

// Ready-made workflows, which are added whole
export function blueprintLines(t, cardTypes) {
  return Object.values(cardTypes.blueprints || {}).map(({ title, description, page, panel, asks = [] }) => {
    const where = [cardTypes.groups[cardTypes.pages[page]?.group], cardTypes.pages[page]?.name, panel].filter(Boolean).map(name => t(name)).join(' > ');
    return `- ${where}: ${t(title)}${description ? ` (${t(description).replace(/\.$/, '')})` : ''}${asks.length ? ` [asks for a ${asks.join(' and a ')}]` : ''}`;
  });
}

export function recipeOptionLines(t, options) {
  // Some have a comma in their name
  const named = entries => entries.map(([, { title }]) => t(title)).join(' | ');
  const groups = Object.entries(options.groups);
  const columns = Object.entries(options.columns);
  // A stat's median and the like are named once, not for each stat
  const first = columns.filter(([, { stat }], index) => !stat || columns.findIndex(([, other]) => other.stat === stat) === index);
  return [
    `- ${t('Group by')} (up to ${options.max_groups}): ${named(groups.filter(([, { player, teams }]) => !player && !teams))}`,
    `- ${t('Group by')}, one player's games only: ${named(groups.filter(([, { player }]) => player))}`,
    `- ${t('Group by')}, everyone's games only: ${named(groups.filter(([, { teams }]) => teams))}`,
    `- ${t('Work out')} (up to ${options.max_columns}): ${named(first.filter(([, { player }]) => !player))}`,
    `- ${t('Work out')}, one player's games only: ${named(first.filter(([, { player }]) => player))}`,
    '- The game stats (kills, damage, healing...) are averages. Each can also be worked out as the median, top 10% or best game.',
    ...Object.values(options.only).map(only => `- ${t('Only in')}: ${t(only.title)}${only.values ? ` (${only.values.map(({ name }) => t(name)).join(' | ')})` : ''}`),
    `- Limits: ${options.max_steps} steps, ${options.max_only} ${t('Only in')}, ${options.max_math} ${t('Calculate')}, ${options.max_rows} rows. ${t('Minimum games')}: ${options.min_games.global.default} to start and ${options.min_games.global.lowest} at the lowest for everyone's games, ${options.min_games.player.default} and ${options.min_games.player.lowest} for one player's.`,
  ];
}

// vm: for the names of heroes and maps. titleOf(card), groupsOf(card): its title and the groups it's in, the smallest first
export function boardLines(vm, { cards, arrows, panel, cardTypes, titleOf, groupsOf }) {
  const t = vm.$t;
  const about = new Set([...panel.cards, ...panel.steps.flatMap(step => step.cards)]);
  const near = new Set([...about, ...arrows.filter(({ source, target }) => about.has(source.key) || about.has(target.key)).flatMap(({ source, target }) => [source.key, target.key])]);
  const shown = cards.filter(card => !DRAWINGS.includes(card.card_type) || (card.card_type === 'group' && near.has(card.key)))
    .filter((card, index, all) => all.length <= MAX_CARDS || near.has(card.key)).slice(0, MAX_CARDS);
  const numbers = new Map(shown.map((card, index) => [card.key, index + 1]));
  const named = key => `[${numbers.get(key)}] ${titleOf(shown[numbers.get(key) - 1])}`;
  const groupName = group => group.content?.text || t('Group');

  return {
    steps: panel.steps.map((step, index) => `${index + 1}. ${step.text}`),
    cards: shown.flatMap(card => {
      const type = cardTypes.cards[card.card_type] || cardTypes.items[card.card_type];
      const title = titleOf(card);
      const inside = groupsOf(card).map(groupName);
      const recipe = type?.kind === 'recipe' && card.filters?.recipe && nameless(card.filters.recipe);
      return [
        `[${numbers.get(card.key)}] ${title}${type && t(type.title) !== title ? ` (${t(type.title)})` : ''}${inside.length ? `, in the group ${inside.map(name => `"${name}"`).join(' inside ')}` : ''}`,
        ...(recipe ? [...(recipe.comment ? [`   ${t('Comment')}: ${recipe.comment}`] : []), `   ${recipeLines(vm, cardTypes.recipes, recipe, (type.filters || []).includes('player')).join('; ')}`, `   ${t('Show as')}: ${recipe.show}${recipe.value ? `, ${[recipe.value, ...(recipe.values || []).filter(key => key !== recipe.value)].map(key => columnTitle(t, withMath(cardTypes.recipes, recipe.steps), key, recipe.compare)).join(', ')}` : ''}`] : []),
      ];
    }),
    arrows: arrows.filter(({ pass, source, target }) => pass && pass !== 'none' && numbers.has(source.key) && numbers.has(target.key)).map(({ pass, source, target }) => {
      const every = everyKind(pass);
      return `- ${named(source.key)} → ${named(target.key)}: ${every ? `every ${t(KIND_NAMES[every])}` : t(KIND_NAMES[pass] || 'All it uses')}`;
    }),
  };
}

// Without a panel, it's for a new board
export function aiPrompt(vm, { guide, boardName, takes, passes, ...board }) {
  const t = vm.$t;
  const words = text => text.replace(/\[\[(.+?)\]\]/g, (_, label) => `"${t(label)}"`);
  const filled = board.panel && boardLines(vm, board);
  return [
    guide.intro.map(words).join('\n'),
    '# How the dashboard works',
    ...Object.entries(guide.sections).map(([title, lines]) => list(title, lines.map(words))),
    list('Recipe options', recipeOptionLines(t, board.cardTypes.recipes)),
    list('Every card I can add (where it is in the list: cards [what they take and pass])', catalogLines(t, board.cardTypes, takes, passes)),
    ...(filled ? [
      `# The board I'm looking at: ${boardName}`,
      list('Its instructions', filled.steps),
      list('Its cards', filled.cards),
      list('Its arrows (from → to: what it passes)', filled.arrows),
      '# What I want',
      'Help me change this board, or build my own like it, so that it shows: ',
    ] : [
      list('Ready-made workflows I can add whole and then change', blueprintLines(t, board.cardTypes)),
      `# My board\n${guide.new_board.map(words).join('\n')}`,
      '# What I want',
      'Help me build a board that answers this question: ',
    ]),
  ].filter(Boolean).join('\n\n');
}
