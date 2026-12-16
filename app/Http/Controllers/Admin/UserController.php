<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Domain\Identity\Models\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $isSuper = $request->user()->hasRole(Role::SUPER_ADMIN);

        $users = User::query()
            ->with(['roles:id,slug,name', 'profile:id,user_id,username'])
            ->latest('id')
            ->paginate(25)
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'username' => $u->profile?->username,
                'verified' => $u->email_verified_at !== null,
                'roles' => $u->roles->pluck('slug')->values()->all(),
                'primary_role' => self::primaryRole($u->roles->pluck('slug')->all()),
                'created_at' => $u->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'assignable_roles' => $isSuper
                ? ['user', 'moderator', 'admin', 'super_admin']
                : ['user', 'moderator', 'admin'],
            'current_user_id' => $request->user()->id,
            'is_super_admin' => $isSuper,
        ]);
    }

    public function store(Request $request, ProvisionNewUser $provision): RedirectResponse
    {
        $isSuper = $request->user()->hasRole(Role::SUPER_ADMIN);
        $allowedRoles = $isSuper ? ['user', 'moderator', 'admin', 'super_admin'] : ['user', 'moderator', 'admin'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', Rules\Password::defaults()],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
        ]);

        (new RoleSeeder)->run();

        $created = DB::transaction(function () use ($validated, $provision) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $user = $provision->handle($user);
            if ($validated['role'] !== 'user') {
                $user->assignRole($validated['role']);
            }

            return $user;
        });

        AuditLog::record($request->user(), 'users.created', $created, ['role' => $validated['role']]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "Team member {$created->name} added as {$validated['role']}.",
            'variant' => 'success',
        ]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $isSuper = $actor->hasRole(Role::SUPER_ADMIN);
        $allowedRoles = $isSuper ? ['user', 'moderator', 'admin', 'super_admin'] : ['user', 'moderator', 'admin'];

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in($allowedRoles)],
        ]);

        if ($user->hasRole(Role::SUPER_ADMIN) && ! $isSuper) {
            abort(403, 'Only Super Admins can modify a Super Admin.');
        }

        if ($user->id === $actor->id && $validated['role'] !== Role::SUPER_ADMIN && $isSuper) {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'You cannot remove your own Super Admin role.',
                'variant' => 'error',
            ]);
        }

        (new RoleSeeder)->run();

        $targetSlugs = $validated['role'] === 'user' ? ['user'] : ['user', $validated['role']];
        $roleIds = Role::query()->whereIn('slug', $targetSlugs)->pluck('id')->all();
        $user->roles()->sync($roleIds);

        AuditLog::record($actor, 'users.role_updated', $user, ['role' => $validated['role']]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "{$user->name} is now {$validated['role']}.",
            'variant' => 'success',
        ]);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        if ($user->id === $actor->id) {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'You cannot delete your own account from here.',
                'variant' => 'error',
            ]);
        }

        if (($user->hasRole(Role::SUPER_ADMIN) || $user->hasRole('admin')) && ! $actor->hasRole(Role::SUPER_ADMIN)) {
            abort(403, 'Only Super Admins can delete admin accounts.');
        }

        $name = $user->name;
        $user->delete();

        AuditLog::record($actor, 'users.deleted', $actor, ['deleted_user' => $name]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "User {$name} removed.",
            'variant' => 'success',
        ]);
    }

    /** @param list<string> $roles */
    private static function primaryRole(array $roles): string
    {
        foreach ([Role::SUPER_ADMIN, 'admin', 'moderator', 'owner', 'user'] as $r) {
            if (in_array($r, $roles, true)) {
                return $r;
            }
        }

        return 'user';
    }
}
