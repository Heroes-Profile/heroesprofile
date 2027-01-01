import { describe, it, expect } from 'vitest';
import { compareName, gameTimes } from '../../resources/js/utils/recipes.js';

const t = (text) => text;
const ranks = (league_tier, more = {}) => compareName(t, { who: 'everyone', filters: { league_tier, ...more } });

describe('who a recipe compares with', () => {
    it('names three or more ranks in a row as a range', () => {
        const names = [1, 2, 3, 4, 5, 6].map(tier => ranks([tier]));
        expect(ranks([1, 2, 3, 4, 5])).toBe(`${names[0]} – ${names[4]}`);
        expect(ranks([3, 1, 2])).toBe(`${names[0]} – ${names[2]}`);
        expect(ranks([1, 2])).toBe(`${names[0]}, ${names[1]}`);
        expect(ranks([1, 2, 6])).toBe(`${names[0]}, ${names[1]}, ${names[5]}`);
    });

    it('goes by the ranks only when they are all that is picked', () => {
        expect(ranks([6], { game_map: ['Infernal Shrines'] })).toBe('Everyone');
        expect(compareName(t, { who: 'player', player: { battletag: 'Synchro' } })).toBe('Synchro');
        expect(compareName(t, { who: 'same' })).toBe('Other games');
    });
});

describe('the dates of games in the order they were uploaded', () => {
    it('keeps games in order as they are', () => {
        expect(gameTimes([1, 2, 3, 4])).toEqual([1, 2, 3, 4]);
    });

    it('never goes back in time for a game uploaded late', () => {
        const times = gameTimes([10, 20, 5, 30, 40]);
        expect(times).toHaveLength(5);
        expect([times[0], times[1], times[3], times[4]]).toEqual([10, 20, 30, 40]);
        expect(times[2]).toBeGreaterThanOrEqual(20);
        expect(times[2]).toBeLessThanOrEqual(30);
    });

    it('sorts them when most were uploaded newest first', () => {
        expect(gameTimes([50, 40, 30, 20, 10])).toEqual([10, 20, 30, 40, 50]);
    });
});
