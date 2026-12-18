<?php

use App\Domain\Billing\Models\Subscription;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Monitoring\Jobs\CheckUptime;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\Monitoring\Services\UptimeChecker;
use App\Notifications\UptimeStatusChanged;
use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

/** Monetization on: features follow the owner's subscription. */
function growthMonetized(): void
{
    config(['monetization.enabled' => true]);
}

function growthProduct(?\App\Models\User $owner = null, array $attrs = []): Product
{
    $owner ??= roleUser('user');

    return Product::factory()->create($attrs + [
        'owner_id' => $owner->id,
        'status' => ProductStatus::Published,
        'published_at' => now(),
        'website_url' => 'https://acme.test',
    ]);
}

function growthGivePro(\App\Models\User $user): void
{
    Subscription::query()->create([
        'user_id' => $user->id,
        'stripe_subscription_id' => 'sub_'.uniqid(),
        'plan' => 'owner_pro',
        'status' => 'active',
        'amount_minor' => 2900,
        'currency' => 'usd',
        'current_period_end' => now()->addMonth(),
    ]);
}

function growthFakeSite(array $steps): FakeTransport
{
    $transport = new FakeTransport($steps, true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), $transport));

    return $transport;
}

// ---------------------------------------------------------------- uptime: plan gating

it('refuses uptime monitoring to owners on the free plan', function () {
    growthMonetized();
    Queue::fake();
    $owner = roleUser('user');
    $product = growthProduct($owner);

    $this->actingAs($owner)->post("/owner/products/{$product->id}/uptime")->assertSessionHasErrors('uptime');

    expect(UptimeMonitor::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('lets a Pro owner start monitoring their own listing website and queues the first check', function () {
    growthMonetized();
    Queue::fake();
    $owner = roleUser('user');
    growthGivePro($owner);
    $product = growthProduct($owner);

    $this->actingAs($owner)->post("/owner/products/{$product->id}/uptime", ['url' => 'http://169.254.169.254/'])->assertSessionHasNoErrors();

    $monitor = UptimeMonitor::sole();
    expect($monitor->url)->toBe('https://acme.test') // never a URL from the request
        ->and($monitor->enabled)->toBeTrue()
        ->and($monitor->interval_minutes)->toBe(5);
    Queue::assertPushed(CheckUptime::class, fn ($job) => $job->monitorId === $monitor->id);
});

it('forbids monitoring a product the user does not own', function () {
    growthMonetized();
    $intruder = roleUser('user');
    growthGivePro($intruder);
    $product = growthProduct();

    $this->actingAs($intruder)->post("/owner/products/{$product->id}/uptime")->assertForbidden();
    $this->actingAs($intruder)->delete("/owner/products/{$product->id}/uptime")->assertForbidden();
});

it('unlocks uptime for every owner while monetization is switched off', function () {
    config(['monetization.enabled' => false]);
    Queue::fake();
    $owner = roleUser('user');
    $product = growthProduct($owner);

    $this->actingAs($owner)->post("/owner/products/{$product->id}/uptime")->assertSessionHasNoErrors();
    expect(UptimeMonitor::count())->toBe(1);
});

it('dispatches due checks only for owners whose plan includes monitoring', function () {
    growthMonetized();
    Queue::fake();
    $pro = roleUser('user');
    growthGivePro($pro);
    $paid = UptimeMonitor::query()->create(['product_id' => growthProduct($pro)->id, 'url' => 'https://acme.test', 'enabled' => true]);
    $lapsed = UptimeMonitor::query()->create(['product_id' => growthProduct()->id, 'url' => 'https://acme.test', 'enabled' => true]);

    $this->artisan('uptime:dispatch')->assertSuccessful();

    Queue::assertPushed(CheckUptime::class, 1);
    Queue::assertPushed(CheckUptime::class, fn ($job) => $job->monitorId === $paid->id);
    expect($lapsed->fresh()->next_check_at->isFuture())->toBeTrue();
});

// ---------------------------------------------------------------- uptime: checker

it('records up checks, goes down after two failures and notifies the owner of each transition', function () {
    Notification::fake();
    $owner = roleUser('user');
    $monitor = UptimeMonitor::query()->create(['product_id' => growthProduct($owner)->id, 'url' => 'https://acme.test', 'enabled' => true]);

    growthFakeSite([['status' => 200, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['ok']]]);
    app(UptimeChecker::class)->check($monitor);
    expect($monitor->fresh()->status)->toBe('up');

    growthFakeSite([['status' => 503, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['down']]]);
    app(UptimeChecker::class)->check($monitor);
    expect($monitor->fresh()->status)->toBe('up'); // one failure is a blip
    app(UptimeChecker::class)->check($monitor);
    expect($monitor->fresh())->status->toBe('down')->last_status_code->toBe(503);
    Notification::assertSentTo($owner, UptimeStatusChanged::class, fn ($n) => $n->status === 'down');

    growthFakeSite([['status' => 200, 'headers' => ['content-type' => 'image/png'], 'chunks' => ['x']]]);
    app(UptimeChecker::class)->check($monitor); // a 2xx we do not read still means "up"
    expect($monitor->fresh()->status)->toBe('up');
    Notification::assertSentTo($owner, UptimeStatusChanged::class, fn ($n) => $n->status === 'up');

    expect($monitor->checks()->count())->toBe(4)
        ->and($monitor->fresh()->uptimeSince(now()->subDay()))->toBe(50.0);
});

it('never lets the checker reach a private address', function () {
    $monitor = UptimeMonitor::query()->create(['product_id' => growthProduct()->id, 'url' => 'https://acme.test', 'enabled' => true]);
    $transport = new FakeTransport([['status' => 200, 'headers' => ['content-type' => 'text/html'], 'chunks' => ['x']]], true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['10.0.0.5']]), $transport));

    $check = app(UptimeChecker::class)->check($monitor);

    expect($check->is_up)->toBeFalse()->and($check->error)->toStartWith('blocked:')->and($transport->requests)->toBe([]);
});

