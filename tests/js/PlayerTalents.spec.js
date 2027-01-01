import { describe, it, expect, vi } from 'vitest';
import PlayerTalents from '../../resources/js/components/Player/PlayerTalents.vue';

const current = { sort: 1, games_played: 5, talentInfo: { status: 'playable' } };
const removed = { sort: 2, games_played: 3, talentInfo: { status: 'removed' } };

// The page's own getData and computed, without drawing the page
async function shown(talentData, { esport, showOldTalents }) {
    const answer = { data: { talentData, buildData: [], filters: {} } };
    const page = { ...PlayerTalents.data(), esport, showOldTalents, selectedHero: { name: 'Deckard' }, league: { api: '/api/v1/esports/ngs/player' }, ngsParams: params => params, $loadError: error => { throw error; }, $axios: { CancelToken: { source: () => ({ token: null, cancel() {} }) }, post: vi.fn(() => Promise.resolve(answer)) }, pageAsk: vi.fn(() => Promise.resolve(answer)) };
    await PlayerTalents.methods.getData.call(page);
    return PlayerTalents.computed.shownTalentDetailData.call(page);
}

describe('Player Talents', () => {
    it.each([['a player', undefined, [current, removed]], ['an esports player', 'NGS', { 11: current, 12: removed }]])('lists the talents of %s, old ones only when asked for', async (_, esport, talents) => {
        expect(await shown({ 1: talents }, { esport, showOldTalents: false })).toEqual({ 1: [current] });
        expect(await shown({ 1: talents }, { esport, showOldTalents: true })).toEqual({ 1: [current, removed] });
    });
});
