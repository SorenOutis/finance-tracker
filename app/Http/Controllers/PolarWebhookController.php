<?php

namespace App\Http\Controllers;

use App\Services\Billing\PolarBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UnexpectedValueException;

class PolarWebhookController extends Controller
{
    /**
     * Handle Polar webhook events and keep local subscriptions in sync.
     */
    public function __invoke(Request $request, PolarBillingService $billing): JsonResponse
    {
        $webhookSecret = (string) config('services.polar.webhook_secret', '');

        if ($webhookSecret === '') {
            return response()->json([
                'error' => 'Webhook not configured.',
            ], 400);
        }

        try {
            $event = $billing->verifyWebhook(
                $request->getContent(),
                (string) $request->header('webhook-id', ''),
                (string) $request->header('webhook-timestamp', ''),
                (string) $request->header('webhook-signature', ''),
                $webhookSecret,
            );
        } catch (UnexpectedValueException) {
            return response()->json([
                'error' => 'Invalid signature.',
            ], 403);
        }

        $billing->handleEvent($event);

        return response()->json(['received' => true], 202);
    }
}
