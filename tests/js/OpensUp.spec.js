import { describe, it, expect } from 'vitest';
import { opensUp } from '../../resources/js/utils/opensUp';

const rect = (left, top, width, height) => ({ left, top, width, height, right: left + width, bottom: top + height });

// A filter and its open list on a board 1000 wide and 800 tall, with the zoom bar across the middle of its last 60
function filterAt(top, listHeight, { left = 400, board = 'vue-flow' } = {}) {
    document.body.innerHTML = `<div class="${board}"><div class="vue-flow__panel top left"></div><div class="vue-flow__panel bottom center"></div><div id="filter"><div class="expandable-dropdown"></div></div></div>`;
    const place = (selector, box) => { document.querySelector(selector).getBoundingClientRect = () => box; };
    place(`.${board}`, rect(0, 0, 1000, 800));
    place('.top', rect(0, 0, 600, 60));
    place('.bottom', rect(300, 740, 400, 60));
    place('#filter', rect(left, top, 200, 40));
    place('.expandable-dropdown', rect(left, top + 46, 200, listHeight));
    return opensUp(document.querySelector('#filter'));
}

describe('A filter\'s list on a board', () => {
    it('opens down while there is room', () => expect(filterAt(300, 380)).toBe(false));
    it('opens up when the zoom bar is in the way', () => expect(filterAt(500, 200)).toBe(true));
    it('only counts the bar where it is', () => expect(filterAt(500, 240, { left: 20 })).toBe(false));
    it('opens up at the end of the board', () => expect(filterAt(600, 240, { left: 20 })).toBe(true));
    it('stays down when it doesn\'t fit above either', () => {
        expect(filterAt(100, 700)).toBe(false);
        expect(filterAt(420, 400)).toBe(false);
    });
    it('always opens down on the site\'s pages', () => expect(filterAt(700, 300, { board: 'page' })).toBe(false));
});
