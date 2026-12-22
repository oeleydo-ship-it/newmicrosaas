<?php

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Billing\Services\StripeWebhookProcessor;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Actions\CreateReview;
use App\Domain\Community\Actions\SetBookmark;
use App\Domain\Community\Actions\ToggleProductVote;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\SocialProof\Events\SocialProofActivity;
use App\Domain\SocialProof\Features;
use App\Domain\SocialProof\Models\SocialProofEvent;
use App\Domain\SocialProof\Models\SocialProofWidget;
use App\Domain\Tools\Models\SeoAudit;
use App\Domain\Tools\Models\SeoMonitor;
use App\Domain\Tools\Services\SeoAuditRunner;
use App\Models\User;
use App\Notifications\SeoScoreDropped;
use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

beforeEach(function () {
    Cache::flush();
    config(['monetization.enabled' => true, 'monetization.stripe.secret' => 'sk_test_x']);
});

function spProduct(?User $owner = null, array $attrs = []): Product
{
    $owner ??= roleUser('user');

    return Product::factory()->create($attrs + [
        'owner_id' => $owner->id,
        'status' => ProductStatus::Published,
        'published_at' => now(),
        'website_url' => 'https://acme.test',
    ]);
}

function spSubscribe(User $user, string $plan = 'owner_pro'): Subscription
{
    return Subscription::query()->create([
        'user_id' => $user->id,
        'stripe_subscription_id' => 'sub_'.uniqid(),
        'stripe_customer_id' => 'cus_'.$user->id,
        'plan' => $plan,
        'status' => 'active',
        'amount_minor' => 2900,
        'currency' => 'usd',
        'current_period_end' => now()->addMonth(),
    ]);
}

function spWidget(Product $product, array $settings = []): SocialProofWidget
{
    return SocialProofWidget::query()->create([
        'product_id' => $product->id,
        'user_id' => $product->owner_id,
        'public_key' => SocialProofWidget::newKey(),
        'enabled' => true,
        'settings' => array_replace_recursive(\App\Domain\SocialProof\Services\WidgetSettings::defaults(), $settings),
    ]);
}

/** The JSON the embed script carries. */
function spScriptData(string $js): array
{
    preg_match('/var D = (\{.*?\});\r?\n/s', $js, $m);

    return json_decode($m[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
}

function spFakeSite(array $steps): void
{
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), new FakeTransport($steps, true)));
}

// ---------------------------------------------------------------- plans

it('has 16 social-proof features and resolves each plan', function () {
    $f = app(PlanFeatures::class);

    expect(Features::keys())->toHaveCount(16)
        ->and($f->describe('free')['social_proof_features'])->toBe(['upvotes', 'reviews', 'rating_summary', 'position', 'theme', 'timing'])
        ->and($f->describe('owner_pro')['social_proof_features'])->toBe(Features::keys())
        ->and($f->describe('starter')['uptime_interval_minutes'])->toBe(15)
        ->and($f->describe('business')['uptime_interval_minutes'])->toBe(1)
        ->and($f->describe('free')['uptime_monitoring'])->toBeFalse();
});

// ---------------------------------------------------------------- client billing

it('shows the billing page with the four plans and the user usage', function () {
    $user = roleUser('user');
    spProduct($user);

    $this->actingAs($user)->get('/dashboard/billing')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Dashboard/Billing')
        ->has('plans', 4)
        ->where('current.plan', 'free')
        ->where('usage.products', 1)
        ->where('can_purchase', true));
});

