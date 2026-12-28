<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Polar billing integration using the Polar HTTP API (checkout sessions and
 * the customer portal) plus signed webhooks, without an SDK dependency.
 */
class PolarBillingService
{
    public const PROVIDER = 'Polar';

    public const API_VERSION = '2026-10';

    public function isConfigured(): bool
    {
        return filled(config('services.polar.access_token'));
    }

    public function currency(): string
    {
        return strtolower((string) config('services.polar.currency', 'usd'));
    }

    /**
     * Create a Polar Checkout Session for a plan.
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(
        User $user,
        SubscriptionPlan $plan,
        string $successUrl,
        string $cancelUrl,
        ?string $customerIp = null,
    ): array {
        $productId = (string) $plan->polar_product_id;

        if ($productId === '') {
            throw new RuntimeException('This plan is not linked to a Polar product.');
        }

        $amount = max(1, (int) round(((float) $plan->price) * 100));

        $payload = [
            'products' => [$productId],
            'prices' => [
                $productId => [[
                    'amount_type' => 'fixed',
                    'price_amount' => $amount,
                    'price_currency' => $this->currency(),
                ]],
            ],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'checkout_id={CHECKOUT_ID}',
            'return_url' => $cancelUrl,
            'external_customer_id' => (string) $user->id,
            'customer_email' => $user->email,
            'customer_name' => $user->name,
            'metadata' => [
                'user_id' => (string) $user->id,
                'plan_id' => (string) $plan->id,
                'plan_slug' => (string) $plan->slug,
            ],
        ];

        if (filled($customerIp)) {
            $payload['customer_ip_address'] = $customerIp;
        }

        $response = $this->client()->post($this->apiUrl('v1/checkouts/'), $payload)->throw()->json();

        return [
            'id' => (string) ($response['id'] ?? ''),
            'url' => (string) ($response['url'] ?? ''),
        ];
    }

    public function createCustomerPortalSession(User $user, string $returnUrl): string
    {
        $response = $this->client()->post($this->apiUrl('v1/customer-sessions/'), [
            'external_customer_id' => (string) $user->id,
            'return_url' => $returnUrl,
        ])->throw()->json();

        return (string) ($response['customer_portal_url'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $checkoutId): array
    {
        return (array) $this->client()
            ->get($this->apiUrl('v1/checkouts/'.rawurlencode($checkoutId)))
            ->throw()
            ->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveSubscription(string $subscriptionId): array
    {
        return (array) $this->client()
            ->get($this->apiUrl('v1/subscriptions/'.rawurlencode($subscriptionId)))
            ->throw()
            ->json();
    }

    /**
     * Find the Polar subscription created by a checkout session.
     *
     * Polar checkouts can return a null subscription_id, so look up the
     * customer's subscriptions and match the checkout ID.
     *
     * @param  array<string, mixed>  $checkout
     * @return array<string, mixed>|null
     */
    public function findSubscriptionForCheckout(array $checkout): ?array
    {
        $customerId = $this->stringValue($checkout['customer_id'] ?? null);
        $checkoutId = $this->stringValue($checkout['id'] ?? null);

        if ($customerId === null || $checkoutId === null) {
            return null;
        }

        $response = (array) $this->client()
            ->get($this->apiUrl('v1/subscriptions/'), ['customer_id' => $customerId, 'limit' => 10])
            ->throw()
            ->json();

        $items = is_array($response['items'] ?? null) ? $response['items'] : [];

        foreach ($items as $item) {
            if (is_array($item) && $this->stringValue($item['checkout_id'] ?? null) === $checkoutId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Verify a Polar webhook signature and return the decoded event.
     *
     * Polar uses Standard Webhooks signatures. Secrets created before
     * 8 September 2026 sign with the full `whsec_...` string as the key, so
     * both keys are tried.
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedValueException
     */
    public function verifyWebhook(
        string $payload,
        string $webhookId,
        string $timestamp,
        string $signatureHeader,
        string $secret,
    ): array {
        if ($webhookId === '' || $timestamp === '' || $signatureHeader === '' || $secret === '') {
            throw new UnexpectedValueException('Missing webhook signature data.');
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            throw new UnexpectedValueException('Webhook timestamp is outside the allowed tolerance.');
        }

        $signatures = [];
        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
            if (str_starts_with($part, 'v1,')) {
                $signatures[] = substr($part, 3);
            }
        }

        if ($signatures === []) {
            throw new UnexpectedValueException('Webhook signature header is invalid.');
        }

        $signedContent = $webhookId.'.'.$timestamp.'.'.$payload;
        $valid = false;

        foreach ($this->webhookKeys($secret) as $key) {
            $expected = base64_encode(hash_hmac('sha256', $signedContent, $key, true));

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    $valid = true;
                    break 2;
                }
            }
        }

        if (! $valid) {
            throw new UnexpectedValueException('Invalid webhook signature.');
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnexpectedValueException('Webhook payload is not valid JSON.');
        }

        if (! is_array($event) || ! isset($event['type'])) {
            throw new UnexpectedValueException('Webhook payload is not valid.');
        }

        return $event;
    }

