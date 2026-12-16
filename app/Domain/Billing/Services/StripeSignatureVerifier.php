<?php

namespace App\Domain\Billing\Services;

/**
 * Verifies Stripe `Stripe-Signature` webhook headers (HMAC-SHA256 `t=...,v1=...`) with timestamp tolerance.
 */
final class StripeSignatureVerifier
{
    public static function verify(string $payload, ?string $signatureHeader, ?string $secret, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if (! is_string($secret) || $secret === '' || ! is_string($signatureHeader) || $signatureHeader === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't' && ctype_digit($kv[1])) {
                $timestamp = (int) $kv[1];
            } elseif ($kv[0] === 'v1' && $kv[1] !== '') {
                $signatures[] = $kv[1];
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $current = $now ?? time();
        if ($toleranceSeconds > 0 && abs($current - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    /** Helper for generating valid Stripe-Signature headers in tests. */
    public static function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? time();
        $sig = hash_hmac('sha256', "{$ts}.{$payload}", $secret);

        return "t={$ts},v1={$sig}";
    }
}
