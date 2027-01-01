import { describe, it, expect } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import DashboardPage from '../../resources/js/components/Dashboard/DashboardPage.vue';

const ZEMILL = { battletag: 'Zemill', blizz_id: 67280, region: 1 };
const SYNCHRO = { battletag: 'Synchro', blizz_id: 6317051, region: 1 };

// The kinds of card and picker config/dashboard.php has, one of each that takes or passes something different
const cardTypes = {
    max_subjects: 5,
    pages: {},
    recipes: {},
    player_pages: {},
    global_pages: {},
    items: {
        group: {},
        note: {},
        block_hero: { outputs: ['hero'] },
        block_map: { outputs: ['map'] },
        block_player: { outputs: ['player'] },
        block_game_type: { outputs: ['game_type'] },
        block_timeframe: { outputs: ['timeframe'] },
        block_old_league: { outputs: ['game_type'], takes: ['player'], content: { storm: true } },
        block_player_top: { outputs: ['player', 'game_type', 'season', 'dates', 'page_filters'], takes: ['player', 'game_type'] },
        block_combine: { outputs: [], content: { how: 'all' } },
    },
    cards: {
        hero_win_rate: { kind: 'stat', source: 'stats', subject: 'player', group: 'hero', filters: ['game_type', 'season', 'game_map', 'role', 'friend'], selects: [{ key: 'game_type', multi: true }] },
        map_win_rate: { kind: 'stat', source: 'stats', subject: 'player', group: 'map', filters: ['game_type', 'hero'], selects: [{ key: 'game_type', multi: true }] },
        current_mmr: { kind: 'stat', subject: 'player', filters: ['game_type'], selects: [{ key: 'game_type' }] },
        global_win_rate: { kind: 'stat', global: true, subject: 'hero', filters: ['timeframe', 'game_type', 'game_map'], selects: [{ key: 'game_type', multi: true }] },
        matchups: { kind: 'stat', global: true, subject: 'hero', filters: ['timeframe', 'game_type', 'hero'] },
        talent_builder: { kind: 'talent_builder', filters: ['hero', 'timeframe', 'game_type'], selects: [{ key: 'game_type', multi: true }] },
        builds: { component: 'global-talent-builds-section', outputs: ['build'], filters: ['hero', 'timeframe', 'game_type'] },
        recipe: { kind: 'recipe', filters: ['player', 'hero', 'friend', 'game_type'], selects: [] },
    },
};

/** The page's own data and rules, without drawing its canvas. cards: { name: [type, filters or content, place] }; arrows: [from, pass, to] */
function board(cards, arrows = []) {
    const names = Object.keys(cards);
    const id = name => names.indexOf(name) + 1;
    const wrapper = shallowMount({
        ...DashboardPage, components: {}, provide: undefined, setup: undefined, created: undefined, mounted: undefined, beforeUnmount: undefined, watch: {}, template: undefined, render: () => null,
    }, {
        props: {
            cardTypes,
            filters: {},
            regionsmap: { 1: 'NA' },
            board: { id: 1, name: 'Test', home: null, spots: [] },
            cards: names.map((name, index) => {
                const [type, settings = {}, place = {}] = cards[name];
                return { id: index + 1, card_type: type, x: index * 1000, y: 0, width: 400, height: 300, scale: 100, filters: cardTypes.cards[type] ? settings : {}, content: cardTypes.cards[type] ? null : settings, ...place };
            }),
            arrows: arrows.map(([from, pass, to, side = 'right'], index) => ({ id: index + 1, pass, style: {}, source: { card_id: id(from), side }, target: { card_id: id(to), side: 'left' } })),
        },
    });
    const card = name => wrapper.vm.cardByKey(`card-${id(name)}`);
    return {
        send: (name, kind, value) => wrapper.vm.publish(card(name), kind, value),
        // What a card asks for with everything its arrows and groups bring it
        gets: name => JSON.parse(JSON.stringify(wrapper.vm.flowFilters(card(name)))),
        // What its settings show as set by a link
        linked: name => wrapper.vm.linkedKeys(card(name)),
        makes: name => wrapper.vm.combined(card(name)).items,
        offered: index => wrapper.vm.passOptions(wrapper.vm.arrowList[index]),
        problems: () => wrapper.vm.arrowProblems,
        // What a page top starts on, once the player's Hero and Team League games are known
        startsOn: (name, league) => {
            wrapper.vm.oldLeagues[`${ZEMILL.blizz_id}-${ZEMILL.region}`] = league;
            return wrapper.vm.linkedTypes(card(name));
        },
    };
}

