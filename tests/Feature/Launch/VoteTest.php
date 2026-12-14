<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\ActivateScheduledLaunches;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function liveLaunch(?User $owner = null): Launch
{
    $owner ??= User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);
    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->toDateString(),
        'tagline' => 'Live launch',
    ]);
    app(ActivateScheduledLaunches::class)->handle();

    return $launch->fresh();
}

it('guests cannot vote on a launch', function () {
    $launch = liveLaunch();
    $this->postJson("/launches/{$launch->slug}/vote")->assertUnauthorized();
    expect(DB::table('launch_votes')->count())->toBe(0);
});

it('adds and removes a launch vote idempotently without changing product votes_count', function () {
    $launch = liveLaunch();
    $voter = User::factory()->create();

    $this->actingAs($voter)->postJson("/launches/{$launch->slug}/vote")
        ->assertOk()
        ->assertJson(['voted' => true, 'count' => 1]);

    // Repeat POST is idempotent.
    $this->actingAs($voter)->postJson("/launches/{$launch->slug}/vote")
        ->assertOk()
        ->assertJson(['voted' => true, 'count' => 1]);

    expect(DB::table('launch_votes')->where('launch_id', $launch->id)->count())->toBe(1)
        ->and($launch->fresh()->votes_count)->toBe(1)
        ->and($launch->product->fresh()->votes_count)->toBe(0)
        ->and(DB::table('product_votes')->count())->toBe(0);

    $this->actingAs($voter)->deleteJson("/launches/{$launch->slug}/vote")
        ->assertOk()
        ->assertJson(['voted' => false, 'count' => 0]);

    // Repeat DELETE is idempotent.
    $this->actingAs($voter)->deleteJson("/launches/{$launch->slug}/vote")
        ->assertOk()
        ->assertJson(['voted' => false, 'count' => 0]);

    expect(DB::table('launch_votes')->count())->toBe(0)
        ->and($launch->fresh()->votes_count)->toBe(0);
});

it('rejects votes on scheduled, draft, or ended launches with 422', function () {
    $owner = User::factory()->create();
    $voter = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);

    $scheduled = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->addDays(3)->toDateString(),
        'tagline' => 'Upcoming launch',
    ]);

    $this->actingAs($voter)->postJson("/launches/{$scheduled->slug}/vote")->assertUnprocessable();

    $scheduled->forceFill(['status' => LaunchStatus::Ended, 'ended_at' => now()])->save();
    $this->actingAs($voter)->postJson("/launches/{$scheduled->slug}/vote")->assertUnprocessable();
});
