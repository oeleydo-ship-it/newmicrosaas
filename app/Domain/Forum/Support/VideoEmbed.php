<?php

namespace App\Domain\Forum\Support;

/**
 * Turns a YouTube, Vimeo or Loom link into an embeddable player.
 *
 * Only the video id is taken from the user's URL (and checked against a strict pattern);
 * the embed address is always built here, so a post can never point an iframe anywhere else.
 * These hosts must match frame-src in App\Http\Middleware\SecurityHeaders.
 */
final class VideoEmbed
{
    public const FRAME_HOSTS = [
        'https://www.youtube-nocookie.com',
        'https://player.vimeo.com',
        'https://www.loom.com',
    ];

    /**
     * @return array{provider: string, id: string, embed_url: string, thumbnail_url: ?string, watch_url: string}|null
     */
    public static function fromUrl(?string $url): ?array
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $parts['host'] ?? '') ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
            $id = null;
            if ($path === '/watch' && is_string($query['v'] ?? null)) {
                $id = $query['v'];
            } elseif (preg_match('#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m)) {
                $id = $m[2];
            }

            return self::youtube($id);
        }

        if ($host === 'youtu.be') {
            return self::youtube(ltrim($path, '/'));
        }

        if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
            if (preg_match('#^/(?:video/)?(\d{5,12})(?:/|$)#', $path, $m)) {
                return [
                    'provider' => 'vimeo',
                    'id' => $m[1],
                    'embed_url' => "https://player.vimeo.com/video/{$m[1]}?dnt=1",
                    'thumbnail_url' => null,
                    'watch_url' => "https://vimeo.com/{$m[1]}",
                ];
            }

            return null;
        }

        if ($host === 'loom.com') {
            if (preg_match('#^/(?:share|embed)/([a-f0-9]{32})(?:/|$)#', $path, $m)) {
                return [
                    'provider' => 'loom',
                    'id' => $m[1],
                    'embed_url' => "https://www.loom.com/embed/{$m[1]}",
                    'thumbnail_url' => null,
                    'watch_url' => "https://www.loom.com/share/{$m[1]}",
                ];
            }
        }

        return null;
    }

    /** @return array{provider: string, id: string, embed_url: string, thumbnail_url: ?string, watch_url: string}|null */
    private static function youtube(?string $id): ?array
    {
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]{11}$/', $id) !== 1) {
            return null;
        }

        return [
            'provider' => 'youtube',
            'id' => $id,
            'embed_url' => "https://www.youtube-nocookie.com/embed/{$id}?rel=0",
            'thumbnail_url' => "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
            'watch_url' => "https://www.youtube.com/watch?v={$id}",
        ];
    }
}
