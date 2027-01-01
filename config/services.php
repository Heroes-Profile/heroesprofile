<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    /*
    | Commits for the public change log, read anonymously: the repo is public.
    */
    'github' => [
        'repo' => 'Heroes-Profile/heroesprofile',
        // Its latest release drives the new-uploader site notice
        'uploader_repo' => 'Heroes-Profile/HeroesProfile.Uploader',
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'battlenet' => [
        'client_id' => env('BATTLENET_KEY'),
        'client_secret' => env('BATTLENET_SECRET'),
        'redirect' => env('BATTLENET_REDIRECT_URI'),
    ],

    // "Connect Twitch" in the API portal. The extension's own app; the redirect is
    // set per request (/Api/Twitch/Callback) and must be registered on that app.
    'twitch' => [
        'client_id' => env('TWITCH_EXTENSION_CLIENT_ID'),
        'client_secret' => env('TWITCH_EXTENSION_CLIENT_SECRET'),
        'redirect' => env('APP_URL').'/Api/Twitch/Callback',
    ],

    'patreon' => [
        'client_id' => env('PATREON_CLIENT_ID'),
        'client_secret' => env('PATREON_CLIENT_SECRET'),
        'redirect' => env('PATREON_REDIRECT_URI'),
        // Only pledges to this campaign count. Read through config rather than env()
        // directly so it survives `config:cache`, unlike the main site's copy.
        'campaign_id' => env('PATREON_CAMPAIGN_ID'),
    ],

    // Claude for the help chat; its own key, scoped to the Help Chat workspace
    'help_chat' => [
        'anthropic_api_key' => env('HEROESPROFILE_CHAT_ANTHROPIC_API_KEY'),
    ],

    // Claude's check of shared dashboard boards (BoardChecker)
    'boards' => [
        'anthropic_api_key' => env('HEROESPROFILE_BOARDS_ANTHROPIC_API_KEY'),
    ],

    // Claude for translations:strings and translations:faq; kept apart from the help chat's spend
    'translations' => [
        'anthropic_api_key' => env('HEROESPROFILE_TRANSLATIONS_ANTHROPIC_API_KEY'),
    ],

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
        'score_threshold' => env('RECAPTCHA_SCORE_THRESHOLD', 0.5),
    ],

    /*
    | The replay parser Cloud Run service. Called service-to-service with an ID
    | token minted for this URL as audience, so the value must match the parser's
    | address exactly or the token is rejected.
    */

    'replay_parser' => [
        'url' => env('REPLAY_PARSER_URL'),
    ],

];
