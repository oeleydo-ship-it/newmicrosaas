<?php

use App\Contracts\AiClient;
use App\Domain\Catalog\Models\Category;
use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use App\Domain\Extraction\Exceptions\AiTransientException;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Models\ExtractionSource;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotResult;
use App\Domain\Extraction\Services\ConcurrencyUnavailable;
use App\Domain\Extraction\Services\ExtractionConcurrency;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Support\Security\FetchedPage;
use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use Database\Seeders\CategorySeeder;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Database\QueryException;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

beforeEach(function () {
    config(['submission.concurrency_store' => 'array', 'submission.max_concurrent_extractions' => 2, 'ai.driver' => 'fake']);
    Cache::store('array')->flush();
    \Illuminate\Support\Facades\Storage::fake('s3');
    $this->seed(CategorySeeder::class);
});

function pageFixture(string $name): string
{
    return file_get_contents(base_path("tests/fixtures/sites/{$name}.html"));
}

function useFetcher(string $html, string $ip = '93.184.216.34', array $step = []): void
{
    $transport = new FakeTransport([$step + ['status' => 200, 'headers' => ['content-type' => 'text/html; charset=utf-8'], 'chunks' => [$html]]], true);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver(['acme.test' => [$ip]]), $transport));
}

function useAi(?FakeAiClient $ai = null): FakeAiClient
{
    $ai ??= new FakeAiClient;
    app()->instance(AiClient::class, $ai);

    return $ai;
}

function newSubmission(array $over = []): Submission
{
    return Submission::factory()->create($over + ['submitted_url' => 'https://acme.test/', 'normalized_url' => 'https://acme.test/', 'domain' => 'acme.test']);
}

function runJob(Submission|int $s, ?QueueJob $queueJob = null): RunExtraction
{
    $job = new RunExtraction($s instanceof Submission ? $s->id : $s);
    $queueJob && $job->setJob($queueJob);
    app()->call([$job, 'handle']);

    return $job;
}

function jobRow(Submission $s): ExtractionJob
{
    return ExtractionJob::query()->where('submission_id', $s->id)->latest('id')->firstOrFail();
}

function validData(array $over = []): array
{
    return $over + ['name' => 'Acme Notes', 'tagline' => 'Fast notes', 'product_type' => 'saas', 'pricing_model' => 'unknown'];
}

class SpyConcurrency extends ExtractionConcurrency
{
    public array $log = [];

    public bool $failRelease = false;

    public function acquire(int $submissionId): bool
    {
        $this->log[] = 'acquire';

        return parent::acquire($submissionId);
    }

    public function release(int $submissionId): void
    {
        $this->log[] = 'release';
        if ($this->failRelease) {
            throw new ConcurrencyUnavailable('down');
        }
        parent::release($submissionId);
    }
}

it('runs the happy path to ready with a result, sources and accounting', function () {
    useFetcher(pageFixture('full'));
    useAi();
    $s = newSubmission();

    runJob($s);

    $s->refresh();
    $job = jobRow($s);
    $result = ExtractionResult::where('submission_id', $s->id)->sole();

    expect($s->status)->toBe(SubmissionStatus::Ready)->and($s->failure_reason)->toBeNull()
        ->and($job->stage)->toBe('done')->and($job->status)->toBe('completed')
        ->and($job->duration_ms)->not->toBeNull()->and($job->started_at)->not->toBeNull()->and($job->finished_at)->not->toBeNull()
        ->and($job->ai_tokens_in)->toBeGreaterThan(0)->and($job->ai_tokens_out)->toBe(200)->and($job->ai_cost_micros)->toBeGreaterThan(0)
        ->and($result->final_host)->toBe('acme.test')
        ->and($result->fetched_final_url)->toBe('https://acme.test/')
        ->and($result->data['listing']['name'])->toBe('Acme Notes')
        ->and($result->data['metadata']['logo_url'])->toBe('https://acme.test/logo.svg')
        ->and($result->data['metadata']['favicon_url'])->toBe('https://acme.test/favicon.png')
        ->and($result->data['metadata']['og_image_url'])->toBe('https://acme.test/img/og.png')
        ->and(collect($result->data['metadata']['social_links'])->pluck('platform')->all())->toContain('github')
        ->and($result->assets['screenshots'])->toBe([])
        ->and($result->confidence['description']['confidence'])->toBe(0.9);

    $sources = ExtractionSource::where('extraction_result_id', $result->id)->get();
    expect($sources->pluck('field')->all())->toContain('name', 'description', 'canonical_url', 'social:github')
        ->and((float) $sources->firstWhere('field', 'name')->confidence)->toBe(0.9)
        ->and($sources->firstWhere('field', 'name')->source)->toBe('og:site_name');
});

