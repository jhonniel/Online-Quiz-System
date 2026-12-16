<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiEndpointMetric;
use App\Models\ApiEndpointMetricPoint;
use App\Models\ExternalApiKey;
use App\Models\Setting;
use App\Support\ApiEndpointHealth;
use App\Support\ExternalApiAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class ApiMonitoringController extends Controller
{
    /** Rolling window for uptime sparklines (daily buckets). */
    private const UPTIME_MONITOR_DAYS = 30;

    public function index()
    {
        $scope = request()->query('scope', 'all');
        if (! in_array($scope, ['api_like', 'all'], true)) {
            $scope = 'all';
        }

        $rows = $this->buildApiRows($scope);
        $allRows = $scope === 'all' ? $rows : $this->buildApiRows('all');

        return view('admin.system.api-monitoring', [
            'rows' => $rows,
            'summary' => $this->buildSummary($rows),
            'scope' => $scope,
            'externalApiEnabled' => Setting::get('external_api_enabled', 'disabled') === 'enabled',
            'externalApiKeys' => ExternalApiKey::query()->latest()->get(),
            'newApiKeyPlainText' => session('new_external_api_key') ?: old('generated_api_key'),
            'externalAllowedRouteKeys' => $this->getExternalAllowedRouteKeys(),
            'fileStorageExternalRouteKeys' => $this->fileStorageExternalRouteKeys($allRows),
            'grantableRouteRows' => $allRows,
        ]);
    }

    public function metrics(): JsonResponse
    {
        $scope = request()->query('scope', 'all');
        if (! in_array($scope, ['api_like', 'all'], true)) {
            $scope = 'all';
        }

        $rows = $this->buildApiRows($scope);

        return response()->json([
            'summary' => $this->buildSummary($rows),
            'rows' => $rows,
            'scope' => $scope,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function updateExternalAccess(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'external_api_enabled' => ['required', 'in:enabled,disabled'],
        ]);

        Setting::set(
            'external_api_enabled',
            $validated['external_api_enabled'],
            'text',
            'Enable or disable external API access'
        );

        $enabled = $validated['external_api_enabled'] === 'enabled';

        return back()->with(
            'success',
            $enabled
                ? 'External API access is enabled. Other systems can call granted APIs with a valid API key.'
                : 'External API access is disabled. Other systems cannot call the APIs until it is enabled again.'
        );
    }

    public function createApiKey(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $plainKey = 'oqs_'.Str::random(48);
        ExternalApiKey::query()->create([
            'name' => $validated['name'],
            'created_by' => auth()->id(),
            'key_prefix' => substr($plainKey, 0, 12),
            'key_hash' => hash('sha256', $plainKey),
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.system.api-monitoring.index', request()->only('scope'))
            ->with('success', 'External API key generated. Copy it now — it will not be shown again.')
            ->with('new_external_api_key', $plainKey);
    }

    public function revokeApiKey(ExternalApiKey $key): RedirectResponse
    {
        $key->forceFill(['is_active' => false])->save();

        return back()->with('success', 'API key revoked.');
    }

    public function updateExternalAllowedApis(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'allowed_route_keys' => ['nullable', 'array'],
            'allowed_route_keys.*' => ['string', 'max:255'],
        ]);

        $allowed = collect($validated['allowed_route_keys'] ?? [])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => trim($value))
            ->unique()
            ->values()
            ->all();

        Setting::set(
            'external_api_allowed_route_keys',
            $allowed,
            'json',
            'Allowed API route keys for external API access'
        );

        $enabled = Setting::get('external_api_enabled', 'disabled') === 'enabled';

        return back()->with(
            'success',
            $enabled
                ? 'External API grants updated. Other systems can now call the checked endpoints with an API key.'
                : 'External API grants saved. Set External API Access to Enabled and click Save before other systems can call these APIs.'
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function fileStorageExternalRouteKeys(array $rows): array
    {
        return collect($rows)
            ->pluck('route_key')
            ->filter(fn ($routeKey) => is_string($routeKey) && ExternalApiAccess::isFileStorageRouteKey($routeKey))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildApiRows(string $scope = 'api_like'): array
    {
        $metrics = ApiEndpointMetric::query()->get()->keyBy('route_key');
        $latestStatusByRoute = $this->latestStatusCodeByRouteKey();
        $uptimeSince = now()->subDays(self::UPTIME_MONITOR_DAYS - 1)->startOfDay();
        $dailyBucketsByRoute = $this->buildDailyBucketsByRoute($uptimeSince);

        $dayKeys = collect(range(self::UPTIME_MONITOR_DAYS - 1, 0))->map(function (int $daysAgo) {
            return $this->normalizeDayBucketKey(now()->subDays($daysAgo));
        })->values()->all();
        $rows = [];
        foreach (Route::getRoutes() as $route) {
            $uri = trim((string) $route->uri(), '/');
            $name = $route->getName();
            $methods = array_values(array_diff($route->methods() ?? [], ['HEAD', 'OPTIONS']));
            if ($methods === []) {
                $methods = ['GET'];
            }

            foreach ($methods as $method) {
                $method = strtoupper((string) $method);

                if (! $this->shouldIncludeRoute($uri, $name, $method, $scope)) {
                    continue;
                }

                $routeKey = $method.' '.$uri;
                $metric = $metrics->get($routeKey);

                $requestCount = (int) ($metric->request_count ?? 0);
                $successCount = (int) ($metric->success_count ?? 0);
                $failureCount = (int) ($metric->failure_count ?? 0);
                $health = ApiEndpointHealth::resolve(
                    $metric,
                    isset($latestStatusByRoute[$routeKey]) ? (int) $latestStatusByRoute[$routeKey] : null
                );
                $status = $health['status'];
                $effectiveStatusCode = $health['last_status_code'];

                $dailyForRoute = $dailyBucketsByRoute->get($routeKey, []);
                $usagePoints = $this->applyUsagePointsFallback(
                    $this->buildDailyUsagePoints($dailyForRoute, $dayKeys),
                    $metric,
                    $dayKeys,
                    $requestCount
                );

                $rows[] = [
                    'route_key' => $routeKey,
                    'method' => $method,
                    'uri' => '/'.$uri,
                    'name' => $name,
                    'status' => $status,
                    'request_count' => $requestCount,
                    'success_count' => $successCount,
                    'failure_count' => $failureCount,
                    'uptime_percent' => $requestCount > 0 ? round(($successCount / $requestCount) * 100, 2) : null,
                    'last_status_code' => $effectiveStatusCode,
                    'avg_response_time_ms' => round((float) ($metric->avg_response_time_ms ?? 0), 2),
                    'last_response_at' => optional($metric?->last_response_at)->toDateTimeString(),
                    'last_failure_at' => optional($metric?->last_failure_at)->toDateTimeString(),
                    'uptime_points' => $this->buildDailyUptimePoints($dailyForRoute, $dayKeys),
                    'usage_points' => $usagePoints,
                    'uptime_stats' => $this->buildDailyUptimeStats($dailyForRoute, $dayKeys),
                ];
            }
        }

        usort($rows, function (array $a, array $b): int {
            return [$a['uri'], $a['method']] <=> [$b['uri'], $b['method']];
        });

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function buildSummary(array $rows): array
    {
        $summary = [
            'total' => count($rows),
            'healthy' => 0,
            'degraded' => 0,
            'failing' => 0,
            'unknown' => 0,
            'total_requests' => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }
            $summary['total_requests'] += (int) $row['request_count'];
        }

        return $summary;
    }

    private function shouldIncludeRoute(string $uri, ?string $name, string $method, string $scope): bool
    {
        if (Str::startsWith($uri, ['_debugbar', '_ignition', 'livewire', 'sanctum/csrf-cookie', 'admin/system/api-monitoring'])) {
            return false;
        }

        if ($scope === 'all') {
            return true;
        }

        if (Str::startsWith($uri, 'api/')
            || Str::contains($uri, '/api/')
            || Str::endsWith($uri, '/api')
            || (($name !== null) && Str::contains($name, '.api'))) {
            return true;
        }

        if ($name === null) {
            return false;
        }

        return Str::contains($name, [
            '.data',
            '.stats',
            '.metrics',
            '.health',
            '.count',
            '.unread',
            '.toggle',
            '.mark',
            '.upload',
            '.download',
            '.import',
            '.export',
            '.presign',
            '.messages',
            '.typing',
            '.details',
            '.history',
            '.preview',
            '.calendar',
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function getExternalAllowedRouteKeys(): array
    {
        $stored = Setting::get('external_api_allowed_route_keys', []);

        if (is_array($stored)) {
            return array_values(array_filter($stored, fn ($item) => is_string($item) && trim($item) !== ''));
        }

        return [];
    }

    /**
     * Bucket metric points by app timezone (avoids SQL DATE / timezone mismatches).
     *
     * @return \Illuminate\Support\Collection<string, array<string, array{total: int, success: int}>>
     */
    /**
     * @return array<string, int>
     */
    private function latestStatusCodeByRouteKey(): array
    {
        return ApiEndpointMetricPoint::query()
            ->whereIn('id', ApiEndpointMetricPoint::query()->selectRaw('MAX(id)')->groupBy('route_key'))
            ->pluck('status_code', 'route_key')
            ->map(fn ($code) => (int) $code)
            ->all();
    }

    private function buildDailyBucketsByRoute(\Illuminate\Support\Carbon $since)
    {
        return ApiEndpointMetricPoint::query()
            ->where('recorded_at', '>=', $since)
            ->get(['route_key', 'is_success', 'recorded_at'])
            ->groupBy('route_key')
            ->map(function ($points) {
                $bucket = [];
                foreach ($points as $point) {
                    $dayKey = $this->normalizeDayBucketKey($point->recorded_at);
                    if ($dayKey === '') {
                        continue;
                    }

                    if (! isset($bucket[$dayKey])) {
                        $bucket[$dayKey] = ['total' => 0, 'success' => 0];
                    }

                    $bucket[$dayKey]['total']++;
                    if ($point->is_success) {
                        $bucket[$dayKey]['success']++;
                    }
                }

                return $bucket;
            });
    }

    /**
     * When totals exist but per-day points are missing (legacy rows), show a bump on last activity day.
     *
     * @param  array<int, int>  $usagePoints
     * @param  array<int, string>  $dayKeys
     * @return array<int, int>
     */
    private function applyUsagePointsFallback(array $usagePoints, ?ApiEndpointMetric $metric, array $dayKeys, int $requestCount): array
    {
        if (array_sum($usagePoints) > 0 || $requestCount <= 0) {
            return $usagePoints;
        }

        $targetDay = $metric?->last_response_at
            ? $this->normalizeDayBucketKey($metric->last_response_at)
            : $this->normalizeDayBucketKey(now());

        $index = array_search($targetDay, $dayKeys, true);
        if ($index === false) {
            $index = count($usagePoints) - 1;
        }

        $usagePoints[$index] = max((int) ($usagePoints[$index] ?? 0), $requestCount);

        return $usagePoints;
    }

    private function normalizeDayBucketKey(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->startOfDay()->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @param  array<string, array{total: int, success: int}>  $daily
     * @param  array<int, string>  $dayKeys
     * @return array<int, float|null>
     */
    private function buildDailyUptimePoints(array $daily, array $dayKeys): array
    {
        return collect($dayKeys)->map(function (string $dayKey) use ($daily) {
            if (! isset($daily[$dayKey]) || $daily[$dayKey]['total'] === 0) {
                return null;
            }

            return round(($daily[$dayKey]['success'] / $daily[$dayKey]['total']) * 100, 2);
        })->all();
    }

    /**
     * Daily request counts for the 30-day activity sparkline (0 = no traffic that day).
     *
     * @param  array<string, array{total: int, success: int}>  $daily
     * @param  array<int, string>  $dayKeys
     * @return array<int, int>
     */
    private function buildDailyUsagePoints(array $daily, array $dayKeys): array
    {
        return collect($dayKeys)->map(function (string $dayKey) use ($daily) {
            return (int) ($daily[$dayKey]['total'] ?? 0);
        })->all();
    }

    /**
     * @param  array<string, array{total: int, success: int}>  $daily
     * @param  array<int, string>  $dayKeys
     * @return array<string, float|int|null>
     */
    private function buildDailyUptimeStats(array $daily, array $dayKeys): array
    {
        $uptimePoints = $this->buildDailyUptimePoints($daily, $dayKeys);
        $valid = collect($uptimePoints)->filter(fn ($value) => $value !== null)->values();

        if ($valid->isEmpty()) {
            return [
                'avg' => null,
                'min' => null,
                'max' => null,
                'days_with_traffic' => 0,
            ];
        }

        return [
            'avg' => round((float) $valid->avg(), 2),
            'min' => round((float) $valid->min(), 2),
            'max' => round((float) $valid->max(), 2),
            'days_with_traffic' => $valid->count(),
        ];
    }
}
