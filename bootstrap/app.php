<?php

use App\Http\Middleware\EnsureAccountIsNotSuspended;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureOnboardingIsComplete;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseUserTimezone;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'onboarded' => EnsureOnboardingIsComplete::class,
            'feature' => EnsureFeatureEnabled::class,
        ]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'user_timezone']);

        $middleware->append(SecurityHeaders::class);

        $middleware->validateCsrfTokens(except: [
            'webhooks/stripe',
        ]);

        $middleware->web(append: [
            UseUserTimezone::class,
            HandleAppearance::class,
            EnsureAccountIsNotSuspended::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
