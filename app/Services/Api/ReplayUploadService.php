<?php

namespace App\Services\Api;

use App\Models\GameType;
use App\Models\Map;
use App\Models\Replay;
use App\Models\ReplayFingerprint;
use App\Models\UploadAttempt;
use App\Models\UploadAttemptLog;
use App\Models\UploadedReplayData;
use App\Models\UploadedReplayPlayer;
use App\Models\UploaderSourceChange;
use App\Support\AnalyticalDb;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Replay ingestion for the desktop and electron uploaders.
 *
 * The response is a frozen wire contract — `fingerprint`, `replayID`, `status`,
 * and nothing else is read. Old uploader builds run indefinitely, so these three
 * fields and the exact `status` strings cannot change.
 *
 * The file is written to the bucket under a scratch name, parsed for its
 * fingerprint alone, and the scratch object deleted. Only a replay nobody has
 * seen before is kept, stored under its fingerprint. The full parse happens later
 * in the BackendServerApplication daemon, not here.
 */
class ReplayUploadService
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** How long a Storm League replay's upload-time players are kept to check rank reads against. */
    private const PLAYERS_KEEP_DAYS = 3;

    /** One upload in this many prunes players past PLAYERS_KEEP_DAYS. */
    private const PLAYERS_PRUNE_EVERY = 50;

    /**
     * The status a caller gets when no fingerprint could be produced. Not a member
     * of the client's `UploadStatus` enum, so it lands as `UploadError` there.
     */
    public const FAILURE_STATUS = 'Failure.  Try again or Contact zemill@heroesprofile.com';

    /**
     * Stands in when there is no fingerprint to report. The client deserializes
     * this field into a Guid, and an empty string throws where a nil one does not.
     */
    private const NIL_FINGERPRINT = '00000000-0000-0000-0000-000000000000';

    private const DISK = 'gcs';

    private const EXTENSION = '.StormReplay';

    /** Uploaders that own a replay's source; anything else defers to them. */
    public const PRIMARY_SOURCES = ['desktop', 'electron'];

    /**
     * What a fingerprint check promotes a replay to. Hardcoded because the
     * desktop client is the only thing that calls it — electron uploads without
     * checking first.
     */
    private const CHECK_SOURCE = 'desktop';

    /** Per fingerprint call. Two of them stay under the 120s slow-request line. */
    private const PARSER_TIMEOUT_SECONDS = 45;

    private const CURL_TIMED_OUT = 28;

    /**
     * Outcomes that settle a file for good. A `Failure` or `Error` row is not one:
     * blocking on those would mean a parser outage permanently cost every replay
     * uploaded during it, from that address, with no way back.
     */
    private const SETTLED = ['Success', 'Duplicate'];

    /** The processing_check row that switches uploads on and off. */
    private const SWITCH_PROCESS = 'ReplayUploads';

    /** Seconds a paused uploader is told to wait before trying again. */
    public const PAUSED_RETRY_AFTER = 3600;

    /**
     * How far past the upload a game's end can be. The date is the player's own clock in UTC, and a
     * wrong timezone or day puts real games up to 24h ahead; forged batches ran days to weeks ahead.
     */
    private const MAX_FUTURE_SECONDS = 25 * 3600;

    /** Games shorter than this (5 minutes, in game loops) skip the event size check. */
    private const SIZE_CHECK_MIN_LOOPS = 5 * 60 * 16;

    /**
     * Least event bytes a real game carries per minute. Real replays had at least 3,386 (game) and
     * 10,599 (tracker); a forged one had 1 and 1,054.
     */
    private const MIN_EVENT_BYTES_PER_MINUTE = [
        'game_events_bytes' => 1000,
        'tracker_events_bytes' => 5000,
    ];

    /** Seconds apart two copies of one game can end, each player's clock being its own. */
    private const SAME_GAME_DATE_WINDOW = 5;

    /** How long a file's date lookup is kept, so resending it never reaches the parser again. */
    private const DATE_CACHE_SECONDS = 7 * 86400;

    public function __construct(private readonly ReplayParserClient $parser) {}

    /**
     * Whether uploads are switched on. Anything but running = 1 keeps them off, a missing row or
     * an unreadable database included, the same as the backend's own switch.
     */
    public function uploadsOpen(): bool
    {
        return Cache::remember('uploads:open', now()->addMinute(), function () {
            try {
                $running = DB::connection('heroesprofile_processing')->table('processing_check')
                    ->where('process', self::SWITCH_PROCESS)
                    ->value('running');
            } catch (Throwable $e) {
                Log::warning('Uploads: could not read the upload switch, keeping uploads off', ['error' => $e->getMessage()]);

                return false;
            }

            return (int) $running === 1;
        });
    }

    /**
     * @return array<string, mixed> the response body, frozen shape
     */
    public function upload(UploadedFile $file, string $source, string $ip, string $version, string $compiled, ?bool $signed = null): array
    {
        $hash = (string) hash_file('sha256', $file->getRealPath());
        $name = $file->getClientOriginalName();
        $size = (int) $file->getSize();

        // Same bytes from the same address as a settled attempt: answer from the
        // row. Nothing reaches the bucket or the parser, which is the point.
        $settled = UploadAttempt::where('ip', $ip)
            ->where('file_hash', $hash)
            ->whereIn('status', self::SETTLED)
            // The old API site wrote these rows without either value, so a resend of
            // anything a user uploaded there would be answered from a row that knows
            // nothing — a nil fingerprint and replayID 0, reported as Success, with
            // the file never reaching the bucket. Those rows have to fall through and
            // be uploaded properly.
            ->whereNotNull('fingerprint')
            ->whereNotNull('replayID')
            ->first();

        if ($settled !== null) {
            $this->log($ip, $hash, $name, $size, $source, 'Blocked', 'Already submitted');

            return $this->body($settled->fingerprint, $settled->replayID, $settled->status);
        }

        $parsed = $this->fingerprintOf($file);
        $fingerprint = $parsed['fingerprint'] ?? null;

        if (! is_string($fingerprint) || $fingerprint === '') {
            // Same reasoning as the store failure below: the caller is told to try
            // again and nothing else, so the parser's own answer only survives here.
            Log::warning('Replay upload got no fingerprint from the parser', [
                'file_name' => $name,
                'file_size' => $size,
                'source' => $source,
                'ip' => $ip,
                'parser_response' => $parsed,
            ]);

            $this->record($ip, $hash, $name, $size, $source, 'Failure');

            return ['fingerprint' => self::NIL_FINGERPRINT, 'status' => self::FAILURE_STATUS];
        }

        $rejection = $this->rejectionReason($parsed);

        if ($rejection !== null) {
            $this->log($ip, $hash, $name, $size, $source, 'Rejected', $rejection);

            return $this->body($fingerprint, null, 'Rejected');
        }

        $existing = ReplayFingerprint::where('fingerprint', $fingerprint)->first();

        if ($existing !== null && $existing->replayID !== null) {
            if (in_array($source, self::PRIMARY_SOURCES, true)) {
                $this->recordSourceChange((int) $existing->replayID, $source);
            }

            $this->record($ip, $hash, $name, $size, $source, 'Duplicate', $fingerprint, (int) $existing->replayID);

            return $this->body($fingerprint, $existing->replayID, 'Duplicate');
        }

        // Another copy of the same game, stored under a different fingerprint
        $sameGame = $this->sameGameReplayID($parsed);

        if ($sameGame !== null) {
            if (in_array($source, self::PRIMARY_SOURCES, true)) {
                $this->recordSourceChange($sameGame, $source);
            }

            $this->record($ip, $hash, $name, $size, $source, 'Duplicate', $fingerprint, $sameGame);

            return $this->body($fingerprint, $sameGame, 'Duplicate');
        }

        $this->store(Storage::disk(self::DISK), $file, $fingerprint.self::EXTENSION);

        $replay = new ReplayFingerprint;
        $replay->fingerprint = $fingerprint;

        try {
            $replay->save();

            UploadedReplayData::create([
                'replayID' => $replay->replayID,
                'uploaded_filename' => $name,
                'uploaded_source' => $source,
                'uploader_version' => $version,
                'uploader_compile_checker' => $compiled,
                'signed' => $signed,
                'game_date' => $this->gameDate($parsed),
                'ip' => $ip,
            ]);
        } catch (QueryException $e) {
            return $this->afterInsertFailed($e, $fingerprint, $ip, $hash, $name, $size, $source);
        }

        $this->storePlayers((int) $replay->replayID, $parsed);

        $this->record($ip, $hash, $name, $size, $source, 'Success', $fingerprint, (int) $replay->replayID);

        return $this->body($fingerprint, $replay->replayID, 'Success');
    }

    /**
     * A stored replay of the same game: same type, region, map and length, the same 10 players, ended within
     * SAME_GAME_DATE_WINDOW seconds. Null when there is none or the parse lacks what's needed to tell; the
     * backend runs the same check before it saves, so a skipped or failed check here never lets one through.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function sameGameReplayID(array $parsed): ?int
    {
        $players = is_array($parsed['players'] ?? null) ? $parsed['players'] : [];
        $blizzIds = array_values(array_unique(array_filter(
            array_map(fn ($player) => $player['blizz_id'] ?? null, $players),
            fn ($id) => is_int($id) && $id > 0,
        )));
        $gameDate = $this->gameDate($parsed);
        $length = $parsed['length'] ?? null;
        $region = $players[0]['region'] ?? null;
        $mode = $parsed['game_mode'] ?? null;

        if (count($blizzIds) !== 10 || $gameDate === null || ! is_int($length) || ! is_int($region) || ! is_string($mode)) {
            return null;
        }

        try {
            $gameType = GameType::where('name', $mode)->value('type_id');
            $mapId = Map::idFromParser($parsed, Map::parserLookups());

            if ($gameType === null || $mapId === null) {
                return null;
            }

            $date = strtotime($gameDate);

            // One player's games in the window (by_player), then the rest of the match on those
            $replayID = AnalyticalDb::rows('SELECT replay_id FROM hp.games
                WHERE replay_id IN (SELECT replay_id FROM hp.games WHERE blizz_id = '.(int) $blizzIds[0].' AND region = '.(int) $region
                    ." AND game_date BETWEEN '".date('Y-m-d H:i:s', $date - self::SAME_GAME_DATE_WINDOW)
                    ."' AND '".date('Y-m-d H:i:s', $date + self::SAME_GAME_DATE_WINDOW)."')
                    AND region = ".(int) $region.' AND game_type = '.(int) $gameType.' AND game_map = '.(int) $mapId.' AND game_length = '.(int) $length.'
                GROUP BY replay_id
                HAVING uniqExactIf(blizz_id, blizz_id IN ('.AnalyticalDb::ints($blizzIds).')) = 10
                ORDER BY replay_id LIMIT 1')->first()?->replay_id;
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $replayID === null ? null : (int) $replayID;
    }

    /**
     * A Storm League replay's players as the upload-time parse saw them, kept a few days: the ranks the
     * uploader's rank reader sends for the replay are checked against them on arrival, before the full
     * parse has filled `player` (RealRankService). Every so often, rows past their few days go. Never fails
     * the upload: without them, ranks for the game just aren't accepted.
     */
    private function storePlayers(int $replayID, array $parsed): void
    {
        if (($parsed['game_mode'] ?? null) !== 'StormLeague' || ! is_array($parsed['players'] ?? null)) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($parsed['players'] as $player) {
            $name = $player['battletag_name'] ?? null;
            $tag = $player['battletag_id'] ?? null;
            $region = $player['region'] ?? null;
            $team = $player['team'] ?? null;
            if (! is_string($name) || $name === '' || ! is_int($tag) || $tag <= 0 || ! is_int($region) || ! is_int($team)) {
                continue;
            }
            $battletag = $name.'#'.$tag;
            if (mb_strlen($battletag) > 45) {
                continue;
            }
            $rows[] = ['replayID' => $replayID, 'battletag' => $battletag, 'region' => $region, 'team' => $team, 'created_at' => $now];
        }

        try {
            if ($rows !== []) {
                UploadedReplayPlayer::insertOrIgnore($rows);
            }
            if (random_int(1, self::PLAYERS_PRUNE_EVERY) === 1) {
                UploadedReplayPlayer::where('created_at', '<', $now->copy()->subDays(self::PLAYERS_KEEP_DAYS))->limit(5000)->delete();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The replayID stored under this fingerprint, or null when there is none.
     *
     * The desktop client asks before uploading and skips the upload entirely when
     * there is one, so the upload path's source promotion never runs for a
     * replay somebody else already sent. This is the only place it can happen,
     * which is why a read has a write in it.
     */
    public function fingerprintReplayID(string $fingerprint): ?int
    {
        $replayID = ReplayFingerprint::where('fingerprint', $fingerprint)->value('replayID');

        if ($replayID === null) {
            return null;
        }

        $this->recordSourceChange((int) $replayID, self::CHECK_SOURCE);

        return (int) $replayID;
    }

    /**
     * Whether a replay with this fingerprint is already stored - see
     * fingerprintReplayID(), whose source promotion this shares.
     */
    public function fingerprintExists(string $fingerprint): bool
    {
        return $this->fingerprintReplayID($fingerprint) !== null;
    }

    /**
     * Whether a replay has been parsed and stored: the backend marks its fingerprint parsed after saving the batch,
     * valid when the game was kept.
     *
     * The uploader polls this after an upload and opens the post-match page the
     * moment it turns true.
     */
    public function isParsed(int $replayID): bool
    {
        return $replayID > 0 && ReplayFingerprint::where('replayID', $replayID)->where('parsed', 1)->where('valid', 1)->exists();
    }

    /**
     * When the game ended (UTC, ISO 8601), for the web uploader to put files with no date in their
     * name in order. Records nothing, so the file's real upload later is handled as usual.
     */
    public function gameDateOf(UploadedFile $file): ?string
    {
        $key = 'replay_date|'.hash_file('sha256', $file->getRealPath());

        // Wrapped, since a cached null would read as a miss. Unreadable files are kept too.
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached['game_date'];
        }

        try {
            $parsed = $this->fingerprintOf($file);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        // A parser or network fault isn't kept: the same file can be tried again.
        if (! isset($parsed['fingerprint']) && ($parsed['retryable'] ?? false)) {
            return null;
        }

        $timestamp = isset($parsed['fingerprint']) && is_string($parsed['game_date'] ?? null)
            ? strtotime($parsed['game_date'])
            : false;
        $gameDate = $timestamp === false ? null : gmdate('Y-m-d\TH:i:s\Z', $timestamp);

        Cache::put($key, ['game_date' => $gameDate], self::DATE_CACHE_SECONDS);

        return $gameDate;
    }

    /**
     * A rejection that never got as far as the bucket. Logged but not recorded as
     * an attempt: there is no outcome to block a retry on.
     */
    public function reject(string $ip, string $source, string $message, ?UploadedFile $file = null): void
    {
        $this->log(
            $ip,
            $file === null ? '' : (string) hash_file('sha256', $file->getRealPath()),
            $file === null ? '' : $file->getClientOriginalName(),
            $file === null ? 0 : (int) $file->getSize(),
            $source,
            'Rejected',
            $message,
        );
    }

    /**
     * Writes to the bucket, refusing to continue if it did not happen.
     *
     * The disk throws on failure, so this only catches a `false` return — which
     * is what the driver does when `throw` is off. Either way the upload stops
     * here rather than at the parser, which can only report the object missing.
     */
    private function store(Filesystem $disk, UploadedFile $file, string $name): void
    {
        if ($disk->putFileAs('', $file, $name) === false) {
            throw new RuntimeException("Could not write [{$name}] to the replay bucket.");
        }
    }

    /**
     * Parses for the fingerprint alone, from a scratch object that is always
     * cleaned up.
     *
     * @return array<string, mixed>
     */
    private function fingerprintOf(UploadedFile $file): array
    {
        $disk = Storage::disk(self::DISK);
        $scratch = Str::uuid().self::EXTENSION;
        $bucket = (string) config('filesystems.disks.'.self::DISK.'.bucket');

        $this->store($disk, $file, $scratch);

        try {
            $parsed = $this->requestFingerprint($scratch, $bucket);

            // The old site retried too, but deleted the object first, so its second
            // attempt parsed something that was no longer there and never once
            // succeeded. Only worth it for a parser or network fault: an unreadable
            // replay fails the same way twice, and a timeout would just double the wait.
            if (! isset($parsed['fingerprint']) && ($parsed['retryable'] ?? false)) {
                $parsed = $this->requestFingerprint($scratch, $bucket);
            }
        } finally {
            $this->deleteScratch($disk, $scratch);
        }

        return $parsed;
    }

    /**
     * One fingerprint call. A transport failure comes back as an `error` like any
     * other, so the caller gets the usual failure status rather than a 500.
     *
     * @return array<string, mixed>
     */
    private function requestFingerprint(string $scratch, string $bucket): array
    {
        try {
            $parsed = $this->parser->parse($scratch, $bucket, 'fingerprintOnly', '', self::PARSER_TIMEOUT_SECONDS);
        } catch (GuzzleException $e) {
            report($e);

            $context = $e instanceof ConnectException || $e instanceof RequestException
                ? $e->getHandlerContext()
                : [];

            return [
                'error' => $e->getMessage(),
                'retryable' => ($context['errno'] ?? null) !== self::CURL_TIMED_OUT,
            ];
        }

        $parsed['retryable'] = ($parsed['status'] ?? 0) >= 500;

        return $parsed;
    }

    /**
     * GCS returns the odd transient 503 on delete. A leftover scratch object is not
     * worth failing the upload over, or hiding a parser exception behind.
     */
    private function deleteScratch(Filesystem $disk, string $scratch): void
    {
        try {
            retry(2, fn () => $disk->delete($scratch), 250);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Two uploads of one replay can race between the fingerprint lookup and the
     * insert. The loser reads back the winner's row rather than reporting an error
     * for a replay that is now stored.
     *
     * @return array<string, mixed>
     */
    private function afterInsertFailed(QueryException $e, string $fingerprint, string $ip, string $hash, string $name, int $size, string $source): array
    {
        if (str_contains($e->getMessage(), 'Duplicate entry')) {
            $replayID = ReplayFingerprint::where('fingerprint', $fingerprint)->value('replayID');

            $this->record($ip, $hash, $name, $size, $source, 'Duplicate', $fingerprint, $replayID === null ? null : (int) $replayID);

            return $this->body($fingerprint, $replayID, 'Duplicate');
        }

        // The frozen response body has no room to say what went wrong, so this
        // report is the only record. The QueryException it wraps carries the SQL
        // and bindings; the wrapper carries which upload it was.
        report(new RuntimeException(
            "Replay upload could not be stored: fingerprint [{$fingerprint}], source [{$source}], ip [{$ip}]",
            0,
            $e
        ));

        $this->record($ip, $hash, $name, $size, $source, 'Error', $fingerprint);

        return $this->body($fingerprint, null, 'Error');
    }

    /**
     * A replay first seen from somewhere else and later uploaded by a client that
     * owns its source.
     */
    private function recordSourceChange(int $replayID, string $source): void
    {
        $extra = UploadedReplayData::where('replayID', $replayID)->first();

        if ($extra === null || in_array($extra->uploaded_source, self::PRIMARY_SOURCES, true)) {
            return;
        }

        $extra->uploaded_source = $source;
        $extra->save();

        UploaderSourceChange::create(['replayID' => $replayID, 'source' => $source]);
    }

    /**
     * Why a replay isn't taken, or null when it passes: a Brawl, or not a real game. Forged replays have
     * come dated in the future and with near-empty event files.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function rejectionReason(array $parsed): ?string
    {
        // The backend never stores Brawls
        if (($parsed['game_mode'] ?? null) === 'Brawl') {
            return 'Brawl';
        }

        $gameDate = $this->gameDate($parsed);

        if ($gameDate !== null && strtotime($gameDate) > time() + self::MAX_FUTURE_SECONDS) {
            return 'Game date is in the future';
        }

        // Absent until the parser sends it
        $loops = $parsed['header_loops'] ?? null;

        if (! is_int($loops) || $loops < self::SIZE_CHECK_MIN_LOOPS) {
            return null;
        }

        $minutes = $loops / 16 / 60;

        foreach (self::MIN_EVENT_BYTES_PER_MINUTE as $field => $minimum) {
            // With the header read, a missing size means the file isn't in the replay
            $bytes = $parsed[$field] ?? 0;

            if (! is_int($bytes) || $bytes / $minutes < $minimum) {
                return "Too few {$field} for the game's length";
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $parsed */
    private function gameDate(array $parsed): ?string
    {
        $raw = $parsed['game_date'] ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $timestamp = strtotime($raw);

        // The old site wrote 1970-01-01 whenever the parser gave it nothing usable.
        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }

    /** @return array<string, mixed> */
    private function body(?string $fingerprint, int|string|null $replayID, string $status): array
    {
        return [
            'fingerprint' => $fingerprint === null || $fingerprint === '' ? self::NIL_FINGERPRINT : $fingerprint,
            'replayID' => (int) $replayID,
            'status' => $status,
        ];
    }

    private function record(string $ip, string $hash, string $name, int $size, string $source, string $status, ?string $fingerprint = null, ?int $replayID = null): void
    {
        $this->log($ip, $hash, $name, $size, $source, $status);

        UploadAttempt::create([
            'ip' => $ip,
            'file_hash' => $hash,
            'file_name' => $name,
            'file_size' => $size,
            'status' => $status,
            'fingerprint' => $fingerprint,
            'replayID' => $replayID,
        ]);
    }

    private function log(string $ip, string $hash, string $name, int $size, string $source, string $status, ?string $message = null): void
    {
        UploadAttemptLog::create([
            'ip' => $ip,
            'file_hash' => $hash,
            'file_name' => $name,
            'file_size' => $size,
            'source' => $source,
            'status' => $status,
            'message' => $message,
        ]);
    }
}
