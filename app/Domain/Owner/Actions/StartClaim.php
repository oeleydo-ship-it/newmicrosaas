<?php

namespace App\Domain\Owner\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Owner\Enums\ClaimMethod;
use App\Domain\Owner\Enums\ClaimStatus;
use App\Domain\Owner\Models\ProductClaim;
use App\Domain\Owner\Services\DomainEmailVerifier;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Initiates a domain ownership claim with a cryptographically random token.
 */
final class StartClaim
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, Product $product, string $method, ?string $verificationEmail = null): ProductClaim
    {
        if (! $user->hasVerifiedEmail()) {
            throw new AuthorizationException('Verify your account email before claiming a product.');
        }

        if ($product->status !== ProductStatus::Published) {
            throw ValidationException::withMessages([
                'product' => 'Only published products can be claimed.',
            ]);
        }

        if ($product->owner_id !== null && $product->owner_id !== $user->id) {
            throw ValidationException::withMessages([
                'product' => 'This product already has a verified owner.',
            ]);
        }

        $parsedMethod = ClaimMethod::tryFrom($method);
        if ($parsedMethod === null) {
            throw ValidationException::withMessages([
                'method' => 'Invalid verification method.',
            ]);
        }

        $host = parse_url((string) $product->website_url, PHP_URL_HOST);
        if (! is_string($host) || trim($host) === '') {
            throw ValidationException::withMessages([
                'product' => 'This product does not have a valid website domain to verify.',
            ]);
        }

        $domain = DomainEmailVerifier::normalizeDomain($host);

        $validatedEmail = null;
        if ($parsedMethod === ClaimMethod::DomainEmail) {
            $validatedEmail = DomainEmailVerifier::assertValidEmailForDomain($verificationEmail ?? $user->email, $domain);
        }

        // Expire any older pending claim by this same user on this product so there is one clean active token.
        ProductClaim::query()
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->where('status', ClaimStatus::Pending->value)
            ->update(['status' => ClaimStatus::Expired->value, 'updated_at' => now()]);

        return ProductClaim::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'method' => $parsedMethod,
            'status' => ClaimStatus::Pending,
            'token' => bin2hex(random_bytes(16)),
            'domain' => $domain,
            'verification_email' => $validatedEmail,
            'expires_at' => now()->addDays(7),
        ]);
    }
}
