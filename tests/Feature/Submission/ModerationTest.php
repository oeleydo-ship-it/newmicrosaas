<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Submission\Actions\ApproveSubmission;
use App\Domain\Submission\Actions\RejectSubmission;
use App\Domain\Submission\Actions\SubmitForReview;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Jobs\PublishSubmissionAssets;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use App\Notifications\ProductApproved;
use App\Notifications\ProductRejected;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\EngineManager;
use Tests\Support\SpyEngine;

beforeEach(function () {
    Cache::flush();
    Storage::fake('s3');
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);
});

/** A submission the user has sent for review: ready -> SubmitForReview -> pending product. */
function submittedListing(?User $owner = null, array $over = []): Submission
{
    $s = readySubmission($owner ?? roleUser('user'), $over);
    app(SubmitForReview::class)->handle($s, [
        'name' => $over['name'] ?? 'Acme Notes', 'tagline' => 'Notes for teams', 'description' => 'A note app.', 'categories' => [],
        'tags' => ['notes'], 'features' => ['Sync'], 'pricing_model' => 'free', 'links' => [],
    ]);

    return $s->fresh();
}

// ----------------------------------------------------------------------------------- authorization

test('the queue and decisions are for moderators, admins and super admins only', function () {
    $s = submittedListing();

    $this->get('/admin/submissions')->assertRedirect('/login');
    foreach (['user', 'product_owner'] as $role) {
        $u = roleUser($role);
        $this->actingAs($u)->get('/admin/submissions')->assertForbidden();
        $this->actingAs($u)->get("/admin/submissions/{$s->id}")->assertForbidden();
        $this->actingAs($u)->post("/admin/submissions/{$s->id}/approve")->assertForbidden();
        $this->actingAs($u)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam'])->assertForbidden();
    }
    foreach (['moderator', 'admin', 'super_admin'] as $role) {
        $this->actingAs(roleUser($role))->get('/admin/submissions')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Submissions/Index'));
    }
    expect($s->fresh()->status)->toBe(SubmissionStatus::Submitted);
});

// ----------------------------------------------------------------------------------- queue + show

test('the queue lists submitted listings oldest first with flags, filters and pagination', function () {
    $a = submittedListing(null, ['name' => 'Alpha', 'confidence' => ['name' => ['source' => 'meta', 'confidence' => 0.2]], 'flags' => ['unknown_category']]);
    $b = submittedListing(null, ['name' => 'Beta', 'confidence' => ['name' => ['source' => 'json_ld', 'confidence' => 0.9]]]);
    $a->update(['submitted_at' => now()->subDays(3)]);
    $b->update(['submitted_at' => now()->subDay()]);
    readySubmission(); // never submitted: not in the queue

    $mod = roleUser('moderator');
    $this->actingAs($mod)->get('/admin/submissions')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('submissions.data', 2)
        ->where('submissions.data.0.id', $a->id)
        ->where('submissions.data.0.flags.low_confidence', ['name'])
        ->where('submissions.data.0.flags.unmapped_category', true)
        ->where('submissions.data.1.flags.low_confidence', [])
        ->where('filters.status', 'submitted'));

    $this->actingAs($mod)->get('/admin/submissions?from='.now()->subDays(2)->toDateString())
        ->assertInertia(fn (Assert $p) => $p->has('submissions.data', 1)->where('submissions.data.0.id', $b->id));
    $this->actingAs($mod)->get('/admin/submissions?status=approved')->assertInertia(fn (Assert $p) => $p->has('submissions.data', 0));
    $this->actingAs($mod)->get('/admin/submissions?status=bogus&from=not-a-date')->assertOk();
});

test('duplicate suspicion flags a same-named product', function () {
    submittedListing(null, ['name' => 'Twin']);
    Product::factory()->published()->create(['name' => 'twin', 'website_url' => 'https://other-site.example']);

    $this->actingAs(roleUser('moderator'))->get('/admin/submissions')
        ->assertInertia(fn (Assert $p) => $p->where('submissions.data.0.flags.duplicate_suspicion', true));
});

test('the queue is paginated', function () {
    foreach (range(1, 22) as $i) {
        submittedListing(null, ['name' => "Product {$i}"]);
    }
    $this->actingAs(roleUser('moderator'))->get('/admin/submissions')->assertInertia(fn (Assert $p) => $p->has('submissions.data', 20)->where('submissions.total', 22));
});

test('the detail page shows the full submission, sources, assets and history; unsubmitted ones are 404', function () {
    $s = submittedListing();
    $this->actingAs(roleUser('moderator'))->get("/admin/submissions/{$s->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Admin/Submissions/Show')
        ->where('product.name', 'Acme Notes')->where('submission.status', 'submitted')
        ->where('can.moderate', true)->has('sources', 1)->has('history', 1)->has('presets')
        ->missing('submission.user_id'));

    $this->actingAs(roleUser('moderator'))->get('/admin/submissions/'.readySubmission()->id)->assertNotFound();
});

