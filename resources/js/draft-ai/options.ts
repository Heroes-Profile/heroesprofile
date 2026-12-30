/**
 * The small part of the suggestions the page needs before the models load: which maps the models know and
 * how Heroes Profile ranks map onto the models' skill tiers. drafter.ts (and the models) load only when used.
 */
import { MAPS } from './encoding'

export type Tier = 'low' | 'mid' | 'high'

/** The Heroes Profile ranks each tier stands for, as the Drafter's address names them (league_tier) */
export const TIER_RANKS: Record<Tier, string[]> = {
  low: ['Bronze', 'Silver'],
  mid: ['Gold', 'Platinum'],
  high: ['Diamond', 'Master'],
}

/** Rank names from the address to the models' tier: the tier most of them fall in (Wood is low); none is mid. */
export function tierFromRankNames(names: string[] | null | undefined): Tier {
  const tiers = (Object.keys(TIER_RANKS) as Tier[])
  const bucket = (name: string): Tier | null => {
    const rank = name.trim().toLowerCase()
    if (rank === 'wood') return 'low'
    return tiers.find(tier => TIER_RANKS[tier].some(known => known.toLowerCase() === rank)) ?? null
  }
  const counts: Record<Tier, number> = { low: 0, mid: 0, high: 0 }
  let known = 0
  for (const name of names || []) {
    const tier = bucket(name)
    if (tier) { counts[tier] += 1; known += 1 }
  }
  if (!known) return 'mid'
  // A tie goes to the higher tier
  return (['high', 'mid', 'low'] as Tier[]).reduce((best, tier) => (counts[tier] > counts[best] ? tier : best), 'high')
}

export function isModelMap(map: string | null | undefined): boolean {
  return !!map && MAPS.includes(map)
}
