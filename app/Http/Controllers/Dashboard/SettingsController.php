<?php

namespace App\Http\Controllers\Dashboard;

use App\Domain\Community\Services\NotificationPreferences;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Domain\Identity\Actions\UpdatePublicProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\PublicProfileRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings: public profile, notification email preferences, and (via ProfileController) account, password and deletion. */
class SettingsController extends Controller
{
    public function edit(Request $request, ProvisionNewUser $provision): Response
    {
        $user = $request->user();
        $profile = $provision->profileFor($user);

        return Inertia::render('Dashboard/Settings', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'profile' => [
                'username' => $profile->username,
                'display_name' => $profile->display_name,
                'bio' => $profile->bio,
                'website' => $profile->website,
                'is_public' => $profile->is_public,
            ],
            'limits' => config('community.profile'),
            'notification_types' => collect((array) config('community.notifications.types'))->filter(fn (array $t) => ! isset($t['roles']) || $user->hasAnyRole($t['roles']))->map(fn (array $t, string $key) => [
                'type' => $key,
                'label' => $t['label'],
                'description' => $t['description'],
                'email' => NotificationPreferences::forUser($user)[$key],
            ])->values()->all(),
        ]);
    }

    public function updateProfile(PublicProfileRequest $request, UpdatePublicProfile $update, ProvisionNewUser $provision): RedirectResponse
    {
        $provision->profileFor($request->user());
        $update->handle($request->user(), $request->validated());

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Public profile saved.', 'variant' => 'success']);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'array'], 'email.*' => ['boolean']]);
        NotificationPreferences::update($request->user(), array_map('boolval', $data['email']));

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Notification preferences saved.', 'variant' => 'success']);
    }
}
