// What a page lays itself out for: the window, or on the dashboard always one 2560 x 1293 (resources/css/pagePieceMedia.js
// does the same for the breakpoints in the CSS)
// boards: how many are on the page, as the public list has one in each row
const board = { boards: 0, get on() { return this.boards > 0; }, width: 2560, height: 1293 };

export function useBoardWidth(on) {
  board.boards += on ? 1 : -1;
}

export function layoutWidth() {
  return board.on ? board.width : window.innerWidth;
}

// window.matchMedia for (min-width) and (max-width)
export function layoutMedia(query) {
  if (!board.on) {
    return window.matchMedia(query);
  }
  const matches = [...query.matchAll(/\((min|max)-(width|height):\s*([\d.]+)px\)/g)].every(([, side, axis, size]) => (side === 'min' ? board[axis] >= size : board[axis] <= size));
  return { matches, media: query, addEventListener() {}, removeEventListener() {} };
}

// A length in px that isn't in the CSS (a chart's, a rank badge's): on the dashboard it grows with the rest of its card
const BOARD_REM = 16.384;

export function layoutPx(px) {
  return board.on ? `${px / BOARD_REM}rem` : `${px}px`;
}

// How much bigger the text of that window is than this one's
export function boardFit() {
  return board.on ? BOARD_REM / (parseFloat(getComputedStyle(document.documentElement).fontSize) || BOARD_REM) : 1;
}
