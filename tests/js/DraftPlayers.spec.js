import { describe, it, expect } from 'vitest';
import { toAccount, HERO_NAMES } from '../../resources/js/draft-ai/personal/card';
import { resolveLobby, toResults } from '../../resources/js/draft-ai/personal/lobby';
import { personalValue, bestAssignment, banGain } from '../../resources/js/draft-ai/personal/draft-personal';
import { draftCoefs } from '../../resources/js/draft-ai/personal/card';

// A version 3 card: every hero at 0 except the first, played 60 times, at +5 points
function card() {
  const bytes = new Uint8Array(2 + 4 + 2 + HERO_NAMES.length * 2 + 1 + 6 + 1);
  const view = new DataView(bytes.buffer);
  let o = 0;
  view.setUint8(o++, 3);
  view.setUint8(o++, 3);
  view.setUint32(o, 60, true); o += 4;
  view.setUint16(o, 100, true); o += 2;
  view.setInt16(o, 500, true); o += HERO_NAMES.length * 2;
  view.setUint8(o++, 1);
  view.setUint8(o, 0); view.setUint16(o + 1, 60, true); view.setUint16(o + 3, 100, true); view.setUint8(o + 5, 20); o += 6;
  view.setUint8(o++, 0);
  return btoa(String.fromCharCode(...bytes));
}

const raw = (name, discriminator) => ({ name, discriminator, region: 1, mmr: 2500, lastPlayed: '2026-11-01', games: 60, recentGames: 10, topHeroes: [0, 1, 2], card: card() });

describe('Drafter players', () => {
  it('reads a card into skill by hero name', () => {
    const account = toAccount(raw('Tester', 1234));
    expect(account.player.s[HERO_NAMES[0]]).toBeCloseTo(0.05);
    expect(account.player.s[HERO_NAMES[1]]).toBe(0);
    expect(account.topHeroes).toEqual(HERO_NAMES.slice(0, 3));
    // 60 games, all in the first hero's role: heroes of other roles are off-role
    expect(account.player.offRole[HERO_NAMES[0]]).toBeUndefined();
    expect(Object.keys(account.player.offRole).length).toBeGreaterThan(0);
  });

  it('skips a card it cannot read', () => {
    expect(toAccount({ ...raw('Tester', 1234), card: btoa('nope') })).toBeNull();
  });

  it('counts a slot only while its text matches, and an account once', () => {
    const results = toResults([
      { query: 'Tester#1234', status: 'matched', candidates: [raw('Tester', 1234)] },
      { query: 'Tester', status: 'choose', candidates: [raw('Tester', 1234), raw('Tester', 999)] },
    ]);
    const snap = { results, region: '', inputs: { a0: 'Tester#1234', e0: 'Tester' } };
    const lobby = resolveLobby(snap, ['Tester#1234', 'Edited'], ['Tester'], '', {});
    expect(lobby.slots.a0.kind).toBe('selected');
    expect(lobby.slots.a1.kind).toBe('pending');
    expect(lobby.slots.e0.kind).toBe('unselected');
    expect(lobby.count).toBe(1);
    // Choosing the same account for the enemy is a duplicate; the other one counts
    expect(resolveLobby(snap, ['Tester#1234'], ['Tester'], '', { e0: 0 }).slots.e0.kind).toBe('duplicate');
    expect(resolveLobby(snap, ['Tester#1234'], ['Tester'], '', { e0: 1 }).count).toBe(2);
    // A changed region waits for a new match
    expect(resolveLobby(snap, ['Tester#1234'], [], '2', {}).slots.a0.kind).toBe('pending');
  });

  it('raises the win chance when a player has their strong hero', () => {
    const player = toAccount(raw('Tester', 1234)).player;
    const plain = personalValue(0.5, [HERO_NAMES[1]], [], [player], [], draftCoefs()).value;
    const strong = personalValue(0.5, [HERO_NAMES[0]], [], [player], [], draftCoefs()).value;
    expect(strong).toBeGreaterThan(plain + 0.03);
  });

  it('keeps a hero on the player it was put on', () => {
    const strong = toAccount(raw('Tester', 1234)).player;
    const other = { ...toAccount(raw('Other', 42)).player, s: {} };
    const hero = HERO_NAMES[0];
    expect(bestAssignment([hero], [strong, other], draftCoefs()).who[hero]).toBe(strong.id);
    expect(bestAssignment([hero], [strong, other], draftCoefs(), { [hero]: other.id }).who[hero]).toBe(other.id);
    const free = personalValue(0.5, [hero], [], [strong, other], [], draftCoefs()).value;
    const pinned = personalValue(0.5, [hero], [], [strong, other], [], draftCoefs(), { [hero]: other.id }).value;
    expect(pinned).toBeLessThan(free);
  });

  it('values a ban by what it takes from an enemy player', () => {
    const enemy = toAccount(raw('Tester', 1234)).player;
    const strong = banGain(HERO_NAMES[0], HERO_NAMES, [enemy], new Set(), draftCoefs());
    expect(strong.who).toBe(enemy.id);
    expect(strong.gain).toBeGreaterThan(0.1);
    // Banning a hero they are average on takes nothing, and a player who already has a hero is not counted
    expect(banGain(HERO_NAMES[1], HERO_NAMES, [enemy], new Set(), draftCoefs()).gain).toBe(0);
    expect(banGain(HERO_NAMES[0], HERO_NAMES, [enemy], new Set([enemy.id]), draftCoefs()).gain).toBe(0);
  });
});
