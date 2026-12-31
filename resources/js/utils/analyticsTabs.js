// Each Analytics section's path after /Analytics, or after /Analytics/Match/Single/{id} for one match
export const TAB_PATHS = {
  summary: '',
  deaths: '/Deaths',
  map: '/Map',
  positioning: '/Positioning',
  objectives: '/Objectives',
  timelines: '/Timelines',
  activity: '/Activity',
  sessions: '/Sessions',
  coaching: '/Coaching',
  stacks: '/Stacks',
  games: '/Match/History',
};

// Tabs that need many matches, left out when showing one match
export const ONE_GAME_HIDDEN = ['sessions', 'stacks'];

// The section and match of an Analytics address ({ tab, game }), or null when it isn't one of the page's own: the
// sample and the replay viewer are pages apart
export function analyticsAt(path) {
  const [, , game, rest] = path.match(/^\/Analytics(\/Match\/Single\/(\d+))?(\/.*?)?\/?$/) || [];
  const tab = Object.keys(TAB_PATHS).find(key => TAB_PATHS[key] === (rest || ''));
  if (!tab || !path.startsWith('/Analytics')) {
    return null;
  }
  return game ? { tab: tab === 'summary' ? 'deaths' : tab, game } : { tab };
}
