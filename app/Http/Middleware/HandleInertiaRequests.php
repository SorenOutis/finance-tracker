<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Branding\LogoService;
use App\Services\Finance\CurrencyService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $currency = $request->user()
            ? app(CurrencyService::class)->meta($request->user()->base_currency ?? 'PHP')
            : app(CurrencyService::class)->meta('PHP');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brandLogo' => fn (): string => app(LogoService::class)->url(),
            'appUrl' => config('app.url'),
            'currency' => [
                'code' => $currency['code'],
                'symbol' => $currency['symbol'],
                'decimals' => $currency['decimals'],
            ],
            'auth' => [
                'user' => $request->user(),
                'subscription' => fn (): ?array => $this->activeSubscriptionPayload($request->user()),
                'security' => $request->user() ? [
                    'isVerified' => $request->user()->hasVerifiedEmail(),
                    'isOnboarded' => $request->user()->is_onboarded,
                    'mustResetPassword' => $request->user()->must_reset_password,
                    'hasTransactionPin' => $request->user()->pin !== null,
                    'hasTwoFactorAuthentication' => $request->user()->two_factor_confirmed_at !== null,
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'onboarding_completed' => fn () => (bool) $request->session()->get('onboarding_completed', false),
            ],
        ];
    }

    /**
     * @return array{planName: string, tier: string, isTrial: bool}|null
     */
    private function activeSubscriptionPayload(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        $subscription = $user->activeSubscription();
        if (! $subscription) {
            return null;
        }

        $subscription->loadMissing('plan');
        $planName = $subscription->plan?->name ?? 'Pro';
        $planSlug = strtolower((string) ($subscription->plan?->slug ?? ''));
        $tier = str_contains($planSlug, 'enterprise') || str_contains(strtolower($planName), 'enterprise')
            ? 'enterprise'
            : 'pro';

        return [
            'planName' => $planName,
            'tier' => $tier,
            'isTrial' => $subscription->status === 'trialing',
        ];
    }
}
