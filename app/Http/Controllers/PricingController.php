<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    /**
     * Show the public pricing page with prices from the admin-managed plans.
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
        ]);
    }
}
