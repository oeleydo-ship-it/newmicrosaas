<?php

namespace App\Domain\Owner\Services;

use App\Domain\Owner\Data\VerificationResult;
use App\Domain\Owner\Models\ProductClaim;
use Illuminate\Validation\ValidationException;

/**
 * Verifies domain ownership via an email address on the product's own domain.
 * Free mailbox providers and unrelated domains are always rejected.
 */
final class DomainEmailVerifier
{
    /** @var list<string> */
    public const FREE_DOMAINS = [
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'yahoo.co.uk',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'msn.com',
        'icloud.com',
        'me.com',
        'mac.com',
        'proton.me',
        'protonmail.com',
        'aol.com',
        'mail.com',
        'yandex.com',
        'zoho.com',
        'gmx.com',
    ];

    /**
     * @throws ValidationException
     */
    public static function assertValidEmailForDomain(?string $email, string $productDomain): string
    {
        $normalized = strtolower(trim((string) $email));
        if ($normalized === '' || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([
                'verification_email' => 'Please enter a valid work email address on the product domain.',
            ]);
        }

        $at = strrpos($normalized, '@');
        $emailDomain = $at !== false ? substr($normalized, $at + 1) : '';
        $targetDomain = self::normalizeDomain($productDomain);

        if (in_array($emailDomain, self::FREE_DOMAINS, true)) {
            throw ValidationException::withMessages([
                'verification_email' => 'Free email providers cannot be used to verify domain ownership. Use an address at @'.$targetDomain.'.',
            ]);
        }

        if ($emailDomain !== $targetDomain) {
            throw ValidationException::withMessages([
                'verification_email' => 'The verification email must be on the product domain (@'.$targetDomain.').',
            ]);
        }

        return $normalized;
    }

    public static function normalizeDomain(string $host): string
    {
        $clean = strtolower(trim($host));
        if (str_starts_with($clean, 'www.')) {
            $clean = substr($clean, 4);
        }

        return rtrim($clean, '.');
    }

    public function verify(ProductClaim $claim): VerificationResult
    {
        $email = strtolower(trim((string) ($claim->verification_email ?? '')));
        if ($email === '') {
            return VerificationResult::fail('No verification email recorded for this claim.');
        }

        try {
            $validEmail = self::assertValidEmailForDomain($email, $claim->domain);
        } catch (ValidationException $e) {
            return VerificationResult::fail($e->getMessage());
        }

        $user = $claim->user;
        if ($user !== null && $user->hasVerifiedEmail() && strtolower(trim((string) $user->email)) === $validEmail) {
            return VerificationResult::ok();
        }

        return VerificationResult::fail('Your verified account email must match '.$validEmail.' to complete domain email verification.');
    }
}
