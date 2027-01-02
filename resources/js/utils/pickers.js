// The pickers that are one list to tick: their content's key, what they pass on, and their name
export const LIST_PICKERS = {
  block_game_type: { key: 'game_type', pass: 'game_type', text: 'Game Type' },
  block_map: { key: 'maps', pass: 'map', text: 'Maps' },
  block_role: { key: 'roles', pass: 'role', text: 'Roles' },
};

// Whether something is picked in it (DashboardPickerInput), for the board's instructions. Of the global pages' tops, only an NGS team's and its scouting report's
export function isPicker(card) {
  if (card.card_type === 'block_global_top') {
    return card.content?.page === 'ngs_scouting_report' || card.content?.page === 'esports_team' && [null, 'NGS'].includes(new URLSearchParams(card.content.query || '').get('esport'));
  }
  return ['block_hero', 'block_player', 'block_player_top', 'block_timeframe', 'block_ngs_team'].includes(card.card_type) || !!LIST_PICKERS[card.card_type];
}
