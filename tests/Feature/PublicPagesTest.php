<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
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
                ->where('prices.pro.monthly', null)
                ->where('prices.pro.yearly', null)
                ->where('prices.enterprise.monthly', null)
                ->where('prices.enterprise.yearly', null)
            );
    }

    public function test_pricing_page_uses_prices_from_admin_plans(): void
    {
        foreach ([
            ['slug' => 'pro-monthly', 'name' => 'Pro Monthly', 'price' => 3.50, 'billing_interval' => 'monthly'],
            ['slug' => 'pro-yearly', 'name' => 'Pro Yearly', 'price' => 15, 'billing_interval' => 'yearly'],
            ['slug' => 'enterprise-monthly', 'name' => 'Enterprise Monthly', 'price' => 7, 'billing_interval' => 'monthly'],
            ['slug' => 'enterprise-yearly', 'name' => 'Enterprise Yearly', 'price' => 28, 'billing_interval' => 'yearly'],
        ] as $plan) {
            SubscriptionPlan::query()->create([
                ...$plan,
                'description' => null,
                'features' => [],
                'usage_limits' => [],
                'is_active' => true,
                'polar_product_id' => null,
            ]);
        }

        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('prices.pro.monthly', 3.5)
                ->where('prices.pro.yearly', 15)
                ->where('prices.enterprise.monthly', 7)
                ->where('prices.enterprise.yearly', 28)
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
