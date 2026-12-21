<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Queue::fake());

function submitter(): User
{
    return roleUser('user');
}

test('the submit page needs a signed-in user with a verified email', function () {
    $this->get('/submit')->assertRedirect('/login');
    $this->actingAs(submitter())->get('/submit')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Submit/Index')->where('mode', 'ready'));
    $this->actingAs(roleUser('user')->forceFill(['email_verified_at' => null]))->get('/submit')
        ->assertRedirect('/verify-email');
});

test('guests posting to /submit are sent to login, unverified users to verify-email, permissionless users get 403', function () {
    $this->post('/submit', ['url' => 'https://example.com'])->assertRedirect('/login');

    $this->actingAs(User::factory()->unverified()->create())->post('/submit', ['url' => 'https://example.com'])->assertRedirect('/verify-email');
    auth()->logout();

    $this->actingAs(User::factory()->create())->post('/submit', ['url' => 'https://example.com'])->assertForbidden();
    expect(Submission::count())->toBe(0);
});

test('a user submits a url and lands on the submission page', function () {
    $user = submitter();
    $this->actingAs($user)->post('/submit', ['url' => 'https://Example.com/?utm_source=a'])->assertRedirect();

    $s = Submission::firstOrFail();
    expect($s->normalized_url)->toBe('https://example.com/')->and($s->user_id)->toBe($user->id);
    Queue::assertPushed(RunExtraction::class, 1);

    $this->get("/submissions/{$s->id}/progress")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Submit/Progress')->where('submission.id', $s->id)->where('initial.status', 'queued'));
});

