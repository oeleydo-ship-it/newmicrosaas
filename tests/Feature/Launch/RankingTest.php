<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\FinalizeDailyRanking;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchRanking;
use App\Domain\Launch\Services\LaunchRankingService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function setLaunchTimezone(string $tz = 'America/Los_Angeles'): void
{
    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'launch_timezone'],
        ['value' => $tz, 'created_at' => now(), 'updated_at' => now()],
    );
}

function makeLiveLaunchForDate(string $localDate, string $name = 'Tool'): Launch
{
    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id, 'name' => $name]);
    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => $localDate,
        'tagline' => "{$name} launch",
    ]);
    $launch->forceFill(['status' => LaunchStatus::Live, 'activated_at' => $launch->scheduled_at])->save();

    return $launch->fresh();
}

function castLaunchVoteAt(Launch $launch, User $user, CarbonImmutable $at): void
{
    DB::table('launch_votes')->insert([
        'launch_id' => $launch->id,
        'user_id' => $user->id,
        'created_at' => $at->utc(),
    ]);
    $launch->increment('votes_count');
}

it('[RF 6] counts a 23:59 local vote for that day and a 00:01 vote for the next day in America/Los_Angeles', function () {
    setLaunchTimezone('America/Los_Angeles');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 12:00:00', 'America/Los_Angeles'));

    $day1 = makeLiveLaunchForDate('2026-06-10', 'Day1Tool');
    $day2 = makeLiveLaunchForDate('2026-06-11', 'Day2Tool');

    $v1 = User::factory()->create();
    $v2 = User::factory()->create();

    // 23:59 local on June 10 (06:59 UTC June 11) -> counts for June 10, NOT June 11.
    castLaunchVoteAt($day1, $v1, CarbonImmutable::parse('2026-06-10 23:59:00', 'America/Los_Angeles'));
    // 00:01 local on June 11 (07:01 UTC June 11) -> outside June 10 window for day1, inside June 11 for day2.
    castLaunchVoteAt($day1, $v2, CarbonImmutable::parse('2026-06-11 00:01:00', 'America/Los_Angeles'));
    castLaunchVoteAt($day2, $v2, CarbonImmutable::parse('2026-06-11 00:01:00', 'America/Los_Angeles'));

    $finalize = app(FinalizeDailyRanking::class);
    expect($finalize->handle(CarbonImmutable::parse('2026-06-10', 'America/Los_Angeles')))->toBe(1);
    expect($finalize->handle(CarbonImmutable::parse('2026-06-11', 'America/Los_Angeles')))->toBe(1);

    $r1 = LaunchRanking::whereDate('date', '2026-06-10')->sole();
    $r2 = LaunchRanking::whereDate('date', '2026-06-11')->sole();

    expect($r1->launch_id)->toBe($day1->id)->and($r1->votes)->toBe(1)->and($r1->rank)->toBe(1)
        ->and($r1->badge)->toBe(FinalizeDailyRanking::BADGE_PRODUCT_OF_THE_DAY)
        ->and($r2->launch_id)->toBe($day2->id)->and($r2->votes)->toBe(1)->and($r2->rank)->toBe(1);
});

