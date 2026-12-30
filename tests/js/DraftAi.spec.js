import { describe, it, expect } from 'vitest';
import fs from 'fs';
import { tierFromRankNames, TIER_RANKS, isModelMap } from '../../resources/js/draft-ai/options';
import { HEROES, MAPS } from '../../resources/js/draft-ai/encoding';
import { DRAFT_SEQUENCE } from '../../resources/js/draft-ai/types';

// The Drafter's search matches heroes and maps by name, so a renamed hero would silently drop out of its suggestions
function seededNames(file, column) {
    const source = fs.readFileSync(file, 'utf8');
    return [...source.matchAll(/^\s*\[('(?:[^'\\]|\\.)*'(?:,\s*'(?:[^'\\]|\\.)*')*)\],?$/gm)]
        .map(([, row]) => [...row.matchAll(/'((?:[^'\\]|\\.)*)'/g)].map(([, value]) => value.replace(/\\'/g, "'")))
        .map(values => values[column]);
}

describe('Drafter AI', () => {
    it('knows every hero Heroes Profile has', () => {
        const heroes = seededNames('database/seeders/HeroesSeeder.php', 1).filter(Boolean);
        expect(heroes.length).toBeGreaterThan(80);
        // Heroes released after the models were trained can be picked but aren't suggested; none are missing today
        expect(heroes.filter(name => !HEROES.includes(name))).toEqual([]);
    });

    it('knows every ranked map', () => {
        const maps = seededNames('database/seeders/MapsSeeder.php', 1);
        for (const map of MAPS) {
            expect(maps).toContain(map);
        }
        expect(isModelMap('Cursed Hollow')).toBe(true);
        expect(isModelMap('Silver City')).toBe(false);
        expect(isModelMap(null)).toBe(false);
    });

    it('maps Heroes Profile ranks to the models\' tiers', () => {
        expect(tierFromRankNames(null)).toBe('mid');
        expect(tierFromRankNames([])).toBe('mid');
        expect(tierFromRankNames(['nonsense'])).toBe('mid');
        expect(tierFromRankNames(['Bronze'])).toBe('low');
        expect(tierFromRankNames(['wood', 'silver'])).toBe('low');
        expect(tierFromRankNames(['Gold', 'Platinum'])).toBe('mid');
        expect(tierFromRankNames(['diamond', 'MASTER'])).toBe('high');
        expect(tierFromRankNames(['Platinum', 'Diamond', 'Master'])).toBe('high');
        // A tie goes to the higher tier
        expect(tierFromRankNames(['Silver', 'Diamond'])).toBe('high');
        // What the page writes into the address reads back as the same tier
        for (const [tier, ranks] of Object.entries(TIER_RANKS)) {
            expect(tierFromRankNames(ranks)).toBe(tier);
        }
    });

    it('uses the Drafter\'s ban and pick order', () => {
        // Both drafters' PICK_ORDER_TEAM1_FIRST, with team1 as the first-pick team (A)
        for (const file of ['Drafter.vue', 'DrafterAi.vue']) {
            const drafter = fs.readFileSync('resources/js/components/Drafter/' + file, 'utf8');
            const order = drafter.match(/const PICK_ORDER_TEAM1_FIRST = \[([\s\S]*?)\];/)[1].match(/'team[12]-(?:ban|pick)\d'/g);
            const fromDrafter = order.map(slot => (slot.includes('team1') ? 'A' : 'B') + (slot.includes('ban') ? 'ban' : 'pick'));
            expect(DRAFT_SEQUENCE.map(step => step.team + step.type)).toEqual(fromDrafter);
        }
    });
});