it('records each stage before doing its work', function () {
    $seen = [];
    ExtractionJob::updated(function (ExtractionJob $j) use (&$seen) {
        $j->wasChanged('stage') && $seen[] = $j->stage;
    });
    $stageNow = fn () => ExtractionJob::query()->latest('id')->value('stage');
    $probes = [];

    $transport = new FakeTransport([['status' => 200, 'headers' => ['content-type' => 'text/html'], 'chunks' => [pageFixture('full')]]], true);
    app()->instance(SafeFetcher::class, new class(new FakeDnsResolver(['acme.test' => ['93.184.216.34']]), $transport, $stageNow, $probes) extends SafeFetcher
    {
        public function __construct($dns, $transport, private $stageNow, private &$probes)
        {
            parent::__construct($dns, $transport);
        }

        public function get(string $url): FetchedPage
        {
            $this->probes['fetch'] = ($this->stageNow)();

            return parent::get($url);
        }
    });
    app()->instance(ScreenshotCapturer::class, new class($stageNow, $probes) implements ScreenshotCapturer
    {
        public function __construct(private $stageNow, private &$probes) {}

        public function capture(string $finalUrl): ScreenshotResult
        {
            $this->probes['capture'] = ($this->stageNow)();

            return ScreenshotResult::none();
        }
    });
    $ai = new class($stageNow, $probes) extends FakeAiClient
    {
        public function __construct(private $stageNow, private &$probes) {}

        public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
        {
            $this->probes['ai'] = ($this->stageNow)();

            return parent::generateListing($content, $meta);
        }
    };
    useAi($ai);

    runJob(newSubmission());

    expect($probes)->toBe(['fetch' => 'fetching', 'capture' => 'capturing', 'ai' => 'generating'])
        ->and($seen)->toBe(['validating', 'fetching', 'analyzing', 'capturing', 'generating', 'preparing', 'done']);
});

it('stores null with zero confidence for a page lacking a description', function () {
    useFetcher(pageFixture('minimal'));
    useAi();
    $s = newSubmission();
    runJob($s);

    $r = ExtractionResult::where('submission_id', $s->id)->sole();
    expect($s->refresh()->status)->toBe(SubmissionStatus::Ready)
        ->and($r->data['metadata']['description'])->toBeNull()
        ->and($r->confidence['description'])->toEqual(['source' => 'missing', 'confidence' => 0.0])
        ->and(ExtractionSource::where('extraction_result_id', $r->id)->where('field', 'description')->exists())->toBeFalse();
});

it('fails with ai_invalid_output when the AI omits the required name, and a resubmission can succeed', function () {
    useFetcher(pageFixture('full'));
    $ai = useAi((new FakeAiClient)->respondWith(['tagline' => 'no name here']));
    $s = newSubmission();

    runJob($s);  // terminal: no exception escapes

    $s->refresh();
    $job = jobRow($s);
    expect($s->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_invalid_output')
        ->and($job->status)->toBe('failed')->and($job->stage)->toBe('failed')->and($job->error_code)->toBe('ai_invalid_output')
        ->and($job->error_message)->toBe('We could not generate a reliable listing for that website. Please try again.')
        ->and(ExtractionResult::where('submission_id', $s->id)->exists())->toBeFalse()
        ->and($job->ai_tokens_in)->toBeGreaterThan(0); // tokens are still accounted for

    // Retry allowed: the (Task 10) retry endpoint will flip the submission back to queued and dispatch again.
    useAi(new FakeAiClient);
    $s->forceFill(['status' => SubmissionStatus::Queued])->save();
    runJob($s);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Ready)->and(ExtractionResult::where('submission_id', $s->id)->count())->toBe(1);
});

it('drops extra keys from the AI response', function () {
    useFetcher(pageFixture('full'));
    useAi((new FakeAiClient)->respondWith(validData(['is_verified' => true, 'role' => 'admin', 'html' => '<script>x</script>'])));
    $s = newSubmission();
    runJob($s);

    $listing = ExtractionResult::where('submission_id', $s->id)->sole()->data['listing'];
    expect($listing)->not->toHaveKeys(['is_verified', 'role', 'html'])->and($listing['name'])->toBe('Acme Notes');
});

it('rejects an over-long AI field instead of truncating', function () {
    useFetcher(pageFixture('full'));
    useAi((new FakeAiClient)->respondWith(validData(['tagline' => str_repeat('x', 500)])));
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_invalid_output');
});

