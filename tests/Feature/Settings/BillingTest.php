<?php

namespace Tests\Feature\Settings;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.polar.access_token' => null,
            'services.polar.webhook_secret' => null,
            'services.polar.api_url' => 'https://api.polar.sh',
            'services.polar.currency' => 'usd',
        ]);
    }

    public function test_guest_is_redirected_from_billing_page(): void
    {
        $this->get(route('billing.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_view_billing_page(): void
    {
        $user = User::factory()->create();
        $this->plan();
        $this->plan([
            'slug' => 'pro-yearly',
            'name' => 'Pro Yearly',
            'price' => 10,
            'billing_interval' => 'yearly',
            'polar_product_id' => 'prod_pro_yearly',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('polarEnabled', false)
                ->where('demoMode', true)
                ->has('plans', 2));
    }

    public function test_demo_checkout_activates_local_subscription(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Demo subscription activated. Polar keys are not set in this environment.');

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
        ]);
    }

    public function test_checkout_rejects_unknown_or_free_plans(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'missing-plan'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'That plan is not available.');

        $free = $this->plan([
            'slug' => 'free',
            'name' => 'Free',
            'price' => 0,
            'polar_product_id' => null,
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $free->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'The free plan does not need a checkout.');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_checkout_is_disabled_in_production_without_polar_configuration(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Payments are not configured.');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_checkout_starts_polar_session_and_redirects(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/' => Http::response([
                'id' => 'chk_123',
                'url' => 'https://polar.sh/checkout/chk_123',
            ], 201),
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect('https://polar.sh/checkout/chk_123');

        Http::assertSent(function (ClientRequest $request) use ($user, $plan): bool {
            $successUrl = (string) ($request['success_url'] ?? '');

            return $request->url() === 'https://api.polar.sh/v1/checkouts/'
                && $request->method() === 'POST'
                && $request->hasHeader('Polar-Version', '2026-10')
                && $request->hasHeader('Authorization', 'Bearer polar_oat_test')
                && $request['products'] === [$plan->polar_product_id]
                && $request['prices'][$plan->polar_product_id][0]['amount_type'] === 'fixed'
                && $request['prices'][$plan->polar_product_id][0]['price_amount'] === 200
                && $request['prices'][$plan->polar_product_id][0]['price_currency'] === 'usd'
                && $request['external_customer_id'] === (string) $user->id
                && $request['customer_email'] === $user->email
                && $request['metadata']['user_id'] === (string) $user->id
                && $request['metadata']['plan_id'] === (string) $plan->id
                && $request['metadata']['plan_slug'] === $plan->slug
                && str_contains($successUrl, route('billing.checkout.success'))
                && str_contains($successUrl, 'checkout_id={CHECKOUT_ID}')
                && $request['return_url'] === route('billing.checkout.cancel');
        });
    }

    public function test_checkout_rejects_plan_without_polar_product(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $plan = $this->plan(['polar_product_id' => null]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'This plan is not set up for checkout yet.');

        Http::assertNothingSent();
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_active_polar_subscriber_cannot_start_another_checkout(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $plan = $this->plan();
        $this->subscription($user, $plan, ['polar_subscription_id' => 'sub_existing']);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'You already have an active subscription. Use Manage billing to change your plan.');

        Http::assertNothingSent();
    }

    public function test_success_rejects_checkout_owned_by_another_user(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $other = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/chk_other' => Http::response([
                'id' => 'chk_other',
                'status' => 'succeeded',
                'subscription_id' => 'sub_other',
                'external_customer_id' => (string) $other->id,
                'metadata' => ['user_id' => (string) $other->id, 'plan_id' => (string) $plan->id],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['checkout_id' => 'chk_other']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Could not verify the checkout session.');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_success_reports_unfinished_checkout(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/chk_pending' => Http::response([
                'id' => 'chk_pending',
                'status' => 'confirmed',
                'subscription_id' => null,
                'external_customer_id' => (string) $user->id,
                'metadata' => ['user_id' => (string) $user->id, 'plan_id' => (string) $plan->id],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['checkout_id' => 'chk_pending']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Your payment has not been completed yet.');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_success_syncs_subscription_from_polar(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/chk_123' => Http::response([
                'id' => 'chk_123',
                'status' => 'succeeded',
                'subscription_id' => 'sub_123',
                'external_customer_id' => (string) $user->id,
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan_id' => (string) $plan->id,
                    'plan_slug' => $plan->slug,
                ],
            ], 200),
            'https://api.polar.sh/v1/subscriptions/sub_123' => Http::response(
                $this->subscriptionPayload($user, $plan, ['status' => 'active']),
                200,
            ),
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['checkout_id' => 'chk_123']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Your subscription is active.');

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'polar_subscription_id' => 'sub_123',
            'polar_checkout_id' => 'chk_123',
            'payment_provider_reference' => 'sub_123',
        ]);
    }

    public function test_portal_redirects_to_polar_customer_portal(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();
        $this->subscription($user, $plan, ['polar_subscription_id' => 'sub_123']);

        Http::fake([
            'https://api.polar.sh/v1/customer-sessions/' => Http::response([
                'id' => 'cus_session_123',
                'customer_portal_url' => 'https://polar.sh/portal/abc',
            ], 201),
        ]);

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect('https://polar.sh/portal/abc');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.polar.sh/v1/customer-sessions/'
            && $request['external_customer_id'] === (string) $user->id
            && $request['return_url'] === route('billing.index'));
    }

    public function test_portal_requires_a_polar_subscription(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $plan = $this->plan();
        $this->subscription($user, $plan);

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Billing portal is not available for this subscription.');

        Http::assertNothingSent();
    }

    public function test_local_demo_subscription_can_be_canceled(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan();
        $subscription = $this->subscription($user, $plan);

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Subscription canceled.');

        $subscription->refresh();

        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->canceled_at);
    }

    public function test_polar_subscription_cannot_be_canceled_locally(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();
        $subscription = $this->subscription($user, $plan, ['polar_subscription_id' => 'sub_123']);

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Use Manage billing to cancel a Polar subscription.');

        $this->assertSame('active', $subscription->refresh()->status);
    }

    public function test_webhook_requires_configuration(): void
    {
        $this->sendWebhook($this->event('subscription.active', []))
            ->assertStatus(400);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook(
            $this->event('subscription.active', $this->subscriptionPayload($user, $plan)),
            'whsec_'.base64_encode('wrong-signing-key'),
        )->assertStatus(403);

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_webhook_activates_subscription_on_active_event(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook(
            $this->event('subscription.active', $this->subscriptionPayload($user, $plan)),
        )->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'polar_subscription_id' => 'sub_123',
            'polar_checkout_id' => 'chk_123',
            'payment_provider_reference' => 'sub_123',
        ]);

        $subscription = UserSubscription::query()->where('polar_subscription_id', 'sub_123')->firstOrFail();

        $this->assertNotNull($subscription->starts_at);
        $this->assertSame('2027-01-28', $subscription->renews_at?->format('Y-m-d'));
        $this->assertNull($subscription->canceled_at);
    }

    public function test_webhook_accepts_legacy_signature_scheme(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook(
            $this->event('subscription.active', $this->subscriptionPayload($user, $plan)),
            'whsec_'.base64_encode('test-signing-key'),
            true,
        )->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'polar_subscription_id' => 'sub_123',
            'status' => 'active',
        ]);
    }

    public function test_webhook_keeps_access_until_canceled_subscription_is_revoked(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $plan)))
            ->assertStatus(202);

        $this->sendWebhook($this->event('subscription.canceled', $this->subscriptionPayload($user, $plan, [
            'status' => 'active',
            'cancel_at_period_end' => true,
            'canceled_at' => '2026-12-28T10:00:00Z',
        ])))->assertStatus(202);

        $subscription = UserSubscription::query()->where('polar_subscription_id', 'sub_123')->firstOrFail();

        $this->assertSame('active', $subscription->status);
        $this->assertSame('2027-01-28', $subscription->canceled_at?->format('Y-m-d'));

        $this->sendWebhook($this->event('subscription.uncanceled', $this->subscriptionPayload($user, $plan)))->assertStatus(202);

        $subscription->refresh();

        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->canceled_at);

        $this->sendWebhook($this->event('subscription.revoked', $this->subscriptionPayload($user, $plan, [
            'status' => 'canceled',
            'cancel_at_period_end' => false,
            'canceled_at' => '2026-12-28T10:00:00Z',
            'ended_at' => '2027-01-28T00:00:00Z',
        ])))->assertStatus(202);

        $subscription->refresh();

        $this->assertSame('canceled', $subscription->status);
        $this->assertSame('2027-01-28', $subscription->canceled_at?->format('Y-m-d'));
    }

    public function test_webhook_maps_trialing_and_payment_problem_statuses(): void
    {
        $this->configurePolar();

        $trialUser = User::factory()->create();
        $pastDueUser = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.created', $this->subscriptionPayload($trialUser, $plan, [
            'id' => 'sub_trial',
            'status' => 'trialing',
            'checkout_id' => 'chk_trial',
        ])))->assertStatus(202);

        $this->sendWebhook($this->event('subscription.past_due', $this->subscriptionPayload($pastDueUser, $plan, [
            'id' => 'sub_past_due',
            'status' => 'past_due',
            'checkout_id' => 'chk_past_due',
        ])))->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $trialUser->id,
            'polar_subscription_id' => 'sub_trial',
            'status' => 'trialing',
        ]);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $pastDueUser->id,
            'polar_subscription_id' => 'sub_past_due',
            'status' => 'past_due',
        ]);
    }

    public function test_webhook_activates_local_subscription_from_paid_one_time_order(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan([
            'slug' => 'lifetime',
            'name' => 'Lifetime',
            'price' => 50,
            'billing_interval' => 'lifetime',
            'polar_product_id' => 'prod_lifetime',
        ]);

        $order = [
            'id' => 'ord_123',
            'status' => 'paid',
            'billing_reason' => 'purchase',
            'product_id' => 'prod_lifetime',
            'subscription_id' => null,
            'checkout_id' => 'chk_order',
            'created_at' => '2026-12-28T00:00:00Z',
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => $plan->slug,
            ],
            'customer' => ['external_id' => (string) $user->id],
        ];

        $this->sendWebhook($this->event('order.paid', $order))->assertStatus(202);
        $this->sendWebhook($this->event('order.paid', $order))->assertStatus(202);

        $this->assertSame(1, UserSubscription::query()->where('user_id', $user->id)->count());

        $subscription = UserSubscription::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame('active', $subscription->status);
        $this->assertSame('ord_123', $subscription->payment_provider_reference);
        $this->assertNull($subscription->polar_subscription_id);
        $this->assertNull($subscription->renews_at);
    }

    public function test_webhook_revokes_one_time_order_from_full_refund(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan([
            'slug' => 'lifetime',
            'name' => 'Lifetime',
            'price' => 50,
            'billing_interval' => 'lifetime',
            'polar_product_id' => 'prod_lifetime',
        ]);

        $order = [
            'id' => 'ord_refund',
            'status' => 'paid',
            'billing_reason' => 'purchase',
            'product_id' => 'prod_lifetime',
            'subscription_id' => null,
            'checkout_id' => 'chk_order_refund',
            'created_at' => '2026-12-28T00:00:00Z',
            'total_amount' => 5000,
            'refunded_amount' => 0,
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => $plan->slug,
            ],
            'customer' => ['external_id' => (string) $user->id],
        ];

        $this->sendWebhook($this->event('order.paid', $order))->assertStatus(202);
        $this->sendWebhook($this->event('order.refunded', [
            ...$order,
            'status' => 'refunded',
            'refunded_amount' => 5000,
            'metadata' => [],
        ]))->assertStatus(202);

        $subscription = UserSubscription::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->canceled_at);
    }

    public function test_webhook_revokes_subscription_from_refunded_order(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $plan)))->assertStatus(202);
        $this->sendWebhook($this->event('order.refunded', [
            'id' => 'ord_sub_refund',
            'status' => 'refunded',
            'subscription_id' => 'sub_123',
            'checkout_id' => 'chk_123',
            'total_amount' => 200,
            'refunded_amount' => 200,
            'metadata' => [],
        ]))->assertStatus(202);

        $subscription = UserSubscription::query()->where('polar_subscription_id', 'sub_123')->firstOrFail();

        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->canceled_at);
    }

    public function test_webhook_keeps_access_after_partial_refund(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $plan)))->assertStatus(202);
        $this->sendWebhook($this->event('order.refunded', [
            'id' => 'ord_partial_refund',
            'status' => 'paid',
            'subscription_id' => 'sub_123',
            'checkout_id' => 'chk_123',
            'total_amount' => 200,
            'refunded_amount' => 50,
            'metadata' => [],
        ]))->assertStatus(202);

        $subscription = UserSubscription::query()->where('polar_subscription_id', 'sub_123')->firstOrFail();

        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->canceled_at);
    }

    public function test_a_refunded_subscription_loses_access_on_the_billing_page(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $plan)))->assertStatus(202);
        $this->sendWebhook($this->event('order.refunded', [
            'id' => 'ord_refunded',
            'status' => 'refunded',
            'subscription_id' => 'sub_123',
            'checkout_id' => 'chk_123',
            'total_amount' => 200,
            'refunded_amount' => 200,
            'metadata' => [],
        ]))->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'polar_subscription_id' => 'sub_123',
            'status' => 'canceled',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('currentSubscription.isActive', false)
                ->where('currentSubscription.status', 'canceled')
                ->where('currentSubscription.canManagePortal', false)
                ->where('currentSubscription.canCancelLocal', false)
                ->where('plans.0.isCurrent', false)
                ->has('plans', 1));

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Billing portal is not available for this subscription.');

        config(['services.polar.access_token' => null]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Demo subscription activated. Polar keys are not set in this environment.');

        $this->assertSame(1, UserSubscription::query()->where('user_id', $user->id)->where('polar_subscription_id', 'sub_123')->count());

        $this->assertSame($plan->id, $user->activeSubscription()?->subscription_plan_id);
        $this->assertSame('active', $user->activeSubscription()?->status);
    }

    public function test_a_past_due_subscription_still_grants_access(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.past_due', $this->subscriptionPayload($user, $plan, [
            'id' => 'sub_past_due',
            'status' => 'past_due',
            'checkout_id' => 'chk_past_due',
        ])))->assertStatus(202);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentSubscription.isActive', true)
                ->where('currentSubscription.canManagePortal', true));

        $subscription = UserSubscription::query()->where('polar_subscription_id', 'sub_past_due')->firstOrFail();

        $this->assertSame('past_due', $subscription->status);
    }

    public function test_webhook_marks_the_old_subscription_canceled_on_a_past_due_event(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $oldPlan = $this->plan();
        $newPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
        ]);

        $old = $this->subscription($user, $oldPlan, [
            'polar_subscription_id' => 'sub_old',
            'payment_provider_reference' => 'sub_old',
        ]);

        $this->sendWebhook($this->event('subscription.past_due', $this->subscriptionPayload($user, $newPlan, [
            'id' => 'sub_new',
            'status' => 'past_due',
            'checkout_id' => 'chk_new',
            'product_id' => $newPlan->polar_product_id,
        ])))->assertStatus(202);

        $this->assertSame('canceled', $old->refresh()->status);
        $this->assertNotNull($old->canceled_at);

        $this->assertSame('sub_old', $old->polar_subscription_id);
        $this->assertSame('sub_new', $old->user()->first()->activeSubscription()?->polar_subscription_id);
        $this->assertSame('past_due', $old->user()->first()->activeSubscription()?->status);
    }

    public function test_webhook_sync_keeps_one_active_subscription_per_user(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $oldPlan = $this->plan();
        $newPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
        ]);

        $old = $this->subscription($user, $oldPlan, [
            'polar_subscription_id' => 'sub_old',
            'payment_provider_reference' => 'sub_old',
        ]);

        $payload = $this->subscriptionPayload($user, $newPlan, [
            'id' => 'sub_new',
            'checkout_id' => 'chk_new',
            'product_id' => $newPlan->polar_product_id,
        ]);

        $this->sendWebhook($this->event('subscription.active', $payload))->assertStatus(202);
        $this->sendWebhook($this->event('subscription.updated', $payload))->assertStatus(202);

        $this->assertSame('canceled', $old->refresh()->status);
        $this->assertNotNull($old->canceled_at);
        $this->assertSame('sub_new', $user->activeSubscription()?->polar_subscription_id);
        $this->assertSame('active', $user->activeSubscription()?->status);
    }

    public function test_webhook_sync_is_idempotent(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();
        $payload = $this->subscriptionPayload($user, $plan);

        $this->sendWebhook($this->event('subscription.active', $payload))->assertStatus(202);
        $this->sendWebhook($this->event('subscription.updated', $payload))->assertStatus(202);

        $this->assertSame(1, UserSubscription::query()->where('polar_subscription_id', 'sub_123')->count());
    }

    public function test_webhook_replaces_other_active_subscriptions(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $oldPlan = $this->plan();
        $newPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
        ]);

        $old = $this->subscription($user, $oldPlan, ['polar_subscription_id' => 'sub_old', 'payment_provider_reference' => 'sub_old']);

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $newPlan, [
            'id' => 'sub_new',
            'checkout_id' => 'chk_new',
            'product_id' => $newPlan->polar_product_id,
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $newPlan->id,
                'plan_slug' => $newPlan->slug,
            ],
        ])))->assertStatus(202);

        $this->assertSame('canceled', $old->refresh()->status);
        $this->assertNotNull($old->canceled_at);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $newPlan->id,
            'status' => 'active',
            'polar_subscription_id' => 'sub_new',
        ]);
    }

    public function test_success_syncs_subscription_when_checkout_has_no_subscription_id(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/chk_cardless' => Http::response([
                'id' => 'chk_cardless',
                'status' => 'succeeded',
                'subscription_id' => null,
                'customer_id' => 'cus_cardless',
                'external_customer_id' => (string) $user->id,
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan_id' => (string) $plan->id,
                    'plan_slug' => $plan->slug,
                ],
            ], 200),
            'https://api.polar.sh/v1/subscriptions/?*' => Http::response([
                'items' => [
                    $this->subscriptionPayload($user, $plan, [
                        'id' => 'sub_cardless',
                        'status' => 'trialing',
                        'checkout_id' => 'chk_cardless',
                        'customer_id' => 'cus_cardless',
                    ]),
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['checkout_id' => 'chk_cardless']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Your subscription is active.');

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'trialing',
            'polar_subscription_id' => 'sub_cardless',
            'polar_checkout_id' => 'chk_cardless',
            'payment_provider_reference' => 'sub_cardless',
        ]);
    }

    public function test_success_does_not_sync_an_unrelated_subscription(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $other = User::factory()->create();
        $plan = $this->plan();

        Http::fake([
            'https://api.polar.sh/v1/checkouts/chk_cardless' => Http::response([
                'id' => 'chk_cardless',
                'status' => 'succeeded',
                'subscription_id' => null,
                'customer_id' => 'cus_cardless',
                'external_customer_id' => (string) $user->id,
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan_id' => (string) $plan->id,
                ],
            ], 200),
            'https://api.polar.sh/v1/subscriptions/?*' => Http::response([
                'items' => [
                    $this->subscriptionPayload($other, $plan, [
                        'id' => 'sub_other',
                        'status' => 'active',
                        'checkout_id' => 'chk_someone_else',
                        'customer_id' => 'cus_cardless',
                    ]),
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.checkout.success', ['checkout_id' => 'chk_cardless']))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Payment received. Your subscription will activate shortly.');

        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_webhook_revokes_access_when_a_cardless_trial_ends(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan();

        $this->sendWebhook($this->event('subscription.created', $this->subscriptionPayload($user, $plan, [
            'id' => 'sub_cardless_trial',
            'status' => 'trialing',
            'checkout_id' => 'chk_cardless_trial',
        ])))->assertStatus(202);

        $this->sendWebhook($this->event('subscription.updated', $this->subscriptionPayload($user, $plan, [
            'id' => 'sub_cardless_trial',
            'status' => 'trial_ended',
            'checkout_id' => 'chk_cardless_trial',
            'ended_at' => '2027-01-11T00:00:00Z',
        ])))->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'polar_subscription_id' => 'sub_cardless_trial',
            'status' => 'expired',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentSubscription.isActive', false)
                ->where('currentSubscription.status', 'expired'));
    }

    public function test_user_can_start_a_cardless_free_trial_with_polar_configured(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $plan = $this->plan([
            'trial_text' => '14-day free trial',
            'trial_days' => 14,
        ]);

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Your free trial has started. No card required.');

        Http::assertNothingSent();

        $subscription = UserSubscription::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame($plan->id, $subscription->subscription_plan_id);
        $this->assertSame('trialing', $subscription->status);
        $this->assertStringStartsWith('trial_', (string) $subscription->payment_provider_reference);
        $this->assertNull($subscription->polar_subscription_id);
        $this->assertSame(now()->addDays(14)->format('Y-m-d'), $subscription->renews_at?->format('Y-m-d'));

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentSubscription.isActive', true)
                ->where('currentSubscription.isTrial', true)
                ->where('currentSubscription.status', 'trialing')
                ->where('currentSubscription.canManagePortal', false)
                ->where('currentSubscription.canCancelLocal', true)
                ->where('plans.0.trialAvailable', false)
                ->where('plans.0.trialUsed', true));
    }

    public function test_trial_requires_an_available_trial_plan_without_an_active_subscription(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $plan = $this->plan([
            'trial_text' => '14-day free trial',
            'trial_days' => 14,
        ]);
        $noTrialPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
            'trial_days' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $noTrialPlan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'This plan does not offer a free trial.');

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('status', 'Your free trial has started. No card required.');

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'You already have an active subscription.');

        $this->actingAs($user)->delete(route('billing.subscription.destroy'))->assertRedirect(route('billing.index'));

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'You have already used your free trial.');

        $this->assertSame(1, UserSubscription::query()->where('user_id', $user->id)->count());
        Http::assertNothingSent();
    }

    public function test_expired_trial_loses_access_and_trial_cannot_be_started_on_another_plan(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $trialPlan = $this->plan([
            'trial_text' => '14-day free trial',
            'trial_days' => 14,
        ]);
        $otherPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
            'trial_days' => 7,
            'trial_text' => '7-day free trial',
        ]);

        $trial = $this->subscription($user, $trialPlan, [
            'status' => 'trialing',
            'starts_at' => now()->subDays(15),
            'renews_at' => now()->subDay(),
            'payment_provider_reference' => 'trial_expired',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentSubscription.isActive', false)
                ->where('currentSubscription.status', 'expired')
                ->where('plans.0.trialAvailable', false)
                ->where('plans.0.trialUsed', true)
                ->where('plans.1.trialAvailable', false)
                ->where('plans.1.trialUsed', true));

        $this->assertSame('expired', $trial->refresh()->status);
        $this->assertFalse($trial->isAccessActive());

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $otherPlan->slug])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'You have already used your free trial.');

        $this->assertSame(1, UserSubscription::query()->where('user_id', $user->id)->count());
        $this->assertDatabaseMissing('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $otherPlan->id,
        ]);
    }

    public function test_used_trial_notice_only_shows_on_plans_that_offer_a_trial(): void
    {
        $this->configurePolar();
        Http::fake();

        $user = User::factory()->create();
        $trialPlan = $this->plan([
            'trial_text' => '14-day free trial',
            'trial_days' => 14,
        ]);
        $noTrialPlan = $this->plan([
            'slug' => 'enterprise-monthly',
            'name' => 'Enterprise Monthly',
            'price' => 5,
            'polar_product_id' => 'prod_enterprise',
            'trial_text' => 'Talk to sales',
            'trial_days' => 0,
        ]);

        $trial = $this->subscription($user, $trialPlan, [
            'status' => 'trialing',
            'renews_at' => now()->addDays(14),
            'payment_provider_reference' => 'trial_used',
        ]);

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertSessionHas('status', 'Subscription canceled.');

        $this->assertSame('canceled', $trial->refresh()->status);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('plans.0.slug', $trialPlan->slug)
                ->where('plans.0.trialAvailable', false)
                ->where('plans.0.trialUsed', true)
                ->where('plans.1.slug', $noTrialPlan->slug)
                ->where('plans.1.trialAvailable', false)
                ->where('plans.1.trialUsed', false));
    }

    public function test_polar_checkout_remains_available_during_a_trial_and_replaces_it(): void
    {
        $this->configurePolar();

        $user = User::factory()->create();
        $plan = $this->plan([
            'trial_text' => '14-day free trial',
            'trial_days' => 14,
        ]);

        $this->actingAs($user)
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertSessionHas('status', 'Your free trial has started. No card required.');

        Http::fake([
            'https://api.polar.sh/v1/checkouts/' => Http::response([
                'id' => 'chk_upgrade',
                'url' => 'https://polar.sh/checkout/chk_upgrade',
            ], 201),
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertRedirect('https://polar.sh/checkout/chk_upgrade');

        $this->sendWebhook($this->event('subscription.active', $this->subscriptionPayload($user, $plan, [
            'id' => 'sub_paid_after_trial',
            'checkout_id' => 'chk_upgrade',
        ])))->assertStatus(202);

        $this->assertDatabaseHas('user_subscriptions', [
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'canceled',
        ]);

        $this->assertSame('sub_paid_after_trial', $user->activeSubscription()?->polar_subscription_id);
    }

    private function configurePolar(): void
    {
        config([
            'services.polar.access_token' => 'polar_oat_test',
            'services.polar.webhook_secret' => 'whsec_'.base64_encode('test-signing-key'),
            'services.polar.api_url' => 'https://api.polar.sh',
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
            'description' => 'Full control over your finances.',
            'price' => 2.00,
            'billing_interval' => 'monthly',
            'features' => ['Unlimited transactions'],
            'usage_limits' => [],
            'is_active' => true,
            'polar_product_id' => 'prod_pro_monthly',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function subscription(User $user, SubscriptionPlan $plan, array $overrides = []): UserSubscription
    {
        return UserSubscription::query()->create(array_merge([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'renews_at' => now()->addMonth(),
            'payment_provider_reference' => 'demo_123',
            'polar_subscription_id' => null,
            'polar_checkout_id' => null,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriptionPayload(User $user, SubscriptionPlan $plan, array $overrides = []): array
    {
        return array_merge([
            'id' => 'sub_123',
            'status' => 'active',
            'product_id' => $plan->polar_product_id,
            'customer_id' => 'cus_123',
            'checkout_id' => 'chk_123',
            'created_at' => '2026-12-28T00:00:00Z',
            'started_at' => '2026-12-28T00:00:00Z',
            'current_period_start' => '2026-12-28T00:00:00Z',
            'current_period_end' => '2027-01-28T00:00:00Z',
            'cancel_at_period_end' => false,
            'canceled_at' => null,
            'ended_at' => null,
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => $plan->slug,
            ],
            'customer' => ['external_id' => (string) $user->id],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function event(string $type, array $data): array
    {
        return [
            'type' => $type,
            'timestamp' => '2026-12-28T00:00:00Z',
            'data' => $data,
        ];
    }

    public function test_celebration_payload_is_flashed_on_trial_and_demo_checkout_and_null_otherwise(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan([
            'trial_days' => 14,
            'features' => ['Unlimited wallets', 'AI Copilot', 'CSV export'],
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('celebration', null));

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('billing.trial'), ['plan' => $plan->slug])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('celebration.kind', 'trial')
                ->where('celebration.planName', $plan->name)
                ->where('celebration.trialDays', 14)
                ->has('celebration.features', 3));

        $this->actingAs($user)
            ->delete(route('billing.subscription.destroy'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionMissing('billing_celebration');

        config(['services.polar.access_token' => null]);

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('billing.checkout'), ['plan' => $plan->slug])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Billing')
                ->where('celebration.kind', 'subscription')
                ->where('celebration.planName', $plan->name));
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function sendWebhook(array $event, ?string $secret = null, bool $legacy = false): TestResponse
    {
        $secret ??= 'whsec_'.base64_encode('test-signing-key');
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $webhookId = 'msg_test_123';
        $timestamp = (string) time();

        $key = $legacy
            ? $secret
            : (base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true) ?: $secret);

        $signature = 'v1,'.base64_encode(hash_hmac('sha256', "{$webhookId}.{$timestamp}.{$payload}", $key, true));

        return $this->call('POST', '/webhooks/polar', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_WEBHOOK_ID' => $webhookId,
            'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => $signature,
        ], $payload);
    }
}
