<?php

namespace App\Http\Controllers;

use App\Services\Billing\StripeBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    /**
     * Handle Stripe webhook events and keep local subscriptions in sync.
     */
    public function __invoke(Request $request, StripeBillingService $billing): JsonResponse
    {
        $webhookSecret = (string) config('services.stripe.webhook_secret', '');
        $signature = (string) $request->header('Stripe-Signature', '');

        if ($webhookSecret === '' || $signature === '') {
            return response()->json([
                'error' => 'Webhook not configured or missing signature.',
            ], 400);
        }

        try {
            $event = $billing->constructWebhookEvent($request->getContent(), $signature, $webhookSecret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response()->json([
                'error' => 'Invalid signature.',
            ], 400);
        }

        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $billing->activateFromCheckoutSession($object);
                break;

            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                $billing->syncSubscription($object);
                break;

            case 'invoice.payment_failed':
                $billing->markPaymentFailed($object);
                break;
        }

        return response()->json(['received' => true]);
    }
}
