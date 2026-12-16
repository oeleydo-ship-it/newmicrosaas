<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\RuntimeConfig;
use App\Domain\Admin\Services\Settings;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Domain\Identity\Models\Role;
use App\Http\Middleware\EnsureInstalled;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

/**
 * First-visit installation wizard (/setup): creates the initial Super Admin account
 * when no users exist yet, then permanently locks itself.
 */
class SetupController extends Controller
{
    public function show(): Response|RedirectResponse
    {
        if (User::query()->exists()) {
            EnsureInstalled::markInstalled();

            return redirect()->route('home');
        }

        return Inertia::render('Setup/Index', [
            'default_app_name' => (string) config('app.name', 'AI SaaS Directory'),
        ]);
    }

    public function store(
        Request $request,
        ProvisionNewUser $provision,
        Settings $settings,
        RuntimeConfig $runtimeConfig,
    ): RedirectResponse {
        if (User::query()->exists()) {
            EnsureInstalled::markInstalled();
            abort(403, 'Initial setup has already been completed.');
        }

        $validated = $request->validate([
            'site_name' => ['nullable', 'string', 'min:2', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Ensure roles, permissions, and default categories exist on a fresh database.
        (new RoleSeeder)->run();
        (new \Database\Seeders\CategorySeeder)->run();

        $user = DB::transaction(function () use ($validated, $provision) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $user = $provision->handle($user);
            $user->assignRole(Role::SUPER_ADMIN);

            return $user;
        });

        if (! empty($validated['site_name'])) {
            $settings->set('app_name', trim($validated['site_name']), secret: false, public: true);
            $runtimeConfig->apply($settings);
        }

        EnsureInstalled::markInstalled();

        Auth::login($user);

        return redirect()->route('admin.settings')->with('toast', [
            'id' => uniqid('t', true),
            'message' => 'Super Admin account created! Configure your site settings below.',
            'variant' => 'success',
        ]);
    }
}