// ----------------------------------------------------------------------------------- approval

test('approving publishes the product everywhere, notifies once, and audits', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $mod = roleUser('moderator');
    HomeFeed::build();

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/approve")->assertRedirect('/admin/submissions');

    $p = Product::sole()->refresh();
    $s->refresh();
    expect($p->status)->toBe(ProductStatus::Published)->and($p->published_at)->not->toBeNull()
        ->and($s->status)->toBe(SubmissionStatus::Approved)->and($s->reviewed_by)->toBe($mod->id)->and($s->reviewed_at)->not->toBeNull()
        ->and(Cache::has(HomeFeed::KEY))->toBeFalse()
        ->and(SpyEngine::$indexed)->toHaveKey($p->id);
    expect(AuditLog::where('action', 'product.approved')->count())->toBe(1);

    Notification::assertSentToTimes($owner, ProductApproved::class, 1);
    Notification::assertNothingSentTo($mod);
});

test('an approved product is visible on the homepage and in the directory', function () {
    $s = submittedListing(null, ['name' => 'Visible Thing']);

    $this->get('/products')->assertInertia(fn (Assert $p) => $p->where('products.total', 0));
    $this->actingAs(roleUser('moderator'))->post("/admin/submissions/{$s->id}/approve")->assertRedirect();
    auth()->logout();

    $this->get('/products')->assertOk()->assertInertia(fn (Assert $p) => $p->where('products.total', 1)->where('products.data.0.name', 'Visible Thing'));
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('feed.recent.0.name', 'Visible Thing'));
    $this->get('/products/'.Product::sole()->slug)->assertOk();
});

test('approving twice in a row is a no-op the second time: no second notification, audit row or index call', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $mod = roleUser('moderator');

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/approve")->assertRedirect('/admin/submissions');
    $calls = count(SpyEngine::$calls);
    $second = $this->actingAs($mod)->post("/admin/submissions/{$s->id}/approve");

    $second->assertRedirect("/admin/submissions/{$s->id}")->assertSessionHas('toast.message', 'Already approved. Nothing changed.');
    Notification::assertSentToTimes($owner, ProductApproved::class, 1);
    expect(AuditLog::where('action', 'product.approved')->count())->toBe(1)->and(count(SpyEngine::$calls))->toBe($calls);
});

test('a racing second moderator holding a stale copy cannot approve again', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $stale = Submission::find($s->id); // both moderators loaded it as "submitted"
    $alsoStale = Submission::find($s->id);
    $m1 = roleUser('moderator');
    $m2 = roleUser('moderator');

    $first = app(ApproveSubmission::class)->handle($m1, $stale);
    $second = app(ApproveSubmission::class)->handle($m2, $alsoStale);

    expect($first->applied)->toBeTrue()->and($second->applied)->toBeFalse();
    Notification::assertSentToTimes($owner, ProductApproved::class, 1);
    expect(AuditLog::where('action', 'product.approved')->count())->toBe(1)->and(Submission::find($s->id)->reviewed_by)->toBe($m1->id);
});

test('the admin product list approve route is the same single path (one notification)', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $mod = roleUser('moderator');
    $product = Product::sole();

    $this->actingAs($mod)->post("/admin/products/{$product->id}/approve")->assertRedirect();
    $this->actingAs($mod)->post("/admin/products/{$product->id}/approve")->assertRedirect();

    expect($s->fresh()->status)->toBe(SubmissionStatus::Approved)->and($product->fresh()->status)->toBe(ProductStatus::Published);
    Notification::assertSentToTimes($owner, ProductApproved::class, 1);
});

// Only a super admin may decide on a submission of their own (covered in TeamModerationOAuthTest).
test('moderators and admins cannot approve or reject their own submission', function (string $role) {
    Notification::fake();
    $self = roleUser($role);
    $s = submittedListing($self);
    $product = Product::sole();

    $this->actingAs($self)->post("/admin/submissions/{$s->id}/approve")->assertForbidden();
    $this->actingAs($self)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam'])->assertForbidden();
    $this->actingAs($self)->post("/admin/products/{$product->id}/approve")->assertForbidden();
    $this->actingAs($self)->post("/admin/products/{$product->id}/reject", ['reason' => 'nope'])->assertForbidden();

    expect($s->fresh()->status)->toBe(SubmissionStatus::Submitted)->and($product->fresh()->status)->toBe(ProductStatus::Pending);
    Notification::assertNothingSent();
    expect(fn () => app(ApproveSubmission::class)->handle($self, $s))->toThrow(AuthorizationException::class);

    // ...and a different moderator can.
    $this->actingAs(roleUser('moderator'))->post("/admin/submissions/{$s->id}/approve")->assertRedirect();
    expect($product->fresh()->status)->toBe(ProductStatus::Published);
})->with(['moderator', 'admin']);

