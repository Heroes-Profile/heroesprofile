<template>
  <div>
    <!-- Win chance, split between the teams -->
    <div class="flex justify-between text-[0.9375rem] font-semibold mb-4">
      <span :style="{ color: teamColor(0) }">{{ $t('Blue') }} · {{ pct(chance) }}</span>
      <span :style="{ color: teamColor(1) }">{{ pct(1 - chance) }} · {{ $t('Red') }}</span>
    </div>
    <div class="flex gap-1 h-2">
      <div class="rounded transition-all" :style="{ width: 100 * chance + '%', background: teamColor(0) }"></div>
      <div class="rounded transition-all" :style="{ width: 100 * (1 - chance) + '%', background: teamColor(1) }"></div>
    </div>

    <!-- Always two lines tall so the page never shifts; longer lines are cut, full text on hover -->
    <analytics-speech-bubble class="mt-4 text-base font-medium" :edge="false" :talking="talking" :two-lines="true" :title="said.length ? fullText(said[0]) : ''" @done="talking = false">
      <div class="line-clamp-2">
        <template v-if="said.length">
          <span class="bubble-time mr-2">{{ clock(said[0].t) }}</span>
          <span class="font-bold">{{ said[0].text }}</span>
          <span v-if="said[0].why" class="bubble-why ml-1">{{ $t('Why: :why.', { why: said[0].why }) }}</span>
        </template>
        <span v-else>{{ $t('Waiting for the gates to open.') }}</span>
      </div>
    </analytics-speech-bubble>

    <!-- The two lines before it: one line each, and the space is kept even before there are two -->
    <div class="mt-2 ml-[4.5rem] h-8 text-xs opacity-60">
      <div v-for="(line, index) in said.slice(1)" :key="line.t + ':' + index" class="truncate" :title="fullText(line)">
        <span class="text-subtext mr-2">{{ clock(line.t) }}</span>
        <span>{{ line.text }}</span>
      </div>
    </div>

    <!-- The info icon level with the note, not raised as beside a heading -->
    <div class="mt-4 text-xs text-subtext inline-flex items-center gap-1 [&_.info-icon>span]:!transform-none">
      <round-image size="small" icon="fas fa-info" title="info" popupsize="large" mobileClick="true">
        <slot><p class="text-sm p-2 text-left">{{ $t("Each team's chance to win at this moment, from team levels, XP, forts and keeps destroyed, heroes dead right now and takedowns. It stays 50/50 until the gates open; \"Why\" lists what favours the leading team most.") }}</p></slot>
      </round-image>
      {{ source === 'heuristic'
        ? $t('Estimated from levels, XP, structures and deaths; not yet trained on past games.')
        : $t('Win chance from a model trained on :games games; the favourite wins about :wins times in 10.', { games: model.games.toLocaleString('en-US'), wins: Math.round(model.accuracy * 10) }) }}
    </div>

    <!-- The map and its controls -->
    <slot></slot>
  </div>
</template>

<script>
import analytics from '../../utils/analyticsFormat.js';
import { teamColor } from '../../utils/mapAssets.js';
import { translate } from '../../utils/translate';

// Win chance for the replay viewer's announcer. A logistic model over the game state at one moment,
// always from Blue's side (positive favours Blue). The nightly BigQuery job retrains it on the global
// sample and the replay data carries the current weights (win_model); these are the fallback.

const MODEL = {
  // Trained in BigQuery ML (deep_analytics.win_model) on 11,148 global games, 2026-10-15
  source: 'trained',
  games: 11148,
  accuracy: 0.725,
  intercept: 0.0071,
  weights: {
    level_diff: 0.2932,
    level_diff_late: 0.1737, // level_diff x minutes / 10
    xp_diff_k: 0.0475, // XP lead in thousands
    forts_diff: 0.3174, // enemy forts destroyed minus own forts lost
    keeps_diff: 0.368,
    dead_diff: 0.1027, // Red heroes dead minus Blue heroes dead, right now (see respawnEstimate)
    dead_diff_late: 0.0537, // dead_diff x minutes / 10
    takedown_diff: 0.03,
  },
};

