// What a global page's blade gives it, for its two cards on the dashboard: page is one of config/dashboard.php's global_pages
export function globalPageProps(page, { filters, defaults, query, hero, allyEnemy }) {
  // An esports page or a tool: DashboardEsportsPage or DashboardToolPage gives it the rest
  if (page.draws) {
    return {
      board: page, filters, heroes: defaults.heroes, gametypedefault: [], urlparameters: Object.fromEntries(new URLSearchParams(query || '')),
      ...(page.hero ? { inputhero: defaults.heroes.find(item => item.name === hero) || null } : {}),
    };
  }
  const settings = defaults.global_pages;
  const named = name => defaults.heroes.find(item => item.name === name) || null;
  const picker = { name: 'Auto Select', short_name: 'autoselect3', icon: 'autoselect3.jpg' };
  return {
    filters,
    heroes: defaults.heroes,
    defaulttimeframe: defaults.timeframe,
    defaulttimeframetype: defaults.timeframe_type,
    gametypedefault: page.game_types || settings.game_types,
    advancedfiltering: defaults.advancedfiltering,
    urlparameters: Object.fromEntries(new URLSearchParams(query || '')),
    ...(page.player_game_types ? { gametypedefault: defaults.player_game_types } : {}),
    ...(page.component === 'global-leaderboard'
      ? { ...settings.leaderboard, gametypedefault: settings.leaderboard_game_types, user: settings.authenticated ? {} : null }
      : { patreonUser: true }),
    ...(page.hero ? { inputhero: named(hero) || (page.pair ? picker : null) } : {}),
    ...(page.pair ? { inputenemyally: named(allyEnemy) || picker } : {}),
    ...Object.fromEntries((page.settings || []).map(key => [key, key === 'defaultbuildtype' ? defaults.defaultbuildtype : settings[key]])),
  };
}
