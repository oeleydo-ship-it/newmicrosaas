<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Platform key/value settings. Values are JSON-encoded; secret values are
 * additionally encrypted at rest.
 *
 * get() reads ANY key (server-side use only). public()/allPublic() return only
 * keys explicitly flagged public (and never secrets) and are the ONLY methods
 * that may feed Inertia shared props.
 */
class Settings
{
    public function get(string $key, mixed $default = null): mixed
    {
        $row = PlatformSetting::where('key', $key)->first();

        return $row ? $this->decode($row) : $default;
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
    }

    public function public(string $key, mixed $default = null): mixed
    {
        $row = PlatformSetting::where('key', $key)->where('is_public', true)->where('is_secret', false)->first();

        return $row ? $this->decode($row) : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function allPublic(): array
    {
        return PlatformSetting::where('is_public', true)->where('is_secret', false)->orderBy('key')->get()
            ->mapWithKeys(fn (PlatformSetting $row) => [$row->key => $this->decode($row)])
            ->all();
    }

    private function decode(PlatformSetting $row): mixed
    {
        $raw = $row->is_secret ? Crypt::decryptString($row->value) : $row->value;

        return json_decode($raw, true);
    }
}
