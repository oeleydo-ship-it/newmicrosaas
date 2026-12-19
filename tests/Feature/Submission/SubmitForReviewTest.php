<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Submission\Actions\SubmitForReview;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Scout\EngineManager;
use Tests\Support\SpyEngine;

beforeEach(function () {
    Queue::fake();
    Notification::fake();
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);
});

function editPayload(array $over = []): array
{
    return $over + [
        'name' => 'Acme Notes', 'tagline' => 'Notes for teams', 'description' => "Line one.\n\nLine two.",
        'categories' => [], 'tags' => ['notes', 'teams'], 'features' => ['Realtime sync', 'Markdown'],
        'pricing_model' => 'freemium', 'links' => [['label' => 'GitHub', 'url' => 'https://github.com/acme']],
        'alternatives_to' => ['Evernote'],
        // Required for new listings (DealDescription); a promo code stays optional.
        'promo_description' => '20% off the first year for directory visitors',
    ];
}

test('at least one alternative is required unless the product is declared unique', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload(['alternatives_to' => []]))
        ->assertStatus(422)->assertJsonValidationErrors('alternatives_to');
    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload(['alternatives_to' => ['  ']]))
        ->assertStatus(422)->assertJsonValidationErrors('alternatives_to');
    expect(Product::count())->toBe(0);

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload(['alternatives_to' => ['Notion'], 'is_unique' => true]))->assertRedirect();
    $product = Product::sole();
    expect($product->is_unique)->toBeTrue()->and($product->alternatives_to)->toBe([]);
});

test('submitting creates a pending product owned by nobody verified, recorded as submitted by the user', function () {
    $this->seed(\Database\Seeders\CategorySeeder::class);
    $cat = Category::firstOrFail();
    $owner = roleUser('user');
    $s = readySubmission($owner, ['domain' => 'www.acme-notes.com']);

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload(['categories' => [$cat->id], 'website_url' => 'https://evil.example/']))
        ->assertRedirect("/submissions/{$s->id}/progress");

    $p = Product::sole();
    expect($p->status)->toBe(ProductStatus::Pending)
        ->and($p->owner_id)->toBeNull()->and($p->submitted_by)->toBe($owner->id)
        ->and($p->name)->toBe('Acme Notes')->and($p->slug)->toBe('acme-notes')
        ->and($p->tagline)->toBe('Notes for teams')->and($p->description)->toBe("Line one.\n\nLine two.")
        ->and($p->website_url)->toBe($s->normalized_url)            // never the edited/posted one
        ->and($p->website_host)->toBe('acme-notes.com')
        ->and($p->pricing_model)->toBe('freemium')->and($p->product_type)->toBe('saas')
        ->and($p->published_at)->toBeNull()
        ->and($p->categories->pluck('id')->all())->toBe([$cat->id])
        ->and($p->tags->pluck('slug')->sort()->values()->all())->toBe(['notes', 'teams'])
        ->and($p->features->pluck('title')->all())->toBe(['Realtime sync', 'Markdown'])
        ->and($p->links->map->only(['label', 'url'])->all())->toBe([['label' => 'GitHub', 'url' => 'https://github.com/acme']]);

    $s->refresh();
    expect($s->status)->toBe(SubmissionStatus::Submitted)->and($s->product_id)->toBe($p->id)->and($s->submitted_at)->not->toBeNull();
    expect(AuditLog::where('action', 'submission.submitted')->count())->toBe(1);
    expect(SpyEngine::$indexed)->not->toHaveKey($p->id); // pending products are not searchable
    Notification::assertNothingSent();
});

test('submitting twice (double click) returns the same product and creates no second one', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload())->assertRedirect();
    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload(['name' => 'Changed Later']))->assertRedirect();

    expect(Product::count())->toBe(1)->and(Product::sole()->name)->toBe('Acme Notes');
    expect(AuditLog::where('action', 'submission.submitted')->count())->toBe(1);

    $action = app(SubmitForReview::class);
    expect($action->handle($s->fresh(), editPayload())->id)->toBe(Product::sole()->id);
});