// The model was trained without respawn times (BigQuery doesn't have them), counting a hero as dead for
// this long after dying; the same estimate is used here so the feature means what it did in training.
// Measured from the docs: 15 s + 1.2 s a level to 10, then 2.5 s a level, at most 75 s.
function respawnEstimate(level) {
  return Math.min(75, level <= 10 ? 15 + 1.2 * (level - 1) : 25.8 + 2.5 * (level - 10));
}

const FALLEN = { TownTownHallL2: 'fort', TownTownHallL3: 'keep' };

/** Everything the model needs, sorted once per game. */
function buildContext(data) {
  const levels = [0, 1].map(team => data.team_levels.filter(l => l.team === team).sort((a, b) => a.t - b.t));
  const total = b => b.minion + b.creep + b.structure + b.hero + b.trickle;
  const xp = [0, 1].map(team => data.xp_breakdown.filter(b => b.team === team).map(b => [b.t, total(b)]).sort((a, b) => a[0] - b[0]));
  // Structures by the team that lost them
  const fallen = data.units.filter(u => FALLEN[u.name] && u.d).map(u => ({ t: u.d[0], team: u.team, kind: FALLEN[u.name] }));
  const deaths = [...data.deaths].sort((a, b) => a.t - b.t);
  const teamOf = Object.fromEntries(data.players.map(p => [p.idx, p.team]));
  // Each death with how long the model counts it, from the victim team's level at the time
  const levelAt = (team, t) => {
    let level = 1;
    for (const l of levels[team]) {
      if (l.t > t) break;
      level = l.lvl;
    }
    return level;
  };
  const downs = deaths.map(d => ({ t: d.t, team: teamOf[d.v], until: d.t + respawnEstimate(levelAt(teamOf[d.v], d.t)) }));
  return { levels, xp, fallen, deaths, teamOf, downs, gates: data.gates_open ?? 0 };
}

function latest(series, t, pick) {
  let value = null;
  for (const item of series) {
    if (pick(item)[0] > t) break;
    value = pick(item)[1];
  }
  return value;
}

/** The feature values at game time t, from Blue's side. */
function features(ctx, t) {
  const level = team => latest(ctx.levels[team], t, l => [l.t, l.lvl]) ?? 1;
  const xp = team => latest(ctx.xp[team], t, b => b) ?? 0;
  const lost = (team, kind) => ctx.fallen.filter(f => f.team === team && f.kind === kind && f.t <= t).length;
  // Heroes in no life at t, counted only once the game has started
  const dead = team => ctx.downs.filter(d => d.team === team && d.t <= t && t < d.until).length;
  const takedowns = team => ctx.deaths.filter(d => d.t <= t && ctx.teamOf[d.v] !== team).length;
  const minutes = Math.min(t, 1800) / 600;

  const levelDiff = level(0) - level(1);
  const deadDiff = dead(1) - dead(0);
  return {
    level_diff: levelDiff,
    level_diff_late: levelDiff * minutes,
    xp_diff_k: (xp(0) - xp(1)) / 1000,
    forts_diff: lost(1, 'fort') - lost(0, 'fort'),
    keeps_diff: lost(1, 'keep') - lost(0, 'keep'),
    dead_diff: deadDiff,
    dead_diff_late: deadDiff * minutes,
    takedown_diff: takedowns(0) - takedowns(1),
    // For the commentary, not the model
    _levels: [level(0), level(1)],
    _dead: [dead(0), dead(1)],
  };
}

/** Blue's chance to win, 0..1. */
function blueChance(f, model = MODEL) {
  let z = model.intercept;
  for (const [name, weight] of Object.entries(model.weights)) z += weight * (f[name] ?? 0);
  return 1 / (1 + Math.exp(-z));
}

/** Each feature's push toward Blue (positive) or Red (negative). */
function contributions(f, model = MODEL) {
  return Object.entries(model.weights).map(([name, weight]) => ({ name, value: weight * (f[name] ?? 0) }));
}

// The "Heroes Profile" announcer: Blue's win chance for every second of the game, and lines of
// commentary at the moments worth calling out, built once per game.

