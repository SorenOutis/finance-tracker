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
                ->where('currency.code', 'USD')
                ->where('currency.symbol', '$')
                ->where('tiers.pro.name', 'Pro')
                ->where('tiers.pro.description', 'Full control over your finances.')
                ->where('tiers.pro.trialText', '14-day free trial')
                ->where('tiers.pro.trialDays', 14)
                ->where('tiers.enterprise.name', 'Enterprise')
                ->where('tiers.enterprise.description', 'For teams & businesses.')
                ->where('tiers.enterprise.trialText', '')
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

    public function test_pricing_page_uses_admin_plan_content(): void
    {
        foreach ([
            [
                'slug' => 'pro-monthly',
                'name' => 'Pro Plus Monthly',
                'description' => 'Everything for power users. Billed monthly.',
                'price' => 4,
                'billing_interval' => 'monthly',
                'features' => ['Unlimited transactions', 'Power reports'],
                'trial_text' => '30-day free trial',
                'trial_days' => 30,
            ],
            [
                'slug' => 'pro-yearly',
                'name' => 'Pro Plus Yearly',
                'description' => 'Everything for power users. Billed yearly.',
                'price' => 16,
                'billing_interval' => 'yearly',
                'features' => ['Unlimited transactions', 'Power reports'],
                'trial_text' => '30-day free trial',
            ],
            [
                'slug' => 'enterprise-monthly',
                'name' => 'Enterprise Team Monthly',
                'description' => 'For growing teams. Billed monthly.',
                'price' => 9,
                'billing_interval' => 'monthly',
                'features' => ['Unlimited members', 'SSO'],
                'trial_text' => null,
            ],
            [
                'slug' => 'enterprise-yearly',
                'name' => 'Enterprise Team Yearly',
                'description' => 'For growing teams. Billed yearly.',
                'price' => 36,
                'billing_interval' => 'yearly',
                'features' => ['Unlimited members', 'SSO'],
                'trial_text' => null,
            ],
        ] as $plan) {
            SubscriptionPlan::query()->create([
                ...$plan,
                'usage_limits' => [],
                'is_active' => true,
                'polar_product_id' => null,
            ]);
        }

        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('tiers.pro.name', 'Pro Plus')
                ->where('tiers.pro.description', 'Everything for power users.')
                ->where('tiers.pro.features', ['Unlimited transactions', 'Power reports'])
                ->where('tiers.pro.trialText', '30-day free trial')
                ->where('tiers.pro.trialDays', 30)
                ->where('tiers.enterprise.name', 'Enterprise Team')
                ->where('tiers.enterprise.description', 'For growing teams.')
                ->where('tiers.enterprise.features', ['Unlimited members', 'SSO'])
                ->where('tiers.enterprise.trialText', '')
            );
    }

    public function test_pricing_page_hides_trial_text_and_features_when_admin_clears_them(): void
    {
        SubscriptionPlan::query()->create([
            'slug' => 'pro-monthly',
            'name' => 'Pro Monthly',
            'description' => 'Simple plan.',
            'price' => 2,
            'billing_interval' => 'monthly',
            'features' => [],
            'usage_limits' => [],
            'trial_text' => null,
            'is_active' => true,
            'polar_product_id' => null,
        ]);

        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('tiers.pro.name', 'Pro')
                ->where('tiers.pro.description', 'Simple plan.')
                ->where('tiers.pro.features', [])
                ->where('tiers.pro.trialText', '')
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