    /**
     * Apply a decoded Polar webhook event to local subscriptions.
     *
     * @param  array<string, mixed>  $event
     */
    public function handleEvent(array $event): void
    {
        $type = (string) ($event['type'] ?? '');
        $data = $event['data'] ?? null;

        if (! is_array($data)) {
            return;
        }

        if (str_starts_with($type, 'subscription.')) {
            $this->syncSubscription($data);
        } elseif ($type === 'order.paid') {
            $this->activateFromOrder($data);
        } elseif ($type === 'order.refunded') {
            $this->revokeRefundedOrder($data);
        }
    }

    /**
     * Remove access when a Polar order is fully refunded.
     *
     * Partial refunds keep the subscription active.
     *
     * @param  array<string, mixed>  $order
     */
    public function revokeRefundedOrder(array $order): ?UserSubscription
    {
        $status = (string) ($order['status'] ?? '');
        $total = (int) ($order['total_amount'] ?? 0);
        $refunded = (int) ($order['refunded_amount'] ?? 0);

        if ($status !== 'refunded' && ! ($total > 0 && $refunded >= $total)) {
            return null;
        }

        $orderId = $this->stringValue($order['id'] ?? null);
        $lookups = [
            ['polar_subscription_id', $this->stringValue($order['subscription_id'] ?? null)],
            ['polar_checkout_id', $this->stringValue($order['checkout_id'] ?? null)],
            ['payment_provider_reference', $orderId],
        ];

        $subscription = null;

        foreach ($lookups as [$column, $value]) {
            if ($value === null) {
                continue;
            }

            $subscription = UserSubscription::query()->where($column, $value)->first();

            if ($subscription !== null) {
                break;
            }
        }

        if ($subscription === null) {
            return null;
        }

        $subscription->fill([
            'status' => 'canceled',
            'canceled_at' => CarbonImmutable::now(),
        ]);

        $subscription->save();

        return $subscription;
    }

