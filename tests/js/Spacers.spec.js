import { describe, expect, it } from 'vitest';
import { spacing } from '../../resources/js/utils/spacers';

const card = (key, x, y, width, height, card_type = 'recipe_heroes') => ({ key, x, y, width, height, card_type });
const down = (from, to) => ({ source: { key: from, side: 'bottom' }, target: { key: to, side: 'top' } });
// Laid out for lists 400 tall. Measured: what they turned out
const run = (cards, arrows, measured = {}, pushes = {}) => spacing(cards, arrows, item => measured[item.key] ?? item.height, item => pushes[item.key] || 0);

const page = [
  card('page', -50, -50, 1100, 1700, 'background'),
  card('group', 0, 0, 1000, 1500, 'group'),
  card('risers', 10, 20, 480, 400),
  card('fallers', 510, 20, 480, 400),
  card('gap', 10, 900, 980, 40, 'spacer'),
  card('played', 10, 500, 980, 400),
  card('under', 10, 1000, 980, 400),
];
const links = [down('risers', 'gap'), down('fallers', 'gap'), down('gap', 'played')];

describe('Spacers', () => {
  it('keeps its height between the tallest card above and the ones below, and moves the rest with them', () => {
    const { shifts, heights } = run(page, links, { risers: 200, fallers: 100 });
    // Risers end at 220, then 40
    expect(shifts).toEqual({ gap: -680, played: -240, under: -240 });
    expect(heights).toEqual({ group: 1260, page: 1460 });
  });

  it('moves them down when the cards above get taller', () => {
    const { shifts, heights } = run(page, links, { fallers: 700 });
    expect(shifts).toMatchObject({ played: 260, under: 260 });
    expect(heights.group).toBe(1760);
  });

  it('leaves a board without linked spacers alone', () => {
    expect(run(page, [], { risers: 200 })).toEqual({ shifts: {}, heights: {}, saved: {} });
    expect(run(page, [down('gap', 'played')], { risers: 200 }).shifts).toEqual({});
  });

  it('gives the same picture once saved as the layout', () => {
    const measured = { risers: 200, fallers: 100 };
    const first = run(page, links, measured);
    const saved = page.map(item => ({ ...item, y: item.y + (first.shifts[item.key] || 0), height: first.saved[item.key] ?? item.height }));
    const again = run(saved, links, measured);
    expect(again.shifts).toEqual({});
    expect(again.heights).toEqual(first.heights);
  });

  it('adds up one after another, and moves a group with its cards', () => {
    const cards = [
      card('a', 0, 0, 400, 300), card('s1', 0, 300, 400, 40, 'spacer'), card('b', 0, 400, 400, 300),
      card('s2', 0, 700, 400, 40, 'spacer'), card('box', 0, 800, 400, 500, 'group'), card('in', 20, 860, 300, 200),
    ];
    const { shifts } = run(cards, [down('a', 's1'), down('s1', 'b'), down('b', 's2'), down('s2', 'box')], { a: 100, b: 100 });
    expect(shifts).toMatchObject({ b: -260, box: -520, in: -520 });
  });

  it('moves only its own column, and what is under two columns with the longer one', () => {
    const cards = [
      card('left', 0, 0, 400, 300), card('right', 500, 0, 400, 300),
      card('s1', 0, 300, 400, 40, 'spacer'), card('s2', 500, 300, 400, 40, 'spacer'),
      card('left2', 0, 400, 400, 300), card('right2', 500, 440, 400, 300), card('wide', 0, 900, 900, 300),
    ];
    const { shifts } = run(cards, [down('left', 's1'), down('s1', 'left2'), down('right', 's2'), down('s2', 'right2')], { left: 100, right: 200 });
    expect(shifts).toMatchObject({ left2: -260, right2: -200, wide: -200 });
  });

  it('counts what a page top already moved, whichever way an arrow was drawn', () => {
    const cards = [card('a', 0, 0, 400, 300), card('s', 0, 300, 400, 40, 'spacer'), card('b', 0, 400, 400, 300)];
    const up = [{ source: { key: 's', side: 'top' }, target: { key: 'a', side: 'bottom' } }, down('s', 'b')];
    // Measured heights have the push in them
    expect(run(cards, up, { a: 150, b: 350 }, { a: 50, b: 50, s: 50 }).shifts).toEqual({ s: -200, b: -260 });
  });

  it('settles when linked in a circle', () => {
    const cards = [card('a', 0, 0, 400, 300), card('s1', 0, 300, 400, 40, 'spacer'), card('b', 0, 400, 400, 300), card('s2', 0, 700, 400, 40, 'spacer')];
    expect(() => run(cards, [down('a', 's1'), down('s1', 'b'), down('b', 's2'), down('s2', 'a')])).not.toThrow();
  });
});
