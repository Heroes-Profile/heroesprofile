import { describe, it, expect } from 'vitest';
import { pathsThrough, pathsTotal, stepDifferences, talentsWithGames } from '../../resources/js/utils/talentPaths.js';

const path = (talents, games_played, win_rate) => ({ talents, games_played, win_rate });
const PATHS = [path([11, 41, 71, 101, 131, 161, 201], 60, 50), path([11, 42, 71, 101, 131, 161, 201], 20, 75), path([12, 41, 72, 101, 131, 161, 201], 20, 25)];

describe('Talent Paths', () => {
    it('keeps the paths through every picked talent', () => {
        expect(pathsThrough(PATHS, {})).toHaveLength(3);
        expect(pathsThrough(PATHS, { 1: 11 })).toEqual([PATHS[0], PATHS[1]]);
        expect(pathsThrough(PATHS, { 1: 11, 4: 42 })).toEqual([PATHS[1]]);
        expect(pathsThrough(PATHS, { 1: 12, 4: 42 })).toEqual([]);
    });

    it('can still change the pick on a level, but not to one without games beside the others', () => {
        const found = talentsWithGames(PATHS, { 1: 11 });
        expect([11, 12, 41, 42, 71].every(id => found.has(id))).toBe(true);
        expect(found.has(72)).toBe(false);
    });

    it('adds up their games and wins', () => {
        expect(pathsTotal(PATHS)).toEqual({ games: 100, win_rate: 50 });
        expect(pathsTotal([])).toBeNull();
    });

    it('says how much more often a group takes each step', () => {
        const steps = Object.fromEntries(stepDifferences(PATHS, [path([12, 41, 72, 101, 131, 161, 201], 10, 50)]).map(step => [step.key, step]));
        expect(steps['11-41']).toMatchObject({ everyone: 60, share: 0, difference: -60 });
        expect(steps['12-41']).toMatchObject({ everyone: 20, share: 100, difference: 80 });
        expect(stepDifferences(PATHS, PATHS, 50).every(step => step.everyone >= 50)).toBe(true);
    });
});
