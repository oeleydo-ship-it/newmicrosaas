<?php

use App\Contracts\AiClient;
use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Services\ExtractionPipeline;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Support\Security\SafeFetcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

beforeEach(function () {
    config(['submission.concurrency_store' => 'array', 'ai.driver' => 'fake']);
    Cache::store('array')->flush();
    Storage::fake('s3');
});

function cancelFixtureFetcher(): void
{
    $html = file_get_contents(base_path('tests/fixtures/sites/full.html'));
    $transport = new FakeTransport([['status' => 200, 'headers' => ['content-type' => 'text/html; charset=utf-8'], 'chunks' => [$html]]], true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), $transport));
}

function cancelSubmission(): Submission
{
    return Submission::factory()->create(['submitted_url' => 'https://acme.test/', 'normalized_url' => 'https://acme.test/', 'domain' => 'acme.test']);
}

/** An AI client that cancels the submission while the job is "in the model call", like a user clicking Cancel. */
function cancellingAi(Submission $s): AiClient
{
    return new class($s) extends FakeAiClient
    {
        public function __construct(private Submission $s) {}

        public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
        {
            Submission::whereKey($this->s->id)->update(['status' => SubmissionStatus::Cancelled->value]);

            return parent::generateListing($content, $meta);
        }
    };
}

test('a job whose submission is cancelled mid-run exits at the next stage boundary without writing results', function () {
    $s = cancelSubmission();
    cancelFixtureFetcher();
    app()->instance(AiClient::class, cancellingAi($s));

    app()->call([new RunExtraction($s->id), 'handle']);

    expect($s->fresh()->status)->toBe(SubmissionStatus::Cancelled)
        ->and(ExtractionResult::where('submission_id', $s->id)->count())->toBe(0)
        ->and(ExtractionJob::where('submission_id', $s->id)->latest('id')->first()->stage)->not->toBe('done');
});

test('cancelling after the last stage check still writes nothing: the final transaction re-checks under a lock', function () {
    $s = cancelSubmission();
    cancelFixtureFetcher();
    // Cancel at the very end: the AI call returns normally, then the 'preparing' stage check is skipped by a no-op
    // pipeline subclass so only the transaction-time check can catch it.
    app()->instance(AiClient::class, cancellingAi($s));
    app()->bind(ExtractionPipeline::class, fn ($app) => new class(...array_map(fn ($p) => $app->make($p->getType()->getName()), (new ReflectionClass(ExtractionPipeline::class))->getConstructor()->getParameters())) extends ExtractionPipeline
    {
        public function stage(ExtractionJob $job, string $stage): void
        {
            $job->update(['stage' => $stage]); // no cancellation checkpoint
        }
    });

    app()->call([new RunExtraction($s->id), 'handle']);

    expect($s->fresh()->status)->toBe(SubmissionStatus::Cancelled)->and(ExtractionResult::where('submission_id', $s->id)->count())->toBe(0);
});

test('a cancelled submission is not picked up by a queued job at all', function () {
    $s = cancelSubmission();
    $s->update(['status' => SubmissionStatus::Cancelled]);

    app()->call([new RunExtraction($s->id), 'handle']);

    expect($s->fresh()->status)->toBe(SubmissionStatus::Cancelled)->and(ExtractionJob::where('submission_id', $s->id)->where('stage', 'validating')->count())->toBe(0);
});

test('a failure after the user cancelled does not turn the cancellation into a failure', function () {
    $s = cancelSubmission();
    cancelFixtureFetcher();
    $ai = new class($s) extends FakeAiClient
    {
        public function __construct(private Submission $s) {}

        public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
        {
            Submission::whereKey($this->s->id)->update(['status' => SubmissionStatus::Cancelled->value]);
            throw new \App\Domain\Extraction\Exceptions\AiRequestRejectedException('boom');
        }
    };
    app()->instance(AiClient::class, $ai);

    app()->call([new RunExtraction($s->id), 'handle']);

    expect($s->fresh()->status)->toBe(SubmissionStatus::Cancelled)->and($s->fresh()->failure_reason)->toBeNull();
});

test('a failed job records the stage it stopped in', function () {
    $s = cancelSubmission();
    cancelFixtureFetcher();
    app()->instance(AiClient::class, (new FakeAiClient)->failWith(new \App\Domain\Extraction\Exceptions\AiRequestRejectedException('nope')));

    app()->call([new RunExtraction($s->id), 'handle']);

    $job = ExtractionJob::where('submission_id', $s->id)->latest('id')->first();
    expect($s->fresh()->status)->toBe(SubmissionStatus::Failed)->and($job->stage)->toBe('failed')->and($job->failed_stage)->toBe('generating');
});
