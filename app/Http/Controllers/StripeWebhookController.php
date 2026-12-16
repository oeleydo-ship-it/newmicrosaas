<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Services\StripeSignatureVerifier;
use App\Domain\Billing\Services\StripeWebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stripe webhook receiver (CSRF-exempt; verified via HMAC-SHA256 `Stripe-Signature` header).
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeWebhookProcessor $processor): JsonResponse
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret = (string) config('monetization.stripe.webhook_secret', '');
        $tolerance = (int) config('monetization.stripe.tolerance_seconds', 300);

        if (! StripeSignatureVerifier::verify($payload, $signature, $secret, $tolerance)) {
            return response()->json(['error' => 'Invalid Stripe signature.'], 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || empty($event['id']) || empty($event['type'])) {
            return response()->json(['error' => 'Malformed Stripe event payload.'], 400);
        }

        $result = $processor->process($event);

        return response()->json(['received' => true] + $result);
    }
}