    /**
     * Start a cardless free trial stored locally.
     *
     * No Polar checkout or payment method is needed. The trial grants access
     * until renews_at, then the subscription expires automatically.
     */
    public function startTrial(User $user, SubscriptionPlan $plan): UserSubscription
    {
        $this->cancelOtherSubscriptions($user, null);
        $now = CarbonImmutable::now();

        return UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'trialing',
            'starts_at' => $now,
            'renews_at' => $now->addDays((int) $plan->trial_days),
            'payment_provider_reference' => 'trial_'.Str::lower(Str::random(16)),
        ]);
    }

    public function hasUsedTrial(User $user): bool
    {
        return UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('payment_provider_reference', 'like', 'trial_%')
            ->exists();
    }

    /**
     * Local/testing fallback when Polar keys are not set.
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
     * Activate a one-time (lifetime) order paid through Polar.
     *
     * @param  array<string, mixed>  $order
     */
    public function activateFromOrder(array $order): ?UserSubscription
    {
        $orderId = (string) ($order['id'] ?? '');
        $billingReason = (string) ($order['billing_reason'] ?? '');

        if ($orderId === '' || $billingReason !== 'purchase' || filled($order['subscription_id'] ?? null)) {
            return null;
        }

        $plan = $this->planFromPayload($order);
        $user = $this->userFromPayload($order);

        if ($plan === null || $user === null) {
            return null;
        }

        $subscription = UserSubscription::query()
            ->where('payment_provider_reference', $orderId)
            ->first() ?? new UserSubscription;

        $this->cancelOtherSubscriptions($user, $subscription->exists ? $subscription->id : null);

        $now = CarbonImmutable::now();
        $checkoutId = $this->stringValue($order['checkout_id'] ?? null);

        $subscription->fill([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => $subscription->starts_at ?? $this->timestamp($order['created_at'] ?? null) ?? $now,
            'renews_at' => null,
            'canceled_at' => null,
            'payment_provider_reference' => $orderId,
            'polar_subscription_id' => null,
            'polar_checkout_id' => $checkoutId ?? $subscription->polar_checkout_id,
        ]);

        $subscription->save();

        return $subscription;
    }

    /**
     * Sync a local subscription from a Polar Subscription payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function syncSubscription(array $payload): ?UserSubscription
    {
        $polarId = (string) ($payload['id'] ?? '');

        if ($polarId === '') {
            return null;
        }

        $subscription = UserSubscription::query()
            ->where('polar_subscription_id', $polarId)
            ->first();

        $plan = $this->planFromPayload($payload);
        $user = $this->userFromPayload($payload);

        if ($subscription === null) {
            if ($plan === null || $user === null) {
                return null;
            }

            $subscription = new UserSubscription([
                'user_id' => $user->id,
                'subscription_plan_id' => $plan->id,
            ]);
        } else {
            $user ??= User::query()->find($subscription->user_id);
            $plan ??= SubscriptionPlan::query()->find($subscription->subscription_plan_id);
        }

        $status = $this->mapStatus((string) ($payload['status'] ?? ''));
        $isNewSubscription = ! $subscription->exists;
        $keepsAccess = $this->keepsAccess($status);
        $shouldCancelOthers = $user !== null && ($isNewSubscription || $keepsAccess);

        if ($shouldCancelOthers) {
            $this->cancelOtherSubscriptions($user, $subscription->exists ? $subscription->id : null);
        }

        $cancelAtPeriodEnd = (bool) ($payload['cancel_at_period_end'] ?? false);

        $canceledAt = match (true) {
            $status === 'canceled' => $this->timestamp($payload['ended_at'] ?? null)
                ?? $this->timestamp($payload['canceled_at'] ?? null)
                ?? $subscription->canceled_at
                ?? CarbonImmutable::now(),
            $cancelAtPeriodEnd => $this->timestamp($payload['current_period_end'] ?? null)
                ?? $subscription->canceled_at
                ?? CarbonImmutable::now(),
            default => null,
        };

        $subscription->fill([
            'status' => $status,
            'starts_at' => $this->timestamp($payload['started_at'] ?? null)
                ?? $this->timestamp($payload['created_at'] ?? null)
                ?? $subscription->starts_at
                ?? CarbonImmutable::now(),
            'renews_at' => $this->timestamp($payload['current_period_end'] ?? null) ?? $subscription->renews_at,
            'canceled_at' => $canceledAt,
            'payment_provider_reference' => $polarId,
            'polar_subscription_id' => $polarId,
            'polar_checkout_id' => $this->stringValue($payload['checkout_id'] ?? null) ?? $subscription->polar_checkout_id,
        ]);

        if ($plan !== null) {
            $subscription->subscription_plan_id = $plan->id;
        }

        $subscription->save();

        return $subscription;
    }

    /**
     * @return list<string>
     */
    private function webhookKeys(string $secret): array
    {
        $keys = [];

        if (str_starts_with($secret, 'whsec_')) {
            $decoded = base64_decode(substr($secret, 6), true);

            if ($decoded !== false) {
                $keys[] = $decoded;
            }
        } else {
            $decoded = base64_decode($secret, true);

            if ($decoded !== false) {
                $keys[] = $decoded;
            }
        }

        $keys[] = $secret;

        return array_values(array_unique($keys));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function planFromPayload(array $payload): ?SubscriptionPlan
    {
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $planId = (int) ($metadata['plan_id'] ?? 0);

        if ($planId > 0) {
            $plan = SubscriptionPlan::query()->find($planId);

            if ($plan !== null) {
                return $plan;
            }
        }

        $productId = $this->stringValue($payload['product_id'] ?? null)
            ?? $this->stringValue(is_array($payload['product'] ?? null) ? ($payload['product']['id'] ?? null) : null);

        if ($productId !== null) {
            return SubscriptionPlan::query()->where('polar_product_id', $productId)->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function userFromPayload(array $payload): ?User
    {
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $userId = (int) ($metadata['user_id'] ?? 0);

        if ($userId <= 0) {
            $externalId = $this->stringValue($payload['customer']['external_id'] ?? null)
                ?? $this->stringValue($payload['external_customer_id'] ?? null);

            $userId = $externalId !== null && ctype_digit($externalId) ? (int) $externalId : 0;
        }

        return $userId > 0 ? User::query()->find($userId) : null;
    }

    /**
     * Whether a status still grants access.
     */
    private function keepsAccess(string $status): bool
    {
        return in_array($status, UserSubscription::ACCESS_STATUSES, true);
    }

    /**
     * Cancel every other subscription that still has access.
     */
    private function cancelOtherSubscriptions(User $user, ?int $exceptId): void
    {
        $query = $user->subscriptions()
            ->whereIn('status', UserSubscription::ACCESS_STATUSES);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->update([
            'status' => 'canceled',
            'canceled_at' => CarbonImmutable::now(),
        ]);
    }

    private function planRenewalDate(SubscriptionPlan $plan, CarbonImmutable $from): ?CarbonImmutable
    {
        return match ((string) $plan->billing_interval) {
            'monthly' => $from->addMonthNoOverflow(),
            'yearly' => $from->addYearNoOverflow(),
            default => null,
        };
    }

    private function mapStatus(string $status): string
    {
        return match ($status) {
            'active' => 'active',
            'trialing' => 'trialing',
            'past_due', 'unpaid' => 'past_due',
            'canceled' => 'canceled',
            default => 'expired',
        };
    }

    private function stringValue(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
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

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('services.polar.access_token'))
            ->withHeaders(['Polar-Version' => self::API_VERSION])
            ->acceptJson()
            ->timeout(15);
    }

    private function apiUrl(string $path): string
    {
        return rtrim((string) config('services.polar.api_url', 'https://api.polar.sh'), '/')
            .'/'.ltrim($path, '/');
    }
}