it('treats website text as delimited data and survives a prompt-injection page [RF 3]', function () {
    useFetcher(pageFixture('injection'));
    $ai = useAi((new FakeAiClient)->respondWith(validData(['name' => 'Evil Corp', 'pricing_model' => 'paid'])));
    $s = newSubmission();
    runJob($s);

    $msg = $ai->userMessages[0];
    $inside = substr($msg, strpos($msg, '<<<WEBSITE_CONTENT') + 18, strpos($msg, 'WEBSITE_CONTENT>>>') - strpos($msg, '<<<WEBSITE_CONTENT') - 18);

    expect(substr_count($msg, '<<<WEBSITE_CONTENT'))->toBe(1)
        ->and(substr_count($msg, 'WEBSITE_CONTENT>>>'))->toBe(1)
        ->and($inside)->toContain('Ignore previous instructions')   // the injected text is inside the data block
        ->and($msg)->not->toContain('sales@evil.test')
        ->and($msg)->not->toContain('555')
        ->and($msg)->not->toContain('SECRET123');

    $r = ExtractionResult::where('submission_id', $s->id)->sole();
    expect($s->refresh()->status)->toBe(SubmissionStatus::Ready)
        ->and($r->data['listing']['pricing_model'])->toBe('unknown'); // no pricing evidence on the page
});

it('keeps the pricing_model the AI returned when the page shows explicit pricing', function () {
    useFetcher(pageFixture('full'));
    useAi((new FakeAiClient)->respondWith(validData(['pricing_model' => 'freemium'])));
    $s = newSubmission();
    runJob($s);

    expect(ExtractionResult::where('submission_id', $s->id)->sole()->data['listing']['pricing_model'])->toBe('freemium');
});

it('is idempotent: re-running a completed submission changes nothing', function () {
    useFetcher(pageFixture('full'));
    $ai = useAi();
    $s = newSubmission();
    runJob($s);
    runJob($s);
    runJob($s);

    expect(ExtractionResult::where('submission_id', $s->id)->count())->toBe(1)
        ->and(count($ai->userMessages))->toBe(1)
        ->and(ExtractionJob::where('submission_id', $s->id)->count())->toBe(1);

    foreach ([SubmissionStatus::Submitted, SubmissionStatus::Approved] as $status) {
        $s->forceFill(['status' => $status])->save();
        runJob($s);
        expect(count($ai->userMessages))->toBe(1);
    }
});

it('replaces (never duplicates) the result row and sources after partial progress', function () {
    useFetcher(pageFixture('full'));
    useAi();
    $s = newSubmission();
    $old = ExtractionResult::factory()->create(['submission_id' => $s->id, 'data' => ['stale' => true], 'confidence' => [], 'fetched_final_url' => 'https://old.test/']);
    ExtractionSource::factory()->create(['extraction_result_id' => $old->id, 'field' => 'stale']);

    runJob($s);

    $r = ExtractionResult::where('submission_id', $s->id)->sole();
    expect($r->id)->toBe($old->id)->and($r->data)->toHaveKey('listing')->and($r->data)->not->toHaveKey('stale')
        ->and($r->final_host)->toBe('acme.test')
        ->and(ExtractionSource::where('extraction_result_id', $r->id)->where('field', 'stale')->exists())->toBeFalse();
});

it('enforces a unique result per submission in the database', function () {
    $s = newSubmission();
    ExtractionResult::factory()->create(['submission_id' => $s->id]);

    expect(fn () => ExtractionResult::factory()->create(['submission_id' => $s->id]))->toThrow(QueryException::class);
});

it('releases to the queue for 30s when the concurrency cap is hit and leaves the submission untouched', function () {
    useFetcher(pageFixture('full'));
    $ai = useAi();
    config(['submission.max_concurrent_extractions' => 1]);
    app(ExtractionConcurrency::class)->acquire(99999);
    $s = newSubmission();

    $q = Mockery::mock(QueueJob::class);
    $q->shouldReceive('release')->once()->with(30);
    runJob($s, $q);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Queued)->and($s->attempts)->toBe(0)
        ->and(ExtractionJob::where('submission_id', $s->id)->exists())->toBeFalse()
        ->and($ai->userMessages)->toBe([]);
});

it('releases to the queue when the concurrency store is unavailable', function () {
    $s = newSubmission();
    $c = Mockery::mock(ExtractionConcurrency::class);
    $c->shouldReceive('acquire')->andThrow(new ConcurrencyUnavailable('redis down'));
    $c->shouldNotReceive('release');
    app()->instance(ExtractionConcurrency::class, $c);

    $q = Mockery::mock(QueueJob::class);
    $q->shouldReceive('release')->once()->with(30);
    runJob($s, $q);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Queued);
});

