/**
 * The draft order and the statistics the search reads: only what the search and the WP features use.
 */
export type Team = 'A' | 'B'
export type StepType = 'ban' | 'pick'

export interface DraftStep {
  team: Team
  type: StepType
  count: number
  label: string
}

/** Storm League order; team A bans and picks first. Same as the Drafter's PICK_ORDER_TEAM1_FIRST. */
export const DRAFT_SEQUENCE: DraftStep[] = [
  { team: 'A', type: 'ban', count: 1, label: 'Ban 1' },
  { team: 'B', type: 'ban', count: 1, label: 'Ban 1' },
  { team: 'A', type: 'ban', count: 1, label: 'Ban 2' },
  { team: 'B', type: 'ban', count: 1, label: 'Ban 2' },
  { team: 'A', type: 'pick', count: 1, label: 'Pick 1' },
  { team: 'B', type: 'pick', count: 1, label: 'Pick 1' },
  { team: 'B', type: 'pick', count: 1, label: 'Pick 2' },
  { team: 'A', type: 'pick', count: 1, label: 'Pick 2' },
  { team: 'A', type: 'pick', count: 1, label: 'Pick 3' },
  { team: 'B', type: 'ban', count: 1, label: 'Ban 3' },
  { team: 'A', type: 'ban', count: 1, label: 'Ban 3' },
  { team: 'B', type: 'pick', count: 1, label: 'Pick 3' },
  { team: 'B', type: 'pick', count: 1, label: 'Pick 4' },
  { team: 'A', type: 'pick', count: 1, label: 'Pick 4' },
  { team: 'A', type: 'pick', count: 1, label: 'Pick 5' },
  { team: 'B', type: 'pick', count: 1, label: 'Pick 5' },
]

type Rate = { winRate: number; games: number }

/** One skill tier's decayed aggregates (public/draft-ai/stats-<tier>.json), plus unused player fields */
export interface DraftData {
  heroStats: Record<string, { winRate: number; pickRate: number; banRate: number; games: number }>
  heroMapWinRates: Record<string, Record<string, Rate>>
  synergies: Record<string, Record<string, Rate>>
  counters: Record<string, Record<string, Rate>>
  playerStats?: Record<string, Record<string, { games: number; wins: number; winRate: number; mawp: number | null }>>
}
