<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiChangelog;
use App\Support\ApiMarkdown;
use App\Support\ApiVariables;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DocsController extends Controller
{
    /** Where `api:build-spec` writes. */
    public const SPEC = 'spec/heroesprofile-v1.json';

    /** The admin-only paths. Outside public/, so it is never served as a file. */
    public static function adminSpecPath(): string
    {
        return resource_path('spec/heroesprofile-v1-admin.json');
    }

    public function index()
    {
        $account = Auth::guard('api_web')->user();

        return view('api.docs', [
            'authenticated' => $account !== null,
            'spec' => $this->spec($account?->actingAsAdmin() ?? false),
            // Alongside the endpoints rather than on a page of its own: the values a
            // parameter accepts are wanted while reading the endpoint that takes it.
            'variables' => $this->variables(),
            'changelog' => config('api_changelog.entries'),
            // Admins get the data switch and the admin toggle inline, so checking
            // an endpoint against live data does not mean a trip to the account
            // page and back.
            'account' => $account === null ? null : [
                'admin' => $account->isAdmin(),
                'admin_mode' => $account->actingAsAdmin(),
                'test_mode' => $account->inTestMode(),
                'receives_test_data' => $account->receivesTestData(),
            ],
        ]);
    }

    /** The docs page as one Markdown file, for pasting or linking into an LLM. `?download=1` saves it. */
    public function markdown(Request $request)
    {
        $spec = $this->spec(false);
        abort_if($spec === null, 404);

        $response = response((new ApiMarkdown($spec, $this->variables()))->render())
            ->header('Content-Type', 'text/markdown; charset=UTF-8');

        return $request->boolean('download')
            ? $response->header('Content-Disposition', 'attachment; filename="heroesprofile-api.md"')
            : $response;
    }

    /** The OpenAPI file, saved rather than opened: it is too big to read in a browser tab. */
    public function openApi()
    {
        abort_unless(is_file(public_path(self::SPEC)), 404);

        return response()->download(public_path(self::SPEC), 'heroesprofile-api-openapi.json', ['Content-Type' => 'application/json']);
    }

    /** The change log as an Atom feed, for feed readers and chat bots. */
    public function changelogFeed()
    {
        $entries = ApiChangelog::entries();

        return response()
            ->view('api.changelog-feed', [
                'entries' => array_map(fn (array $entry) => [
                    ...$entry,
                    'title' => Str::limit(str_replace('`', '', $entry['text']), 90),
                    'html' => collect(explode('`', $entry['text']))
                        ->map(fn (string $piece, int $index) => $index % 2 === 1 ? '<code>'.e($piece).'</code>' : e($piece))
                        ->implode(''),
                ], $entries),
                'updated' => $entries === [] ? now()->toAtomString() : Carbon::parse($entries[0]['date'])->toAtomString(),
            ])
            ->header('Content-Type', 'application/atom+xml; charset=UTF-8');
    }

    /**
     * Heroes, maps and patches change with a release, not between page loads.
     *
     * @return array<int, array<string, mixed>>
     */
    private function variables(): array
    {
        return Cache::remember('api_docs_variables', 3600, fn () => ApiVariables::all());
    }

    /**
     * The generated document, or null if it has not been built.
     *
     * Read from disk rather than regenerated per request: it is a build artifact,
     * and building it walks every route and reads every fixture.
     *
     * @return array<string, mixed>|null
     */
    private function spec(bool $withAdmin): ?array
    {
        $spec = $this->readJson(public_path(self::SPEC));

        if ($spec === null || ! $withAdmin) {
            return $spec;
        }

        foreach ($this->readJson(self::adminSpecPath())['paths'] ?? [] as $path => $operations) {
            $spec['paths'][$path] = array_merge($spec['paths'][$path] ?? [], $operations);
        }

        return $spec;
    }

    /** @return array<string, mixed>|null */
    private function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }
}