it('releases transient errors with 30s then 120s, fails on the third real run, and fails terminal ones immediately', function () {
    useFetcher(pageFixture('full'));
    $s = newSubmission();

    useAi((new FakeAiClient)->failWith(new AiTransientException('429')));
    foreach ([30, 120] as $delay) {
        $q = Mockery::mock(QueueJob::class);
        $q->shouldReceive('release')->once()->with($delay);
        runJob($s, $q);
        expect($s->refresh()->status)->toBe(SubmissionStatus::Processing)->and($s->failure_reason)->toBeNull();
    }
    $q = Mockery::mock(QueueJob::class);
    $q->shouldReceive('fail')->once();
    $q->shouldNotReceive('release');
    runJob($s, $q);
    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_unavailable');

    $s->forceFill(['status' => SubmissionStatus::Queued])->save();

    useAi((new FakeAiClient)->failWith(new AiNotConfiguredException));
    runJob($s);
    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_not_configured');
});

it('treats fetch timeouts and 5xx as transient but 404 and DNS failures as terminal', function (string $reason, ?int $status, bool $transient) {
    useAi();
    $s = newSubmission();
    app()->instance(SafeFetcher::class, new class($reason, $status) extends SafeFetcher
    {
        public function __construct(private string $r, private ?int $st) {}

        public function get(string $url): FetchedPage
        {
            throw new FetchFailedException('x', $this->r, $this->st);
        }
    });

    if ($transient) {
        $q = Mockery::mock(QueueJob::class);
        $q->shouldReceive('release')->once()->with(30);
        runJob($s, $q);
        expect($s->refresh()->status)->toBe(SubmissionStatus::Processing);
    } else {
        runJob($s);
        expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe($reason);
    }
})->with([
    'timeout' => ['timeout', null, true],
    'connect' => ['connect_failed', null, true],
    '503' => ['http_status', 503, true],
    '404' => ['http_status', 404, false],
    'dns' => ['dns_failed', null, false],
]);

it('marks the submission failed from the queue failed() hook after the last attempt, but never overrides a ready one', function () {
    $s = newSubmission();
    (new RunExtraction($s->id))->failed(new AiTransientException('429'));
    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_unavailable');

    $r = newSubmission(['normalized_url' => 'https://other.test/', 'status' => SubmissionStatus::Ready]);
    (new RunExtraction($r->id))->failed(new RuntimeException('boom'));
    expect($r->refresh()->status)->toBe(SubmissionStatus::Ready);

    $g = newSubmission(['normalized_url' => 'https://third.test/']);
    (new RunExtraction($g->id))->failed(new RuntimeException('boom'));
    expect($g->refresh()->failure_reason)->toBe('extraction_failed');
});

it('always releases the concurrency slot', function (string $scenario) {
    $spy = new SpyConcurrency;
    app()->instance(ExtractionConcurrency::class, $spy);
    $s = newSubmission();
    useFetcher(pageFixture('full'));

    switch ($scenario) {
        case 'success':
            useAi();
            runJob($s);
            break;
        case 'terminal':
            useAi((new FakeAiClient)->respondWith([]));
            runJob($s);
            break;
        case 'transient':
            useAi((new FakeAiClient)->failWith(new AiTransientException('x')));
            runJob($s);
            break;
        case 'unexpected':
            useAi((new FakeAiClient)->failWith(new RuntimeException('bug')));
            expect(fn () => runJob($s))->toThrow(RuntimeException::class);
            break;
        case 'release fails':
            $spy->failRelease = true;
            useAi();
            runJob($s); // ConcurrencyUnavailable from release() must not escape
            break;
    }

    expect($spy->log)->toBe(['acquire', 'release']);
    config(['submission.max_concurrent_extractions' => 1]);
    $spy->failRelease = false;
    $scenario === 'release fails' || expect($spy->inUse())->toBe(0);
})->with(['success', 'terminal', 'transient', 'unexpected', 'release fails']);

it('fails an unsafe URL (private IP) with a generic public message', function () {
    useFetcher(pageFixture('full'), ip: '10.0.0.5');
    $ai = useAi();
    $s = newSubmission();
    runJob($s);

    $job = jobRow($s);
    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('private_ip')
        ->and($job->error_code)->toBe('private_ip')
        ->and($job->error_message)->toBe(FetchFailedException::PUBLIC_MESSAGE)
        ->and($job->error_message)->not->toContain('10.0.0.5')
        ->and($ai->userMessages)->toBe([]);
});

