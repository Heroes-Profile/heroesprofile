// What's on a dashboard board by name, for its contents list and its map
const HEADINGS = ['block_player_top', 'block_global_top', 'block_title', 'text'];
const isArea = card => ['group', 'background'].includes(card.card_type);
const size = card => card.width * card.height;

const isOn = (card, area) => {
  const x = card.x + card.width / 2;
  const y = card.y + 30;
  return x >= area.x && x <= area.x + area.width && y >= area.y && y <= area.y + area.height;
};

// Panels and strips only decorate, and a page's own unnamed group is the page
const isPlain = (area, around) => (area.card_type === 'background' ? area.content.look !== 'page' : !area.content.text && around?.card_type === 'background');

// A card's own text or title, or what kind of card it is
const nameOf = (card, canvas, t) => {
  const { content } = card;
  if (card.card_type === 'block_global_top') {
    return t(canvas.cardTypes.global_pages[content.page]?.title || 'Global Page Top');
  }
  if (['note', 'text', 'shape', 'pin'].includes(card.card_type)) {
    return (content.text || '').replace(/\s+/g, ' ').trim().slice(0, 80);
  }
  return content?.title || (card.card_type === 'block_button' && content.text) || canvas.cardTitle(card);
};

// The page of a site board an area is: the spot it's in, or on a page wider than its spot, the one in its middle
const spotOf = (area, spots) => {
  const pages = spots.filter(({ box, part }) => box && !part);
  return pages.find(({ box }) => area.width <= box.width && area.x >= box.x && area.x < box.x + box.width && area.y >= box.y && area.y < box.y + box.height)
    || (area.card_type === 'background' && pages.find(({ box }) => isOn(box, area)));
};

// Its label, its page's name on a site board, or the heading on it
const areaName = (area, inside, spot, canvas) => area.content.text || spot?.name
  || inside.find(item => HEADINGS.includes(item.card.card_type))?.name || canvas.cardTitle(area);

// [{ card, name, area, inside, spot }]: the areas in the order they were added, then the cards on none; what's inside one as it
// reads. canvas is the page's dashboardCanvas, t its $t. The name is '' for a shape or note with nothing written on it
export function boardTree(cards, spots, canvas, t) {
  const areas = cards.filter(isArea).sort((a, b) => size(a) - size(b));
  const around = card => areas.find(area => area !== card && isOn(card, area) && (!isArea(card) || size(area) > size(card)));
  const children = new Map();
  cards.forEach(card => {
    if (['block_nav', 'spacer'].includes(card.card_type) || (isArea(card) && isPlain(card, around(card)))) {
      return;
    }
    let area = around(card);
    while (area && isPlain(area, around(area))) {
      area = around(area);
    }
    children.set(area || null, [...(children.get(area || null) || []), card]);
  });
  // A group's place among the pages is its first page's
  const first = item => Math.min(...[item.card, ...item.inside.map(({ card }) => card)].map(card => cards.indexOf(card)));
  const build = area => (children.get(area) || [])
    .map(card => {
      const inside = isArea(card) ? build(card) : [];
      const spot = isArea(card) ? spotOf(card, spots) : null;
      return { card, area: isArea(card), inside, spot, name: isArea(card) ? areaName(card, inside, spot, canvas) : nameOf(card, canvas, t) };
    })
    .sort((a, b) => (area ? 0 : b.area - a.area) || (area || !a.area ? a.card.y - b.card.y || a.card.x - b.card.x : first(a) - first(b)));
  return build(null);
}

// How a whole-site board's pages hang together: Home, the site's sections, their pages. A section with no page or group of
// its name gets a dot of its own, as does Home on a board without one. { items, links, root }, none on any other board
export function siteTree(tree, t) {
  const pages = tree.filter(({ area }) => area);
  if (!pages.some(({ spot }) => spot?.section)) {
    return { items: [], links: [], root: null };
  }
  const items = [];
  // It goes to its first page
  const dot = (key, label, card) => {
    const item = { card: { ...card, key }, to: card, name: label, area: true, inside: [] };
    items.push(item);
    return item;
  };
  const home = pages.find(({ spot }) => spot?.path === '/') || dot('site-home', t('Home'), pages[0].card);
  const sections = {};
  const links = [];
  const join = (from, to) => links.push({ from: from.card.key, to: to.card.key, site: true });
  pages.filter(page => page !== home).forEach(page => {
    const section = page.spot?.section;
    if (!section || page.name === section) {
      join(home, page);
      return;
    }
    if (!sections[section]) {
      const own = pages.find(other => other.name === section);
      sections[section] = own || dot(`site-${section}`, t(section), page.card);
      if (!own) {
        join(home, sections[section]);
      }
    }
    join(sections[section], page);
  });
  return { items, links, root: home.card.key };
}
