<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

class SocialAuthController extends Controller
{
    public function redirect(string $provider): SymfonyRedirect
    {
        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider, ProvisionNewUser $provision): RedirectResponse
    {
        try {
            $social = Socialite::driver($provider)->user();
        } catch (InvalidStateException|ClientException) {
            return redirect()->route('login')->withErrors([
                'email' => 'Social sign-in failed. Please try again or use your password.',
            ]);
        }

        abort_unless($social->getEmail(), 422, 'The provider did not return an email address.');

        $email = Str::lower($social->getEmail());

        // Never sign in to a pre-existing account by email match alone: an
        // unverified provider email would allow account takeover.
        if (User::where('email', $email)->exists()) {
            return redirect()->route('login')->withErrors([
                'email' => 'An account with this email already exists. Sign in with your password.',
            ]);
        }

        $user = DB::transaction(function () use ($social, $email, $provision) {
            $user = User::create([
                'name' => $social->getName() ?: $social->getNickname() ?: 'User',
                'email' => $email,
                'password' => Str::random(40),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return $provision->handle($user);
        });

        Auth::login($user);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