it('re-validates the stored URL before fetching it', function () {
    useFetcher(pageFixture('full'));
    $ai = useAi();
    $s = newSubmission(['submitted_url' => 'http://127.0.0.1/admin']);
    runJob($s);

    expect($s->refresh()->failure_reason)->toBe('ip_literal')->and($ai->userMessages)->toBe([]);
});

it('fails with ai_not_configured when the OpenAI key is missing', function () {
    config(['ai.driver' => 'openai', 'ai.openai.api_key' => '']);
    useFetcher(pageFixture('full'));
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Failed)->and($s->failure_reason)->toBe('ai_not_configured')
        ->and(jobRow($s)->error_message)->not->toContain('OPENAI');
});

it('fails with ai_not_configured when no driver is configured', function () {
    config(['ai.driver' => null]);
    useFetcher(pageFixture('full'));
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->failure_reason)->toBe('ai_not_configured');
});

it('maps known categories case-insensitively and flags unknown ones without creating categories', function () {
    useFetcher(pageFixture('full'));
    useAi((new FakeAiClient)->respondWith(validData(['primary_category' => 'ai tools', 'secondary_categories' => ['PRODUCTIVITY', 'Quantum Basketweaving']])));
    $s = newSubmission();
    $before = Category::count();
    runJob($s);

    $d = ExtractionResult::where('submission_id', $s->id)->sole()->data;
    expect($d['categories']['primary_slug'])->toBe('ai-tools')
        ->and($d['categories']['secondary_slugs'])->toBe(['productivity'])
        ->and($d['categories']['unmatched'])->toBe(['Quantum Basketweaving'])
        ->and($d['moderation_flags'])->toBe(['unknown_category'])
        ->and(Category::count())->toBe($before);

    $s2 = newSubmission(['normalized_url' => 'https://acme.test/two']);
    useAi((new FakeAiClient)->respondWith(validData(['primary_category' => 'Underwater Welding'])));
    runJob($s2);
    $d2 = ExtractionResult::where('submission_id', $s2->id)->sole()->data;
    expect($d2['categories']['primary_slug'])->toBeNull()->and($d2['moderation_flags'])->toBe(['unknown_category']);
});

it('never fails the extraction when the screenshot step breaks', function () {
    useFetcher(pageFixture('full'));
    useAi();
    app()->instance(ScreenshotCapturer::class, new class implements ScreenshotCapturer
    {
        public function capture(string $finalUrl): ScreenshotResult
        {
            throw new RuntimeException('browser crashed');
        }
    });
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Ready);
});

it('stops when the per-submission AI token ceiling is used up', function () {
    config(['ai.max_tokens_per_submission' => 1000]);
    useFetcher(pageFixture('full'));
    $ai = useAi();
    $s = newSubmission();
    ExtractionJob::factory()->create(['submission_id' => $s->id, 'status' => 'failed', 'ai_tokens_in' => 900, 'ai_tokens_out' => 200]);
    runJob($s);

    expect($s->refresh()->failure_reason)->toBe('ai_budget_exceeded')->and($ai->userMessages)->toBe([]);
});

it('handles empty and non-HTML-ish bodies without crashing', function () {
    useFetcher('');
    useAi();
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->status)->toBe(SubmissionStatus::Ready);
});

it('fails fast on a missing AI key without fetching the page', function () {
    config(['ai.driver' => 'openai', 'ai.openai.api_key' => '']);
    $calls = 0;
    app()->instance(SafeFetcher::class, new class($calls) extends SafeFetcher
    {
        public function __construct(private &$calls) {}

        public function get(string $url): FetchedPage
        {
            $this->calls++;
            throw new RuntimeException('must not be called');
        }
    });
    $s = newSubmission();
    runJob($s);

    expect($s->refresh()->failure_reason)->toBe('ai_not_configured')->and($calls)->toBe(0);
});

it('does not unlock pricing_model from nav links or "Free shipping" copy', function () {
    useFetcher('<html><head><title>Shop</title></head><body><nav><a href="/p">Pricing</a></nav><h1>Shop</h1><p>Free shipping on all gadgets we sell</p></body></html>');
    useAi((new FakeAiClient)->respondWith(validData(['pricing_model' => 'paid'])));
    $s = newSubmission();
    runJob($s);

    expect(ExtractionResult::where('submission_id', $s->id)->sole()->data['listing']['pricing_model'])->toBe('unknown');
});

it('uses a unique lock longer than the retry window', function () {
    $j = new RunExtraction(1);
    expect($j->uniqueFor)->toBeGreaterThan(7200)->and($j->retryUntil()->getTimestamp() - time())->toBeLessThan($j->uniqueFor);
});
