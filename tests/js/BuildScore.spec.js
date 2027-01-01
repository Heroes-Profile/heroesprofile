import { describe, it, expect } from 'vitest';
import { scoreBuilds } from '../../resources/js/utils/buildScore.js';

const build = (ids, games, win_rate, other_share = null) => ({
    keys: { build: Object.fromEntries(['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'].map((key, index) => [key, { talent_id: ids[index] }])) },
    values: { games, win_rate, other_share },
});
const score = { weights: { win_rate: 100, games: 0, master: 0 }, trust: 100, levels: [], min_games: 10 };
const ROWS = [build([1, 1, 1, 1, 1, 1, 1], 500, 50, 10), build([1, 1, 1, 1, 1, 1, 2], 40, 70, 0), build([2, 1, 1, 1, 1, 1, 1], 100, 55, 90), build([3, 1, 1, 1, 1, 1, 1], 5, 100, 0)];
const games = rows => rows.map(row => row.values.games);

describe('Make Your Own Builds', () => {
    it('sorts by what the weights say, from 100 down to 0, without builds with too few games', () => {
        const rows = scoreBuilds(ROWS, score);
        expect(games(rows)).toEqual([40, 100, 500]);
        expect(rows[0].values.score).toBe(100);
        expect(rows[2].values.score).toBe(0);
        expect(games(scoreBuilds(ROWS, { ...score, weights: { win_rate: 0, games: 100, master: 0 } }))).toEqual([500, 100, 40]);
        expect(games(scoreBuilds(ROWS, { ...score, weights: { win_rate: 0, games: 0, master: 100 } }))[0]).toBe(100);
    });

    it('pulls builds with few games towards the average when they are trusted less', () => {
        const few = [build([1, 1, 1, 1, 1, 1, 1], 1000, 56), build([2, 1, 1, 1, 1, 1, 1], 10, 60), build([3, 1, 1, 1, 1, 1, 1], 1000, 44)];
        expect(games(scoreBuilds(few, score))[0]).toBe(10);
        expect(scoreBuilds(few, { ...score, trust: 0 })[0].values.win_rate).toBe(56);
    });

    it('shows the best of each set of talents at the picked levels', () => {
        expect(games(scoreBuilds(ROWS, { ...score, levels: [1] }))).toEqual([40, 100]);
    });

    it('leaves Master out with no Master games, and has no score with every weight at 0', () => {
        const noMaster = [build([1, 1, 1, 1, 1, 1, 1], 20, 50), build([2, 1, 1, 1, 1, 1, 1], 20, 60)];
        expect(scoreBuilds(noMaster, { ...score, weights: { win_rate: 50, games: 0, master: 50 } })[0].values.score).toBe(100);
        expect(scoreBuilds(ROWS, { ...score, weights: { win_rate: 0, games: 0, master: 0 } }).every(row => row.values.score === null)).toBe(true);
        expect(scoreBuilds([], score)).toEqual([]);
    });
});