it('starts a Stripe Checkout subscription for the chosen plan', function () {
    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
    $user = roleUser('user');

    $this->actingAs($user)->post('/dashboard/billing/checkout', ['plan' => 'starter'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_1');

    Http::assertSent(function ($request) use ($user) {
        parse_str($request->body(), $p);

        return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_x')
            && $p['mode'] === 'subscription'
            && $p['metadata']['plan'] === 'starter'
            && $p['metadata']['user_id'] === (string) $user->id
            && $p['metadata']['kind'] === 'owner_subscription'
            && $p['line_items'][0]['price_data']['unit_amount'] === '900'
            && $p['line_items'][0]['price_data']['recurring']['interval'] === 'month'
            && $p['customer_email'] === $user->email;
    });
});

it('refuses checkout while monetization is off, for unknown plans, and when a plan is already active', function () {
    Http::fake();
    $user = roleUser('user');

    $this->actingAs($user)->post('/dashboard/billing/checkout', ['plan' => 'nope'])->assertSessionHasErrors('plan');

    config(['monetization.enabled' => false]);
    $this->actingAs($user)->post('/dashboard/billing/checkout', ['plan' => 'starter'])->assertSessionHasErrors('billing');

    config(['monetization.enabled' => true]);
    spSubscribe($user, 'starter');
    $this->actingAs($user)->post('/dashboard/billing/checkout', ['plan' => 'business'])->assertSessionHasErrors('billing');

    Http::assertNothingSent();
});

it('activates the plan from the Stripe webhook without creating a sponsored placement', function () {
    $user = roleUser('user');

    app(StripeWebhookProcessor::class)->process([
        'id' => 'evt_sub_1',
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_1', 'subscription' => 'sub_1', 'customer' => 'cus_9', 'amount_total' => 900, 'currency' => 'usd',
            'metadata' => ['user_id' => (string) $user->id, 'plan' => 'starter', 'kind' => 'owner_subscription'],
        ]],
    ]);

    $sub = Subscription::sole();
    expect($sub->plan)->toBe('starter')
        ->and($sub->stripe_customer_id)->toBe('cus_9')
        ->and(DB::table('sponsored_placements')->count())->toBe(0)
        ->and(app(PlanFeatures::class)->for($user->fresh())['plan'])->toBe('starter')
        ->and(app(PlanFeatures::class)->for($user->fresh())['uptime_monitoring'])->toBeTrue();
});

it('cancels at period end through Stripe and only for the subscription owner', function () {
    Http::fake(['api.stripe.com/v1/subscriptions/*' => Http::response(['id' => 'sub_x', 'cancel_at_period_end' => true])]);
    $user = roleUser('user');
    $sub = spSubscribe($user);

    $this->actingAs(roleUser('user'))->post("/dashboard/billing/subscriptions/{$sub->id}/cancel")->assertNotFound();
    $this->actingAs($user)->post("/dashboard/billing/subscriptions/{$sub->id}/cancel")->assertSessionHasNoErrors();

    expect($sub->fresh()->cancel_at_period_end)->toBeTrue();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscriptions/'.$sub->stripe_subscription_id) && str_contains($r->body(), 'cancel_at_period_end=true'));
    // Still has the plan until the period ends.
    expect(app(PlanFeatures::class)->for($user->fresh())['plan'])->toBe('owner_pro');
});

it('limits uptime monitors to the plan allowance', function () {
    Queue::fake();
    $owner = roleUser('user');
    spSubscribe($owner, 'starter'); // 1 monitor
    $a = spProduct($owner);
    $b = spProduct($owner, ['website_url' => 'https://b.test']);

    $this->actingAs($owner)->post("/owner/products/{$a->id}/uptime")->assertSessionHasNoErrors();
    $this->actingAs($owner)->post("/owner/products/{$b->id}/uptime")->assertSessionHasErrors('uptime');

    expect(UptimeMonitor::query()->where('enabled', true)->count())->toBe(1);
});

// ---------------------------------------------------------------- social proof: owner setup

it('lets only an owner switch social proof on and saves sanitized settings', function () {
    $owner = roleUser('user');
    spSubscribe($owner);
    $product = spProduct($owner);

    $this->actingAs(roleUser('user'))->post("/owner/products/{$product->id}/social-proof")->assertForbidden();
    $this->actingAs($owner)->post("/owner/products/{$product->id}/social-proof")->assertSessionHasNoErrors();

    $widget = SocialProofWidget::sole();
    expect($widget->public_key)->toMatch('/^sp_[a-z0-9]{24}$/');

    $settings = \App\Domain\SocialProof\Services\WidgetSettings::defaults();
    $settings['allowed_domains'] = ['https://www.Acme.test/pricing', 'not a domain'];
    $settings['include_paths'] = ['/pricing*'];
    $settings['messages'] = [['text' => '<b>30% off</b> this week', 'url' => 'javascript:alert(1)']];
    $settings['accent'] = '#00aa00';

    $this->actingAs($owner)->put("/owner/products/{$product->id}/social-proof", $settings)->assertSessionHasErrors('messages.0.url');

    $settings['messages'][0]['url'] = 'https://acme.test/deal';
    $this->actingAs($owner)->put("/owner/products/{$product->id}/social-proof", $settings)->assertSessionHasNoErrors();

    $saved = $widget->fresh()->settings;
    expect($saved['allowed_domains'])->toBe(['acme.test'])
        ->and($saved['include_paths'])->toBe(['/pricing*'])
        ->and($saved['messages'])->toEqual([['text' => '30% off this week', 'url' => 'https://acme.test/deal']])
        ->and($saved['accent'])->toBe('#00AA00');
});

