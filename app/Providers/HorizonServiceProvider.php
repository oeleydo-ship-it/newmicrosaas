<?php

namespace App\Providers;

use App\Domain\Identity\Models\Role;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        // Enforce admin-only access in all environments (including local).
        Horizon::auth(function ($request) {
            $user = $request->user();

            return $user !== null && $user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN]);
        });
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            return $user !== null && $user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN]);
        });
    }
}
