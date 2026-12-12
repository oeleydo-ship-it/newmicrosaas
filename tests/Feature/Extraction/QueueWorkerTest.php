<?php

use App\Contracts\AiClient;
use App\Domain\Extraction\Exceptions\AiTransientException;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Services\ExtractionConcurrency;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Support\Security\SafeFetcher;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

/*
 * These tests run RunExtraction through the REAL queue worker (database queue, `queue:work --once`), so Laravel's own
 * retry logic (attempts, retryUntil, maxExceptions, failed()) is what is being exercised.
 */

beforeEach(function () {
    config([
        'queue.default' => 'database', 'submission.concurrency_store' => 'array', 'submission.max_concurrent_extractions' => 1,
        'ai.driver' => 'fake',
    ]);
    Cache::store('array')->flush();
    $this->seed(CategorySeeder::class);
    $html = file_get_contents(base_path('tests/fixtures/sites/full.html'));
    $transport = new FakeTransport([['status' => 200, 'headers' => ['content-type' => 'text/html'], 'chunks' => [$html]]], true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), $transport));
    $this->submission = Submission::factory()->create(['submitted_url' => 'https://acme.test/', 'normalized_url' => 'https://acme.test/', 'domain' => 'acme.test']);
});

/** Make the (released) job due again and run exactly one worker iteration. Returns the delay it was released with. */
function workOnce(): ?int
{
    DB::table('jobs')->update(['available_at' => time() - 1, 'reserved_at' => null]);
    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--queue' => 'default']);
    $row = DB::table('jobs')->first();

    return $row === null ? null : max(0, (int) $row->available_at - time());
}

it('does not use up retries or fail while the concurrency cap stays saturated, and then runs normally', function () {
    app(ExtractionConcurrency::class)->acquire(99999);
    RunExtraction::dispatch($this->submission->id);

    foreach (range(1, 6) as $i) { // more releases than $tries and $maxExceptions
        $delay = workOnce();
        expect($delay)->toBeGreaterThan(25)->toBeLessThanOrEqual(30)
            ->and(DB::table('failed_jobs')->count())->toBe(0)
            ->and($this->submission->refresh()->status)->toBe(SubmissionStatus::Queued)
            ->and(ExtractionJob::where('submission_id', $this->submission->id)->exists())->toBeFalse();
    }
    expect((int) DB::table('jobs')->value('attempts'))->toBeGreaterThan(5);

    app(ExtractionConcurrency::class)->release(99999);
    workOnce();

    expect($this->submission->refresh()->status)->toBe(SubmissionStatus::Ready)
        ->and(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('retries transient AI errors at 30s then 120s per real failure (even after many releases) and fails on the third', function () {
    app()->instance(AiClient::class, (new FakeAiClient)->failWith(new AiTransientException('provider 503')));
    $c = app(ExtractionConcurrency::class);
    $c->acquire(99999);
    RunExtraction::dispatch($this->submission->id);

    foreach (range(1, 4) as $i) {
        workOnce(); // releases from the saturated cap
    }
    $c->release(99999);

    $first = workOnce(); // real failure #1 after four releases: must be 30s, not an attempts-indexed 600s
    expect($first)->toBeGreaterThan(25)->toBeLessThanOrEqual(30)
        ->and($this->submission->refresh()->status)->toBe(SubmissionStatus::Processing);

    $second = workOnce(); // real failure #2
    expect($second)->toBeGreaterThan(115)->toBeLessThanOrEqual(120)->and(DB::table('failed_jobs')->count())->toBe(0);

    workOnce(); // real failure #3: the job fails and failed() runs
    $this->submission->refresh();
    expect($this->submission->status)->toBe(SubmissionStatus::Failed)->and($this->submission->failure_reason)->toBe('ai_unavailable')
        ->and(DB::table('failed_jobs')->count())->toBe(1)->and(DB::table('jobs')->count())->toBe(0)
        ->and(ExtractionJob::where('submission_id', $this->submission->id)->latest('id')->first()->attempts)->toBe(3);
});

it('fails an unexpected exception after maxExceptions (not forever) and marks the submission failed', function () {
    app()->instance(AiClient::class, (new FakeAiClient)->failWith(new RuntimeException('bug')));
    RunExtraction::dispatch($this->submission->id);

    $runs = 0;
    while (DB::table('jobs')->exists() && $runs < 10) {
        workOnce();
        $runs++;
    }

    $this->submission->refresh();
    expect($runs)->toBe(3)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and($this->submission->status)->toBe(SubmissionStatus::Failed)->and($this->submission->failure_reason)->toBe('extraction_failed')
        ->and(app(ExtractionConcurrency::class)->inUse())->toBe(0);
});