describe('What a dashboard arrow passes', () => {
    it('gives a card the hero, map, player, game types and patch picked', () => {
        const page = board({
            hero: ['block_hero'], map: ['block_map'], player: ['block_player'], types: ['block_game_type'], patch: ['block_timeframe'],
            card: ['hero_win_rate', { players: [SYNCHRO], heroes: ['Abathur'], season: ['34'] }],
            global: ['global_win_rate', { heroes: ['Abathur'] }],
        }, [['hero', 'hero', 'card'], ['map', 'map', 'card'], ['player', 'player', 'card'], ['types', 'game_type', 'card'], ['patch', 'timeframe', 'global']]);
        page.send('hero', 'hero', 'Lúcio');
        page.send('map', 'map', 'Cursed Hollow');
        page.send('player', 'player', ZEMILL);
        page.send('types', 'game_type', ['sl', 'ar']);
        page.send('patch', 'timeframe', { timeframe_type: 'minor', timeframe: ['2.57.1.98785'] });

        // Its own season stays: nothing passes one
        expect(page.gets('card')).toEqual({ players: [ZEMILL], heroes: ['Lúcio'], game_map: 'Cursed Hollow', game_type: ['sl', 'ar'], season: ['34'] });
        expect(page.gets('global')).toEqual({ heroes: ['Abathur'], timeframe_type: 'minor', timeframe: ['2.57.1.98785'] });
    });

    it('leaves a card its own until something is picked', () => {
        const page = board({ hero: ['block_hero'], card: ['hero_win_rate', { players: [ZEMILL], heroes: ['Abathur'] }] }, [['hero', 'hero', 'card']]);
        expect(page.gets('card').heroes).toEqual(['Abathur']);
    });

    it('tells a card\'s settings what links are setting, and only once something is passed', () => {
        const page = board({ hero: ['block_hero'], patch: ['block_timeframe'], recipe: ['recipe', { game_type: ['sl'] }], global: ['global_win_rate', { heroes: ['Abathur'], timeframe_type: 'minor', timeframe: ['2.57'] }] },
            [['hero', 'hero', 'recipe'], ['hero', 'hero', 'global'], ['patch', 'timeframe', 'global']]);
        expect(page.linked('recipe')).toEqual([]);
        page.send('hero', 'hero', 'Lúcio');
        expect(page.linked('recipe')).toEqual(['hero']);
        expect(page.linked('global')).toEqual(['heroes']);
        // The latest
        page.send('patch', 'timeframe', { timeframe_type: 'minor', timeframe: [] });
        expect(page.linked('global')).toEqual(['heroes', 'timeframe']);
    });

    it('passes only what the arrow says', () => {
        const page = board({ from: ['hero_win_rate', { players: [ZEMILL], heroes: ['Lúcio'] }], card: ['map_win_rate', { players: [SYNCHRO], maps: ['Sky Temple'] }] }, [['from', 'hero', 'card']]);
        page.send('from', 'hero', 'Lúcio');
        page.send('from', 'player', ZEMILL);
        expect(page.gets('card')).toEqual({ players: [SYNCHRO], maps: ['Sky Temple'], hero: 'Lúcio' });
        expect(page.offered(0)).toEqual(['player', 'hero']);
    });

    it('gives a card for one game type the first', () => {
        const page = board({ types: ['block_game_type'], card: ['current_mmr', { players: [ZEMILL] }] }, [['types', 'game_type', 'card']]);
        page.send('types', 'game_type', ['sl', 'ar']);
        expect(page.gets('card').game_type).toBe('sl');
    });

    it('fills Matchups with the hero it is about, and a row for each it is compared with', () => {
        const page = board({ hero: ['block_hero'], one: ['block_hero'], two: ['block_hero'], card: ['matchups', { hero: 'Abathur', heroes: ['Raynor'] }] },
            [['hero', 'hero', 'card'], ['one', 'compare', 'card'], ['two', 'compare', 'card']]);
        page.send('hero', 'hero', 'Lúcio');
        page.send('one', 'hero', 'Valla');
        page.send('two', 'hero', 'Muradin');
        expect(page.gets('card')).toEqual({ hero: 'Lúcio', heroes: ['Valla', 'Muradin'] });
    });

    it('makes the player passed as a friend who the games are with, not who they are of', () => {
        const page = board({ friend: ['block_player'], card: ['hero_win_rate', { players: [ZEMILL], heroes: ['Lúcio'] }] }, [['friend', 'friend', 'card']]);
        page.send('friend', 'player', SYNCHRO);
        expect(page.gets('card')).toEqual({ players: [ZEMILL], heroes: ['Lúcio'], friend: SYNCHRO });
    });

    it('sends a build with its hero, or its hero alone, from the build the arrow is on', () => {
        const builds = [{ hero: 'Lúcio', talents: [1, 2, 3] }, { hero: 'Lúcio', talents: [4, 5, 6] }];
        const page = board({ list: ['builds', { hero: 'Lúcio' }], builder: ['talent_builder', { hero: 'Abathur' }], second: ['talent_builder', { hero: 'Abathur' }], hero: ['hero_win_rate', { players: [ZEMILL], heroes: ['Abathur'] }] },
            [['list', 'build', 'builder'], ['list', 'build', 'second', 'row-1'], ['list', 'hero', 'hero', 'row-1']]);
        page.send('list', 'build', builds[0]);
        page.send('list', 'builds', builds);
        expect(page.gets('builder')).toEqual({ hero: 'Lúcio', build: [1, 2, 3] });
        expect(page.gets('second')).toEqual({ hero: 'Lúcio', build: [4, 5, 6] });
        expect(page.gets('hero').heroes).toEqual(['Lúcio']);
    });

    it('passes every row, as many as the card has room for, and says so when there are none', () => {
        const page = board({ from: ['hero_win_rate', { players: [ZEMILL] }], card: ['global_win_rate', { heroes: ['Abathur'] }] }, [['from', 'all_hero', 'card']]);
        page.send('from', 'all_hero', ['Lúcio', 'Deckard', 'Valla', 'Muradin', 'Illidan', 'Sonya', 'Jaina']);
        const { heroes } = page.gets('card');
        expect(heroes.slice(0, 5)).toEqual(['Lúcio', 'Deckard', 'Valla', 'Muradin', 'Illidan']);
        page.send('from', 'all_hero', []);
        expect(page.gets('card').nothing).toEqual(['hero']);
    });
});

