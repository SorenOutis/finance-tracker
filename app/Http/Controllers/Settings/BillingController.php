<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Billing\PolarBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class BillingController extends Controller
{
    public function __construct(private readonly PolarBillingService $billing) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $current = $this->activeSubscription($user)
            ?? $user->subscriptions()->with('plan')->latest('id')->first();

        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('price')
            ->orderBy('id')
            ->get();

        $currency = $this->billing->currency();
        $usedTrial = $this->billing->hasUsedTrial($user);
        $hasActiveSubscription = $current !== null && $current->isAccessActive();

        return Inertia::render('settings/Billing', [
            'polarEnabled' => $this->billing->isConfigured(),
            'demoMode' => ! $this->billing->isConfigured() && app()->environment(['local', 'testing']),
            'currency' => [
                'code' => strtoupper($currency),
                'symbol' => $this->currencySymbol($currency),
            ],
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('error'),
            'celebration' => $request->session()->get('billing_celebration'),
            'currentSubscription' => $current ? $this->subscriptionPayload($current) : null,
            'plans' => $plans
                ->map(fn (SubscriptionPlan $plan): array => $this->planPayload(
                    $plan,
                    $current,
                    $usedTrial,
                    $hasActiveSubscription,
                ))
                ->values()
                ->all(),
        ]);
    }

    public function checkout(Request $request): RedirectResponse|SymfonyResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $plan = SubscriptionPlan::query()
            ->where('slug', $validated['plan'])
            ->where('is_active', true)
            ->first();

        if (! $plan) {
            return redirect()->route('billing.index')->with('error', 'That plan is not available.');
        }

        if ((float) $plan->price <= 0) {
            return redirect()->route('billing.index')->with('error', 'The free plan does not need a checkout.');
        }

        $active = $this->activeSubscription($user);
        if ($active && filled($active->polar_subscription_id) && $this->billing->isConfigured()) {
            return redirect()->route('billing.index')
                ->with('error', 'You already have an active subscription. Use Manage billing to change your plan.');
        }

        if (! $this->billing->isConfigured()) {
            if (! app()->environment(['local', 'testing'])) {
                return redirect()->route('billing.index')->with('error', 'Payments are not configured.');
            }

            $subscription = $this->billing->activateDemoSubscription($user, $plan);

            return redirect()->route('billing.index')
                ->with('status', 'Demo subscription activated. Polar keys are not set in this environment.')
                ->with('billing_celebration', $this->celebrationPayload('subscription', $plan, $subscription));
        }

        if (blank($plan->polar_product_id)) {
            return redirect()->route('billing.index')
                ->with('error', 'This plan is not set up for checkout yet.');
        }

        try {
            $session = $this->billing->createCheckoutSession(
                $user,
                $plan,
                route('billing.checkout.success'),
                route('billing.checkout.cancel'),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('billing.index')->with('error', 'Could not start checkout. Please try again.');
        }

        return Inertia::location($session['url']);
    }

    public function startTrial(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $plan = SubscriptionPlan::query()
            ->where('slug', $validated['plan'])
            ->where('is_active', true)
            ->first();

        if (! $plan) {
            return redirect()->route('billing.index')->with('error', 'That plan is not available.');
        }

        if ((float) $plan->price <= 0) {
            return redirect()->route('billing.index')->with('error', 'The free plan does not need a checkout.');
        }

        if (! $plan->hasTrial()) {
            return redirect()->route('billing.index')->with('error', 'This plan does not offer a free trial.');
        }

        if ($this->activeSubscription($user) !== null) {
            return redirect()->route('billing.index')
                ->with('error', 'You already have an active subscription.');
        }

        if ($this->billing->hasUsedTrial($user)) {
            return redirect()->route('billing.index')
                ->with('error', 'You have already used your free trial.');
        }

        $subscription = $this->billing->startTrial($user, $plan);

        return redirect()->route('billing.index')
            ->with('status', 'Your free trial has started. No card required.')
            ->with('billing_celebration', $this->celebrationPayload('trial', $plan, $subscription));
    }

    public function success(Request $request): RedirectResponse
    {
        $user = $request->user();
        $checkoutId = (string) $request->query('checkout_id', '');

        if (! $this->billing->isConfigured() || $checkoutId === '') {
            return redirect()->route('billing.index')->with('error', 'Could not verify the checkout session.');
        }

        try {
            $session = $this->billing->retrieveCheckoutSession($checkoutId);
        } catch (Throwable) {
            return redirect()->route('billing.index')->with('error', 'Could not verify the checkout session.');
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $ownerId = (string) ($metadata['user_id'] ?? $session['external_customer_id'] ?? '');

        if ($ownerId !== (string) $user->id) {
            return redirect()->route('billing.index')->with('error', 'Could not verify the checkout session.');
        }

        if (($session['status'] ?? '') !== 'succeeded') {
            return redirect()->route('billing.index')->with('error', 'Your payment has not been completed yet.');
        }

        $synced = null;
        $subscriptionId = $session['subscription_id'] ?? null;

        try {
            $subscription = is_string($subscriptionId) && $subscriptionId !== ''
                ? $this->billing->retrieveSubscription($subscriptionId)
                : $this->billing->findSubscriptionForCheckout($session);

            if ($subscription !== null) {
                $synced = $this->billing->syncSubscription($subscription);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($synced !== null && $synced->isAccessActive()) {
            $synced->loadMissing('plan');

            return redirect()->route('billing.index')
                ->with('status', 'Your subscription is active.')
                ->with('billing_celebration', $this->celebrationPayload('subscription', $synced->plan, $synced));
        }

        $pendingPlan = isset($metadata['plan_id'])
            ? SubscriptionPlan::query()->find((int) $metadata['plan_id'])
            : null;

        return redirect()->route('billing.index')
            ->with('status', 'Payment received. Your subscription will activate shortly.')
            ->with('billing_celebration', $this->celebrationPayload('pending', $pendingPlan));
    }

    public function cancel(): RedirectResponse
    {
        return redirect()->route('billing.index')
            ->with('status', 'Checkout canceled. No charge was made.');
    }

    public function portal(Request $request): RedirectResponse|SymfonyResponse
    {
        $user = $request->user();
        $subscription = $this->activeSubscription($user);

        if (! $this->billing->isConfigured() || ! $subscription || blank($subscription->polar_subscription_id)) {
            return redirect()->route('billing.index')
                ->with('error', 'Billing portal is not available for this subscription.');
        }

        try {
            $url = $this->billing->createCustomerPortalSession($user, route('billing.index'));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('billing.index')
                ->with('error', 'Could not open the billing portal. Please try again.');
        }

        return Inertia::location($url);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $subscription = $this->activeSubscription($user);

        if (! $subscription) {
            return redirect()->route('billing.index')->with('error', 'No active subscription to cancel.');
        }

        if (filled($subscription->polar_subscription_id)) {
            return redirect()->route('billing.index')
                ->with('error', 'Use Manage billing to cancel a Polar subscription.');
        }

        $subscription->update([
            'status' => 'canceled',
            'canceled_at' => now(),
        ]);

        return redirect()->route('billing.index')->with('status', 'Subscription canceled.');
    }

    /**
     * @return array{
     *     kind: string,
     *     planName: string,
     *     renewsAtLabel: string|null,
     *     trialDays: int,
     *     features: array<int, string>
     * }
     */
    private function celebrationPayload(string $kind, ?SubscriptionPlan $plan, ?UserSubscription $subscription = null): array
    {
        $resolvedPlan = $plan ?? $subscription?->plan;
        $features = is_array($resolvedPlan?->features)
            ? array_values(array_filter($resolvedPlan->features, fn ($item): bool => is_string($item) && trim($item) !== ''))
            : [];

        return [
            'kind' => $kind,
            'planName' => $resolvedPlan?->name ?? 'Pro',
            'renewsAtLabel' => $subscription?->renews_at?->format('M j, Y'),
            'trialDays' => (int) ($resolvedPlan?->trial_days ?? 0),
            'features' => array_slice($features, 0, 4),
        ];
    }

    private function activeSubscription(User $user): ?UserSubscription
    {
        $user->expireEndedTrials();

        return $user->subscriptions()
            ->with('plan')
            ->whereIn('status', UserSubscription::ACCESS_STATUSES)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(UserSubscription $subscription): array
    {
        $isPolar = $subscription->isPolar();
        $accessActive = $subscription->isAccessActive();
        $isRecurring = filled($subscription->polar_subscription_id) && $accessActive;

        return [
            'id' => $subscription->id,
            'planName' => $subscription->plan?->name ?? 'Unknown plan',
            'planSlug' => $subscription->plan?->slug,
            'status' => $subscription->status,
            'statusLabel' => match ($subscription->status) {
                'active' => 'Active',
                'trialing' => 'Trial',
                'past_due' => 'Payment past due',
                'canceled' => 'Canceled',
                default => 'Expired',
            },
            'startsAt' => $subscription->starts_at?->toIso8601String(),
            'renewsAt' => $subscription->renews_at?->toIso8601String(),
            'renewsAtLabel' => $subscription->renews_at?->format('M j, Y') ?? 'No renewal',
            'canceledAt' => $subscription->canceled_at?->toIso8601String(),
            'canceledAtLabel' => $subscription->canceled_at?->format('M j, Y'),
            'provider' => $isPolar ? PolarBillingService::PROVIDER : 'Demo',
            'isActive' => $accessActive,
            'isTrial' => $subscription->isTrial(),
            'isPolar' => $isPolar,
            'canManagePortal' => $isRecurring && $accessActive,
            'canCancelLocal' => ! $isRecurring && $accessActive,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function planPayload(
        SubscriptionPlan $plan,
        ?UserSubscription $current,
        bool $usedTrial,
        bool $hasActiveSubscription,
    ): array {
        $price = (float) $plan->price;
        $symbol = $this->currencySymbol($this->billing->currency());
        $decimals = $price === floor($price) ? 0 : 2;
        $trialDays = (int) $plan->trial_days;

        return [
            'id' => $plan->id,
            'slug' => $plan->slug,
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => $price,
            'priceLabel' => $symbol.number_format($price, $decimals),
            'billingInterval' => $plan->billing_interval,
            'intervalLabel' => match ((string) $plan->billing_interval) {
                'monthly' => '/mo',
                'yearly' => '/yr',
                default => ' one-time',
            },
            'features' => is_array($plan->features) ? array_values($plan->features) : [],
            'trialDays' => $trialDays,
            'trialText' => filled($plan->trial_text) ? (string) $plan->trial_text : '',
            'trialAvailable' => $plan->hasTrial() && ! $usedTrial && ! $hasActiveSubscription,
            'trialUsed' => $plan->hasTrial() && $usedTrial,
            'isCurrent' => $current !== null
                && $current->subscription_plan_id === $plan->id
                && $current->isAccessActive(),
        ];
    }

    private function currencySymbol(string $currency): string
    {
        return match (strtolower($currency)) {
            'usd' => '$',
            'php' => '₱',
            'eur' => '€',
            'gbp' => '£',
            default => strtoupper($currency).' ',
        };
    }
}
