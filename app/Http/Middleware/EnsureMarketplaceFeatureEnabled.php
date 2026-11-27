<?php

namespace App\Http\Middleware;

use App\Services\MarketplaceFeatureService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMarketplaceFeatureEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(MarketplaceFeatureService::class)->allowsPath($request->path()), 404);

        return $next($request);
    }
}
