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

        return Inertia::render('settings/Billing', [
            'polarEnabled' => $this->billing->isConfigured(),
            'demoMode' => ! $this->billing->isConfigured() && app()->environment(['local', 'testing']),
            'currency' => [
                'code' => strtoupper($currency),
                'symbol' => $this->currencySymbol($currency),
            ],
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('error'),
            'currentSubscription' => $current ? $this->subscriptionPayload($current) : null,
            'plans' => $plans
                ->map(fn (SubscriptionPlan $plan): array => $this->planPayload($plan, $current))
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

            $this->billing->activateDemoSubscription($user, $plan);

            return redirect()->route('billing.index')
                ->with('status', 'Demo subscription activated. Polar keys are not set in this environment.');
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

        if (is_string($subscriptionId) && $subscriptionId !== '') {
            try {
                $synced = $this->billing->syncSubscription(
                    $this->billing->retrieveSubscription($subscriptionId),
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if ($synced !== null && in_array($synced->status, ['active', 'trialing'], true)) {
            return redirect()->route('billing.index')->with('status', 'Your subscription is active.');
        }

        return redirect()->route('billing.index')
            ->with('status', 'Payment received. Your subscription will activate shortly.');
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

    private function activeSubscription(User $user): ?UserSubscription
    {
        return $user->subscriptions()
            ->with('plan')
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(UserSubscription $subscription): array
    {
        $isPolar = $subscription->isPolar();
        $isRecurring = filled($subscription->polar_subscription_id);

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
            'isActive' => in_array($subscription->status, ['active', 'trialing', 'past_due'], true),
            'isPolar' => $isPolar,
            'canManagePortal' => $isRecurring && $this->billing->isConfigured(),
            'canCancelLocal' => ! $isRecurring && in_array($subscription->status, ['active', 'trialing', 'past_due'], true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function planPayload(SubscriptionPlan $plan, ?UserSubscription $current): array
    {
        $price = (float) $plan->price;
        $symbol = $this->currencySymbol($this->billing->currency());
        $decimals = $price === floor($price) ? 0 : 2;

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
            'isCurrent' => $current !== null
                && $current->subscription_plan_id === $plan->id
                && in_array($current->status, ['active', 'trialing', 'past_due'], true),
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
