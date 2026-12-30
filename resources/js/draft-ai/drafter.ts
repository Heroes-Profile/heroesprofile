/**
 * The Drafter's AI suggestions: one call per draft step.
 *
 * The page keeps its own board (team1 = your team, team2 = the enemy, picks in the Storm League order starting
 * with firstPickTeam). Here that board becomes the search's position, where team A is whoever bans and picks
 * first, and the answer comes back keyed by Heroes Profile hero id.
 *
 * Everything runs in the visitor's browser: the models and statistics are static files under /draft-ai, so the
 * search sends nothing anywhere.
 */
import { loadAIModels, getAIRecommendations, getGenericDraftPredictions, getWinProbability, evaluatePosition, setModelBase, type AIDraftState } from './ai-inference'
import { DRAFT_SEQUENCE, type DraftData } from './types'
import { HERO_TO_IDX, HEROES } from './encoding'
import { applySelection, lineups, unavailableAt, type Selections } from './rules'

const BASE = '/draft-ai/'

import type { Tier } from './options'
import { searchHooks, personalValue, bestAssignment, playerValue, banGain, type PersonalPlayer, type DraftCoefs } from './personal/draft-personal'
import { HERO_NAMES } from './personal/card'

/** The matched players: your team's and the enemy's, with the skill model's combiner */
export interface Personal {
  ours: PersonalPlayer[]
  theirs: PersonalPlayer[]
  coefs: DraftCoefs
  /** Picked heroes the visitor has put on a player: hero name -> player id, for your team and the enemy's */
  fixed?: Record<string, string>
  fixedTheirs?: Record<string, string>
}

export type { Tier }

export interface Manifest {
  model_version: string
  /** The release's folder under /draft-ai/, e.g. 2026-12-19-3521ae8/ (cached for good; a new release is a new folder) */
  path: string
  released: string
}

export interface HeroRef {
  id: number
  name: string
}

export interface Suggestion {
  heroId: number
  /** P(the acting team wins) after taking this hero, from the search (0-1) */
  winProb: number
  /** Share of the search's root visits (0-1) */
  visits: number
}

export interface SuggestResult {
  suggestions: Suggestion[]
  /** P(the acting team wins) at this step, before acting (0-1) */
  value: number
  sims: number
  ms: number
}

export interface Position {
  /** Hero id per step taken so far, in draft order; null for a skipped ban */
  picks: (number | null)[]
  firstPickTeam: 'team1' | 'team2'
  map: string
  tier: Tier
}

const statsByTier: Partial<Record<Tier, Promise<DraftData>>> = {}
let manifestPromise: Promise<Manifest> | null = null

export function loadManifest(): Promise<Manifest> {
  manifestPromise ??= fetch(BASE + 'manifest.json').then(response => {
    if (!response.ok) throw new Error('Drafter AI manifest: ' + response.status)
    return response.json()
  })
  return manifestPromise
}

function loadStats(tier: Tier): Promise<DraftData> {
  statsByTier[tier] ??= loadManifest().then(manifest => fetch(BASE + manifest.path + 'stats-' + tier + '.json')).then(response => {
    if (!response.ok) throw new Error('Drafter AI stats: ' + response.status)
    return response.json()
  })
  return statsByTier[tier]!
}

/** Models, the manifest and one tier's statistics; resolves once the search can run */
export async function loadDrafter(tier: Tier): Promise<Manifest> {
  const manifest = await loadManifest()
  setModelBase(BASE + manifest.path + 'models/')
  await Promise.all([loadAIModels(), loadStats(tier)])
  return manifest
}

/** Heroes whose names the models know; the rest can be picked but are never suggested */
export function isModelHero(name: string): boolean {
  return HERO_TO_IDX[name] !== undefined
}

function toSelections(position: Position, namesById: Map<number, string>): Selections {
  const selections: Selections = {}
  position.picks.forEach((heroId, step) => {
    if (heroId !== null) selections[step] = namesById.get(heroId) ?? ''
  })
  return selections
}

function toState(position: Position, selections: Selections, actingTeam: 0 | 1): AIDraftState {
  const step = position.picks.length
  const state: AIDraftState = {
    team0Picks: [], team1Picks: [], bans: [],
    map: position.map, tier: position.tier, step,
    stepType: DRAFT_SEQUENCE[step]?.type ?? 'pick',
    ourTeam: actingTeam,
  }
  for (let i = 0; i < step; i++) {
    const hero = selections[i]
    if (!hero) continue
    if (DRAFT_SEQUENCE[i].type === 'ban') state.bans.push(hero)
    else if (DRAFT_SEQUENCE[i].team === 'A') state.team0Picks.push(hero)
    else state.team1Picks.push(hero)
  }
  return state
}

/**
 * Search the position for the team acting at this step.
 * rootCandidates: hero ids always evaluated at the root, besides the policy's own top heroes.
 */
