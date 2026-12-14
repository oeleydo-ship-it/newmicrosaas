<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Owner\Actions\StartClaim;
use App\Domain\Owner\Enums\ClaimMethod;
use App\Domain\Owner\Enums\ClaimStatus;
use App\Domain\Owner\Jobs\VerifyClaim;
use App\Domain\Owner\Models\ProductClaim;
use App\Domain\Owner\Services\DomainEmailVerifier;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Product ownership claim initiation and verification trigger. */
class ClaimController extends Controller
{
    public function show(Request $request, string $slug): Response
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $user = $request->user();
        $host = parse_url((string) $product->website_url, PHP_URL_HOST);
        $domain = is_string($host) && $host !== '' ? DomainEmailVerifier::normalizeDomain($host) : null;

        $claim = ProductClaim::query()
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        return Inertia::render('Owner/Verify', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'website_url' => $product->website_url,
                'domain' => $domain,
                'is_owned' => $product->owner_id !== null,
                'is_owned_by_me' => $product->owner_id === $user->id,
            ],
            'claim' => $claim ? [
                'id' => $claim->id,
                'method' => $claim->method->value,
                'status' => $claim->status->value,
                'token' => $claim->token,
                'domain' => $claim->domain,
                'expected_dns_value' => $claim->expectedDnsValue(),
                'verification_file_path' => $claim->verificationFilePath(),
                'verification_email' => $claim->verification_email,
                'failure_reason' => $claim->failure_reason,
                'last_checked_at' => $claim->last_checked_at?->toIso8601String(),
                'verified_at' => $claim->verified_at?->toIso8601String(),
            ] : null,
            'user_email' => $user->email,
        ]);
    }

    public function store(Request $request, string $slug, StartClaim $startClaim): RedirectResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $validated = $request->validate([
            'method' => ['required', 'string', Rule::in(array_column(ClaimMethod::cases(), 'value'))],
            'verification_email' => ['nullable', 'email', 'max:255'],
        ]);

        $startClaim->handle(
            $request->user(),
            $product,
            $validated['method'],
            $validated['verification_email'] ?? null,
        );

        return redirect()
            ->route('owner.claim.show', ['slug' => $product->slug])
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Verification instructions generated. Complete the check below.', 'variant' => 'success']);
    }

    public function verify(Request $request, ProductClaim $claim): RedirectResponse
    {
        if ($claim->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($claim->status !== ClaimStatus::Pending) {
            return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'This claim is no longer pending.', 'variant' => 'info']);
        }

        VerifyClaim::dispatch($claim->id);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Verification check queued. Refresh in a moment to see the result.', 'variant' => 'success']);
    }
}
