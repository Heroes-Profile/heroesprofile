// Places a graph's dots: each set of linked ones as a cluster of its own, the clusters packed to the shape of a box.
// nodes: [{ key, r, label (its width, 0 without one) }], links: [{ from, to }]; the same graph always lands the same.
// Gives { at: { key: { x, y } }, width, height }, to be scaled to the box. root: the key of a dot the others branch out
// from, each branch in its own slice around it (a site's Home)
const STEPS = 250;
const LENGTH = 52;
// Dots further apart than this leave each other be, so a big cluster stays together
const REACH = 120;
const GAP = 20;
// How far out from the root a branch with branches of its own starts, then the last ones, and how far their dots are from them
const INNER = 210;
const OUTER = 430;
const TIP = 110;
const CLOSE = 80;

export function graphLayout(nodes, links, boxWidth, boxHeight, root = null) {
  const clusters = split(nodes, links).map(cluster => (cluster.dots.some(({ key }) => key === root) ? branch(cluster, root, boxWidth / boxHeight) : settle(cluster)));
  const { spots, width, height } = pack(clusters, boxWidth / boxHeight);
  // A small board in the middle of the box instead of blown up to fill it
  const full = { width: Math.max(width, boxWidth * 0.8, height * (boxWidth / boxHeight)), height: Math.max(height, boxHeight * 0.8, width * (boxHeight / boxWidth)) };
  const left = (full.width - width) / 2;
  const top = (full.height - height) / 2;
  const at = {};
  clusters.forEach(({ dots }, index) => dots.forEach(({ key, x, y }) => {
    at[key] = { x: Math.round(x + spots[index].x + left), y: Math.round(y + spots[index].y + top) };
  }));
  return { at, width: Math.ceil(full.width), height: Math.ceil(full.height) };
}

// The dots that can reach each other, with their links
function split(nodes, links) {
  const root = new Map(nodes.map(({ key }) => [key, key]));
  const find = key => (root.get(key) === key ? key : find(root.get(key)));
  const own = links.filter(({ from, to }) => from !== to && root.has(from) && root.has(to));
  own.forEach(({ from, to }) => root.set(find(to), find(from)));
  const clusters = new Map();
  nodes.forEach(node => {
    const key = find(node.key);
    clusters.set(key, [...(clusters.get(key) || []), node]);
  });
  return [...clusters.entries()].map(([key, dots]) => ({ dots, links: own.filter(({ from }) => find(from) === key) }));
}

// Around the root, a slice for each branch as wide as what's on it
function branch({ dots: nodes, links }, root, shape) {
  const children = new Map();
  const seen = new Set([root]);
  // Breadth first, so a dot is on the branch nearest the root
  const queue = [root];
  while (queue.length) {
    const key = queue.shift();
    const next = links.flatMap(({ from, to }) => (from === key ? [to] : (to === key ? [from] : []))).filter(other => !seen.has(other) && seen.add(other));
    children.set(key, next);
    queue.push(...next);
  }
  // The cards of a dot with branches of its own sit close around it and take none of the outline
  const branches = key => children.get(key).filter(child => children.get(child).length);
  const outward = key => (branches(key).length ? branches(key) : children.get(key));
  const leaves = key => Math.max(1, outward(key).reduce((sum, child) => sum + leaves(child), 0));
  const at = new Map();
  // By its share of the way around from the top, wider than high as the box is
  const point = share => {
    const angle = (share - 0.25) * Math.PI * 2;
    return { x: Math.cos(angle) * Math.sqrt(shape), y: Math.sin(angle) / Math.sqrt(shape) };
  };
  const place = (key, around, start, end) => {
    let out = around + TIP;
    if (key === root) {
      out = 0;
    } else if (children.get(key).length) {
      out = Math.max(out, branches(key).length ? INNER : OUTER);
    }
    const { x, y } = point((start + end) / 2);
    at.set(key, { x: x * out, y: y * out });
    const each = (end - start) / leaves(key);
    let from = start;
    outward(key).forEach(child => {
      const to = from + each * leaves(child);
      place(child, out, from, to);
      from = to;
    });
    const close = children.get(key).filter(child => !at.has(child));
    close.forEach((child, index) => {
      // A few above it, more all the way around
      const near = point(1 + ((index + 0.5) / close.length - 0.5) * Math.min(1, close.length / 8));
      at.set(child, { x: x * out + near.x * CLOSE, y: y * out + near.y * CLOSE });
    });
  };
  place(root, 0, 0, 1);
  const dots = nodes.map(node => ({ ...node, ...at.get(node.key) }));
  for (let step = 0; step < STEPS; step += 1) {
    separate(dots);
  }
  return framed(dots);
}

