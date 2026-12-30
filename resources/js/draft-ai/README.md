# Drafter suggestions

The suggestions on /Drafter (`components/Drafter/DrafterAi.vue`). A search (Monte Carlo tree search) looks ahead through
the rest of the draft, using a policy network for proposals, a generic drafter for the other team's moves, and win
probability models at the leaves. Everything runs in the visitor's browser with onnxruntime-web, loaded from jsDelivr at a pinned version
(`ORT_WEB_VERSION` in `ai-inference.ts`; the script tag carries its integrity hash, and the script fetches its own WASM
from the same versioned path).

- `drafter.ts` turns the Drafter's board into the search's position and back (hero ids, your team vs the enemy).
- `options.ts` is what the page needs before the models load (rank to skill tier, known maps).
- `ai-inference.ts`, `mcts-search.ts`, `rules.ts`, `encoding.ts`, `hero-roles.ts`, `model-compositions.json` are the
  search and the models' input encoding. The models are trained outside this repo.
- `public/draft-ai/manifest.json` names the current release folder; `public/draft-ai/<release>/` holds the four ONNX
  models and the per-tier statistics the win probability model reads (`stats-low|mid|high.json`).

## Updating the models

A new release is a new folder, so cached files never go stale: add `public/draft-ai/<date>-<id>/` with the models and
statistics from the same release, point `manifest.json` at it, and delete the old folder. The models and statistics must
come from the same release (the win probability model was trained on those statistics). A hero or map added to the game
needs a release that knows it; until then it can be picked but isn't suggested (`tests/js/DraftAi.spec.js` checks the
seeded heroes and maps).

## Settings and logging

`config/drafter.php`: `DRAFTER_AI_ENABLED` (false brings back the HP Draft Value drafter, `Drafter.vue`, with the
server's suggestions) and `DRAFTER_LOG_DECISIONS`. The uploader's Draft tab and `/api/v2/drafter/suggestions` are not
touched by either.

Each ban, pick, undo and finished draft is stored in `heroesprofile_logs.drafter_ai_decisions`
(`POST /api/v1/drafter/log`) with the list as shown at that moment, the map and rank the search used, and the model
release; the migration describes each column. No account, IP, BattleTag or typed name is stored: about the players
only whether any were entered, how many were matched, and their region.

## Players

`personal/` makes the search fit who is playing. The page sends the typed names to `POST /api/v1/drafter/players`
(DrafterAiController::matchPlayers), which matches them against `heroesprofile_logs.drafter_ai_accounts` and
returns each account's packed card; `card.ts` decodes it into the player's skill on every hero, `lobby.ts` decides
which slots count, and `draft-personal.ts` adds the skill to the search's leaves, its proposals and the win chance.
Nothing typed is stored.

The accounts table is filled from a published dump: `php artisan drafter:import-accounts accounts.tsv.gz`. A new dump
replaces the old rows; `personal/model-artifact.json` must come from the same skill model as the dump.
