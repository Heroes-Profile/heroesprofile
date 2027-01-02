<?php

namespace App\Support;

/** The frozen copy of a board its owner publishes, and what the list searches and filters it by */
class PublishedBoard
{
    private const MAX_WORDS = 10000;

    // Where the viewer's own player goes
    private const VIEWER = ['viewer' => true];

    // The text a board's blocks, recipes and instructions have
    private const TEXT_KEYS = ['text', 'title', 'body', 'caption', 'label', 'name', 'comment'];

    /**
     * $form: name, description, tags, list_cards, keep_players
     * $board: home, spots, instructions, cards, arrows
     * $heroes, $maps: every name the site has
     */
    public static function copy(array $form, array $board, array $heroes, array $maps): array
    {
        // Card filters are an object when empty
        $board = json_decode(json_encode($board), true);
        if (! $form['keep_players']) {
            $board['cards'] = array_map(fn ($card) => ['filters' => self::withoutPlayers($card['filters'] ?? []), 'content' => self::withoutPlayers(self::withoutMatch($card))] + $card, $board['cards']);
        }

        return $form + [
            'style' => array_filter(array_column($board['arrows'], 'pass')) ? 'workflow' : 'manual',
            'heroes' => self::named($board['cards'], ['hero', 'heroes'], $heroes),
            'maps' => self::named($board['cards'], ['game_map', 'maps'], $maps),
            'players' => self::players($board['cards']),
            'words' => self::text([$board['spots'], $board['instructions'], $board['cards'], $board['arrows']]),
            'board' => $board,
        ];
    }

    /** What's written on a board, for the list's search */
    public static function text(array $parts): string
    {
        return mb_substr(implode(' ', array_unique(self::words($parts))), 0, self::MAX_WORDS);
    }

    /** The ids of the cards a board's row in the list can show */
    public static function listable(array $cards): array
    {
        $kinds = config('dashboard.publish.list_kinds');
        $fits = function (array $card) use ($kinds) {
            $type = config('dashboard.cards.'.$card['card_type']);

            return $card['card_type'] === 'block_mix' || ($type && in_array($type['kind'], $kinds, true) && empty($type['body']));
        };

        return array_column(array_filter($cards, $fits), 'id');
    }

    /** The copy's board as someone sees it: their own player where the owner's was, or none when logged out */
    public static function forViewer(array $board, ?array $player): array
    {
        $board['cards'] = array_map(fn ($card) => [
            // An object when empty, as a board's own cards have them
            'filters' => self::withViewer($card['filters'] ?? [], $player) ?: (object) [],
            'content' => self::withViewer($card['content'], $player),
        ] + $card, $board['cards']);

        return $board;
    }

    private static function withViewer(mixed $value, ?array $player): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if ($value === self::VIEWER) {
            return $player;
        }
        if ($value === [self::VIEWER]) {
            return $player ? [$player] : [];
        }

        return array_map(fn ($item) => self::withViewer($item, $player), $value);
    }

    /** A Match Players card goes back to the viewer's latest match */
    private static function withoutMatch(array $card): mixed
    {
        return $card['card_type'] === 'block_match_players' ? ['replay_id' => null] : $card['content'];
    }

    /** VIEWER where a card's player was. A friend, or a player it's compared with, can't be the viewer, so those go */
    private static function withoutPlayers(mixed $value, string|int|null $key = null): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (Recipe::isPlayer($value)) {
            return $key === 'player' ? self::VIEWER : null;
        }
        if ($key === 'compare' && Recipe::isPlayer($value['player'] ?? null)) {
            return null;
        }
        // Several players come down to the viewer
        if ($value && array_is_list($value) && array_filter($value, Recipe::isPlayer(...))) {
            return $key === 'players' ? [self::VIEWER] : [];
        }

        $value = array_diff_key($value, ['ff_battletag' => 1, 'ff_blizzid' => 1, 'ff_region' => 1]);

        return array_combine(array_keys($value), array_map(self::withoutPlayers(...), $value, array_keys($value)));
    }

    /** Every BattleTag still on the board, for the review */
    private static function players(mixed $value): array
    {
        $players = [];
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (in_array($key, ['battletag', 'ff_battletag'], true) && is_string($item) && $item !== '') {
                    $players[] = $item;
                } else {
                    $players = [...$players, ...self::players($item)];
                }
            }
        }

        return array_values(array_unique($players));
    }

    /** The heroes or maps its cards are about, the most used first */
    private static function named(array $cards, array $keys, array $known): array
    {
        $counts = [];
        foreach ($cards as $card) {
            $names = [];
            foreach ($keys as $key) {
                $names = [...$names, ...(array) ($card['filters'][$key] ?? []), ...(array) ($card['content'][$key] ?? [])];
            }
            foreach (array_unique(array_intersect(array_filter($names, is_string(...)), $known)) as $name) {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_map(strval(...), array_keys($counts));
    }

    private static function words(mixed $value): array
    {
        $words = [];
        foreach ((array) $value as $key => $item) {
            if (is_array($item)) {
                $words = [...$words, ...self::words($item)];
            } elseif (is_string($item) && in_array($key, self::TEXT_KEYS, true) && trim($item) !== '') {
                $words[] = trim($item);
            }
        }

        return $words;
    }
}
