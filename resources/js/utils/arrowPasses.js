// What an arrow passes, by name
export const KIND_NAMES = { hero: 'Hero', map: 'Map', role: 'Role', player: 'Player', friend: 'Friend', build: 'Build', timeframe: 'Timeframes', game_type: 'Game Type', season: 'Seasons', dates: 'Dates', page_filters: 'Filters', compare: 'Compare', group: 'All it uses', numbers: 'Numbers', ngs_team: 'Team' };

// The kind an arrow passes every row of ('all_hero': hero), or null for one that passes a single pick
export function everyKind(pass) {
  return pass?.startsWith('all_') ? pass.slice(4) : null;
}
