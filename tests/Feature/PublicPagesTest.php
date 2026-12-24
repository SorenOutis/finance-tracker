<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_pricing_page(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('auth.user', null)
            );
    }

    public function test_guests_see_the_privacy_policy_page(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PrivacyPolicy')
                ->where('auth.user', null)
            );
    }

    public function test_guests_see_the_terms_of_service_page(): void
    {
        $this->get(route('terms'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TermsOfService')
                ->where('auth.user', null)
            );
    }

    public function test_authenticated_users_still_see_public_pages(): void
    {
        $user = User::factory()->create();

        $pages = [
            'home' => 'Welcome',
            'pricing' => 'Pricing',
            'privacy' => 'PrivacyPolicy',
            'terms' => 'TermsOfService',
        ];

        foreach ($pages as $route => $component) {
            $this->actingAs($user)
                ->get(route($route))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('auth.user.id', $user->id)
                );
        }
    }
}
