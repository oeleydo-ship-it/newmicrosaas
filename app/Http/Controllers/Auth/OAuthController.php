<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Admin\Services\Settings;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * OAuth 2.0 Authorization Code login for Google (Gmail) and GitHub.
 * Configured dynamically by Super Admin in /admin/settings -> OAuth tab.
 */
class OAuthController extends Controller
{
    public function redirect(Request $request, string $provider, Settings $settings): RedirectResponse
    {
        $cfg = $this->providerConfig($provider, $settings);
        if (! $cfg['enabled'] || $cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return redirect()->route('login')->with('toast', [
                'id' => uniqid('t', true),
                'message' => ucfirst($provider).' sign-in is not configured yet.',
                'variant' => 'error',
            ]);
        }

        $state = Str::random(40);
        $request->session()->put("oauth_state_{$provider}", $state);

        $callback = route('oauth.callback', ['provider' => $provider]);

        if ($provider === 'google') {
            $url = 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'client_id' => $cfg['client_id'],
                'redirect_uri' => $callback,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'state' => $state,
                'prompt' => 'select_account',
            ]);

            return redirect()->away($url);
        }

        $url = 'https://github.com/login/oauth/authorize?'.http_build_query([
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $callback,
            'scope' => 'read:user user:email',
            'state' => $state,
        ]);

        return redirect()->away($url);
    }

    public function callback(
        Request $request,
        string $provider,
        Settings $settings,
        ProvisionNewUser $provision,
    ): RedirectResponse {
        $expectedState = (string) $request->session()->pull("oauth_state_{$provider}", '');
        $receivedState = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === '' || ! hash_equals($expectedState, $receivedState) || $code === '') {
            return redirect()->route('login')->with('toast', [
                'id' => uniqid('t', true),
                'message' => ucfirst($provider).' login was cancelled or expired. Please try again.',
                'variant' => 'error',
            ]);
        }

        $cfg = $this->providerConfig($provider, $settings);
        if (! $cfg['enabled'] || $cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return redirect()->route('login')->with('toast', [
                'id' => uniqid('t', true),
                'message' => ucfirst($provider).' sign-in is disabled.',
                'variant' => 'error',
            ]);
        }

        $callback = route('oauth.callback', ['provider' => $provider]);

        try {
            $profile = $provider === 'google'
                ? $this->fetchGoogleProfile($code, $cfg['client_id'], $cfg['client_secret'], $callback)
                : $this->fetchGithubProfile($code, $cfg['client_id'], $cfg['client_secret'], $callback);
        } catch (Throwable) {
            return redirect()->route('login')->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'Could not complete '.ucfirst($provider).' sign-in. Please try again.',
                'variant' => 'error',
            ]);
        }

        if ($profile['email'] === '' || $profile['id'] === '') {
            return redirect()->route('login')->with('toast', [
                'id' => uniqid('t', true),
                'message' => ucfirst($provider).' did not provide a verified email address.',
                'variant' => 'error',
            ]);
        }

        $idColumn = $provider === 'google' ? 'google_id' : 'github_id';
        $email = mb_strtolower(trim($profile['email']));

        $user = DB::transaction(function () use ($idColumn, $profile, $email, $provision) {
            $existing = User::query()
                ->where($idColumn, $profile['id'])
                ->orWhere('email', $email)
                ->first();

            if ($existing) {
                $updates = [$idColumn => $profile['id']];
                if ($existing->email_verified_at === null) {
                    $updates['email_verified_at'] = now();
                }
                if (! $existing->avatar_url && $profile['avatar']) {
                    $updates['avatar_url'] = $profile['avatar'];
                }
                $existing->forceFill($updates)->save();

                return $existing;
            }

            $user = User::create([
                'name' => $profile['name'] !== '' ? $profile['name'] : explode('@', $email)[0],
                'email' => $email,
                'password' => Hash::make(Str::random(32)),
            ]);
            $user->forceFill([
                'email_verified_at' => now(),
                $idColumn => $profile['id'],
                'avatar_url' => $profile['avatar'],
            ])->save();

            return $provision->handle($user);
        });

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** @return array{enabled: bool, client_id: string, client_secret: string} */
    private function providerConfig(string $provider, Settings $settings): array
    {
        return [
            'enabled' => (bool) $settings->get("oauth_{$provider}_enabled", false),
            'client_id' => trim((string) $settings->get("oauth_{$provider}_client_id", config("services.{$provider}.client_id", ''))),
            'client_secret' => trim((string) $settings->get("oauth_{$provider}_client_secret", config("services.{$provider}.client_secret", ''))),
        ];
    }

    /** @return array{id: string, email: string, name: string, avatar: ?string} */
    private function fetchGoogleProfile(string $code, string $clientId, string $clientSecret, string $callback): array
    {
        $tokenRes = Http::asForm()->acceptJson()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $callback,
            'grant_type' => 'authorization_code',
        ]);

        $accessToken = (string) $tokenRes->json('access_token', '');
        if (! $tokenRes->successful() || $accessToken === '') {
            throw new \RuntimeException('Google token exchange failed.');
        }

        $userRes = Http::withToken($accessToken)->acceptJson()->timeout(15)->get('https://www.googleapis.com/oauth2/v3/userinfo');
        if (! $userRes->successful()) {
            throw new \RuntimeException('Google userinfo fetch failed.');
        }

        return [
            'id' => (string) $userRes->json('sub', ''),
            'email' => (string) $userRes->json('email', ''),
            'name' => (string) $userRes->json('name', ''),
            'avatar' => $userRes->json('picture') ? (string) $userRes->json('picture') : null,
        ];
    }

    /** @return array{id: string, email: string, name: string, avatar: ?string} */
    private function fetchGithubProfile(string $code, string $clientId, string $clientSecret, string $callback): array
    {
        $tokenRes = Http::asForm()->acceptJson()->timeout(15)->post('https://github.com/login/oauth/access_token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $callback,
        ]);

        $accessToken = (string) $tokenRes->json('access_token', '');
        if (! $tokenRes->successful() || $accessToken === '') {
            throw new \RuntimeException('GitHub token exchange failed.');
        }

        $userRes = Http::withToken($accessToken)
            ->withHeaders(['User-Agent' => config('app.name', 'AI SaaS Directory')])
            ->acceptJson()
            ->timeout(15)
            ->get('https://api.github.com/user');

        if (! $userRes->successful()) {
            throw new \RuntimeException('GitHub user fetch failed.');
        }

        $email = (string) ($userRes->json('email') ?? '');
        if ($email === '') {
            $emailsRes = Http::withToken($accessToken)
                ->withHeaders(['User-Agent' => config('app.name', 'AI SaaS Directory')])
                ->acceptJson()
                ->timeout(15)
                ->get('https://api.github.com/user/emails');

            if ($emailsRes->successful() && is_array($emailsRes->json())) {
                foreach ($emailsRes->json() as $row) {
                    if (! empty($row['primary']) && ! empty($row['verified']) && ! empty($row['email'])) {
                        $email = (string) $row['email'];
                        break;
                    }
                }
                if ($email === '') {
                    foreach ($emailsRes->json() as $row) {
                        if (! empty($row['verified']) && ! empty($row['email'])) {
                            $email = (string) $row['email'];
                            break;
                        }
                    }
                }
            }
        }

        return [
            'id' => (string) $userRes->json('id', ''),
            'email' => $email,
            'name' => (string) ($userRes->json('name') ?: $userRes->json('login') ?: ''),
            'avatar' => $userRes->json('avatar_url') ? (string) $userRes->json('avatar_url') : null,
        ];
    }
}
