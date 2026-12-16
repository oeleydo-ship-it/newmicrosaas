<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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

        return Inertia::render('Admin/Settings', [
            'settings_rows' => $rows,
            'flags' => [
                'maintenance_mode' => (bool) $settings->get('maintenance_mode', false),
                'monetization_enabled' => (bool) $settings->get('monetization_enabled', config('monetization.enabled', false)),
                'ai_search_enabled' => (bool) $settings->get('ai_search_enabled', config('ai.search_enabled', true)),
                'launch_timezone' => (string) $settings->get('launch_timezone', config('launch.timezone', 'America/Los_Angeles')),
                'analytics_retention_days' => (int) $settings->get('analytics_retention_days', 90),
            ],
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_mode' => ['sometimes', 'boolean'],
            'monetization_enabled' => ['sometimes', 'boolean'],
            'ai_search_enabled' => ['sometimes', 'boolean'],
            'launch_timezone' => ['sometimes', 'timezone'],
            'analytics_retention_days' => ['sometimes', 'integer', 'min:7', 'max:730'],
        ]);

        foreach ($validated as $key => $value) {
            $settings->set($key, $value, secret: false, public: false);
        }

        AuditLog::record($request->user(), 'settings.updated', $request->user(), ['keys' => array_keys($validated)]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Platform settings saved.', 'variant' => 'success']);
    }
}
