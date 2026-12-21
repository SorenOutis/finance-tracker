<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class SocialAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_google_user_is_created_and_sent_to_onboarding(): void
    {
        $this->fakeSocialiteUser('google', $this->googleUser());

        $response = $this->get(route('social.callback', ['provider' => 'google']));

        $user = User::query()->where('email', 'google@example.com')->firstOrFail();

        $response->assertRedirect(route('onboarding.show'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse($user->is_onboarded);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_id' => 'google-123',
        ]);
    }

    public function test_existing_user_is_linked_and_signed_in(): void
    {
        $user = User::factory()->create([
            'email' => 'google@example.com',
            'is_onboarded' => true,
        ]);

        $this->fakeSocialiteUser('google', $this->googleUser());

        $this->get(route('social.callback', ['provider' => 'google']))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_id' => 'google-123',
        ]);
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        $this->fakeSocialiteUser('google', $this->googleUser(emailVerified: false));

        $this->get(route('social.callback', ['provider' => 'google']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_github_user_is_created_and_signed_in(): void
    {
        $this->fakeSocialiteUser('github', $this->githubUser());

        $response = $this->get(route('social.callback', ['provider' => 'github']));

        $user = User::query()->where('email', 'octocat@example.com')->firstOrFail();

        $response->assertRedirect(route('onboarding.show'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_id' => 'github-456',
        ]);
        $this->assertSame(1, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_existing_social_account_is_reused(): void
    {
        $user = User::factory()->create(['is_onboarded' => true]);
        $user->socialAccounts()->create([
            'provider' => 'github',
            'provider_id' => 'github-456',
        ]);

        $this->fakeSocialiteUser('github', $this->githubUser());

        $this->get(route('social.callback', ['provider' => 'github']))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_unsupported_provider_returns_not_found(): void
    {
        $this->get('/auth/facebook/callback')->assertNotFound();
        $this->get('/auth/facebook/redirect')->assertNotFound();
    }

    public function test_register_page_is_gone(): void
    {
        $this->get('/register')->assertNotFound();
    }

    private function fakeSocialiteUser(string $providerName, SocialiteUser $user): void
    {
        $provider = Mockery::mock(Provider::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('user')->andReturn($user);
        });

        Socialite::shouldReceive('driver')->with($providerName)->andReturn($provider);
    }

    private function googleUser(bool $emailVerified = true): SocialiteUser
    {
        return (new SocialiteUser)->map([
            'id' => 'google-123',
            'name' => 'Google User',
            'email' => 'google@example.com',
        ])->setRaw([
            'sub' => 'google-123',
            'name' => 'Google User',
            'email' => 'google@example.com',
            'email_verified' => $emailVerified,
        ]);
    }

    private function githubUser(): SocialiteUser
    {
        return (new SocialiteUser)->map([
            'id' => 'github-456',
            'name' => 'GitHub User',
            'email' => 'octocat@example.com',
        ])->setRaw([
            'id' => 'github-456',
            'login' => 'octocat',
            'name' => 'GitHub User',
            'email' => 'octocat@example.com',
        ]);
    }
}
