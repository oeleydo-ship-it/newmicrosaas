<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Path redirects, consulted only for GET requests that would otherwise 404 (see Redirect::responseFor, wired in bootstrap/app.php).
 * `to_path` must be a local path: starts with exactly one "/", no backslash, no control characters.
 */
#[Fillable(['from_path', 'to_path', 'status_code'])]
class Redirect extends Model
{
    public const UPDATED_AT = null;

    public const MAX_HOPS = 3;

    protected $table = 'redirects';

    public static function isLocalPath(string $path): bool
    {
        return (bool) preg_match('#^/(?![/\\\\])[^\x00-\x1f\x7f\\\\]*$#', $path);
    }

    public static function cacheKey(string $fromPath): string
    {
        return 'redirect:'.sha1($fromPath);
    }

    /** Create/replace a redirect (and drop any cached lookup for that path). */
    public static function record(string $from, string $to, int $status = 301): self
    {
        if (! self::isLocalPath($from) || ! self::isLocalPath($to)) {
            throw new InvalidArgumentException('Redirect paths must be local paths starting with a single "/".');
        }

        $redirect = static::updateOrCreate(['from_path' => $from], ['to_path' => $to, 'status_code' => $status === 302 ? 302 : 301]);
        Cache::forget(self::cacheKey($from));

        return $redirect;
    }

    /**
     * Point $from at $to and flatten: existing redirects that targeted $from now target $to, so chains
     * never grow (A -> old -> new becomes A -> new). Redirects that would become self-loops are removed,
     * and no redirect is created when $from equals $to. Call inside the caller's transaction.
     */
    public static function point(string $from, string $to, int $status = 301): ?self
    {
        $incoming = static::query()->where('to_path', $from)->pluck('from_path');
        if ($incoming->isNotEmpty()) {
            static::query()->where('to_path', $from)->update(['to_path' => $to]);
            static::query()->whereIn('from_path', $incoming)->whereColumn('from_path', 'to_path')->delete();
            foreach ($incoming as $path) {
                Cache::forget(self::cacheKey($path));
            }
        }

        if ($from === $to) {
            static::query()->where('from_path', $from)->delete();
            Cache::forget(self::cacheKey($from));

            return null;
        }

        return self::record($from, $to, $status);
    }

    /** Only short paths under a configured prefix are ever looked up. */
    public static function eligible(string $path): bool
    {
        if (strlen($path) > (int) config('redirects.max_path_length', 255)) {
            return false;
        }
        foreach ((array) config('redirects.prefixes', []) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Redirect response for a request that is about to 404, or null (non-GET, no match, loop, too many hops). */
    public static function responseFor(Request $request): ?RedirectResponse
    {
        if (! $request->isMethod('GET') || $request->expectsJson()) {
            return null;
        }

        $hit = self::resolve('/'.ltrim($request->path(), '/'));
        if ($hit === null) {
            return null;
        }

        $query = $request->getQueryString();

        return redirect()->to($hit['to'].($query ? '?'.$query : ''), $hit['status']);
    }

    /**
     * Follow redirects from $path (max MAX_HOPS hops, cycles abort).
     *
     * @return array{to: string, status: int}|null
     */
    public static function resolve(string $path): ?array
    {
        $seen = [$path => true];
        $current = $path;
        $status = 301;

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $step = self::lookup($current);
            if ($step === null) {
                break;
            }
            if (isset($seen[$step['to']])) {
                return null; // loop
            }
            $seen[$step['to']] = true;
            $current = $step['to'];
            $status = $step['status'];
        }

        // Stopped because there was no further hop (not because we ran out of hops).
        if ($current === $path || self::lookup($current) !== null) {
            return null;
        }

        return ['to' => $current, 'status' => $status];
    }

    /** @return array{to: string, status: int}|null */
    private static function lookup(string $from): ?array
    {
        if (! self::eligible($from)) {
            return null;
        }

        $key = self::cacheKey($from);
        $cached = Cache::get($key);
        if ($cached === null) {
            $row = static::query()->where('from_path', $from)->first(['to_path', 'status_code']);
            $cached = $row ? ['to' => $row->to_path, 'status' => (int) $row->status_code] : 'miss';
            Cache::put($key, $cached, (int) config($row ? 'redirects.hit_ttl' : 'redirects.miss_ttl', $row ? 300 : 60));
        }

        if ($cached === 'miss' || ! self::isLocalPath($cached['to'])) {
            return null;
        }

        return ['to' => $cached['to'], 'status' => $cached['status'] === 302 ? 302 : 301];
    }
}