test('invalid urls return 422 with a generic message, no row and no job', function (string $url) {
    $this->actingAs(submitter())->postJson('/submit', ['url' => $url])
        ->assertStatus(422)
        ->assertJsonPath('errors.url.0', "That doesn't look like a valid public website address.");

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['http://127.0.0.1', 'file:///etc/passwd', 'http://localhost', 'https://u:p@example.com']);

test('url is required and bounded', function () {
    $this->actingAs(submitter())->postJson('/submit', [])->assertJsonValidationErrors('url');
    $this->actingAs(submitter())->postJson('/submit', ['url' => 'https://a.com/'.str_repeat('a', 2100)])->assertJsonValidationErrors('url');
    $this->actingAs(submitter())->postJson('/submit', ['url' => ['x']])->assertJsonValidationErrors('url');
});

test('submitting an existing published product returns the duplicate payload without creating anything', function () {
    $p = Product::factory()->published()->create(['name' => 'Acme', 'slug' => 'acme', 'website_url' => 'https://acme.com']);

    $this->actingAs(submitter())->postJson('/submit', ['url' => 'https://www.acme.com'])
        ->assertStatus(409)
        ->assertJsonPath('duplicate.published', true)
        ->assertJsonPath('duplicate.product.slug', 'acme')
        ->assertJsonPath('duplicate.product.url', '/products/acme')
        ->assertJsonPath('duplicate.actions.request_ownership', null)
        ->assertJsonPath('duplicate.actions.suggest_edit', null);

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('an unpublished duplicate says awaiting review and exposes no product link', function () {
    Product::factory()->status(ProductStatus::Pending)->create(['slug' => 'secret-one', 'website_url' => 'https://acme.com']);

    $res = $this->actingAs(submitter())->postJson('/submit', ['url' => 'https://acme.com'])->assertStatus(409);
    $res->assertJsonPath('duplicate.published', false)->assertJsonPath('duplicate.product', null);
    expect($res->getContent())->not->toContain('secret-one');
});

test('non-ajax duplicate redirects back to the form with the payload flashed', function () {
    Product::factory()->published()->create(['slug' => 'acme', 'website_url' => 'https://acme.com']);

    $this->actingAs(submitter())->post('/submit', ['url' => 'https://acme.com'])->assertRedirect('/submit');
    $this->get('/submit')->assertInertia(fn (Assert $p) => $p->where('duplicate.product.slug', 'acme'));
});

test('ownership and suggest-edit actions appear only when their routes exist', function () {
    Product::factory()->published()->create(['slug' => 'acme', 'website_url' => 'https://acme.com']);
    config(['submission.duplicate_actions' => ['request_ownership' => 'test.claim', 'suggest_edit' => 'test.suggest']]);
    Route::get('/products/{slug}/claim', fn () => 'x')->name('test.claim');
    Route::getRoutes()->refreshNameLookups();

    $this->actingAs(submitter())->postJson('/submit', ['url' => 'https://acme.com'])
        ->assertJsonPath('duplicate.actions.request_ownership', '/products/acme/claim')
        ->assertJsonPath('duplicate.actions.suggest_edit', null);
});

test('the 11th submit within an hour is rate limited', function () {
    $user = submitter();
    for ($i = 1; $i <= 10; $i++) {
        $this->actingAs($user)->postJson('/submit', ['url' => 'http://127.0.0.1'])->assertStatus(422);
    }
    $this->actingAs($user)->postJson('/submit', ['url' => 'http://127.0.0.1'])->assertStatus(429);
});

test('the ip-wide submit limiter applies across users', function () {
    for ($i = 1; $i <= 30; $i++) {
        $this->actingAs(submitter())->postJson('/submit', ['url' => 'http://127.0.0.1']);
    }
    $this->actingAs(submitter())->postJson('/submit', ['url' => 'http://127.0.0.1'])->assertStatus(429);
});

test('analyze needs a login', function () {
    $this->postJson('/submit/analyze', ['url' => 'https://example.com'])->assertUnauthorized();
});

test('analyze reports a would-create result and writes nothing', function () {
    $this->actingAs(submitter());
    $before = DB::table('submissions')->count();

    $this->postJson('/submit/analyze', ['url' => 'https://Example.com/?utm_source=a'])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('normalized_url', 'https://example.com/')
        ->assertJsonPath('login_url', route('login'))
        ->assertJsonPath('register_url', route('register'));

    expect(DB::table('submissions')->count())->toBe($before);
    Queue::assertNothingPushed();
});

test('analyze rejects unsafe urls generically', function () {
    $this->actingAs(submitter());
    $this->postJson('/submit/analyze', ['url' => 'http://localhost'])
        ->assertStatus(422)->assertJsonPath('errors.url.0', "That doesn't look like a valid public website address.");
});

test('analyze exposes published duplicates only', function () {
    $this->actingAs(submitter());
    Product::factory()->published()->create(['slug' => 'acme', 'website_url' => 'https://acme.com']);
    Product::factory()->status(ProductStatus::Pending)->create(['website_url' => 'https://hidden.com']);
    Submission::factory()->create(['normalized_url' => 'https://someone-else.com/', 'domain' => 'someone-else.com']);

    $this->postJson('/submit/analyze', ['url' => 'https://acme.com'])->assertOk()->assertJsonPath('status', 'duplicate')->assertJsonPath('duplicate.product.slug', 'acme');

    foreach (['https://hidden.com', 'https://someone-else.com'] as $url) {
        $this->postJson('/submit/analyze', ['url' => $url])->assertOk()->assertJsonPath('status', 'ok')->assertJsonMissingPath('duplicate');
    }
});

test('the 4th analyze from one ip is rate limited', function () {
    $this->actingAs(submitter());
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/submit/analyze', ['url' => 'https://example.com'])->assertOk();
    }
    $this->postJson('/submit/analyze', ['url' => 'https://example.com'])->assertStatus(429);
});

test('only the owner and admins can view a submission', function () {
    $owner = submitter();
    $s = Submission::factory()->create(['user_id' => $owner->id]);

    $this->get("/submissions/{$s->id}")->assertRedirect('/login');
    $this->actingAs($owner)->get("/submissions/{$s->id}/progress")->assertOk();
    $this->actingAs(submitter())->get("/submissions/{$s->id}/progress")->assertNotFound();
    $this->actingAs(roleUser('admin'))->get("/submissions/{$s->id}/progress")->assertOk();
    $this->actingAs(roleUser('moderator'))->get("/submissions/{$s->id}/progress")->assertNotFound();
});

test('the submission page does not leak internals', function () {
    $owner = submitter();
    $s = Submission::factory()->create(['user_id' => $owner->id, 'status' => 'failed', 'failure_reason' => 'private_ip']);
    $s->extractionJobs()->create(['stage' => 'fetching', 'status' => 'failed', 'error_code' => 'private_ip', 'attempts' => 1]);

    // The failure code is part of the documented status payload; internals (job rows, tokens, other ids) are not.
    $res = $this->actingAs($owner)->get("/submissions/{$s->id}/progress")->assertOk();
    expect($res->getContent())->not->toContain('ai_tokens')->and($res->getContent())->not->toContain('error_code');
});

test('the submitted url is stored raw and only ever rendered escaped by the page', function () {
    $owner = submitter();
    $this->actingAs($owner)->post('/submit', ['url' => 'https://example.com/<script>alert(1)</script>']);
    $s = Submission::firstOrFail();
    // Inertia JSON-encodes props (escaped in the data-page attribute); React escapes on render.
    $res = $this->get("/submissions/{$s->id}/progress");
    expect($res->getContent())->not->toContain('<script>alert(1)</script>');
});
