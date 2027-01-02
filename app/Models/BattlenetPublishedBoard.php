<?php

namespace App\Models;

use App\Support\ExampleBoards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** A dashboard board published for everyone: the approved copy, and the one waiting for approval. Or one of the examples (ExampleBoards), which has no copies */
class BattlenetPublishedBoard extends Model
{
    protected $table = 'battlenet_published_boards';

    protected $primaryKey = 'published_id';

    protected $connection = 'heroesprofile';

    // When its snapshot was taken, without reading the rest of it
    public const SNAPSHOT_AT = "JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.at')) as snapshot_at";

    protected $guarded = ['published_id'];

    protected $casts = [
        'tags' => 'array',
        'heroes' => 'array',
        'maps' => 'array',
        'live' => 'array',
        'snapshot' => 'array',
        'live_at' => 'datetime',
        'waiting' => 'array',
        'waiting_at' => 'datetime',
        'waiting_check' => 'array',
        'rejected_at' => 'datetime',
        'reported_at' => 'datetime',
    ];

    /** What its owner sees in Share; null when it isn't published */
    public function state(): ?array
    {
        $copy = $this->waiting ?? $this->live;
        if (! $copy) {
            return null;
        }

        return [
            'id' => $this->published_id,
            'live_at' => $this->live_at?->toIso8601String(),
            'waiting_at' => $this->rejected_at ? null : $this->waiting_at?->toIso8601String(),
            'rejected' => $this->rejected_at !== null,
            'rejected_reason' => $this->rejected_reason,
            'reported' => $this->reported_at !== null,
            // What they last sent, to start the next one from
            'description' => $copy['description'],
            'tags' => $copy['tags'],
            'list_cards' => $copy['list_cards'] ?? [],
            'keep_players' => $copy['keep_players'],
        ];
    }

    /** What everyone sees: approved, not hidden by reports, and not by a banned account */
    public static function listed(): Builder
    {
        return self::whereNotNull('live_at')->whereNull('reported_at')->whereNotIn('battlenet_accounts_id', BattlenetDashboardAccount::bannedIds())
            ->where(fn ($query) => $query->whereNull('example')->orWhereIn('example', array_keys(ExampleBoards::all())));
    }

    /** The board a page or recipe shows: one that's listed, or for an admin any that was approved */
    public static function findLive(int $id): self
    {
        $admin = (bool) Auth::guard('api_web')->user()?->isAdmin();

        return ($admin ? self::whereNotNull('live_at') : self::listed())->findOrFail($id, ['published_id', 'example', 'battlenet_accounts_id', 'description', 'live']);
    }

    /** Up, or hidden by its reports, with reports an admin has yet to look at */
    public static function reported(): Builder
    {
        return self::whereNotNull('live_at')
            ->where(fn ($query) => $query->whereNotNull('reported_at')->orWhereIn('board_id', BattlenetDashboardReport::open(published: true)->pluck('board_id')->unique()))
            ->whereNotIn('battlenet_accounts_id', BattlenetDashboardAccount::bannedIds());
    }

    /** An admin has looked at what was reported: back on the list, if it was off it */
    public function clearReports(): void
    {
        BattlenetDashboardReport::resolve($this->board_id, published: true);
        $this->forceFill(['reported_at' => null])->save();
    }

    /** Waiting for approval, oldest first */
    public static function toReview(): Builder
    {
        return self::whereNotNull('waiting_at')->whereNull('rejected_at')
            ->whereNotIn('battlenet_accounts_id', BattlenetDashboardAccount::bannedIds())->orderBy('waiting_at');
    }

    /** The waiting copy goes up, and what the list searches and filters by with it. A new version keeps the board's date */
    public function approve(): void
    {
        $this->forceFill(array_intersect_key($this->waiting, array_flip(['name', 'description', 'tags', 'heroes', 'maps', 'style', 'words', 'copied_from'])) + [
            'live' => $this->waiting,
            // The admin's page takes a new one next
            'snapshot' => null,
            'live_at' => $this->live_at ?? now(),
            'waiting' => null,
            'waiting_at' => null,
            'waiting_check' => null,
            'rejected_at' => null,
            'rejected_reason' => null,
        ])->save();
        $this->clearReports();
    }

    /** The waiting copy isn't put up; an approved one before it stays */
    public function reject(string $reason): void
    {
        $this->forceFill(['rejected_at' => now(), 'rejected_reason' => $reason])->save();
    }

    /** An admin's: off the list, with why, and its share link off too. What was up is kept as the turned down copy, unless a newer one is */
    public function remove(string $reason): void
    {
        $this->forceFill(['waiting' => $this->waiting ?? $this->live, 'live' => null, 'live_at' => null]);
        $this->reject($reason);
        $this->clearReports();
        BattlenetDashboardBoard::where('board_id', $this->board_id)->whereNotNull('share_token')->update(['share_state' => 'blocked']);
    }

    /** Off the public list and out of the waiting line; the row stays, with its votes */
    public function takeDown(): void
    {
        $this->forceFill(['live' => null, 'live_at' => null, 'waiting' => null, 'waiting_at' => null, 'waiting_check' => null, 'rejected_at' => null, 'rejected_reason' => null])->save();
    }
}