export async function suggest(position: Position, heroes: HeroRef[], rootCandidates: number[] = [], topK = 15, personal: Personal | null = null): Promise<SuggestResult> {
  const started = performance.now()
  const step = position.picks.length
  if (step >= DRAFT_SEQUENCE.length) throw new Error('The draft is complete')

  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  const idsByName = new Map(heroes.map(hero => [hero.name, hero.id]))
  const draftData = await loadStats(position.tier)
  await loadAIModels()

  const selections = toSelections(position, namesById)
  const actingTeam = DRAFT_SEQUENCE[step].team
  const state = toState(position, selections, actingTeam === 'A' ? 0 : 1)
  const candidates = rootCandidates.map(id => namesById.get(id)).filter((name): name is string => !!name && isModelHero(name))
  // With matched players the search knows who is playing: at its leaves, in what it proposes, and at the root, where
  // each unplaced player's best heroes are always looked at. The acting team is yours
  const unavailable = unavailableAt(selections, step)
  const hooks = personal && personal.ours.length + personal.theirs.length > 0
    ? searchHooks(personal.ours, personal.theirs, personal.coefs, actingTeam === 'A', HEROES, at => DRAFT_SEQUENCE[at]?.type === 'ban', personal.fixed ?? {}, personal.fixedTheirs ?? {})
    : null
  if (hooks) {
    const { A, B } = lineups(selections)
    for (const hero of hooks.topHeroes(A, B, step, name => !unavailable.has(name) && isModelHero(name))) {
      if (!candidates.includes(hero)) candidates.push(hero)
    }
  }

  const { recommendations, valueEstimate, sims } = await getAIRecommendations(
    state, unavailable, actingTeam, undefined, topK, draftData,
    { rootCandidates: candidates, ...(hooks ? { adjustLeaf: hooks.adjustLeaf, proposal: hooks.proposal } : {}) },
  )
  // A ban against matched enemy players is also worth what it takes from them: how far the best option of a player
  // still without a hero drops
  let banValue = (hero: string, winProb: number): number => winProb
  if (hooks && personal && personal.theirs.length > 0 && DRAFT_SEQUENCE[step].type === 'ban') {
    const { A, B } = lineups(selections)
    const placed = new Set(Object.values(bestAssignment(actingTeam === 'A' ? B : A, personal.theirs, personal.coefs, personal.fixedTheirs ?? {}).who))
    const available = HERO_NAMES.filter(name => !unavailable.has(name))
    banValue = (hero, winProb) => withBanGain(winProb, banGain(hero, available, personal.theirs, placed, personal.coefs).gain)
  }
  return {
    suggestions: recommendations
      .filter(rec => idsByName.has(rec.hero))
      .map(rec => ({ heroId: idsByName.get(rec.hero)!, winProb: banValue(rec.hero, rec.winProb), visits: rec.prior })),
    value: valueEstimate,
    sims: sims ?? 0,
    ms: Math.round(performance.now() - started),
  }
}

/** A win chance moved by a ban's gain against the enemy's players (logit units) */
export function withBanGain(winProb: number, gain: number): number {
  const p = Math.min(Math.max(winProb, 1e-4), 1 - 1e-4)
  return 1 / (1 + Math.exp(-(Math.log(p / (1 - p)) + gain)))
}

/** The generic drafter's guess at what the acting team takes next: what people usually do here */
export async function likelyNext(position: Position, heroes: HeroRef[], topK = 5): Promise<{ heroId: number; probability: number }[]> {
  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  const idsByName = new Map(heroes.map(hero => [hero.name, hero.id]))
  await loadAIModels()
  const step = position.picks.length
  const selections = toSelections(position, namesById)
  const state = toState(position, selections, DRAFT_SEQUENCE[step].team === 'A' ? 0 : 1)
  const predictions = await getGenericDraftPredictions(state, unavailableAt(selections, step), topK)
  return predictions
    .filter(prediction => idsByName.has(prediction.hero))
    .map(prediction => ({ heroId: idsByName.get(prediction.hero)!, probability: prediction.probability }))
}

/** A finished draft: P(the first-pick team wins), from the win probability model */
export async function finalWinChance(position: Position, heroes: HeroRef[]): Promise<number> {
  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  const draftData = await loadStats(position.tier)
  await loadAIModels()
  const state = toState(position, toSelections(position, namesById), 0)
  return getWinProbability(state.team0Picks, state.team1Picks, position.map, position.tier, draftData)
}

/**
 * P(the first-pick team wins) for the position as it stands: the partial-draft model at the last action, or the
 * win probability model once both teams have five heroes. Null before any pick.
 */
export async function positionValue(position: Position, heroes: HeroRef[]): Promise<number | null> {
  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  const draftData = await loadStats(position.tier)
  await loadAIModels()
  const { A, B } = lineups(toSelections(position, namesById))
  if (A.length === 0 && B.length === 0) return null
  return evaluatePosition(A, B, position.map, position.tier, Math.max(0, position.picks.length - 1), draftData)
}

