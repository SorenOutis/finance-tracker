<?php

namespace App\Providers;

use App\Services\Admin\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->hardenProduction();
        $this->configureTrustedProxies();
        $this->configureDefaults();

        // Keep a lightweight last-login timestamp for admin analytics.
        Event::listen(Login::class, function (Login $event): void {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

            if (method_exists($event->user, 'hasAnyRole') && $event->user->hasAnyRole([
                'super_admin', 'platform_admin', 'user_manager', 'support_agent',
                'finance_manager', 'ai_operations', 'auditor',
            ])) {
                AuditLogger::log('admin.login', $event->user, ['guard' => $event->guard]);
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if (method_exists($event->user, 'hasAnyRole') && $event->user->hasAnyRole([
                'super_admin', 'platform_admin', 'user_manager', 'support_agent',
                'finance_manager', 'ai_operations', 'auditor',
            ])) {
                AuditLogger::log('admin.logout', $event->user, ['guard' => $event->guard]);
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            AuditLogger::log(
                'admin.login_failed',
                null,
                ['email' => $event->user?->email ?? $event->credentials['email'] ?? null, 'guard' => $event->guard],
                'warning',
            );
        });
    }

    /**
     * Force safe production defaults regardless of environment file values.
     */
    public function hardenProduction(): void
    {
        if (! $this->app->isProduction()) {
            return;
        }

        config([
            'app.debug' => false,
            'session.secure' => true,
        ]);

        URL::forceScheme('https');
    }

    /**
     * Trust the configured load balancers or reverse proxies.
     *
     * Reads from config so the value survives config caching.
     */
    protected function configureTrustedProxies(): void
    {
        $trustedProxies = config('app.trusted_proxies');

        if (filled($trustedProxies)) {
            TrustProxies::at($trustedProxies);
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
