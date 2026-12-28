<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    /**
     * @var array<string, array{name: string, description: string, features: list<string>, trialText: string}>
     */
    private const TIER_DEFAULTS = [
        'pro' => [
            'name' => 'Pro',
            'description' => 'Full control over your finances.',
            'features' => [
                'Unlimited transactions',
                'Advanced dashboard & analytics',
                'Unlimited financial goals',
                'CSV import & export',
                'Priority email support',
                'Recurring automation',
                'Custom categories & envelopes',
                'Multi-account sync',
            ],
            'trialText' => '14-day free trial',
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'description' => 'For teams & businesses.',
            'features' => [
                'Everything in Pro',
                'Unlimited team members',
                'Custom integrations',
                'Dedicated account manager',
                'SLA guarantee (99.9% uptime)',
                'On-premise deployment',
                'Custom reporting',
                'API access & webhooks',
            ],
            'trialText' => '',
        ],
    ];

    /**
     * Show the public pricing page with prices and tier content from the admin-managed plans.
     */
    public function __invoke(): Response
    {
        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->whereIn('slug', ['pro-monthly', 'pro-yearly', 'enterprise-monthly', 'enterprise-yearly'])
            ->get()
            ->keyBy('slug');

        $price = fn (string $slug): ?float => $plans->has($slug)
            ? (float) $plans->get($slug)->price
            : null;

        return Inertia::render('Pricing', [
            'prices' => [
                'pro' => [
                    'monthly' => $price('pro-monthly'),
                    'yearly' => $price('pro-yearly'),
                ],
                'enterprise' => [
                    'monthly' => $price('enterprise-monthly'),
                    'yearly' => $price('enterprise-yearly'),
                ],
            ],
            'tiers' => [
                'pro' => $this->tierContent('pro', $plans->get('pro-monthly'), $plans->get('pro-yearly')),
                'enterprise' => $this->tierContent('enterprise', $plans->get('enterprise-monthly'), $plans->get('enterprise-yearly')),
            ],
        ]);
    }

    /**
     * @return array{name: string, description: string, features: list<string>, trialText: string}
     */
    private function tierContent(string $key, ?SubscriptionPlan $monthly, ?SubscriptionPlan $yearly): array
    {
        $defaults = self::TIER_DEFAULTS[$key];
        $primary = $monthly ?? $yearly;

        if ($primary === null) {
            return $defaults;
        }

        $features = array_values(array_filter(
            is_array($primary->features) ? $primary->features : [],
            fn (mixed $feature): bool => is_string($feature) && filled($feature),
        ));

        $trialText = $monthly !== null
            ? (string) ($monthly->trial_text ?? '')
            : (string) ($yearly?->trial_text ?? '');

        return [
            'name' => $this->tierName($primary->name) ?: $defaults['name'],
            'description' => $this->tierDescription($primary->description) ?? $defaults['description'],
            'features' => $features,
            'trialText' => $trialText,
        ];
    }

    private function tierName(string $name): string
    {
        $clean = preg_replace('/\s+(monthly|yearly|annual|annually)$/i', '', trim($name));

        return is_string($clean) ? trim($clean) : trim($name);
    }

    private function tierDescription(?string $description): ?string
    {
        if (blank($description)) {
            return null;
        }

        $clean = preg_replace('/\s*Billed (monthly|yearly|annually)\.?\s*$/i', '', trim($description));

        return filled($clean) ? trim((string) $clean) : trim($description);
    }
}
