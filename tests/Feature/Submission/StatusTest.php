<?php

use App\Domain\Submission\Enums\SubmissionStatus;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

const STATUS_KEYS = ['status', 'stage', 'stage_label', 'stages', 'failure', 'can_retry', 'can_edit', 'can_cancel', 'preview_url'];

test('only the submitter (and admins) can read the status; others get 404, guests are sent to login', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->getJson("/submissions/{$s->id}/status")->assertUnauthorized();
    $this->actingAs(roleUser('user'))->getJson("/submissions/{$s->id}/status")->assertNotFound();
    $this->actingAs(roleUser('moderator'))->getJson("/submissions/{$s->id}/status")->assertNotFound();
    $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk();
    $this->actingAs(roleUser('admin'))->getJson("/submissions/{$s->id}/status")->assertOk();
});

test('the status payload has exactly the documented keys and leaks nothing internal', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk();
    expect(array_keys($res->json()))->toEqualCanonicalizing(STATUS_KEYS);

    $body = $res->getContent();
    foreach (['user_id', 'ai_tokens', 'ai_cost', '1234', '987', 'error_message', 'normalized_url', 'extraction_job', 'product_id'] as $needle) {
        expect($body)->not->toContain($needle);
    }
    expect($res->headers->get('Cache-Control'))->toContain('no-store');
});

test('a queued submission shows every stage as pending (nothing is claimed early)', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => SubmissionStatus::Queued]);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk()
        ->assertJsonPath('status', 'queued')->assertJsonPath('stage', 'queued')
        ->assertJsonPath('can_edit', false)->assertJsonPath('can_retry', false)->assertJsonPath('can_cancel', true)->assertJsonPath('preview_url', null);

    expect(collect($res->json('stages'))->pluck('state')->unique()->all())->toBe(['pending']);
    expect(collect($res->json('stages'))->pluck('key')->all())->toBe(['validating', 'fetching', 'analyzing', 'capturing', 'generating', 'preparing']);
});

test('a processing submission marks only earlier stages done and exactly one stage current', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => SubmissionStatus::Processing, 'stage' => 'analyzing', 'job_status' => 'processing']);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk();
    $states = collect($res->json('stages'))->pluck('state', 'key')->all();

    expect($states)->toBe([
        'validating' => 'done', 'fetching' => 'done', 'analyzing' => 'current',
        'capturing' => 'pending', 'generating' => 'pending', 'preparing' => 'pending',
    ]);
    expect($res->json('stage'))->toBe('analyzing')->and($res->json('stage_label'))->toBeString()->not->toBe('');
});

test('a ready submission has every stage done, can be edited and links to the preview', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk()
        ->assertJsonPath('status', 'ready')->assertJsonPath('can_edit', true)->assertJsonPath('can_cancel', true);

    expect(collect($res->json('stages'))->pluck('state')->unique()->all())->toBe(['done']);
    expect($res->json('preview_url'))->toBe("/submissions/{$s->id}/preview");
});

test('a failed submission exposes a user-safe message, the code, and retry', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, [
        'status' => SubmissionStatus::Failed, 'failure_reason' => 'timeout', 'failed_stage' => 'fetching',
        'error_message' => "We couldn't reach that website.",
    ]);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk()
        ->assertJsonPath('status', 'failed')
        ->assertJsonPath('failure.code', 'timeout')
        ->assertJsonPath('failure.message', "We couldn't reach that website.")
        ->assertJsonPath('can_retry', true)->assertJsonPath('can_edit', false)->assertJsonPath('preview_url', null);

    $states = collect($res->json('stages'))->pluck('state', 'key')->all();
    expect($states['validating'])->toBe('done')->and($states['fetching'])->toBe('failed')->and($states['analyzing'])->toBe('pending');
});

test('the failure message comes from the safe code mapping, never from stored raw text', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner, [
        'status' => SubmissionStatus::Failed, 'failure_reason' => 'ai_invalid_output',
        'error_message' => 'SQLSTATE[23505] secret stack trace at /var/www/html/app/Foo.php',
    ]);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk();
    expect($res->getContent())->not->toContain('SQLSTATE')->and($res->getContent())->not->toContain('/var/www');
    expect($res->json('failure.message'))->toBeString()->not->toBe('');
});

test('policy-style failures are not retryable', function (string $code) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => SubmissionStatus::Failed, 'failure_reason' => $code]);

    $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk()->assertJsonPath('can_retry', false);
})->with(['private_ip', 'redirect_to_private', 'blocked_host', 'bad_scheme', 'ip_literal', 'userinfo', 'ai_not_configured', 'duplicate']);

test('terminal states are reported with no stage claimed current', function (SubmissionStatus $status) {
    $owner = roleUser('user');
    $s = readySubmission($owner, ['status' => $status]);

    $res = $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk()->assertJsonPath('status', $status->value);
    expect(collect($res->json('stages'))->pluck('state')->contains('current'))->toBeFalse();
    // Editing sends the listing back to the review queue, so it stays possible after a decision; not after cancelling.
    expect($res->json('can_edit'))->toBe($status !== SubmissionStatus::Cancelled)->and($res->json('can_retry'))->toBeFalse();
})->with([SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected, SubmissionStatus::Cancelled]);

test('the status endpoint is rate limited per user', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    for ($i = 0; $i < 60; $i++) {
        $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertOk();
    }
    $this->actingAs($owner)->getJson("/submissions/{$s->id}/status")->assertStatus(429);
});

test('/submissions/{id} redirects the owner to the progress page, and strangers get 404', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->get("/submissions/{$s->id}")->assertRedirect("/submissions/{$s->id}/progress");
    $this->actingAs(roleUser('user'))->get("/submissions/{$s->id}")->assertNotFound();
});

test('the progress page renders for the owner with only safe props', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->get("/submissions/{$s->id}/progress")->assertOk()
        ->assertInertia(fn ($p) => $p->component('Submit/Progress')
            ->where('submission.id', $s->id)->where('submission.domain', $s->domain)
            ->where('statusUrl', "/submissions/{$s->id}/status")
            ->has('initial.stages')
            ->missing('submission.user_id')->missing('submission.normalized_url'));
    $this->actingAs(roleUser('user'))->get("/submissions/{$s->id}/progress")->assertNotFound();
});
