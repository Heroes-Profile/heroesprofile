import { TALENT_TIERS } from './talentLevels';

// The seven talents' keys in a build from the server, in tier order
export const LEVEL_KEYS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

// On each level with nothing picked, the talent with the most games: [{ level, talent }]
export function mostPlayedTalents(data, picks) {
  return TALENT_TIERS.filter(level => picks[level] == null).map(level => {
    const talents = Object.values(data?.[String(level)] || {}).filter(talent => talent.games_played);
    const talent = talents.sort((a, b) => b.games_played - a.games_played)[0];
    return talent ? { level, talent } : null;
  }).filter(Boolean);
}

// Full level 20 builds among the loaded paths, most played first, as the builds table wants them
export function fullBuilds(data, paths, hero) {
  if (!paths || !data) {
    return [];
  }
  const talents = {};
  Object.values(data).forEach(level => Object.values(level).forEach(talent => { talents[talent.talent_id] = talent; }));
  // Paths with a talent no longer in the game are left out, there's nothing to draw for it
  return paths
    .filter(path => path.talents.length === 7 && path.talents.every(id => talents[id]))
    .sort((a, b) => b.games_played - a.games_played)
    .map(path => ({
      ...Object.fromEntries(LEVEL_KEYS.map((key, index) => [key, talents[path.talents[index]]])),
      hero,
      games_played: path.games_played,
      win_rate: path.win_rate,
    }));
}

// A build as a dashboard card passes it on: its hero and talents ({ level: talent_id }), and the game type and
// timeframes it's from. No timeframes is the latest
export function passedBuild(hero, talents, { game_type: gameType, timeframe, timeframe_type: timeframeType }) {
  return {
    hero: hero || null,
    talents,
    gameType: gameType?.length ? [gameType].flat() : null,
    timeframe: { timeframe: timeframe || [], ...(timeframe?.length && timeframeType ? { timeframe_type: timeframeType } : {}) },
  };
}
