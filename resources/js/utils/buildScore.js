import { TALENT_TIERS } from './talentLevels';
import { LEVEL_KEYS } from './talentBuilds';

// Make Your Own Builds: a recipe's builds, scored by the user's own weights in the browser, so a slider needs no request.
// score: { weights: { win_rate, games, master }, trust, levels: [1, 4, 7], min_games }, all but the last two 0 to 100

const SHOWN = 7;
// How many games at the average win rate a build is given when few games aren't trusted at all
const MOST_PULL = 200;

// Each value's place between the lowest and highest, 0 to 1
function places(values) {
  const low = Math.min(...values);
  const range = Math.max(...values) - low;
  return values.map(value => (range ? (value - low) / range : 1));
}

// The rows to show, best first, each with values.score from 0 to 100, or null with every weight at 0
export function scoreBuilds(rows, { weights, trust, levels, min_games: minGames }) {
  const builds = rows.filter(row => row.values.games >= minGames);
  if (!builds.length) {
    return [];
  }
  const games = builds.reduce((sum, { values }) => sum + values.games, 0);
  const average = builds.reduce((sum, { values }) => sum + values.games * values.win_rate, 0) / games;
  const pull = (100 - trust) / 100 * MOST_PULL;
  const parts = {
    win_rate: builds.map(({ values }) => (values.games * values.win_rate + pull * average) / (values.games + pull)),
    games: builds.map(({ values }) => values.games),
    master: builds.map(({ values }) => values.other_share ?? 0),
  };
  // With no Master games to go by, it can't count
  const counted = Object.keys(parts).filter(key => weights[key] > 0 && (key !== 'master' || parts.master.some(share => share > 0)));
  const total = counted.reduce((sum, key) => sum + weights[key], 0);
  const placed = Object.fromEntries(counted.map(key => [key, places(parts[key])]));

  const sorted = builds
    .map((row, index) => ({ ...row, values: { ...row.values, score: total ? counted.reduce((sum, key) => sum + weights[key] * placed[key][index], 0) / total * 100 : null } }))
    .sort((a, b) => b.values.score - a.values.score || b.values.games - a.values.games);

  // The best of each set of talents at the picked levels; with none picked, every build
  const keys = LEVEL_KEYS.filter((key, index) => levels.includes(TALENT_TIERS[index]));
  const seen = new Set();
  return sorted.filter(row => {
    const set = keys.map(key => row.keys.build[key]?.talent_id).join('-');
    if (keys.length && seen.has(set)) {
      return false;
    }
    seen.add(set);
    return true;
  }).slice(0, SHOWN);
}