it('lets the submitter of an approved, unclaimed product use social proof on their own plan', function () {
    $submitter = roleUser('user');
    spSubscribe($submitter);
    $product = spProduct($submitter, ['owner_id' => null, 'submitted_by' => $submitter->id]);
    spProduct($submitter, ['owner_id' => null, 'submitted_by' => $submitter->id, 'status' => ProductStatus::Pending]);
    spProduct(null, ['owner_id' => null, 'submitted_by' => roleUser('user')->id]);

    $this->actingAs($submitter)->get('/owner/social-proof')->assertOk()->assertInertia(fn ($page) => $page
        ->has('products', 1)
        ->where('products.0.id', $product->id)
        ->where('products.0.plan', 'owner_pro'));

    $this->actingAs($submitter)->post("/owner/products/{$product->id}/social-proof")->assertSessionHasNoErrors();
    $widget = SocialProofWidget::query()->where('product_id', $product->id)->firstOrFail();
    expect($widget->enabled)->toBeTrue();

    // The live embed follows the submitter's plan too (Pro removes the branding).
    $script = $this->get("/sp/{$widget->public_key}.js")->assertOk()->getContent();
    expect(spScriptData($script)['branded'])->toBeFalse();

    $this->actingAs(roleUser('user'))->post("/owner/products/{$product->id}/social-proof")->assertForbidden();
});

it('hands social proof over from the submitter once a verified owner claims the product', function () {
    $submitter = roleUser('user');
    $product = spProduct(roleUser('user'), ['submitted_by' => $submitter->id]);

    $this->actingAs($submitter)->get('/owner/social-proof')->assertInertia(fn ($page) => $page->has('products', 0));
    $this->actingAs($submitter)->post("/owner/products/{$product->id}/social-proof")->assertForbidden();
});

it('caps custom messages at the plan allowance', function () {
    $owner = roleUser('user');
    spSubscribe($owner, 'starter'); // 3 messages
    $product = spProduct($owner);
    spWidget($product);

    $settings = \App\Domain\SocialProof\Services\WidgetSettings::defaults();
    $settings['messages'] = array_fill(0, 4, ['text' => 'Hi', 'url' => null]);

    $this->actingAs($owner)->put("/owner/products/{$product->id}/social-proof", $settings)->assertSessionHasErrors('messages');
});

it('renders the owner page with plan-gated features', function () {
    $owner = roleUser('user');
    $product = spProduct($owner);
    spWidget($product);

    $this->actingAs($owner)->get('/owner/social-proof')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Owner/SocialProof')
        ->has('products', 1)
        ->has('feature_catalog', 16)
        ->where('products.0.allowed_features', ['upvotes', 'reviews', 'rating_summary', 'position', 'theme', 'timing'])
        ->where('products.0.widget.stats.totals.views', 0));
});

// ---------------------------------------------------------------- social proof: embed

it('serves the embed with only what the owner plan includes', function () {
    $owner = roleUser('user'); // free plan
    $product = spProduct($owner);
    $widget = spWidget($product, [
        'allowed_domains' => ['acme.test'],
        'messages' => [['text' => 'Deal', 'url' => null]],
        'position' => 'top-right',
        'include_paths' => ['/pricing'],
    ]);

    $res = $this->get("/sp/{$widget->public_key}.js")->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');
    expect($res->headers->get('Content-Type'))->toContain('application/javascript');
    $d = spScriptData($res->getContent());

    expect($d['settings']['position'])->toBe('top-right') // position is in free
        ->and($d['settings']['allowed_domains'])->toBe([]) // domain lock is not
        ->and($d['settings']['include_paths'])->toBe([])
        ->and($d['settings']['messages'])->toBe([])
        ->and($d['settings']['sources']['bookmarks'])->toBeFalse()
        ->and($d['settings']['realtime'])->toBeFalse()
        ->and($d['realtime'])->toBeNull()
        ->and($d['branded'])->toBeTrue();
});

it('keeps listing text from breaking out of the embed script', function () {
    $owner = roleUser('user');
    $product = spProduct($owner, ['name' => '</script><script>alert(1)</script>']);
    $widget = spWidget($product);

    $js = $this->get("/sp/{$widget->public_key}.js")->assertOk()->getContent();

    expect($js)->not->toContain('</script>')
        ->and(spScriptData($js)['product']['name'])->toBe('</script><script>alert(1)</script>');
});

it('returns an empty 404 script for unknown or paused widgets', function () {
    $this->get('/sp/sp_'.str_repeat('a', 24).'.js')->assertNotFound();

    $widget = spWidget(spProduct());
    $widget->update(['enabled' => false]);
    $this->get("/sp/{$widget->public_key}.js")->assertNotFound();
});

