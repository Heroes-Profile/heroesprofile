/**
 * A player's card (drafter_ai_accounts.card): their estimated skill s(p, h) on every hero the skill model knows,
 * as a win-probability deviation against an average player on that hero (0.031 = +3.1 percentage points), and
 * the heroes they have played. Decoded here, in the browser.
 */
import artifactJson from './model-artifact.json'
import type { PersonalPlayer, DraftCoefs } from './draft-personal'

interface Artifact {
  version: string
  heroNames: string[]
  heroFineRole: number[]
  draft: { b0: number; b1: number; b2: number; b3: number; offRoleShare: number; offRoleMinGames: number }
}

const ARTIFACT = artifactJson as unknown as Artifact
export const HERO_NAMES = ARTIFACT.heroNames
const H = HERO_NAMES.length
const CARD_VERSIONS = [2, 3]
const MODEL_CHOSEN = 3

export const REGION_NAMES: Record<number, string> = { 1: 'NA', 2: 'EU', 3: 'KR', 5: 'CN' }

export interface Account {
  name: string
  discriminator: number
  region: number
  mmr: number | null
  lastPlayed: string
  games: number
  recentGames: number
  /** Their three most played heroes, by name */
  topHeroes: string[]
  /** What the search uses: s and the off-role flags by hero name */
  player: PersonalPlayer
}

/** Stable identity of an account: region + BattleTag (names are not unique) */
export function accountKey(a: { region: number; name: string; discriminator: number }): string {
  return `${a.region}:${a.name.normalize('NFC').toLowerCase()}#${a.discriminator}`
}

export function draftCoefs(): DraftCoefs {
  return { b0: ARTIFACT.draft.b0, b1: ARTIFACT.draft.b1 }
}

function bytesOf(base64: string): Uint8Array {
  const text = atob(base64)
  const bytes = new Uint8Array(text.length)
  for (let i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i)
  return bytes
}

/** s for every hero (model order) and games per played hero; throws on a card this code cannot read */
function decodeCard(buf: Uint8Array): { s: number[]; played: { hero: number; games: number }[] } {
  const dv = new DataView(buf.buffer, buf.byteOffset, buf.byteLength)
  let o = 0
  const version = dv.getUint8(o++)
  if (!CARD_VERSIONS.includes(version)) throw new Error(`card version ${version} not supported`)
  if (dv.getUint8(o++) !== MODEL_CHOSEN) throw new Error('card model not supported')
  o += 4 // games
  if (version >= 3) o += 2 // the estimates' as-of day
  const s = new Array<number>(H)
  for (let h = 0; h < H; h++, o += 2) s[h] = dv.getInt16(o, true) / 1e4
  const k = dv.getUint8(o++)
  const played: { hero: number; games: number }[] = []
  for (let i = 0; i < k; i++, o += 6) {
    const hero = dv.getUint8(o)
    if (hero >= H) throw new Error(`card hero index ${hero} out of range`)
    played.push({ hero, games: dv.getUint16(o + 1, true) })
  }
  const j = dv.getUint8(o++)
  o += 2 * j // never-played suggestions: not used here
  if (o !== buf.byteLength) throw new Error(`card length ${buf.byteLength}, decoded ${o}`)
  return { s, played }
}

export interface RawAccount extends Omit<Account, 'topHeroes' | 'player'> {
  topHeroes: number[]
  card: string
}

/** A candidate from /api/v1/drafter/players; null when its card cannot be read */
export function toAccount(raw: RawAccount): Account | null {
  let card
  try {
    card = decodeCard(bytesOf(raw.card))
  } catch (error) {
    console.error('[Drafter AI] card skipped:', error)
    return null
  }
  // Off-role: a fine role with under 10% of the player's games, once they have 50
  const roleGames = new Array<number>(Math.max(...ARTIFACT.heroFineRole) + 1).fill(0)
  for (const p of card.played) roleGames[ARTIFACT.heroFineRole[p.hero]] += p.games
  const total = card.played.reduce((sum, p) => sum + p.games, 0)
  const s: Record<string, number> = {}
  const offRole: Record<string, boolean> = {}
  HERO_NAMES.forEach((name, h) => {
    s[name] = card.s[h]
    if (total >= ARTIFACT.draft.offRoleMinGames && roleGames[ARTIFACT.heroFineRole[h]] < ARTIFACT.draft.offRoleShare * total) offRole[name] = true
  })
  const { card: _card, topHeroes, ...summary } = raw
  return {
    ...summary,
    topHeroes: topHeroes.map(h => HERO_NAMES[h]).filter(Boolean),
    player: { id: accountKey(raw), label: raw.name, games: raw.games, s, offRole, b2: ARTIFACT.draft.b2, b3: ARTIFACT.draft.b3 },
  }
}
