<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A dashboard board published for everyone: the approved copy, and the one waiting for approval */
class BattlenetPublishedBoard extends Model
{
    protected $table = 'battlenet_published_boards';

    protected $primaryKey = 'published_id';

    protected $connection = 'heroesprofile';

    protected $guarded = ['published_id'];

    protected $casts = [
        'tags' => 'array',
        'heroes' => 'array',
        'maps' => 'array',
        'live' => 'array',
        'live_at' => 'datetime',
        'waiting' => 'array',
        'waiting_at' => 'datetime',
        'rejected_at' => 'datetime',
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
            // What they last sent, to start the next one from
            'description' => $copy['description'],
            'tags' => $copy['tags'],
            'hero' => $copy['hero'],
            'keep_players' => $copy['keep_players'],
        ];
    }

    /** What everyone sees: approved, and not by a banned account */
    public static function listed(): Builder
    {
        return self::whereNotNull('live_at')->whereNotIn('battlenet_accounts_id', BattlenetDashboardAccount::bannedIds());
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
        $this->forceFill(array_intersect_key($this->waiting, array_flip(['name', 'description', 'tags', 'hero', 'heroes', 'maps', 'style', 'words', 'copied_from'])) + [
            'live' => $this->waiting,
            'live_at' => $this->live_at ?? now(),
            'waiting' => null,
            'waiting_at' => null,
            'rejected_at' => null,
            'rejected_reason' => null,
        ])->save();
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
        BattlenetDashboardBoard::where('board_id', $this->board_id)->whereNotNull('share_token')->update(['share_state' => 'blocked']);
    }

    /** Off the public list and out of the waiting line; the row stays, with its votes */
    public function takeDown(): void
    {
        $this->forceFill(['live' => null, 'live_at' => null, 'waiting' => null, 'waiting_at' => null, 'rejected_at' => null, 'rejected_reason' => null])->save();
    }
}
