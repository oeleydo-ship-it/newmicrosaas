<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\RuntimeConfig;
use App\Domain\Admin\Services\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Platform settings editor. Secret settings are NEVER decrypted or sent to the frontend;
 * they are always masked as `••••••••` in responses.
 */
class SettingsController extends Controller
{
    public const MASK = '••••••••';

    public function __invoke(Settings $settings): Response
    {
        $rows = PlatformSetting::query()
            ->orderBy('key')
            ->get()
            ->map(fn (PlatformSetting $row) => [
                'key' => $row->key,
                'value' => $row->is_secret ? self::MASK : json_decode((string) $row->value, true),
                'is_secret' => $row->is_secret,
                'is_public' => $row->is_public,
                'updated_at' => $row->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $hasSecret = fn (string $key): bool => PlatformSetting::query()
            ->where('key', $key)
            ->where('is_secret', true)
            ->exists();

        return Inertia::render('Admin/Settings', [
            'settings_rows' => $rows,
            'general' => [
                'app_name' => (string) $settings->get('app_name', config('app.name', 'AI SaaS Directory')),
                'app_tagline' => (string) $settings->get('app_tagline', 'The curated directory of AI and SaaS products, reviewed by people who use them.'),
                'app_description' => (string) $settings->get('app_description', 'Discover, compare, and launch AI & SaaS tools.'),
                'app_logo_url' => $settings->get('app_logo_url'),
                'app_logo_height' => (int) $settings->get('app_logo_height', 40),
            ],
            'mail' => [
                'smtp_host' => (string) $settings->get('smtp_host', config('mail.mailers.smtp.host', '')),
                'smtp_port' => (int) $settings->get('smtp_port', config('mail.mailers.smtp.port', 587)),
                'smtp_username' => (string) $settings->get('smtp_username', (string) config('mail.mailers.smtp.username', '')),
                'smtp_password_set' => $hasSecret('smtp_password'),
                'smtp_encryption' => (string) $settings->get('smtp_encryption', 'tls'),
                'mail_from_address' => (string) $settings->get('mail_from_address', (string) config('mail.from.address', '')),
                'mail_from_name' => (string) $settings->get('mail_from_name', (string) config('mail.from.name', '')),
                'require_email_verification' => (bool) $settings->get('require_email_verification', true),
            ],
            'payment' => [
                'monetization_enabled' => (bool) $settings->get('monetization_enabled', config('monetization.enabled', false)),
                'payment_gateway' => (string) $settings->get('payment_gateway', 'stripe'),
                'stripe_publishable_key' => (string) $settings->get('stripe_publishable_key', (string) config('monetization.stripe.publishable_key', '')),
                'stripe_secret_set' => $hasSecret('stripe_secret'),
                'stripe_webhook_secret_set' => $hasSecret('stripe_webhook_secret'),
                'monetization_currency' => (string) $settings->get('monetization_currency', config('monetization.currency', 'usd')),
                'hero_sponsor_enabled' => (bool) $settings->get('hero_sponsor_enabled', false),
                'hero_sponsor_product_id' => $settings->get('hero_sponsor_product_id') ? (int) $settings->get('hero_sponsor_product_id') : '',
                'hero_sponsor_name' => (string) $settings->get('hero_sponsor_name', ''),
                'hero_sponsor_tagline' => (string) $settings->get('hero_sponsor_tagline', ''),
                'hero_sponsor_url' => (string) $settings->get('hero_sponsor_url', ''),
                'hero_sponsor_logo_url' => (string) $settings->get('hero_sponsor_logo_url', ''),
                'hero_sponsor_cta_label' => (string) $settings->get('hero_sponsor_cta_label', 'Visit site'),
                'hero_sponsor_badge' => (string) $settings->get('hero_sponsor_badge', 'Sponsored'),
                'hero_sponsor_dofollow' => (bool) $settings->get('hero_sponsor_dofollow', false),
            ],
            'published_products' => \App\Domain\Catalog\Models\Product::query()
                ->where('status', \App\Domain\Catalog\Enums\ProductStatus::Published->value)
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name', 'slug'])
                ->all(),
            'ai' => [
                'ai_driver' => (string) $settings->get('ai_driver', (string) config('ai.driver', 'fake')),
                'ai_model' => (string) $settings->get('ai_model', (string) config('ai.model', 'gpt-4o-mini')),
                'openai_api_key_set' => $hasSecret('openai_api_key') || trim((string) config('ai.openai.api_key', '')) !== '',
                'openai_base_url' => (string) $settings->get('openai_base_url', (string) config('ai.openai.base_url', '')),
                'ai_temperature' => (float) $settings->get('ai_temperature', (float) config('ai.temperature', 0.2)),
                'ai_enrichment_instructions' => (string) $settings->get('ai_enrichment_instructions', (string) config('ai.enrichment_instructions', '')),
                'screenshot_enabled' => (bool) $settings->get('screenshot_enabled', config('screenshots.driver') === 'http'),
                'screenshot_provider' => (string) $settings->get('screenshot_provider', (string) config('screenshots.provider', 'auto')),
                'screenshot_api_key_set' => $hasSecret('screenshot_api_key') || trim((string) config('screenshots.api_key', '')) !== '',
                'screenshot_service_url' => (string) $settings->get('screenshot_service_url', (string) config('screenshots.service_url', 'http://screenshot-service:3000')),
                'screenshot_service_token_set' => $hasSecret('screenshot_service_token') || trim((string) config('screenshots.token', '')) !== '',
            ],
            'ai_presets' => config('ai.presets', []),
            'oauth' => [
                'oauth_google_enabled' => (bool) $settings->get('oauth_google_enabled', false),
                'oauth_google_client_id' => (string) $settings->get('oauth_google_client_id', ''),
                'oauth_google_client_secret_set' => $hasSecret('oauth_google_client_secret'),
                'google_callback_url' => route('oauth.callback', ['provider' => 'google']),
                'oauth_github_enabled' => (bool) $settings->get('oauth_github_enabled', false),
                'oauth_github_client_id' => (string) $settings->get('oauth_github_client_id', ''),
                'oauth_github_client_secret_set' => $hasSecret('oauth_github_client_secret'),
                'github_callback_url' => route('oauth.callback', ['provider' => 'github']),
            ],
            'seo' => [
                'seo_home_title' => (string) $settings->get(
                    'seo_home_title',
                    (string) $settings->get('app_name', config('app.name', 'NewMicroSaaS')).' — Discover the Best Micro-SaaS & AI Tools'
                ),
                'seo_home_description' => (string) $settings->get(
                    'seo_home_description',
                    (string) $settings->get('app_description', 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.')
                ),
                'seo_default_og_image' => (string) $settings->get('seo_default_og_image', ''),
                'seo_google_site_verification' => (string) $settings->get('seo_google_site_verification', ''),
                'seo_bing_site_verification' => (string) $settings->get('seo_bing_site_verification', ''),
                'seo_google_analytics_id' => (string) $settings->get('seo_google_analytics_id', ''),
                'seo_google_tag_manager_id' => (string) $settings->get('seo_google_tag_manager_id', ''),
                'seo_bing_uet_tag_id' => (string) $settings->get('seo_bing_uet_tag_id', ''),
                'seo_clarity_id' => (string) $settings->get('seo_clarity_id', ''),
                'seo_custom_head_scripts' => (string) $settings->get('seo_custom_head_scripts', ''),
                'seo_custom_body_scripts' => (string) $settings->get('seo_custom_body_scripts', ''),
                'seo_robots_txt' => (string) $settings->get('seo_robots_txt', ''),
            ],
            'is_super_admin' => (bool) request()->user()?->hasRole('super_admin'),
            'flags' => [
                'maintenance_mode' => (bool) $settings->get('maintenance_mode', false),
                'monetization_enabled' => (bool) $settings->get('monetization_enabled', config('monetization.enabled', false)),
                'ai_search_enabled' => (bool) $settings->get('ai_search_enabled', config('ai.search_enabled', true)),
                'launch_timezone' => (string) $settings->get('launch_timezone', config('launch.timezone', 'America/Los_Angeles')),
                'analytics_retention_days' => (int) $settings->get('analytics_retention_days', 90),
            ],
        ]);
    }

    public function update(Request $request, Settings $settings, RuntimeConfig $runtimeConfig): RedirectResponse
    {
        $validated = $request->validate([
            // General
            'app_name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'app_tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'app_description' => ['sometimes', 'nullable', 'string', 'max:400'],
            'app_logo_height' => ['sometimes', 'integer', 'min:24', 'max:72'],

            // SMTP & Email Verification
            'smtp_host' => ['sometimes', 'nullable', 'string', 'max:255'],
            'smtp_port' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'smtp_username' => ['sometimes', 'nullable', 'string', 'max:255'],
            'smtp_password' => ['sometimes', 'nullable', 'string', 'max:255'],
            'smtp_encryption' => ['sometimes', 'string', Rule::in(['tls', 'ssl', 'none'])],
            'mail_from_address' => ['sometimes', 'nullable', 'email', 'max:255'],
            'mail_from_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'require_email_verification' => ['sometimes', 'boolean'],

            // Payment Gateway
            'monetization_enabled' => ['sometimes', 'boolean'],
            'payment_gateway' => ['sometimes', 'string', Rule::in(['stripe', 'none'])],
            'stripe_publishable_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'stripe_secret' => ['sometimes', 'nullable', 'string', 'max:255'],
            'stripe_webhook_secret' => ['sometimes', 'nullable', 'string', 'max:255'],
            'monetization_currency' => ['sometimes', 'string', Rule::in(['usd', 'eur', 'gbp', 'cad', 'aud'])],
            'hero_sponsor_enabled' => ['sometimes', 'boolean'],
            'hero_sponsor_product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'hero_sponsor_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'hero_sponsor_tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'hero_sponsor_url' => ['sometimes', 'nullable', 'url:http,https', 'max:500'],
            'hero_sponsor_logo_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'hero_sponsor_cta_label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'hero_sponsor_badge' => ['sometimes', 'nullable', 'string', 'max:32'],
            'hero_sponsor_dofollow' => ['sometimes', 'boolean'],

            // AI & Screenshot API Configuration (Super Admin only)
            'ai_driver' => ['sometimes', 'string', Rule::in(['openai', 'none', 'fake'])],
            'ai_model' => ['sometimes', 'string', 'min:2', 'max:100'],
            'openai_api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'openai_base_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'ai_temperature' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'ai_enrichment_instructions' => ['sometimes', 'nullable', 'string', 'max:1500'],
            'screenshot_enabled' => ['sometimes', 'boolean'],
            'screenshot_provider' => ['sometimes', 'string', Rule::in(['auto', 'apiflash', 'screenshotone', 'microlink', 'playwright'])],
            'screenshot_api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'screenshot_service_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'screenshot_service_token' => ['sometimes', 'nullable', 'string', 'max:255'],

            // OAuth (Google & GitHub)
            'oauth_google_enabled' => ['sometimes', 'boolean'],
            'oauth_google_client_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'oauth_google_client_secret' => ['sometimes', 'nullable', 'string', 'max:255'],
            'oauth_github_enabled' => ['sometimes', 'boolean'],
            'oauth_github_client_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'oauth_github_client_secret' => ['sometimes', 'nullable', 'string', 'max:255'],

            // Platform flags
            'maintenance_mode' => ['sometimes', 'boolean'],
            'ai_search_enabled' => ['sometimes', 'boolean'],
            'launch_timezone' => ['sometimes', 'timezone'],
            'analytics_retention_days' => ['sometimes', 'integer', 'min:7', 'max:730'],

            // SEO, Verification, Analytics & Custom Scripts
            'seo_home_title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'seo_home_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'seo_default_og_image' => ['sometimes', 'nullable', 'string', 'max:500'],
            'seo_google_site_verification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_bing_site_verification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_google_analytics_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'seo_google_tag_manager_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'seo_bing_uet_tag_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'seo_clarity_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'seo_custom_head_scripts' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'seo_custom_body_scripts' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'seo_robots_txt' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $superAdminOnlyKeys = [
            'ai_driver',
            'ai_model',
            'openai_api_key',
            'openai_base_url',
            'ai_temperature',
            'ai_enrichment_instructions',
            'screenshot_enabled',
            'screenshot_provider',
            'screenshot_api_key',
            'screenshot_service_url',
            'screenshot_service_token',
            'seo_custom_head_scripts',
            'seo_custom_body_scripts',
        ];

        if (array_intersect(array_keys($validated), $superAdminOnlyKeys) !== [] && ! $request->user()->hasRole('super_admin')) {
            abort(403, 'Only Super Admins can update AI, Screenshot API, or custom external script settings.');
        }

        $publicKeys = [
            'app_name',
            'app_tagline',
            'app_description',
            'app_logo_height',
            'oauth_google_enabled',
            'oauth_github_enabled',
            'seo_home_title',
            'seo_home_description',
            'seo_default_og_image',
        ];
        $secretKeys = [
            'smtp_password',
            'stripe_secret',
            'stripe_webhook_secret',
            'openai_api_key',
            'screenshot_api_key',
            'screenshot_service_token',
            'oauth_google_client_secret',
            'oauth_github_client_secret',
        ];
        $updatedKeys = [];

        foreach ($validated as $key => $value) {
            if (in_array($key, $secretKeys, true)) {
                if (! is_string($value) || $value === '' || $value === self::MASK) {
                    continue;
                }
                $settings->set($key, $value, secret: true, public: false);
                $updatedKeys[] = $key;
                continue;
            }

            $isPublic = in_array($key, $publicKeys, true);
            $settings->set($key, $value, secret: false, public: $isPublic);
            $updatedKeys[] = $key;
        }

        $runtimeConfig->apply($settings);

        AuditLog::record($request->user(), 'settings.updated', $request->user(), ['keys' => $updatedKeys]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Platform settings saved.', 'variant' => 'success']);
    }

    public function uploadLogo(Request $request, Settings $settings): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('logo');
        $rawContents = (string) file_get_contents($file->getRealPath());
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $mime = strtolower((string) $file->getMimeType());

        if (\App\Support\Security\SvgSanitizer::isSvg($rawContents) || $ext === 'svg' || $mime === 'image/svg+xml') {
            $cleanSvg = \App\Support\Security\SvgSanitizer::sanitize($rawContents);
            if ($cleanSvg === null) {
                return back()->withErrors(['logo' => 'Invalid or unsafe SVG file.']);
            }
            $contents = $cleanSvg;
            $ext = 'svg';
        } elseif (in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            $contents = $rawContents;
            $ext = match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            };
        } else {
            return back()->withErrors(['logo' => 'Upload a PNG, JPG, WebP, or SVG logo (max 10 MB).']);
        }

        $hash = substr(hash('sha256', $contents), 0, 16);
        $filename = "logo-{$hash}.{$ext}";

        $disk = Storage::disk('local');

        // Delete previous branding logo if different.
        $previous = $settings->get('app_logo_path');
        if (is_string($previous) && $previous !== "branding/{$filename}" && $disk->exists($previous)) {
            $disk->delete($previous);
        }

        $disk->put("branding/{$filename}", (string) $contents);

        $url = route('media.branding', ['file' => $filename], false);
        $settings->set('app_logo_path', "branding/{$filename}", secret: false, public: false);
        $settings->set('app_logo_url', $url, secret: false, public: true);

        AuditLog::record($request->user(), 'settings.logo_uploaded', $request->user(), ['file' => $filename]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Custom logo updated.', 'variant' => 'success']);
    }

    public function removeLogo(Request $request, Settings $settings): RedirectResponse
    {
        $disk = Storage::disk('local');
        $previous = $settings->get('app_logo_path');
        if (is_string($previous) && $disk->exists($previous)) {
            $disk->delete($previous);
        }

        PlatformSetting::query()->whereIn('key', ['app_logo_path', 'app_logo_url'])->delete();
        $settings->clearCache();

        AuditLog::record($request->user(), 'settings.logo_removed', $request->user());

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Custom logo removed.', 'variant' => 'success']);
    }

    public function testSmtp(Request $request, Settings $settings, RuntimeConfig $runtimeConfig): RedirectResponse
    {
        $validated = $request->validate([
            'to' => ['sometimes', 'nullable', 'email', 'max:255'],
        ]);

        $runtimeConfig->apply($settings);

        $recipient = $validated['to'] ?? $request->user()->email;
        $appName = (string) config('app.name', 'AI SaaS Directory');

        try {
            Mail::raw(
                "This is a test email from {$appName} confirming your SMTP configuration works for notifications and email verifications.",
                function ($message) use ($recipient, $appName) {
                    $message->to($recipient)->subject("{$appName} — SMTP Test Email");
                }
            );
        } catch (Throwable $e) {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'SMTP test failed: '.$e->getMessage(),
                'variant' => 'error',
            ]);
        }

        AuditLog::record($request->user(), 'settings.smtp_tested', $request->user(), ['to' => $recipient]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "Test email sent to {$recipient}.",
            'variant' => 'success',
        ]);
    }

    public function testAi(Request $request, Settings $settings, RuntimeConfig $runtimeConfig): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $runtimeConfig->apply($settings);

        if (config('ai.driver') !== 'openai') {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'AI driver is set to Fake (Local Mock). Switch to OpenAI / Compatible API and save to test live connectivity.',
                'variant' => 'error',
            ]);
        }

