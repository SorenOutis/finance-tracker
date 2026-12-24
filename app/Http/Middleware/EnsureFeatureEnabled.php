<?php

namespace App\Http\Middleware;

use App\Services\Admin\FeatureFlagService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend enforcement for feature flags - hides nothing by itself, it blocks
 * the route when an administrator disables the feature.
 */
class EnsureFeatureEnabled
{
    public function __construct(private readonly FeatureFlagService $flags) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! $this->flags->enabled($feature)) {
            abort(404);
        }

        return $next($request);
    }
}
