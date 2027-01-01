// The cards picked on a dashboard board, lined up or evenly spaced. boxes: [{ key, left, top, right, bottom }]. Gives where
// each goes: { key: { left, top } }
const GAP = 20;

export function lineUp(boxes, side) {
  const edge = ['left', 'top'].includes(side) ? Math.min(...boxes.map(box => box[side])) : Math.max(...boxes.map(box => box[side]));
  return Object.fromEntries(boxes.map(box => [box.key, {
    left: side === 'left' ? edge : side === 'right' ? edge - (box.right - box.left) : box.left,
    top: side === 'top' ? edge : side === 'bottom' ? edge - (box.bottom - box.top) : box.top,
  }]));
}

// The same gap between each and the next, the first and last staying. With no room for one, 20 between them from the first
export function spaceOut(boxes, across) {
  const [from, to] = across ? ['left', 'right'] : ['top', 'bottom'];
  const order = [...boxes].sort((a, b) => a[from] - b[from]);
  const room = Math.max(...boxes.map(box => box[to])) - order[0][from] - order.reduce((sum, box) => sum + box[to] - box[from], 0);
  const gap = room < 0 ? GAP : room / (order.length - 1);
  let at = order[0][from];
  return Object.fromEntries(order.map(box => {
    const place = { left: box.left, top: box.top, [from]: Math.round(at) };
    at += box[to] - box[from] + gap;
    return [box.key, place];
  }));
}