describe('What a dashboard group passes', () => {
    const around = { x: -100, y: -100, width: 6000, height: 1000 };

    it('gives its pickers to the cards in it, and to none outside', () => {
        const page = board({
            group: ['group', {}, around], hero: ['block_hero'], player: ['block_player'],
            inside: ['hero_win_rate', { players: [SYNCHRO], heroes: ['Abathur'] }],
            outside: ['hero_win_rate', { players: [SYNCHRO], heroes: ['Abathur'] }, { x: 9000 }],
        });
        page.send('hero', 'hero', 'Lúcio');
        page.send('player', 'player', ZEMILL);
        expect(page.gets('inside')).toEqual({ players: [ZEMILL], heroes: ['Lúcio'] });
        expect(page.gets('outside')).toEqual({ players: [SYNCHRO], heroes: ['Abathur'] });
    });

    it('is beaten by a smaller group, and that by the card\'s own arrow', () => {
        const page = board({
            big: ['group', {}, around], bigHero: ['block_hero', {}, { x: 0 }],
            small: ['group', {}, { x: 1900, y: -50, width: 1500, height: 800 }], smallHero: ['block_hero', {}, { x: 2000 }],
            card: ['global_win_rate', { heroes: ['Abathur'] }, { x: 2600 }],
            own: ['global_win_rate', { heroes: ['Abathur'] }, { x: 2600, y: 350 }],
            arrow: ['block_hero', {}, { x: 9000 }],
        }, [['arrow', 'hero', 'own']]);
        page.send('bigHero', 'hero', 'Lúcio');
        expect(page.gets('card').heroes).toEqual(['Lúcio']);
        page.send('smallHero', 'hero', 'Valla');
        page.send('arrow', 'hero', 'Jaina');
        expect(page.gets('card').heroes).toEqual(['Valla']);
        expect(page.gets('own').heroes).toEqual(['Jaina']);
    });

    it('gives a card with rows both its players, and one waiting for a friend the second as that', () => {
        const page = board({
            group: ['group', {}, around], me: ['block_player'], other: ['block_player'],
            rows: ['hero_win_rate', { heroes: ['Lúcio'] }], duo: ['recipe', { arrow: ['friend'] }], theirs: ['recipe', { nth: 2 }, { x: 4000 }],
        });
        page.send('me', 'player', ZEMILL);
        page.send('other', 'player', SYNCHRO);
        expect(page.gets('rows').players).toEqual([ZEMILL, SYNCHRO]);
        expect(page.gets('duo')).toMatchObject({ player: ZEMILL, friend: SYNCHRO });
        expect(page.gets('theirs').player).toEqual(SYNCHRO);
    });
});

