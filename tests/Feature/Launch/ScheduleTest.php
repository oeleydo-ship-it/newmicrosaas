<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function ownedPublishedProduct(?User $owner = null): Product
{
    $owner ??= User::factory()->create();

    return Product::factory()->published()->create(['owner_id' => $owner->id]);
}

it('denies non-owners with 403 when scheduling a launch', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    $date = LaunchSettings::today()->addDay()->toDateString();

    $this->actingAs($stranger)
        ->postJson('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => $date,
            'tagline' => 'Trying to launch someone else product',
        ])
        ->assertForbidden();

    expect(Launch::count())->toBe(0);
});

it('denies unverified owners from scheduling a launch', function () {
    $unverified = User::factory()->unverified()->create();
    $product = ownedPublishedProduct($unverified);
    $date = LaunchSettings::today()->addDay()->toDateString();

    $this->actingAs($unverified)
        ->post('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => $date,
            'tagline' => 'Unverified launch',
        ])
        ->assertRedirect('/verify-email');

    expect(fn () => app(ScheduleLaunch::class)->handle($unverified, $product, [
        'launch_date' => $date,
        'tagline' => 'Unverified launch',
    ]))->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
});

it('rejects unpublished products with 422', function () {
    $owner = User::factory()->create();
    $draftProduct = Product::factory()->create(['owner_id' => $owner->id]);
    $date = LaunchSettings::today()->addDay()->toDateString();

    $this->actingAs($owner)
        ->postJson('/owner/launches', [
            'product_id' => $draftProduct->id,
            'launch_date' => $date,
            'tagline' => 'Launching a draft product',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('product_id');
});

it('rejects past dates in the configured launch timezone with 422', function () {
    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'launch_timezone'],
        ['value' => 'America/Los_Angeles', 'updated_at' => now(), 'created_at' => now()],
    );

    // 2026-06-15 02:00 UTC is still 2026-06-14 19:00 in America/Los_Angeles.
    $this->travelTo(CarbonImmutable::parse('2026-06-15 02:00:00', 'UTC'));

    $owner = User::factory()->create();
    $product = ownedPublishedProduct($owner);

    // 2026-06-13 is yesterday in LA -> 422.
    $this->actingAs($owner)
        ->postJson('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => '2026-06-13',
            'tagline' => 'Yesterday launch',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('launch_date');

    // 2026-06-14 is today in LA (even though UTC is already 2026-06-15) -> allowed!
    $this->actingAs($owner)
        ->post('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => '2026-06-14',
            'tagline' => 'Today in LA launch',
        ])
        ->assertRedirect('/owner/launches');

    $launch = Launch::sole();
    expect($launch->status)->toBe(LaunchStatus::Scheduled)
        ->and($launch->launch_date->toDateString())->toBe('2026-06-14')
        // 2026-06-14 00:00 PDT (UTC-7) == 2026-06-14 07:00 UTC
        ->and($launch->scheduled_at->toIso8601String())->toBe('2026-06-14T07:00:00+00:00')
        ->and($launch->ends_at->toIso8601String())->toBe('2026-06-15T07:00:00+00:00');
});

it('enforces one launch per product per day via validation and database unique index', function () {
    $owner = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    $date = LaunchSettings::today()->addDays(2)->toDateString();

    $this->actingAs($owner)
        ->post('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => $date,
            'tagline' => 'First launch',
        ])
        ->assertRedirect('/owner/launches');

    $this->actingAs($owner)
        ->postJson('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => $date,
            'tagline' => 'Duplicate launch same day',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('launch_date');

    // Direct DB insert also fails via partial unique index.
    expect(fn () => DB::transaction(fn () => DB::table('launches')->insert([
        'product_id' => $product->id,
        'slug' => 'direct-dup-slug',
        'status' => 'scheduled',
        'tagline' => 'Dup',
        'launch_date' => $date,
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(UniqueConstraintViolationException::class);

    // Different day for the same product is allowed.
    $this->actingAs($owner)
        ->post('/owner/launches', [
            'product_id' => $product->id,
            'launch_date' => LaunchSettings::today()->addDays(3)->toDateString(),
            'tagline' => 'Next day launch',
        ])
        ->assertRedirect('/owner/launches');

    expect(Launch::count())->toBe(2);
});

it('supports draft and pending_approval statuses and hides them from guests', function () {
    $owner = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    $date = LaunchSettings::today()->addDays(2)->toDateString();

    $draft = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => $date,
        'tagline' => 'Draft launch',
        'save_as_draft' => true,
    ]);
    expect($draft->status)->toBe(LaunchStatus::Draft);

    $this->get('/launches/'.$draft->slug)->assertForbidden();
    $this->actingAs($owner)->get('/launches/'.$draft->slug)->assertOk();

    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'launch_require_approval'],
        ['value' => '1', 'updated_at' => now(), 'created_at' => now()],
    );
    $pending = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->addDays(4)->toDateString(),
        'tagline' => 'Pending launch',
    ]);
    expect($pending->status)->toBe(LaunchStatus::PendingApproval);
    auth()->logout();
    $this->get('/launches/'.$pending->slug)->assertForbidden();
});

it('allows owners to edit and cancel scheduled launches but not live ones', function () {
    $owner = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    $date = LaunchSettings::today()->addDays(2)->toDateString();

    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => $date,
        'tagline' => 'Original tagline',
    ]);

    $this->actingAs($owner)
        ->put('/owner/launches/'.$launch->id, [
            'launch_date' => LaunchSettings::today()->addDays(5)->toDateString(),
            'tagline' => 'Updated tagline',
            'description' => 'Updated notes',
        ])
        ->assertRedirect('/owner/launches');

    expect($launch->fresh()->tagline)->toBe('Updated tagline');

    // Once Live, owner cannot edit or delete.
    $launch->forceFill(['status' => LaunchStatus::Live, 'activated_at' => now()])->save();

    $this->actingAs($owner)
        ->putJson('/owner/launches/'.$launch->id, [
            'launch_date' => LaunchSettings::today()->addDays(5)->toDateString(),
            'tagline' => 'Should fail',
        ])
        ->assertForbidden();

    $this->actingAs($owner)
        ->deleteJson('/owner/launches/'.$launch->id)
        ->assertForbidden();
});

it('stores launch votes in launch_votes without changing products.votes_count', function () {
    $owner = User::factory()->create();
    $voter = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    expect($product->fresh()->votes_count)->toBe(0);

    $launch = app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->toDateString(),
        'tagline' => 'Launch day',
    ]);

    DB::table('launch_votes')->insert([
        'launch_id' => $launch->id,
        'user_id' => $voter->id,
        'created_at' => now(),
    ]);
    $launch->increment('votes_count');

    expect(DB::table('launch_votes')->where('launch_id', $launch->id)->count())->toBe(1)
        ->and(DB::table('product_votes')->where('product_id', $product->id)->count())->toBe(0)
        ->and($launch->fresh()->votes_count)->toBe(1)
        ->and($product->fresh()->votes_count)->toBe(0);
});

it('renders the owner launches dashboard page', function () {
    $owner = User::factory()->create();
    $product = ownedPublishedProduct($owner);
    app(ScheduleLaunch::class)->handle($owner, $product, [
        'launch_date' => LaunchSettings::today()->addDay()->toDateString(),
        'tagline' => 'Dashboard launch',
    ]);

    $this->actingAs($owner)
        ->get('/owner/launches')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Owner/Launches/Index')
            ->has('launches.data', 1)
            ->where('launches.data.0.tagline', 'Dashboard launch'));
});