const SWING_WINDOW = 20; // seconds to look back for a swing
const SWING = 0.12; // a change in win chance this big within the window is a swing
const QUIET = 150; // after this long without a line, sum up the state of the game
const CAUSE_ORDER = ['wipes', 'structures', 'levels', 'camps', 'objectives', 'kills'];
// Called out as they happen, in the feed's own words
const CALLED = ['kills', 'multikills', 'wipes', 'structures'];

function buildAnnouncer(data, events, model = MODEL) {
  const ctx = buildContext(data);
  const side = t => (t === 0 ? translate('Blue') : translate('Red'));
  const chance = [];
  const state = [];
  for (let t = 0; t <= data.length_s; t++) {
    const f = features(ctx, t);
    state.push(f);
    chance.push(t < ctx.gates ? 0.5 : blueChance(f, model));
  }

  const lines = [];
  const say = (t, text, why = null) => lines.push({ t, text, why });
  const pct = p => Math.round(p * 100) + '%';
  const favourite = p => (p >= 0.5 ? 0 : 1);
  const odds = p => (p >= 0.5 ? p : 1 - p);
  const reasons = (t, team) => why(state[t], team, model);

  const mapName = data.game_map ? (window.gameStrings?.maps?.[data.game_map] ?? data.game_map) : translate('this map');
  say(ctx.gates, translate('The gates are open on :map. Nothing separates the teams yet.', { map: mapName }));

  let lastLine = ctx.gates;
  let lastSwing = -Infinity;
  let leader = null;
  const firstTo = { 10: null, 20: null };

  const calls = new Map();
  events.filter(e => CALLED.includes(e.type)).forEach(e => {
    if (!calls.has(e.t)) calls.set(e.t, []);
    calls.get(e.t).push(e.label);
  });

  for (let t = ctx.gates + 1; t <= data.length_s; t++) {
    const p = chance[t];

    // Kills, first blood, multi-takedowns, wipes, forts and keeps
    for (const label of calls.get(t) || []) {
      say(t, label + '.');
      lastLine = t;
    }

    // First to the big talent tiers
    for (const level of [10, 20]) {
      if (firstTo[level] === null) {
        const team = [0, 1].find(k => state[t]._levels[k] >= level);
        if (team !== undefined) {
          firstTo[level] = team;
          say(t, level === 10
            ? translate(':team hit level 10 first; heroics are online.', { team: side(team) })
            : translate(':team hit level 20 first; the final talents are in.', { team: side(team) }));
          lastLine = t;
        }
      }
    }

    // Swings: a big change in a short time, explained by the biggest thing that just happened
    const before = chance[Math.max(ctx.gates, t - SWING_WINDOW)];
    if (Math.abs(p - before) >= SWING && t - lastSwing > SWING_WINDOW) {
      const gainer = p > before ? 0 : 1;
      const cause = causeOf(events, t - SWING_WINDOW, t, gainer);
      const from = gainer === 0 ? before : 1 - before;
      const to = gainer === 0 ? p : 1 - p;
      // Reasons only when the swing put them in front; otherwise they'd describe the other team's lead
      const swing = cause
        ? translate('Big swing to :team after :cause: :from to :to.', { team: side(gainer), cause, from: pct(from), to: pct(to) })
        : translate('Big swing to :team: :from to :to.', { team: side(gainer), from: pct(from), to: pct(to) });
      say(t, swing, favourite(p) === gainer ? reasons(t, gainer) : null);
      lastSwing = t;
      lastLine = t;
    }

    // A new favourite, once it has held for 10 seconds
    const now = Math.abs(p - 0.5) < 0.03 ? null : favourite(p);
    if (now !== null && now !== leader && t >= ctx.gates + 10 && favourite(chance[t - 10]) === now && Math.abs(chance[t - 10] - 0.5) >= 0.03) {
      if (leader !== null) {
        say(t, translate(':team are now favoured at :chance.', { team: side(now), chance: pct(odds(p)) }), reasons(t, now));
        lastLine = t;
      }
      leader = now;
    }

    // Quiet stretch: sum up
    if (t - lastLine >= QUIET) {
      const team = favourite(p);
      const r = reasons(t, team);
      say(t, odds(p) < 0.55
        ? translate('Still close: :blue :blueChance, :red :redChance.', { blue: side(0), blueChance: pct(p), red: side(1), redChance: pct(1 - p) })
        : translate(':team favoured at :chance.', { team: side(team), chance: pct(odds(p)) }), r);
      lastLine = t;
    }
  }

  return { chance, lines, source: model.source };
}