it('shows the live status on the public listing only while monitoring is on', function () {
    config(['monetization.enabled' => false]);
    $product = growthProduct();
    $monitor = UptimeMonitor::query()->create(['product_id' => $product->id, 'url' => 'https://acme.test', 'enabled' => true]);
    $monitor->forceFill(['status' => 'up', 'last_checked_at' => now()])->save();

    $this->get("/products/{$product->slug}")->assertInertia(fn ($page) => $page->where('product.uptime.status', 'up')->etc());

    $monitor->forceFill(['enabled' => false])->save();
    $this->get("/products/{$product->slug}")->assertInertia(fn ($page) => $page->where('product.uptime', null)->etc());
});

// ---------------------------------------------------------------- widget

it('serves the widget as cacheable JavaScript with the listing data safely escaped', function () {
    $product = growthProduct(null, ['name' => 'Evil</script><img src=x onerror=alert(1)>', 'votes_count' => 42]);

    $res = $this->get("/widgets/{$product->slug}.js")->assertOk();

    expect($res->headers->get('Content-Type'))->toContain('application/javascript')
        ->and($res->headers->get('Cache-Control'))->toContain('public')
        ->and($res->headers->get('Set-Cookie'))->toBeNull()
        ->and($res->getContent())->not->toContain('</script>')
        ->and($res->getContent())->not->toContain('<img')
        ->and($res->getContent())->toContain('"votes":42')
        ->and($res->getContent())->not->toContain('innerHTML');
});

it('limits widget styles and branding to the owner plan', function () {
    growthMonetized();
    $free = growthProduct();
    $owner = roleUser('user');
    growthGivePro($owner);
    $pro = growthProduct($owner);

    expect($this->get("/widgets/{$free->slug}.js")->getContent())->toContain('"types":["badge"]')->toContain('"branded":true');
    expect($this->get("/widgets/{$pro->slug}.js")->getContent())->toContain('"types":["badge","card","reviews"]')->toContain('"branded":false');
});

it('returns 404 for widgets of unpublished listings', function () {
    $product = growthProduct(null, ['status' => ProductStatus::Pending]);

    $this->get("/widgets/{$product->slug}.js")->assertNotFound();
    $this->get('/widgets/does-not-exist.js')->assertNotFound();
});

it('shows owners the widget and uptime pages scoped to their products', function () {
    $owner = roleUser('user');
    growthProduct($owner, ['name' => 'Mine']);
    growthProduct(null, ['name' => 'Not mine']);

    $this->actingAs($owner)->get('/owner/widgets')->assertInertia(fn ($page) => $page->component('Owner/Widgets')->has('products', 1)->where('products.0.name', 'Mine')->etc());
    $this->actingAs($owner)->get('/owner/uptime')->assertInertia(fn ($page) => $page->component('Owner/Uptime')->has('products', 1)->etc());
});
