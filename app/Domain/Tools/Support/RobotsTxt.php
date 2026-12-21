<?php

namespace App\Domain\Tools\Support;

/**
 * robots.txt rules as crawlers read them (RFC 9309): consecutive User-agent lines share one group, the group naming
 * our bot wins over "*", and the longest matching Allow/Disallow path decides (Allow wins a tie).
 */
final class RobotsTxt
{
    /** @var array<string, list<array{allow: bool, path: string}>> rules by lowercase agent */
    private array $groups = [];

    /** @var list<string> */
    private array $sitemaps = [];

    public function __construct(string $body)
    {
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));
            if (! preg_match('/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m)) {
                continue;
            }
            $key = strtolower($m[1]);
            $value = trim($m[2]);

            if ($key === 'sitemap') {
                if (preg_match('#^https?://\S+$#i', $value)) {
                    $this->sitemaps[] = $value;
                }
            } elseif ($key === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($value);
                $this->groups[strtolower($value)] ??= [];
            } elseif ($key === 'allow' || $key === 'disallow') {
                $inRules = true;
                if ($value === '') {
                    continue; // "Disallow:" with no path allows everything
                }
                foreach ($agents as $agent) {
                    $this->groups[$agent][] = ['allow' => $key === 'allow', 'path' => $value];
                }
            }
        }
    }

    /** @return list<string> */
    public function sitemaps(): array
    {
        return array_values(array_unique($this->sitemaps));
    }

    /** @param string $path path with optional query, e.g. "/blog?page=2" */
    public function allows(string $path, string $agent = '*'): bool
    {
        $rules = $this->rulesFor(strtolower($agent));
        $best = null;
        foreach ($rules as $rule) {
            if (! $this->matches($rule['path'], $path)) {
                continue;
            }
            $length = strlen($rule['path']);
            if ($best === null || $length > $best['length'] || ($length === $best['length'] && $rule['allow'])) {
                $best = ['length' => $length, 'allow' => $rule['allow']];
            }
        }

        return $best === null || $best['allow'];
    }

    /** @return list<array{allow: bool, path: string}> */
    private function rulesFor(string $agent): array
    {
        if ($agent !== '*') {
            foreach ($this->groups as $name => $rules) {
                if ($name !== '*' && $name !== '' && str_starts_with($agent, $name)) {
                    return $rules;
                }
            }
        }

        return $this->groups['*'] ?? [];
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $parts = explode('*', $anchored ? substr($pattern, 0, -1) : $pattern);

        // Plain substring scanning instead of a regex: hostile patterns ("*a*a*a…") stay linear.
        $first = array_shift($parts);
        if (! str_starts_with($path, $first)) {
            return false;
        }
        $offset = strlen($first);
        if ($parts === []) {
            return ! $anchored || $offset === strlen($path);
        }
        $last = array_pop($parts);
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $at = strpos($path, $part, $offset);
            if ($at === false) {
                return false;
            }
            $offset = $at + strlen($part);
        }
        if ($anchored) {
            return strlen($path) - strlen($last) >= $offset && str_ends_with($path, $last);
        }

        return $last === '' || strpos($path, $last, $offset) !== false;
    }
}