test('only submitted listings can be approved', function () {
    $s = readySubmission();
    $this->actingAs(roleUser('moderator'))->post("/admin/submissions/{$s->id}/approve")->assertSessionHasErrors('status');
    expect(Product::count())->toBe(0);
});

test('approval publishes the chosen assets under products/{id}/ and only then are they served', function () {
    $owner = roleUser('user');
    Storage::disk('s3')->put('submissions/0/logo-aaaa.webp', 'RIFFlogoWEBP');
    Storage::disk('s3')->put('submissions/0/screenshot-desktop-bbbb.webp', 'RIFFshotWEBP');
    $s = submittedListing($owner, ['assets' => [
        'screenshots' => ['desktop' => ['path' => 'submissions/0/screenshot-desktop-bbbb.webp', 'width' => 1, 'height' => 1, 'bytes' => 1, 'mime' => 'image/webp']],
        'images' => ['logo' => ['path' => 'submissions/0/logo-aaaa.webp', 'width' => 1, 'height' => 1, 'bytes' => 1, 'mime' => 'image/webp', 'source_url' => null]],
        'chosen_logo' => ['kind' => 'logo', 'reason' => 'logo_at_least_128px'], 'skipped' => [],
    ]]);
    $product = Product::sole();

    // Pending: no public copy, no public route.
    expect($product->logo_path)->toBeNull();
    $this->get("/media/products/{$product->id}/logo-0123456789abcdef.webp")->assertNotFound();
    $this->get("/submissions/{$s->id}/assets/logo")->assertRedirect('/login');

    // QUEUE_CONNECTION=sync in tests: the PublishSubmissionAssets job runs inside the approval.
    $this->actingAs(roleUser('moderator'))->post("/admin/submissions/{$s->id}/approve")->assertRedirect();
    PublishSubmissionAssets::dispatchSync($s->id); // idempotent: running it again changes nothing
    auth()->logout();

    $product->refresh();
    expect($product->logo_path)->toStartWith("products/{$product->id}/logo-")->and($product->images()->count())->toBe(1);
    Storage::disk('s3')->assertExists($product->logo_path);

    $url = ProductCardPresenter::logoUrl($product->logo_path);
    expect($url)->toBe('/media/'.$product->logo_path);
    $res = $this->get($url)->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('image/webp')->and($res->headers->get('Cache-Control'))->toContain('public');

    // The private submission copy stays private and a suspended product is no longer served.
    $this->get("/submissions/{$s->id}/assets/logo")->assertRedirect('/login');
    $product->update(['status' => ProductStatus::Suspended]);
    $this->get($url)->assertNotFound();
});

test('media paths are strictly validated', function () {
    $p = Product::factory()->published()->create();
    foreach (['logo.webp', 'logo-XYZ.webp', 'secret-0123456789abcdef.webp', 'logo-0123456789abcdef.png', 'logo-0123456789abcdef.webp.php'] as $f) {
        $this->get("/media/products/{$p->id}/{$f}")->assertNotFound();
    }
});

// ----------------------------------------------------------------------------------- rejection

test('rejecting stores the reason, marks product and submission rejected and notifies once', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $mod = roleUser('moderator');

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'low_quality', 'note' => 'Needs real screenshots.'])->assertRedirect('/admin/submissions');

    $s->refresh();
    $reason = config('submission.rejection_presets.low_quality').' Needs real screenshots.';
    expect($s->status)->toBe(SubmissionStatus::Rejected)->and($s->rejection_reason)->toBe($reason)->and($s->reviewed_by)->toBe($mod->id)
        ->and(Product::sole()->status)->toBe(ProductStatus::Rejected);
    expect(AuditLog::where('action', 'product.rejected')->sole()->meta['reason'])->toBe($reason);
    Notification::assertSentToTimes($owner, ProductRejected::class, 1);
    Notification::assertSentTo($owner, ProductRejected::class, fn ($n) => $n->reason === $reason);
});

test('double-clicking reject sends one notification', function () {
    Notification::fake();
    $owner = roleUser('user');
    $s = submittedListing($owner);
    $mod = roleUser('moderator');

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam'])->assertRedirect('/admin/submissions');
    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam'])
        ->assertRedirect("/admin/submissions/{$s->id}")->assertSessionHas('toast.message', 'Already rejected. Nothing changed.');

    Notification::assertSentToTimes($owner, ProductRejected::class, 1);
    expect(AuditLog::where('action', 'product.rejected')->count())->toBe(1);
});

