<?php

namespace App\Domain\Extraction\Services;

use App\Contracts\AiClient;
use App\Domain\Extraction\Exceptions\AiBudgetExceededException;
use App\Domain\Extraction\Exceptions\SubmissionCancelledException;
use App\Domain\Extraction\Data\AssetsResult;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UrlNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The stage machine. Each stage is written to extraction_jobs.stage BEFORE its work starts, so a polling UI never
 * shows a stage as reached early. Exceptions propagate; RunExtraction decides terminal vs retry.
 *
 *   validating -> fetching -> analyzing -> capturing -> generating -> preparing -> done
 *
 * 'capturing' covers the screenshot service call AND the image step (OptimizeImages: screenshots + logo/og/favicon).
 * Worst-case wall time: fetch 10s + screenshots 30s + images 20s (+encoding) + AI 30s, well inside RunExtraction::\$timeout.
 */
class ExtractionPipeline
{
    public const STAGES = ['queued', 'validating', 'fetching', 'analyzing', 'capturing', 'generating', 'preparing', 'done', 'failed'];

    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly SafeFetcher $fetcher,
        private readonly MetadataExtractor $metadata,
        private readonly ContentExtractor $content,
        private readonly AiInputSanitizer $sanitizer,
        private readonly ListingSchema $schema,
        private readonly CategoryMapper $categories,
        private readonly AiCostCalculator $cost,
        private readonly ScreenshotCapturer $screenshots,
        private readonly OptimizeImages $images,
    ) {}

    public function run(Submission $submission, ExtractionJob $job): void
    {
        $this->stage($job, 'validating');
        // Defense in depth: the submit form already normalized this, but the pipeline never trusts stored input.
        $url = $this->normalizer->normalize($submission->submitted_url)->canonical;
        // Fail fast on a missing/invalid AI configuration: before any network fetch.
        $client = app(AiClient::class);
        $client->assertConfigured();

        $this->stage($job, 'fetching');
        $page = $this->fetcher->get($url);

        $this->stage($job, 'analyzing');
        $meta = $this->metadata->extract($page->body, $page->finalUrl);
        $content = $this->content->extract($page->body);

        $this->stage($job, 'capturing');
        try {
            $capturer = app(ScreenshotCapturer::class);
            $shots = $capturer->capture($page->finalUrl);
        } catch (Throwable $e) {
            // A screenshot is optional: never fail the extraction over it.
            Log::notice('Screenshot capture failed; continuing without one.', ['submission_id' => $submission->id, 'error' => $e::class]);
            $shots = ScreenshotResult::failed('capture_exception');
        }
        $job->update(['screenshot_error' => $shots->error]);
        try {
            $assets = $this->images->run($submission->id, $meta, $shots);
        } catch (Throwable $e) {
            // Images are optional too (storage down, bad bytes...): the listing is still worth reviewing.
            Log::notice('Image optimization failed; continuing without assets.', ['submission_id' => $submission->id, 'error' => $e::class]);
            $assets = new AssetsResult(skipped: [['kind' => 'assets', 'url' => null, 'reason' => 'assets_exception']]);
        }

        $this->stage($job, 'generating');
        $this->assertBudget($submission);
        $ai = $client->generateListing($this->sanitizer->content($content), $this->sanitizer->metadata($meta));
        $job->update([
            'ai_tokens_in' => $job->ai_tokens_in + $ai->tokensIn,
            'ai_tokens_out' => $job->ai_tokens_out + $ai->tokensOut,
            'ai_cost_micros' => $job->ai_cost_micros + $this->cost->micros((string) config('ai.model'), $ai->tokensIn, $ai->tokensOut),
        ]);
        $listing = $this->schema->validate($ai->data, $content->hasPricingEvidence());

        $this->stage($job, 'preparing');
        $mapping = $this->categories->map($listing);

        $confidence = [];
        $sources = [];
        foreach ($meta->fields() as $field => $f) {
            $confidence[$field] = ['source' => $f->source, 'confidence' => $f->confidence];
            if ($f->isPresent()) {
                $sources[] = ['field' => $field, 'source' => $f->source, 'confidence' => $f->confidence, 'value_excerpt' => mb_substr((string) $f->value, 0, 200)];
            }
        }
        foreach ($meta->socialLinks as $l) {
            $sources[] = ['field' => 'social:'.$l['platform'], 'source' => $l['source'], 'confidence' => $l['confidence'], 'value_excerpt' => mb_substr($l['url'], 0, 200)];
        }

        $data = [
            'listing' => $listing->toArray(),
            'metadata' => $meta->toPreviewArray(),
            'categories' => $mapping,
            'moderation_flags' => $mapping['unmatched'] === [] ? [] : ['unknown_category'],
            'pricing_evidence' => $content->pricingSnippets,
        ];

        DB::transaction(function () use ($submission, $job, $data, $confidence, $sources, $page, $assets) {
            // Last checkpoint, under a row lock so a concurrent cancel either lands before (nothing is written: the
            // exception rolls this transaction back) or after (the cancel then wins on a fresh status).
            $locked = Submission::query()->whereKey($submission->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status === SubmissionStatus::Cancelled) {
                throw new SubmissionCancelledException;
            }

            // Unique per submission: a retry after partial progress replaces the row and its sources.
            $result = ExtractionResult::query()->where('submission_id', $submission->id)->lockForUpdate()->first()
                ?? new ExtractionResult(['submission_id' => $submission->id]);
            $result->fill(['data' => $data, 'confidence' => $confidence, 'assets' => $assets->toArray(), 'fetched_final_url' => $page->finalUrl])->save();
            $result->sources()->delete();
            $now = now();
            $result->sources()->insert(array_map(fn ($s) => $s + ['extraction_result_id' => $result->id, 'created_at' => $now, 'updated_at' => $now], $sources));

            $submission->forceFill(['status' => SubmissionStatus::Ready, 'failure_reason' => null])->save();
            $job->forceFill([
                'stage' => 'done', 'status' => 'completed', 'error_code' => null, 'error_message' => null,
                'finished_at' => $now, 'duration_ms' => $this->elapsedMs($job),
            ])->save();
        });
    }

    /**
     * Records the stage that is ABOUT to run. Doubles as the cancellation checkpoint: every stage boundary re-reads the
     * submission status, so a cancel is noticed within one stage and the job stops before doing (or writing) more.
     *
     * @throws SubmissionCancelledException
     */
    public function stage(ExtractionJob $job, string $stage): void
    {
        $this->assertNotCancelled($job->submission_id);
        $job->update(['stage' => $stage]);
    }

    /** @throws SubmissionCancelledException */
    private function assertNotCancelled(int $submissionId): void
    {
        $status = Submission::query()->whereKey($submissionId)->value('status');
        if ($status === null || $status === SubmissionStatus::Cancelled->value) {
            throw new SubmissionCancelledException;
        }
    }

    private function assertBudget(Submission $submission): void
    {
        $used = (int) ExtractionJob::query()->where('submission_id', $submission->id)->selectRaw('COALESCE(SUM(ai_tokens_in + ai_tokens_out), 0) AS t')->value('t');
        if ($used >= (int) config('ai.max_tokens_per_submission')) {
            throw new AiBudgetExceededException;
        }
    }

    private function elapsedMs(ExtractionJob $job): int
    {
        return $job->started_at === null ? 0 : (int) max(0, $job->started_at->diffInMilliseconds(now(), true));
    }
}
