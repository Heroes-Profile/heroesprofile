import { TALENT_TIERS } from './talentLevels';

// Paths are the Talent Builder's: { talents: [talent_id, ...] in tier order, games_played, win_rate }

const goesThrough = (path, picks, except) => TALENT_TIERS.every((level, tier) => level === except || picks[level] == null || path.talents[tier] === picks[level]);

export function pathsThrough(paths, picks) {
  return paths.filter(path => goesThrough(path, picks));
}

// The talents that can be picked with the ones on the other levels, as a Set of ids
export function talentsWithGames(paths, picks) {
  const found = new Set();
  TALENT_TIERS.forEach((level, tier) => paths.forEach(path => {
    if (path.talents[tier] != null && goesThrough(path, picks, level)) {
      found.add(path.talents[tier]);
    }
  }));
  return found;
}

// Games and win rate of all of them together; null with no games
export function pathsTotal(paths) {
  const games = paths.reduce((sum, path) => sum + path.games_played, 0);
  const wins = paths.reduce((sum, path) => sum + Math.round(path.games_played * path.win_rate / 100), 0);
  return games ? { games, win_rate: wins / games * 100 } : null;
}

// Each step from a talent to one on the next level, with its share of the games that take a talent there
function steps(paths) {
  const found = {};
  const totals = {};
  paths.forEach(path => path.talents.slice(1).forEach((to, tier) => {
    const key = `${path.talents[tier]}-${to}`;
    found[key] = found[key] || { key, tier, talents: [path.talents[tier], to], games: 0 };
    found[key].games += path.games_played;
    totals[tier] = (totals[tier] || 0) + path.games_played;
  }));
  Object.values(found).forEach(step => { step.share = step.games / totals[step.tier] * 100; });
  return found;
}

// How much more often one group takes each step than everyone: [{ key, talents, share, everyone, difference }] in percent
export function stepDifferences(everyone, group, minGames = 0) {
  const [all, some] = [steps(everyone), steps(group)];
  return Object.values(all)
    .filter(step => step.games >= minGames)
    .map(({ key, talents, share }) => ({ key, talents, share: some[key]?.share || 0, everyone: share, difference: (some[key]?.share || 0) - share }));
}
