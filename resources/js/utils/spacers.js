// Spacers on a dashboard board: the gap between the cards linked to a spacer's top and those linked to its bottom stays
// the spacer's height, however tall the cards above turn out. What's under those, in the same group, moves along
const isArea = card => ['group', 'background'].includes(card.card_type);
const isSpacer = card => card.card_type === 'spacer';
const size = card => card.width * card.height;
const isOn = (card, area) => {
  const x = card.x + card.width / 2;
  const y = card.y + 30;
  return x >= area.x && x <= area.x + area.width && y >= area.y && y <= area.y + area.height;
};
const beside = (a, b) => a.x < b.x + b.width && b.x < a.x + a.width;
// Cards this close in height are a row, and move as one
const ROW = 20;

export const isSpacerLink = (arrow, byKey) => [arrow.source.key, arrow.target.key].some(key => key && byKey(key)?.card_type === 'spacer');

// Each spacer's cards: { spacer, above, below }. By the spacer's side the arrow is on, else by the way it points
export function spacerLinks(cards, arrows) {
  const byKey = new Map(cards.map(card => [card.key, card]));
  const links = new Map(cards.filter(isSpacer).map(spacer => [spacer.key, { spacer, above: [], below: [] }]));
  if (links.size) {
    arrows.forEach(({ source, target }) => {
      const add = (end, other, below) => {
        const card = byKey.get(other.key);
        if (links.has(end.key) && card && !isSpacer(card)) {
          links.get(end.key)[end.side === 'top' ? 'above' : end.side === 'bottom' ? 'below' : below].push(card);
        }
      };
      add(source, target, 'below');
      add(target, source, 'above');
    });
  }
  return [...links.values()];
}

// How far everything is from where it's saved: { shifts, heights, saved }, by card key. heights are the groups' and
// backgrounds' as shown, saved what they'd be if this became the layout. heightOf is a card's measured height and
// pushOf how much of it is its page top's filters moving it down (DashboardPage's pushes)
export function spacing(cards, arrows, heightOf, pushOf = () => 0) {
  const result = { shifts: {}, heights: {}, saved: {} };
  const links = spacerLinks(cards, arrows).filter(({ above, below }) => above.length);
  if (!links.length) {
    return result;
  }

  const areas = cards.filter(isArea).sort((a, b) => size(a) - size(b));
  const parents = new Map(cards.map(card => [card, areas.find(area => area !== card && (!isArea(card) || size(area) > size(card)) && isOn(card, area)) || null]));
  const chain = card => {
    const found = [];
    for (let area = parents.get(card); area; area = parents.get(area)) found.push(area);
    return [...found, null];
  };
  const inside = new Map();
  cards.forEach(card => inside.set(parents.get(card), [...(inside.get(parents.get(card)) || []), card]));

  // Where each spacer works: the smallest area around everything it's linked to. What moves in it is the linked card,
  // or the group it's in, and its row
  const moves = new Map();
  const active = new Set();
  links.filter(({ below }) => below.length).forEach(link => {
    const ends = [...link.above, ...link.below];
    const home = chain(ends[0]).find(area => ends.every(end => chain(end).includes(area)));
    const unit = end => {
      let card = end;
      while (parents.get(card) !== home) card = parents.get(card);
      return card;
    };
    const kept = new Set(link.above.map(unit));
    const units = new Set(link.below.map(unit).filter(card => !kept.has(card)));
    link.first = Math.min(...link.below.map(card => card.y + pushOf(card)));
    link.home = home;
    units.forEach(card => moves.set(card, [...(moves.get(card) || []), link]));
    link.units = units;
    for (let area = home; area; area = parents.get(area)) active.add(area);
    active.add(home);
  });
  links.filter(link => link.units).forEach(link => {
    const top = Math.min(...[...link.units].map(card => card.y));
    const kept = new Set(link.above);
    (inside.get(link.home) || []).forEach(card => {
      if (!isSpacer(card) && !moves.has(card) && !kept.has(card) && Math.abs(card.y - top) <= ROW && !link.above.some(end => chain(end).includes(card))) {
        moves.set(card, [link]);
      }
    });
  });

  const known = new Map();
  const busy = new Set();
  const total = card => (card ? own(card) + total(parents.get(card)) : 0);
  const bottomOf = card => card.y + total(card) + (isArea(card) ? pushOf(card) + areaHeight(card) : heightOf(card));
  // A spacer linked in a circle moves nothing
  const own = card => {
    if (known.has(card)) {
      return known.get(card);
    }
    if (busy.has(card)) {
      return 0;
    }
    busy.add(card);
    const parent = parents.get(card);
    const link = isSpacer(card) && links.find(item => item.spacer === card);
    let shift = 0;
    if (link) {
      shift = Math.max(...link.above.map(bottomOf)) - card.y - pushOf(card) - total(parent);
    } else if (moves.has(card)) {
      shift = Math.max(...moves.get(card).map(item => Math.max(...item.above.map(bottomOf)) + item.spacer.height - item.first)) - total(parent);
    } else if (!isSpacer(card) && active.has(parent)) {
      const over = lastOver(card, (inside.get(parent) || []).filter(other => other !== card && !isSpacer(other) && other.y < card.y - ROW));
      shift = over.length ? Math.max(...over.map(other => own(other) + (isArea(other) ? endOf(other) : 0))) : 0;
    }
    busy.delete(card);
    shift = Math.round(shift);
    known.set(card, shift);
    return shift;
  };
  // The ones right above a card, with nothing between
  const lastOver = (card, others) => {
    const found = [];
    others.filter(other => beside(other, card)).sort((a, b) => b.y - a.y).forEach(other => {
      if (!found.some(near => near.y > other.y + ROW && beside(near, other))) {
        found.push(other);
      }
    });
    return found;
  };
  // How much an area's bottom edge moves: as its lowest card does
  const ends = new Map();
  const endOf = area => {
    if (!active.has(area)) {
      return 0;
    }
    if (!ends.has(area)) {
      ends.set(area, 0);
      const laid = card => card.y + (isArea(card) ? card.height : heightOf(card));
      const lowest = (inside.get(area) || []).filter(card => !isSpacer(card)).reduce((low, card) => (!low || laid(card) > laid(low) ? card : low), null);
      ends.set(area, lowest ? own(lowest) + (isArea(lowest) ? endOf(lowest) : 0) : 0);
    }
    return ends.get(area);
  };
  const members = area => (inside.get(area) || []).filter(card => !isSpacer(card));
  const areaHeight = area => Math.max(
    area.height + endOf(area),
    ...members(area).map(card => card.y + own(card) + (isArea(card) ? pushOf(card) + areaHeight(card) : heightOf(card)) - area.y - pushOf(area) + (area.card_type === 'group' ? 18 : 26)),
  );

  cards.forEach(card => {
    const shift = total(card);
    if (shift) {
      result.shifts[card.key] = shift;
    }
  });
  areas.filter(area => active.has(area)).forEach(area => {
    result.heights[area.key] = Math.round(areaHeight(area));
    // Never so short that a card in it would no longer be
    result.saved[area.key] = Math.round(Math.max(area.height + endOf(area), ...members(area).map(card => card.y + own(card) - area.y + 60)));
  });
  return result;
}
