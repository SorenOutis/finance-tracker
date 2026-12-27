<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\EnvelopeSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LocalLoginController extends Controller
{
    /**
     * Sign in as the seeded local test user, bypassing Google sign-in.
     */
    public function login(): RedirectResponse
    {
        $this->ensureLocalEnvironment();

        $user = User::query()->where('email', 'test@example.com')->first();

        if (! $user) {
            $user = User::forceCreate($this->newUserAttributes(
                name: 'Test User',
                email: 'test@example.com',
            ));

            CategorySeeder::runForUser($user->id);
            EnvelopeSeeder::runForUser($user->id);
        }

        return $this->signIn($user);
    }

    /**
     * Create and sign in a fresh local user, bypassing Google sign-in.
     *
     * The user starts not onboarded, so the chat onboarding flow runs just
     * like it does for a new Google account.
     */
    public function register(): RedirectResponse
    {
        $this->ensureLocalEnvironment();

        $user = User::forceCreate($this->newUserAttributes(
            name: 'Local User',
            email: 'local-'.Str::lower(Str::random(8)).'@example.com',
            onboarded: false,
        ));

        return $this->signIn($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function newUserAttributes(string $name, string $email, bool $onboarded = true): array
    {
        return [
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Str::password(64),
            'terms_accepted_at' => now(),
            'terms_version' => config('auth.terms_version'),
            'must_reset_password' => false,
            'is_onboarded' => $onboarded,
        ];
    }

    private function signIn(User $user): RedirectResponse
    {
        Auth::login($user, remember: true);

        request()->session()->regenerate();

        return redirect()->intended(
            $user->is_onboarded ? route('dashboard') : route('onboarding.show'),
        );
    }

    private function ensureLocalEnvironment(): void
    {
        abort_unless(app()->environment('local'), 404);
    }
}