export interface EnemyGuess {
  heroId: number
  /** How likely the acting team takes this hero next (generic drafter, trained on real drafts) */
  probability: number
  /** P(the first-pick team wins) if they take it; null on bans */
  after: number | null
}

/**
 * The other team's turn: what they're likely to take next, and for picks what each would do to the position.
 */
export async function enemyTurn(position: Position, heroes: HeroRef[], topK = 10): Promise<EnemyGuess[]> {
  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  const idsByName = new Map(heroes.map(hero => [hero.name, hero.id]))
  const draftData = await loadStats(position.tier)
  await loadAIModels()
  const step = position.picks.length
  const selections = toSelections(position, namesById)
  const state = toState(position, selections, DRAFT_SEQUENCE[step].team === 'A' ? 0 : 1)
  const predictions = (await getGenericDraftPredictions(state, unavailableAt(selections, step), topK + 5))
    .filter(prediction => idsByName.has(prediction.hero))
    .slice(0, topK)
  const isPick = DRAFT_SEQUENCE[step].type === 'pick'
  return Promise.all(predictions.map(async prediction => {
    let after: number | null = null
    if (isPick) {
      // The board's own transition: a Cho or Gall pick brings its other half
      const next = applySelection(selections, step, prediction.hero)
      const { A, B } = lineups(next.selections)
      after = await evaluatePosition(A, B, position.map, position.tier, next.step - 1, draftData)
    }
    return { heroId: idsByName.get(prediction.hero)!, probability: prediction.probability, after }
  }))
}

/** Your team's and the enemy's picked heroes, by name */
function sides(position: Position, heroes: HeroRef[]): { ours: string[]; theirs: string[] } {
  const { A, B } = lineups(toSelections(position, new Map(heroes.map(hero => [hero.id, hero.name]))))
  return position.firstPickTeam === 'team1' ? { ours: A, theirs: B } : { ours: B, theirs: A }
}

/** Your team's win chance with the matched players' skill on the heroes picked so far */
export function withSkill(yourChance: number, position: Position, heroes: HeroRef[], personal: Personal | null): number {
  if (!personal || personal.ours.length + personal.theirs.length === 0) return yourChance
  const { ours, theirs } = sides(position, heroes)
  return personalValue(yourChance, ours, theirs, personal.ours, personal.theirs, personal.coefs, personal.fixed ?? {}, personal.fixedTheirs ?? {}).value
}

export interface SkillNote {
  /** The player's visible name */
  player: string
  /** Their skill on the hero against an average player, in percentage points of win chance */
  points: number
  offRole: boolean
}

/**
 * For each hero id: the matched player it suits best among those without a hero yet. Your picks look at your
 * team's players, your bans at the enemy's. Only skills of at least `minPoints` either way are noted.
 */
export function skillNotes(position: Position, heroes: HeroRef[], personal: Personal | null, heroIds: number[], ban: boolean, minPoints = 1): Record<number, SkillNote> {
  const notes: Record<number, SkillNote> = {}
  if (!personal) return notes
  const { ours, theirs } = sides(position, heroes)
  const players = ban ? personal.theirs : personal.ours
  const placed = new Set(Object.values(bestAssignment(ban ? theirs : ours, players, personal.coefs, (ban ? personal.fixedTheirs : personal.fixed) ?? {}).who))
  const pool = players.filter(player => !placed.has(player.id))
  if (pool.length === 0) return notes
  const namesById = new Map(heroes.map(hero => [hero.id, hero.name]))
  for (const id of heroIds) {
    const name = namesById.get(id)
    if (!name) continue
    const best = pool.reduce((a, b) => (playerValue(b, name) > playerValue(a, name) ? b : a))
    const points = (best.s[name] ?? 0) * 100
    if (Math.abs(points) >= minPoints) notes[id] = { player: best.label, points, offRole: !!best.offRole[name] }
  }
  return notes
}

/** Which matched player has each picked hero (the visitor's choice, otherwise the best fit): hero id -> player id */
export function whoPlays(position: Position, heroes: HeroRef[], personal: Personal | null): Record<number, string> {
  const who: Record<number, string> = {}
  if (!personal) return who
  const idsByName = new Map(heroes.map(hero => [hero.name, hero.id]))
  const { ours, theirs } = sides(position, heroes)
  const teams = [[ours, personal.ours, personal.fixed ?? {}], [theirs, personal.theirs, personal.fixedTheirs ?? {}]] as const
  for (const [picked, players, fixed] of teams) {
    for (const [hero, playerId] of Object.entries(bestAssignment(picked, players, personal.coefs, fixed).who)) {
      const id = idsByName.get(hero)
      if (id !== undefined && players.some(player => player.id === playerId)) who[id] = playerId
    }
  }
  return who
}
