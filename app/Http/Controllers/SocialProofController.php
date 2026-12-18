<?php

namespace App\Http\Controllers;

use App\Domain\SocialProof\Models\SocialProofWidget;
use App\Domain\SocialProof\Services\SocialProofFeed;
use App\Domain\SocialProof\Services\VisitorCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Public, cookie-free endpoints of the social-proof widget that makers embed on their own sites:
 *
 *   GET  /sp/{key}.js         the widget with its data embedded (one request, cacheable)
 *   GET  /sp/{key}/feed.json  fresh data for the polling fallback
 *   POST /sp/{key}/track      view / impression / click beacons (text/plain, so no CORS preflight)
 */
class SocialProofController extends Controller
{
    public function __construct(private readonly SocialProofFeed $feed) {}

    public function script(string $key): Response
    {
        $data = $this->data($key);
        if ($data === null) {
            return $this->js('/* social proof: widget not found or switched off */', 404, 60);
        }

        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->js(str_replace('__SP_DATA__', $json, self::runtime()));
    }

    public function feed(string $key): JsonResponse
    {
        $data = $this->data($key);

        return response()->json($data === null ? ['error' => 'not_found'] : [
            'events' => $data['events'],
            'stats' => $data['stats'],
        ], $data === null ? 404 : 200, $this->cors(30));
    }

    public function track(Request $request, string $key, VisitorCounter $visitors): Response
    {
        $type = json_decode((string) $request->getContent(), true)['t'] ?? null;
        $widget = in_array($type, ['view', 'impression', 'click'], true)
            ? SocialProofWidget::query()->where('public_key', $key)->where('enabled', true)->first()
            : null;
        // Effective (plan-gated) settings come from the cached feed.
        $data = $widget ? $this->feed->forWidget($widget) : null;

        if ($widget !== null && $data !== null && $this->originAllowed($request, (array) $data['settings']['allowed_domains'])) {
            if ($type === 'view') {
                $visitors->hit($widget->id);
            }
            $column = ['view' => 'views', 'impression' => 'impressions', 'click' => 'clicks'][$type];
            DB::statement(
                "insert into social_proof_daily_stats (widget_id, day, {$column}) values (?, ?, 1)
                 on conflict (widget_id, day) do update set {$column} = social_proof_daily_stats.{$column} + 1",
                [$widget->id, now()->toDateString()],
            );
        }

        // Always 204: the response tells a caller nothing about which keys exist.
        return response('', 204, $this->cors(0));
    }

    /** @return array<string, mixed>|null */
    private function data(string $key): ?array
    {
        $widget = SocialProofWidget::query()->where('public_key', $key)->first();

        return $widget ? $this->feed->forWidget($widget) : null;
    }

    /** With a domain lock, beacons must come from one of the maker's domains (blocks inflating someone else's stats from elsewhere). */
    /** @param list<string> $domains */
    private function originAllowed(Request $request, array $domains): bool
    {
        if ($domains === []) {
            return true;
        }
        $origin = (string) ($request->headers->get('Origin') ?: $request->headers->get('Referer'));
        $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $host = (string) preg_replace('/^www\./', '', $host);
        foreach ($domains as $d) {
            if ($host === $d || str_ends_with($host, '.'.$d)) {
                return true;
            }
        }

        return false;
    }

    private static function runtime(): string
    {
        static $js = null;

        return $js ??= (string) file_get_contents(resource_path('widgets/social-proof.js'));
    }

    /** @return array<string, string> */
    private function cors(int $maxAge): array
    {
        return [
            'Cache-Control' => $maxAge > 0 ? "public, max-age={$maxAge}" : 'no-store',
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    private function js(string $body, int $status = 200, int $maxAge = SocialProofFeed::CACHE_SECONDS): Response
    {
        return response($body, $status, ['Content-Type' => 'application/javascript; charset=utf-8'] + $this->cors($maxAge));
    }
}
