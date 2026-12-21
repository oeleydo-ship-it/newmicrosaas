<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Enums\SubmissionStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Images\ImageFixtures;

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
});

/** A ready submission whose assets are real objects on the fake private disk. */
function submissionWithAssets($owner = null): array
{
    $owner ??= roleUser('user');
    $disk = Storage::disk('s3');
    $disk->put('submissions/0/logo-aaaa.webp', 'RIFFxxxxWEBPlogo');
    $disk->put('submissions/0/screenshot-desktop-bbbb.webp', 'RIFFxxxxWEBPshot');
    $s = readySubmission($owner, ['assets' => [
        'screenshots' => ['desktop' => ['path' => 'submissions/0/screenshot-desktop-bbbb.webp', 'width' => 10, 'height' => 10, 'bytes' => 16, 'mime' => 'image/webp']],
        'images' => ['logo' => ['path' => 'submissions/0/logo-aaaa.webp', 'width' => 10, 'height' => 10, 'bytes' => 16, 'mime' => 'image/webp', 'source_url' => 'https://x.test/l.png']],
        'chosen_logo' => ['kind' => 'logo', 'reason' => 'logo_at_least_128px'], 'skipped' => [],
    ]]);

    return [$owner, $s];
}

test('only the owner can open the preview: others get 404, guests login', function () {
    [$owner, $s] = submissionWithAssets();

    $this->get("/submissions/{$s->id}/preview")->assertRedirect('/login');
    foreach (['user', 'moderator', 'admin', 'super_admin'] as $role) {
        $this->actingAs(roleUser($role))->get("/submissions/{$s->id}/preview")->assertNotFound();
    }
    $this->actingAs($owner)->get("/submissions/{$s->id}/preview")->assertOk()->assertInertia(fn (Assert $p) => $p->component('Submit/Preview'));
});

test('the preview is not available while a submission is worked on, failed or cancelled', function (SubmissionStatus $status) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => $status]);

    $this->actingAs($owner)->get("/submissions/{$s->id}/preview")->assertRedirect("/submissions/{$s->id}/progress");
})->with([SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Failed, SubmissionStatus::Cancelled]);

test('the preview props carry the draft, provenance, options and urls but no internals', function () {
    $this->seed(\Database\Seeders\CategorySeeder::class);
    $cat = Category::where('name', 'Productivity')->firstOrFail();
    [$owner, $s] = submissionWithAssets();
    ExtractionResult::where('submission_id', $s->id)->update(['data' => array_replace_recursive(ExtractionResult::where('submission_id', $s->id)->first()->data, [
        'categories' => ['primary_slug' => $cat->slug, 'secondary_slugs' => [], 'unmatched' => ['Quantum Pets']],
    ])]);

    $res = $this->actingAs($owner)->get("/submissions/{$s->id}/preview")->assertOk();
    $res->assertInertia(fn (Assert $p) => $p
        ->where('draft.name', 'Acme Notes')
        ->where('draft.tags', ['notes', 'teams'])
        ->where('draft.features', ['Realtime sync', 'Markdown'])
        ->where('draft.pricing_model', 'freemium')
        ->where('draft.categories', [$cat->id])
        ->where('draft.links.0.label', 'Github')
        ->where('submission.website_url', $s->normalized_url)
        ->where('unmatched_categories', ['Quantum Pets'])
        ->where('provenance.name.source', 'json_ld')->where('provenance.name.confidence', 0.9)
        ->where('provenance.description.confidence', 0.3)
        ->where('provenance.tagline.source', 'ai')
        ->has('options.categories', Category::count())
        ->where('urls.submit', "/submissions/{$s->id}/submit")
        ->where('assets.logo_url', fn ($u) => str_starts_with($u, "/submissions/{$s->id}/assets/logo?v="))
        ->missing('submission.user_id'));

    expect($res->getContent())->not->toContain('submissions/0/')->and($res->getContent())->not->toContain('ai_cost');
});

test('ai and website text is passed as data, never trusted as markup', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['listing' => ['name' => '<img src=x onerror=alert(1)>Bad', 'long_description' => "<script>alert(1)</script>\nsecond line"]]);

    // The props are JSON data (React renders text nodes); the document itself carries no raw script from the draft.
    $res = $this->actingAs($owner)->get("/submissions/{$s->id}/preview")->assertOk();
    expect($res->getContent())->not->toContain('<script>alert(1)</script>');
    $res->assertInertia(fn (Assert $p) => $p->where('draft.description', "<script>alert(1)</script>\nsecond line"));
});

// ------------------------------------------------------------------------------------------------ uploads

function upload($test, $owner, $s, string $slot, UploadedFile $file)
{
    return $test->actingAs($owner)->post("/submissions/{$s->id}/assets/{$slot}", ['file' => $file], ['Accept' => 'application/json']);
}

test('a PNG logo is re-encoded to WebP, stored privately and becomes the chosen logo', function () {
    [$owner, $s] = submissionWithAssets();

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent('my logo.png', ImageFixtures::png(300, 200)))->assertOk()->assertJsonStructure(['url', 'message']);

    $assets = ExtractionResult::where('submission_id', $s->id)->first()->assets;
    $path = $assets['images']['logo']['path'];
    expect($path)->toStartWith("submissions/{$s->id}/upload-logo-")->toEndWith('.webp')
        ->and($assets['chosen_logo'])->toBe(['kind' => 'logo', 'reason' => 'user_upload'])
        ->and($assets['images']['logo']['origin'])->toBe('upload');

    $bytes = Storage::disk('s3')->get($path);
    expect(substr($bytes, 0, 4))->toBe('RIFF')->and(substr($bytes, 8, 4))->toBe('WEBP');
    expect(str_contains($bytes, 'IHDR'))->toBeFalse(); // no PNG left in there
    expect(Storage::disk('s3')->getVisibility($path))->not->toBe('public');
});

