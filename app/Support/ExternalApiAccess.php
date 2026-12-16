<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * External API grants: admin-checked route keys in API Monitoring.
 *
 * Monitoring metrics keep the previous “unset means all API-like routes” behavior.
 * Resource APIs such as File Storage CRUD require an explicit admin grant.
 */
final class ExternalApiAccess
{
    public const SETTING_KEY = 'external_api_allowed_route_keys';

    public const FILE_STORAGE_URI_PREFIX = 'api/file-storage';

    /**
     * @return array<int, string>
     */
    public static function storedAllowedRouteKeys(): array
    {
        $stored = Setting::get(self::SETTING_KEY, []);

        if (! is_array($stored)) {
            return [];
        }

        return array_values(array_filter($stored, fn ($item) => is_string($item) && trim($item) !== ''));
    }

    public static function isAllowedListConfigured(): bool
    {
        return Setting::query()->where('key', self::SETTING_KEY)->exists();
    }

    /**
     * Route keys exposed in GET /api/monitoring/endpoints.
     *
     * @return array<int, string>
     */
    public static function monitoringAllowedRouteKeys(): array
    {
        if (! self::isAllowedListConfigured()) {
            return self::discoverApiLikeRouteKeys();
        }

        return self::storedAllowedRouteKeys();
    }

    public static function requestRouteKey(Request $request): ?string
    {
        $route = $request->route();
        if (! $route) {
            return null;
        }

        $uri = trim((string) $route->uri(), '/');
        $method = strtoupper($request->method());
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        return $method.' '.$uri;
    }

    public static function isGrantControlledUri(string $uri): bool
    {
        $uri = trim($uri, '/');

        return $uri === self::FILE_STORAGE_URI_PREFIX
            || str_starts_with($uri, self::FILE_STORAGE_URI_PREFIX.'/');
    }

    public static function isResourceRouteGranted(Request $request): bool
    {
        $routeKey = self::requestRouteKey($request);
        if ($routeKey === null) {
            return false;
        }

        if (! self::isAllowedListConfigured()) {
            return false;
        }

        return in_array($routeKey, self::storedAllowedRouteKeys(), true);
    }

    public static function isFileStorageRouteKey(string $routeKey): bool
    {
        $parts = explode(' ', $routeKey, 2);
        $uri = $parts[1] ?? $routeKey;

        return self::isGrantControlledUri($uri);
    }

    /**
     * @return array<int, string>
     */
    public static function discoverApiLikeRouteKeys(): array
    {
        $keys = [];

        foreach (Route::getRoutes() as $route) {
            $uri = trim((string) $route->uri(), '/');
            $name = $route->getName();
            $methods = array_values(array_diff($route->methods() ?? [], ['HEAD', 'OPTIONS']));
            if ($methods === []) {
                $methods = ['GET'];
            }

            foreach ($methods as $method) {
                $method = strtoupper((string) $method);
                if (! self::isExportableRoute($uri, $name, $method)) {
                    continue;
                }

                $keys[] = $method.' '.$uri;
            }
        }

        return array_values(array_unique($keys));
    }

    public static function isExportableRoute(string $uri, ?string $name, string $method): bool
    {
        if (in_array($uri, ['monitoring/endpoints', 'monitoring/ping'], true)) {
            return false;
        }

        if (Str::startsWith($uri, ['_debugbar', '_ignition', 'livewire', 'sanctum/csrf-cookie', 'admin/system/api-monitoring'])) {
            return false;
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
}
