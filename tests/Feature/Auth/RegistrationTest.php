<?php

namespace Tests\Feature\Auth;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get(route('register'))->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $password = $this->strongPassword();

        $response = $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'New.User@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('verification.notice', absolute: false));

        $user = User::query()->where('email', 'new.user@example.com')->firstOrFail();

        $this->assertSame('New User', $user->name);
        $this->assertFalse($user->is_onboarded);
        $this->assertFalse($user->must_reset_password);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('auth.terms_version'), $user->terms_version);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertSame(0, Account::where('user_id', $user->id)->count());

        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_registration_requires_terms_and_a_strong_password(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => '123456',
            'password_confirmation' => '123456',
        ]);

        $response->assertSessionHasErrors(['password', 'terms']);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_duplicate_email_addresses(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $password = $this->strongPassword();

        $response = $this->post(route('register.store'), [
            'name' => 'Another User',
            'email' => 'taken@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    private function strongPassword(): string
    {
        return 'Aa1!'.Str::random(12);
    }
}