test('replacing an upload removes the previous uploaded object but keeps the pipeline objects', function () {
    [$owner, $s] = submissionWithAssets();

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent('a.png', ImageFixtures::png(100, 100)))->assertOk()->assertJsonStructure(['url', 'message']);
    $first = ExtractionResult::where('submission_id', $s->id)->first()->assets['images']['logo']['path'];
    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent('b.jpg', ImageFixtures::jpeg(120, 90)))->assertOk()->assertJsonStructure(['url', 'message']);
    $second = ExtractionResult::where('submission_id', $s->id)->first()->assets['images']['logo']['path'];

    expect($second)->not->toBe($first);
    Storage::disk('s3')->assertMissing($first);
    Storage::disk('s3')->assertExists($second);
    Storage::disk('s3')->assertExists('submissions/0/logo-aaaa.webp'); // the pipeline's own object stays
});

test('a screenshot upload replaces the desktop screenshot and its thumbnail', function () {
    [$owner, $s] = submissionWithAssets();

    upload($this, $owner, $s, 'screenshot', UploadedFile::fake()->createWithContent('shot.jpg', ImageFixtures::jpeg(1200, 800)))->assertOk()->assertJsonStructure(['url', 'message']);

    $assets = ExtractionResult::where('submission_id', $s->id)->first()->assets;
    expect($assets['screenshots']['desktop']['path'])->toContain('upload-screenshot-')
        ->and($assets['screenshots']['desktop_thumb']['path'])->toContain('upload-thumb-')
        ->and($assets['screenshots']['desktop_thumb']['width'])->toBeLessThanOrEqual(640);
});

test('non-images and mislabeled files are rejected and nothing is stored', function (string $name, string $content) {
    [$owner, $s] = submissionWithAssets();
    $before = ExtractionResult::where('submission_id', $s->id)->first()->assets;

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent($name, $content))
        ->assertStatus(422)->assertJsonValidationErrors('file');

    expect(ExtractionResult::where('submission_id', $s->id)->first()->assets)->toBe($before);
    expect(Storage::disk('s3')->allFiles("submissions/{$s->id}"))->toBe([]);
})->with([
    'html named png' => ['logo.png', '<html><script>alert(1)</script></html>'],
    'php named png' => ['logo.png', '<?php system($_GET["c"]);'],
    'text' => ['notes.txt', 'hello'],
]);

test('an svg logo is stored without anything that can run', function (string $name) {
    [$owner, $s] = submissionWithAssets();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><rect width="9" height="9"/></a></svg>';

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent($name, $svg))->assertOk();

    $logo = ExtractionResult::where('submission_id', $s->id)->first()->assets['images']['logo'];
    expect($logo['mime'])->toBe('image/svg+xml')
        ->and(Storage::disk('s3')->get($logo['path']))->toContain('<rect')->not->toContain('alert')->not->toContain('script')->not->toContain('onload');
})->with(['logo.svg', 'logo.png']);

test('an animated gif and an oversized pixel image are refused by the image pipeline', function (string $content) {
    [$owner, $s] = submissionWithAssets();

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent('x.png', $content))
        ->assertStatus(422)->assertJsonValidationErrors('file');
})->with([
    'animated gif' => fn () => ImageFixtures::gifFrames(10, 10, 3),
    'decompression bomb' => fn () => ImageFixtures::pngClaiming(30000, 30000),
]);

test('an upload above the size limit is rejected', function () {
    [$owner, $s] = submissionWithAssets();
    config(['submission.uploads.logo_max_kb' => 0]);

    upload($this, $owner, $s, 'logo', UploadedFile::fake()->createWithContent('big.png', ImageFixtures::png(200, 200)))
        ->assertStatus(422)->assertJsonValidationErrors('file');
});

test('only the owner can upload, and not after cancelling', function () {
    [$owner, $s] = submissionWithAssets();
    $png = fn () => UploadedFile::fake()->createWithContent('a.png', ImageFixtures::png());

    upload($this, roleUser('user'), $s, 'logo', $png())->assertNotFound();
    upload($this, roleUser('super_admin'), $s, 'logo', $png())->assertNotFound();
    $s->update(['status' => SubmissionStatus::Cancelled]);
    upload($this, $owner, $s, 'logo', $png())->assertStatus(422);
    $this->actingAs($owner)->post("/submissions/{$s->id}/assets/avatar", ['file' => $png()])->assertNotFound();
});

// ---------------------------------------------------------------------------- private asset streaming

test('private assets stream to the owner only, never to the public or other users', function () {
    [$owner, $s] = submissionWithAssets();

    $this->get("/submissions/{$s->id}/assets/logo")->assertRedirect('/login');
    $this->actingAs(roleUser('user'))->get("/submissions/{$s->id}/assets/logo")->assertNotFound();
    $this->actingAs(roleUser('moderator'))->get("/submissions/{$s->id}/assets/logo")->assertNotFound(); // not submitted yet

    $res = $this->actingAs($owner)->get("/submissions/{$s->id}/assets/logo")->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('image/webp')
        ->and($res->headers->get('Cache-Control'))->toContain('private')
        ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('moderators can see assets once the submission is submitted', function () {
    [$owner, $s] = submissionWithAssets();
    $s->update(['status' => SubmissionStatus::Submitted]);

    $this->actingAs(roleUser('moderator'))->get("/submissions/{$s->id}/assets/screenshot")->assertOk();
    $this->actingAs(roleUser('user'))->get("/submissions/{$s->id}/assets/screenshot")->assertNotFound();
    $this->actingAs($owner)->get("/submissions/{$s->id}/assets/avatar")->assertNotFound();
});
