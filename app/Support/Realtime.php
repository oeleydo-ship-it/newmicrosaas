<?php

namespace App\Support;

/** Browser-side WebSocket settings for Reverb (Pusher protocol), or null when broadcasting is not on Reverb. */
final class Realtime
{
    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb'
            && trim((string) config('broadcasting.connections.reverb.key')) !== ''
            && trim((string) config('broadcasting.connections.reverb.public.host')) !== '';
    }

    /** @return array{key: string, host: string, port: int, scheme: string}|null  (the app key is public by design) */
    public static function clientConfig(): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $public = (array) config('broadcasting.connections.reverb.public');

        return [
            'key' => (string) config('broadcasting.connections.reverb.key'),
            'host' => (string) $public['host'],
            'port' => (int) ($public['port'] ?? 443),
            'scheme' => ($public['scheme'] ?? 'https') === 'http' ? 'http' : 'https',
        ];
    }
}
