<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Models\Role;
use App\Domain\Owner\Actions\StartClaim;
use App\Domain\Owner\Enums\ClaimStatus;
use App\Domain\Owner\Jobs\VerifyClaim;
use App\Domain\Owner\Models\ProductClaim;
use App\Domain\Owner\Models\ProductOwner;
use App\Domain\Owner\Services\DnsTxtResolver;
use App\Models\User;
use App\Support\Security\DnsResolver;
use App\Support\Security\HttpTransport;
use App\Support\Security\TransportRequest;
use App\Support\Security\TransportResult;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('approves a DNS TXT claim when the expected record is present, grants ownership and records an audit log', function () {
    $user = User::factory()->create();
    $product = Product::factory()->published()->create(['website_url' => 'https://www.acme.example', 'owner_id' => null]);

    $claim = app(StartClaim::class)->handle($user, $product, 'dns_txt');
    expect($claim->status)->toBe(ClaimStatus::Pending)
        ->and($claim->domain)->toBe('acme.example');

    $expected = $claim->expectedDnsValue();
    $this->app->bind(DnsTxtResolver::class, fn () => new class($expected) implements DnsTxtResolver
    {
        public function __construct(private string $value) {}

        public function lookupTxt(string $host): array
        {
            return $host === 'acme.example' ? [$this->value] : [];
        }
    });

    VerifyClaim::dispatchSync($claim->id);

    expect($claim->fresh()->status)->toBe(ClaimStatus::Verified)
        ->and($product->fresh()->owner_id)->toBe($user->id)
        ->and(ProductOwner::where('product_id', $product->id)->where('user_id', $user->id)->exists())->toBeTrue()
        ->and($user->fresh()->hasRole(Role::PRODUCT_OWNER))->toBeTrue()
        ->and(AuditLog::where('action', 'product.claim_verified')->where('subject_id', $product->id)->where('actor_id', $user->id)->exists())->toBeTrue();
});

it('keeps a DNS TXT claim pending when the token does not match', function () {
    $user = User::factory()->create();
    $product = Product::factory()->published()->create(['website_url' => 'https://acme.example', 'owner_id' => null]);

    $claim = app(StartClaim::class)->handle($user, $product, 'dns_txt');

    $this->app->bind(DnsTxtResolver::class, fn () => new class implements DnsTxtResolver
    {
        public function lookupTxt(string $host): array
        {
            return ['aidirectory-verify=wrong-token-value'];
        }
    });

    VerifyClaim::dispatchSync($claim->id);

    expect($claim->fresh()->status)->toBe(ClaimStatus::Pending)
        ->and($claim->fresh()->failure_reason)->not->toBeNull()
        ->and($product->fresh()->owner_id)->toBeNull()
        ->and(AuditLog::where('action', 'product.claim_verified')->count())->toBe(0);
});