test('rejection needs a valid preset; "other" needs a note; notes are capped at 500', function () {
    $s = submittedListing();
    $mod = roleUser('moderator');

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", [])->assertSessionHasErrors('preset');
    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'because'])->assertSessionHasErrors('preset');
    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'other'])->assertSessionHasErrors('note');
    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam', 'note' => str_repeat('x', 501)])->assertSessionHasErrors('note');
    expect($s->fresh()->status)->toBe(SubmissionStatus::Submitted);

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'other', 'note' => str_repeat('x', 500)])->assertRedirect();
    expect($s->fresh()->rejection_reason)->toBe(str_repeat('x', 500));
});

test('an approved submission cannot then be rejected through the queue', function () {
    $s = submittedListing();
    $mod = roleUser('moderator');
    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/approve")->assertRedirect();

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/reject", ['preset' => 'spam'])->assertSessionHasErrors('status');
    expect(Product::sole()->status)->toBe(ProductStatus::Published);
});

// ----------------------------------------------------------------------------------- notifications

test('the database and mail notifications are queued, user-safe and link to the right place', function () {
    $owner = roleUser('user');
    $s = submittedListing($owner, ['name' => 'Evil [click](http://evil.test) Co']);
    $mod = roleUser('moderator');

    $this->actingAs($mod)->post("/admin/submissions/{$s->id}/approve")->assertRedirect();

    $db = $owner->notifications()->sole();
    expect($db->data['kind'])->toBe('product_approved')->and($db->data['url'])->toBe('/products/'.Product::sole()->slug)
        ->and($db->data['message'])->not->toContain('](');

    $notification = new ProductApproved(1, 'Evil [click](http://evil.test) <b>Co</b>', 'x');
    expect($notification)->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class)->and($notification->via($owner))->toBe(['mail', 'database']);
    $mail = $notification->toMail($owner);
    expect(implode(' ', $mail->introLines))->not->toContain('](')->and(implode(' ', $mail->introLines))->not->toContain('<b>')->and($mail->actionUrl)->toBe(url('/products/x'));
});

test('the rejection notification carries the moderator reason and links to the dashboard', function () {
    $owner = roleUser('user');
    $s = submittedListing($owner);
    app(RejectSubmission::class)->handle(roleUser('moderator'), $s, 'Not a product.');

    $db = $owner->notifications()->sole();
    expect($db->data['kind'])->toBe('product_rejected')->and($db->data['reason'])->toBe('Not a product.')->and($db->data['url'])->toBe('/dashboard/submissions');
});

test('assets are still copied when the product was suspended before the queued job ran', function () {
    $owner = roleUser('user');
    Storage::disk('s3')->put('submissions/0/logo-cccc.webp', 'RIFFlogoWEBP');
    $s = submittedListing($owner, ['assets' => [
        'screenshots' => [], 'skipped' => [], 'chosen_logo' => ['kind' => 'logo', 'reason' => 'x'],
        'images' => ['logo' => ['path' => 'submissions/0/logo-cccc.webp', 'width' => 1, 'height' => 1, 'bytes' => 1, 'mime' => 'image/webp', 'source_url' => null]],
    ]]);
    $product = Product::sole();
    $product->update(['status' => ProductStatus::Suspended]);

    PublishSubmissionAssets::dispatchSync($s->id);

    $product->refresh();
    expect($product->logo_path)->toStartWith("products/{$product->id}/logo-");
    $this->get('/media/'.$product->logo_path)->assertNotFound(); // still not public while suspended
    $product->update(['status' => ProductStatus::Published]);
    $this->get('/media/'.$product->logo_path)->assertOk();
});

test('the admin product list marks a moderator\'s own submission so the UI hides approve/reject', function () {
    $mod = roleUser('moderator');
    submittedListing($mod);

    $this->actingAs($mod)->get('/admin/products?status=pending')
        ->assertInertia(fn (Assert $p) => $p->where('products.data.0.is_own_submission', true));
    $this->actingAs(roleUser('moderator'))->get('/admin/products?status=pending')
        ->assertInertia(fn (Assert $p) => $p->where('products.data.0.is_own_submission', false));
});

test('e2e:reset escapes LIKE wildcards in the allow-listed host', function () {
    config(['security.fetch_allow_hosts' => ['fixture_e2e.example.com']]);
    $keep = readySubmission(null, ['domain' => 'x.com']);
    $keep->update(['normalized_url' => 'http://fixtureXe2e.example.com/full.html']);
    $gone = readySubmission(null, ['domain' => 'x.com']);
    $gone->update(['normalized_url' => 'http://fixture_e2e.example.com/full.html']);

    $this->artisan('e2e:reset')->assertSuccessful();

    expect(Submission::find($keep->id))->not->toBeNull()->and(Submission::find($gone->id))->toBeNull();
});