// The most telling event in (from, to] that helped `team`, for a swing line
function causeOf(events, from, to, team) {
  const recent = events.filter(e => e.t > from && e.t <= to && e.team === team);
  for (const type of CAUSE_ORDER) {
    const hit = recent.filter(e => e.type === type);
    if (hit.length === 0) continue;
    if (type === 'kills') return hit.length === 1 ? translate('a kill') : translate(':count kills', { count: hit.length });
    return hit[hit.length - 1].label;
  }
  return null;
}

// Why `team` is ahead, from the biggest contributions in its favour, in plain words
function why(f, team, model = MODEL) {
  const sign = team === 0 ? 1 : -1;
  const grouped = {};
  for (const c of contributions(f, model)) {
    const key = c.name.replace(/_late$/, '');
    grouped[key] = (grouped[key] || 0) + c.value * sign;
  }
  const phrase = {
    level_diff: () => plural(Math.abs(f.level_diff), translate('1 level ahead'), translate(':count levels ahead')),
    xp_diff_k: () => translate(':xpk XP ahead', { xp: Math.abs(f.xp_diff_k).toFixed(1) }),
    forts_diff: () => plural(Math.abs(f.forts_diff), translate('1 more fort taken'), translate(':count more forts taken')),
    keeps_diff: () => plural(Math.abs(f.keeps_diff), translate('1 more keep taken'), translate(':count more keeps taken')),
    dead_diff: () => plural(Math.abs(f.dead_diff), translate('1 more enemy hero dead right now'), translate(':count more enemy heroes dead right now')),
    takedown_diff: () => plural(Math.abs(f.takedown_diff), translate('1 more takedown'), translate(':count more takedowns')),
  };
  const top = Object.entries(grouped)
    .filter(([key, value]) => value > 0.05 && phrase[key])
    .sort((a, b) => b[1] - a[1])
    .slice(0, 3)
    .map(([key]) => phrase[key]());
  return top.length ? top.join(', ') : null;
}

// one: the phrase for 1, already translated; many: the phrase with :count, already translated
function plural(n, one, many) {
  return n === 1 ? one : many.replaceAll(':count', n);
}

// "Heroes Profile", the replay announcer: each team's chance to win as the game goes, and a line
// of commentary when something changes it. `t` is whole game seconds.
export default {
  name: 'AnalyticsReplayAnnouncer',
  mixins: [analytics],
  props: {
    data: Object,
    events: Array,
    t: Number,
  },
  data() {
    return {
      talking: false,
    };
  },
  watch: {
    // A new latest line: say it. Restart the animation if it's already running.
    latestKey(now, before) {
      if (now === before || now === null) return;
      this.talking = false;
      this.$nextTick(() => {
        requestAnimationFrame(() => {
          this.talking = true;
        });
      });
    },
  },
  computed: {
    latestKey() {
      const line = this.said[0];
      return line ? line.t + ':' + line.text : null;
    },
    // Built once per game
    announcer() {
      return buildAnnouncer(this.data, this.events, this.model);
    },
    source() {
      return this.announcer.source;
    },
    // Tonight's retrained weights when the server has them, else the built-in ones
    model() {
      const m = this.data.win_model;
      return m && Object.keys(MODEL.weights).every(name => name in m.weights) ? { ...m, source: 'trained' } : MODEL;
    },
    chance() {
      const series = this.announcer.chance;
      return series[Math.max(0, Math.min(series.length - 1, this.t))] ?? 0.5;
    },
    said() {
      return this.announcer.lines.filter(line => line.t <= this.t).slice(-3).reverse();
    },
  },
  methods: {
    teamColor,
    fullText(line) {
      return this.clock(line.t) + ' ' + line.text + (line.why ? ' Why: ' + line.why + '.' : '');
    },
    pct(p) {
      return Math.round(p * 100) + '%';
    },
  },
};
</script>

<style scoped>
.bubble-time,
.bubble-why {
  color: #a1a9b5;
}
</style>