        $apiKey = trim((string) config('ai.openai.api_key', ''));
        if ($apiKey === '') {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'API key is not configured yet. Save an API key first.',
                'variant' => 'error',
            ]);
        }

        try {
            $factory = \OpenAI::factory()
                ->withApiKey($apiKey)
                ->withHttpClient(\App\Infrastructure\OpenAiHttpClientFactory::make(15));

            $baseUrl = trim((string) config('ai.openai.base_url', ''));
            if ($baseUrl !== '') {
                $factory = $factory->withBaseUri($baseUrl);
            }

            $client = $factory->make();
            $model = (string) config('ai.model', 'gpt-4o-mini');
            $res = $client->chat()->create([
                'model' => $model,
                'max_tokens' => 16,
                'messages' => [
                    ['role' => 'user', 'content' => 'Reply with OK'],
                ],
                ...\App\Infrastructure\DeepSeek::options($baseUrl),
            ]);
            $reply = trim((string) ($res->choices[0]->message->content ?? 'OK'));
        } catch (Throwable $e) {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'AI connection test failed: '.$e->getMessage(),
                'variant' => 'error',
            ]);
        }

        AuditLog::record($request->user(), 'settings.ai_tested', $request->user(), ['model' => $model]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "AI API connected ({$model}): {$reply}",
            'variant' => 'success',
        ]);
    }

    public function regenerateSitemap(Request $request): RedirectResponse
    {
        $chunks = (new \App\Domain\Discovery\Jobs\SitemapGenerator)->handle();

        AuditLog::record($request->user(), 'seo.sitemap_regenerated', $request->user(), ['chunks' => count($chunks)]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => 'Sitemap regenerated ('.count($chunks).' XML chunk'.(count($chunks) === 1 ? '' : 's').').',
            'variant' => 'success',
        ]);
    }

    public function testScreenshot(Request $request, Settings $settings, RuntimeConfig $runtimeConfig): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $runtimeConfig->apply($settings);

        $testUrl = trim((string) $request->input('url', 'https://example.com')) ?: 'https://example.com';
        if (! str_starts_with($testUrl, 'http://') && ! str_starts_with($testUrl, 'https://')) {
            $testUrl = 'https://'.$testUrl;
        }

        $capturer = app(\App\Domain\Extraction\Screenshot\ScreenshotCapturer::class);
        $res = $capturer->capture($testUrl);

        if ($res->images === []) {
            return back()->with('toast', [
                'id' => uniqid('t', true),
                'message' => 'Screenshot test failed ('.($res->error ?? 'unavailable').'). Configure an ApiFlash or ScreenshotOne API key for guaranteed capture.',
                'variant' => 'error',
            ]);
        }

        $kb = round(strlen($res->images['desktop'] ?? '') / 1024, 1);
        $provider = property_exists($capturer, 'lastProviderUsed') && $capturer->lastProviderUsed
            ? $capturer->lastProviderUsed
            : (string) config('screenshots.provider', 'auto');

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => "Screenshot captured via {$provider} ({$kb} KB) for {$testUrl}.",
            'variant' => 'success',
        ]);
    }
}
