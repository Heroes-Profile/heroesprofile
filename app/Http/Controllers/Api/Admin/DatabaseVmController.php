<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\DatabaseVm\AnalyticalDbMonitor;
use App\Services\DatabaseVm\MySqlMonitor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

// Admin dashboard for the database VM: the VM, analyticaldb and MySQL, live and over time.
// Each endpoint answers on its own so one database being down leaves the rest of the page working.
class DatabaseVmController extends Controller
{
    public function __construct(private AnalyticalDbMonitor $analyticaldb, private MySqlMonitor $mysql) {}

    public function show()
    {
        return view('api.admin.database');
    }

    public function vm(): JsonResponse
    {
        return $this->answer(fn () => $this->analyticaldb->vm());
    }

    public function analyticaldb(Request $request): JsonResponse
    {
        $range = $this->range($request);

        return $this->answer(fn () => $this->analyticaldb->analyticaldb($range['seconds']));
    }

    public function analyticaldbQueries(Request $request): JsonResponse
    {
        $range = $this->range($request);

        return $this->answer(fn () => $this->analyticaldb->queries($range['seconds']));
    }

    public function mysql(): JsonResponse
    {
        return $this->answer(fn () => $this->mysql->snapshot());
    }

    public function history(Request $request): JsonResponse
    {
        $range = $this->range($request);

        return $this->answer(fn () => $this->analyticaldb->history($range['seconds'], $range['step']));
    }

    public function mysqlHistory(Request $request): JsonResponse
    {
        $range = $this->range($request);

        return $this->answer(fn () => $this->analyticaldb->mysqlHistory($range['seconds'], $range['step']));
    }

    public function killAnalyticalDb(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query_id' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/'],
        ]);

        return $this->answer(function () use ($validated) {
            $this->analyticaldb->kill($validated['query_id']);
            Log::info('Database dashboard: analyticaldb query killed', ['query_id' => $validated['query_id'], 'by' => Auth::guard('api_web')->id()]);

            return ['killed' => true];
        });
    }

    public function killMySql(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
        ]);

        return $this->answer(function () use ($validated) {
            $this->mysql->kill((int) $validated['id']);
            Log::info('Database dashboard: MySQL query killed', ['id' => $validated['id'], 'by' => Auth::guard('api_web')->id()]);

            return ['killed' => true];
        });
    }

    private function range(Request $request): array
    {
        $key = (string) $request->query('range', '24h');

        return AnalyticalDbMonitor::RANGES[$key] ?? AnalyticalDbMonitor::RANGES['24h'];
    }

    private function answer(Closure $read): JsonResponse
    {
        try {
            return response()->json($read());
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }
}
