<?php

return [

    // Where the Analytics pages read from: clickhouse (hp_deep on the database VM) or bigquery (deep_analytics, until
    // it's retired; analytics:parity compares the two).
    'source' => env('ANALYTICS_SOURCE', 'clickhouse'),

    // The note on the Analytics page that older season games are still being added (the season backfill into hp_deep);
    // turn off once it has finished.
    'backfill_notice' => false,

    // ClickHouse's global rows use every season game until there are more than this, then a sample of about this many
    // (replay_id % 100 below the share), so they stay quick as the season grows.
    'global_sample_games' => 150000,

    // The oldest DeepExtract.Version the site can still use. Games below it count as having no analytics.
    'extract_v' => 5,

    // The parser's current DeepExtract.Version. Games from extract_v up to this still work but miss what
    // later versions added; the replay viewer says what. Raise this only after the parser writing it is
    // deployed, and raise extract_v only when older games can't be used at all.
    'latest_extract_v' => 6,

    // What each version added, for the update notices
    'extract_versions' => [
        6 => 'objectives, bosses and pushing mercenaries on the replay map, and the Objectives & Bosses section',
    ],

    // Only games from the start of season 34 on are archived or analysed.
    'cutover' => '2026-10-02 16:00:01',

    // Local testing only (APP_ENV=local): pages behind Battle.net login act as this account without
    // signing in. Leave unset normally.
    'local_test_blizz_id' => env('DEEP_ANALYTICS_LOCAL_TEST_BLIZZ_ID'),
    'local_test_region' => env('DEEP_ANALYTICS_LOCAL_TEST_REGION', 1),

    // How long the free Analytics trial lasts, from when an account starts it.
    'trial_days' => 7,

    // How many of its newest games Analytics covers for an account without Patreon, a paid API plan or the allowlist,
    // trial or not.
    'free_games' => 100,

    // The development stage the free trial is for. Every account gets one trial per stage, so
    // changing this (Pre-alpha, Alpha, Beta...) gives everyone a new one.
    'trial_stage' => 'Alpha',

    // Blizz IDs allowed to use it until access is opened up, comma-separated.
    'allowlist' => array_values(array_filter(array_map('intval', explode(',', (string) env('DEEP_ANALYTICS_ALLOWLIST', '67280'))))),

    // The public sample page: one account's analytics frozen into resources/analytics-sample by
    // `php artisan analytics:capture-sample`. maps are the ones visitors can pick.
    'sample' => [
        'blizz_id' => 67280,
        'region' => 1,
        'battletag' => 'Zemill',
        'maps' => ['Battlefield of Eternity'],
    ],

    // BigQuery's dataset (source bigquery), filled by the analytics loader.
    'bigquery_project' => env('DEEP_ANALYTICS_BIGQUERY_PROJECT', 'heroesprofile-244413'),
    'bigquery_dataset' => env('DEEP_ANALYTICS_BIGQUERY_DATASET', 'deep_analytics'),
    'bigquery_location' => 'us-east1',

    // BigQuery's global stats use replays with replayID % 1000 below the sampler's sample_rate * 10, read from
    // processing_check (DeepAnalyticsGlobal). This is only the fallback when that row can't be read.
    'global_threshold' => env('DEEP_ANALYTICS_GLOBAL_THRESHOLD', 50),
];