it('[RF 6] finalizes 23-hour spring-forward and 25-hour fall-back DST days accurately', function () {
    setLaunchTimezone('America/Los_Angeles');

    // Spring-forward in America/Los_Angeles: 2026-03-08 (23-hour day: PST UTC-8 -> PDT UTC-7).
    $this->travelTo(CarbonImmutable::parse('2026-03-08 00:30:00', 'America/Los_Angeles'));
    $spring = makeLiveLaunchForDate('2026-03-08', 'SpringTool');
    expect($spring->scheduled_at->diffInHours($spring->ends_at))->toBe(23.0);

    castLaunchVoteAt($spring, User::factory()->create(), CarbonImmutable::parse('2026-03-08 23:59:59', 'America/Los_Angeles'));
    castLaunchVoteAt($spring, User::factory()->create(), CarbonImmutable::parse('2026-03-09 00:00:00', 'America/Los_Angeles'));

    app(FinalizeDailyRanking::class)->handle(CarbonImmutable::parse('2026-03-08', 'America/Los_Angeles'));
    expect(LaunchRanking::whereDate('date', '2026-03-08')->sole()->votes)->toBe(1);

    // Fall-back in America/Los_Angeles: 2026-11-01 (25-hour day: PDT UTC-7 -> PST UTC-8).
    $this->travelTo(CarbonImmutable::parse('2026-11-01 00:30:00', 'America/Los_Angeles'));
    $fall = makeLiveLaunchForDate('2026-11-01', 'FallTool');
    expect($fall->scheduled_at->diffInHours($fall->ends_at))->toBe(25.0);

    castLaunchVoteAt($fall, User::factory()->create(), CarbonImmutable::parse('2026-11-01 23:59:59', 'America/Los_Angeles'));
    castLaunchVoteAt($fall, User::factory()->create(), CarbonImmutable::parse('2026-11-02 00:00:00', 'America/Los_Angeles'));

    app(FinalizeDailyRanking::class)->handle(CarbonImmutable::parse('2026-11-01', 'America/Los_Angeles'));
    expect(LaunchRanking::whereDate('date', '2026-11-01')->sole()->votes)->toBe(1);
});

it('[RF 6] finalized snapshot is immutable after later votes and a second run is a no-op', function () {
    setLaunchTimezone('America/Los_Angeles');
    $this->travelTo(CarbonImmutable::parse('2026-08-01 12:00:00', 'America/Los_Angeles'));

    $a = makeLiveLaunchForDate('2026-08-01', 'Alpha');
    $b = makeLiveLaunchForDate('2026-08-01', 'Beta');

    castLaunchVoteAt($a, User::factory()->create(), CarbonImmutable::parse('2026-08-01 10:00:00', 'America/Los_Angeles'));
    castLaunchVoteAt($a, User::factory()->create(), CarbonImmutable::parse('2026-08-01 11:00:00', 'America/Los_Angeles'));
    castLaunchVoteAt($b, User::factory()->create(), CarbonImmutable::parse('2026-08-01 12:00:00', 'America/Los_Angeles'));

    $finalize = app(FinalizeDailyRanking::class);
    expect($finalize->handle(CarbonImmutable::parse('2026-08-01', 'America/Los_Angeles')))->toBe(2);

    // Add 5 late votes to Beta after finalization.
    for ($i = 0; $i < 5; $i++) {
        castLaunchVoteAt($b, User::factory()->create(), CarbonImmutable::parse('2026-08-01 15:00:00', 'America/Los_Angeles'));
    }

    // Second run is a no-op; Alpha stays #1 with 2 votes and Beta stays #2 with 1 vote.
    expect($finalize->handle(CarbonImmutable::parse('2026-08-01', 'America/Los_Angeles')))->toBe(0);

    $rows = LaunchRanking::whereDate('date', '2026-08-01')->orderBy('rank')->get();
    expect($rows->pluck('launch_id')->all())->toBe([$a->id, $b->id])
        ->and($rows->pluck('votes')->all())->toBe([2, 1]);
});