describe('A dashboard Combine', () => {
    const lists = how => {
        const page = board({ mine: ['hero_win_rate', { players: [ZEMILL] }], global: ['global_win_rate'], both: ['block_combine', { how }], card: ['global_win_rate', { heroes: ['Abathur'] }] },
            [['mine', 'all_hero', 'both'], ['global', 'all_hero', 'both'], ['both', 'all_hero', 'card']]);
        page.send('mine', 'all_hero', ['Lúcio', 'Deckard', 'Valla']);
        return page;
    };

    it.each([
        ['all', ['Lúcio', 'Valla']],
        ['any', ['Lúcio', 'Deckard', 'Valla', 'Jaina']],
        ['first', ['Deckard']],
    ])('%s of its lists', (how, expected) => {
        const page = lists(how);
        // One list isn't in yet
        expect(page.makes('both')).toBe(null);
        page.send('global', 'all_hero', ['Valla', 'Jaina', 'Lúcio']);
        expect(page.makes('both')).toEqual(expected);
        page.send('both', 'all_hero', page.makes('both'));
        expect(page.gets('card').heroes).toEqual(expected);
    });
});

describe('A Starting League card', () => {
    const top = { player: ZEMILL, game_type: null };
    const around = { x: -100, y: -100, width: 6000, height: 1000 };
    const hl = { game_type: 'hl', games: { hl: 1073, tl: 70 } };

    it('starts a page top on Storm League and the older league, by arrows both ways without a circle', () => {
        const page = board({ top: ['block_player_top', top], league: ['block_old_league', { storm: true }] }, [['top', 'group', 'league'], ['league', 'game_type', 'top']]);
        page.send('top', 'player', ZEMILL);
        expect(page.problems()).toEqual({});
        expect(page.startsOn('top', hl)).toEqual({ ready: true, types: ['sl', 'hl'] });
        expect(page.startsOn('top', { game_type: null, games: {} })).toEqual({ ready: true, types: ['sl'] });
    });

    it('does the same in a group with it, where the cards go by the types picked at the top', () => {
        const page = board({ group: ['group', {}, around], league: ['block_old_league', { storm: false }], top: ['block_player_top', top], card: ['hero_win_rate', { heroes: ['Lúcio'] }] });
        page.send('top', 'player', ZEMILL);
        page.send('league', 'game_type', ['hl']);
        page.send('top', 'game_type', ['ar']);
        expect(page.startsOn('top', hl)).toEqual({ ready: true, types: ['hl'] });
        expect(page.gets('card').game_type).toEqual(['ar']);
        expect(page.problems()).toEqual({});
    });
});
