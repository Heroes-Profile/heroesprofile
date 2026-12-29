<?php

namespace App\Services\Api;

/**
 * Draft-screen samples from the uploader's in-game overlay (its "Ranks" build), kept while its draft reader is being
 * built: for each Storm League game, the parts of the draft screen it reads (map title, pick labels, banner, ban
 * slots) at each step, plus a JSON with what it read and the game's real draft from its replay, so every sample comes
 * labelled. Private, like the rank reader's (the `gcs-draft-samples` disk); `config('api.draft_samples.collect')`
 * switches it off without an app release.
 */
class DraftSampleService extends RankSampleService
{
    public const DISK = 'gcs-draft-samples';

    protected const CONFIG = 'api.draft_samples';

    /** A step's crops: step-<n>-<part>.png, e.g. step-7-left-3.png. */
    protected const FRAME_NAME = '/^step-\d{1,2}-[a-z]+(-\d)?\.png$/';
}
