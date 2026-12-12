<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Submission\Enums\SubmissionStatus;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Queue::fake());

test('guests are sent to login and unverified users to verify', function () {
    $this->get('/dashboard/submissions')->assertRedirect('/login');
    $this->actingAs(\App\Models\User::factory()->unverified()->create())->get('/dashboard/submissions')->assertRedirect('/verify-email');
});

test('a user sees only their own submissions with the actions that apply', function () {
    $me = roleUser('user');
    $ready = readySubmission($me);
    $failed = readySubmission($me, ['status' => SubmissionStatus::Failed, 'failure_reason' => 'timeout']);
    $blocked = readySubmission($me, ['status' => SubmissionStatus::Failed, 'failure_reason' => 'private_ip']);
    $rejected = readySubmission($me, ['status' => SubmissionStatus::Rejected]);
    $rejected->update(['rejection_reason' => 'Spam.']);
    readySubmission(roleUser('user')); // someone else's

    $res = $this->actingAs($me)->get('/dashboard/submissions')->assertOk();
    $res->assertInertia(fn (Assert $p) => $p->component('Dashboard/Submissions')->has('submissions.data', 4));

    $rows = collect($res->inertiaProps('submissions.data'))->keyBy('id');
    expect($rows[$ready->id]['preview_url'])->toBe("/submissions/{$ready->id}/preview")->and($rows[$ready->id]['can_cancel'])->toBeTrue()
        ->and($rows[$failed->id]['can_retry'])->toBeTrue()->and($rows[$failed->id]['failure'])->toBeString()
        ->and($rows[$blocked->id]['can_retry'])->toBeFalse()
        ->and($rows[$rejected->id]['rejection_reason'])->toBe('Spam.')->and($rows[$rejected->id]['can_cancel'])->toBeFalse();
    expect($res->getContent())->not->toContain('normalized_url')->and($res->getContent())->not->toContain('ai_tokens');
});

test('the listing link appears only once the product is published', function () {
    $me = roleUser('user');
    $s = readySubmission($me, ['status' => SubmissionStatus::Approved]);
    $product = Product::factory()->status(ProductStatus::Pending)->create(['slug' => 'hidden-one']);
    $s->update(['product_id' => $product->id]);

    $this->actingAs($me)->get('/dashboard/submissions')->assertInertia(fn (Assert $p) => $p->where('submissions.data.0.product', null));

    $product->update(['status' => ProductStatus::Published, 'published_at' => now()]);
    $this->actingAs($me)->get('/dashboard/submissions')->assertInertia(fn (Assert $p) => $p->where('submissions.data.0.product.url', '/products/hidden-one'));
});
