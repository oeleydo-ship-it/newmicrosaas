<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\ActivateScheduledLaunches;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('activates scheduled launches at the exact scheduled instant and is idempotent', function () {
    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'launch_timezone'],
        ['value' => 'America/Los_Angeles', 'updated_at' => now(), 'created_at' => now()],
    );

    // Start on 2026-07-01 12:00 UTC (05:00 PDT). Schedule for 2026-07-02.
    $this->travelTo(CarbonImmutable::parse('2026-07-01 12:00:00', 'UTC'));

    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);

    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => '2026-07-02',
        'tagline' => 'July 2 Launch',
    ]);

    // 1 second before 2026-07-02 00:00 PDT (07:00 UTC): must stay Scheduled.
    $activator = app(ActivateScheduledLaunches::class);
    $before = CarbonImmutable::parse('2026-07-02 06:59:59', 'UTC');
    expect($activator->handle($before))->toBe(0)
        ->and($launch->fresh()->status)->toBe(LaunchStatus::Scheduled)
        ->and($launch->fresh()->activated_at)->toBeNull();

    // At 2026-07-02 07:00:00 UTC: flips to Live exactly once.
    $atLaunch = CarbonImmutable::parse('2026-07-02 07:00:00', 'UTC');
    expect($activator->handle($atLaunch))->toBe(1);

    $live = $launch->fresh();
    expect($live->status)->toBe(LaunchStatus::Live)
        ->and($live->activated_at?->toIso8601String())->toBe('2026-07-02T07:00:00+00:00');

    // Second run later is a no-op and preserves activated_at.
    $later = CarbonImmutable::parse('2026-07-02 07:05:00', 'UTC');
    expect($activator->handle($later))->toBe(0)
        ->and($launch->fresh()->activated_at?->toIso8601String())->toBe('2026-07-02T07:00:00+00:00');

    // At 2026-07-03 07:00:00 UTC: ends cleanly and idempotently.
    $atEnd = CarbonImmutable::parse('2026-07-03 07:00:00', 'UTC');
    expect($activator->endExpired($atEnd))->toBe(1)
        ->and($launch->fresh()->status)->toBe(LaunchStatus::Ended)
        ->and($activator->endExpired($atEnd->addMinute()))->toBe(0);
});

it('never activates draft or pending_approval launches', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-01 12:00:00', 'UTC'));

    $owner = User::factory()->create();
    $p1 = Product::factory()->published()->create(['owner_id' => $owner->id]);
    $p2 = Product::factory()->published()->create(['owner_id' => $owner->id]);

    $draft = app(ScheduleLaunch::class)->handle($owner, $p1, [
        'launch_date' => '2026-07-02',
        'tagline' => 'Draft only',
        'save_as_draft' => true,
    ]);

    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'launch_require_approval'],
        ['value' => '1', 'updated_at' => now(), 'created_at' => now()],
    );
    $pending = app(ScheduleLaunch::class)->handle($owner, $p2, [
        'launch_date' => '2026-07-02',
        'tagline' => 'Waiting for moderator',
    ]);

    $after = CarbonImmutable::parse('2026-07-02 12:00:00', 'UTC');
    expect(app(ActivateScheduledLaunches::class)->handle($after))->toBe(0)
        ->and($draft->fresh()->status)->toBe(LaunchStatus::Draft)
        ->and($pending->fresh()->status)->toBe(LaunchStatus::PendingApproval);
});

it('lists live, upcoming and past launches publicly and renders launch detail pages', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-02 12:00:00', 'UTC'));

    $owner = User::factory()->create();
    $p1 = Product::factory()->published()->create(['owner_id' => $owner->id, 'name' => 'Alpha AI']);
    $p2 = Product::factory()->published()->create(['owner_id' => $owner->id, 'name' => 'Beta AI']);

    $todayLaunch = app(ScheduleLaunch::class)->handle($owner, $p1, [
        'launch_date' => '2026-07-02',
        'tagline' => 'Alpha goes live today',
    ]);
    $upcomingLaunch = app(ScheduleLaunch::class)->handle($owner, $p2, [
        'launch_date' => '2026-07-05',
        'tagline' => 'Beta coming soon',
    ]);

    $this->artisan('launches:activate')->assertSuccessful();

    $this->get('/launches')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Launches/Index')
            ->where('view', 'live')
            ->where('counts.live', 1)
            ->where('counts.upcoming', 1)
            ->has('launches.data', 1)
            ->where('launches.data.0.slug', $todayLaunch->slug));

    $this->get('/launches?view=upcoming')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Launches/Index')
            ->where('view', 'upcoming')
            ->has('launches.data', 1)
            ->where('launches.data.0.slug', $upcomingLaunch->slug));

    $this->get('/launches/'.$todayLaunch->slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Launches/Show')
            ->where('launch.status', 'live')
            ->where('product.name', 'Alpha AI'));
});