it('rejects free email providers (gmail.com) and unrelated domains for domain_email claims', function () {
    $user = User::factory()->create(['email' => 'founder@gmail.com']);
    $product = Product::factory()->published()->create(['website_url' => 'https://acme.example', 'owner_id' => null]);

    $this->actingAs($user)
        ->postJson("/products/{$product->slug}/claim", [
            'method' => 'domain_email',
            'verification_email' => 'founder@gmail.com',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verification_email');

    $this->actingAs($user)
        ->postJson("/products/{$product->slug}/claim", [
            'method' => 'domain_email',
            'verification_email' => 'founder@unrelated.example',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verification_email');

    // Valid verified user on the product's own domain succeeds.
    $founder = User::factory()->create(['email' => 'founder@acme.example']);
    $claim = app(StartClaim::class)->handle($founder, $product, 'domain_email', 'founder@acme.example');
    VerifyClaim::dispatchSync($claim->id);

    expect($claim->fresh()->status)->toBe(ClaimStatus::Verified)
        ->and($product->fresh()->owner_id)->toBe($founder->id);
});

it('blocks verification file checks on private-IP hosts via SafeFetcher and approves valid public hosts', function () {
    $user = User::factory()->create();
    $privateProduct = Product::factory()->published()->create(['website_url' => 'https://internal.example', 'owner_id' => null]);
    $claimPrivate = app(StartClaim::class)->handle($user, $privateProduct, 'file');

    // Stub DNS to resolve internal.example to a private IP (10.0.0.5) -> SafeFetcher must block without calling transport!
    $transportCalled = false;
    $this->app->bind(DnsResolver::class, fn () => new class implements DnsResolver
    {
        public function resolve(string $host, float $timeout = 2.0): array
        {
            return $host === 'internal.example' ? ['10.0.0.5'] : ['93.184.216.34'];
        }
    });
    $this->app->bind(HttpTransport::class, fn () => new class($transportCalled) implements HttpTransport
    {
        public function __construct(public bool &$called) {}

        public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
        {
            $this->called = true;
            $headers = ['content-type' => 'text/plain'];
            $onHeaders(200, $headers);
            $onChunk('wrong');

            return new TransportResult(200, $headers, $request->pinnedIp);
        }
    });

    VerifyClaim::dispatchSync($claimPrivate->id);

    expect($transportCalled)->toBeFalse()
        ->and($claimPrivate->fresh()->status)->toBe(ClaimStatus::Pending)
        ->and($privateProduct->fresh()->owner_id)->toBeNull();

    // Now test a public host serving the exact token.
    $publicProduct = Product::factory()->published()->create(['website_url' => 'https://public.example', 'owner_id' => null]);
    $claimPublic = app(StartClaim::class)->handle($user, $publicProduct, 'file');
    $token = $claimPublic->token;

    $this->app->bind(HttpTransport::class, fn () => new class($token) implements HttpTransport
    {
        public function __construct(private string $token) {}

        public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
        {
            $headers = ['content-type' => 'text/plain'];
            $onHeaders(200, $headers);
            $onChunk($this->token);

            return new TransportResult(200, $headers, $request->pinnedIp);
        }
    });

    VerifyClaim::dispatchSync($claimPublic->id);

    expect($claimPublic->fresh()->status)->toBe(ClaimStatus::Verified)
        ->and($publicProduct->fresh()->owner_id)->toBe($user->id);
});

it('grants product edit ability to verified owners but denies editing or deleting user reviews', function () {
    $owner = User::factory()->create();
    $reviewer = User::factory()->create();
    $product = Product::factory()->published()->create(['website_url' => 'https://owned.example', 'owner_id' => null]);
    $review = Review::create([
        'product_id' => $product->id,
        'user_id' => $reviewer->id,
        'rating' => 4,
        'title' => 'Solid tool',
        'body' => 'Very helpful product for our daily workflow.',
    ]);

    expect($owner->can('update', $product))->toBeFalse();

    $claim = app(StartClaim::class)->handle($owner, $product, 'dns_txt');
    $expected = $claim->expectedDnsValue();
    $this->app->bind(DnsTxtResolver::class, fn () => new class($expected) implements DnsTxtResolver
    {
        public function __construct(private string $value) {}

        public function lookupTxt(string $host): array
        {
            return [$this->value];
        }
    });

    VerifyClaim::dispatchSync($claim->id);

    $owner->refresh();
    $product->refresh();

    expect($owner->can('update', $product))->toBeTrue()
        ->and($owner->can('respond', $review))->toBeTrue()
        ->and($owner->can('update', $review))->toBeFalse()
        ->and($owner->can('delete', $review))->toBeFalse();
});

it('renders the claim verification page and dispatches VerifyClaim on the queue', function () {
    Queue::fake();
    $user = User::factory()->create();
    $product = Product::factory()->published()->create(['website_url' => 'https://demo.example', 'owner_id' => null]);

    $this->actingAs($user)->get("/products/{$product->slug}/claim")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Owner/Verify')
            ->where('product.domain', 'demo.example'));

    $this->actingAs($user)->post("/products/{$product->slug}/claim", ['method' => 'dns_txt'])->assertRedirect();
    $claim = ProductClaim::sole();

    $this->actingAs($user)->post("/owner/claims/{$claim->id}/verify")->assertRedirect();
    Queue::assertPushed(VerifyClaim::class, fn (VerifyClaim $job) => $job->claimId === $claim->id);
});
