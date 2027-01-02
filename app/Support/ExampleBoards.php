<?php

namespace App\Support;

use App\Models\BattlenetPublishedBoard;
use Illuminate\Support\Facades\Cache;

/**
 * The example boards (config/site_dashboard.php) in the public list, by Heroes Profile: one row each, for both styles. The row only
 * has what the list searches, sorts and counts votes by; the board itself is always the example as it is now
 */
class ExampleBoards
{
    public const OWNER = 'Heroes Profile';

    // No account's id: nobody owns them
    private const ACCOUNT = 0;

    /** The ones in the list, top first: key => name, description, tags, cards, blueprint and style */
    public static function all(): array
    {
        $boards = array_filter(config('site_dashboard'), fn ($board) => isset($board['public']));
        uasort($boards, fn ($a, $b) => $a['public']['place'] <=> $b['public']['place']);

        return array_map(function ($board) {
            $blueprint = array_key_first($board['pages']);

            return [
                'name' => $board['name'],
                // A manual board's words are its workflow's
                'description' => config('dashboard.blueprints.'.preg_replace('/_manual$/D', '', $blueprint).'.description'),
                'tags' => $board['public']['tags'],
                'cards' => $board['public']['cards'],
                'blueprint' => $blueprint,
                'style' => $board['twin'] ? 'both' : $board['style'],
            ];
        }, $boards);
    }

    /** Adds a row for each new one and brings the others up to date, once for each version of the examples */
    public static function sync(): void
    {
        $boards = self::all();
        $rows = array_map(fn ($board) => [
            'name' => $board['name'],
            'description' => $board['description'],
            'tags' => $board['tags'],
            'style' => $board['style'],
            'words' => PublishedBoard::text(config("dashboard.blueprints.{$board['blueprint']}.cards")),
        ], $boards);
        $key = 'example-boards-'.md5(json_encode($rows));
        if (Cache::has($key)) {
            return;
        }

        // Two visitors at once: the second has the list without them this time
        Cache::lock($key.'-lock', 30)->get(function () use ($key, $rows) {
            $now = now();
            foreach (array_keys($rows) as $place => $example) {
                $row = BattlenetPublishedBoard::firstOrNew(['example' => $example]);
                // The first one is the newest, so it's at the top
                $row->forceFill($rows[$example] + ['battlenet_accounts_id' => self::ACCOUNT, 'live_at' => $row->live_at ?? $now->copy()->subSeconds($place)])->save();
            }
            Cache::forever($key, true);
        });
    }
}
