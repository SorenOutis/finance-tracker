<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class SocialAuthenticationController extends Controller
{
    /**
     * Start the OAuth redirect for a supported provider.
     */
    public function redirect(Request $request, string $provider): SymfonyRedirectResponse
    {
        $driver = Socialite::driver($provider);

        if ($provider === 'google') {
            $driver->scopes(['openid', 'email', 'profile']);
        } elseif ($provider === 'github') {
            $driver->scopes(['read:user', 'user:email']);
        }

        return $driver->redirect();
    }

    /**
     * Sign in or create the account after the provider callback.
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('login')->withErrors([
                'social' => 'Sign-in could not be completed. Please try again.',
            ]);
        }

        $email = Str::lower((string) $socialUser->getEmail());
        $providerId = (string) $socialUser->getId();
        $name = trim((string) $socialUser->getName()) ?: Str::before($email, '@');

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('login')->withErrors([
                'social' => 'Your account must share a verified email address.',
            ]);
        }

        if ($provider === 'google') {
            $emailIsVerified = filter_var(
                data_get($socialUser->user, 'email_verified', false),
                FILTER_VALIDATE_BOOL,
            );

            if (! $emailIsVerified) {
                return redirect()->route('login')->withErrors([
                    'social' => 'Google must provide a verified email address.',
                ]);
            }
        }

        $user = DB::transaction(function () use ($email, $name, $provider, $providerId): User {
            $socialAccount = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_id', $providerId)
                ->first();

            if ($socialAccount) {
                return $socialAccount->user;
            }

            $user = User::query()->where('email', $email)->first();

            if (! $user) {
                $user = User::forceCreate([
                    'name' => $name,
                    'email' => $email,
                    'email_verified_at' => now(),
                    'password' => Str::password(64),
                    'terms_accepted_at' => now(),
                    'terms_version' => config('auth.terms_version'),
                    'must_reset_password' => false,
                    'is_onboarded' => false,
                ]);
            } else {
                $user->forceFill([
                    'email_verified_at' => $user->email_verified_at ?: now(),
                    'must_reset_password' => false,
                ])->save();
            }

            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_id' => $providerId,
            ]);

            return $user;
        });

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(
            $user->is_onboarded ? route('dashboard') : route('onboarding.show'),
        );
    }
}