// ---------------------------------------------------------------- social proof: activity + realtime

it('records upvotes, saves and good reviews and pushes them live on a Pro plan', function () {
    Event::fake([SocialProofActivity::class]);
    $owner = roleUser('user');
    spSubscribe($owner);
    $product = spProduct($owner);
    $widget = spWidget($product);
    $fan = User::factory()->create(['name' => 'Maria Kovacs']);

    app(ToggleProductVote::class)->handle($fan, $product, true);
    app(ToggleProductVote::class)->handle($fan, $product, true); // idempotent: no second event
    app(SetBookmark::class)->handle($fan, $product, true);
    app(CreateReview::class)->handle($fan, $product, ['rating' => 5, 'title' => 'Saved us hours', 'body' => str_repeat('Great tool. ', 5)]);

    expect(SocialProofEvent::query()->pluck('type')->all())->toBe(['upvote', 'bookmark', 'review']);
    Event::assertDispatchedTimes(SocialProofActivity::class, 3);
    Event::assertDispatched(SocialProofActivity::class, fn ($e) => $e->publicKey === $widget->public_key
        && $e->broadcastOn()[0]->name === 'social-proof.'.$widget->public_key
        && ($e->item['type'] === 'review' ? $e->item['actor'] === 'Maria K.' && $e->item['rating'] === 5 : ! isset($e->item['actor'])));

    $d = spScriptData($this->get("/sp/{$widget->public_key}.js")->getContent());
    expect(collect($d['events'])->pluck('type')->all())->toBe(['review', 'bookmark', 'upvote'])
        ->and(json_encode($d))->not->toContain($fan->email);
});

it('does not record activity for products without a widget, or low ratings, and drops hidden reviews', function () {
    Event::fake([SocialProofActivity::class]);
    $fan = User::factory()->create();
    $plain = spProduct();
    app(ToggleProductVote::class)->handle($fan, $plain, true);
    expect(SocialProofEvent::count())->toBe(0);

    $product = spProduct();
    $widget = spWidget($product);
    app(CreateReview::class)->handle(User::factory()->create(), $product, ['rating' => 2, 'body' => str_repeat('Not for me. ', 5)]);
    expect(SocialProofEvent::count())->toBe(0);

    $review = app(CreateReview::class)->handle($fan, $product, ['rating' => 5, 'body' => str_repeat('Love it. ', 5)]);
    expect(SocialProofEvent::count())->toBe(1);
    DB::table('reviews')->where('id', $review->id)->update(['hidden_at' => now()]);
    Cache::flush();

    expect(spScriptData($this->get("/sp/{$widget->public_key}.js")->getContent())['events'])->toBe([]);
    // Free plan: recorded but not pushed live.
    Event::assertNotDispatched(SocialProofActivity::class);
});

// ---------------------------------------------------------------- social proof: tracking

