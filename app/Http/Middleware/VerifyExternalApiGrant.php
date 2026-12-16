<?php

namespace App\Http\Middleware;

use App\Support\ExternalApiAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerifyExternalApiGrant
{
    public function handle(Request $request, Closure $next): mixed
    {
        $uri = trim((string) optional($request->route())->uri(), '/');

        if (! ExternalApiAccess::isGrantControlledUri($uri)) {
            return $next($request);
        }

        if (ExternalApiAccess::isResourceRouteGranted($request)) {
            return $next($request);
        }

        return new JsonResponse([
            'message' => 'This API is not granted for external access. In Admin → API Monitoring, enable External API Access, check the File Storage endpoints under Allowed APIs, then save.',
            'code' => 'API_ACCESS_NOT_GRANTED',
        ], 403);
    }
}
