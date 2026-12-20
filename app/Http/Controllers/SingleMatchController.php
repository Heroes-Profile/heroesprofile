<?php

namespace App\Http\Controllers;

use App\Models\Award;
use App\Models\BattlenetAccount;
use App\Models\Battletag;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\MMRTypeID;
use App\Rules\ReplayIDValidation;
use App\Services\GlobalDataService;
use App\Support\AnalyticalDb;
use App\Support\GameLength;
use App\Support\MmrStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SingleMatchController extends Controller
{
    private const SCORE_COLUMNS = ['level', 'kills', 'assists', 'takedowns', 'deaths', 'highest_kill_streak', 'hero_damage', 'siege_damage', 'structure_damage', 'minion_damage', 'creep_damage', 'summon_damage', 'time_cc_enemy_heroes', 'healing', 'self_healing', 'damage_taken', 'experience_contribution', 'town_kills', 'time_spent_dead', 'merc_camp_captures', 'watch_tower_captures', 'meta_experience', 'protection_allies', 'silencing_enemies', 'rooting_enemies', 'stunning_enemies', 'clutch_heals', 'escapes', 'vengeance', 'outnumbered_deaths', 'teamfight_escapes', 'teamfight_healing', 'teamfight_damage_taken', 'teamfight_hero_damage', 'multikill', 'physical_damage', 'spell_damage', 'regen_globes', 'first_to_ten'];

    private const TALENT_COLUMNS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    private $esport;

    private $schema;

    /**
     * Whether battletags keep their discriminator.
     *
     * The site's match page shows `Zemill`, so this strips `#1940` by default. An
     * API caller needs the whole thing — it is the only form that identifies a
     * player uniquely, and every other player endpoint takes one as input.
     *
     * Deliberately a setter rather than a request flag: `$esport` is read from the
     * request, and doing the same here would let anyone unmask players on the
     * public match page with a query string.
     */
    private bool $fullBattletags = false;

    /**
     * The battletag as this caller should see it. Private accounts never reach
     * here — they are nulled before this point.
     */
    private function displayBattletag(?string $battletag): ?string
    {
        if ($battletag === null) {
            return null;
        }

        return $this->fullBattletags ? $battletag : explode('#', $battletag)[0];
    }

    /** Null until the game is rated */
    private function mmr($rating): ?float
    {
        return $rating === null ? null : round(1800 + 40 * $rating);
    }

    /** The rank tier an MMR falls in, for its game type and MMR type; null without a breakdown */
    private function rankTier($gameType, $mmrType, ?float $mmr): ?string
    {
        if ($mmr === null || $mmrType === null) {
            return null;
        }
        $tiers = $this->globalDataService->getRankTiers($gameType, $mmrType);

        return isset($tiers['bronze']) ? ($this->globalDataService->calculateSubTier($tiers, $mmr) ?: null) : null;
    }

    private function mmrChange($rating, $change): ?float
    {
        return $rating === null ? null : round($change, 2);
    }

    /** Whether the game's MMR has been calculated yet, for the match page to check until it is */
    public function getMmrStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'replayID' => ['required', 'integer', new ReplayIDValidation],
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'failure to validate inputs'], 422);
        }

        $replayID = (int) $request['replayID'];

        if (! $this->globalDataService->canViewMatchReplay($replayID)) {
            return $this->denyUnauthorizedCustomMatch();
        }

        $mmrRan = AnalyticalDb::rows('SELECT mmr_status FROM hp.games WHERE '.$this->analyticalDbReplayWhere($replayID).' LIMIT 1')->first()?->mmr_status;

        return ['mmr_status' => MmrStatus::of($mmrRan)];
    }

    public function withFullBattletags(): self
    {
        $this->fullBattletags = true;

        return $this;
    }

    public function showWithoutEsport(Request $request, $replayID)
    {
        $validationRules = [
            'replayID' => ['required', 'integer', new ReplayIDValidation],
        ];

        $validator = Validator::make(compact('replayID'), $validationRules);
        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        // A second copy of a game already stored
        if ($keptReplayID = $this->globalDataService->duplicateOf((int) $replayID)) {
            return \Redirect::to('/Match/Single/'.$keptReplayID, 301);
        }

        if (! $this->globalDataService->canViewMatchReplay($replayID)) {
            return $this->denyUnauthorizedCustomMatch();
        }

        return view('singleMatch')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'esport' => null,
            'replayID' => $replayID,
            'tournament' => null,
            // For the replay viewer button (any Battle.net login): per user, so it stays out of the shared match data
            'replayViewerAllowed' => Auth::check(),
            'analyticsCutover' => config('analytics.cutover'),
        ]);
    }

    public function showWithEsport(Request $request, $esport, $replayID)
    {
        $validationRules = [
            'esport' => 'required|in:NGS,CCL,MastersClash,HeroesInternational',
            'replayID' => 'required|integer',
            'tournament' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('esport') === 'HeroesInternational'),
                'in:main,nationscup',
            ],
        ];

        $validator = Validator::make(compact('esport', 'replayID'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => compact('esport', 'replayID'),
                    'status' => 'failure to validate inputs',
                ];
            }

        }

        return view('singleMatch')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'esport' => $esport,
            'replayID' => $replayID,
            'tournament' => $request['tournament'],
        ]);
    }

    public function getData(Request $request)
    {

        $validationRules = [
            'esport' => 'nullable|in:NGS,CCL,MastersClash,Other,HeroesInternational',
            'series' => 'nullable|string',
            'tournament' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('esport') === 'HeroesInternational'),
                'in:main,nationscup',
            ],
            'replayID' => [
                'required',
                'integer',
                function ($attribute, $value, $fail) use ($request) {
                    if (is_null($request->input('esport'))) {
                        $validator = new ReplayIDValidation;
                        if (! $validator->passes($attribute, $value)) {
                            $fail($validator->message());
                        }
                    }
                },
            ],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        // JSON in every environment, not a redirect home that hands the page the home page's HTML. Still a 200, as /api/v1
        // has always answered it (the old design reads it); the page shows a missing match for it
        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $this->esport = $request['esport'];
        $replayID = $request['replayID'];

        if (is_null($this->esport) && ! $this->globalDataService->canViewMatchReplay($replayID)) {
            return $this->denyUnauthorizedCustomMatch();
        }

        $this->schema = 'heroesprofile';

        $tournament = $request['tournament'];

        if ($this->esport == 'MastersClash') {
            $this->schema .= '_mcl';
        } elseif ($this->esport == 'Other') {
            $this->schema .= '_ml';
        } elseif ($this->esport == 'HeroesInternational') {
            if ($tournament == 'main') {
                $this->schema .= '_hi';
            } elseif ($tournament == 'nationscup') {
                $this->schema .= '_hi_nc';
            }

        } elseif ($this->esport) {
            $this->schema .= '_'.strtolower($this->esport);
        }

        $playerCount = $this->esport
            ? DB::table($this->schema.'.player')->where('replayID', $replayID)->count()
            : (int) AnalyticalDb::rows('SELECT count() AS players FROM hp.games WHERE replay_id = '.(int) $replayID)->first()->players;

        if ($playerCount < 10) {
            return response()->json([
                'status' => 'incomplete',
            ], 404);
        }

        $result = $this->esport ? DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.battletags', $this->schema.'.battletags.player_id', '=', $this->schema.'.player.battletag')
            ->join($this->schema.'.scores', function ($join) {
                $join->on($this->schema.'.scores.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.scores.battletag', '=', $this->schema.'.player.battletag');
            })
            ->join($this->schema.'.talents', function ($join) {
                $join->on($this->schema.'.talents.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.talents.battletag', '=', $this->schema.'.player.battletag');
            })
            ->select([
                $this->schema.'.replay.game_date',
                $this->schema.'.replay.game_map',
                $this->schema.'.replay.game_length',
                $this->schema.'.replay.region',
                $this->schema.'.player.winner',
                $this->schema.'.player.blizz_id',
                $this->schema.'.player.hero',
                $this->schema.'.player.team',
                $this->schema.'.player.hero_level',
                $this->schema.'.battletags.battletag',
                $this->schema.'.scores.level',
                $this->schema.'.scores.kills',
                $this->schema.'.scores.assists',
                $this->schema.'.scores.takedowns',
                $this->schema.'.scores.deaths',
                $this->schema.'.scores.highest_kill_streak',
                $this->schema.'.scores.hero_damage',
                $this->schema.'.scores.siege_damage',
                $this->schema.'.scores.structure_damage',
                $this->schema.'.scores.minion_damage',
                $this->schema.'.scores.creep_damage',
                $this->schema.'.scores.summon_damage',
                $this->schema.'.scores.time_cc_enemy_heroes',
                $this->schema.'.scores.healing',
                $this->schema.'.scores.self_healing',
                $this->schema.'.scores.damage_taken',
                $this->schema.'.scores.experience_contribution',
                $this->schema.'.scores.town_kills',
                $this->schema.'.scores.time_spent_dead',
                $this->schema.'.scores.merc_camp_captures',
                $this->schema.'.scores.watch_tower_captures',
                $this->schema.'.scores.meta_experience',
                $this->schema.'.scores.protection_allies',
                $this->schema.'.scores.silencing_enemies',
                $this->schema.'.scores.rooting_enemies',
                $this->schema.'.scores.stunning_enemies',
                $this->schema.'.scores.clutch_heals',
                $this->schema.'.scores.escapes',
                $this->schema.'.scores.vengeance',
                $this->schema.'.scores.outnumbered_deaths',
                $this->schema.'.scores.teamfight_escapes',
                $this->schema.'.scores.teamfight_healing',
                $this->schema.'.scores.teamfight_damage_taken',
                $this->schema.'.scores.teamfight_hero_damage',
                $this->schema.'.scores.multikill',
                $this->schema.'.scores.physical_damage',
                $this->schema.'.scores.spell_damage',
                $this->schema.'.scores.regen_globes',
                $this->schema.'.scores.first_to_ten',
                $this->schema.'.talents.level_one AS level_one',
                $this->schema.'.talents.level_four AS level_four',
                $this->schema.'.talents.level_seven AS level_seven',
                $this->schema.'.talents.level_ten AS level_ten',
                $this->schema.'.talents.level_thirteen AS level_thirteen',
                $this->schema.'.talents.level_sixteen AS level_sixteen',
                $this->schema.'.talents.level_twenty AS level_twenty',
            ])
            ->when(! $this->esport, function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.game_type',
                    $this->schema.'.replay.date_added',
                    $this->schema.'.replay.mmr_ran',
                    $this->schema.'.player.player_conservative_rating',
                    $this->schema.'.player.player_change',
                    $this->schema.'.player.hero_conservative_rating',
                    $this->schema.'.player.hero_change',
                    $this->schema.'.player.role_conservative_rating',
                    $this->schema.'.player.role_change',
                    $this->schema.'.player.map_conservative_rating',
                    $this->schema.'.player.map_change',
                    $this->schema.'.player.mastery_taunt',
                    $this->schema.'.battletags.account_level',
                    $this->schema.'.scores.match_award',
                    $this->schema.'.scores.time_on_fire',
                    $this->schema.'.player.party',
                ]);
            })
            ->when($this->esport == 'NGS' || $this->esport == 'MastersClash', function ($query) {
                return $query->addSelect([
                    $this->schema.'.player.mastery_tier as mastery_taunt',
                    $this->schema.'.player.team_name',
                    $this->schema.'.replay.first_pick',

                ]);
            })
            ->when($this->esport == 'CCL' || $this->esport == 'HeroesInternational' || $this->esport == 'Other', function ($query) {
                return $query->addSelect([
                    $this->schema.'.player.mastery_tier as mastery_taunt',
                    $this->schema.'.player.team_id',
                    $this->schema.'.replay.first_pick',

                ]);
            })
            ->where($this->schema.'.replay.replayID', $replayID)
            ->orderBy('team', 'ASC')
            // ->toSql();
            ->get()
            : $this->analyticalDbPlayers((int) $replayID);

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $maps = $this->globalDataService->getAllMapsKeyed();

        $replayDownloadBlocked = false;
        if (Auth::check()) {
            $authBattletag = Auth::user()->battletag;
            if (is_string($authBattletag) && $authBattletag !== '') {
                $replayDownloadBlocked = BattletagNotAllowedDownloadReplay::query()
                    ->where('battletag', $authBattletag)
                    ->exists();
            }
        }

        $groupedData = $result->groupBy('replayID')->map(function ($replayGroup) use ($result, $talentData, $heroData, $maps, $replayID, $replayDownloadBlocked) {
            $totalSeconds = GameLength::played($replayGroup[0]->game_length, $this->esport ? null : $replayGroup[0]->game_type);
            $minutes = floor($totalSeconds / 60);
            $seconds = $totalSeconds % 60;
            $timeFormat = "$minutes minutes $seconds seconds";
            $region = $replayGroup[0]->region;

            $team_names = $this->esport ? $this->getTeamNames($result) : null;

            if ($this->esport == 'NGS') {
                if (is_null($team_names['team_one'])) {
                    $team_names['team_one'] = $this->lookupTeamFromPlayerResults($result, 0);
                }
                if (is_null($team_names['team_two'])) {
                    $team_names['team_two'] = $this->lookupTeamFromPlayerResults($result, 1);
                }
            }

            $replayDetails = [
                'region' => $replayGroup[0]->region,
                'downloadable' => ! $this->esport ? $this->globalDataService->replayFileIsRetained($replayGroup[0]->date_added) : null,
                'replay_download_blocked' => $replayDownloadBlocked,
                'game_type' => ! $this->esport ? $this->globalDataService->getGameTypeIDtoString()[$replayGroup[0]->game_type]['name'] : null,
                // For links to the MMR page, which takes ?game_type= by short name
                'game_type_short' => ! $this->esport ? $this->globalDataService->getGameTypeIDtoString()[$replayGroup[0]->game_type]['short_name'] : null,
                'game_date' => $replayGroup[0]->game_date,
                // Null for esports, which have no MMR
                'mmr_status' => $this->esport ? null : MmrStatus::of($replayGroup[0]->mmr_ran),
                'game_map' => $maps[$replayGroup[0]->game_map],
                'game_length' => $timeFormat,
                'winner' => ($replayGroup[0]->team == 0 && $replayGroup[0]->winner == 1) ? 0 : 1,
                'players' => [],
                'replay_bans' => $this->globalDataService->getReplayBans($replayID, $this->schema),
                'draft_order' => $this->esport != 'CCL' && $this->esport != 'MastersClash' && $this->esport != 'HeroesInternational' ? $this->getDraftOrder($replayID, $heroData) : null,
                // Esports replay IDs are their own; hp.experience only has main-site games
                'experience_breakdown' => $this->esport ? null : $this->getExperienceBreakdown($replayID),
                'team_names' => $team_names,
                'map_bans' => ($this->esport && $this->esport != 'Other') ? $this->getMapBans($replayID, $maps, $team_names, $result) : null,
                'first_pick' => $this->esport ? $replayGroup[0]->first_pick : null,
                'match_games' => $this->esport ? $this->getMatchGames($replayID, $maps) : null,
            ];

            // Looked up once for the ten players rather than per player.
            $awards = $this->esport ? collect() : Award::whereIn('award_id', $replayGroup->pluck('match_award')->filter()->unique())->get()->keyBy('award_id');
            $siteFlairIds = $this->esport ? [] : BattlenetAccount::without(['patreonAccount', 'userSettings'])
                ->where('region', $region)
                ->whereIn('blizz_id', $replayGroup->pluck('blizz_id')->unique())
                ->whereHas('patreonAccount', fn ($query) => $query->where('site_flair', 1))
                ->pluck('blizz_id')
                ->flip()
                ->all();

            // Hero, role and map MMR types are looked up by name
            $gameType = $this->esport ? null : $replayGroup[0]->game_type;
            $mmrTypes = $this->esport ? collect() : MMRTypeID::pluck('mmr_type_id', 'name');
            $mapMmrType = $this->esport ? null : $mmrTypes->get($maps[$replayGroup[0]->game_map]->name ?? null);

            $replayDetails['players'] = $replayGroup->groupBy('team')->map(function ($teamGroup) use ($heroData, $talentData, $region, $awards, $siteFlairIds, $gameType, $mmrTypes, $mapMmrType) {
                return $teamGroup->map(function ($row) use ($heroData, $talentData, $region, $awards, $siteFlairIds, $gameType, $mmrTypes, $mapMmrType) {
                    $hero_level_calculated = $row->hero_level;
                    $avg_hero_level = $row->hero_level;

                    if ($row->mastery_taunt == 1) {
                        $hero_level_calculated = '15-25';
                        $avg_hero_level = 20;

                    } elseif ($row->mastery_taunt == 2) {
                        $hero_level_calculated = '25-50';
                        $avg_hero_level = 37.5;

                    } elseif ($row->mastery_taunt == 3) {
                        $hero_level_calculated = '50-75';
                        $avg_hero_level = 62.5;

                    } elseif ($row->mastery_taunt == 4) {
                        $hero_level_calculated = '75-100';
                        $avg_hero_level = 87.5;

                    } elseif ($row->mastery_taunt == 5) {
                        $hero_level_calculated = '100+';
                        $avg_hero_level = 100;

                    }
                    $blizz_id = $row->blizz_id;

                    $containsAccount = $this->globalDataService->isHiddenFrom($blizz_id, $region, Auth::user());

                    if ($row->level_one) {
                        if ($row->level_one != 0) {
                            $row->level_one = $talentData->has($row->level_one) ? $talentData[$row->level_one] : null;
                        }
                    }

                    if ($row->level_four) {
                        if ($row->level_four != 0) {
                            $row->level_four = $talentData->has($row->level_four) ? $talentData[$row->level_four] : null;
                        }
                    }

                    if ($row->level_seven) {
                        if ($row->level_seven != 0) {
                            $row->level_seven = $talentData->has($row->level_seven) ? $talentData[$row->level_seven] : null;
                        }
                    }

                    if ($row->level_ten) {
                        if ($row->level_ten != 0) {
                            $row->level_ten = $talentData->has($row->level_ten) ? $talentData[$row->level_ten] : null;
                        }
                    }

                    if ($row->level_thirteen) {
                        if ($row->level_thirteen != 0) {
                            $row->level_thirteen = $talentData->has($row->level_thirteen) ? $talentData[$row->level_thirteen] : null;
                        }
                    }

                    if ($row->level_sixteen) {
                        if ($row->level_sixteen != 0) {
                            $row->level_sixteen = $talentData->has($row->level_sixteen) ? $talentData[$row->level_sixteen] : null;
                        }
                    }

                    if ($row->level_twenty) {
                        if ($row->level_twenty != 0) {
                            $row->level_twenty = $talentData->has($row->level_twenty) ? $talentData[$row->level_twenty] : null;
                        }
                    }

                    $blizz_id = $this->esport ? $row->blizz_id : ($containsAccount ? null : $row->blizz_id);

                    return [
                        'check' => $containsAccount,
                        'region' => $this->esport ? $region : ($containsAccount ? null : $region),
                        'battletag' => $this->esport ? explode('#', $row->battletag)[0] : ($containsAccount ? null : $this->displayBattletag($row->battletag)),
                        'blizz_id' => $blizz_id,
                        'hp_owner' => $row->battletag == 'Zemill#1940' && $this->globalDataService->showOwnerFlair($blizz_id, $region),
                        'winner' => $row->winner,
                        'team' => $row->team,
                        'party' => ! $this->esport ? $row->party : null,
                        'hero' => $heroData[$row->hero],
                        'patreon_subscriber' => ! $this->esport
                            ? $blizz_id !== null && isset($siteFlairIds[$blizz_id]) && ! $this->globalDataService->isFlairHidden('patreon', $blizz_id, $region)
                            : null,
                        'match_award' => ! $this->esport ? $awards->get($row->match_award) : null,
                        'hero_level' => $containsAccount ? null : $hero_level_calculated,
                        'avg_hero_level' => $containsAccount ? null : $avg_hero_level,
                        'account_level' => ($this->esport || $containsAccount) ? null : $row->account_level,
                        'player_conservative_rating' => ($this->esport || $containsAccount) ? null : $row->player_conservative_rating,
                        'player_mmr' => ($this->esport || $containsAccount) ? null : $this->mmr($row->player_conservative_rating),
                        'player_change' => ($this->esport || $containsAccount) ? null : $this->mmrChange($row->player_conservative_rating, $row->player_change),
                        'hero_conservative_rating' => ($this->esport || $containsAccount) ? null : $row->hero_conservative_rating,
                        'hero_mmr' => ($this->esport || $containsAccount) ? null : $this->mmr($row->hero_conservative_rating),
                        'hero_change' => ($this->esport || $containsAccount) ? null : $this->mmrChange($row->hero_conservative_rating, $row->hero_change),
                        'role_conservative_rating' => ($this->esport || $containsAccount) ? null : $row->role_conservative_rating,
                        'role_mmr' => ($this->esport || $containsAccount) ? null : $this->mmr($row->role_conservative_rating),
                        'role_change' => ($this->esport || $containsAccount) ? null : $this->mmrChange($row->role_conservative_rating, $row->role_change),
                        // Null for brawls and games the map MMR hasn't reached
                        'map_mmr' => ($this->esport || $containsAccount) ? null : $this->mmr($row->map_conservative_rating),
                        'map_change' => ($this->esport || $containsAccount) ? null : $this->mmrChange($row->map_conservative_rating, $row->map_change),
                        'player_rank' => ($this->esport || $containsAccount) ? null : $this->rankTier($gameType, 10000, $this->mmr($row->player_conservative_rating)),
                        'hero_rank' => ($this->esport || $containsAccount) ? null : $this->rankTier($gameType, $mmrTypes->get($heroData[$row->hero]->name), $this->mmr($row->hero_conservative_rating)),
                        'role_rank' => ($this->esport || $containsAccount) ? null : $this->rankTier($gameType, $mmrTypes->get($heroData[$row->hero]->new_role), $this->mmr($row->role_conservative_rating)),
                        'map_rank' => ($this->esport || $containsAccount) ? null : $this->rankTier($gameType, $mapMmrType, $this->mmr($row->map_conservative_rating)),
                        'score' => [
                            'level' => $row->level,
                            'takedowns' => $row->takedowns,
                            'kills' => $row->kills,
                            'deaths' => $row->deaths,
                            'siege_damage' => $row->siege_damage,
                            'hero_damage' => $row->hero_damage,
                            'assists' => $row->assists,
                            'highest_kill_streak' => $row->highest_kill_streak,
                            'structure_damage' => $row->structure_damage,
                            'minion_damage' => $row->minion_damage,
                            'creep_damage' => $row->creep_damage,
                            'summon_damage' => $row->summon_damage,
                            'time_cc_enemy_heroes' => $row->time_cc_enemy_heroes,
                            'healing' => $row->healing,
                            'self_healing' => $row->self_healing,
                            'total_healing' => $row->healing + $row->self_healing,
                            'damage_taken' => $row->damage_taken,
                            'experience_contribution' => $row->experience_contribution,
                            'town_kills' => $row->town_kills,
                            'time_spent_dead' => $row->time_spent_dead,
                            'merc_camp_captures' => $row->merc_camp_captures,
                            'watch_tower_captures' => $row->watch_tower_captures,
                            'meta_experience' => $row->meta_experience,
                            'match_award' => ! $this->esport ? $row->match_award : null,
                            'protection_allies' => $row->protection_allies,
                            'silencing_enemies' => $row->silencing_enemies,
                            'rooting_enemies' => $row->rooting_enemies,
                            'stunning_enemies' => $row->stunning_enemies,
                            'clutch_heals' => $row->clutch_heals,
                            'escapes' => $row->escapes,
                            'vengeance' => $row->vengeance,
                            'outnumbered_deaths' => $row->outnumbered_deaths,
                            'teamfight_escapes' => $row->teamfight_escapes,
                            'teamfight_healing' => $row->teamfight_healing,
                            'teamfight_damage_taken' => $row->teamfight_damage_taken,
                            'teamfight_hero_damage' => $row->teamfight_hero_damage,
                            'multikill' => $row->multikill,
                            'physical_damage' => $row->physical_damage,
                            'spell_damage' => $row->spell_damage,
                            'regen_globes' => $row->regen_globes,
                            'first_to_ten' => $row->first_to_ten,
                            'time_on_fire' => ! $this->esport ? $row->time_on_fire : null,
                        ],
                        'talents' => [
                            'level_one' => $row->level_one,
                            'level_four' => $row->level_four,
                            'level_seven' => $row->level_seven,
                            'level_ten' => $row->level_ten,
                            'level_thirteen' => $row->level_thirteen,
                            'level_sixteen' => $row->level_sixteen,
                            'level_twenty' => $row->level_twenty,
                        ],

                    ];
                });
            })->toArray();
            $replayDetails['players'] = $this->updatePartyData($replayDetails['players']);
            $replayDetails['players'] = $this->calculateHPScore($replayDetails['players']);

            return $replayDetails;
        });
        $groupedData = array_values($groupedData->toArray());

        if (empty($groupedData)) {
            return response()->json(['status' => 'Replay data not found'], 404);
        }

        return $groupedData[0];
    }

    private function updatePartyData(&$playerArray)
    {
        foreach ([0, 1] as $team) {
            $partyArray = [];

            foreach ($playerArray[$team] as &$playerData) {
                if ($playerData['party'] != '' && $playerData['party'] != 0 && ! array_key_exists($playerData['party'], $partyArray)) {
                    $partyArray[$playerData['party']] = GlobalDataService::PARTY_COLORS[$team][count($partyArray)] ?? null;
                }
                $playerData['party'] = ($playerData['party'] != '' && $playerData['party'] != 0) ? $partyArray[$playerData['party']] : null;
            }

            unset($playerData);
        }

        return $playerArray;
    }

    private function calculateHPScore($playerArray)
    {
        $killsArray = [];
        $assistsArray = [];
        $takedownsArray = [];
        $deathsArray = [];
        $timeSpentDeadArray = [];
        $experienceArray = [];
        $siegeArray = [];
        $heroDamageArray = [];
        $healingArray = [];
        $selfHealingArray = [];
        $mercsArray = [];
        $watchTowerArray = [];
        $damageTakenArray = [];

        $counter = 0;

        foreach ($playerArray[0] as $player => $playerData) {
            $killsArray[$counter] = $playerData['score']['kills'];
            $assistsArray[$counter] = $playerData['score']['assists'];
            $takedownsArray[$counter] = $playerData['score']['takedowns'];
            $deathsArray[$counter] = $playerData['score']['deaths'];
            $timeSpentDeadArray[$counter] = $playerData['score']['time_spent_dead'];
            $experienceArray[$counter] = $playerData['score']['experience_contribution'];
            $siegeArray[$counter] = $playerData['score']['siege_damage'];
            $heroDamageArray[$counter] = $playerData['score']['hero_damage'];
            $healingArray[$counter] = $playerData['score']['healing'];
            $selfHealingArray[$counter] = $playerData['score']['self_healing'];
            $mercsArray[$counter] = $playerData['score']['merc_camp_captures'];
            $watchTowerArray[$counter] = $playerData['score']['watch_tower_captures'];
            $damageTakenArray[$counter] = $playerData['score']['damage_taken'];

            $counter++;
        }

        foreach ($playerArray[1] as $player => $playerData) {
            $killsArray[$counter] = $playerData['score']['kills'];
            $assistsArray[$counter] = $playerData['score']['assists'];
            $takedownsArray[$counter] = $playerData['score']['takedowns'];
            $deathsArray[$counter] = $playerData['score']['deaths'];
            $timeSpentDeadArray[$counter] = $playerData['score']['time_spent_dead'];
            $experienceArray[$counter] = $playerData['score']['experience_contribution'];
            $siegeArray[$counter] = $playerData['score']['siege_damage'];
            $heroDamageArray[$counter] = $playerData['score']['hero_damage'];
            $healingArray[$counter] = $playerData['score']['healing'];
            $selfHealingArray[$counter] = $playerData['score']['self_healing'];
            $mercsArray[$counter] = $playerData['score']['merc_camp_captures'];
            $watchTowerArray[$counter] = $playerData['score']['watch_tower_captures'];
            $damageTakenArray[$counter] = $playerData['score']['damage_taken'];

            $counter++;
        }

        $killsArray = array_unique($killsArray);
        $assistsArray = array_unique($assistsArray);
        $takedownsArray = array_unique($takedownsArray);
        $deathsArray = array_unique($deathsArray);
        $timeSpentDeadArray = array_unique($timeSpentDeadArray);
        $experienceArray = array_unique($experienceArray);
        $siegeArray = array_unique($siegeArray);
        $heroDamageArray = array_unique($heroDamageArray);
        $healingArray = array_unique($healingArray);
        $selfHealingArray = array_unique($selfHealingArray);
        $mercsArray = array_unique($mercsArray);
        $watchTowerArray = array_unique($watchTowerArray);
        $damageTakenArray = array_unique($damageTakenArray);

        $warrdamageTakenArray = $damageTakenArray;

        sort($killsArray);
        sort($assistsArray);
        sort($takedownsArray);
        rsort($deathsArray);
        rsort($timeSpentDeadArray);
        sort($experienceArray);
        sort($siegeArray);
        sort($heroDamageArray);
        sort($healingArray);
        sort($selfHealingArray);
        sort($mercsArray);
        sort($watchTowerArray);
        rsort($damageTakenArray);
        sort($warrdamageTakenArray);

        $highest_kills = max($killsArray);
        $highest_takedowns = max($takedownsArray);
        $lowest_deaths = min($deathsArray);
        $highest_hero_damage = max($heroDamageArray);
        $highest_siege_damage = max($siegeArray);
        $highest_healing = max($healingArray);
        $highest_damage_taken = max($damageTakenArray);
        $highest_experience_contribution = max($experienceArray);

        foreach ($playerArray[0] as $player => $data) {
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $killsArray, 'kills');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $assistsArray, 'assists');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $deathsArray, 'deaths');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $timeSpentDeadArray, 'time_spent_dead');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $experienceArray, 'experience_contribution');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $siegeArray, 'siege_damage');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $healingArray, 'healing');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $selfHealingArray, 'self_healing');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $mercsArray, 'merc_camp_captures');
            $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $watchTowerArray, 'watch_tower_captures');

            if ($data['hero']['new_role'] == 'Tank') {
                $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $warrdamageTakenArray, 'damage_taken');
            } else {
                $playerArray[0] = $this->setRankValue($playerArray[0], $data['score'], $player, $damageTakenArray, 'damage_taken');
            }
        }

        foreach ($playerArray[1] as $player => $data) {
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $killsArray, 'kills');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $assistsArray, 'assists');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $deathsArray, 'deaths');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $timeSpentDeadArray, 'time_spent_dead');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $experienceArray, 'experience_contribution');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $siegeArray, 'siege_damage');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $healingArray, 'healing');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $selfHealingArray, 'self_healing');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $mercsArray, 'merc_camp_captures');
            $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $watchTowerArray, 'watch_tower_captures');

            if ($data['hero']['new_role'] == 'Tank') {
                $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $warrdamageTakenArray, 'damage_taken');
            } else {
                $playerArray[1] = $this->setRankValue($playerArray[1], $data['score'], $player, $damageTakenArray, 'damage_taken');
            }
        }

        $finalRankArray = [];
        $incrementValue = 0.01;

        foreach ($playerArray[0] as $player => $data) {
            $totalRank = $data['score']['kills_rank'] +
            $data['score']['assists_rank'] +
            $data['score']['deaths_rank'] +
            $data['score']['time_spent_dead_rank'] +
            $data['score']['experience_contribution_rank'] +
            $data['score']['siege_damage_rank'] +
            $data['score']['healing_rank'] +
            $data['score']['self_healing_rank'] +
            $data['score']['merc_camp_captures_rank'] +
            $data['score']['watch_tower_captures_rank'] +
            $data['score']['damage_taken_rank'];

            $totalRank = ceil($totalRank / 11);

            $playerArray[0][$player]['total_rank'] = $totalRank;
        }

        foreach ($playerArray[1] as $player => $data) {
            $totalRank = $data['score']['kills_rank'] +
            $data['score']['assists_rank'] +
            $data['score']['deaths_rank'] +
            $data['score']['time_spent_dead_rank'] +
            $data['score']['experience_contribution_rank'] +
            $data['score']['siege_damage_rank'] +
            $data['score']['healing_rank'] +
            $data['score']['self_healing_rank'] +
            $data['score']['merc_camp_captures_rank'] +
            $data['score']['watch_tower_captures_rank'] +
            $data['score']['damage_taken_rank'];

            $totalRank = ceil($totalRank / 11);

            $playerArray[1][$player]['total_rank'] = $totalRank;
        }

        return $playerArray;
    }

    private function setRankValue($playerArray, $data, $player, $array, $value)
    {

        foreach ($playerArray as $player => $data) {

            for ($i = 0; $i < count($array); $i++) {

                if ($data['score'][$value] == $array[$i]) {
                    // $data["score"][$value . "_rank"] = ((100 / count($array)) * ($i + 1));

                    $playerArray[$player]['score'][$value.'_rank'] = ((100 / count($array)) * ($i + 1));
                }
            }
        }

        return $playerArray;
    }

    /**
     * The main query on hp.games for site games: players with a scores and a talents row and a battletags row, as the
     * MySQL joins required. Rows come in team order, then battletag and hero: MySQL reads them through player's (replayID, battletag, hero) index.
     */
    private function analyticalDbPlayers(int $replayID)
    {
        $rows = AnalyticalDb::rows('SELECT toString(game_date) AS game_date, game_map, game_length, region, winner, blizz_id, hero, team,
                hero_level, battletag AS player_id, '.implode(', ', self::SCORE_COLUMNS).', '.implode(', ', self::TALENT_COLUMNS).',
                game_type, toString(date_added) AS date_added, mmr_status AS mmr_ran, player_conservative_rating, player_change,
                hero_conservative_rating, hero_change, role_conservative_rating, role_change, map_conservative_rating, map_change,
                mastery_taunt, match_award, time_on_fire, party
            FROM hp.games WHERE '.$this->analyticalDbReplayWhere($replayID).' AND has_scores = 1 AND has_talents = 1 ORDER BY team, battletag, hero');

        $battletags = Battletag::whereIn('player_id', $rows->pluck('player_id')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])->keyBy('player_id');

        return $rows->filter(fn ($row) => $battletags->has($row->player_id))->map(function ($row) use ($battletags) {
            $row->battletag = $battletags[$row->player_id]->battletag;
            $row->account_level = $battletags[$row->player_id]->account_level;
            unset($row['player_id']);

            return $row;
        })->values();
    }

    /**
     * WHERE for one replay's rows on hp.games. replay_id is last in the sort key, so a column outside the by_replay
     * projection read on replay_id alone scans the table; the key's other columns come from that projection first.
     */
    private function analyticalDbReplayWhere(int $replayID): string
    {
        $key = AnalyticalDb::rows('SELECT any(game_type) AS game_type, any(game_version_id) AS game_version_id,
                any(game_map) AS game_map, groupUniqArray(hero) AS heroes
            FROM hp.games WHERE replay_id = '.$replayID)->first();

        if (! $key || empty($key->heroes)) {
            return '0';
        }

        return 'game_type = '.(int) $key->game_type.' AND game_version_id = '.(int) $key->game_version_id
            .' AND game_map = '.(int) $key->game_map.' AND hero IN ('.implode(', ', array_map('intval', $key->heroes)).')'
            .' AND replay_id = '.$replayID;
    }

    /** Draft rows as replay_draft_order has them, from hp.games */
    private function analyticalDbDraftOrder(int $replayID)
    {
        $draft = AnalyticalDb::rows('SELECT draft_order FROM hp.games WHERE '.$this->analyticalDbReplayWhere($replayID).' LIMIT 1')->first()?->draft_order ?? [];

        return collect($draft)->map(fn ($pick) => (object) [
            'replayID' => $replayID,
            'pick_number' => (int) $pick['pick_number'],
            'type' => (string) $pick['type'],
            'player_slot' => $pick['player_slot'] === null ? null : (int) $pick['player_slot'],
            'hero' => (int) $pick['hero'],
        ]);
    }

    private function getDraftOrder($replayID, $heroData)
    {
        $allZeros = true;

        $replayBans = $this->esport
            ? DB::table($this->schema.'.replay_draft_order')->where('replayID', $replayID)->orderBy('pick_number')->get()
            : $this->analyticalDbDraftOrder((int) $replayID);
        $modifiedData = $replayBans->map(function ($item) use ($heroData) {

            if ($item->hero != 0) {
                $item->hero = $heroData[$item->hero];
            } else {
                $item->hero = 'No Pick';
            }

            return $item;
        });

        return $replayBans;

    }

    private function getExperienceBreakdown($replayID)
    {
        // Each team's points as the blob listed them. TimeSpan is the game time; the blob's date part isn't kept
        $data = AnalyticalDb::rows('SELECT team, t, team_level, minion_xp, creep_xp, structure_xp, hero_xp, trickle_xp
                FROM hp.experience WHERE replay_id = '.(int) $replayID.' ORDER BY team')
            ->map(fn ($team) => (object) [
                'replayID' => (int) $replayID,
                'team' => (int) $team->team,
                'data' => array_map(fn ($t, $level, $minion, $creep, $structure, $hero, $trickle) => [
                    'TeamLevel' => $level,
                    'TimeSpan' => sprintf('%02d:%02d:%02d', intdiv($t, 3600), intdiv($t, 60) % 60, $t % 60),
                    'MinionXP' => $minion,
                    'CreepXP' => $creep,
                    'StructureXP' => $structure,
                    'HeroXP' => $hero,
                    'TrickleXP' => $trickle,
                    'TotalXP' => $minion + $creep + $structure + $hero + $trickle,
                ], $team->t, $team->team_level, $team->minion_xp, $team->creep_xp, $team->structure_xp, $team->hero_xp, $team->trickle_xp),
            ]);

        if ($data->isEmpty()) {
            return null;
        }
        $team_one = $data[0]->data;

        $x_axis_time = [];
        $team_one_values = [];
        $team_two_values = [];

        $team_one_level = [];
        $team_two_level = [];

        foreach ($data[0]->data as $experienceData) {
            $carbon = Carbon::parse($experienceData['TimeSpan']);
            $minutes = $carbon->minute;

            $x_axis_time[$minutes] = $minutes;
            $team_one_values[$minutes] = $experienceData['HeroXP'];
            // $team_one_values[$minutes] = $experienceData["TotalXP"]; //Add in other XP values later
            $team_one_level[$minutes] = $experienceData['TeamLevel'];
        }

        foreach ($data[1]->data as $experienceData) {
            $carbon = Carbon::parse($experienceData['TimeSpan']);
            $minutes = $carbon->minute;

            $x_axis_time[$minutes] = $minutes;
            $team_two_values[$minutes] = $experienceData['HeroXP'];
            // $team_two_values[$minutes] = $experienceData["TotalXP"]; //Add in other XP values later
            $team_two_level[$minutes] = $experienceData['TeamLevel'];
        }

        $team_one_differences = [];
        $team_two_differences = [];

        foreach ($x_axis_time as $minute) {
            $team_one_differences[$minute] = ($team_one_values[$minute] - $team_two_values[$minute]) > 0 ? ($team_one_values[$minute] - $team_two_values[$minute]) : 0;
            $team_two_differences[$minute] = ($team_two_values[$minute] - $team_one_values[$minute]) > 0 ? ($team_two_values[$minute] - $team_one_values[$minute]) : 0;
        }

        return [
            'data' => $data,
            'team_one_values' => $team_one_values,
            'team_two_values' => $team_two_values,
            'team_one_differences' => $team_one_differences,
            'team_two_differences' => $team_two_differences,
            'x_axis_time' => $x_axis_time,
            'team_one_level' => $team_one_level,
            'team_two_level' => $team_two_level,
        ];
    }

    private function getPlayerTeamId($row)
    {
        if ($this->esport == 'NGS' || $this->esport == 'MastersClash') {
            return $row->team_name ?: null;
        }

        if ($this->esport == 'CCL' || $this->esport == 'Other' || $this->esport == 'HeroesInternational') {
            return $row->team_id ?: null;
        }

        return null;
    }

    private function lookupTeamById($teamId)
    {
        if (! $teamId) {
            return null;
        }

        return DB::table($this->schema.'.teams')->where('team_id', $teamId)->first();
    }

    private function lookupTeamFromPlayerResults($results, $teamNumber)
    {
        foreach ($results as $row) {
            if ($row->team != $teamNumber) {
                continue;
            }

            $team = $this->lookupTeamById($this->getPlayerTeamId($row));
            if ($team) {
                return $team;
            }
        }

        return null;
    }

    private function getTeamNames($results)
    {
        $team_one_id = null;
        $team_zero_id = null;

        foreach ($results as $row) {
            $teamId = $this->getPlayerTeamId($row);

            if ($row->team == 0 && is_null($team_zero_id) && $teamId) {
                $team_zero_id = $teamId;
            } elseif ($row->team != 0 && is_null($team_one_id) && $teamId) {
                $team_one_id = $teamId;
            }

            if (! is_null($team_one_id) && ! is_null($team_zero_id)) {
                break;
            }
        }

        return [
            'team_one' => $this->lookupTeamById($team_zero_id),
            'team_two' => $this->lookupTeamById($team_one_id),
        ];
    }

    private function getMapBans($replayID, $maps, $team_names, $playerResults = null)
    {
        $result = DB::table($this->schema.'.replay')
            ->select('season', 'team_0_map_ban', 'team_0_map_ban_2', 'team_1_map_ban', 'team_1_map_ban_2')

            ->when($this->esport == 'NGS', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.division_0',
                    $this->schema.'.replay.team_0_name',
                    $this->schema.'.replay.team_1_name',
                ]);
            })
            ->when($this->esport == 'MastersClash', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.team_0_name',
                    $this->schema.'.replay.team_1_name',
                ]);
            })
            ->when($this->esport == 'CCL' || $this->esport == 'HeroesInternational', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.team_0_id',
                    $this->schema.'.replay.team_1_id',
                ]);
            })
            ->where('replayID', $replayID)
            ->first();

        $team_name_0 = null;
        $team_name_1 = null;

        if ($this->esport == 'NGS' || $this->esport == 'MastersClash') {
            $team_name_0 = $result->team_0_name;
            $team_name_1 = $result->team_1_name;
        } elseif ($this->esport == 'CCL' || $this->esport == 'HeroesInternational') {
            $team_name_0 = $result->team_0_id;
            $team_name_1 = $result->team_1_id;
        }

        $team_zero_data = DB::table($this->schema.'.teams')
            ->where('season', $result->season)
            ->when($this->esport == 'NGS', function ($query) use ($result) {
                return $query->where('division', $result->division_0);
            })
            ->where('team_name', $team_name_0)
            ->first();

        $team_one_data = DB::table($this->schema.'.teams')
            ->where('season', $result->season)
            ->when($this->esport == 'NGS', function ($query) use ($result) {
                return $query->where('division', $result->division_0);
            })
            ->where('team_name', $team_name_1)
            ->first();

        if ($this->esport == 'NGS' && $playerResults) {
            if (is_null($team_names['team_one'])) {
                $team_names['team_one'] = $this->lookupTeamFromPlayerResults($playerResults, 0);
            }
            if (is_null($team_names['team_two'])) {
                $team_names['team_two'] = $this->lookupTeamFromPlayerResults($playerResults, 1);
            }
        }

        $teamOneFromPlayers = $team_names['team_one']?->team_name;
        $teamTwoFromPlayers = $team_names['team_two']?->team_name;

        if (is_null($teamOneFromPlayers) || is_null($teamTwoFromPlayers) || is_null($team_zero_data) || is_null($team_one_data)) {
            return [
                'team_zero_ban_data' => [
                    'team_data' => $team_names['team_one'],
                    'name' => $teamOneFromPlayers,
                    'map_ban_one' => isset($maps[$result->team_0_map_ban]) ? $maps[$result->team_0_map_ban] : null,
                    'map_ban_two' => isset($maps[$result->team_0_map_ban_2]) ? $maps[$result->team_0_map_ban_2] : null,
                ],
                'team_one_ban_data' => [
                    'team_data' => $team_names['team_two'],
                    'name' => $teamTwoFromPlayers,
                    'map_ban_one' => isset($maps[$result->team_1_map_ban]) ? $maps[$result->team_1_map_ban] : null,
                    'map_ban_two' => isset($maps[$result->team_1_map_ban_2]) ? $maps[$result->team_1_map_ban_2] : null,
                ],
            ];
        }

        if ($teamOneFromPlayers == $team_zero_data->team_name) {
            $team_zero_ban_data = [
                'team_data' => $team_zero_data,
                'name' => $team_zero_data->team_name,
                'map_ban_one' => isset($maps[$result->team_0_map_ban]) ? $maps[$result->team_0_map_ban] : null,
                'map_ban_two' => isset($maps[$result->team_0_map_ban_2]) ? $maps[$result->team_0_map_ban_2] : null,
            ];
        } else {
            $team_zero_ban_data = [
                'team_data' => $team_one_data,
                'name' => $team_one_data->team_name,
                'map_ban_one' => isset($maps[$result->team_1_map_ban]) ? $maps[$result->team_1_map_ban] : null,
                'map_ban_two' => isset($maps[$result->team_1_map_ban_2]) ? $maps[$result->team_1_map_ban_2] : null,
            ];
        }

        if ($teamTwoFromPlayers == $team_one_data->team_name) {
            $team_one_ban_data = [
                'team_data' => $team_one_data,
                'name' => $team_one_data->team_name,
                'map_ban_one' => isset($maps[$result->team_1_map_ban]) ? $maps[$result->team_1_map_ban] : null,
                'map_ban_two' => isset($maps[$result->team_1_map_ban_2]) ? $maps[$result->team_1_map_ban_2] : null,
            ];
        } else {
            $team_one_ban_data = [
                'team_data' => $team_zero_data,
                'name' => $team_zero_data->team_name,
                'map_ban_one' => isset($maps[$result->team_0_map_ban]) ? $maps[$result->team_0_map_ban] : null,
                'map_ban_two' => isset($maps[$result->team_0_map_ban_2]) ? $maps[$result->team_0_map_ban_2] : null,
            ];
        }

        return [
            'team_zero_ban_data' => $team_zero_ban_data,
            'team_one_ban_data' => $team_one_ban_data,
        ];
    }

    private function getMatchGames($replayID, $maps)
    {
        $result = DB::table($this->schema.'.replay')
            ->select('season', 'round')
            ->when($this->esport == 'NGS', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.division_0',
                    $this->schema.'.replay.team_0_name',
                    $this->schema.'.replay.team_1_name',
                ]);
            })
            ->when($this->esport == 'MastersClash', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.team_0_name',
                    $this->schema.'.replay.team_1_name',
                ]);
            })
            ->when($this->esport == 'CCL' || $this->esport == 'HeroesInternational', function ($query) {
                return $query->addSelect([
                    $this->schema.'.replay.team_0_id',
                    $this->schema.'.replay.team_1_id',
                ]);
            })
            ->where('replayID', $replayID)
            ->first();

        $matches = DB::table($this->schema.'.replay')
            ->select('replayID', 'round', 'game', 'game_map')
            ->where('season', $result->season)
            ->when($this->esport == 'NGS', function ($query) use ($result) {
                return $query->where('division_0', $result->division_0)->where('team_0_name', $result->team_0_name)->where('team_1_name', $result->team_1_name);
            })
            ->when($this->esport == 'MastersClash', function ($query) use ($result) {
                return $query->where('team_0_name', $result->team_0_name)->where('team_1_name', $result->team_1_name);
            })
            ->when($this->esport == 'CCL' || $this->esport == 'HeroesInternational', function ($query) use ($result) {
                return $query->where('team_0_id', $result->team_0_id)->where('team_1_id', $result->team_1_id);
            })
            ->where('round', $result->round)
            ->orderBy('game_date', 'asc')
            ->get();

        foreach ($matches as $row) {
            $row->game_map = $maps[$row->game_map];
        }

        return $matches;
    }

    private function denyUnauthorizedCustomMatch()
    {
        return \Redirect::to('/');
    }
}
