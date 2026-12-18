<?php

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\Role;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;

function userWithRole(string $role, bool $verified = true): User
{
    $user = $verified ? User::factory()->create() : User::factory()->unverified()->create();
    $user->assignRole($role);

    return $user;
}

test('seeder creates the five roles idempotently', function () {
    $this->seed(RoleSeeder::class);

    expect(Role::pluck('slug')->sort()->values()->all())
        ->toBe(['admin', 'moderator', 'product_owner', 'super_admin', 'user']);
});

test('user has role helpers', function () {
    $user = userWithRole('moderator');

    expect($user->hasRole('moderator'))->toBeTrue()
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->hasAnyRole(['admin', 'moderator']))->toBeTrue();
});

test('permissions are resolved through roles and gates', function () {
    $moderator = userWithRole('moderator');
    $user = userWithRole('user');

    expect($moderator->can('moderation.review'))->toBeTrue()
        ->and($moderator->can('admin.settings'))->toBeFalse()
        ->and($user->can('moderation.review'))->toBeFalse()
        ->and($user->can('products.submit'))->toBeTrue();
});

test('super admin passes every gate', function () {
    $super = userWithRole('super_admin');

    expect($super->can('admin.settings'))->toBeTrue()
        ->and(Gate::forUser($super)->allows('anything.at.all'))->toBeTrue();
});

test('moderator cannot access admin settings', function () {
    $this->actingAs(userWithRole('moderator'))
        ->get('/admin/settings')
        ->assertForbidden();
});

test('admin can access admin dashboard', function () {
    $this->actingAs(userWithRole('admin'))
        ->get('/admin')
        ->assertOk();
});

test('moderator can access moderation area but regular user cannot', function () {
    $this->actingAs(userWithRole('moderator'))->get('/moderation')->assertOk();
    $this->actingAs(userWithRole('user'))->get('/moderation')->assertForbidden();
});

test('guests are redirected to login from admin', function () {
    $this->get('/admin')->assertRedirect('/login');
});

test('submit is gated: guests to login, unverified to verify-email, users without permission get 403', function () {
    Queue::fake();

    $this->post('/submit', ['url' => 'https://example.com'])->assertRedirect('/login');

    $this->actingAs(userWithRole('user', verified: false))
        ->post('/submit', ['url' => 'https://example.com'])
        ->assertRedirect('/verify-email');

    // verified, but no role and therefore no products.submit permission
    $this->actingAs(User::factory()->create())
        ->post('/submit', ['url' => 'https://example.com'])
        ->assertForbidden();

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('verified user with the permission can submit through the real controller', function () {
    Queue::fake();

    $this->actingAs(userWithRole('user'))
        ->post('/submit', ['url' => 'https://example.com'])
        ->assertRedirect();

    expect(Submission::count())->toBe(1);
});

test('registration assigns the user role and creates a profile', function () {
    $this->post('/register', [
        'name' => 'New Person',
        'email' => 'new@example.com',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ])->assertRedirect();

    $user = User::where('email', 'new@example.com')->firstOrFail();

    expect($user->hasRole('user'))->toBeTrue()
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->profile)->toBeInstanceOf(Profile::class)
        ->and($user->profile->username)->not->toBeEmpty();
});

test('profile usernames are unique', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $a->profile()->create(['username' => 'same']);

    expect(fn () => $b->profile()->create(['username' => 'same']))
        ->toThrow(QueryException::class);
});

test('profile exposes privacy flags defaulting to public', function () {
    $profile = User::factory()->create()->profile()->create(['username' => 'jane', 'links' => ['https://example.com']]);

    expect($profile->fresh()->is_public)->toBeTrue()
        ->and($profile->fresh()->show_email)->toBeFalse()
        ->and($profile->fresh()->links)->toBe(['https://example.com']);
});

test('dev seeder does not run outside local', function () {
    expect(app()->environment('local'))->toBeFalse();
    $this->seed(DevSeeder::class);
    expect(User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->count())->toBe(0);
});

test('dev seeder creates the super admin in local', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DevSeeder::class);
    $this->seed(DevSeeder::class);

    $admin = User::where('email', 'superadmin@example.test')->firstOrFail();
    expect($admin->hasRole('super_admin'))->toBeTrue()
        ->and(User::where('email', 'member@example.test')->firstOrFail()->hasRole('user'))->toBeTrue()
        ->and(User::count())->toBe(2); // super admin + the verified dev member used by the e2e
});

test('database seeder is idempotent and seeds all roles', function () {
    $this->seed(DatabaseSeeder::class);
    $counts = [Role::count(), Permission::count(), User::count()];
    $this->seed(DatabaseSeeder::class);

    expect(Role::count())->toBe(5)
        ->and([Role::count(), Permission::count(), User::count()])->toBe($counts);
});

test('provisioning failure leaves no user row behind', function () {
    Role::where('slug', 'user')->delete();

    $this->post('/register', [
        'name' => 'Orphan',
        'email' => 'orphan@example.com',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ]);

    expect(User::where('email', 'orphan@example.com')->exists())->toBeFalse();
});
