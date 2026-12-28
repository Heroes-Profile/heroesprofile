// The level each talent tier unlocks at. Talent data stays keyed by tier (1, 4, 7 ... 20); only the shown level changes.
export const TALENT_TIERS = [1, 4, 7, 10, 13, 16, 20];

// Chromie gets her talents two levels early (level 1 stays 1)
const HERO_LEVELS = {
  Chromie: [1, 2, 5, 8, 11, 14, 18],
};

// hero: a hero object with name, or the hero's name
export function talentLevels(hero) {
  const name = typeof hero === 'string' ? hero : hero?.name;
  return HERO_LEVELS[name] || TALENT_TIERS;
}

export function talentLevel(hero, tier) {
  const index = TALENT_TIERS.indexOf(Number(tier));
  return index === -1 ? tier : talentLevels(hero)[index];
}
