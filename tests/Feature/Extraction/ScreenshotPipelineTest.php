<?php

use App\Contracts\AiClient;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Screenshot\HttpScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Support\Security\SafeFetcher;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images\FakeScreenshotTransport;
use Tests\Support\Images\ImageFixtures;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

beforeEach(function () {
    config(['submission.concurrency_store' => 'array', 'submission.max_concurrent_extractions' => 2, 'ai.driver' => 'fake']);
    Cache::store('array')->flush();
    Storage::fake('s3');
    $this->seed(CategorySeeder::class);
    app()->instance(AiClient::class, new FakeAiClient);
});

function shotsUseFetcher(array $imageSteps): FakeTransport
{
    $html = file_get_contents(base_path('tests/fixtures/sites/full.html'));
    $script = [['status' => 200, 'headers' => ['content-type' => 'text/html; charset=utf-8'], 'chunks' => [$html]], ...$imageSteps];
    $transport = new FakeTransport($script);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), $transport));

    return $transport;
}

function shotsRun(): Submission
{
    $s = Submission::factory()->create(['submitted_url' => 'https://acme.test/', 'normalized_url' => 'https://acme.test/', 'domain' => 'acme.test']);
    app()->call([new RunExtraction($s->id), 'handle']);

    return $s->refresh();
}

function pngStep(int $w, int $h): array
{
    return ['status' => 200, 'headers' => ['content-type' => 'image/png'], 'chunks' => [ImageFixtures::png($w, $h)]];
}

it('stores screenshots and logo assets and records them on the extraction result', function () {
    shotsUseFetcher([pngStep(1200, 630), pngStep(48, 48)]); // og image, favicon (the fixture logo is an svg and is skipped)
    app()->instance(ScreenshotCapturer::class, new class implements ScreenshotCapturer
    {
        public function capture(string $finalUrl): ScreenshotResult
        {
            return new ScreenshotResult(['desktop' => ImageFixtures::png(1440, 900), 'mobile' => ImageFixtures::png(390, 844)]);
        }
    });

    $s = shotsRun();
    $r = ExtractionResult::where('submission_id', $s->id)->sole();

    expect($s->status)->toBe(SubmissionStatus::Ready)
        ->and($r->assets['screenshots']['desktop']['path'])->toStartWith("submissions/{$s->id}/screenshot-desktop-")
        ->and($r->assets['screenshots']['desktop']['width'])->toBe(1440)
        ->and($r->assets['images'])->toHaveKeys(['og_image', 'favicon'])
        ->and($r->assets['chosen_logo']['kind'])->toBe('og_image')
        ->and(collect($r->assets['skipped'])->pluck('reason')->all())->toBe(['svg_not_supported']);
    Storage::disk('s3')->assertExists($r->assets['screenshots']['mobile']['path']);
    Storage::disk('s3')->assertExists($r->assets['images']['og_image']['path']);
    expect(ExtractionJob::where('submission_id', $s->id)->sole()->screenshot_error)->toBeNull();
});

it('rerunning is idempotent: same keys, one result row', function () {
    $mk = function () {
        shotsUseFetcher([pngStep(1200, 630), pngStep(48, 48)]);
        app()->instance(ScreenshotCapturer::class, new class implements ScreenshotCapturer
        {
            public function capture(string $finalUrl): ScreenshotResult
            {
                return new ScreenshotResult(['desktop' => ImageFixtures::png(1440, 900)]);
            }
        });
    };
    $mk();
    $s = shotsRun();
    $first = ExtractionResult::where('submission_id', $s->id)->sole()->assets;

    $s->forceFill(['status' => SubmissionStatus::Processing])->save();
    $mk();
    app()->call([new RunExtraction($s->id), 'handle']);

    expect(ExtractionResult::where('submission_id', $s->id)->count())->toBe(1)
        ->and(ExtractionResult::where('submission_id', $s->id)->sole()->assets['screenshots']['desktop']['path'])->toBe($first['screenshots']['desktop']['path']);
});

it('records screenshot_error on the job when the service is down and still reaches ready', function () {
    shotsUseFetcher([pngStep(1200, 630), pngStep(48, 48)]);
    app()->instance(ScreenshotCapturer::class, new HttpScreenshotCapturer(FakeScreenshotTransport::down(), new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), token: 't'));

    $s = shotsRun();
    $job = ExtractionJob::where('submission_id', $s->id)->sole();

    expect($s->status)->toBe(SubmissionStatus::Ready)
        ->and($job->screenshot_error)->toBe('service_unavailable')
        ->and($job->status)->toBe('completed')
        ->and(ExtractionResult::where('submission_id', $s->id)->sole()->assets['screenshots']['desktop']['origin'])->toBe('og_image'); // the site's own share image stands in
});

it('records screenshot_error when the capturer throws', function () {
    shotsUseFetcher([pngStep(1200, 630)]);
    app()->instance(ScreenshotCapturer::class, new class implements ScreenshotCapturer
    {
        public function capture(string $finalUrl): ScreenshotResult
        {
            throw new RuntimeException('boom');
        }
    });

    $s = shotsRun();

    expect($s->status)->toBe(SubmissionStatus::Ready)
        ->and(ExtractionJob::where('submission_id', $s->id)->sole()->screenshot_error)->toBe('capture_exception');
});

it('does not let a broken asset step fail the submission', function () {
    shotsUseFetcher([['status' => 200, 'headers' => ['content-type' => 'image/png'], 'chunks' => ['garbage']], pngStep(10, 10)]);
    app()->instance(ScreenshotCapturer::class, new class implements ScreenshotCapturer
    {
        public function capture(string $finalUrl): ScreenshotResult
        {
            return new ScreenshotResult(['desktop' => 'garbage']);
        }
    });

    $s = shotsRun();

    expect($s->status)->toBe(SubmissionStatus::Ready);
});

it('gives the job a timeout that covers the worst case of every stage with margin', function () {
    $j = new RunExtraction(1);
    $worst = SafeFetcher::TOTAL_TIMEOUT_SECONDS + (int) config('screenshots.timeout') + (int) config('screenshots.assets_budget_seconds') + (int) config('ai.timeout');

    expect($j->timeout)->toBeGreaterThanOrEqual($worst + 30)->and(config('screenshots.timeout'))->toBe(30)->and(config('screenshots.assets_budget_seconds'))->toBe(20);
});
