// Whether a filter's list on a dashboard board goes above its box: under it the board's zoom bar or the end of the board is
// in the way, and it fits above (its search is at the top). The site's pages scroll, so there it always opens down
export function opensUp(filter) {
  const list = filter.querySelector('.expandable-dropdown');
  const board = filter.closest('.vue-flow');
  if (!list || !board) {
    return false;
  }
  const [box, shown, edge] = [filter, list, board].map(element => element.getBoundingClientRect());
  const bars = where => [...board.querySelectorAll(`.vue-flow__panel.${where}`)].map(bar => bar.getBoundingClientRect())
    .filter(bar => bar.height && bar.left < shown.right && bar.right > shown.left);
  const bottom = Math.min(edge.bottom, ...bars('bottom').map(bar => bar.top));
  const top = Math.max(edge.top, ...bars('top').map(bar => bar.bottom));
  return shown.bottom > bottom && box.top - top >= shown.height;
}