it('[RF 6] excludes votes from accounts with unresolved abuse flags and awards Product of the Day and Top 5', function () {
    setLaunchTimezone('America/Los_Angeles');
    $this->travelTo(CarbonImmutable::parse('2026-08-10 12:00:00', 'America/Los_Angeles'));

    $launches = [];
    for ($i = 1; $i <= 6; $i++) {
        $launches[$i] = makeLiveLaunchForDate('2026-08-10', "Tool {$i}");
    }

    // Give launch 1 two clean votes; give launch 2 one clean vote + three flagged votes.
    castLaunchVoteAt($launches[1], User::factory()->create(), CarbonImmutable::parse('2026-08-10 10:00:00', 'America/Los_Angeles'));
    castLaunchVoteAt($launches[1], User::factory()->create(), CarbonImmutable::parse('2026-08-10 11:00:00', 'America/Los_Angeles'));

    castLaunchVoteAt($launches[2], User::factory()->create(), CarbonImmutable::parse('2026-08-10 10:00:00', 'America/Los_Angeles'));
    for ($i = 0; $i < 3; $i++) {
        $flagged = User::factory()->create();
        DB::table('abuse_flags')->insert([
            'user_id' => $flagged->id,
            'kind' => 'vote_burst',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        castLaunchVoteAt($launches[2], $flagged, CarbonImmutable::parse('2026-08-10 11:00:00', 'America/Los_Angeles'));
    }

    // A resolved flag does NOT exclude the user's vote.
    $resolvedUser = User::factory()->create();
    DB::table('abuse_flags')->insert([
        'user_id' => $resolvedUser->id,
        'kind' => 'vote_burst',
        'resolved_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    castLaunchVoteAt($launches[1], $resolvedUser, CarbonImmutable::parse('2026-08-10 12:00:00', 'America/Los_Angeles'));

    app(FinalizeDailyRanking::class)->handle(CarbonImmutable::parse('2026-08-10', 'America/Los_Angeles'));

    $rows = LaunchRanking::whereDate('date', '2026-08-10')->orderBy('rank')->get();
    expect($rows)->toHaveCount(6)
        ->and($rows[0]->launch_id)->toBe($launches[1]->id)
        ->and($rows[0]->votes)->toBe(3)
        ->and($rows[0]->badge)->toBe(FinalizeDailyRanking::BADGE_PRODUCT_OF_THE_DAY)
        ->and($rows[1]->launch_id)->toBe($launches[2]->id)
        ->and($rows[1]->votes)->toBe(1)
        ->and($rows[1]->badge)->toBe(FinalizeDailyRanking::BADGE_TOP_5)
        ->and($rows[4]->badge)->toBe(FinalizeDailyRanking::BADGE_TOP_5)
        ->and($rows[5]->badge)->toBeNull();
});

it('builds weekly and monthly leaderboards from immutable daily snapshots', function () {
    setLaunchTimezone('America/Los_Angeles');
    $this->travelTo(CarbonImmutable::parse('2026-09-01 12:00:00', 'America/Los_Angeles'));

    $l1 = makeLiveLaunchForDate('2026-09-01', 'Sep1');
    $l2 = makeLiveLaunchForDate('2026-09-03', 'Sep3');

    castLaunchVoteAt($l1, User::factory()->create(), CarbonImmutable::parse('2026-09-01 10:00:00', 'America/Los_Angeles'));
    castLaunchVoteAt($l2, User::factory()->create(), CarbonImmutable::parse('2026-09-03 10:00:00', 'America/Los_Angeles'));
    castLaunchVoteAt($l2, User::factory()->create(), CarbonImmutable::parse('2026-09-03 11:00:00', 'America/Los_Angeles'));

    $finalize = app(FinalizeDailyRanking::class);
    $finalize->handle(CarbonImmutable::parse('2026-09-01', 'America/Los_Angeles'));
    $finalize->handle(CarbonImmutable::parse('2026-09-03', 'America/Los_Angeles'));

    $service = app(LaunchRankingService::class);
    $weekly = $service->weekly(CarbonImmutable::parse('2026-09-01', 'America/Los_Angeles'));
    $monthly = $service->monthly(2026, 9);

    expect($weekly->pluck('launch_id')->all())->toBe([$l2->id, $l1->id])
        ->and($weekly->pluck('votes')->all())->toBe([2, 1])
        ->and($monthly->pluck('launch_id')->all())->toBe([$l2->id, $l1->id]);
});
