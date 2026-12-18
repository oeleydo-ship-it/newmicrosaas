<?php

namespace App\Domain\SocialProof\Services;

/**
 * Social-proof widget settings: defaults, sanitizing what owners save, and what the embed actually gets
 * (`effective`: anything the owner's plan does not include is switched off or reset to its default).
 */
final class WidgetSettings
{
    /** Notification sources an owner can switch on or off (each is also a plan feature of the same name). */
    public const SOURCES = ['upvotes', 'reviews', 'bookmarks', 'live_visitors', 'activity_stats', 'rating_summary', 'custom_messages', 'uptime_status'];

    public const POSITIONS = ['bottom-left', 'bottom-right', 'top-left', 'top-right'];

    public const THEMES = ['light', 'dark', 'auto'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'sources' => array_fill_keys(self::SOURCES, true),
            'realtime' => true,
            'position' => 'bottom-left',
            'theme' => 'light',
            'accent' => '#F15A29',
            'timing' => ['initial_delay' => 4, 'display' => 6, 'gap' => 10, 'max_per_visit' => 10, 'loop' => true],
            'show_on_mobile' => true,
            'allow_dismiss' => true,
            'include_paths' => [],
            'exclude_paths' => [],
            'allowed_domains' => [],
            'messages' => [],
            'lookback_days' => 14,
        ];
    }

    /**
     * Clean owner input (already validated for shape) into stored settings.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public static function sanitize(array $in, int $messagesMax): array
    {
        $d = self::defaults();
        $sources = [];
        foreach (self::SOURCES as $s) {
            $sources[$s] = (bool) ($in['sources'][$s] ?? $d['sources'][$s]);
        }
        $t = (array) ($in['timing'] ?? []);

        return [
            'sources' => $sources,
            'realtime' => (bool) ($in['realtime'] ?? true),
            'position' => in_array($in['position'] ?? null, self::POSITIONS, true) ? $in['position'] : $d['position'],
            'theme' => in_array($in['theme'] ?? null, self::THEMES, true) ? $in['theme'] : $d['theme'],
            'accent' => is_string($in['accent'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $in['accent']) ? strtoupper($in['accent']) : $d['accent'],
            'timing' => [
                'initial_delay' => self::clamp($t['initial_delay'] ?? null, 0, 120, 4),
                'display' => self::clamp($t['display'] ?? null, 2, 30, 6),
                'gap' => self::clamp($t['gap'] ?? null, 2, 300, 10),
                'max_per_visit' => self::clamp($t['max_per_visit'] ?? null, 1, 100, 10),
                'loop' => (bool) ($t['loop'] ?? true),
            ],
            'show_on_mobile' => (bool) ($in['show_on_mobile'] ?? true),
            'allow_dismiss' => (bool) ($in['allow_dismiss'] ?? true),
            'include_paths' => self::paths($in['include_paths'] ?? []),
            'exclude_paths' => self::paths($in['exclude_paths'] ?? []),
            'allowed_domains' => self::domains($in['allowed_domains'] ?? []),
            'messages' => array_slice(self::messages($in['messages'] ?? []), 0, max(0, $messagesMax)),
            'lookback_days' => self::clamp($in['lookback_days'] ?? null, 1, 30, 14),
        ];
    }

    /**
     * What the embed may use under the owner's plan.
     *
     * @param  array<string, mixed>  $stored
     * @param  list<string>  $allowed  plan feature keys (Features::ALL)
     * @return array<string, mixed>
     */
    public static function effective(array $stored, array $allowed, int $messagesMax): array
    {
        $s = array_replace_recursive(self::defaults(), $stored);
        $d = self::defaults();
        $has = fn (string $f) => in_array($f, $allowed, true);

        foreach (self::SOURCES as $src) {
            $s['sources'][$src] = (bool) $s['sources'][$src] && $has($src);
        }
        $s['realtime'] = (bool) $s['realtime'] && $has('realtime');
        if (! $has('position')) {
            $s['position'] = $d['position'];
        }
        if (! $has('theme')) {
            $s['theme'] = $d['theme'];
            $s['accent'] = $d['accent'];
        }
        if (! $has('timing')) {
            $s['timing'] = $d['timing'];
        }
        if (! $has('mobile_and_dismiss')) {
            $s['show_on_mobile'] = true;
            $s['allow_dismiss'] = true;
        }
        if (! $has('page_targeting')) {
            $s['include_paths'] = [];
            $s['exclude_paths'] = [];
        }
        if (! $has('domain_allowlist')) {
            $s['allowed_domains'] = [];
        }
        $s['messages'] = $has('custom_messages') ? array_slice((array) $s['messages'], 0, max(0, $messagesMax)) : [];
        $s['analytics'] = $has('analytics');

        return $s;
    }

    private static function clamp(mixed $v, int $min, int $max, int $default): int
    {
        return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
    }

    /** @return list<string> paths like /pricing or /blog/* */
    private static function paths(mixed $list): array
    {
        $out = [];
        foreach ((array) $list as $p) {
            $p = trim((string) $p);
            if ($p !== '' && preg_match('#^/[A-Za-z0-9._~!$&\'()+,;=:@%/*-]{0,200}$#', $p)) {
                $out[] = $p;
            }
        }

        return array_values(array_unique(array_slice($out, 0, 20)));
    }

    /** @return list<string> bare hostnames (lowercase, no scheme/port/path) */
    private static function domains(mixed $list): array
    {
        $out = [];
        foreach ((array) $list as $d) {
            $d = strtolower(trim((string) $d));
            $d = (string) preg_replace('#^https?://#', '', $d);
            $d = explode('/', $d)[0];
            $d = explode(':', $d)[0];
            $d = (string) preg_replace('/^www\./', '', $d);
            if ($d !== '' && preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d)) {
                $out[] = $d;
            }
        }

        return array_values(array_unique(array_slice($out, 0, 10)));
    }

    /** @return list<array{text: string, url: string|null}> */
    private static function messages(mixed $list): array
    {
        $out = [];
        foreach ((array) $list as $m) {
            $text = trim(strip_tags((string) ($m['text'] ?? '')));
            if ($text === '') {
                continue;
            }
            $url = trim((string) ($m['url'] ?? ''));
            $url = $url !== '' && preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
            $out[] = ['text' => mb_substr($text, 0, 140), 'url' => $url];
        }

        return $out;
    }
}
