<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Services\Settings;
use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Submission\Models\Submission;
use App\Http\Controllers\Admin\SettingsController;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('enforces the role matrix across admin-only and moderator routes', function () {
    $user = User::factory()->create();
    $mod = roleUser('moderator');
    $admin = roleUser('admin');
    $super = roleUser('super_admin');

    $adminOnly = ['/admin', '/admin/users', '/admin/extraction-jobs', '/admin/analytics', '/admin/settings', '/admin/audit-logs'];
    foreach ($adminOnly as $uri) {
        auth()->logout();
        $this->get($uri)->assertRedirect('/login');
        $this->actingAs($user)->get($uri)->assertForbidden();
        $this->actingAs($mod)->get($uri)->assertForbidden();
        $this->actingAs($admin)->get($uri)->assertOk();
        $this->actingAs($super)->get($uri)->assertOk();
    }

    foreach (['/admin/reviews', '/admin/launches'] as $uri) {
        auth()->logout();
        $this->get($uri)->assertRedirect('/login');
        $this->actingAs($user)->get($uri)->assertForbidden();
        $this->actingAs($mod)->get($uri)->assertOk();
        $this->actingAs($admin)->get($uri)->assertOk();
    }
});

it('allows safe retry ONLY for failed extraction jobs', function () {
    Queue::fake();
    $admin = roleUser('admin');
    $sub = Submission::factory()->create(['status' => 'failed']);

    $failedJob = ExtractionJob::factory()->create(['submission_id' => $sub->id, 'status' => 'failed', 'error_code' => 'timeout']);
    $runningJob = ExtractionJob::factory()->create(['submission_id' => $sub->id, 'status' => 'running']);
    $completedJob = ExtractionJob::factory()->create(['submission_id' => $sub->id, 'status' => 'completed']);

    $this->actingAs($admin)->postJson("/admin/extraction-jobs/{$runningJob->id}/retry")->assertUnprocessable();
    $this->actingAs($admin)->postJson("/admin/extraction-jobs/{$completedJob->id}/retry")->assertUnprocessable();
    Queue::assertNothingPushed();

    $this->actingAs($admin)->postJson("/admin/extraction-jobs/{$failedJob->id}/retry")
        ->assertOk()
        ->assertJson(['retried' => true, 'status' => 'queued']);

    expect($failedJob->fresh()->status)->toBe('queued')
        ->and($failedJob->fresh()->error_code)->toBeNull()
        ->and(AuditLog::where('action', 'extraction_job.retried')->where('subject_id', $failedJob->id)->exists())->toBeTrue();

    Queue::assertPushed(RunExtraction::class, fn (RunExtraction $j) => $j->submissionId === $sub->id);
});

it('masks secret platform setting values in admin settings responses', function () {
    $settings = app(Settings::class);
    $settings->set('openai_api_key', 'sk-super-secret-value-12345', secret: true, public: false);
    $settings->set('site_banner', 'Hello', secret: false, public: true);

    $admin = roleUser('admin');
    $res = $this->actingAs($admin)->get('/admin/settings')->assertOk();

    expect($res->getContent())->not->toContain('sk-super-secret-value-12345');

    $res->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Settings')
        ->where('settings_rows', fn ($rows) => collect($rows)->firstWhere('key', 'openai_api_key')['value'] === SettingsController::MASK));
});

it('maintenance mode returns 503 to guests and regular users while letting admins through', function () {
    app(Settings::class)->set('maintenance_mode', true, secret: false, public: false);

    $user = User::factory()->create();
    $mod = roleUser('moderator');
    $admin = roleUser('admin');

    $this->get('/')->assertStatus(503);
    $this->get('/products')->assertStatus(503);
    $this->actingAs($user)->get('/products')->assertStatus(503);
    $this->actingAs($mod)->get('/products')->assertStatus(503);

    // Admins bypass maintenance mode on public and admin routes.
    $this->actingAs($admin)->get('/')->assertOk();
    $this->actingAs($admin)->get('/admin')->assertOk();
});

it('gates Horizon dashboard strictly to admins and super_admins', function () {
    $user = User::factory()->create();
    $mod = roleUser('moderator');
    $admin = roleUser('admin');
    $super = roleUser('super_admin');

    expect(Gate::forUser(null)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($mod)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($super)->allows('viewHorizon'))->toBeTrue();
});
