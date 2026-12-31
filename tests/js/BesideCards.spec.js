import { describe, expect, it } from 'vitest';
import { keepInView, placeBeside } from '../../resources/js/utils/besideCards';

const rect = (left, top, width, height) => ({ left, top, right: left + width, bottom: top + height });
const panel = (key, target, more = {}) => ({ key, width: 384, height: 1000, target, ...more });
const group = rect(0, 0, 2000, 1000);
const inside = [rect(20, 20, 900, 400), rect(940, 20, 900, 400)];

describe('Instruction panels', () => {
  it('goes against the left side of its group, level with its top', () => {
    expect(placeBeside([panel('a', group)], [group, ...inside]).a).toEqual(rect(-400, 0, 384, 1000));
  });

  it('goes on the other side when something is in the way', () => {
    expect(placeBeside([panel('a', group)], [group, rect(-300, 0, 280, 200)]).a).toEqual(rect(2016, 0, 384, 1000));
  });

  it('gives several their own place', () => {
    const second = rect(2100, 0, 1000, 1000);
    const spots = placeBeside([panel('a', group), panel('b', second), panel('c', group)], [group, second]);
    expect(spots.a.left).toBe(-400);
    expect(spots.b.left).toBe(3116);
    expect(spots.c.right).toBeLessThanOrEqual(spots.a.left);
  });

  it('is level with its group outside the page around it, whatever else is on the page', () => {
    const onPage = { ...group, left: -280, right: 2280 };
    expect(placeBeside([panel('a', onPage)], [rect(-280, -200, 2560, 1400), group, rect(0, -180, 2000, 100)]).a).toEqual(rect(-680, 0, 384, 1000));
  });

  it('ignores a page around its group, and stays where it was moved', () => {
    expect(placeBeside([panel('a', group)], [rect(-280, -200, 2560, 1400), group]).a.left).toBe(-400);
    expect(placeBeside([panel('a', group, { x: 10, y: -200 })], [group]).a).toEqual(rect(10, -200, 384, 1000));
    expect(placeBeside([panel('a', null)], []).a).toBeTruthy();
  });

  it('keeps its steps in view down a long page', () => {
    const box = rect(0, 0, 384, 5000);
    expect(keepInView(box, 600, { top: -100, bottom: 900 })).toBe(0);
    expect(keepInView(box, 600, { top: 2000, bottom: 3000 })).toBe(2000);
    expect(keepInView(box, 600, { top: 4900, bottom: 5900 })).toBe(4400);
    // Taller than the view: to its end, then along
    expect(keepInView(box, 1600, { top: 300, bottom: 1300 })).toBe(0);
    expect(keepInView(box, 1600, { top: 1000, bottom: 2000 })).toBe(400);
  });
});
