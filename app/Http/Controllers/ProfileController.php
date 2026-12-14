<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Actions\DeleteUserAccount;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Http\Controllers\Dashboard\SettingsController;
use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        // /profile and /dashboard/settings are the same page (account lives here, the rest in SettingsController).
        return app(SettingsController::class)->edit($request, app(ProvisionNewUser::class));
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, DeleteUserAccount $delete): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $delete->handle($user); // anonymises reviews, removes votes/bookmarks/notifications (docs/COMMUNITY.md)

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
