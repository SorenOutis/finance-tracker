<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Creates the paid plans shown on the public pricing page.
 * Idempotent: safe to run repeatedly.
 */
class SubscriptionPlanSeeder extends Seeder
{
    private const PRO_FEATURES = [
        'Unlimited transactions',
        'Advanced dashboard & analytics',
        'Unlimited financial goals',
        'CSV import & export',
        'Priority email support',
        'Recurring automation',
        'Custom categories & envelopes',
        'Multi-account sync',
    ];

    private const ENTERPRISE_FEATURES = [
        'Everything in Pro',
        'Unlimited team members',
        'Custom integrations',
        'Dedicated account manager',
        'SLA guarantee (99.9% uptime)',
        'On-premise deployment',
        'Custom reporting',
        'API access & webhooks',
    ];

    public function run(): void
    {
        $plans = [
            [
                'slug' => 'pro-monthly',
                'name' => 'Pro Monthly',
                'description' => 'Full control over your finances. Billed monthly.',
                'price' => 2.00,
                'billing_interval' => 'monthly',
                'trial_text' => '14-day free trial',
                'features' => self::PRO_FEATURES,
            ],
            [
                'slug' => 'pro-yearly',
                'name' => 'Pro Yearly',
                'description' => 'Full control over your finances. Billed yearly.',
                'price' => 10.00,
                'billing_interval' => 'yearly',
                'trial_text' => '14-day free trial',
                'features' => self::PRO_FEATURES,
            ],
            [
                'slug' => 'enterprise-monthly',
                'name' => 'Enterprise Monthly',
                'description' => 'For teams and businesses. Billed monthly.',
                'price' => 5.00,
                'billing_interval' => 'monthly',
                'trial_text' => null,
                'features' => self::ENTERPRISE_FEATURES,
            ],
            [
                'slug' => 'enterprise-yearly',
                'name' => 'Enterprise Yearly',
                'description' => 'For teams and businesses. Billed yearly.',
                'price' => 20.00,
                'billing_interval' => 'yearly',
                'trial_text' => null,
                'features' => self::ENTERPRISE_FEATURES,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['slug' => $plan['slug']],
                [...$plan, 'is_active' => true],
            );
        }
    }
}
