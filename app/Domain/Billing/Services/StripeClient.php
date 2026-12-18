<?php

namespace App\Domain\Billing\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Minimal Stripe REST client (form-encoded, secret key auth). The host is fixed, so no user input ever picks
 * where a request goes. Errors surface as BillingUnavailable with a message that is safe to show.
 */
class StripeClient
{
    private const BASE = 'https://api.stripe.com/v1/';

    public function configured(): bool
    {
        return trim((string) config('monetization.stripe.secret')) !== '';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function post(string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        if (! $this->configured()) {
            throw new BillingUnavailable('Payments are not set up yet. Please try again later.');
        }

        $request = Http::asForm()
            ->withToken((string) config('monetization.stripe.secret'))
            ->timeout(20)
            ->acceptJson();
        if ($idempotencyKey !== null) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        try {
            return (array) $request->post(self::BASE.ltrim($path, '/'), $params)->throw()->json();
        } catch (RequestException $e) {
            report($e);
            throw new BillingUnavailable('Our payment provider could not process that request. Please try again.', previous: $e);
        } catch (\Throwable $e) {
            report($e);
            throw new BillingUnavailable('Could not reach our payment provider. Please try again.', previous: $e);
        }
    }
}
