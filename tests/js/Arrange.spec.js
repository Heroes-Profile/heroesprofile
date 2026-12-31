import { describe, expect, it } from 'vitest';
import { lineUp, spaceOut } from '../../resources/js/utils/arrange';

const box = (key, left, top, width, height) => ({ key, left, top, right: left + width, bottom: top + height });
const boxes = [box('a', 0, 40, 100, 50), box('b', 500, 0, 200, 300), box('c', 150, 90, 100, 100)];

describe('Arranging picked cards', () => {
  it('lines them up on the outermost edge', () => {
    expect(lineUp(boxes, 'top')).toEqual({ a: { left: 0, top: 0 }, b: { left: 500, top: 0 }, c: { left: 150, top: 0 } });
    expect(lineUp(boxes, 'left').b).toEqual({ left: 0, top: 0 });
    expect(lineUp(boxes, 'right')).toMatchObject({ a: { left: 600 }, b: { left: 500 }, c: { left: 600 } });
    expect(lineUp(boxes, 'bottom')).toMatchObject({ a: { top: 250 }, b: { top: 0 }, c: { top: 200 } });
  });

  it('puts the same gap between them, the ends staying', () => {
    // 700 across, 400 of it cards
    expect(spaceOut(boxes, true)).toEqual({ a: { left: 0, top: 40 }, c: { left: 250, top: 90 }, b: { left: 500, top: 0 } });
  });

  it('parts ones that overlap', () => {
    expect(spaceOut([box('a', 0, 0, 100, 100), box('b', 0, 50, 100, 100), box('c', 0, 60, 100, 100)], false)).toMatchObject({ a: { top: 0 }, b: { top: 120 }, c: { top: 240 } });
  });
});
