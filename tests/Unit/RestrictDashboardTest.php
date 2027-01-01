<?php

namespace Tests\Unit;

use App\Http\Middleware\RestrictDashboard;
use App\Models\BattlenetAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** Production's dashboard is only for the players in config('dashboard.production_players') */
class RestrictDashboardTest extends TestCase
{
    private const PRODUCTION = 'https://www.heroesprofile.com/';

    private function getsIn(string $env, string $url, ?array $player): bool
    {
        $this->app['env'] = $env;
        config(['app.url' => $url]);
        if ($player) {
            Auth::setUser((new BattlenetAccount)->forceFill(['blizz_id' => $player[0], 'region' => $player[1]]));
        }
        try {
            return (new RestrictDashboard)->handle(Request::create('/Dashboard'), fn () => response('in'))->getContent() === 'in';
        } catch (NotFoundHttpException) {
            return false;
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_production_lets_in_only_the_listed_player(): void
    {
        config(['dashboard.production_players' => [[500, 1]]]);
        $this->assertFalse($this->getsIn('production', self::PRODUCTION, null));
        $this->assertFalse($this->getsIn('production', self::PRODUCTION, [501, 1]));
        // The same id in another region is someone else
        $this->assertFalse($this->getsIn('production', self::PRODUCTION, [500, 2]));
        $this->assertTrue($this->getsIn('production', self::PRODUCTION, [500, 1]));
    }

    public function test_develop_and_local_are_open(): void
    {
        $this->assertTrue($this->getsIn('production', 'https://develop.heroesprofile.com/', null));
        $this->assertTrue($this->getsIn('local', 'http://127.0.0.1:8000', null));
    }

    public function test_it_opens_to_everyone_without_a_list(): void
    {
        config(['dashboard.production_players' => null]);
        $this->assertTrue($this->getsIn('production', self::PRODUCTION, null));
    }

    public function test_every_dashboard_route_is_restricted(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => preg_match('#^(Dashboard(/|$)|api/v\d+/dashboard/|api/v2/esports/ngs/scouting|(Heroes|Analytics|Match/Search|Esports)/Board$)#', ltrim($route->uri(), '/')));
        $this->assertGreaterThan(25, $routes->count());

        $open = $routes->reject(fn ($route) => in_array('restrictDashboard', $route->gatherMiddleware(), true));
        $this->assertSame([], $open->map->uri()->values()->all());
    }
}
