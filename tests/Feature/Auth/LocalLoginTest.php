<?php

namespace Tests\Feature\Auth;

use App\Models\Category;
use App\Models\Envelope;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_login_is_blocked_outside_the_local_environment(): void
    {
        $this->post('/local/login')->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_local_register_is_blocked_outside_the_local_environment(): void
    {
        $this->post('/local/register')->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_local_login_signs_in_the_test_user_in_the_local_environment(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app->detectEnvironment(fn (): string => 'local');

        $response = $this->post('/local/login');

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }

    public function test_local_register_creates_a_new_user_and_sends_them_to_onboarding(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app->detectEnvironment(fn (): string => 'local');

        $response = $this->post('/local/register');

        $response->assertRedirect(route('onboarding.show'));
        $this->assertAuthenticated();
        $this->assertSame(1, User::count());

        $user = User::firstOrFail();

        $this->assertStringStartsWith('local-', $user->email);
        $this->assertFalse($user->is_onboarded);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(0, Category::where('user_id', $user->id)->count());
        $this->assertSame(0, Envelope::where('user_id', $user->id)->count());
    }

    public function test_local_register_user_can_complete_the_chat_onboarding(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->post('/local/register')->assertRedirect(route('onboarding.show'));

        $response = $this->post('/onboarding', [
            'account_name' => 'Main Wallet',
            'account_type' => 'cash',
            'initial_balance' => '1000',
            'currency' => 'PHP',
            'monthly_income' => '45000',
            'monthly_budget' => '20000',
        ]);

        $response->assertRedirect(route('dashboard'));

        $user = User::firstOrFail();

        $this->assertTrue($user->is_onboarded);
        $this->assertSame('PHP', $user->base_currency);
        $this->assertDatabaseHas('accounts', ['user_id' => $user->id, 'name' => 'Main Wallet']);
        $this->assertGreaterThan(0, Category::where('user_id', $user->id)->count());
    }
}