test('other users, admins and super admins get 404; unverified owners are sent to verify', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    foreach (['user', 'moderator', 'admin', 'super_admin'] as $role) {
        $this->actingAs(roleUser($role))->post("/submissions/{$s->id}/submit", editPayload())->assertNotFound();
    }
    auth()->logout();
    $this->post("/submissions/{$s->id}/submit", editPayload())->assertRedirect('/login');
    expect(Product::count())->toBe(0)->and($s->fresh()->status)->toBe(SubmissionStatus::Ready);

    $owner->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload())->assertRedirect('/verify-email');
});

test('only a ready submission can be submitted', function (SubmissionStatus $status) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => $status]);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload())->assertStatus(422)->assertJsonValidationErrors('submission');
    expect(Product::count())->toBe(0);
})->with([SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Failed, SubmissionStatus::Cancelled]);

test('a website listed since the extraction (race) is refused with the duplicate payload and nothing is created', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['domain' => 'racey.example.com']);
    Product::factory()->published()->create(['slug' => 'racey', 'name' => 'Racey', 'website_url' => 'https://racey.example.com/']);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload())
        ->assertStatus(409)->assertJsonPath('duplicate.published', true)->assertJsonPath('duplicate.product.slug', 'racey');

    expect(Product::count())->toBe(1)->and($s->fresh()->status)->toBe(SubmissionStatus::Ready)->and($s->fresh()->product_id)->toBeNull();
    expect(fn () => app(SubmitForReview::class)->handle($s->fresh(), editPayload()))->toThrow(DuplicateListing::class);
});

test('a pending duplicate does not leak its identity in the refusal', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['domain' => 'quiet.example.com']);
    Product::factory()->status(ProductStatus::Pending)->create(['slug' => 'secret-quiet', 'website_url' => 'https://quiet.example.com/']);

    $res = $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload())->assertStatus(409);
    expect($res->getContent())->not->toContain('secret-quiet')->and($res->json('duplicate.product'))->toBeNull();
});

test('a slug collision gets a numbered slug', function () {
    Product::factory()->published()->create(['name' => 'Acme Notes', 'slug' => 'acme-notes', 'website_url' => 'https://other.example']);
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload())->assertRedirect();

    expect(Product::where('submitted_by', $owner->id)->sole()->slug)->toBe('acme-notes-2');
});

test('a slug taken between check and insert is retried', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);
    // The generator picks "acme-notes"; a competing insert grabs it first on the first attempt.
    $raced = false;
    Product::creating(function (Product $p) use (&$raced) {
        if (! $raced && $p->submitted_by !== null) {
            $raced = true;
            \Illuminate\Support\Facades\DB::table('products')->insert(['name' => 'Rival', 'slug' => 'acme-notes', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload())->assertRedirect();

    expect($raced)->toBeTrue()->and(Product::where('submitted_by', $owner->id)->sole()->slug)->toBe('acme-notes-2');
});

test('text is sanitized by the listing schema: tags stripped, tags slugified and reused', function () {
    Tag::create(['name' => 'ai tools', 'slug' => 'ai-tools']);
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", editPayload([
        'name' => '<b>Acme</b> Notes', 'tagline' => "  Fast \x07 notes ",
        'tags' => ['AI Tools', 'ai-tools', '!!!', 'Notes & Co'],
    ]))->assertRedirect();

    $p = Product::sole();
    expect($p->name)->toBe('Acme Notes')->and($p->tagline)->toBe('Fast notes');
    expect($p->tags->pluck('slug')->sort()->values()->all())->toBe(['ai-tools', 'notes-co']);
    expect(Tag::where('slug', 'ai-tools')->count())->toBe(1);
    expect($p->tags->every(fn ($t) => mb_strlen($t->slug) >= 1 && mb_strlen($t->slug) <= 30 && $t->slug === strtolower($t->slug)))->toBeTrue();
});

