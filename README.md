# Heroes Profile
[Master Heroes Profile](https://www.heroesprofile.com/)(master branch)


# Cloning the Heroes Profile repository

-   `git clone --recursive https://github.com/Heroes-Profile/heroesprofile.git`

## Installation

Heroes Profile is a Laravel, Vue3, Tailwind app compiled with Vite. It uses two databases: MySQL for accounts, players, esports and everything else, and the analyticaldb (ClickHouse) for game data, one row per player per game in `hp.games`. Every system has different methods for getting the required dependencies installed so please reference the main tools sites for installation instructions.

## Local Docker Installation Instructions

[Local Docker Installation Instructions](docker-compose/README.md)

## Local Installation Instructions

Laravel - https://laravel.com/

PHP - PHP can be installed in different ways. If you do not currently have PHP installed, use google to find the best method for you.

MySQL 8.4 - MySQL can be installed in different ways. If you do not currently have MySQL installed, use google to find the best method for you. The Docker setup uses MySQL 8.4.

ClickHouse 26.8 (the analyticaldb) - the game data. Install it from https://clickhouse.com/docs/install, or run only that service from the Docker setup: `docker compose -f docker-compose/docker-compose.yaml up -d analyticaldb` (port 8123, user `heroesprofile`, password `heroesprofile_password`).

Optional - A visual tool for looking at the database and data is suggested. We use [DBeaver](https://dbeaver.io/) (MySQL Workbench does not work well with MySQL 8.4).

In addition to creating the environment yourself, there are also a lot of different tools that can pull together all the dependencies for you. Homestead is an example, or our docker instructions referenced above.

For windows users, Wampserver64 is a useful tool as it installs the MySql server and php at the same time. https://sourceforge.net/projects/wampserver/

## Project Setup

-   From the command line, navigate to the heroesprofile repository.
-   Configure `.env` file using `.env.example`
-   Run `npm install`
-   Run `composer install`
-   Run `php artisan key:generate` make sure the APP_KEY has this value in the .env file

## Database setup

-   Create the following schemas in your MySql database: `heroesprofile`, `heroesprofile_globals`, `heroesprofile_cache`, `heroesprofile_logs`, `heroesprofile_ngs`, `heroesprofile_ccl`, `heroesprofile_mcl`, `heroesprofile_hi`, `heroesprofile_hi_nc`

-   Set `ANALYTICALDB_*` in `.env` to your ClickHouse, then run `php artisan analyticaldb:schema` to create the `hp` database and the `hp.games` table. Laravel migrations can't target ClickHouse, so the table's definition is in `app/Support/AnalyticalDbSchema.php`; keep it the same as production. `php artisan analyticaldb:schema --fresh` drops and recreates the table (local and testing only).

-   Base site table migrations and seeders have been provided.  Run `php artisan migrate` to run migrations and `php artisan db:seed`.  It seems the seeders stop early sometimes, or error out on memory issues.  If that occurs, just comment out the seeders that have already ran in `database\seeders\DatabaseSeeder.php` and then run `php artisan db:seed` again.  You can also attempt to increase memory usage/and or execution timeout.  E.g  `php -d memory_limit=2G -d max_execution_time=0 artisan db:seed `

The last seeder, `AnalyticalDbGamesSeeder`, builds `hp.games` from the sample games the earlier seeders load (`replay`, `player`, `scores`, `talents`, bans and draft order), with production's rules. To rebuild only that table: `php artisan db:seed --class=AnalyticalDbGamesSeeder`.

NOTE:  The data provided in the seeders is not complete.  A lot of player data maps to battletag ZEMILL#1940 (games up to December 2026) and global data based on patches `2.55.4.91418`, `2.57.1.98785` and `2.57.1.98858`

## Running the project

-   From the command line, navigate to the heroesprofile repository.
-   Run `php artisan serve` - spins up the webserver
-   The path to paste into the browser will show up in the command line.
-   From a second command line, navigate to the heroesprofile repository.
-   Run `npm run dev` - - watches for any changes and automatically recompiles


## Testing

The tests run against their own containers, never the databases in `.env`: MySQL 8.4 on `127.0.0.1:33061` and
the analyticaldb (ClickHouse 26.8) on `127.0.0.1:18123`. `.env.testing` points every connection there, and the
tests refuse to start if any connection points anywhere else. Docker has to be running.

```
php artisan hp:test               # everything
php artisan hp:test user          # what a visitor or API client sees
php artisan hp:test backend       # background processes, external services simulated
php artisan hp:test unit          # pure logic, no database (seconds)
php artisan hp:test schema        # every model's table exists in the migrated database
php artisan hp:test old           # what the old design reads is still there
```

| Suite | What it covers |
|---|---|
| `full` | All of the suites below. Run this before and after a framework or dependency upgrade. |
| `user` | Every page, the site's data endpoints (`api/v1/*`), every public API endpoint, the esports pages, the public Analytics sample and the signed-in pages. Each response is compared to a recorded snapshot in `tests/Feature/Characterization/snapshots`. |
| `backend` | The machinery behind those pages, with outside services faked at their edges and our own code running for real: the global stats pipeline through Cloud Tasks; Player Analytics with its queries faked; the API portal, billing (Cashier on a faked Stripe API, signed webhooks) and the admin console; the site's own writes, including help chat with Claude faked; replay uploads and NGS ingest, the parser answering with its own output for real replays; the Twitch extension on a faked Helix API; the middleware rules (privacy, bans, origins, rate limits, portal gates, API keys, quotas, poison markers); and the artisan commands, each writing to a temp directory. |
| `unit` | Support classes and input validation rules. |
| `schema` | Every Eloquent model's table exists, on its own connection. |
| `old` | The `user` suite's requests, checked against what the old design (`resources/old`, "Classic" to users) reads: the same status and view, and every view variable and JSON key in `tests/Feature/Characterization/old-design-baseline` still there. New keys are fine. Not part of `full`. |

Options:

-   `--filter=...` runs only the tests whose name matches (`php artisan hp:test user --filter=Global`).
-   `--update-snapshots` re-records every snapshot instead of comparing. Only use it when a response is *meant*
    to change, and check the diff of `tests/Feature/Characterization/snapshots` before committing.

The first run builds the test databases from the migrations, `analyticaldb:schema` and the seeders, which takes
about 10 minutes. A test database seeded before `hp.games` existed gets just that table built on its next run.
Later runs reuse it and roll back every test's writes. To start again from nothing (after changing a
migration or seeder):

```
docker compose -f docker-compose/docker-compose.testing.yaml down -v
```

The test clock is frozen at 2026-12-31, just after the seed data's newest game, so "current season"
defaults land on seeded data. Values the tests rely on (player, heroes, patches, esports teams) are in
`tests/Feature/Characterization/SeedFixtures.php`.

GitHub Actions runs the full suite on pull requests labelled `browser-tests`, alongside the browser tests
(`.github/workflows/tests.yaml`), in the same container, built and seeded from scratch each time. There a
missing snapshot fails the test instead of being recorded, so new snapshots have to be committed.

The `old` suite runs on every push to `develop` and on pull requests
(`.github/workflows/old-design-contract.yaml`), and fails the run when something the old design reads has
gone. Its requests go to the `old.` host. Its baseline is recorded with
`php artisan hp:test old --update-snapshots`; re-record it only when the old frontend in `resources/old` changes.

Two of the `backend` tests guard the filter bars:

-   `FilterOptionsValidateTest` sends every option the filter dropdowns offer (patches of each timeframe type,
    regions, game types, maps, ranks, heroes, roles, stats, each league's seasons) to every endpoint that takes
    filters, and fails on any `failure to validate inputs`. It also adds a season past each league's newest and
    checks the season rules accept it, so no season list can be hard-coded.
-   `FilterBehaviourTest` checks that a filter narrows the rows: region on the Match Prediction leaderboard,
    role on hero stats, season on CCL organizations, series on Other esports.

### Component tests

The filter bar (`Filters.vue`) and its dropdowns, and what dashboard cards show and their arrows pass, have Vitest tests in `tests/js`. They need no database or
server and run in seconds:

```
npm run test:js
```

GitHub Actions runs them on every push and pull request (the `js-tests` job in `.github/workflows/ci.yaml`).

### Browser tests

`tests/browser` holds Playwright tests that drive the built site in a real browser:

-   **The crawl** (`crawl.spec.js`) opens every page in `tests/browser/pages.json` and each of its section tabs.
    On each it changes every filter dropdown in turn, presses Filter, and fails on:
    -   a console error from the site
    -   a 4xx/5xx or `failure to validate inputs` from `/api/`
    -   a loader still showing after 90 seconds
    -   a dropdown showing something different from what the request sent, such as "All" while the
        request filters on a hero
    -   a page that writes its filters to the URL not reloading into the same filters and request

    Dropdowns are found by their `data-filter` / `data-value` attributes (`SingleSelectFilter.vue`,
    `MultiSelectFilter.vue`). Ads and other third-party scripts are blocked, and the Leaderboard's terms
    popup counts as accepted.
-   **The page list** is written by `BrowserPagesTest` (in the `user` suite) from the routes and the seeded
    values. That test fails when a page route is neither crawled nor skipped with a reason, so a new page
    joins the crawl the day it's added: give its parameters seeded values in `BrowserPagesTest::pages()`.
-   **Named cases** (`cases.spec.js`) cover flows the crawl can't express:
    -   the Drafter locking its filters
    -   the Leaderboard's Type swapping dropdowns
    -   lists narrowing to the chosen series or season
    -   the Analytics sample keeping all maps through a reload
    -   esports Talents never calling the main site's builds

#### Running them on a pull request

The browser tests take a while (a fresh seed, an asset build and the crawl), so they only run on pull
requests labelled `browser-tests` (`.github/workflows/browser.yaml`):

1.  Open the pull request on GitHub.
2.  In the right-hand sidebar, click **Labels** and pick `browser-tests`.
3.  The **Browser tests** run starts under the pull request's **Checks** tab. Every later push to that pull
    request runs it again.
4.  To stop the runs, remove the label.

The label has to exist once in the repository. Create it under **Issues → Labels → New label**, named
`browser-tests`, or with the GitHub CLI:

```
gh label create browser-tests --description "Run the Playwright browser tests on this PR"
```

A failed run lists every problem it found: page, tab, filter and option, plus the request and response.

#### Running them locally

They need the site served against the seeded test database, never the database in `.env`. With the test
container up and seeded:

1.  Write the page list:

    ```
    php artisan hp:test user --filter=BrowserPagesTest
    ```

2.  Build the assets, then serve the site with `.env.testing`'s connections (and `SESSION_DRIVER=file`, so
    the CSRF token survives between requests), the way `browser.yaml` does.
3.  Run the tests, pointing `BASE_URL` at that server:

    ```
    npx playwright install chromium
    npm run test:browser
    ```

`CRAWL_ONLY=<regex>` limits the crawl to matching paths, for example `CRAWL_ONLY=Esports/NGS npm run test:browser`.
`BOARDS=<regex>` does the same for the example dashboards (`dashboard.spec.js`).

## Public API fixtures

Endpoints under `/v1/*` serve a canned response instead of live data whenever an
account has not activated live data or has test mode switched on. Those canned
responses are the JSON files in `resources/api-fixtures/`, one per endpoint, named
after its key in `api_endpoints.endpoint` — so `heroes_stats` is
`heroes_stats.json`. `replay_download` returns a file rather than JSON, so its
fixture is a `.StormReplay`.

**Every public endpoint needs one.** Without a fixture an unactivated account
would fall through to live data, which is the thing the gate exists to prevent.

### Checking

-   Run `php artisan api:check-fixtures`

It fails if an endpoint charging quota is missing either its fixture file or the
`api.fixtures` middleware, and separately if a row in `api_endpoints` has no route
behind it — the registry drives the pricing table and the docs nav, so a row with
no endpoint is something the portal advertises and the API answers 404 for.

The registry half needs a database and degrades to a warning without one, so the
route-to-fixture half still runs in CI.

### Creating

Never hand-write a fixture — the shape will be wrong. Capture the real response:

```
php artisan api:capture-samples --promote --endpoint=<key>
```

It calls the controller directly — no API key, no running server — and `--promote`
writes straight to `resources/api-fixtures/`. Without it the capture lands in
`storage/app/api-samples/` for inspection instead.

Endpoints needing input take it from `--query`, which also fills route parameters
and nested ones:

```
php artisan api:capture-samples --promote --endpoint=player --query="battletag=Someone#1234" --query=region=1
php artisan api:capture-samples --promote --endpoint=replay_data --query=replayID=64836717
php artisan api:capture-samples --promote --endpoint=talent_builder_replays --query=hero=Anduin --query="selectedtalents[1]=2859"
```

Quote the battletag — `#` starts a comment in PowerShell.

**`--promote` refuses to write a capture that should not become a fixture:** an
empty response, an internal validation failure (those arrive as HTTP 200 with a
`status` field, so nothing else catches them), or any 4xx from the endpoint
itself. It warns above 1MB — use `--rows=N` to keep the shape and drop the bulk.

Identifying fields are replaced as it writes: `battletag`, `split_battletag`,
`blizz_id`, `region`, `replayID` and `game_date`. The same original always maps to
the same fake, so records still cross-reference. **Read the replacement table it
prints.** A field it does not know is written through untouched so if an endpoint
returns player data and a field is missing from that table, add it to
`IDENTIFYING_FIELDS` in `CaptureApiSamples` and re-capture.

Replay ids matter especially: `/matches/{replayID}` is public, so a real one
resolves back to the match and undoes the battletag replacement.

## Adding a public API endpoint

Five steps, and two commands refuse to let you skip any of them.

**1. Wrap an existing controller.** Public endpoints are thin wrappers over the
controllers the site itself uses — no new SQL. Add a method to the matching
`app/Http/Controllers/Api/Public/*Controller`.

**Read the target controller's validation rules first.** Almost every one assumes
parameters the site's own pages always send, and none of them handle the absence
well — `game_type` alone is required-as-array in one, required-as-scalar in
another, and optional-meaning-everything in a third. A missing parameter usually
surfaces as HTTP 200 with a `status` field rather than an error. Declare defaults
for what the site always sends, and reject what has no sensible default with a
422 naming it.

**2. Route it** in `routes/api-public.php` with both middlewares, named
`api.public.*`:

```php
Route::get('players/heroes', [PlayerController::class, 'heroes'])
    ->middleware(['api.fixtures:player_hero_all', 'api.quota:player_hero_all'])
    ->name('api.public.players.heroes');
```

The middleware argument is the `api_endpoints.endpoint` key, which is also the
fixture filename.

**3. Document it** in `config/api_spec.php` — a `summary`, its `parameters` (or
`uses` to pull in the shared `globals` / `player` sets), and `async` if it can
answer 202. Add it to a section under `groups`. Response schemas come from the
fixture, so there is nothing to write for those; describe individual response
fields by adding them to `fields`, which applies by name across every endpoint.

**4. Capture its fixture**, as above.

**5. Rebuild the spec:**

```
php artisan api:build-spec
```

Then check both:

```
php artisan api:check-fixtures
php artisan api:build-spec --check
```

`api:check-fixtures` fails if a routed endpoint has no fixture, **and** if a
registry row has no route — the second half is what catches the pricing table and
docs nav advertising endpoints that 404. Rows retired on purpose are named in
`UNROUTED_BY_DESIGN`.

`api:build-spec` fails if an endpoint has no config entry, no section, or no
fixture to derive a response from. Both run in CI.

# Contributing

All contributions are welcome. The owners of Heroes Profile reserve the right to include or deny any merge requests from the community. Also, please try and only create pull requests that contain updates to the specific update you want to make. Including environment or auto-generated updates to framework code that are not required for your change only complicates making updates.

If a contribution requires changes to the database, or how the data is grabbed from replays, please log an issue report detailing your need.
