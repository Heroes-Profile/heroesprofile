import { describe, it, expect, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import DashboardProfilePanel from '../../resources/js/components/Dashboard/DashboardProfilePanel.vue';

const ZEMILL = { battletag: 'Zemill', blizz_id: 67280, region: 1 };
const SYNCHRO = { battletag: 'Synchro', blizz_id: 6317051, region: 1 };

// Storm League Rank loads itself once, when it's put on the page
function mountRank(filters) {
    const loaded = [];
    const wrapper = shallowMount(DashboardProfilePanel, {
        props: { card: { key: 'card-1', filters: { players: [ZEMILL], ...filters } }, cardType: { section: 'sl_rank', title: 'Storm League Rank', panel: 'Profile' } },
        global: {
            stubs: {
                'panel-box': { template: '<div><slot /></div>' },
                'player-real-rank': { props: ['blizzid'], mounted() { loaded.push(this.blizzid); }, template: '<i />' },
            },
            provide: { dashboardFetch: vi.fn(() => Promise.resolve(null)), dashboardPageDefaults: {}, regionsmap: { 1: 'NA' } },
        },
    });
    return { wrapper, loaded };
}

describe('A Storm League Rank card', () => {
    it.each([['with a title bar', {}], ['without one', { bare: true }]])('loads again for another player, %s', async (name, filters) => {
        const { wrapper, loaded } = mountRank(filters);
        await flushPromises();
        expect(loaded).toEqual([ZEMILL.blizz_id]);

        await wrapper.setProps({ card: { key: 'card-1', filters: { players: [SYNCHRO], ...filters } } });
        await flushPromises();
        expect(loaded).toEqual([ZEMILL.blizz_id, SYNCHRO.blizz_id]);
    });
});
