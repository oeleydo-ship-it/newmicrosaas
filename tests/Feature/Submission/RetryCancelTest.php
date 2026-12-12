<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

function failedSubmission($owner, string $code = 'timeout'): Submission
{
    return readySubmission($owner, ['status' => SubmissionStatus::Failed, 'failure_reason' => $code, 'failed_stage' => 'fetching']);
}

test('retry resets a retryable failure to queued and dispatches the job once', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/retry")->assertRedirect("/submissions/{$s->id}/progress");

    expect($s->fresh()->status)->toBe(SubmissionStatus::Queued)->and($s->fresh()->failure_reason)->toBeNull();
    expect($s->extractionJobs()->count())->toBe(2)->and($s->extractionJobs()->latest('id')->first()->stage)->toBe('queued');
    Queue::assertPushed(RunExtraction::class, 1);
});

test('a double click on retry is idempotent: one new job, one dispatch', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/retry")->assertRedirect();
    $this->actingAs($owner)->post("/submissions/{$s->id}/retry")->assertRedirect();

    expect($s->extractionJobs()->count())->toBe(2);
    Queue::assertPushed(RunExtraction::class, 1);
    expect($s->fresh()->status)->toBe(SubmissionStatus::Queued);
});

test('retry returns the current state as JSON', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertOk()->assertJsonPath('status', 'queued')->assertJsonPath('can_cancel', true);
});

test('only retryable failures can be retried', function (string $code) {
    $owner = roleUser('user');
    $s = failedSubmission($owner, $code);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(422)->assertJsonValidationErrors('retry');
    expect($s->fresh()->status)->toBe(SubmissionStatus::Failed);
    Queue::assertNothingPushed();
})->with(['private_ip', 'redirect_to_private', 'blocked_host', 'bad_scheme', 'ai_not_configured']);

test('other users cannot retry or cancel (404) and guests are sent to login', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);

    $this->post("/submissions/{$s->id}/retry")->assertRedirect('/login');
    foreach (['retry', 'cancel'] as $verb) {
        $this->actingAs(roleUser('user'))->post("/submissions/{$s->id}/{$verb}")->assertNotFound();
        $this->actingAs(roleUser('admin'))->post("/submissions/{$s->id}/{$verb}")->assertNotFound();
        $this->actingAs(roleUser('super_admin'))->post("/submissions/{$s->id}/{$verb}")->assertNotFound();
    }
    expect($s->fresh()->status)->toBe(SubmissionStatus::Failed);
    Queue::assertNothingPushed();
});

test('an unverified owner cannot retry', function () {
    $owner = roleUser('user')->forceFill(['email_verified_at' => null]);
    $owner->save();
    $s = failedSubmission($owner);

    $this->actingAs($owner)->post("/submissions/{$s->id}/retry")->assertRedirect('/verify-email');
});

test('retry counts against the daily cap and the active cap', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);

    config(['submission.max_per_day' => 1]); // the failed submission's first job already used the day's allowance
    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(422)->assertJsonValidationErrors('retry');
    expect($s->fresh()->status)->toBe(SubmissionStatus::Failed);

    config(['submission.max_per_day' => 25, 'submission.max_active_per_user' => 1]);
    readySubmission($owner); // an active (ready) one
    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(422)->assertJsonValidationErrors('retry');
    Queue::assertNothingPushed();
});

test('retry is refused when the website has meanwhile been listed', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner);
    Product::factory()->published()->create(['website_url' => $s->normalized_url]);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(409);
    expect($s->fresh()->status)->toBe(SubmissionStatus::Failed);
    Queue::assertNothingPushed();
});

test('the retry endpoint is rate limited', function () {
    $owner = roleUser('user');
    $s = failedSubmission($owner, 'private_ip');
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(422);
    }
    $this->actingAs($owner)->postJson("/submissions/{$s->id}/retry")->assertStatus(429);
});

test('cancel works from queued, processing, ready and failed, and is idempotent', function (SubmissionStatus $from) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => $from, 'failure_reason' => $from === SubmissionStatus::Failed ? 'timeout' : null]);

    $this->actingAs($owner)->post("/submissions/{$s->id}/cancel")->assertRedirect("/submissions/{$s->id}/progress");
    $this->actingAs($owner)->post("/submissions/{$s->id}/cancel")->assertRedirect();

    expect($s->fresh()->status)->toBe(SubmissionStatus::Cancelled);
})->with([SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Ready, SubmissionStatus::Failed]);

test('a submitted or approved submission cannot be cancelled', function (SubmissionStatus $from) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => $from]);

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/cancel")->assertStatus(422)->assertJsonValidationErrors('cancel');
    expect($s->fresh()->status)->toBe($from);
})->with([SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected]);

test('a cancelled submission frees the url for a new submission', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);
    $this->actingAs($owner)->post("/submissions/{$s->id}/cancel");

    $this->actingAs($owner)->post('/submit', ['url' => $s->submitted_url])->assertRedirect();
    expect(Submission::where('user_id', $owner->id)->count())->toBe(2);
});
