<?php

namespace App\Http\Controllers;

use App\Models\GameType;
use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Models\MatchPredictionPlayerStat;
use App\Models\ReplayFingerprint;
use App\Models\SeasonGameVersion;
use App\Support\AnalyticalDb;
use App\Support\GameLength;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Fluent;

class MatchPredictionGameController extends Controller
{
    private const PRACTICE_GAMES = 10;

    private const REPLAY_POOL_SIZE = 1000;

    /** The replay last served to this session, the only one that can be answered. */
    private const PENDING_SESSION_KEY = 'match_prediction_pending';

    public function show(Request $request)
    {
        $gametypes = GameType::whereIn('type_id', [1, 5, 6])
            ->orderBy('type_id', 'ASC')
            ->get()
            ->map(function ($gameType) {
                return ['code' => $gameType->short_name, 'name' => $gameType->name];
            });

        $predicitionStatsPractice = null;
        $predicitionStatsAll = null;

        $user = Auth::user();

        $season = $this->globalDataService->getDefaultMatchPredictionSeason();

        if ($user) {
            $predicitionStatsPractice = MatchPredictionPlayerStat::where('battlenet_accounts_id', $user->battlenet_accounts_id)
                ->where('season', 0)
                ->get();

            $predicitionStatsAll = $this->allSeasonStats($user->battlenet_accounts_id);
        }

        return view('MatchPrediction.game')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'filters' => $this->globalDataService->getFilterData(),
            'gametypes' => $gametypes,
            'season' => $season,
            'predictionstatspractice' => $predicitionStatsPractice,
            'predictionstatsall' => $predicitionStatsAll,
        ]);

    }

    public function getReplayData(Request $request)
    {
        $validationRules = [
            // The page offers these three; custom games are never served.
            'gametype' => ['required', 'in:qm,sl,ar'],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameType = GameType::where('short_name', $request['gametype'])->pluck('type_id')->first();

        $gameVersions = $this->replayPoolVersions($gameType);

        $versionIds = SeasonGameVersion::whereIn('game_version', $gameVersions)->pluck('id')->all();
        $pool = 'game_type = '.(int) $gameType.' AND game_version_id IN ('.($versionIds ? AnalyticalDb::ints($versionIds) : 'NULL').')';
        $range = AnalyticalDb::rows('SELECT min(replay_id) AS min, max(replay_id) AS max FROM hp.games WHERE '.$pool)->first();
        $min = (int) $range->min;
        $max = (int) $range->max;

        $randomNumbers = [];
        for ($i = 0; $i < 1000; $i++) {
            $randomNumbers[] = rand($min, $max);
        }

        $replayData = AnalyticalDb::rows('SELECT replay_id AS replayID, any(game_length) AS game_length, any(game_map) AS game_map,
                any(region) AS region
            FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($randomNumbers).') AND '.$pool.' AND is_duplicate = 0
            GROUP BY replay_id ORDER BY rand() LIMIT 1')->first();

        // $replayID = 51977960;
        // $replayID = 51974603;
        // $replayID = 51972542;

        $replayID = $replayData->replayID;

        // The game's rows in the order of player's (replayID, battletag, hero) index, as MySQL read them
        $rows = AnalyticalDb::rows('SELECT battletag, hero, team, player_conservative_rating, has_talents, level_one, level_four,
                level_seven, level_ten, bans, draft_order
            FROM hp.games WHERE replay_id = '.(int) $replayID.' ORDER BY battletag, hero');

        $playerData = $rows->map(fn ($row) => new Fluent(['battletag' => $row->battletag, 'hero' => $row->hero, 'team' => $row->team,
            'player_conservative_rating' => $row->player_conservative_rating]));

        $talents = $rows->filter(fn ($row) => $row->has_talents)->map(fn ($row) => (object) ['battletag' => $row->battletag,
            'level_one' => $row->level_one, 'level_four' => $row->level_four, 'level_seven' => $row->level_seven, 'level_ten' => $row->level_ten]);

        $talentData = HeroesDataTalent::all();
        $talentData = $talentData->keyBy('talent_id');

        $indexedTalents = $talents->mapWithKeys(function ($item) use ($talentData) {
            return [$item->battletag => [
                'level_one' => $item->level_one && $talentData->has($item->level_one) ? $talentData->get($item->level_one) : null,
                'level_four' => $item->level_four && $talentData->has($item->level_four) ? $talentData->get($item->level_four) : null,
                'level_seven' => $item->level_seven && $talentData->has($item->level_seven) ? $talentData->get($item->level_seven) : null,
                'level_ten' => $item->level_ten && $talentData->has($item->level_ten) ? $talentData->get($item->level_ten) : null,
            ]];
        });

        $replayBans = collect($rows->first()?->bans ?? [])->map(fn ($ban) => (object) ['team' => (int) $ban['team'], 'hero' => (int) $ban['hero']]);

        $draftData = collect($rows->first()?->draft_order ?? [])->map(fn ($pick) => (object) ['pick_number' => (int) $pick['pick_number'],
            'type' => (string) $pick['type'], 'hero' => (int) $pick['hero']]);

        if ($replayBans && ! $replayBans->isEmpty()) {
            $banHeroToTeam = $replayBans->reduce(function ($carry, $item) {
                $carry[$item->hero] = $item->team;

                return $carry;
            }, []);
        }

        $heroToTeam = $playerData->reduce(function ($carry, $item) {
            $carry[$item->hero] = $item->team;

            return $carry;
        }, []);

        $maps = Map::all();
        $maps = $maps->keyBy('map_id');
        $regions = $this->globalDataService->getRegionIDtoString();

        $replayData->game_map = $maps[$replayData->game_map];

        $totalSeconds = GameLength::played($replayData->game_length, $gameType);
        $minutes = floor($totalSeconds / 60);
        $seconds = $totalSeconds % 60;
        $replayData->timeFormat = "$minutes minutes $seconds seconds";

        $replayData->regionString = $regions[$replayData->region];
        unset($replayData->replayID);

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $averageMMR = [];

        $playerData = $playerData->map(function ($player) use ($heroData, &$averageMMR, $indexedTalents) {
            $player->hero = $heroData[$player->hero];
            $averageMMR[] = 1800 + ($player->player_conservative_rating * 40);
            $player->talent = $indexedTalents[$player->battletag];

            unset($player->battletag);
            unset($player->player_conservative_rating);

            return $player;
        });

        sort($averageMMR);
        array_shift($averageMMR);
        array_pop($averageMMR);
        $averageValue = round(array_sum($averageMMR) / count($averageMMR));

        $rankTiers = $this->globalDataService->getRankTiers($gameType, 10000);
        $rankTier = $this->globalDataService->calculateSubTier($rankTiers, $averageValue);

        $rankTierName = str_replace(' ', '', strtolower(preg_replace('/\d/', '', $rankTier)));

        $groupedDraftData = null;
        if ($draftData && ! $draftData->isEmpty()) {
            $draftData = $draftData->map(function ($draftSlot) use ($heroData, $banHeroToTeam, $heroToTeam) {
                $draftSlot->team = $draftSlot->type == 0 ? $banHeroToTeam[$draftSlot->hero] : $heroToTeam[$draftSlot->hero];
                $draftSlot->hero = $draftSlot->hero != 0 ? $heroData[$draftSlot->hero] : null;

                return $draftSlot;
            });

            // Group the collection first by 'team', and then by 'type' within each 'team' group
            $groupedDraftData = $draftData->groupBy('team')->map(function ($teamGroup) {
                return $teamGroup->groupBy(function ($slot) {
                    return $slot->type == 0 ? 'bans' : 'picks';
                });
            });
        }

        $groupedPlayerData = $playerData->groupBy('team');

        $firstPick = $this->determineFirstPick($replayBans, $draftData);

        $request->session()->put(self::PENDING_SESSION_KEY, [
            'replayID' => $replayID,
            'game_type' => $gameType,
        ]);

        return [
            'fingerprint' => Crypt::encryptString(ReplayFingerprint::where('replayID', $replayID)->value('fingerprint')),
            'replayData' => $replayData,
            'playerData' => $groupedPlayerData,
            'draftData' => $groupedDraftData && ! $groupedDraftData->isEmpty() ? $groupedDraftData : null,
            'replayBans' => $this->globalDataService->getReplayBans($replayID),
            'firstPick' => $firstPick,
            'rank' => ucfirst($rankTierName),
        ];
    }

    public function chooseWinner(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'team' => 'required|integer',
            'fingerprint' => 'required|string',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        // One answer per served replay, taken from this session: pull() removes it, so a
        // fingerprint can't be scored twice, and one that wasn't served here isn't scored.
        $pending = $request->session()->pull(self::PENDING_SESSION_KEY);

        try {
            $fingerprint = Crypt::decryptString($request['fingerprint']);
        } catch (DecryptException $e) {
            $fingerprint = null;
        }

        $replayID = $fingerprint === null ? null : ReplayFingerprint::where('fingerprint', $fingerprint)->value('replayID');

        if (! $pending || $replayID === null || (int) $pending['replayID'] !== (int) $replayID) {
            return response()->json(['status' => 'expired'], 409);
        }

        $data = AnalyticalDb::rows('SELECT winner FROM hp.games WHERE replay_id = '.(int) $replayID.' AND team = '.(int) $request['team'].' LIMIT 1')->first();

        if ($data === null) {
            return response()->json(['status' => 'expired'], 409);
        }

        // The account is the signed-in user, never one named in the request. Guests
        // play without anything being recorded.
        $user = Auth::user();

        if ($user === null) {
            return ['replayID' => $replayID, 'data' => $data->winner, 'predictionstats' => [], 'practicemode' => true];
        }

        $game_type = $pending['game_type'];
        $practiceMode = $this->practiceGamesPlayed($user->battlenet_accounts_id) < self::PRACTICE_GAMES;
        $season = $practiceMode ? 0 : $this->globalDataService->getDefaultMatchPredictionSeason();

        $existingRecord = MatchPredictionPlayerStat::where('battlenet_accounts_id', $user->battlenet_accounts_id)
            ->where('season', $season)
            ->where('game_type', $game_type)
            ->first();

        if ($existingRecord) {
            $existingRecord->increment($data->winner == 1 ? 'win' : 'loss');
        } else {
            MatchPredictionPlayerStat::insert([
                'battlenet_accounts_id' => $user->battlenet_accounts_id,
                'season' => $season,
                'game_type' => $game_type,
                'win' => ($data->winner == 1 ? 1 : 0),
                'loss' => ($data->winner == 0 ? 1 : 0),
            ]);
        }

        return [
            'replayID' => $replayID,
            'data' => $data->winner,
            'predictionstats' => MatchPredictionPlayerStat::where('battlenet_accounts_id', $user->battlenet_accounts_id)
                ->where('season', $season)
                ->get(),
            'predictionstatsall' => $this->allSeasonStats($user->battlenet_accounts_id),
            'season' => $this->globalDataService->getDefaultMatchPredictionSeason(),
            'practicemode' => $this->practiceGamesPlayed($user->battlenet_accounts_id) < self::PRACTICE_GAMES,
        ];
    }

    /**
     * Ends practice early. Practice is the account's first PRACTICE_GAMES predictions, saved as season 0, which
     * nothing shows; the missing ones are filled in as losses so the count reaches PRACTICE_GAMES.
     */
    public function skipPractice()
    {
        $user = Auth::user();

        if ($user === null) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $missing = self::PRACTICE_GAMES - $this->practiceGamesPlayed($user->battlenet_accounts_id);

        if ($missing > 0) {
            $existingRecord = MatchPredictionPlayerStat::where('battlenet_accounts_id', $user->battlenet_accounts_id)
                ->where('season', 0)
                ->first();

            if ($existingRecord) {
                $existingRecord->increment('loss', $missing);
            } else {
                MatchPredictionPlayerStat::insert([
                    'battlenet_accounts_id' => $user->battlenet_accounts_id,
                    'season' => 0,
                    'game_type' => 5,
                    'win' => 0,
                    'loss' => $missing,
                ]);
            }
        }

        return ['practicemode' => false];
    }

    /** Newest patches first, as many as it takes to reach REPLAY_POOL_SIZE replays of this type. */
    private function replayPoolVersions(int $gameType): array
    {
        $versions = SeasonGameVersion::where('valid_globals', 1)
            ->orderBy('major', 'DESC')
            ->orderBy('minor', 'DESC')
            ->orderBy('patch', 'DESC')
            ->orderBy('build', 'DESC')
            ->pluck('game_version');

        $pool = [];
        $found = 0;

        $ids = SeasonGameVersion::whereIn('game_version', $versions)->pluck('id', 'game_version');
        $games = AnalyticalDb::rows('SELECT game_version_id, uniqExact(replay_id) AS games FROM hp.games WHERE game_type = '.$gameType
            .' AND game_version_id IN ('.($ids->isNotEmpty() ? AnalyticalDb::ints($ids->values()->all()) : 'NULL').') GROUP BY game_version_id')
            ->pluck('games', 'game_version_id');

        foreach ($versions as $version) {
            $pool[] = $version;

            $found += min((int) ($games[$ids[$version] ?? 0] ?? 0), self::REPLAY_POOL_SIZE - $found);

            if ($found >= self::REPLAY_POOL_SIZE) {
                break;
            }
        }

        return $pool;
    }

    /** Every season's rows, practice left out. */
    private function allSeasonStats(int $battlenetAccountsId)
    {
        return MatchPredictionPlayerStat::where('battlenet_accounts_id', $battlenetAccountsId)
            ->where('season', '>', 0)
            ->get();
    }

    private function practiceGamesPlayed(int $battlenetAccountsId): int
    {
        return (int) MatchPredictionPlayerStat::where('battlenet_accounts_id', $battlenetAccountsId)
            ->where('season', 0)
            ->sum(DB::raw('win + loss'));
    }

    private function determineFirstPick($replayBans, $draftData)
    {
        if (! $replayBans || $replayBans->isEmpty()) {
            return null;
        }

        $firstTypeOneResult = $draftData->first(function ($item) {
            return $item->type == 1;
        });

        return $firstTypeOneResult;
    }
}
