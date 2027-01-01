import { describe, it, expect, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import DashboardStatCard from '../../resources/js/components/Dashboard/DashboardStatCard.vue';

const ZEMILL = { battletag: 'Zemill', blizz_id: 67280, region: 1 };
const SYNCHRO = { battletag: 'Synchro', blizz_id: 6317051, region: 1 };
const HERO_WIN_RATE = { kind: 'stat', source: 'stats', group: 'hero', subject: 'player', value: 'win_rate', format: 'percent', title: 'Win Rate', panel: 'Heroes' };

function mountCard(cardType, filters, { stats = vi.fn(), fetch = vi.fn(), passing = false } = {}) {
    const published = {};
    // Plain, as the board works a card's filters out afresh: the card's own rows are then Vue's copies of what's in them
    const card = { key: 'card-1', filters };
    const wrapper = shallowMount(DashboardStatCard, {
        props: { card, cardType },
        global: {
            mocks: { $heroName: name => name, $mapName: name => name, $winRateColor: () => 'teal', $loadError: () => ({ message: 'This card could not load.' }) },
            stubs: { 'panel-box': { template: '<div><slot /></div>' }, 'stat-bar': { props: ['value'], template: '<b>{{ value }}%</b>' }, 'region-tag': true, 'dashboard-skeleton': { template: '<i class="skeleton" />' } },
            provide: {
                dashboardFetch: fetch,
                dashboardStats: stats,
                regionsmap: { 1: 'NA' },
                dashboardPageDefaults: { timeframe_type: 'minor', timeframe: ['2.57.1.98858'] },
                dashboardCanvas: {
                    editing: false,
                    hasOutbound: () => passing,
                    outputOf: (key, kind) => published[kind] ?? null,
                    publish: (from, kind, value) => { published[kind] = value; },
                },
            },
        },
    });
    return { wrapper, published };
}

// What each row says, top to bottom
const shown = wrapper => wrapper.findAll('.flex.items-center.gap-4').map(row => [...row.element.children].map(part => part.textContent.trim()).filter(Boolean).join(' '));

describe('A dashboard stat card', () => {
    it('shows each hero its own number, best first', async () => {
        const stats = vi.fn(() => Promise.resolve({ Deckard: { win_rate: 48.5 }, 'Lúcio': { win_rate: 61.9 } }));
        const { wrapper } = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Deckard', 'Lúcio'] }, { stats });
        expect(wrapper.find('.skeleton').exists()).toBe(true);
        await flushPromises();

        expect(shown(wrapper)).toEqual(['Lúcio 61.90%', 'Deckard 48.50%']);
        expect(stats).toHaveBeenCalledWith(expect.objectContaining({ blizz_id: 67280, region: 1, group: 'hero', keys: ['Deckard', 'Lúcio'], stats: ['win_rate'] }));
    });

    it('gives two players their own numbers', async () => {
        const stats = vi.fn(ask => Promise.resolve({ 'Lúcio': { win_rate: ask.blizz_id === ZEMILL.blizz_id ? 61.9 : 50 } }));
        const { wrapper } = mountCard(HERO_WIN_RATE, { players: [SYNCHRO, ZEMILL], heroes: ['Lúcio'] }, { stats });
        await flushPromises();

        expect(shown(wrapper)).toEqual(['Zemill 61.90%', 'Synchro 50.00%']);
    });

    it('says a hero with no games has no data, not 0', async () => {
        const { wrapper } = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Deckard', 'Lúcio'] }, { stats: () => Promise.resolve({ 'Lúcio': { win_rate: 61.9 } }) });
        await flushPromises();

        expect(shown(wrapper)).toEqual(['Lúcio 61.90%', 'Deckard No data']);
    });

    it('says why when it could not load', async () => {
        const failed = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Lúcio'] }, { stats: () => Promise.reject(new Error('500')) });
        const hidden = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Lúcio'] }, { stats: () => Promise.resolve({ error: 'private' }) });
        await flushPromises();

        expect(shown(failed.wrapper)).toEqual(['Zemill This card could not load.']);
        expect(shown(hidden.wrapper)).toEqual(['Zemill Private profile']);
    });

    it('drops an older answer that comes in after a newer pick', async () => {
        const answers = [];
        const stats = () => new Promise(resolve => { answers.push(resolve); });
        const { wrapper } = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Deckard'] }, { stats });
        await wrapper.setProps({ card: { key: 'card-1', filters: { players: [ZEMILL], heroes: ['Lúcio'] } } });
        await flushPromises();
        answers[1]({ 'Lúcio': { win_rate: 61.9 } });
        answers[0]({ Deckard: { win_rate: 48.5 } });
        await flushPromises();

        expect(wrapper.text()).toContain('61.90%');
        expect(wrapper.text()).not.toContain('48.50%');
    });

    it('picks each hero out of an answer with all of them', async () => {
        const fetch = vi.fn(() => Promise.resolve({ data: [{ name: 'Abathur', pick_rate: 5 }, { name: 'Lúcio', pick_rate: 50.4 }] }));
        const type = { kind: 'stat', global: true, subject: 'hero', endpoint: '/api/v1/global/hero', rows: 'data', row_key: 'name', value: 'pick_rate', format: 'percent', title: 'Pick Rate', panel: 'Hero Stats' };
        const { wrapper } = mountCard(type, { heroes: ['Lúcio'], game_type: ['sl'] }, { fetch });
        await flushPromises();

        expect(shown(wrapper)).toEqual(['Lúcio 50.40%']);
        // The latest patch, unless one is picked
        expect(fetch).toHaveBeenCalledWith('/api/v1/global/hero', { timeframe_type: 'minor', timeframe: ['2.57.1.98858'], game_type: ['sl'] });
    });

    it('asks once for each player and reads a value deep in the answer', async () => {
        const fetch = vi.fn((endpoint, params) => Promise.resolve({ tableData: [{ mmr: params.blizz_id === ZEMILL.blizz_id ? 2790 : 2500 }] }));
        const type = { kind: 'stat', subject: 'player', endpoint: '/api/v2/player/mmr', params: { type: 'Player' }, value: 'tableData.0.mmr', format: 'number', title: 'Current MMR', panel: 'Current MMR' };
        const { wrapper } = mountCard(type, { players: [SYNCHRO, ZEMILL], game_type: 'sl' }, { fetch });
        await flushPromises();

        expect(shown(wrapper).map(text => text.replace(/\D+/, ''))).toEqual(['2,790', '2,500']);
        expect(fetch).toHaveBeenCalledWith('/api/v2/player/mmr', { type: 'Player', game_type: 'sl', ...ZEMILL });
    });

    it('passes on the row clicked, and all of them in the order shown', async () => {
        const stats = () => Promise.resolve({ Deckard: { win_rate: 48.5 }, 'Lúcio': { win_rate: 61.9 } });
        const { wrapper, published } = mountCard(HERO_WIN_RATE, { players: [ZEMILL], heroes: ['Deckard', 'Lúcio'] }, { stats, passing: true });
        await flushPromises();
        expect(published.all_hero).toEqual(['Lúcio', 'Deckard']);

        await wrapper.findAll('.flex.items-center.gap-4')[1].trigger('click');
        expect(published.hero).toBe('Deckard');
        expect(published.player).toEqual(ZEMILL);
    });
});
