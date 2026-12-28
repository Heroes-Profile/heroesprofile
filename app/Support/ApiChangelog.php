<?php

namespace App\Support;

use App\Models\Api\ApiChangelogSend;
use App\Models\Api\ApiChangelogSubscription;

/** The entries in config/api_changelog.php, and which of them each subscriber gets. */
class ApiChangelog
{
    /** As keepachangelog.com */
    public const TYPES = ['added', 'changed', 'deprecated', 'removed', 'fixed', 'security'];

    /** @return array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}> */
    public static function entries(): array
    {
        return config('api_changelog.entries', []);
    }

    /**
     * Entries in no send yet, newest first. Those up to the announcement's `covers` are never unsent: the launch
     * announcement stands for them, so they can't go out in a change email before or after it.
     *
     * @return array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>
     */
    public static function unsent(): array
    {
        $sent = ApiChangelogSend::pluck('entry_ids')->flatten()->flip();

        $covers = (int) config('api_changelog.announcement.covers', 0);

        return array_values(array_filter(self::entries(), fn (array $entry) => $entry['id'] > $covers && ! $sent->has($entry['id'])));
    }

    /**
     * The entries a subscriber gets: whole-API changes always, the rest when they touch an endpoint they picked and
     * pass that endpoint's filter (or, with every endpoint, the one filter). Each entry's `endpoints` is narrowed to
     * those that passed, so the email names only what they use.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return array<int, array<string, mixed>>
     */
    public static function forSubscription(ApiChangelogSubscription $subscription, array $entries): array
    {
        $matched = [];

        foreach ($entries as $entry) {
            if ($entry['endpoints'] === []) {
                $matched[] = $entry;

                continue;
            }

            if ($subscription->all_endpoints) {
                if (self::passes($entry, self::filter($subscription->filter))) {
                    $matched[] = $entry;
                }

                continue;
            }

            $picked = self::endpointFilters($subscription->endpoints);
            $endpoints = array_values(array_filter(
                $entry['endpoints'],
                fn (string $path) => isset($picked[$path]) && self::passes($entry, $picked[$path]),
            ));

            if ($endpoints !== []) {
                $matched[] = [...$entry, 'endpoints' => $endpoints];
            }
        }

        return $matched;
    }

    /**
     * A stored filter with its defaults filled in: every type, breaking or not.
     *
     * @return array{types: array<int, string>, breaking_only: bool}
     */
    public static function filter(?array $filter): array
    {
        $types = array_values(array_intersect(self::TYPES, $filter['types'] ?? self::TYPES));

        return ['types' => $types, 'breaking_only' => (bool) ($filter['breaking_only'] ?? false)];
    }

    /**
     * Chosen endpoints as path => filter. A plain list (an opt-in saved before filters) means every change.
     *
     * @return array<string, array{types: array<int, string>, breaking_only: bool}>
     */
    public static function endpointFilters(?array $endpoints): array
    {
        $filters = [];

        foreach ($endpoints ?? [] as $key => $value) {
            is_int($key)
                ? $filters[(string) $value] = self::filter(null)
                : $filters[$key] = self::filter($value);
        }

        return $filters;
    }

    /** @param  array{types: array<int, string>, breaking_only: bool}  $filter */
    private static function passes(array $entry, array $filter): bool
    {
        return in_array($entry['type'], $filter['types'], true) && (! $filter['breaking_only'] || $entry['breaking']);
    }
}