test('server validation mirrors the listing limits and rejects bad input', function (array $over, string $errorKey) {
    $this->seed(\Database\Seeders\CategorySeeder::class);
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", editPayload($over))->assertStatus(422)->assertJsonValidationErrors($errorKey);
    expect(Product::count())->toBe(0)->and($s->fresh()->status)->toBe(SubmissionStatus::Ready);
})->with([
    'empty name' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 121)], 'name'],
    'tagline too long' => [['tagline' => str_repeat('a', 161)], 'tagline'],
    'description too long' => [['description' => str_repeat('a', 3001)], 'description'],
    'too many tags' => [['tags' => array_map(fn ($i) => "tag{$i}", range(1, 11))], 'tags'],
    'tag too long' => [['tags' => [str_repeat('a', 31)]], 'tags.0'],
    'too many features' => [['features' => array_map(fn ($i) => "f{$i}", range(1, 16))], 'features'],
    'feature too long' => [['features' => [str_repeat('a', 141)]], 'features.0'],
    'unknown category' => [['categories' => [999999]], 'categories.0'],
    'too many categories' => [['categories' => [1, 2, 3, 4, 5]], 'categories'],
    'bad pricing' => [['pricing_model' => 'gratis'], 'pricing_model'],
    'javascript link' => [['links' => [['label' => 'x', 'url' => 'javascript:alert(1)']]], 'links.0.url'],
    'userinfo link' => [['links' => [['label' => 'x', 'url' => 'https://u:p@evil.test/']]], 'links.0.url'],
    'link without label' => [['links' => [['label' => '', 'url' => 'https://ok.test/']]], 'links.0.label'],
    'missing tags key' => [['tags' => null], 'tags'],
]);

test('the action refuses text the schema rejects even when called without the form request', function () {
    $s = readySubmission(roleUser('user'));

    expect(fn () => app(SubmitForReview::class)->handle($s, editPayload(['name' => str_repeat('a', 500)])))->toThrow(ValidationException::class);
    expect(Product::count())->toBe(0);
});

test('a failure while building the product rolls everything back', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);
    \App\Domain\Catalog\Models\ProductFeature::creating(fn () => throw new RuntimeException('boom'));

    expect(fn () => app(SubmitForReview::class)->handle($s, editPayload()))->toThrow(RuntimeException::class);

    expect(Product::count())->toBe(0)->and($s->fresh()->status)->toBe(SubmissionStatus::Ready)->and($s->fresh()->product_id)->toBeNull();
});

test('two users submitting the same host: one product, the second is refused as a duplicate', function () {
    $a = roleUser('user');
    $b = roleUser('user');
    $sa = readySubmission($a, ['domain' => 'shared-host.example.com']);
    $sb = readySubmission($b, ['domain' => 'shared-host.example.com']);

    $this->actingAs($a)->post("/submissions/{$sa->id}/submit", editPayload())->assertRedirect();
    $this->actingAs($b)->postJson("/submissions/{$sb->id}/submit", editPayload(['name' => 'Other Name']))->assertStatus(409);

    expect(Product::count())->toBe(1)->and($sb->fresh()->status)->toBe(SubmissionStatus::Ready);
});

test('the per-host advisory lock is taken before the duplicate lookup, inside the transaction', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['domain' => 'locked.example.com']);
    $log = [];
    \Illuminate\Support\Facades\DB::listen(function ($q) use (&$log) {
        $log[] = ['sql' => $q->sql, 'tx' => \Illuminate\Support\Facades\DB::transactionLevel(), 'bindings' => $q->bindings];
    });

    app(SubmitForReview::class)->handle($s, editPayload());

    $lock = collect($log)->search(fn ($e) => str_contains($e['sql'], 'pg_advisory_xact_lock'));
    $lookup = collect($log)->search(fn ($e) => str_contains($e['sql'], '"products"') && str_contains($e['sql'], 'website_host') && str_contains($e['sql'], 'select'));
    expect($lock)->not->toBeFalse()->and($lookup)->not->toBeFalse()->and($lock)->toBeLessThan($lookup)
        ->and($log[$lock]['tx'])->toBeGreaterThan(0)
        ->and($log[$lock]['bindings'][0])->toBe('product-host:locked.example.com');
});
