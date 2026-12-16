<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use Throwable;

/**
 * Platform key/value settings. Values are JSON-encoded; secret values are
 * additionally encrypted at rest.
 *
 * Loaded in a single query and cached briefly (invalidated on every write) so
 * RuntimeConfig and HandleInertiaRequests add zero DB round-trips per request.
 */
class Settings
{
    public const CACHE_KEY = 'platform_settings:snapshot:v1';

    /** @var array<string, array{value: mixed, is_secret: bool, is_public: bool}>|null */
    private ?array $memo = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->snapshot();

        return array_key_exists($key, $all) ? $all[$key]['value'] : $default;
    }

    public function set(string $key, mixed $value, bool $secret = false, bool $public = false): void
    {
        if ($secret && $public) {
            throw new InvalidArgumentException('A secret setting cannot be public.');
        }

        $encoded = json_encode($value);

        PlatformSetting::updateOrCreate(['key' => $key], [
            'value' => $secret ? Crypt::encryptString($encoded) : $encoded,
            'is_secret' => $secret,
            'is_public' => $public,
        ]);

        $this->clearCache();
    }

    public function public(string $key, mixed $default = null): mixed
    {
        $all = $this->snapshot();
        if (! isset($all[$key]) || ! $all[$key]['is_public'] || $all[$key]['is_secret']) {
            return $default;
        }

        return $all[$key]['value'];
    }

    /**
     * @return array<string, mixed>
     */
    public function allPublic(): array
    {
        $out = [];
        foreach ($this->snapshot() as $key => $entry) {
            if ($entry['is_public'] && ! $entry['is_secret']) {
                $out[$key] = $entry['value'];
            }
        }

        return $out;
    }

    public function clearCache(): void
    {
        $this->memo = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Ignore cache store errors during early boot/CLI.
        }
    }

    /**
     * @return array<string, array{value: mixed, is_secret: bool, is_public: bool}>
     */
    private function snapshot(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        // In automated tests, read directly (1 query per request, memoized in-process) so DB transactions stay isolated.
        if (app()->runningUnitTests()) {
            return $this->memo = $this->loadFromDatabase();
        }

        try {
            return $this->memo = Cache::remember(self::CACHE_KEY, 60, fn () => $this->loadFromDatabase());
        } catch (Throwable) {
            return $this->memo = $this->loadFromDatabase();
        }
    }

    /**
     * @return array<string, array{value: mixed, is_secret: bool, is_public: bool}>
     */
    private function loadFromDatabase(): array
    {
        try {
            $rows = PlatformSetting::query()->orderBy('key')->get();
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            try {
                $raw = $row->is_secret ? Crypt::decryptString($row->value) : $row->value;
                $map[$row->key] = [
                    'value' => json_decode((string) $raw, true),
                    'is_secret' => (bool) $row->is_secret,
                    'is_public' => (bool) $row->is_public,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        return $map;
    }
}
