<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;
use Throwable;

/**
 * Stripe Billing integration modeled on the raw stripe-php Checkout flow
 * used in the LSI project: hosted Checkout Sessions plus webhook sync.
 */
class StripeBillingService
{
    public const PROVIDER = 'Stripe';

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function currency(): string
    {
        return strtolower((string) config('services.stripe.currency', 'usd'));
    }

    public function trialDays(): int
    {
        return max(0, (int) config('services.stripe.trial_days', 0));
    }

    /**
     * Create a Stripe Checkout session for a plan.
     *
     * Monthly and yearly plans use subscription mode. Lifetime plans use a
     * one-time payment.
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(
        User $user,
        SubscriptionPlan $plan,
        string $successUrl,
        string $cancelUrl,
    ): array {
        $client = new StripeClient((string) config('services.stripe.secret'));
        $interval = (string) $plan->billing_interval;
        $isRecurring = in_array($interval, ['monthly', 'yearly'], true);
        $amount = max(50, (int) round(((float) $plan->price) * 100));
        $metadata = [
            'purpose' => 'subscription',
            'user_id' => (string) $user->id,
            'plan_id' => (string) $plan->id,
            'plan_slug' => (string) $plan->slug,
        ];

        $priceData = [
            'currency' => $this->currency(),
            'unit_amount' => $amount,
            'product_data' => [
                'name' => (string) $plan->name,
                'description' => Str::limit((string) ($plan->description ?: 'Finance Tracker subscription'), 250, ''),
            ],
        ];

        if ($isRecurring) {
            $priceData['recurring'] = ['interval' => $interval === 'yearly' ? 'year' : 'month'];
        }

        $params = [
            'mode' => $isRecurring ? 'subscription' : 'payment',
            'line_items' => [[
                'price_data' => $priceData,
                'quantity' => 1,
            ]],
            'client_reference_id' => (string) $user->id,
            'customer_email' => $user->email,
            'metadata' => $metadata,
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ];

        if ($isRecurring) {
            $params['subscription_data'] = ['metadata' => $metadata];

            if ($this->trialDays() > 0) {
                $params['subscription_data']['trial_period_days'] = $this->trialDays();
            }
        }

        $customerId = $this->stripeCustomerIdFor($user);
        if ($customerId !== null) {
            unset($params['customer_email']);
            $params['customer'] = $customerId;
        }

        $session = $client->checkout->sessions->create($params);

        return [
            'id' => (string) $session->id,
            'url' => (string) $session->url,
        ];
    }

    public function createBillingPortalSession(string $customerId, string $returnUrl): string
    {
        $client = new StripeClient((string) config('services.stripe.secret'));

        $session = $client->billingPortal->sessions->create([
            'customer' => $customerId,
            'return_url' => $returnUrl,
        ]);

        return (string) $session->url;
    }

    public function retrieveCheckoutSession(string $sessionId): object
    {
        $client = new StripeClient((string) config('services.stripe.secret'));

        return $client->checkout->sessions->retrieve($sessionId);
    }

    public function constructWebhookEvent(string $payload, string $signatureHeader, string $webhookSecret): Event
    {
        return Webhook::constructEvent($payload, $signatureHeader, $webhookSecret);
    }

    /**
     * Local/testing fallback when Stripe keys are not set.
     */
    public function activateDemoSubscription(User $user, SubscriptionPlan $plan): UserSubscription
    {
        $this->cancelOtherSubscriptions($user, null);
        $now = CarbonImmutable::now();

        return UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => $now,
            'renews_at' => $this->planRenewalDate($plan, $now),
            'payment_provider_reference' => 'demo_'.Str::lower(Str::random(16)),
        ]);
    }

    /**
     * Activate or refresh a local subscription from a completed Checkout Session.
     * Safe to call from both the success redirect and the webhook.
     */
    public function activateFromCheckoutSession(object $session, ?User $user = null): ?UserSubscription
    {
        $metadata = $session->metadata ?? null;
        $planId = (int) ($metadata->plan_id ?? 0);
        $plan = $planId > 0 ? SubscriptionPlan::query()->find($planId) : null;
        $userId = (int) ($metadata->user_id ?? $session->client_reference_id ?? 0);
        $user ??= $userId > 0 ? User::query()->find($userId) : null;

        if ($user === null || $plan === null) {
            return null;
        }

        $mode = (string) ($session->mode ?? '');
        $paymentStatus = (string) ($session->payment_status ?? '');

        if ($mode !== 'subscription' && $paymentStatus !== 'paid') {
            return null;
        }

        $stripeSubscriptionId = $this->stringId($session->subscription ?? null);
        $customerId = $this->stringId($session->customer ?? null);
        $sessionId = (string) ($session->id ?? '');
        $paymentIntentId = $this->stringId($session->payment_intent ?? null);
        $reference = $stripeSubscriptionId ?? $paymentIntentId ?? $sessionId;

        $query = UserSubscription::query();
        if ($stripeSubscriptionId !== null) {
            $query->where('stripe_subscription_id', $stripeSubscriptionId);
        } else {
            $query->where('stripe_checkout_session_id', $sessionId);
        }

        $subscription = $query->first() ?? new UserSubscription;
        $this->cancelOtherSubscriptions($user, $subscription->exists ? $subscription->id : null);

        $now = CarbonImmutable::now();
        $isRecurring = $mode === 'subscription';
        $isTrial = $isRecurring && $paymentStatus !== 'paid';

        $subscription->fill([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => $isTrial ? 'trialing' : 'active',
            'starts_at' => $subscription->starts_at ?? $now,
            'renews_at' => $subscription->renews_at ?? ($isRecurring ? $this->planRenewalDate($plan, $now, $isTrial) : null),
            'canceled_at' => null,
            'payment_provider_reference' => $reference,
            'stripe_customer_id' => $customerId ?? $subscription->stripe_customer_id,
            'stripe_subscription_id' => $stripeSubscriptionId ?? $subscription->stripe_subscription_id,
            'stripe_checkout_session_id' => $sessionId !== '' ? $sessionId : $subscription->stripe_checkout_session_id,
        ]);

        $subscription->save();

        return $subscription;
    }

    /**
     * Sync a local subscription from a Stripe Subscription object.
     */
    public function syncSubscription(object $stripeSubscription): ?UserSubscription
    {
        $stripeId = (string) ($stripeSubscription->id ?? '');
        if ($stripeId === '') {
            return null;
        }

        $metadata = $stripeSubscription->metadata ?? null;
        $userId = (int) ($metadata->user_id ?? 0);
        $planId = (int) ($metadata->plan_id ?? 0);

        $subscription = UserSubscription::query()
            ->where('stripe_subscription_id', $stripeId)
            ->first();

        if ($subscription === null) {
            $plan = $planId > 0 ? SubscriptionPlan::query()->find($planId) : null;
            $user = $userId > 0 ? User::query()->find($userId) : null;

            if ($plan === null || $user === null) {
                return null;
            }

            $subscription = new UserSubscription([
                'user_id' => $user->id,
                'subscription_plan_id' => $plan->id,
            ]);
        }

        $status = $this->mapStatus((string) ($stripeSubscription->status ?? ''));
        $user = $subscription->user ?? User::query()->find($subscription->user_id);

        if ($user !== null && in_array($status, ['active', 'trialing'], true)) {
            $this->cancelOtherSubscriptions($user, $subscription->exists ? $subscription->id : null);
        }

        $periodEnd = $this->timestamp($this->periodEnd($stripeSubscription));
        $canceledAt = $this->timestamp($stripeSubscription->canceled_at ?? null)
            ?? $this->timestamp($stripeSubscription->ended_at ?? null)
            ?? ($status === 'canceled' ? ($subscription->canceled_at ?? CarbonImmutable::now()) : null);

        $subscription->fill([
            'status' => $status,
            'starts_at' => $this->timestamp($stripeSubscription->start_date ?? null) ?? $subscription->starts_at ?? CarbonImmutable::now(),
            'renews_at' => $periodEnd ?? $subscription->renews_at,
            'canceled_at' => $canceledAt,
            'payment_provider_reference' => $stripeId,
            'stripe_customer_id' => $this->stringId($stripeSubscription->customer ?? null) ?? $subscription->stripe_customer_id,
            'stripe_subscription_id' => $stripeId,
        ]);

        if ($planId > 0 && $planId !== $subscription->subscription_plan_id && SubscriptionPlan::query()->whereKey($planId)->exists()) {
            $subscription->subscription_plan_id = $planId;
        }

        $subscription->save();

        return $subscription;
    }

    public function markPaymentFailed(object $invoice): void
    {
        $subscriptionId = $this->stringId($invoice->subscription ?? null);

        if ($subscriptionId === null) {
            return;
        }

        UserSubscription::query()
            ->where('stripe_subscription_id', $subscriptionId)
            ->whereIn('status', ['active', 'trialing'])
            ->update(['status' => 'past_due']);
    }

    private function stripeCustomerIdFor(User $user): ?string
    {
        $customerId = $user->subscriptions()
            ->whereNotNull('stripe_customer_id')
            ->latest('id')
            ->value('stripe_customer_id');

        return filled($customerId) ? (string) $customerId : null;
    }

    private function cancelOtherSubscriptions(User $user, ?int $exceptId): void
    {
        $query = $user->subscriptions()
            ->whereIn('status', ['active', 'trialing', 'past_due']);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->update([
            'status' => 'canceled',
            'canceled_at' => CarbonImmutable::now(),
        ]);
    }

    private function planRenewalDate(SubscriptionPlan $plan, CarbonImmutable $from, bool $useTrial = false): ?CarbonImmutable
    {
        if ($useTrial && $this->trialDays() > 0) {
            return $from->addDays($this->trialDays());
        }

        return match ((string) $plan->billing_interval) {
            'monthly' => $from->addMonthNoOverflow(),
            'yearly' => $from->addYearNoOverflow(),
            default => null,
        };
    }

    private function mapStatus(string $stripeStatus): string
    {
        return match ($stripeStatus) {
            'active' => 'active',
            'trialing' => 'trialing',
            'past_due', 'unpaid', 'paused' => 'past_due',
            'canceled' => 'canceled',
            default => 'expired',
        };
    }

    private function periodEnd(object $subscription): mixed
    {
        $items = $subscription->items ?? null;
        $data = $items->data ?? [];
        if (is_object($data) && isset($data->data)) {
            $data = $data->data;
        }
        $firstItem = is_array($data) ? ($data[0] ?? null) : null;

        return $firstItem->current_period_end ?? $subscription->current_period_end ?? null;
    }

    private function stringId(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_object($value) && isset($value->id) && is_string($value->id) && $value->id !== '') {
            return $value->id;
        }

        return null;
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestampUTC((int) $value);
        }

        try {
            return CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
