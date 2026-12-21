<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\Services\UrlProbe;
use App\Domain\Tools\Jobs\RenderSeoReport;
use App\Domain\Tools\Services\PageRenderer;
use App\Domain\Tools\Services\SeoAnalyzer;
use App\Support\Security\FetchFailedException;
use App\Support\Security\UnsafeUrlException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Free public tools linked from the top navigation: Uptime Checker and SEO Checker. Pages are plain Inertia views;
 * checks are rate-limited JSON POSTs (throttle:site-tools) that only ever fetch public addresses via SafeFetcher.
 * Results are cached briefly per URL so the tools cannot be used to hammer a third-party site.
 */
class SiteToolsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Tools/Index');
    }

    public function uptimePage(): Response
    {
        return Inertia::render('Tools/UptimeChecker');
    }

    public function seoPage(): Response
    {
        return Inertia::render('Tools/SeoChecker');
    }

    /** Runs entirely in the browser (resources/js/lib/utm.ts). */
    public function utmPage(): Response
    {
        return Inertia::render('Tools/UtmBuilder');
    }

    /** Runs entirely in the browser (resources/js/lib/contrast.ts). */
    public function contrastPage(): Response
    {
        return Inertia::render('Tools/ContrastChecker');
    }

    public function uptimeCheck(Request $request, UrlProbe $probe): JsonResponse
    {
        $url = $this->validatedUrl($request);

        $payload = Cache::remember('tools:uptime:'.sha1($url), 30, function () use ($probe, $url) {
            $result = $probe->probe($url);

            return [
                'invalid' => $result->invalidUrl,
                'message' => $result->publicMessage,
                'result' => [
                    'url' => $url,
                    'is_up' => $result->isUp,
                    // A blocked/private target reports no code, exactly like an unreachable one.
                    'status_code' => $result->isUp || $result->error === 'http_status' ? $result->statusCode : null,
                    'response_ms' => $result->responseMs,
                    'final_url' => $result->finalUrl,
                    'redirects' => $result->redirects,
                    'message' => $result->isUp ? null : $result->publicMessage,
                    'checked_at' => now()->toIso8601String(),
                ],
            ];
        });

        if ($payload['invalid']) {
            return response()->json(['message' => $payload['message'], 'errors' => ['url' => [$payload['message']]]], 422);
        }

        return response()->json($payload['result']);
    }

    public function seoCheck(Request $request, SeoAnalyzer $analyzer, PageRenderer $renderer): JsonResponse
    {
        $url = $this->validatedUrl($request);
        $key = 'tools:seo:'.sha1($url);

        if (($cached = Cache::get($key)) !== null) {
            // The rendered report replaces the first one as soon as it exists.
            $better = Cache::get(RenderSeoReport::key($url));

            return response()->json(is_array($better) ? $better : $cached);
        }

        try {
            $report = $analyzer->analyze($url);
        } catch (UnsafeUrlException|FetchFailedException $e) {
            return response()->json(['message' => $e->publicMessage(), 'errors' => ['url' => [$e->publicMessage()]]], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => FetchFailedException::PUBLIC_MESSAGE, 'errors' => ['url' => [FetchFailedException::PUBLIC_MESSAGE]]], 422);
        }

        unset($report['internal_links']);
        $report['checked_at'] = now()->toIso8601String();
        if ($report['rendering']['level'] !== 'none' && $renderer->enabled()) {
            // Only workers reach the browser: the page polls seoRendered() and swaps the report in.
            $report['rendered_key'] = sha1($url);
            if (Cache::add(RenderSeoReport::key($url), RenderSeoReport::PENDING, 120)) {
                RenderSeoReport::dispatch($url);
            }
        }
        Cache::put($key, $report, 600);

        return response()->json($report);
    }

    /** Result of the second, browser-rendered audit started by seoCheck(). */
    public function seoRendered(string $key): JsonResponse
    {
        $state = Cache::get(RenderSeoReport::KEY_PREFIX.$key);

        return response()->json(is_array($state)
            ? ['status' => 'done', 'report' => $state]
            : ['status' => $state === RenderSeoReport::PENDING ? 'pending' : 'unavailable']);
    }

    private function validatedUrl(Request $request): string
    {
        $raw = trim((string) $request->input('url'));
        if ($raw !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $raw)) {
            $raw = 'https://'.$raw;
        }
        $request->merge(['url' => $raw]);
        $request->validate(['url' => ['required', 'string', 'max:2048', 'url:http,https']], [
            'url.required' => 'Enter a website address.',
            'url.url' => "That doesn't look like a valid public website address.",
        ]);

        return $raw;
    }
}
