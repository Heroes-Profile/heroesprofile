<?php

namespace App\Services;

use App\Models\BannedAccount;
use App\Models\BattlenetAccount;
use App\Models\BattlenetAccountFlair;
use App\Models\BattlenetUserSetting;
use App\Models\Battletag;
use App\Models\CCL\CCLTeam;
use App\Models\GameType;
use App\Models\GlobalHeroStats;
use App\Models\HeaderAlert;
use App\Models\Hero;
use App\Models\HeroesDataTalent;
use App\Models\HeroesInternational\HeroesInternationalMainTeam;
use App\Models\HeroesInternational\HeroesInternationalNationsCupTeam;
use App\Models\LeagueTier;
use App\Models\Map;
use App\Models\MastersClash\MastersClashTeam;
use App\Models\MatchPredictionSeason;
use App\Models\MMRTypeID;
use App\Models\NGS\NGSTeam;
use App\Models\Player;
use App\Models\Replay;
use App\Models\SeasonDate;
use App\Models\SeasonGameVersion;
use App\Models\SiteNotice;
use App\Rules\SlRankInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\GlobalCacheFreshness;
use App\Support\GlobalCacheKey;
use App\Support\GlobalCacheWindow;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalDataService
{
    /** Party icon colours in the order each team's parties get them, as in game. */
    // Uploads in a day as of 2026-11-09, until the daily snapshots take over
    private const SEED_DAILY_UPLOADS = 13657;

    public const PARTY_COLORS = [0 => ['blue', 'purple'], 1 => ['red', 'yellow']];

    /** Replays older than (max replay ID - this value) get stricter rate limits. */
    public const OLD_REPLAY_THRESHOLD = 1_000_000;

    /** How long a replay file is kept before it is purged from storage. */
    public const REPLAY_RETENTION_WEEKS = 4;

    /** Minutes without a new game before parsing counts as offline (backend banner and the home page notice). */
    public const PARSING_STALE_MINUTES = 60;

    /** How far behind the newest date_added incremental player caches count, so every replay they count is fully written */
    public const COUNT_LAG_SECONDS = 300;

    // About a week of uploads
    private const RECENT_REPLAYS = 50000;

    // Past this many replays added site-wide since a cache's cutoff, the check for newer games walks the player's own games
    private const NEWER_REPLAY_WINDOW = 250000;

    /** Oldest patch the globals offer: every build with games in hp.games. */
    public const MINIMUM_GLOBALS_PATCH = '0.0.0.0';

    /** First patch with in-game (real) rank globals; the In-Game rank view offers nothing older. */
    public const REAL_RANK_MINIMUM_PATCH = '2.57.0.98348';

    public const MINIMUM_GLOBALS_PATCH_OLDEST = self::MINIMUM_GLOBALS_PATCH;

    // How long after an uploader release its site notice shows
    private const UPLOADER_NOTICE_DAYS = 14;

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    // 3: analyticaldb's answers, never MySQL-era rows cached as 2
    private const HERO_WIN_RATES_ALL_CACHE_VERSION = 3;

    // Also bump when a filter list gains an option: the live sites share this cache with their own lists
    private const FILTER_DATA_CACHE_VERSION = 7;

    /**
     * Hour (America/New_York) at/after which the leaderboard "weeks since season start" value
     * rolls over to the new day. The CalculateLeaderboards batch runs ~4am-12pm EST and freezes
     * the snapshot; we flip only once it has completed so the displayed weeks matches the frozen
     * rows and then stays stable for the rest of the day. Bump to 13 if the batch ever runs long.
     */
    public const LEADERBOARD_ROLLOVER_HOUR = 12;

    private $cachedWeeksSinceSeasonStart = null;

    private $cachedMatchPredictionSeason = null;

    private $cachedHeroes = null;

    private $cachedMaps = null;

    private $cachedGameTypes = null;

    private $cachedSeasonsData = null;

    /** Sections the Xal'atath recap snapshot writes; the recap shows once all are there. */
    private const XALATATH_RECAP_SECTIONS = 17;

    private ?array $cachedHiddenFlair = null;

    private ?array $cachedRestrictedKeys = null;

    public function __construct() {}

    // Lookups below read through Cache::memo(): one cache read per key per request, however many
    // GlobalDataService instances ask. Static game data uses the per-instance 'lookups' file store.

    public function getHeaderAlert()
    {
        return Cache::memo()->remember('global_header_alert', 60, function () {
            $text = HeaderAlert::where('valid', 1)->value('text');

            return $text ?? null;
        });
    }

    // The dismissible notice under the nav (site_notice); header_alert is the bar across the top
    public function getSiteNotice()
    {
        return Cache::memo()->remember('global_site_notice', 60, function () {
            return SiteNotice::where('valid', 1)->value('text');
        });
    }

    // The uploader's latest GitHub release while it's under UPLOADER_NOTICE_DAYS old, for its own site notice
    public function getUploaderNotice(): ?array
    {
        $release = Cache::memo()->get('global_uploader_release');

        if ($release === null) {
            $release = $this->fetchUploaderRelease();
            // A failure is cached as false for a minute, so an outage isn't asked on every page
            Cache::memo()->put('global_uploader_release', $release ?? false, $release === null ? 60 : 600);
        }

        if (! $release || Carbon::parse($release['published_at'])->addDays(self::UPLOADER_NOTICE_DAYS)->isPast()) {
            return null;
        }

        return $release;
    }

    private function fetchUploaderRelease(): ?array
    {
        $repo = config('services.github.uploader_repo');

        try {
            $response = Http::acceptJson()->timeout(3)->get("https://api.github.com/repos/{$repo}/releases/latest");
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! $response->successful() || ! isset($response['tag_name'], $response['published_at'])) {
            Log::warning('GitHub uploader release fetch failed', ['status' => $response->status()]);

            return null;
        }

        return ['version' => $response['tag_name'], 'published_at' => $response['published_at']];
    }

    public function getXalatathEventEndsAt(): ?Carbon
    {
        $endsAt = config('global.xalatath_event.ends_at');

        return $endsAt ? Carbon::parse($endsAt) : null;
    }

    public function hasXalatathEventEnded(): bool
    {
        $endsAt = $this->getXalatathEventEndsAt();

        return $endsAt !== null && now()->gte($endsAt);
    }

    /**
     * The final snapshot is loaded and the event is over, so the recap page can show.
     */
    public function isXalatathRecapAvailable(): bool
    {
        if (! $this->hasXalatathEventEnded()) {
            return false;
        }

        if (Cache::get('xalatath_recap_available')) {
            return true;
        }

        $loaded = Cache::memo()->remember('xalatath_recap_checked', 300, function () {
            // Ready only once the snapshot has written every section, so a run still going can't be shown or cached.
            return DB::connection('heroesprofile')->table('xalatath_recap')->count() >= self::XALATATH_RECAP_SECTIONS;
        });

        if ($loaded) {
            Cache::forever('xalatath_recap_available', true);
        }

        return $loaded;
    }

    /**
     * Every xalatath_recap section, decoded: ['totals' => [...rows], 'stages' => [...], ...].
     */
    public function getXalatathRecap(): array
    {
        return $this->rememberXalatathRecap('xalatath_recap_data', function () {
            return DB::connection('heroesprofile')->table('xalatath_recap')->get()
                ->mapWithKeys(fn ($row) => [$row->section => json_decode($row->data, true) ?? []])
                ->all();
        });
    }

    /**
     * Snapshot data never changes once the event is over and loaded, so it's cached forever.
     * Before that it's read fresh, so a partial load isn't frozen.
     */
    public function rememberXalatathRecap(string $key, callable $callback)
    {
        if (! $this->hasXalatathEventEnded() || ! Cache::get('xalatath_recap_available')) {
            return $callback();
        }

        return Cache::memo()->rememberForever($key, $callback);
    }

    /**
     * The event's final state from the snapshot. Kept after the live config is gone.
     */
    public function getXalatathFinalState(): array
    {
        return $this->rememberXalatathRecap('xalatath_recap_final_state', function () {
            $recap = $this->getXalatathRecap();

            $byGameType = collect($recap['totals'] ?? [])->keyBy('game_type')->toArray();

            $thresholds = collect($recap['stages'] ?? [])->sortBy('stage')->pluck('threshold')
                ->map(fn ($threshold) => (int) $threshold)
                ->values();

            return $this->buildXalatathState($this->sumXalatathTotals($byGameType), $byGameType, $thresholds);
        });
    }

    private function sumXalatathTotals(array $byGameType): array
    {
        $totals = [];
        foreach ($byGameType as $row) {
            foreach ($row as $column => $value) {
                if ($column === 'game_type') {
                    continue;
                }
                $totals[$column] = $column === 'highest_kill_streak'
                    ? max($totals[$column] ?? 0, (int) $value)
                    : ($totals[$column] ?? 0) + (int) $value;
            }
        }

        return $totals;
    }

    private function buildXalatathState(array $totals, array $byGameType, Collection $thresholds): array
    {
        // Bans spread the Void too.
        $corruption = ($totals['games_played'] ?? 0) + ($totals['bans'] ?? 0);
        $stage = $thresholds->filter(fn ($threshold) => $corruption >= $threshold)->count();

        return [
            'totals' => $totals,
            'corruption' => $corruption,
            'byGameType' => $byGameType,
            'stage' => $stage,
            'previousThreshold' => $stage > 0 ? $thresholds[$stage - 1] : 0,
            'nextThreshold' => $thresholds[$stage] ?? null,
        ];
    }

    /**
     * "blizz_id|region" keys of accounts that found the Xal'atath eye. The flair is permanent.
     */
    public function getVoidEyeHolders(): array
    {
        $holders = Cache::memo()->remember('global_void_eye_holders', 60, function () {
            return BattlenetAccountFlair::query()
                ->join('battlenet_accounts', 'battlenet_accounts.battlenet_accounts_id', '=', 'battlenet_account_flair.battlenet_accounts_id')
                ->where('battlenet_account_flair.flair', BattlenetAccountFlair::XALATATH_EYE)
                ->whereNotNull('battlenet_accounts.blizz_id')
                ->get(['battlenet_accounts.blizz_id', 'battlenet_accounts.region'])
                ->map(fn ($row) => $row->blizz_id.'|'.$row->region)
                ->unique()
                ->values()
                ->all();
        });

        $hidden = $this->getHiddenFlair()['void_eye'];

        // Public list of blizz_id|region pairs, so private and banned holders are left
        // out, except a private owner's own entry.
        return array_values(array_filter($holders, function ($key) use ($hidden) {
            [$blizzId, $region] = explode('|', $key);

            return ! isset($hidden[$key]) && ! $this->isHiddenFrom($blizzId, $region, Auth::user());
        }));
    }

    public const FLAIR_HIDE_SETTINGS = [
        'owner' => 'flair_hide_owner',
        'patreon' => 'flair_hide_patreon',
        'void_eye' => 'flair_hide_void_eye',
    ];

    /**
     * Flair players have turned off in Profile Settings: ['owner' => ['blizz_id|region' => true], ...].
     */
    public function getHiddenFlair(): array
    {
        return $this->cachedHiddenFlair ??= Cache::memo()->remember('global_hidden_flair', 60, function () {
            $rows = BattlenetUserSetting::query()
                ->join('battlenet_accounts', 'battlenet_accounts.battlenet_accounts_id', '=', 'battlenet_user_settings.battlenet_accounts_id')
                ->whereIn('battlenet_user_settings.setting', array_values(self::FLAIR_HIDE_SETTINGS))
                ->where('battlenet_user_settings.value', '1')
                ->get(['battlenet_user_settings.setting', 'battlenet_accounts.blizz_id', 'battlenet_accounts.region']);

            $hidden = array_fill_keys(array_keys(self::FLAIR_HIDE_SETTINGS), []);
            $types = array_flip(self::FLAIR_HIDE_SETTINGS);
            foreach ($rows as $row) {
                $hidden[$types[$row->setting]][$row->blizz_id.'|'.$row->region] = true;
            }

            return $hidden;
        });
    }

    public function isFlairHidden(string $type, $blizz_id, $region): bool
    {
        return isset($this->getHiddenFlair()[$type][$blizz_id.'|'.$region]);
    }

    public function showOwnerFlair($blizz_id, $region): bool
    {
        return $blizz_id == 67280 && $region == 1 && ! $this->isFlairHidden('owner', $blizz_id, $region);
    }

    /**
     * Flair this account has earned, for the Profile Settings toggles.
     */
    public function getAvailableFlair(BattlenetAccount $account): array
    {
        $available = [];

        if ($account->blizz_id == 67280 && $account->region == 1) {
            $available[] = 'owner';
        }
        if ($account->patreonAccount && $account->patreonAccount->site_flair == 1) {
            $available[] = 'patreon';
        }
        if ($this->hasClaimedVoidEye($account)) {
            $available[] = 'void_eye';
        }

        return $available;
    }

    public function hasClaimedVoidEye(BattlenetAccount $account): bool
    {
        return BattlenetAccountFlair::where('battlenet_accounts_id', $account->battlenet_accounts_id)
            ->where('flair', BattlenetAccountFlair::XALATATH_EYE)
            ->exists();
    }

    /** How long the restricted set is trusted. Bans are written outside this app, so nothing else clears it. */
    private const RESTRICTED_KEYS_SECONDS = 300;

    /**
     * Every private or banned account, keyed `blizz_id|region`, valued with the private account's id or
     * 'banned'. One cached lookup instead of a table scan per check.
     *
     * @return array<string, int|string>
     */
    public function restrictedAccountKeys(): array
    {
        return $this->cachedRestrictedKeys ??= Cache::memo()->remember('restricted_account_keys_all_regions', self::RESTRICTED_KEYS_SECONDS, function () {
            $keys = [];

            // Logging in replaces the account's region, so private covers every region its BattleTag has played in
            $owners = [];
            foreach (BattlenetAccount::without(['patreonAccount', 'userSettings'])->where('private', 1)->get(['battlenet_accounts_id', 'battletag', 'blizz_id', 'region']) as $account) {
                $keys[$account->blizz_id.'|'.$account->region] = (int) $account->battlenet_accounts_id;
                if ($account->battletag) {
                    $owners[$account->battletag] = (int) $account->battlenet_accounts_id;
                }
            }

            foreach (array_chunk(array_map('strval', array_keys($owners)), 1000) as $battletags) {
                foreach (Battletag::whereIn('battletag', $battletags)->get(['battletag', 'blizz_id', 'region']) as $row) {
                    // The column ignores case and accents; another player's similar name isn't this account
                    if (isset($owners[$row->battletag])) {
                        $keys[$row->blizz_id.'|'.$row->region] ??= $owners[$row->battletag];
                    }
                }
            }

            // After private, so an account that is both reads as banned.
            foreach (BannedAccount::get(['blizz_id', 'region']) as $account) {
                $keys[$account->blizz_id.'|'.$account->region] = 'banned';
            }

            return $keys;
        });
    }

    /**
     * Whether this account's data must be withheld from the viewer. Private accounts
     * are shown to their signed-in owner; banned accounts are shown to no one.
     */
    public function isHiddenFrom($blizzId, $region, $viewer = null): bool
    {
        // Cast: the integer rule passes "+123", which MySQL still matches to 123
        $state = $this->restrictedAccountKeys()[(int) $blizzId.'|'.(int) $region] ?? null;

        if ($state === null) {
            return false;
        }

        // Their current region, or another one their private account covers
        $isOwner = $viewer !== null
            && (($viewer->blizz_id == $blizzId && $viewer->region == $region) || $viewer->battlenet_accounts_id === $state);

        return ! ($state !== 'banned' && $isOwner);
    }

    /**
     * Both teams for a recent match, team 0 then team 1, with party numbers turned
     * into icon colours: the player's team gets the first set, the enemy the second.
     * Within a team: the player on top, then the rest of their party, then each
     * other party together, then solo players.
     * Private and banned players are hidden the way the single match page hides them.
     */
    public function formatMatchPlayers(array $players, $blizz_id, $region, $heroData): array
    {
        $ownTeam = collect($players)->firstWhere('blizz_id', $blizz_id)['team'] ?? 0;
        $partyColors = [$ownTeam => self::PARTY_COLORS[0], 1 - $ownTeam => self::PARTY_COLORS[1]];
        $parties = [0 => [], 1 => []];
        $viewer = Auth::user();

        return collect($players)
            ->map(function ($player) use ($heroData, $partyColors, &$parties, $blizz_id, $region, $viewer) {
                $hidden = $this->isHiddenFrom($player['blizz_id'], $region, $viewer);

                $player['check'] = $hidden;
                $player['own'] = $player['blizz_id'] == $blizz_id;
                $player['region'] = $hidden ? null : $region;
                $player['battletag'] = $hidden ? null : explode('#', $player['battletag'])[0];
                $player['hero'] = $heroData[$player['hero']] ?? null;
                $player['hero_level'] = $hidden ? null : $this->heroLevelLabel($player['hero_level'] ?? null, $player['mastery_taunt'] ?? null);
                $player['account_level'] = $hidden ? null : ($player['account_level'] ?? null);
                $player['player_mmr'] = $hidden || ! isset($player['player_conservative_rating']) ? null : round(1800 + 40 * $player['player_conservative_rating']);
                unset($player['mastery_taunt'], $player['player_conservative_rating']);

                if ($player['party'] != '' && $player['party'] != 0) {
                    $teamParties = &$parties[$player['team']];
                    $teamParties[$player['party']] ??= $partyColors[$player['team']][count($teamParties)] ?? null;
                    $player['party'] = $teamParties[$player['party']];
                    unset($teamParties);
                } else {
                    $player['party'] = null;
                }

                return $player;
            })
            ->pipe(function ($players) use ($blizz_id, $partyColors) {
                $ownParty = $players->firstWhere('blizz_id', $blizz_id)['party'] ?? null;

                return $players->sortBy(function ($player) use ($blizz_id, $partyColors, $ownParty) {
                    if ($player['party'] === null) {
                        $partyOrder = 9;
                    } elseif ($player['party'] === $ownParty) {
                        $partyOrder = 0;
                    } else {
                        $partyOrder = 1 + array_search($player['party'], $partyColors[$player['team']]);
                    }

                    $teamOrder = $player['team'] == 0 ? 0 : 1000;

                    return $player['blizz_id'] == $blizz_id ? $teamOrder : $teamOrder + 10 + $partyOrder * 10;
                });
            })
            ->map(function ($player) {
                if ($player['check']) {
                    $player['blizz_id'] = null;
                }

                return $player;
            })
            ->groupBy('team')
            ->values()
            ->toArray();
    }

    /**
     * A player's complete talent builds on one hero, most played first (top 7),
     * from game rows that carry the level_* talent columns and winner.
     */
    public function talentBuilds($result, $hero, $talentData)
    {
        $returnData = [];

        foreach ($result as $replay) {
            $level_one = $replay->level_one;
            $level_four = $replay->level_four;
            $level_seven = $replay->level_seven;
            $level_ten = $replay->level_ten;
            $level_thirteen = $replay->level_thirteen;
            $level_sixteen = $replay->level_sixteen;
            $level_twenty = $replay->level_twenty;

            if ($level_one == 0 || $level_four == 0 || $level_seven == 0 || $level_ten == 0 || $level_thirteen == 0 || $level_sixteen == 0 || $level_twenty == 0) {
                continue;
            } elseif (! $talentData->has($level_one) || ! $talentData->has($level_four) || ! $talentData->has($level_seven) || ! $talentData->has($level_ten) || ! $talentData->has($level_thirteen) || ! $talentData->has($level_sixteen) || ! $talentData->has($level_twenty)) {
                continue;
            }
            $key = $level_one.'|'.$level_four.'|'.$level_seven.'|'.$level_ten.'|'.$level_thirteen.'|'.$level_sixteen.'|'.$level_twenty;
            if (! array_key_exists($key, $returnData)) {
                $returnData[$key] = [];
                $returnData[$key]['wins'] = 0;
                $returnData[$key]['losses'] = 0;
                $returnData[$key]['games_played'] = 0;

                $returnData[$key]['level_one'] = $replay->level_one;
                $returnData[$key]['level_four'] = $replay->level_four;
                $returnData[$key]['level_seven'] = $replay->level_seven;
                $returnData[$key]['level_ten'] = $replay->level_ten;
                $returnData[$key]['level_thirteen'] = $replay->level_thirteen;
                $returnData[$key]['level_sixteen'] = $replay->level_sixteen;
                $returnData[$key]['level_twenty'] = $replay->level_twenty;
            }

            if ($replay->winner == 1) {
                $returnData[$key]['wins']++;
            } else {
                $returnData[$key]['losses']++;
            }
            $returnData[$key]['games_played']++;

        }

        usort($returnData, function ($a, $b) {
            return $b['games_played'] - $a['games_played'];
        });

        $returnData = array_slice($returnData, 0, 7);

        foreach ($returnData as &$data) {
            $data['level_one'] = $talentData[$data['level_one']];
            $data['level_four'] = $talentData[$data['level_four']];
            $data['level_seven'] = $talentData[$data['level_seven']];
            $data['level_ten'] = $talentData[$data['level_ten']];
            $data['level_thirteen'] = $talentData[$data['level_thirteen']];
            $data['level_sixteen'] = $talentData[$data['level_sixteen']];
            $data['level_twenty'] = $talentData[$data['level_twenty']];
            $data['win_rate'] = round(($data['wins'] / $data['games_played']) * 100, 2);
            $data['hero'] = $hero;
        }

        return $returnData;
    }

    /** Hero level as the single match page shows it: the mastery taunt's range when there is one. */
    public function heroLevelLabel($heroLevel, $masteryTaunt)
    {
        return [1 => '15-25', 2 => '25-50', 3 => '50-75', 4 => '75-100', 5 => '100+'][$masteryTaunt] ?? $heroLevel;
    }

    /** Called when an account's privacy changes, so it takes effect immediately. */
    public function forgetRestrictedAccount($blizzId, $region): void
    {
        $this->cachedRestrictedKeys = null;
        Cache::forget('restricted_account_keys_all_regions');
    }

    /**
     * Accounts whose privacy setting has changed, for the API privacy feed.
     *
     * `private_changed_at` holds one timestamp, overwritten on each flip, so this
     * returns an account at most once carrying its current state — a snapshot, not
     * an event log. A player who went private and public again between two polls
     * appears once, as public. Nothing to replay in order, and no way to grow
     * per-event, so `$since` can reach back as far as a caller likes.
     *
     * Keyset pagination on (timestamp, id) rather than the timestamp alone. The
     * column is second-precision and the backfill stamps every account that was
     * already private with one identical value, so a page boundary falling inside
     * a tie would skip the rest of that second for good. `$afterId` breaks it.
     *
     * @return Collection<int, array{battletag: string, region: int, state: string, changed_at: string, id: int}>
     */
    public function getPrivacyChanges(?Carbon $since, ?int $afterId, int $limit)
    {
        return BattlenetAccount::query()
            ->select('battlenet_accounts_id', 'battletag', 'region', 'private', 'private_changed_at')
            ->whereNotNull('private_changed_at')
            ->when($since !== null, function ($query) use ($since, $afterId) {
                $query->where(function ($cursor) use ($since, $afterId) {
                    $cursor->where('private_changed_at', '>', $since)
                        ->orWhere(function ($tie) use ($since, $afterId) {
                            $tie->where('private_changed_at', '=', $since)
                                ->where('battlenet_accounts_id', '>', $afterId ?? 0);
                        });
                });
            })
            ->orderBy('private_changed_at')
            ->orderBy('battlenet_accounts_id')
            ->limit($limit)
            ->get()
            ->map(fn ($account) => [
                'battletag' => $account->battletag,
                'region' => (int) $account->region,
                'state' => (int) $account->private === 1 ? 'private' : 'public',
                'changed_at' => Carbon::parse($account->private_changed_at)->toIso8601String(),
                'id' => (int) $account->battlenet_accounts_id,
            ]);
    }

    /**
     * Whether a player has hidden their profile or been banned.
     *
     * The site enforces this in CheckIfPrivateProfilePage by redirecting; the
     * public API has no session to make an owner exception with, so a restricted
     * account is refused outright.
     */
    public function isRestrictedAccount($blizz_id, $region): bool
    {
        return isset($this->restrictedAccountKeys()[(int) $blizz_id.'|'.(int) $region]);
    }

    public function calculateMaxReplayNumber()
    {
        return $this->getMaxReplayId();
    }

    public function getMaxReplayId(): int
    {
        return (int) Cache::memo()->remember('max_replay_id', 300, function () {
            Cache::put('max_replay_id_at', now()->timestamp, 300);

            return (int) AnalyticalDb::rows('SELECT replay_id FROM hp.games ORDER BY replay_id DESC LIMIT 1')->first()?->replay_id;
        });
    }

    /**
     * Replays uploaded per second over roughly the last day, from daily snapshots of the max replayID.
     * Uses SEED_DAILY_UPLOADS until the first full day of snapshots exists.
     */
    public function getReplayUploadRate(): float
    {
        $maxId = $this->getMaxReplayId();
        $now = now()->timestamp;
        $snapshot = Cache::get('replay_upload_snapshot');

        if (! $snapshot) {
            Cache::forever('replay_upload_snapshot', ['id' => $maxId, 'at' => $now]);

            return self::SEED_DAILY_UPLOADS / 86400;
        }

        $elapsed = $now - $snapshot['at'];
        if ($elapsed >= 86400) {
            $rate = max(0, $maxId - $snapshot['id']) / $elapsed;
            Cache::forever('replay_upload_rate', $rate);
            Cache::forever('replay_upload_snapshot', ['id' => $maxId, 'at' => $now]);

            return $rate;
        }

        return Cache::get('replay_upload_rate', self::SEED_DAILY_UPLOADS / 86400);
    }

    /** Starting point for the home page replay ticker: the count projected to now, and the per-second rate. */
    public function getReplayTicker(): array
    {
        $count = $this->getMaxReplayId();
        $rate = $this->getReplayUploadRate();

        if ($rate) {
            $cachedAt = Cache::get('max_replay_id_at', now()->timestamp);
            $count += (int) floor($rate * max(0, now()->timestamp - $cachedAt));
        }

        return ['count' => $count, 'rate' => $rate];
    }

    /** Whether the original file for a replay is still stored. */
    public function replayFileIsRetained($dateAdded): bool
    {
        return $dateAdded !== null
            && Carbon::parse($dateAdded)->gt(now()->subWeeks(self::REPLAY_RETENTION_WEEKS));
    }

    public function isOldReplay(int $replayId): bool
    {
        return $replayId < ($this->getMaxReplayId() - self::OLD_REPLAY_THRESHOLD);
    }

    public function getDefaultTimeframeType()
    {
        if (Auth::check()) {
            $user = Auth::user();
        }

        return 'minor';
    }

    public function getDefaultTimeframe()
    {
        return SeasonGameVersion::select('game_version')->played()->orderBy('major', 'DESC')->orderBy('minor', 'DESC')->orderBy('patch', 'DESC')->orderBy('build', 'DESC')->first()->game_version;
    }

    public function getDefaultBuildType()
    {
        if (Auth::check()) {
            $user = Auth::user();

            $talentbuildtype = $user->userSettings->firstWhere('setting', 'talentbuildtype');

            return $talentbuildtype ? $talentbuildtype->value : 'Popular';

        }

        return 'Popular';
    }

    public function getLatestPatch()
    {
        return Cache::memo()->remember('global_latest_patch', 300, function () {
            // By version, not id: ids weren't always added in release order
            return SeasonGameVersion::orderBy('major', 'desc')->orderBy('minor', 'desc')->orderBy('patch', 'desc')->orderBy('build', 'desc')
                ->limit(1)->value('game_version');
        });
    }

    public function getLatestGameDate()
    {
        return Cache::memo()->remember('global_latest_game_date', 300, function () {
            return $this->newestInRecentReplays('game_date', "game_date <= '".now()->toDateTimeString()."'");
        });
    }

    public function getDarkMode()
    {
        $darkModeCookie = request()->cookie('darkmode') === '1' ? '1' : '0';

        if (Auth::check()) {
            $darkmode = Auth::user()->userSettings->firstWhere('setting', 'darkmode');

            return $darkmode ? $darkmode->value : $darkModeCookie;
        }

        return $darkModeCookie;
    }

    public function getBladeGlobals()
    {
        $darkModeValue = $this->getDarkMode();

        $regions = $this->getRegionIDtoString();
        $latestGame = $this->getLatestGameDate();
        $latestGameUtc = Carbon::parse($latestGame, 'UTC');
        $nowUtc = Carbon::now('UTC');

        $isBackendOff = $nowUtc->diffInSeconds($latestGameUtc, absolute: true) > self::PARSING_STALE_MINUTES * 60;

        return [
            'regions' => $regions,
            'darkmode' => $darkModeValue,
            'maxReplayID' => $this->calculateMaxReplayNumber(),
            'latestPatch' => $this->getLatestPatch(),
            'latestGameDate' => $latestGame,
            'isBackendOff' => $isBackendOff,
            'headeralert' => $this->getHeaderAlert(),
            'sitenotice' => $this->getSiteNotice(),
            'uploadernotice' => $this->getUploaderNotice(),
            'heroes' => $this->getHeroes()->sortBy('name')->values(),
            'maps' => $this->getMaps(),
            'xalatathRecapAvailable' => $this->isXalatathRecapAvailable(),
        ];

    }

    public function showcustomgames($battletag, $blizz_id, $region)
    {
        if (Auth::check()) {
            $user = Auth::user();

            if ($user->blizz_id != $blizz_id || $user->region != $region) {
                return false;
            }

            $customgames = $user->userSettings->firstWhere('setting', 'customgames');

            if ($customgames) {
                $customgames = $customgames->value == 1 ? true : false;

            }

            return $customgames;
        }

        return false;
    }

    public function canViewMatchReplay(int $replayID): bool
    {
        $gameType = AnalyticalDb::rows('SELECT game_type FROM hp.games WHERE replay_id = '.$replayID.' LIMIT 1')->first()?->game_type;

        if ($gameType === null) {
            return false;
        }

        if ((int) $gameType !== 0) {
            return true;
        }

        return $this->canViewCustomMatch($replayID);
    }

    public function canViewCustomMatch(int $replayID): bool
    {
        if (! Auth::check()) {
            return false;
        }

        $user = Auth::user();

        $customgames = $user->userSettings->firstWhere('setting', 'customgames');

        if (! $customgames || $customgames->value != 1) {
            return false;
        }

        return AnalyticalDb::rows('SELECT 1 AS played FROM hp.games WHERE replay_id = '.$replayID
            .' AND blizz_id = '.(int) $user->blizz_id.' AND region = '.(int) $user->region.' LIMIT 1')->isNotEmpty();
    }

    public function getPlayerLoadSettings()
    {
        if (Auth::check()) {
            $user = Auth::user();

            $playerload = $user->userSettings->firstWhere('setting', 'playerload');

            $playerload = $playerload ? $playerload->value : true;

            return $playerload;
        }

        return true;
    }

    /**
     * Match History style: Compact cards (true) or Table. The account setting, else the cookie the
     * on-page toggle sets (like talentbuilderstyle), else Compact when logged in and Table when not.
     */
    public function getPlayerMatchStyle()
    {
        if (Auth::check()) {
            $setting = Auth::user()->userSettings->firstWhere('setting', 'playerhistorytable');
            if ($setting) {
                return $setting->value;
            }
        }

        $cookie = request()->cookie('playerhistorytable');
        if ($cookie !== null) {
            return $cookie === '1';
        }

        return Auth::check();
    }

    public function getRegionIDtoString()
    {
        return $regions = [
            1 => 'NA',
            2 => 'EU',
            3 => 'KR',
            /*  4 => "UNK", */
            5 => 'CN',
        ];
    }

    public function getRegionStringToID()
    {
        return $regions = [
            'NA' => 1,
            'EU' => 2,
            'KR' => 3,
            /*  4 => "UNK", */
            'CN' => 5,
        ];
    }

    public function getGameTypeIDtoString()
    {
        return $this->getGameTypes()->keyBy('type_id');
    }

    public function getWeeksSinceSeasonStart()
    {
        if (! is_null($this->cachedWeeksSinceSeasonStart)) {
            return $this->cachedWeeksSinceSeasonStart;
        }

        $season = SeasonDate::orderBy('id', 'desc')->limit(1)->first(['start_date', 'end_date']);

        // Mirror the CalculateLeaderboards (C#) batch: date-only DATEDIFF/7, rounded to the
        // nearest whole week, capped at the season end, floored at 1.
        $startDate = CarbonImmutable::parse($season->start_date, 'America/New_York')->startOfDay();

        // Roll over to the new day's value only once the morning batch has completed (~12pm EST),
        // so the displayed weeks matches the frozen snapshot instead of drifting on live now().
        $nowNy = CarbonImmutable::now('America/New_York');
        $effective = ($nowNy->hour >= self::LEADERBOARD_ROLLOVER_HOUR ? $nowNy : $nowNy->subDay())->startOfDay();

        // Cap at season end (C#: dateDiffValue = min(now, end_date)).
        if ($season->end_date) {
            $endDate = CarbonImmutable::parse($season->end_date, 'America/New_York')->startOfDay();
            if ($effective->gt($endDate)) {
                $effective = $endDate;
            }
        }

        $days = (int) $startDate->diffInDays($effective, absolute: true);
        $weeks = max(1, (int) round($days / 7));

        return $this->cachedWeeksSinceSeasonStart = $weeks;
    }

    public function matchPredictionGetWeeksSinceSeasonStart()
    {
        $startDate = MatchPredictionSeason::orderBy('match_prediction_season_id', 'desc')->limit(1)->value('start_date');
        $startDateCarbon = Carbon::parse($startDate);
        $currentDate = Carbon::now();

        return (int) $startDateCarbon->diffInWeeks($currentDate, absolute: true);
    }

    public function getBlizzIDGivenFullBattletag($battletag, $region)
    {
        $blizzID = Battletag::where('battletag', $battletag)
            ->where('region', $region)
            ->orderBy('latest_game', 'DESC')
            ->first();

        if (is_null($blizzID)) {
            return null;
        } else {
            return $blizzID->blizz_id;
        }
    }

    /**
     * @deprecated Laravel cache TTL is in seconds. Use calculateCacheTimeInSeconds().
     */
    public function calculateCacheTimeInMinutes($timeframe)
    {
        return $this->calculateCacheTimeInSeconds($timeframe);
    }

    public function isGlobalAsyncEnabled(): bool
    {
        $explicit = getenv('GLOBAL_ASYNC_ENABLED');
        if ($explicit !== false && $explicit !== '') {
            return filter_var($explicit, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) config('global.async_enabled');
    }

    public function shouldBypassGlobalCache(): bool
    {
        // The deploy's own APP_URL, not the request's host: see GlobalDebugController.
        $allowed = str_contains((string) config('app.url'), 'develop')
            || ! app()->environment('production');

        if (! $allowed) {
            return false;
        }

        $explicit = getenv('GLOBAL_BYPASS_CACHE');
        if ($explicit !== false && $explicit !== '') {
            return filter_var($explicit, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) config('global.bypass_cache');
    }

    public function usesProductionCaching(): bool
    {
        return app()->environment('production') || (bool) config('cache.use_locally');
    }

    public function calculateCacheTimeInSeconds($timeframe)
    {
        return $this->calculateCacheWindow($timeframe)->ttl;
    }

    public function calculateCacheWindow(array $timeframe): GlobalCacheWindow
    {
        if (! $this->usesProductionCaching()) {
            return new GlobalCacheWindow(0, null);
        }

        $normalized = array_values($timeframe);
        sort($normalized);
        $cacheKey = 'global_cache_window|'.hash('sha256', json_encode($normalized));

        [$ttl, $fresh] = Cache::memo()->remember($cacheKey, 60, function () use ($timeframe) {
            $window = $this->resolveCacheWindow($timeframe);

            return [$window->ttl, $window->fresh];
        });

        return new GlobalCacheWindow($ttl, $fresh);
    }

    private function resolveCacheWindow(array $timeframe): GlobalCacheWindow
    {
        $latestPatch = $this->getLatestPatch();
        $latestAdded = SeasonGameVersion::where('game_version', $latestPatch)->value('patch_release_date');
        $sinceLatest = (int) Carbon::now()->diffInMinutes(new Carbon($latestAdded), absolute: true);

        // Any timeframe that includes the live patch is still receiving games: a major
        // patch or a multi-build selection included, not only the latest build on its own.
        if (in_array($latestPatch, $timeframe, true)) {
            $window = $this->recentPatchWindow($sinceLatest);

            if (config('global.freeze_live_cache')) {
                return new GlobalCacheWindow($window->ttl, null);
            }

            // The live patch on its own is a small query: stale after an hour at most
            if (count(array_unique($timeframe)) === 1 && $window->fresh > 60 * 60) {
                return new GlobalCacheWindow($window->ttl, 60 * 60);
            }

            return $window;
        }

        // The build it replaced keeps getting late uploads for a while. Found from the
        // same latest patch, so the two can't disagree while their caches turn over.
        if ($sinceLatest < 1440 * 7) {
            $previousPatch = SeasonGameVersion::where('game_version', '!=', $latestPatch)
                ->orderBy('id', 'desc')
                ->value('game_version');

            if (in_array($previousPatch, $timeframe, true)) {
                return $this->recentPatchWindow($sinceLatest);
            }
        }

        // Oldest by release date: comparing version strings puts 2.55.10 before 2.55.9.
        $date = SeasonGameVersion::whereIn('game_version', $timeframe)->min('patch_release_date');

        // The oldest patches have no date recorded. Carbon would read that as now.
        if ($date === null) {
            return new GlobalCacheWindow(365 * 24 * 60 * 60, null);
        }

        $changeInMinutes = (int) Carbon::now()->diffInMinutes(new Carbon($date), absolute: true);

        return new GlobalCacheWindow(max(60, (int) $changeInMinutes * 60), null);
    }

    /** @param  int  $minutes  Since the latest patch was added. */
    private function recentPatchWindow(int $minutes): GlobalCacheWindow
    {
        if ($minutes < 1440) { // 1 day
            return new GlobalCacheWindow(60 * 60, 15 * 60);
        } elseif ($minutes < 1440 * 3.5) { // half week
            return new GlobalCacheWindow(24 * 60 * 60, 60 * 60);
        } elseif ($minutes < 1440 * 14) { // 2 weeks
            return new GlobalCacheWindow(7 * 24 * 60 * 60, 6 * 60 * 60);
        }

        return new GlobalCacheWindow(7 * 24 * 60 * 60, 24 * 60 * 60);
    }

    public function getGameTypes()
    {
        if ($this->cachedGameTypes === null) {
            $this->cachedGameTypes = Cache::memo('lookups')->remember('global_game_types', 3600, function () {
                return GameType::orderBy('type_id', 'ASC')->get();
            });
        }

        return clone $this->cachedGameTypes;
    }

    public function getHeroes()
    {
        if ($this->cachedHeroes === null) {
            $this->cachedHeroes = Cache::memo('lookups')->remember('global_heroes', 3600, function () {
                return Hero::orderBy('name', 'ASC')->get();
            });
        }

        return clone $this->cachedHeroes;
    }

    /** Every talent, playable or not, keyed by talent_id. Old builds reference retired talents. */
    public function getAllTalentsKeyed()
    {
        return Cache::memo('lookups')->remember('heroes_data_talents_all_statuses_keyed', 3600, fn () => HeroesDataTalent::withAllStatuses()->get()->keyBy('talent_id'));
    }

    /** Esports leagues with player pages, for the nav's recent-player menus. Row colours are in nav.blade.php. */
    private const ESPORT_NAV_LEAGUES = [
        'NGS' => [
            'schema' => 'heroesprofile_ngs',
            'esport' => 'NGS',
            'name' => 'NGS',
            'logo' => '/images/NGS/ngs.png',
            'tabs' => ['standings' => 'Standings', 'divisions' => 'Divisions', 'teams' => 'Teams', 'playerSearch' => 'Player Search', 'recentMatches' => 'Recent Matches', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
        'CCL' => [
            'schema' => 'heroesprofile_ccl',
            'esport' => 'CCL',
            'name' => 'CCL',
            'label' => 'CCL',
            'logo' => '/images/CCL/600-600-HHE_CCL_Logo_rectangle.png',
            'tabs' => ['organizations' => 'Organizations', 'recentMatches' => 'Recent Matches', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
        'MastersClash' => [
            'schema' => 'heroesprofile_mcl',
            'esport' => 'MastersClash',
            'name' => 'Masters Clash',
            'label' => 'MCL',
            'logo' => '/images/MCL/no-image.png',
            'tabs' => ['teams' => 'Teams', 'recentMatches' => 'Recent Matches', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
        'hi' => [
            'schema' => 'heroesprofile_hi',
            'esport' => 'HeroesInternational',
            'tournament' => 'main',
            'name' => 'Heroes International',
            'label' => 'HI',
            'logo' => '/images/HI/heroes_international.png',
            'tabs' => ['teams' => 'Teams', 'recentMatches' => 'Recent Matches', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
        'hi_nc' => [
            'schema' => 'heroesprofile_hi_nc',
            'esport' => 'HeroesInternational',
            'tournament' => 'nationscup',
            'name' => 'Nations Cup',
            'label' => 'HI NC',
            'logo' => '/images/HI/heroes_international.png',
            'tabs' => ['teams' => 'Teams', 'recentMatches' => 'Recent Matches', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
        // name and logo come from the series
        'Other' => [
            'schema' => 'heroesprofile_ml',
            'esport' => 'Other',
            'tabs' => ['teams' => 'Teams', 'players' => 'Players', 'overallHeroStats' => 'Overall Hero Stats', 'overallTalentStats' => 'Overall Talent Stats'],
        ],
    ];

    /**
     * A recent-player cookie's league and its links, or null if it names no known league.
     * The cookie has league (the URL name), plus tournament for HI and series for Other.
     */
    public function esportNavLeague(array $account): ?array
    {
        $key = match ($account['league'] ?? null) {
            'NGS', 'CCL', 'MastersClash', 'Other' => $account['league'],
            'HeroesInternational' => match ($account['tournament'] ?? null) {
                'main' => 'hi',
                'nationscup' => 'hi_nc',
                default => null,
            },
            default => null,
        };

        return is_null($key) ? null : $this->esportNavDescriptor($key, $account['battletag'], $account['blizz_id'], $account['series'] ?? null);
    }

    /** Other's series names => icon file. */
    private function getEsportOtherSeriesIcons(): array
    {
        return Cache::memo('lookups')->remember('esport_other_series_icons', 3600, fn () => DB::table('heroesprofile_ml.series')->whereNotNull('name')->pluck('icon', 'name')->all());
    }

    private function esportNavDescriptor(string $key, $battletag, $blizz_id, $series = null): ?array
    {
        $league = self::ESPORT_NAV_LEAGUES[$key];
        $query = isset($league['tournament']) ? '?tournament='.$league['tournament'] : '';

        if ($key === 'Other') {
            $icons = $this->getEsportOtherSeriesIcons();
            if (! is_string($series) || ! array_key_exists($series, $icons)) {
                return null;
            }
            $root = '/Esports/Other/'.rawurlencode($series);
            $league['name'] = $series;
            $league['label'] = $series;
            $league['logo'] = '/images/EsportOther/'.($icons[$series] ?: 'heroesprofilelogo.png');
        } else {
            $root = '/Esports/'.$league['esport'];
        }

        $main = $root.$query;
        $tabs = [];
        foreach ($league['tabs'] as $tab => $label) {
            $tabs[$main.($query ? '&' : '?').'tab='.$tab] = $label;
        }

        return [
            'key' => $key,
            'name' => $league['name'],
            // Shown beside the logo where the logo doesn't spell the league out; NGS's does
            'label' => $league['label'] ?? null,
            'logo' => $league['logo'],
            'main' => $main,
            'tabs' => $tabs,
            'url' => $root.'/Player/'.rawurlencode($battletag).'/'.$blizz_id,
            'query' => $query,
        ];
    }

    /** Every map, playable or not, keyed by map_id. */
    public function getAllMapsKeyed()
    {
        return Cache::memo('lookups')->remember('maps_all_keyed', 3600, fn () => Map::all()->keyBy('map_id'));
    }

    public function getMaps()
    {
        if ($this->cachedMaps === null) {
            $this->cachedMaps = Cache::memo('lookups')->remember('global_maps', 3600, function () {
                return Map::where('playable', 1)->orderBy('name', 'ASC')->get();
            });
        }

        return clone $this->cachedMaps;
    }

    /**
     * Playable talents grouped by hero. Level 0 is excluded — those are a hero's
     * base abilities, not draftable talents.
     *
     * Cached per hero because the whole set is large; the model's global scope
     * already limits this to playable rows.
     */
    public function getPlayableHeroesTalents($heroName = null)
    {
        $cacheKey = 'global_playable_heroes_talents|'.($heroName ?? 'all');

        return Cache::memo('lookups')->remember($cacheKey, 3600, function () use ($heroName) {
            return HeroesDataTalent::where('level', '!=', 0)
                ->when($heroName, fn ($query) => $query->where('hero_name', $heroName))
                ->orderBy('hero_name')
                ->orderBy('level')
                ->orderBy('sort')
                ->get()
                ->groupBy('hero_name');
        });
    }

    /**
     * Every patch, newest first — ordered by version components rather than `id`,
     * matching getDefaultTimeframe() and the filter timeframe lists. Insertion
     * order and version order are not the same thing when a patch is backfilled.
     */
    public function getPatches()
    {
        return Cache::memo('lookups')->remember('global_patches', 600, function () {
            return SeasonGameVersion::orderBy('major', 'DESC')
                ->orderBy('minor', 'DESC')
                ->orderBy('patch', 'DESC')
                ->orderBy('build', 'DESC')
                ->get();
        });
    }

    /**
     * Hero bans for a match, grouped by team and resolved to hero records.
     *
     * `$schema` because esports matches live in sibling schemas; the public API
     * only ever asks for the default one.
     */
    public function getReplayBans($replayID, $schema = 'heroesprofile')
    {
        $heroData = $this->getHeroesByID();

        $bans = $schema === 'heroesprofile'
            ? collect(AnalyticalDb::rows('SELECT bans FROM hp.games WHERE replay_id = '.(int) $replayID.' LIMIT 1')->first()?->bans ?? [])
                ->map(fn ($ban) => (object) ['team' => (int) $ban['team'], 'hero' => (int) $ban['hero']])
            : DB::table($schema.'.replay_bans')->select('team', 'hero')->where('replayID', $replayID)->orderBy('ban_id')->get();

        return $bans
            ->groupBy('team')
            ->map(function ($teamGroup) use ($heroData) {
                return $teamGroup->map(function ($replayBan) use ($heroData) {
                    $replayBan->hero = $heroData[$replayBan->hero] ?? $replayBan->hero;

                    return $replayBan;
                });
            });
    }

    /**
     * The draft in the order it happened — every ban and pick, one row per action.
     *
     * `type` is a varchar of `0` or `1` in the table; it is reported as `Ban` or
     * `Pick` here, matching what the match page shows for the same rows.
     *
     * `player_slot` is passed through as stored. It does not mean the same thing
     * for both kinds of row — bans carry a team, picks carry the drafting player's
     * slot — so it is left as the number it is rather than given a name that would
     * be wrong half the time.
     */
    public function getReplayDraftOrder($replayID, $schema = 'heroesprofile')
    {
        $heroData = $this->getHeroesByID();

        $draft = $schema === 'heroesprofile'
            ? collect(AnalyticalDb::rows('SELECT draft_order FROM hp.games WHERE replay_id = '.(int) $replayID.' LIMIT 1')->first()?->draft_order ?? [])
                ->map(fn ($pick) => (object) ['pick_number' => (int) $pick['pick_number'], 'type' => (string) $pick['type'],
                    'player_slot' => $pick['player_slot'] === null ? null : (int) $pick['player_slot'], 'hero' => (int) $pick['hero']])
            : DB::table($schema.'.replay_draft_order')->select('pick_number', 'type', 'player_slot', 'hero')
                ->where('replayID', $replayID)->orderBy('pick_number')->get();

        return $draft
            ->map(function ($row) use ($heroData) {
                $row->type = (int) $row->type === 0 ? 'Ban' : 'Pick';
                // Hero 0 is a slot that timed out without a selection.
                $row->hero = $row->hero == 0 ? null : ($heroData[$row->hero] ?? $row->hero);

                return $row;
            });
    }

    public function getHeroesByID()
    {
        $heroData = $this->getHeroes();
        $heroData = $heroData->keyBy('id');

        return $heroData;
    }

    public function getHeroModel($heroName)
    {
        return Hero::firstWhere('name', $heroName);
    }

    public function getSeasonsData()
    {
        if ($this->cachedSeasonsData === null) {
            $this->cachedSeasonsData = Cache::memo('lookups')->remember('global_seasons_data', 600, function () {
                return SeasonDate::orderBy('id', 'desc')->get();
            });
        }

        return clone $this->cachedSeasonsData;
    }

    /**
     * Seasons and a date range are one or the other; the range wins if both are sent.
     * `$seasons` may be null, 'All', one season id or an array of them.
     * `$endDate` is inclusive.
     */
    public function applySeasonsOrDateRange($query, $seasons, $startDate = null, $endDate = null, $column = 'game_date')
    {
        if ($startDate || $endDate) {
            return $query
                ->when($startDate, function ($query) use ($column, $startDate) {
                    return $query->where($column, '>=', $startDate);
                })
                ->when($endDate, function ($query) use ($column, $endDate) {
                    return $query->where($column, '<', Carbon::parse($endDate)->addDay()->toDateString());
                });
        }

        $seasonIds = collect((array) $seasons)->reject(fn ($season) => is_null($season) || $season === 'All');

        if ($seasonIds->isEmpty()) {
            return $query;
        }

        $seasonDates = $this->getSeasonsData()->whereIn('id', $seasonIds->all());

        if ($seasonDates->isEmpty()) {
            return $query;
        }

        return $query->where(function ($query) use ($column, $seasonDates) {
            foreach ($seasonDates as $seasonDate) {
                $query->orWhere(function ($query) use ($column, $seasonDate) {
                    $query->where($column, '>=', $seasonDate->start_date)
                        ->where($column, '<', $seasonDate->end_date);
                });
            }
        });
    }

    /** applySeasonsOrDateRange() as an hp.games condition ('1' when there's no filter) */
    public function seasonsOrDateRangeSql($seasons, $startDate = null, $endDate = null, string $column = 'game_date'): string
    {
        if ($startDate || $endDate) {
            $parts = [];
            if ($startDate) {
                $parts[] = "$column >= '".Carbon::parse($startDate)->toDateTimeString()."'";
            }
            if ($endDate) {
                $parts[] = "$column < '".Carbon::parse($endDate)->addDay()->toDateString()."'";
            }

            return implode(' AND ', $parts);
        }

        $seasonIds = collect((array) $seasons)->reject(fn ($season) => is_null($season) || $season === 'All');
        $seasonDates = $seasonIds->isEmpty() ? collect() : $this->getSeasonsData()->whereIn('id', $seasonIds->all());

        if ($seasonDates->isEmpty()) {
            return '1';
        }

        return '('.$seasonDates->map(fn ($season) => "($column >= '".Carbon::parse($season->start_date)->toDateTimeString()
            ."' AND $column < '".Carbon::parse($season->end_date)->toDateTimeString()."')")->implode(' OR ').')';
    }

    /**
     * Leaves out replays recorded in replay_duplicates (a second copy of a game
     * already stored). `$column` is the query's replayID column.
     */
    public function excludeDuplicateReplays($query, $column = 'replay.replayID')
    {
        return $query->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
            ->from('replay_duplicates')
            ->whereColumn('replay_duplicates.replayID', $column));
    }

    /**
     * The kept copy of a hidden duplicate replay, or null if the replay isn't hidden.
     */
    public function duplicateOf(int $replayID): ?int
    {
        $keptReplayID = DB::connection('heroesprofile')->table('replay_duplicates')
            ->where('replayID', $replayID)
            ->value('duplicate_of');

        return $keptReplayID === null ? null : (int) $keptReplayID;
    }

    /**
     * Newest replay the player has for these filters, used to tell whether a cached
     * profile page is stale. Held for a minute so paging and moving between profile
     * pages don't rescan the player's history each time.
     */
    public function latestPlayerReplayId($blizz_id, $region, $game_type, $season, $startDate = null, $endDate = null): ?int
    {
        $key = 'player_latest_replay|'.hash('sha256', json_encode(GlobalCacheKey::normalize([
            'blizz_id' => $blizz_id,
            'region' => $region,
            'game_type' => $game_type,
            'season' => $season,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ])));

        return Cache::store('database')->remember($key, 60, function () use ($blizz_id, $region, $game_type, $season, $startDate, $endDate) {
            $gameTypeIds = $game_type
                ? GameType::whereIn('short_name', (array) $game_type)->pluck('type_id')->toArray()
                : null;

            $id = AnalyticalDb::rows('SELECT max(replay_id) AS latest FROM hp.games WHERE blizz_id = '.(int) $blizz_id.' AND region = '.(int) $region
                .($gameTypeIds ? ' AND game_type IN ('.AnalyticalDb::ints($gameTypeIds).')' : '')
                .' AND '.$this->seasonsOrDateRangeSql($season, $startDate, $endDate).' AND is_duplicate = 0 HAVING count() > 0')->first()?->latest;

            return $id === null ? null : (int) $id;
        });
    }

    /**
     * Newest value of a date column among the most recent replays. A max() over hp.games reads all of it (7 s for
     * date_added); a replay_id range reads the by_replay projection in milliseconds.
     */
    private function newestInRecentReplays(string $column, string $where = '1'): ?string
    {
        return AnalyticalDb::rows(
            "SELECT toString(maxOrNull($column)) AS newest FROM hp.games
             WHERE replay_id > (SELECT replay_id FROM hp.games ORDER BY replay_id DESC LIMIT 1) - ".self::RECENT_REPLAYS." AND $where"
        )->first()?->newest;
    }

    /**
     * The date_added up to which every replay is fully written: the newest date_added less COUNT_LAG_SECONDS. The parser
     * inserts replay, then player, scores and talents without a transaction, and replayIDs land out of order (parallel
     * parsing, retries keep their old ID), so incremental player caches count by date_added up to this cutoff.
     */
    public function countCutoff(): ?string
    {
        $newest = $this->newestInRecentReplays('date_added');

        return $newest ? Carbon::parse($newest)->subSeconds(self::COUNT_LAG_SECONDS)->toDateTimeString() : null;
    }

    /**
     * Whether the player has a game added after $since and up to $until. $filters gets the replay ⨝ player query (game
     * type, season, map...). With few replays added site-wide since $since it walks those through dateAdded; past
     * NEWER_REPLAY_WINDOW, the player's own games are cheaper.
     */
    public function hasGamesAddedBetween(int $blizz_id, int $region, string $since, string $until, callable $filters): bool
    {
        $addedSince = DB::query()
            ->fromSub(DB::table('replay')->where('date_added', '>', $since)->select(DB::raw(1))->limit(self::NEWER_REPLAY_WINDOW + 1), 'recent')
            ->count();

        if ($addedSince === 0) {
            return false;
        }

        return DB::table('replay')
            ->when($addedSince <= self::NEWER_REPLAY_WINDOW, fn ($query) => $query->forceIndex('dateAdded'))
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->where('player.blizz_id', $blizz_id)
            ->where('replay.region', $region)
            ->where('replay.date_added', '>', $since)
            ->where('replay.date_added', '<=', $until)
            ->tap($filters)
            ->tap(fn ($query) => $this->excludeDuplicateReplays($query))
            ->exists();
    }

    public function getSeasonFromDate($date)
    {
        // Same boundary as the season filters: start inclusive, end exclusive
        return SeasonDate::where('start_date', '<=', $date)->where('end_date', '>', $date)->value('id');
    }

    /**
     * Whether the filters open with their advanced filters showing: the account setting, else the cookie
     * the filters' Show/Hide advanced filters toggle sets (like talentbuilderstyle), else hidden.
     */
    public function getAdvancedFilterShowDefault()
    {
        $setting = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'advancedfiltering')
            : null;

        if ($setting) {
            return (bool) $setting->value;
        }

        return request()->cookie('advancedfiltering') === 'true';
    }

    public function getGameTypeDefault($type)
    {

        if (Auth::check()) {
            $user = Auth::user();

            if ($type == 'single') {
                $gameTypeSetting = $user->userSettings->firstWhere('setting', 'game_type');
                if ($gameTypeSetting) {
                    return [$gameTypeSetting->value];
                }
            } else {
                $gameTypeSetting = $user->userSettings->firstWhere('setting', 'multi_game_type');
                if ($gameTypeSetting) {
                    $gameTypeValue = $gameTypeSetting->value;

                    return explode(',', $gameTypeSetting->value);
                }
            }

        }

        return ['sl'];
    }

    public function getTalentStatsLayout(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'talentStatsLayout')?->value
            : null;

        $value ??= request()->cookie('talentStatsLayout');

        return $value === 'compact' ? 'compact' : 'table';
    }

    /** Account setting first, then the cookie; anything unsupported is English. */
    public function getLocale(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'locale')?->value
            : null;

        $value ??= request()->cookie('locale');

        return is_string($value) && array_key_exists($value, config('app.supported_locales')) ? $value : 'en';
    }

    public function getTalentBuilderStyle(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'talentbuilderstyle')?->value
            : null;

        $value ??= request()->cookie('talentbuilderstyle');

        return in_array($value, ['vertical', 'horizontal'], true) ? $value : 'table';
    }

    // The leaderboard's Hero, Role and Map grouping, Player Rank or games played, saved like talentstatsstyle; Player Rank until one is picked
    public function getLeaderboardGroupBy(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'leaderboardgroupby')?->value
            : null;

        $value ??= request()->cookie('leaderboardgroupby');

        return $value === 'games' ? 'games' : 'rank';
    }

    // The talent stats grid's Vertical/Horizontal/Table layout, saved like talentbuilderstyle; Table until one is picked
    public function getTalentStatsStyle(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'talentstatsstyle')?->value
            : null;

        $value ??= request()->cookie('talentstatsstyle');

        return in_array($value, ['vertical', 'horizontal'], true) ? $value : 'table';
    }

    public function getTalentBuilderLoad(): string
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'talentbuilderload')?->value
            : null;

        $value ??= request()->cookie('talentbuilderload');

        return $value === 'filter' ? 'filter' : 'auto';
    }

    /** Hero Stats shows Ban Rate split into Early Ban and Mid Ban (account setting, else cookie) */
    public function getHeroStatsBanPhases(): bool
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'herostatsbanphases')?->value
            : null;

        $value ??= request()->cookie('herostatsbanphases');

        return $value === '1';
    }

    public function getDashboardHideNav(): bool
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'dashboardhidenav')?->value
            : null;

        $value ??= request()->cookie('dashboardhidenav');

        return $value === '1';
    }

    public function getTalentBuilderWinRates(): bool
    {
        $value = Auth::check()
            ? Auth::user()->userSettings->firstWhere('setting', 'talentbuilderwinrates')?->value
            : null;

        $value ??= request()->cookie('talentbuilderwinrates');

        return $value === '1';
    }

    /**
     * Game types preselected on player pages: the user's saved default, otherwise every type.
     * Never includes custom games; match history only offers them as an option.
     */
    public function getPlayerGameTypeDefault()
    {
        $gameTypes = ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'];

        if (Auth::check()) {
            $gameTypeSetting = Auth::user()->userSettings->firstWhere('setting', 'player_multi_game_type');
            if ($gameTypeSetting && trim($gameTypeSetting->value) !== '') {
                $gameTypes = explode(',', $gameTypeSetting->value);
            }
        }

        return $gameTypes;
    }

    // MMR is one game type at a time
    public function getMMRGameTypeDefault()
    {
        if (Auth::check()) {
            $gameTypeSetting = Auth::user()->userSettings->firstWhere('setting', 'player_multi_game_type');
            if ($gameTypeSetting && trim($gameTypeSetting->value) !== '') {
                return [explode(',', $gameTypeSetting->value)[0]];
            }
        }

        return ['sl'];
    }

    public function getDefaultSeason()
    {
        // A season added ahead of its start date isn't the default until it begins
        return SeasonDate::where('start_date', '<=', now())->orderBy('id', 'DESC')->value('id');
    }

    /**
     * The running prediction season. Opens a new one the first time it's asked for
     * after a new season_dates row starts, and closes the previous one.
     */
    public function getDefaultMatchPredictionSeason()
    {
        if (! is_null($this->cachedMatchPredictionSeason)) {
            return $this->cachedMatchPredictionSeason;
        }

        $gameSeason = SeasonDate::where('start_date', '<=', now())->orderBy('id', 'desc')->first(['id', 'start_date']);
        $latest = MatchPredictionSeason::orderBy('match_prediction_season_id', 'desc')->first();

        if ($gameSeason && $latest && $gameSeason->start_date > $latest->start_date
            && ! MatchPredictionSeason::where('season_dates_id', $gameSeason->id)->exists()) {
            $startDate = Carbon::parse($gameSeason->start_date);

            // Unique on season_dates_id, so a concurrent request can't open it twice.
            $opened = DB::connection('heroesprofile')->table('match_prediction_season')->insertOrIgnore([
                'season' => $latest->season + 1,
                'season_dates_id' => $gameSeason->id,
                'start_date' => $startDate,
            ]);

            if ($opened) {
                MatchPredictionSeason::where('match_prediction_season_id', $latest->match_prediction_season_id)
                    ->whereNull('end_date')
                    ->update(['end_date' => $startDate->copy()->subSecond()]);
            }
        }

        return $this->cachedMatchPredictionSeason = MatchPredictionSeason::orderBy('match_prediction_season_id', 'desc')->value('match_prediction_season_id');
    }

    /**
     * Parse a version string into its numeric components
     */
    private function parseVersionString($versionString)
    {
        $parts = explode('.', $versionString);

        return [
            'major' => (int) ($parts[0] ?? 0),
            'minor' => (int) ($parts[1] ?? 0),
            'patch' => (int) ($parts[2] ?? 0),
            'build' => (int) ($parts[3] ?? 0),
        ];
    }

    /**
     * Apply version filtering to a query using numeric comparison
     */
    /**
     * Game versions a globals query may name: carrying globals data, and no older
     * than the floor the filters offer.
     *
     * @return array<int, string>
     */
    /**
     * season_game_versions ids of the builds with games in hp.games (custom games aside), from the Hero Overview's
     * per-patch totals (milliseconds; hp.games itself takes seconds). Kept 10 minutes: a new build shows up in the
     * filters within 10 minutes of its first game.
     *
     * @return array<int>
     */
    public function playedGameVersionIds(): array
    {
        return Cache::memo('lookups')->remember('played_game_version_ids', 600, fn () => AnalyticalDb::rows(
            'SELECT DISTINCT game_version_id FROM hp.hero_patch_totals'
        )->map(fn ($row) => (int) $row->game_version_id)->all());
    }

    /**
     * The public API's floor: the first build of the previous major patch, so API keys reach the last two major
     * patches only. Moves on by itself when a new major patch ships.
     */
    public function apiMinimumPatch(): string
    {
        return Cache::memo('lookups')->remember('api_minimum_patch', 600, function () {
            $byMajor = [];
            foreach ($this->queryableGameVersions(self::MINIMUM_GLOBALS_PATCH_OLDEST) as $version) {
                $parts = explode('.', self::displayVersion($version));
                $byMajor[$parts[0].'.'.$parts[1]][] = $version;
            }
            uksort($byMajor, fn ($a, $b) => version_compare($b, $a));
            $previous = array_values($byMajor)[1] ?? array_values($byMajor)[0] ?? [self::MINIMUM_GLOBALS_PATCH];
            usort($previous, 'version_compare');

            return $previous[0];
        });
    }

    public function queryableGameVersions(?string $minimum = null): array
    {
        $query = SeasonGameVersion::select('game_version')->played();

        return $this->applyVersionFilter($query, $minimum ?? self::MINIMUM_GLOBALS_PATCH)
            ->orderBy('major', 'DESC')
            ->orderBy('minor', 'DESC')
            ->orderBy('patch', 'DESC')
            ->orderBy('build', 'DESC')
            ->pluck('game_version')
            ->all();
    }

    /**
     * Patches that global statistics will actually accept, as full rows.
     *
     * Back to the oldest any endpoint accepts, builds with games only. Endpoints
     * differ in how far back they go, so the public `/patches` endpoint lists each
     * one's oldest patch beside this. getPatches() stays unfiltered for the site's
     * own use.
     */
    public function getQueryablePatches()
    {
        return Cache::memo('lookups')->remember('global_patches_queryable_oldest', 600, function () {
            return $this->applyVersionFilter(
                SeasonGameVersion::played(),
                self::MINIMUM_GLOBALS_PATCH_OLDEST
            )
                ->orderBy('major', 'DESC')
                ->orderBy('minor', 'DESC')
                ->orderBy('patch', 'DESC')
                ->orderBy('build', 'DESC')
                ->get();
        });
    }

    private function applyVersionFilter($query, $minimumVersionString)
    {
        $minVersion = $this->parseVersionString($minimumVersionString);

        return $query->where(function ($q) use ($minVersion) {
            $q->where('major', '>', $minVersion['major'])
                ->orWhere(function ($q2) use ($minVersion) {
                    $q2->where('major', '=', $minVersion['major'])
                        ->where('minor', '>', $minVersion['minor']);
                })
                ->orWhere(function ($q3) use ($minVersion) {
                    $q3->where('major', '=', $minVersion['major'])
                        ->where('minor', '=', $minVersion['minor'])
                        ->where('patch', '>', $minVersion['patch']);
                })
                ->orWhere(function ($q4) use ($minVersion) {
                    $q4->where('major', '=', $minVersion['major'])
                        ->where('minor', '=', $minVersion['minor'])
                        ->where('patch', '=', $minVersion['patch'])
                        ->where('build', '>=', $minVersion['build']);
                });
        });
    }

    public function getFilterData($overrideDefaultPatchVersion = false, $defaultPatchVersion = null)
    {
        $filtersMinimumPatch = self::MINIMUM_GLOBALS_PATCH;

        if ($overrideDefaultPatchVersion) {
            $filtersMinimumPatch = $defaultPatchVersion;
        }

        // remember() with a 0 TTL still returns an existing entry, and local shares prod's cache table
        if (! $this->usesProductionCaching()) {
            return $this->localizeFilterLabels($this->buildFilterData($filtersMinimumPatch));
        }

        $cacheKey = GlobalCacheKey::prefix('filter_data', self::FILTER_DATA_CACHE_VERSION).'|'.$filtersMinimumPatch;

        return $this->localizeFilterLabels(Cache::memo('lookups')->remember($cacheKey, 600, function () use ($filtersMinimumPatch) {
            return $this->buildFilterData($filtersMinimumPatch);
        }));
    }

    /** Hero and map options get a display label in the chosen language; codes and names stay English. */
    private function localizeFilterLabels(\stdClass $filterData): \stdClass
    {
        $locale = app()->getLocale();
        if ($locale === 'en') {
            return $filterData;
        }

        $names = app(LocalizedGameStrings::class)->names($locale);
        $filterData = clone $filterData;

        $filterData->heroes = collect($filterData->heroes)
            ->map(fn ($hero) => $hero + ['label' => $names['heroes'][$hero['name']] ?? $hero['name']]);
        $filterData->game_maps = collect($filterData->game_maps)
            ->map(fn ($map) => $map + ['label' => $names['maps'][$map['name']] ?? $map['name']]);

        // "2026 Season 3" and "Season 3" are built in English in buildFilterData()
        $seasonLabel = function ($season) {
            if (preg_match('/^(\d+) Season (.+)$/', $season['name'], $m)) {
                return $season + ['label' => __(':year Season :season', ['year' => $m[1], 'season' => $m[2]])];
            }
            if (preg_match('/^Season (.+)$/', $season['name'], $m)) {
                return $season + ['label' => __('Season :season', ['season' => $m[1]])];
            }

            return $season + ['label' => __($season['name'])];
        };
        $filterData->seasons = collect($filterData->seasons)->map($seasonLabel);
        $filterData->match_prediction_seasons = collect($filterData->match_prediction_seasons)->map($seasonLabel);

        return $filterData;
    }

    /**
     * The current and previous major patches, which the filters let you pick together.
     *
     * @param  iterable<int, array{code: string}>  $timeframes  Newest first.
     * @return array<int, string>
     */
    private function resolveCombinableMajorPatches(iterable $timeframes): array
    {
        $majors = [];

        foreach ($timeframes as $timeframe) {
            $majors[implode('.', array_slice(explode('.', $timeframe['code']), 0, 2))] = true;
        }

        $majors = array_keys($majors);

        return count($majors) < 2 ? [] : [$majors[0], $majors[1]];
    }

    private function buildFilterData(string $filtersMinimumPatch): \stdClass
    {
        $filterData = new \stdClass;

        $filterData->timeframe_type = [
            ['code' => 'major', 'name' => 'Major Patch'],
            ['code' => 'major_grouped', 'name' => 'Major Sub Patch'],
            ['code' => 'minor', 'name' => 'Minor Patch'],
        ];

        // Codes are the corrected versions (displayVersion), newest first; getTimeframeFilterValues turns them back
        $versions = $this->applyVersionFilter(
            SeasonGameVersion::select('game_version', 'patch_notes_url', 'patch_release_date')->played(), $filtersMinimumPatch
        )->get()
            ->map(function ($item) {
                $item->display = self::displayVersion($item->game_version);

                return $item;
            })
            ->sortByDesc(fn ($item) => array_map('intval', explode('.', $item->display)))
            ->values();
        $prefix = fn (string $version, int $parts) => implode('.', array_slice(explode('.', $version), 0, $parts));

        $filterData->timeframes = $versions->map(fn ($item) => [
            'code' => $item->display,
            'name' => $item->display,
            'patch_notes_url' => $item->patch_notes_url,
            // The release date, under the name both designs' filters read
            'date_added' => $item->patch_release_date?->toIso8601String(),
        ]);
        $filterData->timeframes_grouped = $versions->map(fn ($item) => $prefix($item->display, 2))->unique()->values()
            ->map(fn ($major) => ['code' => $major, 'name' => $major]);
        $filterData->timeframes_sub_grouped = $versions->map(fn ($item) => $prefix($item->display, 3))->unique()->values()
            ->map(fn ($sub) => ['code' => $sub, 'name' => $sub]);

        $filterData->combinable_major_patches = $this->resolveCombinableMajorPatches($filterData->timeframes);

        // name stays the short code everywhere it shows; badge and detail are for dropdowns that put the code in a chip
        // beside what the region covers
        $filterData->regions = [
            ['code' => 'NA', 'name' => 'NA', 'badge' => 'NA', 'detail' => 'Americas'],
            ['code' => 'EU', 'name' => 'EU', 'badge' => 'EU', 'detail' => 'Europe'],
            ['code' => 'KR', 'name' => 'KR', 'badge' => 'KR', 'detail' => 'Korea · Taiwan'],
            ['code' => 'CN', 'name' => 'CN', 'badge' => 'CN', 'detail' => 'China'],
        ];

        $filterData->sl_leagues = [
            ['code' => 'grandmaster', 'name' => 'Grand Master'],
            ['code' => 'master', 'name' => 'Master'],
            ['code' => 'diamond', 'name' => 'Diamond'],
            ['code' => 'platinum', 'name' => 'Platinum'],
            ['code' => 'gold', 'name' => 'Gold'],
            ['code' => 'silver', 'name' => 'Silver'],
            ['code' => 'bronze', 'name' => 'Bronze'],
        ];

        $filterData->stat_filter = [
            ['code' => 'win_rate', 'name' => 'Win Rate'],
            ['code' => 'assists', 'name' => 'Assists'],
            ['code' => 'clutch_heals', 'name' => 'Clutch Heals'],
            ['code' => 'creep_damage', 'name' => 'Lane Merc. Damage'],
            ['code' => 'damage_taken', 'name' => 'Damage Taken'],
            ['code' => 'deaths', 'name' => 'Deaths'],
            ['code' => 'escapes', 'name' => 'Escapes'],
            ['code' => 'experience_contribution', 'name' => 'Experience Contribution'],
            ['code' => 'game_time', 'name' => 'Game Time'],
            ['code' => 'healing', 'name' => 'Healing'],
            ['code' => 'hero_damage', 'name' => 'Hero Damage'],
            ['code' => 'highest_kill_streak', 'name' => 'Highest Kill Streak'],
            ['code' => 'kills', 'name' => 'Kills'],
            ['code' => 'merc_camp_captures', 'name' => 'Merc Camp Captures'],
            ['code' => 'minion_damage', 'name' => 'Minion Damage'],
            ['code' => 'multikill', 'name' => 'Multikill'],
            ['code' => 'outnumbered_deaths', 'name' => 'Outnumbered Deaths'],
            ['code' => 'physical_damage', 'name' => 'Physical Damage'],
            ['code' => 'protection_Allies', 'name' => 'Protection Allies'],
            ['code' => 'regen_globes', 'name' => 'Regen Globes'],
            ['code' => 'rooting_enemies', 'name' => 'Rooting Enemies'],
            ['code' => 'self_healing', 'name' => 'Self Healing'],
            ['code' => 'siege_damage', 'name' => 'Siege Damage'],
            ['code' => 'silencing_enemies', 'name' => 'Silencing Enemies'],
            ['code' => 'spell_damage', 'name' => 'Spell Damage'],
            ['code' => 'stunning_enemies', 'name' => 'Stunning Enemies'],
            ['code' => 'summon_damage', 'name' => 'Summon Damage'],
            ['code' => 'takedowns', 'name' => 'Takedowns'],
            ['code' => 'teamfight_damage_taken', 'name' => 'Teamfight Damage Taken'],
            ['code' => 'teamfight_escapes', 'name' => 'Teamfight Escapes'],
            ['code' => 'teamfight_healing', 'name' => 'Teamfight Healing'],
            ['code' => 'teamfight_hero_damage', 'name' => 'Teamfight Hero Damage'],
            ['code' => 'time_spent_dead', 'name' => 'Time Spent Dead'],
            ['code' => 'town_kills', 'name' => 'Town Kills'],
            ['code' => 'vengeance', 'name' => 'Vengeance'],
            ['code' => 'watch_tower_captures', 'name' => 'Watch Tower Captures'],
        ];

        $filterData->hero_level = [
            ['code' => '1', 'name' => '1-5'],
            ['code' => '5', 'name' => '5-10'],
            ['code' => '10', 'name' => '10-15'],
            ['code' => '15', 'name' => '15-25'],
            ['code' => '25', 'name' => '25-40'],
            ['code' => '40', 'name' => '40-60'],
            ['code' => '60', 'name' => '60-80'],
            ['code' => '80', 'name' => '80-100'],
            ['code' => '100', 'name' => '100+'],
        ];

        $filterData->role = [
            ['code' => 'Bruiser', 'name' => 'Bruiser'],
            ['code' => 'Healer', 'name' => 'Healer'],
            ['code' => 'Melee Assassin', 'name' => 'Melee Assassin'],
            ['code' => 'Ranged Assassin', 'name' => 'Ranged Assassin'],
            ['code' => 'Support', 'name' => 'Support'],
            ['code' => 'Tank', 'name' => 'Tank'],
        ];

        $filterData->heroes = $this->getHeroes()->map(function ($hero) {
            return ['code' => $hero->id, 'name' => $hero->name];
        });

        $filterData->game_types = GameType::whereNotIn('type_id', [-1, 0, 3, 4])
            ->orderBy('type_id', 'ASC')
            ->get()
            ->map(function ($gameType) {
                return ['code' => $gameType->short_name, 'name' => $gameType->name];
            });

        $filterData->game_types_full = GameType::whereNotIn('type_id', [-1, 0])
            ->orderBy('type_id', 'ASC')
            ->get()
            ->map(function ($gameType) {
                return ['code' => $gameType->short_name, 'name' => $gameType->name];
            });

        $filterData->game_types_full_add_custom = GameType::whereNotIn('type_id', [-1])
            ->orderBy('type_id', 'ASC')
            ->get()
            ->map(function ($gameType) {
                return ['code' => $gameType->short_name, 'name' => $gameType->name];
            });

        $filterData->game_maps = Map::where('playable', 1)
            ->orderBy('name', 'ASC')
            ->get()
            ->map(function ($map) {
                return ['code' => $map->name, 'name' => $map->name];
            });

        $filterData->rank_tiers = LeagueTier::whereNot('tier_id', 7)->orderBy('tier_id', 'DESC')->get()->map(function ($tiers) {
            return ['code' => $tiers->tier_id, 'name' => ucfirst($tiers->name)];
        });

        $filterData->mirror = [
            ['code' => '0', 'name' => 'Exclude'],
            ['code' => '1', 'name' => 'Include'],
        ];

        $filterData->match_result = [
            ['code' => 'win', 'name' => 'Wins'],
            ['code' => 'loss', 'name' => 'Losses'],
        ];

        $filterData->talent_build_types = [
            ['code' => 'Popular', 'name' => 'Popular'],
            ['code' => 'HP Algorithm', 'name' => 'HP Algorithm'],
            ['code' => 'Unique Lvl 1', 'name' => 'Unique Lvl 1'],
            ['code' => 'Unique Lvl 4', 'name' => 'Unique Lvl 4'],
            ['code' => 'Unique Lvl 7', 'name' => 'Unique Lvl 7'],
            ['code' => 'Unique Lvl 10', 'name' => 'Unique Lvl 10'],
            ['code' => 'Unique Lvl 13', 'name' => 'Unique Lvl 13'],
            ['code' => 'Unique Lvl 16', 'name' => 'Unique Lvl 16'],
            ['code' => 'Unique Lvl 20', 'name' => 'Unique Lvl 20'],
        ];

        $filterData->minimum_games = [];
        for ($i = 0; $i <= 5000; $i += 25) {
            $filterData->minimum_games[] = ['code' => (string) $i, 'name' => (string) $i];
        }

        $filterData->hero_party_size = [];
        for ($i = 1; $i <= 5; $i++) {
            $filterData->hero_party_size[] = ['code' => (string) $i, 'name' => (string) $i];
        }

        $filterData->party_combinations = [
            // As the Party page's grid words them
            ['code' => '00005', 'name' => '5 Solo'],
            ['code' => '00023', 'name' => '1 Duo, 3 Solo'],
            ['code' => '00041', 'name' => '2 Duo, 1 Solo'],
            ['code' => '00302', 'name' => '1 Trio, 2 Solo'],
            ['code' => '00320', 'name' => '1 Trio, 1 Duo'],
            ['code' => '04001', 'name' => '1 Quad, 1 Solo'],
            ['code' => '50000', 'name' => '5-Stack'],
        ];

        $filterData->chart_type = [
            ['code' => 'Account Level', 'name' => 'Account Level'],
            ['code' => 'Hero Level', 'name' => 'Hero Level'],
        ];

        $filterData->minimum_account_level = [
            ['code' => '0', 'name' => '0'],
            ['code' => '25', 'name' => '25'],
            ['code' => '50', 'name' => '50'],
            ['code' => '100', 'name' => '100'],
            ['code' => '250', 'name' => '250'],
            ['code' => '500', 'name' => '500'],
            ['code' => '1000', 'name' => '1000'],
            ['code' => '2000', 'name' => '2000'],
            ['code' => '4000', 'name' => '4000'],
        ];

        $filterData->x_axis_increments = [
            ['code' => '1', 'name' => '1'],
            ['code' => '25', 'name' => '25'],
            ['code' => '50', 'name' => '50'],
            ['code' => '100', 'name' => '100'],
            ['code' => '250', 'name' => '250'],
        ];

        $filterData->type = [
            ['code' => 'Player', 'name' => 'Player'],
            ['code' => 'Hero', 'name' => 'Hero'],
            ['code' => 'Role', 'name' => 'Role'],
            ['code' => 'Map', 'name' => 'Map'],
        ];

        $filterData->real_rank_minimum_patch = self::REAL_RANK_MINIMUM_PATCH;

        $filterData->leaderboard_type = [
            ['code' => 'Player', 'name' => 'Player'],
            ['code' => 'Hero', 'name' => 'Hero'],
            ['code' => 'Role', 'name' => 'Role'],
            ['code' => 'Map', 'name' => 'Map'],
            ['code' => 'Match Prediction', 'name' => 'Match Prediction'],
            ['code' => 'SL Rank', 'name' => 'SL Rank'],
        ];

        $filterData->group_size = [
            ['code' => 'All', 'name' => 'All'],
            ['code' => 'Solo', 'name' => 'Solo'],
            ['code' => 'Duo', 'name' => 'Duo'],
            // Codes are what the pages and the API send; names are what the site shows (Solo, Duo, Trio, Quad, 5-Stack)
            ['code' => '3 Players', 'name' => 'Trio'],
            ['code' => '4 Players', 'name' => 'Quad'],
            ['code' => '5 Players', 'name' => '5-Stack'],
        ];

        // With the dates each season ran (UTC), which the Season dropdown shows beside it
        $utc = fn ($date) => $date ? str_replace(' ', 'T', (string) $date).'Z' : null;
        $filterData->seasons = SeasonDate::select('id', 'year', 'season', 'start_date', 'end_date')->orderBy('id', 'DESC')->get()->map(function ($data) use ($utc) {
            return ['code' => $data->id, 'name' => $data->year.' Season '.$data->season, 'start_date' => $utc($data->start_date), 'end_date' => $utc($data->end_date)];
        });

        $filterData->match_prediction_seasons = MatchPredictionSeason::select('match_prediction_season_id', 'season', 'start_date')->orderBy('match_prediction_season_id', 'DESC')->get()->map(function ($data) {
            return ['code' => $data->match_prediction_season_id, 'name' => $data->season == 1 ? 'Preseason' : 'Season '.$data->season];
        });

        $filterData->hero_role = [
            ['code' => 'Hero', 'name' => 'Hero'],
            ['code' => 'Role', 'name' => 'Role'],
        ];

        $filterData->ngs_divisions = NGSTeam::distinct()->orderBy('division', 'asc')->pluck('division')->map(function ($division) {
            return ['code' => $division, 'name' => $division];
        });

        $filterData->ngs_seasons = NGSTeam::distinct()->orderBy('season', 'desc')->pluck('season')->map(function ($season) {
            return ['code' => $season, 'name' => strval($season)];
        });

        $filterData->mcl_seasons = MastersClashTeam::distinct()->orderBy('season', 'desc')->pluck('season')->map(function ($season) {
            return ['code' => $season, 'name' => strval($season)];
        });

        $filterData->ccl_seasons = CCLTeam::distinct()->orderBy('season', 'desc')->pluck('season')->map(function ($season) {
            return ['code' => $season, 'name' => strval($season)];
        });

        $filterData->hi_seasons = HeroesInternationalMainTeam::distinct()->orderBy('season', 'desc')->pluck('season')->map(function ($season) {
            return ['code' => $season, 'name' => strval($season)];
        });

        $filterData->hi_nc_seasons = HeroesInternationalNationsCupTeam::distinct()->orderBy('season', 'desc')->pluck('season')->map(function ($season) {
            return ['code' => $season, 'name' => strval($season)];
        });

        $filterData->nut_cup_seasons = [
            ['code' => 2, 'name' => '2'],
            ['code' => 1, 'name' => '1'],
        ];

        return $filterData;
    }

    public function getRankTiers($game_type, $type)
    {
        return Cache::memo('lookups')->remember("rank_tiers|{$game_type}|{$type}", 3600, function () use ($game_type, $type) {
            return $this->buildRankTiers($game_type, $type);
        });
    }

    private function buildRankTiers($game_type, $type)
    {
        $result = DB::table('league_breakdowns')
            ->select('game_type', 'league_tier', 'min_mmr')
            ->where('type_role_hero', $type)
            ->where('game_type', $game_type)
            ->get();

        $returnData = [];
        $data = ['split' => 0];
        $prevMin = 0;

        foreach ($result as $row) {
            $data = [];
            $data['min_mmr'] = $prevMin;
            $data['max_mmr'] = round($row->min_mmr);
            $prevMin = round($row->min_mmr);

            if ($data['min_mmr'] == 0) {
                $data['split'] = ($data['max_mmr'] - 1800) / 5;
            } else {
                $data['split'] = ($data['max_mmr'] - $data['min_mmr']) / 5;
            }

            switch ($row->league_tier) {
                case '2':
                    $returnData['bronze'] = $data;
                    break;
                case '3':
                    $returnData['silver'] = $data;
                    break;
                case '4':
                    $returnData['gold'] = $data;
                    break;
                case '5':
                    $returnData['platinum'] = $data;
                    break;
                case '6':
                    $returnData['diamond'] = $data;
                    break;
            }
        }

        $data['min_mmr'] = $prevMin;
        $data['max_mmr'] = '';
        $returnData['master'] = $data;

        return $returnData;
    }

    public function calculateSubTier($rankTiers, $mmr)
    {
        $tierNames = [
            'bronze' => 'Bronze',
            'silver' => 'Silver',
            'gold' => 'Gold',
            'platinum' => 'Platinum',
            'diamond' => 'Diamond',
            'master' => 'Master',
        ];

        $result = '';

        foreach ($rankTiers as $key => $tierInfo) {
            $minMmr = $tierInfo['min_mmr'] ?? 0;
            $maxMmr = $tierInfo['max_mmr'] ?? '';
            $split = $tierInfo['split'] ?? 0;

            if ($maxMmr == '' && $split > 0) {
                $maxMmr = $minMmr + $split;
            } elseif ($maxMmr == '') {
                $maxMmr = $minMmr;
            }

            if ($mmr >= $minMmr && $mmr < $maxMmr) {
                if ($tierNames[$key] != 'Master') {
                    if ($split <= 0) {
                        continue;
                    }

                    // Five even divisions of this tier's range, as the breakdowns are built:
                    // bottom is 5, top is 1.
                    $index = (int) floor(($mmr - $minMmr) / $split);
                    $index = max(0, min(4, $index));

                    $result = $tierNames[$key].' '.(5 - $index);
                } else {
                    $result = 'Master';
                }
            } else {
                if ($mmr >= $minMmr && $mmr >= $maxMmr) {
                    $result = 'Master';
                }
            }
        }

        // Below the lowest rating when the breakdowns were last calculated: no range
        // holds it, but it is still the bottom of Bronze.
        if ($result === '' && isset($rankTiers['bronze']) && $mmr < ($rankTiers['bronze']['min_mmr'] ?? 0)) {
            $result = 'Bronze 5';
        }

        return $result;
    }

    public function calculateTierID($rankName)
    {
        if ($rankName == 'Master') {
            return 6;
        }

        $split = explode(' ', $rankName);

        if ($split[0] == 'Diamond') {
            return 6 - ($split[1] / 10);
        } elseif ($split[0] == 'Platinum') {
            return 5 - ($split[1] / 10);
        } elseif ($split[0] == 'Gold') {
            return 4 - ($split[1] / 10);
        } elseif ($split[0] == 'Silver') {
            return 3 - ($split[1] / 10);
        } elseif ($split[0] == 'Bronze') {
            return 2 - ($split[1] / 10);
        } elseif ($split[0] == 'Wood') {
            return 1 - ($split[1] / 10);
        }
    }

    public function getSubTiers($tier, $rankTierName)
    {
        $result = [];

        $counter = 5;

        $minMmr = $tier['min_mmr'];
        $maxMmr = $tier['max_mmr'];
        $split = $tier['split'];

        // No range to divide (no league breakdowns); the loop would never advance.
        if ($split <= 0) {
            return $result;
        }

        if ($maxMmr == '') {
            $maxMmr = $minMmr + $split;
        }

        // Rounded so float drift can't push the top step past $maxMmr and drop "Tier 1".
        for ($i = ($minMmr + $split); round($i, 2) <= $maxMmr; $i += $split) {
            $result[ucfirst($rankTierName).' '.$counter] = round($i, 2);
            $counter--;
        }

        return $result;
    }

    public function getBattletagShort($blizz_id, $region)
    {
        $battletag = Battletag::where('blizz_id', $blizz_id)
            ->where('region', $region)
            ->orderBy('latest_game', 'desc')
            ->limit(1)
            ->value('battletag');

        if ($battletag) {
            $battletag = explode('#', $battletag)[0];
        }

        return $battletag;
    }

    public function getPreloadTalentImageUrls()
    {
        $talentData = HeroesDataTalent::select('hero_name', 'icon')->get();

        $images = $talentData->groupBy('hero_name')->map(function ($data) {
            return $data->map(function ($item) {
                return '/images/talents/'.$item->icon;
            });
        })->toArray();

        return $images;
    }

    public function getPreloadHeroSmallImageUrls()
    {
        $heroData = Hero::select('short_name')->get();

        return $heroData->pluck('short_name')->toArray();
    }

    public function checkIfSiteFlair($blizz_id, $region)
    {

        $data = BattlenetAccount::where('blizz_id', $blizz_id)->where('region', $region)->first();

        if (! $data || empty($data)) {
            return false;
        }

        $data = $data->patreonAccount;

        if (! $data || empty($data)) {
            return false;
        }

        if ($data->site_flair == 1) {
            return ! $this->isFlairHidden('patreon', $blizz_id, $region);
        }

        return false;
    }

    public function isOwner($blizz_id, $region)
    {
        return ($blizz_id == 67280 and $region == 1) ? true : false;
    }

    /** The stored game_version strings for timeframes picked by their corrected versions (displayVersion) */
    public function getTimeframeFilterValues($timeframeType, $timeframes)
    {
        $timeframes = (array) $timeframes;
        // Lowest floor: the validator has already held each user to theirs, and a queued job runs with no user to ask.
        $queryable = $this->queryableGameVersions(self::MINIMUM_GLOBALS_PATCH_OLDEST);

        if ($timeframeType == 'major' || $timeframeType == 'major_grouped') {
            return array_values(array_filter($queryable, function ($version) use ($timeframes) {
                $display = self::displayVersion($version);
                foreach ($timeframes as $timeframe) {
                    if (str_starts_with($display, $timeframe.'.')) {
                        return true;
                    }
                }

                return false;
            }));
        }

        // A build only differs from its stored name when it was stored wrong
        $stored = [];
        foreach ($queryable as $version) {
            $stored[self::displayVersion($version)] = $version;
        }

        return array_values(array_map(fn ($timeframe) => $stored[$timeframe] ?? $timeframe, $timeframes));
    }

    /**
     * A version as [major, minor, patch, build], the way it sorts and is shown. Pre-2.0 versions are stored as
     * 0.minor.patch.build, but a few lost the leading 0 (13.1.0.37274 is 0.13.1.37274), and two season 11 rows are
     * shifted one place with no build (1.2.41.2 reads as 2.41.2)
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public static function versionParts(int $major, int $minor, int $patch, int $build): array
    {
        if ($major >= 3) {
            return [0, $major, $minor, $build];
        }
        if ($major === 1) {
            return [$minor, $patch, $build, 0];
        }

        return [$major, $minor, $patch, $build];
    }

    /** A stored game_version as it's shown and grouped: 13.1.0.37274 becomes 0.13.1.37274 (versionParts) */
    public static function displayVersion(string $version): string
    {
        $parts = array_map('intval', explode('.', $version)) + [0, 0, 0, 0];

        return implode('.', self::versionParts($parts[0], $parts[1], $parts[2], $parts[3]));
    }

    public function getRegionFilterValues($regions)
    {
        if (is_null($regions)) {
            return null;
        }

        if (! is_array($regions)) {
            return $this->getRegionStringToID()[$regions];
        }

        return array_map(function ($region) {
            return $this->getRegionStringToID()[$region];
        }, $regions);
    }

    public function getRealLeagueTierFilterValues($slRanks)
    {
        if (empty($slRanks)) {
            return [];
        }

        if (! is_array($slRanks)) {
            $slRanks = explode(',', $slRanks);
        }

        return array_map(fn ($slRank) => SlRankInputValidation::TIERS[$slRank], $slRanks);
    }

    public function getGameMapFilterValues($game_maps)
    {
        if (is_null($game_maps)) {
            return null;
        }
        $mapIds = Map::whereIn('name', $game_maps)->pluck('map_id')->toArray();

        return $mapIds;
    }

    public function getHeroFilterValue($hero)
    {
        if (is_null($hero)) {
            return null;
        }

        return $this->getHeroes()->keyBy('name')[$hero]->id;
    }

    public function getGameTypeFilterValues($game_type)
    {
        if (is_array($game_type)) {
            return GameType::whereIn('short_name', $game_type)->pluck('type_id')->toArray();
        } else {
            return GameType::where('short_name', $game_type)->pluck('type_id')->first();
        }
    }

    public function getMMRTypeValue($input)
    {
        return MMRTypeID::where('name', $input)->pluck('mmr_type_id')->first();
    }

    public function getAllHeroesGlobalWinRates(Request $request)
    {
        $gameVersion = $this->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        // Hero and role are not part of the query, so every hero's matchups page shares it.
        $parameters = Arr::except($request->all(), ['hero', 'role']);

        // Its own prefix: the Hero Stats page caches a different shape under GlobalHeroStats,
        // and the two collided whenever the filters matched.
        $cacheKey = GlobalCacheKey::for('GlobalHeroWinRatesAll', $gameVersionIDs, $parameters, self::HERO_WIN_RATES_ALL_CACHE_VERSION);

        $cache = Cache::store('database');
        $window = $this->calculateCacheWindow($gameVersion);
        $data = $cache->get($cacheKey);

        if ($data === null) {
            $data = $this->executeAllHeroesGlobalWinRates(new Request($parameters));
            $cache->put($cacheKey, $data, $window->ttl);
            GlobalCacheFreshness::stamp($cacheKey, $window->ttl);
        } elseif ($this->isGlobalAsyncEnabled() && GlobalCacheFreshness::isStale($cacheKey, $window)) {
            app(GlobalQueryService::class)->dispatchIfNotPending(
                $cacheKey,
                self::class,
                'executeAllHeroesGlobalWinRates',
                $parameters,
                $window->ttl
            );
        }

        return $data;
    }

    public function executeAllHeroesGlobalWinRates(Request $request)
    {
        $filters = new AnalyticalDbGlobalFilters(
            SeasonGameVersion::whereIn('game_version', $this->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']))->pluck('id')->toArray(),
            $this->getGameTypeFilterValues($request['game_type']),
            $request['league_tier'],
            $request['hero_league_tier'],
            $request['role_league_tier'],
            $this->getGameMapFilterValues($request['game_map']),
            $request['hero_level'],
            $request['mirror'],
            $this->getRegionFilterValues($request['region']),
            mapLeagueTier: $request['map_league_tier'],
        );

        $heroes = $this->getHeroes()->keyBy('id');
        $data = AnalyticalDb::rows('SELECT hero AS hero_id, winner AS win_loss, count() AS games_played FROM hp.games WHERE '.$filters->where().' GROUP BY hero, winner')
            ->filter(fn ($row) => $heroes->has($row->hero_id))
            ->map(function ($row) use ($heroes) {
                $row->name = $heroes[$row->hero_id]->name;
                $row->short_name = $heroes[$row->hero_id]->short_name;
                $row->role = $heroes[$row->hero_id]->new_role;

                return $row;
            });

        $sorted = $data->sortBy(function ($item) {
            return [$item->name, $item->win_loss];
        })->values();

        return $this->combineData($sorted);
    }

    protected function combineData($data)
    {
        $totalGamesPlayed = collect($data)->sum('games_played') / 10;

        $combinedData = collect($data)->groupBy('name')->map(function ($group) use ($totalGamesPlayed) {
            $firstItem = $group->first();

            $wins = $group->where('win_loss', 1)->sum('games_played');
            $losses = $group->where('win_loss', 0)->sum('games_played');
            $gamesPlayed = $wins + $losses;

            $winRate = 0;
            if ($gamesPlayed > 0) {
                $winRate = ($wins / $gamesPlayed) * 100;
            }

            $popularity = (($gamesPlayed) / $totalGamesPlayed) * 100;
            $pickRate = ($gamesPlayed / $totalGamesPlayed) * 100;

            $adjustedPickRate = (($gamesPlayed / $totalGamesPlayed) * 100) / 100;
            $influence = round((($winRate / 100) - 0.5) * ($adjustedPickRate * 10000));

            $confidenceInterval = $this->calculateWinRateConfidenceInterval($wins, $gamesPlayed);

            $statFilterTotal = $group->sum('total_filter_type');

            return [
                'name' => $firstItem['name'],
                'short_name' => $firstItem['short_name'],
                'hero_id' => $firstItem['hero_id'],
                'role' => $firstItem['role'],
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $gamesPlayed,
                'win_rate' => round($winRate, 2),
                'popularity' => round($popularity, 2),
                'pick_rate' => round($pickRate, 2),
                'influence' => $influence,
                'confidence_interval' => round($confidenceInterval, 2),
                'total_filter_type' => $gamesPlayed > 0 ? round($statFilterTotal / $gamesPlayed, 2) : 0,
            ];
        })->sortByDesc('win_rate')->values()->toArray();

        $combinedCollection = collect($combinedData);

        $positiveInfluenceCollection = $combinedCollection->filter(function ($item) {
            return $item['influence'] > 0;
        });

        $negativeInfluenceCollection = $combinedCollection->filter(function ($item) {
            return $item['influence'] < 0;
        });

        $averageWinRate = $combinedCollection->avg('win_rate');
        $averageConfidenceInterval = $combinedCollection->avg('confidence_interval');
        $averagePopularity = $combinedCollection->avg('popularity');
        $averagePickRate = $combinedCollection->avg('pick_rate');
        $averagePositiveInfluence = $positiveInfluenceCollection->avg('influence');
        $averageNegativeInfluence = $negativeInfluenceCollection->avg('influence');
        $averageGamesPlayed = count($combinedCollection) > 0 ? $combinedCollection->sum('games_played') / count($combinedCollection) : 0;
        $averageTotalFilterType = $combinedCollection->avg('total_filter_type');

        return $combinedData;
    }

    public function calculateWinRateConfidenceInterval($wins, $totalGamesPlayed, $confidenceLevel = 0.95)
    {
        if ($totalGamesPlayed == 0) {
            return 0; // Or whatever you'd like to return when no games are played
        }

        $winRate = ($wins / $totalGamesPlayed) * 100;
        $zScore = 1.96; // For a 95% confidence level, you might want to map other confidence levels to their respective z-scores

        $confidence = ($zScore * sqrt(($winRate / 100 * (1 - $winRate / 100)) / $totalGamesPlayed)) * 100;

        return $confidence;
    }
}
