import { describe, it, expect } from 'vitest';
import { aiPrompt } from '../../resources/js/utils/aiPrompt.js';

const vm = {
    $t: (text, replace = {}) => Object.entries(replace).reduce((out, [key, value]) => out.replace(':' + key, value), String(text)),
    dashboardFilters: {},
};
const recipes = {
    groups: { hero: { title: 'Hero' }, map: { title: 'Map' }, game: { title: 'Each Game', player: true } },
    columns: { games: { title: 'Games' }, win_rate: { title: 'Win Rate' }, avg_kills: { title: 'Kills', stat: 'kills' }, median_kills: { title: 'Kills (Median)', stat: 'kills' } },
    compared: { games: [], win_rate: ['other_win_rate', 'diff_win_rate'] },
    only: { party_size: { title: 'Party Size', values: [{ code: 1, name: 'Solo' }] } },
    min_games: { global: { default: 50, lowest: 10 }, player: { default: 5, lowest: 1 } },
    compare_filters: { everyone: [], player: [], same: [] },
    max_groups: 2, max_steps: 10, max_columns: 10, max_only: 4, max_math: 3, max_rows: 200,
};
const cardTypes = {
    groups: { player: 'Player', workflows: 'Workflows' },
    pages: { profile: { name: 'Profile', group: 'player' }, pickers: { name: 'Pickers', group: 'workflows' } },
    items: { block_hero: { title: 'Hero Picker', page: 'pickers', outputs: ['hero'] }, note: { title: 'Sticky note', page: 'pickers' }, group: { title: 'Group', page: 'pickers' } },
    cards: { recipe: { kind: 'recipe', title: 'Player Recipe', page: 'profile', panel: 'Recipes', filters: ['player', 'hero'] } },
    recipes,
};
const recipe = {
    name: 'My Maps', comment: 'Only ranked games.', show: 'table', min_games: 3,
    steps: [{ do: 'group', by: ['map'] }, { do: 'work_out', columns: ['win_rate'] }, { do: 'sort', by: 'win_rate', direction: 'desc' }],
    compare: { who: 'player', player: { battletag: 'Somebody', blizz_id: 5, region: 1 }, filters: {} },
};
const cards = [
    { key: 'card-1', card_type: 'block_hero', content: { hero: 'Jaina' } },
    { key: 'card-2', card_type: 'recipe', filters: { player: { battletag: 'Zemill', blizz_id: 1, region: 1 }, recipe } },
    { key: 'card-3', card_type: 'note', content: { text: 'A note' } },
];
const arrow = (from, to, pass) => ({ source: { key: from }, target: { key: to }, pass });

const prompt = (more = {}) => aiPrompt(vm, {
    guide: { intro: ['Help me.'], sections: { Cards: ['Click [[Customize]].'] } },
    boardName: 'Maps', cardTypes, cards,
    arrows: [arrow('card-1', 'card-2', 'hero'), arrow('card-3', 'card-2', null)],
    panel: { cards: ['card-2'], steps: [{ text: 'Pick a hero.', cards: ['card-1'] }] },
    takes: type => (type.kind === 'recipe' ? ['hero', 'player'] : []),
    passes: type => type.outputs || [],
    titleOf: card => card.filters?.recipe?.name || cardTypes.items[card.card_type].title,
    groupsOf: () => [],
    ...more,
});

describe('the prompt for an AI chat', () => {
    it('has the guide, what can be added, and the recipe options', () => {
        const text = prompt();
        expect(text).toContain('Click "Customize".');
        expect(text).toContain('- Player > Profile > Recipes: Player Recipe [takes Hero, Player]');
        expect(text).toContain('- Workflows > Pickers: Hero Picker [passes Hero]');
        expect(text).not.toContain('Sticky note');
        // A stat once, not its median too
        expect(text).toContain('Win Rate | Kills\n');
    });

    it('has the board: its steps, cards, recipes and arrows', () => {
        const text = prompt();
        expect(text).toContain('1. Pick a hero.');
        expect(text).toContain('[2] My Maps (Player Recipe)');
        expect(text).toContain('Comment: Only ranked games.');
        expect(text).toMatch(/At least 3 games; Compare with Another player; Group by Map; Work out Win Rate; Sort by Win Rate, high first/);
        expect(text).toContain('- [1] Hero Picker → [2] My Maps: Hero');
        expect(text).not.toContain('A note');
    });

    it('never says whose games they are', () => {
        expect(prompt()).not.toMatch(/Zemill|Somebody/);
    });

    it('keeps to the cards it is about on a big board', () => {
        const many = Array.from({ length: 80 }, (_, index) => ({ key: `card-${index + 10}`, card_type: 'block_hero', content: {} }));
        const text = prompt({ cards: [...cards, ...many] });
        expect(text).toContain('[2] My Maps');
        expect(text).not.toContain('[3]');
    });

    it('starts a new board from a question', () => {
        const text = prompt({
            panel: undefined, cards: [], arrows: [],
            guide: { intro: ['Help me.'], sections: {}, new_board: ['It is empty. Click [[Customize]].'] },
            cardTypes: { ...cardTypes, blueprints: { lab: { title: 'Build Lab', description: 'Builds side by side.', asks: ['hero'], page: 'pickers', panel: 'Examples' } } },
        });
        expect(text).toContain('- Workflows > Pickers > Examples: Build Lab (Builds side by side) [asks for a hero]');
        expect(text).toContain('# My board\nIt is empty. Click "Customize".');
        expect(text).toContain('Player Recipe');
        expect(text).not.toContain('The board I\'m looking at');
        expect(text).toMatch(/answers this question: $/);
    });
});
