<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Billing\StripeBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class BillingController extends Controller
{
    public function __construct(private readonly StripeBillingService $billing) {}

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
            'stripeEnabled' => $this->billing->isConfigured(),
            'demoMode' => ! $this->billing->isConfigured() && app()->environment(['local', 'testing']),
            'trialDays' => $this->billing->trialDays(),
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
        if ($active && filled($active->stripe_subscription_id) && $this->billing->isConfigured()) {
            return redirect()->route('billing.index')
                ->with('error', 'You already have an active subscription. Use Manage billing to change your plan.');
        }

        if (! $this->billing->isConfigured()) {
            if (! app()->environment(['local', 'testing'])) {
                return redirect()->route('billing.index')->with('error', 'Payments are not configured.');
            }

            $this->billing->activateDemoSubscription($user, $plan);

            return redirect()->route('billing.index')
                ->with('status', 'Demo subscription activated. Stripe keys are not set in this environment.');
        }

        try {
            $session = $this->billing->createCheckoutSession(
                $user,
                $plan,
                route('billing.checkout.success'),
                route('billing.checkout.cancel'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('billing.index')->with('error', 'Could not start checkout. Please try again.');
        }

        return redirect()->away($session['url']);
    }

    public function success(Request $request): RedirectResponse
    {
        $user = $request->user();
        $sessionId = (string) $request->query('session_id', '');

        if (! $this->billing->isConfigured() || $sessionId === '') {
            return redirect()->route('billing.index')->with('error', 'Could not verify the checkout session.');
        }

        try {
            $session = $this->billing->retrieveCheckoutSession($sessionId);
        } catch (Throwable) {
            return redirect()->route('billing.index')->with('error', 'Could not verify the checkout session.');
        }

        $expectedUserId = (string) ($session->metadata->user_id ?? $session->client_reference_id ?? '');
        $status = (string) ($session->status ?? '');
        $mode = (string) ($session->mode ?? '');
        $paid = ($session->payment_status ?? null) === 'paid';
        $isComplete = $status === 'complete' && ($paid || $mode === 'subscription');

        if ($expectedUserId !== (string) $user->id || ! $isComplete) {
            return redirect()->route('billing.index')->with('error', 'Your payment has not been completed yet.');
        }

        $this->billing->activateFromCheckoutSession($session, $user);

        return redirect()->route('billing.index')->with('status', 'Your subscription is active.');
    }

    public function cancel(): RedirectResponse
    {
        return redirect()->route('billing.index')
            ->with('status', 'Checkout canceled. No charge was made.');
    }

    public function portal(Request $request): RedirectResponse
    {
        $user = $request->user();
        $subscription = $user->subscriptions()
            ->whereNotNull('stripe_customer_id')
            ->latest('id')
            ->first();

        if (! $this->billing->isConfigured() || ! $subscription) {
            return redirect()->route('billing.index')
                ->with('error', 'Billing portal is not available for this subscription.');
        }

        try {
            $url = $this->billing->createBillingPortalSession(
                (string) $subscription->stripe_customer_id,
                route('billing.index'),
            );
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('billing.index')
                ->with('error', 'Could not open the billing portal. Please try again.');
        }

        return redirect()->away($url);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $subscription = $this->activeSubscription($user);

        if (! $subscription) {
            return redirect()->route('billing.index')->with('error', 'No active subscription to cancel.');
        }

        if (filled($subscription->stripe_subscription_id)) {
            return redirect()->route('billing.index')
                ->with('error', 'Use Manage billing to cancel a Stripe subscription.');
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
        $isStripe = filled($subscription->stripe_subscription_id) || filled($subscription->stripe_checkout_session_id);
        $isRecurring = filled($subscription->stripe_subscription_id);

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
            'provider' => $isStripe ? StripeBillingService::PROVIDER : 'Demo',
            'isActive' => in_array($subscription->status, ['active', 'trialing', 'past_due'], true),
            'isStripe' => $isStripe,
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
            'trialDays' => in_array((string) $plan->billing_interval, ['monthly', 'yearly'], true)
                ? $this->billing->trialDays()
                : 0,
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
