<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Submission\Actions\CreateSubmission;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use App\Support\Security\UrlNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => Queue::fake());

test('creates a queued submission with a job row and dispatches extraction once', function () {
    $user = User::factory()->create();

    $s = app(CreateSubmission::class)->handle($user, 'https://Example.com/?utm_source=x&fbclid=1&b=2&a=1#frag');

    expect($s->status)->toBe(SubmissionStatus::Queued)
        ->and($s->user_id)->toBe($user->id)
        ->and($s->normalized_url)->toBe('https://example.com/?a=1&b=2')
        ->and($s->domain)->toBe('example.com')
        ->and($s->submitted_url)->toBe('https://Example.com/?utm_source=x&fbclid=1&b=2&a=1#frag')
        ->and($s->extractionJobs()->count())->toBe(1)
        ->and($s->extractionJobs()->first()->status)->toBe('queued');

    Queue::assertPushed(RunExtraction::class, 1);
    Queue::assertPushed(RunExtraction::class, fn (RunExtraction $j) => $j->submissionId === $s->id && $j->afterCommit === true);
});

test('unsafe urls are rejected with a generic message and create nothing', function (string $url) {
    $user = User::factory()->create();

    try {
        app(CreateSubmission::class)->handle($user, $url);
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['url'][0])->toBe("That doesn't look like a valid public website address.");
    }

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['http://127.0.0.1', 'file:///etc/passwd', 'http://localhost', 'https://user:pw@example.com', 'http://169.254.169.254/latest']);

test('a duplicate listing creates nothing and carries the product', function () {
    $p = Product::factory()->published()->create(['website_url' => 'https://acme.com']);

    try {
        app(CreateSubmission::class)->handle(User::factory()->create(), 'https://www.acme.com/x');
        $this->fail('expected duplicate');
    } catch (DuplicateListing $d) {
        expect($d->product->id)->toBe($p->id)->and($d->isPublished())->toBeTrue();
    }

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('resubmitting the same url returns the existing active submission without a second job', function () {
    $user = User::factory()->create();
    $a = app(CreateSubmission::class)->handle($user, 'https://example.com?utm_medium=a');
    $b = app(CreateSubmission::class)->handle($user, 'https://example.com/');

    expect($b->id)->toBe($a->id)->and(Submission::count())->toBe(1);
    Queue::assertPushed(RunExtraction::class, 1);
});

test('the same url from a different user is a separate submission', function () {
    $a = app(CreateSubmission::class)->handle(User::factory()->create(), 'https://example.com');
    $b = app(CreateSubmission::class)->handle(User::factory()->create(), 'https://example.com');
    expect($b->id)->not->toBe($a->id);
});

test('a finished submission does not block a fresh one for the same url', function () {
    $user = User::factory()->create();
    $a = app(CreateSubmission::class)->handle($user, 'https://example.com');
    $a->update(['status' => SubmissionStatus::Cancelled]);

    $b = app(CreateSubmission::class)->handle($user, 'https://example.com');
    expect($b->id)->not->toBe($a->id);
});

test('the partial unique index rejects two active rows for one user and url (race)', function () {
    $user = User::factory()->create();
    $row = fn (string $status) => [
        'user_id' => $user->id, 'submitted_url' => 'https://r.com', 'normalized_url' => 'https://r.com/', 'domain' => 'r.com',
        'status' => $status, 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
    ];

    DB::table('submissions')->insert($row('queued'));
    expect(fn () => DB::transaction(fn () => DB::table('submissions')->insert($row('processing'))))
        ->toThrow(UniqueConstraintViolationException::class);

    // inactive rows are unconstrained
    DB::table('submissions')->insert($row('cancelled'));
    DB::table('submissions')->insert($row('cancelled'));
    expect(DB::table('submissions')->count())->toBe(3);
});

test('a lost race returns the winning submission instead of failing', function () {
    $user = User::factory()->create();
    $winner = Submission::factory()->create(['user_id' => $user->id, 'normalized_url' => 'https://race.com/', 'domain' => 'race.com']);

    // Simulate the check-then-insert gap: the pre-check sees nothing, the insert collides.
    $action = new class(app(DuplicateDetector::class), new UrlNormalizer) extends CreateSubmission
    {
        protected function findActive(User $user, string $normalized): ?Submission
        {
            static $calls = 0;

            return $calls++ === 0 ? null : parent::findActive($user, $normalized);
        }
    };

    expect($action->handle($user, 'https://race.com')->id)->toBe($winner->id);
    Queue::assertNothingPushed();
});

test('per-user active cap blocks a fourth concurrent submission', function () {
    $user = User::factory()->create();
    foreach (['a', 'b', 'c'] as $n) {
        app(CreateSubmission::class)->handle($user, "https://$n-site.com");
    }

    expect(fn () => app(CreateSubmission::class)->handle($user, 'https://d-site.com'))->toThrow(ValidationException::class);
    expect(Submission::count())->toBe(3);

    // existing url is still idempotent at the cap
    expect(app(CreateSubmission::class)->handle($user, 'https://a-site.com')->domain)->toBe('a-site.com');
});

test('finished submissions free the active cap but count toward the daily cap', function () {
    config(['submission.max_per_day' => 4, 'submission.max_active_per_user' => 10]);
    $user = User::factory()->create();
    Submission::factory()->count(4)->create(['user_id' => $user->id, 'status' => 'cancelled']);

    expect(fn () => app(CreateSubmission::class)->handle($user, 'https://fresh.com'))->toThrow(ValidationException::class);

    $this->travel(25)->hours();
    expect(app(CreateSubmission::class)->handle($user, 'https://fresh.com')->id)->toBeInt();
});
