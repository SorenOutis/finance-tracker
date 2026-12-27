<?php

namespace Tests\Feature\Settings;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Billing\StripeBillingService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeObject;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'is_onboarded' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function plan(array $overrides = []): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create(array_merge([
            'name' => 'Pro Monthly',
            'slug' => 'pro-monthly',
            'description' => 'Pro plan',
            'price' => 2.00,
            'billing_interval' => 'monthly',
            'features' => ['Unlimited transactions'],
            'is_active' => true,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function event(string $type, array $object): Event
    {
        return Event::constructFrom([
            'type' => $type,
            'data' => ['object' => $object],
        ]);
    }

    private function postWebhook(Event $event): TestResponse
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $this->mock(StripeBillingService::class, function (MockInterface $mock) use ($event): void {
            $mock->makePartial();
            $mock->shouldReceive('constructWebhookEvent')->once()->andReturn($event);
        });

        return $this->postJson('/webhooks/stripe', ['type' => $event->type], [
            'Stripe-Signature' => 'sig_test',
        ]);
    }

    public function test_guests_are_redirected_from_billing_pages(): void
    {
        $this->get(route('billing.index'))->assertRedirect(route('login'));
        $this->post(route('billing.checkout'), ['plan' => 'pro-monthly'])->assertRedirect(route('login'));
    }

    public function test_authenticated_user_sees_billing_page_with_active_plans(): void
    {
        $user = $this->user();
        $this->plan();
        $this->plan([
            'name' => 'Pro Yearly',
            'slug' => 'pro-yearly',
            'price' => 10.00,
            'billing_interval' => 'yearly',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('stripeEnabled', false)
                ->where('demoMode', true)
                ->has('plans', 2)
                ->where('plans.0.slug', 'pro-monthly')
                ->where('plans.0.priceLabel', '$2')
                ->where('plans.0.trialDays', 14)
                ->where('currentSubscription', null)
            );
    }

    public function test_checkout_redirects_to_stripe_when_configured(): void
    {
        config(['services.stripe.secret' => 'sk_test_123']);
        $user = $this->user();
        $plan = $this->plan();

        $this->mock(StripeBillingService::class, function (MockInterface $mock) use ($user, $plan): void {
            $mock->makePartial();
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('createCheckoutSession')
                ->once()
                ->withArgs(fn ($u, $p, $successUrl, $cancelUrl): bool => $u->is($user)
                    && $p->is($plan)
                    && str_contains($successUrl, '/settings/billing/checkout/success')
                    && str_contains($cancelUrl, '/settings/billing/checkout/cancel'))
                ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123']);
        });

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'pro-monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');
    }

    public function test_demo_checkout_activates_subscription_when_stripe_is_not_configured(): void
    {
        config(['services.stripe.secret' => null]);
        $user = $this->user();
        $plan = $this->plan();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'pro-monthly'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status');

        $subscription = UserSubscription::query()->firstOrFail();
        $this->assertSame($user->id, $subscription->user_id);
        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->stripe_subscription_id);
        $this->assertStringStartsWith('demo_', (string) $subscription->payment_provider_reference);
        $this->assertNotNull($subscription->renews_at);
    }

    public function test_demo_checkout_activates_lifetime_plan_without_renewal(): void
    {
        config(['services.stripe.secret' => null]);
        $user = $this->user();
        $plan = $this->plan([
            'name' => 'Lifetime',
            'slug' => 'lifetime',
            'price' => 25.00,
            'billing_interval' => 'lifetime',
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'lifetime'])
            ->assertRedirect(route('billing.index'));

        $subscription = UserSubscription::query()->where('subscription_plan_id', $plan->id)->firstOrFail();
        $this->assertNull($subscription->renews_at);
        $this->assertSame('active', $subscription->status);
    }

    public function test_checkout_is_refused_in_production_without_stripe_keys(): void
    {
        config(['services.stripe.secret' => null]);
        $user = $this->user();
        $this->plan();
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'pro-monthly'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_active_stripe_subscriber_is_sent_to_portal_instead_of_a_second_checkout(): void
    {
        config(['services.stripe.secret' => 'sk_test_123']);
        $user = $this->user();
        $plan = $this->plan();
        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'stripe_subscription_id' => 'sub_existing',
            'stripe_customer_id' => 'cus_existing',
        ]);

        $this->mock(StripeBillingService::class, function (MockInterface $mock): void {
            $mock->makePartial();
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldNotReceive('createCheckoutSession');
        });

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'pro-monthly'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');
    }

    public function test_checkout_rejects_an_unknown_plan(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'does-not-exist'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_webhook_activates_recurring_subscription_from_checkout_session(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $event = $this->event('checkout.session.completed', [
            'id' => 'cs_test_1',
            'mode' => 'subscription',
            'status' => 'complete',
            'payment_status' => 'paid',
            'subscription' => 'sub_123',
            'customer' => 'cus_123',
            'client_reference_id' => (string) $user->id,
            'metadata' => [
                'purpose' => 'subscription',
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => $plan->slug,
            ],
        ]);

        $this->postWebhook($event)
            ->assertOk()
            ->assertJson(['received' => true]);

        $subscription = UserSubscription::query()->firstOrFail();
        $this->assertSame($user->id, $subscription->user_id);
        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertSame('sub_123', $subscription->stripe_subscription_id);
        $this->assertSame('cus_123', $subscription->stripe_customer_id);
        $this->assertSame('cs_test_1', $subscription->stripe_checkout_session_id);
        $this->assertSame('sub_123', $subscription->payment_provider_reference);
        $this->assertNotNull($subscription->starts_at);
        $this->assertNotNull($subscription->renews_at);
    }

    public function test_webhook_marks_trial_subscription_as_trialing(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $event = $this->event('checkout.session.completed', [
            'id' => 'cs_trial_1',
            'mode' => 'subscription',
            'status' => 'complete',
            'payment_status' => 'no_payment_required',
            'subscription' => 'sub_trial_1',
            'customer' => 'cus_trial_1',
            'client_reference_id' => (string) $user->id,
            'metadata' => [
                'purpose' => 'subscription',
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
            ],
        ]);

        $this->postWebhook($event)->assertOk();

        $subscription = UserSubscription::query()->firstOrFail();
        $this->assertSame('trialing', $subscription->status);
        $this->assertTrue($subscription->renews_at->isFuture());
    }

    public function test_webhook_checkout_events_are_idempotent(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $event = $this->event('checkout.session.completed', [
            'id' => 'cs_repeat_1',
            'mode' => 'subscription',
            'status' => 'complete',
            'payment_status' => 'paid',
            'subscription' => 'sub_repeat_1',
            'customer' => 'cus_repeat_1',
            'client_reference_id' => (string) $user->id,
            'metadata' => [
                'purpose' => 'subscription',
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
            ],
        ]);

        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $this->mock(StripeBillingService::class, function (MockInterface $mock) use ($event): void {
            $mock->makePartial();
            $mock->shouldReceive('constructWebhookEvent')->twice()->andReturn($event);
        });

        $this->postJson('/webhooks/stripe', ['type' => $event->type], ['Stripe-Signature' => 'sig_test'])
            ->assertOk();
        $this->postJson('/webhooks/stripe', ['type' => $event->type], ['Stripe-Signature' => 'sig_test'])
            ->assertOk();

        $this->assertDatabaseCount('user_subscriptions', 1);
    }

    public function test_webhook_syncs_subscription_lifecycle(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $subscription = UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'stripe_subscription_id' => 'sub_123',
            'stripe_customer_id' => 'cus_123',
        ]);

        $updated = $this->event('customer.subscription.updated', [
            'id' => 'sub_123',
            'status' => 'trialing',
            'customer' => 'cus_123',
            'start_date' => 1_800_000_000,
            'current_period_end' => 1_802_592_000,
            'items' => [
                'data' => [[
                    'current_period_end' => 1_802_592_000,
                ]],
            ],
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
            ],
        ]);

        $this->postWebhook($updated)->assertOk();

        $subscription->refresh();
        $this->assertSame('trialing', $subscription->status);
        $this->assertSame(1_802_592_000, $subscription->renews_at?->timestamp);
        $this->assertNull($subscription->canceled_at);

        $deleted = $this->event('customer.subscription.deleted', [
            'id' => 'sub_123',
            'status' => 'canceled',
            'customer' => 'cus_123',
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
            ],
        ]);

        $this->postWebhook($deleted)->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->canceled_at);
    }

    public function test_webhook_marks_subscription_past_due_on_failed_invoice(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $subscription = UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'stripe_subscription_id' => 'sub_123',
        ]);

        $event = $this->event('invoice.payment_failed', [
            'id' => 'in_123',
            'subscription' => 'sub_123',
        ]);

        $this->postWebhook($event)->assertOk();

        $this->assertSame('past_due', $subscription->refresh()->status);
    }

    public function test_webhook_rejects_missing_or_invalid_signatures(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $this->postJson('/webhooks/stripe', ['type' => 'checkout.session.completed'])
            ->assertStatus(400)
            ->assertJson(['error' => 'Webhook not configured or missing signature.']);

        $this->mock(StripeBillingService::class, function (MockInterface $mock): void {
            $mock->makePartial();
            $mock->shouldReceive('constructWebhookEvent')
                ->once()
                ->andThrow(new SignatureVerificationException('Invalid signature'));
        });

        $this->postJson('/webhooks/stripe', ['type' => 'checkout.session.completed'], [
            'Stripe-Signature' => 'sig_bad',
        ])->assertStatus(400)->assertJson(['error' => 'Invalid signature.']);
    }

    public function test_checkout_success_verifies_and_activates_lifetime_subscription(): void
    {
        config(['services.stripe.secret' => 'sk_test_life']);
        $user = $this->user();
        $plan = $this->plan([
            'name' => 'Lifetime',
            'slug' => 'lifetime',
            'price' => 25.00,
            'billing_interval' => 'lifetime',
        ]);

        $session = StripeObject::constructFrom([
            'id' => 'cs_life_1',
            'mode' => 'payment',
            'status' => 'complete',
            'payment_status' => 'paid',
            'customer' => 'cus_life',
            'payment_intent' => 'pi_life_1',
            'client_reference_id' => (string) $user->id,
            'metadata' => [
                'purpose' => 'subscription',
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => $plan->slug,
            ],
        ]);

        $this->mock(StripeBillingService::class, function (MockInterface $mock) use ($session): void {
            $mock->makePartial();
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('retrieveCheckoutSession')
                ->once()
                ->with('cs_life_1')
                ->andReturn($session);
        });

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['session_id' => 'cs_life_1']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status');

        $subscription = UserSubscription::query()->firstOrFail();
        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->renews_at);
        $this->assertSame('pi_life_1', $subscription->payment_provider_reference);
        $this->assertSame('cus_life', $subscription->stripe_customer_id);
        $this->assertSame('cs_life_1', $subscription->stripe_checkout_session_id);
        $this->assertNull($subscription->stripe_subscription_id);
    }

    public function test_checkout_success_rejects_a_session_owned_by_another_user(): void
    {
        config(['services.stripe.secret' => 'sk_test_life']);
        $owner = $this->user();
        $attacker = $this->user();
        $plan = $this->plan([
            'name' => 'Lifetime',
            'slug' => 'lifetime',
            'price' => 25.00,
            'billing_interval' => 'lifetime',
        ]);

        $session = StripeObject::constructFrom([
            'id' => 'cs_other_1',
            'mode' => 'payment',
            'status' => 'complete',
            'payment_status' => 'paid',
            'customer' => 'cus_owner',
            'payment_intent' => 'pi_other_1',
            'client_reference_id' => (string) $owner->id,
            'metadata' => [
                'user_id' => (string) $owner->id,
                'plan_id' => (string) $plan->id,
            ],
        ]);

        $this->mock(StripeBillingService::class, function (MockInterface $mock) use ($session): void {
            $mock->makePartial();
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('retrieveCheckoutSession')->once()->andReturn($session);
        });

        $this->actingAs($attacker)
            ->get(route('billing.checkout.success', ['session_id' => 'cs_other_1']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_portal_redirects_to_stripe_billing_portal(): void
    {
        config(['services.stripe.secret' => 'sk_test_portal']);
        $user = $this->user();
        $plan = $this->plan();
        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'stripe_subscription_id' => 'sub_portal',
            'stripe_customer_id' => 'cus_portal',
        ]);

        $this->mock(StripeBillingService::class, function (MockInterface $mock): void {
            $mock->makePartial();
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('createBillingPortalSession')
                ->once()
                ->withArgs(fn (string $customerId, string $returnUrl): bool => $customerId === 'cus_portal'
                    && str_contains($returnUrl, '/settings/billing'))
                ->andReturn('https://billing.stripe.com/session/test_portal');
        });

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect('https://billing.stripe.com/session/test_portal');
    }

    public function test_demo_subscription_can_be_canceled_locally_but_stripe_subscription_cannot(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        $demo = UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'payment_provider_reference' => 'demo_abc123',
        ]);

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status');

        $this->assertSame('canceled', $demo->refresh()->status);
        $this->assertNotNull($demo->canceled_at);

        $stripe = UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'stripe_subscription_id' => 'sub_keep',
        ]);

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');

        $this->assertSame('active', $stripe->refresh()->status);
    }
}
