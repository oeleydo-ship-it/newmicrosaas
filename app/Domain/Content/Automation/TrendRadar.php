<?php

namespace App\Domain\Content\Automation;

use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * What the technology press is writing about right now, read from the public feeds in config('blog.trends.feeds').
 * Only what a publisher puts in its feed is used; the articles themselves are not downloaded.
 */
class TrendRadar
{
    private const TYPES = ['application/rss+xml', 'application/atom+xml', 'application/xml', 'text/xml', 'application/json'];

    public function __construct(private readonly SafeFetcher $fetcher) {}

    /**
     * Recent reports, newest first, alternating between outlets so that a busy one does not crowd out the others.
     *
     * @return array{items: list<array{outlet: string, title: string, url: string, date: string, summary: string, points: int}>, failed: list<string>}
     */
    public function latest(): array
    {
        $rounds = $failed = $seen = [];
        foreach (config('blog.trends.feeds') as $outlet => $url) {
            $items = $this->feed($outlet, $url);
            if ($items === null) {
                $failed[] = $outlet;

                continue;
            }
            $place = 0;
            foreach ($items as $item) {
                if (! isset($seen[$item['url']]) && $place < (int) config('blog.trends.per_feed')) {
                    $seen[$item['url']] = true;
                    $rounds[$place++][] = $item;
                }
            }
        }
        ksort($rounds);

        return ['items' => array_slice(array_merge(...array_values($rounds)), 0, (int) config('blog.trends.max_items')), 'failed' => $failed];
    }

    /** @return list<array<string, mixed>>|null null when the feed could not be read */
    private function feed(string $outlet, string $url): ?array
    {
        $cached = Cache::get($key = 'blog:feed:'.sha1($url));
        $body = is_string($cached) ? (string) base64_decode($cached) : null;
        if ($body === null) {
            try {
                $body = $this->fetcher->withLimits(self::TYPES, totalTimeoutSeconds: (int) config('blog.trends.timeout'))->get($url)->body;
            } catch (UnsafeUrlException|FetchFailedException) {
                return null;
            }
        }
        $items = self::parse($outlet, $body);
        if ($items === null) {
            return null;
        }
        // Base64, because a cache table does not take every byte a feed may contain.
        Cache::put($key, base64_encode($body), now()->addMinutes(30));

        $from = now()->subHours((int) config('blog.trends.max_age_hours'));
        $items = array_filter($items, fn ($i) => $i['at'] !== null && $i['at']->between($from, now()->addHour()) && $i['title'] !== '' && preg_match('#^https://#i', $i['url']));
        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);

        return array_map(fn ($i) => ['date' => $i['at']->toDateString()] + array_diff_key($i, ['at' => 1]), $items);
    }

    /** @return list<array<string, mixed>>|null */
    public static function parse(string $outlet, string $body): ?array
    {
        if (str_starts_with(ltrim($body), '{')) {
            $hits = json_decode($body, true)['hits'] ?? null; // the Hacker News search API

            return ! is_array($hits) ? null : array_values(array_map(fn ($h) => self::item($outlet, $h['title'] ?? '', $h['url'] ?? '', $h['created_at'] ?? '', '', (int) ($h['points'] ?? 0)), array_filter($hits, 'is_array')));
        }
        // No document types: they are the way in for entity attacks, and feeds do not need them.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $body)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return null;
        }
        $out = [];
        foreach ($xml->channel->item ?? [] as $i) {
            $out[] = self::item($outlet, (string) $i->title, (string) $i->link, (string) $i->pubDate, (string) $i->description);
        }
        foreach ($xml->entry ?? [] as $e) {
            $link = '';
            foreach ($e->link as $l) {
                if (in_array((string) $l['rel'], ['', 'alternate'], true)) {
                    $link = (string) $l['href'];
                    break;
                }
            }
            $out[] = self::item($outlet, (string) $e->title, $link, (string) ($e->published ?: $e->updated), (string) ($e->summary ?: $e->content));
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function item(string $outlet, mixed $title, mixed $url, mixed $date, string $summary, int $points = 0): array
    {
        $text = fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(html_entity_decode(is_string($v) ? $v : '', ENT_QUOTES | ENT_HTML5)), ENT_QUOTES | ENT_HTML5)));

        return [
            'outlet' => $outlet, 'title' => Str::limit($text($title), 240, ''), 'url' => trim(is_string($url) ? $url : ''),
            'at' => is_string($date) && $date !== '' ? rescue(fn () => Carbon::parse($date)->utc(), report: false) : null,
            'summary' => Str::limit($text($summary), (int) config('blog.trends.summary_chars'), ''), 'points' => $points,
        ];
    }

    /**
     * How strongly a subject is in the news, from what was counted: outlets reporting on it and Hacker News points.
     *
     * @param  list<array{outlet: string, points: int}>  $sources
     */
    public static function strength(array $sources): int
    {
        // "TechCrunch" and "TechCrunch AI" are one newsroom.
        $outlets = count(array_unique(array_map(fn ($s) => preg_replace('/ AI$/', '', $s['outlet']), $sources)));
        $points = max([0, ...array_column($sources, 'points')]);

        return min(100, 20 * $outlets + (int) min(40, $points / 10));
    }
}
