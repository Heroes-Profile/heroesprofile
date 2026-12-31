// Where a dashboard board's instruction panels go: each against the side of what it's about, clear of everything else
const GAP = 16;
const overlaps = (a, b) => a.left < b.right + GAP - 1 && b.left < a.right + GAP - 1 && a.top < b.bottom + GAP - 1 && b.top < a.bottom + GAP - 1;
const boxAt = (left, top, panel) => ({ left, top, right: left + panel.width, bottom: top + panel.height });

export function around(rects) {
  return rects.length ? {
    left: Math.min(...rects.map(rect => rect.left)),
    right: Math.max(...rects.map(rect => rect.right)),
    top: Math.min(...rects.map(rect => rect.top)),
    bottom: Math.max(...rects.map(rect => rect.bottom)),
  } : null;
}

// panels: [{ key, width, height, target, x, y }], x and y from its target's corner once someone moved it there (or from
// the board's, with no target). taken: the rects of the cards and groups. Gives { key: { left, top, right, bottom } }
export function placeBeside(panels, taken) {
  const placed = {};
  const moved = panels.filter(({ x, y }) => Number.isFinite(x) && Number.isFinite(y));
  moved.forEach(panel => {
    placed[panel.key] = boxAt((panel.target?.left || 0) + panel.x, (panel.target?.top || 0) + panel.y, panel);
  });

  panels.filter(panel => !moved.includes(panel)).forEach(panel => {
    const target = panel.target || around(taken) || { left: 0, right: 0, top: 0, bottom: 0 };
    // What it's about and the groups around that aren't in the way
    const holds = (a, b) => a.left <= b.left && a.right >= b.right && a.top <= b.top && a.bottom >= b.bottom;
    const between = rect => rect.left >= target.left && rect.right <= target.right;
    const blocked = [...taken.filter(rect => !holds(rect, target) && !between(rect)), ...Object.values(placed)];
    // Out past what is
    const outward = left => {
      let box = boxAt(left ? target.left - GAP - panel.width : target.right + GAP, target.top, panel);
      for (let tries = 0, other; tries < 100; tries += 1) {
        other = blocked.find(rect => overlaps(box, rect));
        if (!other) {
          break;
        }
        box = boxAt(left ? other.left - GAP - panel.width : other.right + GAP, target.top, panel);
      }
      return box;
    };
    const [left, right] = [outward(true), outward(false)];
    placed[panel.key] = target.left - left.right <= right.left - target.right ? left : right;
  });
  return placed;
}

// How far down a panel its steps are, so they stay in view as the board moves: with its top out of view they follow it,
// and steps taller than the view are read to their end first
export function keepInView(box, height, view) {
  const over = Math.max(0, height - (view.bottom - view.top));
  return Math.min(Math.max(0, view.top - box.top - over), Math.max(0, box.bottom - box.top - height));
}
