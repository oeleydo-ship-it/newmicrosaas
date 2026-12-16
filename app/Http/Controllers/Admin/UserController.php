<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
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
                'created_at' => $u->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Users', ['users' => $users]);
    }
}
