/**
 * The Drafter's players: ten slots (five a side), each a typed name or BattleTag, resolved against the last match
 * response. A slot only counts while its text and the region still equal what was matched, and an account counts
 * once across the lobby.
 */
import type { PersonalPlayer } from './draft-personal'
import { toAccount, type Account, type RawAccount } from './card'

export interface MatchResult {
  query: string
  status: 'matched' | 'choose' | 'none'
  /** Best first; [0] is the selection when matched */
  candidates: Account[]
}

export interface MatchSnapshot {
  results: MatchResult[]
  /** Region chosen at match time ('' = from the players' own BattleTags) */
  region: string
  /** Slot key ('a0', 'e3', ...) -> trimmed text at match time */
  inputs: Record<string, string>
}

export type SlotStatus =
  | { kind: 'empty' }
  /** Typed or edited since the last match: not counted until matched again */
  | { kind: 'pending' }
  | { kind: 'none' }
  /** Candidates exist but none is selected: counted as an average player */
  | { kind: 'unselected'; result: MatchResult }
  | { kind: 'selected'; result: MatchResult; index: number; account: Account }
  /** The selected account is already in an earlier slot */
  | { kind: 'duplicate'; result: MatchResult; index: number; account: Account }

export interface Lobby {
  slots: Record<string, SlotStatus>
  ours: PersonalPlayer[]
  theirs: PersonalPlayer[]
  count: number
}

export function toResults(raw: { query: string; status: MatchResult['status']; candidates: RawAccount[] }[]): MatchResult[] {
  return raw.map(result => {
    const candidates = result.candidates.map(toAccount).filter((account): account is Account => account !== null)
    // A clear match whose card could not be read is not replaced by a weaker candidate
    const status = candidates.length === 0 ? 'none' : candidates.length < result.candidates.length && result.status === 'matched' ? 'choose' : result.status
    return { query: result.query, status, candidates }
  })
}

/** picked[key]: undefined = the clear match if any, null = an average player, k = candidate k */
export function resolveLobby(snap: MatchSnapshot | null, allies: string[], enemies: string[], region: string, picked: Record<string, number | null>): Lobby {
  const slots: Record<string, SlotStatus> = {}
  const ours: PersonalPlayer[] = []
  const theirs: PersonalPlayer[] = []
  const used = new Set<string>()
  const sides: [string, string[], PersonalPlayer[]][] = [['a', allies, ours], ['e', enemies, theirs]]
  for (const [side, names, out] of sides) {
    names.forEach((raw, i) => {
      const key = side + i
      const text = raw.trim().normalize('NFC')
      if (!text) return void (slots[key] = { kind: 'empty' })
      if (!snap || snap.region !== region || snap.inputs[key] !== text) return void (slots[key] = { kind: 'pending' })
      const result = snap.results.find(r => r.query === text)
      if (!result || result.status === 'none' || result.candidates.length === 0) return void (slots[key] = { kind: 'none' })
      const k = picked[key]
      const index = k === undefined ? (result.status === 'matched' ? 0 : null) : k
      if (index === null || index < 0 || index >= result.candidates.length) return void (slots[key] = { kind: 'unselected', result })
      const account = result.candidates[index]
      if (used.has(account.player.id)) return void (slots[key] = { kind: 'duplicate', result, index, account })
      used.add(account.player.id)
      out.push(account.player)
      slots[key] = { kind: 'selected', result, index, account }
    })
  }
  return { slots, ours, theirs, count: ours.length + theirs.length }
}
