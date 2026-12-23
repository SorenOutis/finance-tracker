<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the browser timezone and applies it as the user's local timezone for
 * date-based calculations such as payday counts.
 */
class UseUserTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        $timezone = (string) ($request->header('X-User-Timezone') ?: $request->cookie('user_timezone') ?: '');

        if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            config(['app.user_timezone' => $timezone]);
        }

        return $next($request);
    }
}