it('counts views, impressions and clicks and feeds the live visitor count', function () {
    $owner = roleUser('user');
    spSubscribe($owner);
    $widget = spWidget(spProduct($owner));
    $key = $widget->public_key;

    foreach (['view', 'view', 'impression', 'click', 'bogus'] as $t) {
        $this->call('POST', "/sp/{$key}/track", [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode(['t' => $t]))->assertNoContent();
    }

    $row = DB::table('social_proof_daily_stats')->where('widget_id', $widget->id)->first();
    expect([$row->views, $row->impressions, $row->clicks])->toBe([2, 1, 1]);

    Cache::forget("sp:feed:v1:{$widget->product_id}");
    expect(spScriptData($this->get("/sp/{$key}.js")->getContent())['stats']['live_visitors'])->toBe(2);
});

it('ignores beacons from other domains when the widget is domain-locked', function () {
    $owner = roleUser('user');
    spSubscribe($owner);
    $widget = spWidget(spProduct($owner), ['allowed_domains' => ['acme.test']]);

    $this->call('POST', "/sp/{$widget->public_key}/track", [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => 'https://evil.test'], '{"t":"view"}')->assertNoContent();
    $this->call('POST', "/sp/{$widget->public_key}/track", [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => 'https://app.acme.test'], '{"t":"view"}')->assertNoContent();

    expect((int) DB::table('social_proof_daily_stats')->where('widget_id', $widget->id)->value('views'))->toBe(1);
});

it('accepts beacons without a CSRF token but answers 204 for unknown keys', function () {
    $this->call('POST', '/sp/sp_'.str_repeat('b', 24).'/track', [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{"t":"view"}')->assertNoContent();
    expect(DB::table('social_proof_daily_stats')->count())->toBe(0);
});

// ---------------------------------------------------------------- SEO audits

it('audits an owned listing website and enforces the daily manual limit', function () {
    $owner = roleUser('user'); // free: 1 manual audit a day
    $product = spProduct($owner);
    spFakeSite([
        ['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => ['<html lang="en"><head><title>Acme does a thing well for teams</title></head><body><h1>Acme</h1></body></html>']],
        ['status' => 404, 'headers' => ['Content-Type' => 'text/plain'], 'chunks' => ['']],
        ['status' => 404, 'headers' => ['Content-Type' => 'text/plain'], 'chunks' => ['']],
    ]);

    $this->actingAs(roleUser('user'))->post("/owner/products/{$product->id}/seo-audit")->assertForbidden();
    $this->actingAs($owner)->post("/owner/products/{$product->id}/seo-audit")->assertSessionHasNoErrors();

    $audit = SeoAudit::sole();
    expect($audit->url)->toBe('https://acme.test')
        ->and($audit->score)->toBeInt()
        ->and($audit->checks)->not->toBeEmpty()
        ->and($audit->user_id)->toBe($owner->id);

    $this->actingAs($owner)->post("/owner/products/{$product->id}/seo-audit")->assertSessionHasErrors('seo');
    expect(SeoAudit::count())->toBe(1);

    $this->actingAs($owner)->get('/owner/seo')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Owner/Seo')->where('products.0.latest.score', $audit->score)->where('limits.used_today', 1));
});

it('only schedules SEO audits on plans that include them and alerts on a score drop', function () {
    Notification::fake();
    $freeOwner = roleUser('user');
    $freeProduct = spProduct($freeOwner);
    $this->actingAs($freeOwner)->post("/owner/products/{$freeProduct->id}/seo-monitor")->assertSessionHasErrors('seo');

    $owner = roleUser('user');
    spSubscribe($owner, 'starter');
    $product = spProduct($owner);
    $this->actingAs($owner)->post("/owner/products/{$product->id}/seo-monitor")->assertSessionHasNoErrors();
    expect(SeoMonitor::sole()->next_audit_at->isAfter(now()->addDays(6)))->toBeTrue();

    SeoAudit::query()->create(['product_id' => $product->id, 'url' => 'https://acme.test', 'score' => 90, 'trigger' => 'manual', 'created_at' => now()->subDay()]);
    spFakeSite([['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => ['<html><body>nothing</body></html>']], ['status' => 404, 'chunks' => ['']], ['status' => 404, 'chunks' => ['']]]);

    $audit = app(SeoAuditRunner::class)->run($product, null, 'scheduled');

    expect($audit->score)->toBeLessThan(80);
    Notification::assertSentTo($owner, SeoScoreDropped::class);
});

it('queues due scheduled audits only for entitled owners', function () {
    Queue::fake();
    $free = spProduct();
    $paidOwner = roleUser('user');
    spSubscribe($paidOwner, 'starter');
    $paid = spProduct($paidOwner);
    foreach ([$free, $paid] as $p) {
        SeoMonitor::query()->create(['product_id' => $p->id, 'user_id' => $p->owner_id, 'enabled' => true, 'next_audit_at' => now()->subMinute()]);
    }

    $this->artisan('seo:dispatch')->assertSuccessful();

    Queue::assertPushed(\App\Domain\Tools\Jobs\RunSeoAudit::class, 1);
    Queue::assertPushed(\App\Domain\Tools\Jobs\RunSeoAudit::class, fn ($j) => $j->productId === $paid->id && $j->trigger === 'scheduled');
});

// ---------------------------------------------------------------- Reverb wiring

it('authorizes a private user channel only for that user', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => '1',
        'broadcasting.connections.reverb.options.host' => 'reverb.test',
    ]);
    app(\Illuminate\Broadcasting\BroadcastManager::class)->purge();
    require base_path('routes/channels.php');
    $me = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($me)->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-App.Models.User.{$me->id}"])->assertOk()->assertJsonStructure(['auth']);
    $this->actingAs($me)->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-App.Models.User.{$other->id}"])->assertForbidden();
});

it('sends in-app notifications over the broadcast channel when Reverb is configured', function () {
    $n = new SeoScoreDropped(1, 'Acme', 90, 70);
    $user = User::factory()->create();
    expect($n->via($user))->not->toContain('broadcast');

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.public.host' => 'ws.example.test',
    ]);
    expect($n->via($user))->toContain('broadcast')
        ->and(\App\Support\Realtime::clientConfig())->toMatchArray(['key' => 'k', 'host' => 'ws.example.test']);
});