// Linked dots pull together, all push apart, and no dot or label covers another
function settle({ dots: nodes, links }) {
  const count = {};
  links.forEach(({ from, to }) => { count[from] = (count[from] || 0) + 1; count[to] = (count[to] || 0) + 1; });
  // The most linked in the middle, the rest on a spiral out from it
  const dots = [...nodes].sort((a, b) => (count[b.key] || 0) - (count[a.key] || 0)).map((node, index) => {
    const out = Math.sqrt(index) * LENGTH * 0.7;
    return { ...node, x: out * Math.cos(index * 2.4), y: out * Math.sin(index * 2.4), dx: 0, dy: 0 };
  });
  const byKey = new Map(dots.map(dot => [dot.key, dot]));
  const pairs = links.map(({ from, to }) => [byKey.get(from), byKey.get(to)]);

  for (let step = 0; step < STEPS; step += 1) {
    dots.forEach((a, index) => dots.slice(index + 1).forEach(b => {
      const x = a.x - b.x || 0.1;
      const y = a.y - b.y || 0.1;
      if (x * x + y * y > REACH * REACH) {
        return;
      }
      const push = (LENGTH * LENGTH * 0.6) / (x * x + y * y + 100);
      a.dx += x * push; a.dy += y * push;
      b.dx -= x * push; b.dy -= y * push;
    }));
    pairs.forEach(([a, b]) => {
      const x = b.x - a.x;
      const y = b.y - a.y;
      const far = Math.hypot(x, y) || 1;
      const pull = ((far - LENGTH) / far) * 0.4;
      a.dx += x * pull; a.dy += y * pull;
      b.dx -= x * pull; b.dy -= y * pull;
    });
    dots.forEach(dot => {
      dot.dx -= dot.x * 0.04;
      dot.dy -= dot.y * 0.06;
      const far = Math.hypot(dot.dx, dot.dy) || 1;
      const move = Math.min(far, LENGTH * 0.5 * (1 - step / STEPS)) / far;
      dot.x += dot.dx * move;
      dot.y += dot.dy * move;
      dot.dx = 0;
      dot.dy = 0;
    });
    separate(dots);
  }
  for (let step = 0; step < 60; step += 1) {
    separate(dots);
  }
  return framed(dots);
}

// From 0, 0, with its size
function framed(dots) {
  const side = dot => Math.max(dot.r, dot.label / 2);
  const left = Math.min(...dots.map(dot => dot.x - side(dot)));
  const top = Math.min(...dots.map(dot => dot.y - dot.r));
  dots.forEach(dot => { dot.x -= left; dot.y -= top; });
  return {
    dots,
    width: Math.max(...dots.map(dot => dot.x + side(dot))),
    height: Math.max(...dots.map(dot => dot.y + dot.r + (dot.label ? 20 : 0))),
  };
}

// Each dot with its label under it as a box, moved apart the shorter way
function separate(dots) {
  dots.forEach((a, index) => dots.slice(index + 1).forEach(b => {
    const x = Math.max(a.r, a.label / 2) + Math.max(b.r, b.label / 2) + 6 - Math.abs(a.x - b.x);
    const [upper, lower] = a.y <= b.y ? [a, b] : [b, a];
    const y = upper.r + (upper.label ? 20 : 0) + lower.r + 6 - (lower.y - upper.y);
    if (x <= 0 || y <= 0) {
      return;
    }
    if (x < y) {
      const way = a.x <= b.x ? -1 : 1;
      a.x += (way * x) / 2;
      b.x -= (way * x) / 2;
    } else {
      upper.y -= y / 2;
      lower.y += y / 2;
    }
  }));
}

// The biggest first, each as high up as it fits, at the width whose shape comes closest to the box's
function pack(clusters, shape) {
  const order = clusters.map((_, index) => index).sort((a, b) => clusters[b].height - clusters[a].height || a - b);
  const area = clusters.reduce((sum, { width, height }) => sum + (width + GAP) * (height + GAP), 0);
  const widest = Math.max(...clusters.map(({ width }) => width + GAP));
  const tries = [0.9, 1, 1.1, 1.2, 1.3, 1.45, 1.6].map(times => packAt(clusters, order, Math.max(widest, Math.sqrt(area * shape) * times)));
  return tries.sort((a, b) => Math.max(a.width, a.height * shape) - Math.max(b.width, b.height * shape))[0];
}

function packAt(clusters, order, limit) {
  // How far down it's filled, left to right: [{ x, width, y }]
  let edge = [{ x: 0, width: limit, y: 0 }];
  const spots = [];
  let right = 0;
  order.forEach(index => {
    const width = clusters[index].width + GAP;
    const height = clusters[index].height + GAP;
    const under = x => edge.filter(part => part.x < x + width - 0.01 && part.x + part.width > x + 0.01);
    const [best] = edge.filter(({ x }) => x + width <= limit + 0.01)
      .map(({ x }) => ({ x, y: Math.max(...under(x).map(part => part.y)) }))
      .sort((a, b) => a.y - b.y || a.x - b.x);
    const end = best.x + width;
    edge = [
      ...edge.filter(part => part.x < best.x).map(part => ({ ...part, width: Math.min(part.width, best.x - part.x) })),
      { x: best.x, width, y: best.y + height },
      ...edge.filter(part => part.x + part.width > end + 0.01).map(part => ({ ...part, x: Math.max(part.x, end), width: part.x + part.width - Math.max(part.x, end) })),
    ];
    right = Math.max(right, end);
    spots[index] = { x: best.x + GAP / 2, y: best.y + GAP / 2 };
  });
  return { spots, width: right, height: Math.max(...edge.map(part => part.y)) };
}
