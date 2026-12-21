<?php

namespace App\Http\Controllers;

use App\Domain\Tools\Jobs\RunSiteScan;
use App\Domain\Tools\Models\SiteScan;
use App\Domain\Tools\Models\SiteScanPage;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Free tool: scan a whole website in the background and keep the report. The landing page is public; a report and its
 * page details open only for the signed-in person who ran the scan (anyone else gets a 404, admins included).
 */
class SiteScanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Tools/SiteScan', [
            'scans' => $user ? SiteScan::query()->where('user_id', $user->id)->latest('id')->limit(20)->withCount('pages')->get()->map(fn (SiteScan $s) => [
                'id' => $s->public_id,
                'host' => $s->host,
                'status' => $this->status($s),
                'score' => $s->score,
                'pages' => $s->pages_count,
                'created_at' => $s->created_at?->toIso8601String(),
            ])->all() : [],
            'limits' => [
                'max_pages' => (int) config('site_scan.max_pages'),
                'per_day' => (int) config('site_scan.per_user_per_day'),
                'used_today' => $user ? $this->usedToday($user->id) : 0,
                'keep_days' => (int) config('site_scan.keep_days'),
            ],
            'seo' => [
                'title' => 'Free Website SEO Scanner: check your whole site',
                'description' => 'Scan up to '.(int) config('site_scan.max_pages').' pages of your website for broken pages, duplicate titles, missing descriptions and more, and keep a private report.',
                'canonical' => url('/tools/site-scan'),
                'breadcrumbs' => [
                    ['name' => 'Home', 'url' => '/'], ['name' => 'Free tools', 'url' => '/tools'], ['name' => 'Site Scan', 'url' => '/tools/site-scan'],
                ],
            ],
        ]);
    }

    /** Behind `auth`: a guest signs in here and lands back on the form. */
    public function start(): RedirectResponse
    {
        return redirect()->route('tools.site-scan');
    }

    public function store(Request $request, UrlNormalizer $normalizer): RedirectResponse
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
        try {
            $target = $normalizer->normalize($raw);
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->publicMessage()]);
        }

        $user = $request->user();
        // The lock makes the two limits hold when the form is submitted twice at once.
        $scan = Cache::lock('site-scan:start:'.$user->id, 10)->block(5, function () use ($user, $target) {
            if (SiteScan::query()->where('user_id', $user->id)->active()->exists()) {
                throw ValidationException::withMessages(['url' => 'You already have a scan running. Wait for it to finish, then start the next one.']);
            }
            $limit = (int) config('site_scan.per_user_per_day');
            if ($this->usedToday($user->id) >= $limit) {
                throw ValidationException::withMessages(['url' => "You've used today's {$limit} scans. Try again tomorrow."]);
            }

            // Counted apart from the rows, so deleting a report does not hand the scan back.
            Cache::put($this->counterKey($user->id), $this->usedToday($user->id) + 1, now()->endOfDay());

            return SiteScan::query()->create(['user_id' => $user->id, 'url' => $target->canonical, 'host' => $target->host, 'status' => SiteScan::QUEUED]);
        });

        RunSiteScan::dispatch($scan->id);

        return redirect()->route('tools.site-scan.show', $scan);
    }

    public function show(Request $request, SiteScan $scan): Response
    {
        $this->assertOwner($request, $scan);
        $pages = $scan->pages()->orderBy('id')
            ->selectRaw("id, url, status, status_code, score, rendered, error, report->'summary'->>'title' as title")
            ->selectRaw("(select count(*) from jsonb_array_elements(coalesce(report->'checks', '[]'::jsonb)) c where c->>'status' = 'fail') as fails")
            ->selectRaw("(select count(*) from jsonb_array_elements(coalesce(report->'checks', '[]'::jsonb)) c where c->>'status' = 'warn') as warns")
            ->get();
        $meta = $scan->meta ?? [];

        return Inertia::render('Tools/SiteScanReport', [
            'scan' => [
                'id' => $scan->public_id,
                'url' => $meta['start_url'] ?? $scan->url,
                'host' => $scan->host,
                'status' => $this->status($scan),
                'score' => $scan->score,
                'error' => $scan->error,
                'issues' => $scan->issues ?? [],
                'max_pages' => (int) config('site_scan.max_pages'),
                'sitemap_count' => (int) ($meta['sitemap_count'] ?? 0),
                'created_at' => $scan->created_at?->toIso8601String(),
                'finished_at' => $scan->finished_at?->toIso8601String(),
                'expires_at' => $scan->created_at?->addDays((int) config('site_scan.keep_days'))->toIso8601String(),
            ],
            'pages' => $pages->map(fn (SiteScanPage $p) => [
                'id' => $p->id,
                'url' => $p->url,
                'title' => $p->getAttribute('title'),
                'status' => $p->status,
                'status_code' => $p->status_code,
                'score' => $p->score,
                'rendered' => $p->rendered,
                'error' => $p->error,
                'fails' => (int) $p->getAttribute('fails'),
                'warns' => (int) $p->getAttribute('warns'),
            ])->all(),
            'seo' => ['title' => "Site scan: {$scan->host}", 'noindex' => true],
        ]);
    }

    public function page(Request $request, SiteScan $scan, int $page): Response
    {
        $this->assertOwner($request, $scan);
        $row = $scan->pages()->whereKey($page)->where('status', SiteScanPage::DONE)->firstOrFail();

        return Inertia::render('Tools/SiteScanPage', [
            'scan' => ['id' => $scan->public_id, 'host' => $scan->host],
            'report' => $row->report,
            'linked_from' => $scan->pages()->where('id', '!=', $row->id)->whereJsonContains('links', $row->url)->orderBy('id')->limit(10)->pluck('url')->all(),
            'checked_at' => $row->updated_at?->toIso8601String(),
            'seo' => ['title' => "Page report: {$scan->host}", 'noindex' => true],
        ]);
    }

    public function destroy(Request $request, SiteScan $scan): RedirectResponse
    {
        $this->assertOwner($request, $scan);
        $scan->delete();

        return redirect()->route('tools.site-scan')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Report deleted.', 'variant' => 'success']);
    }

    private function assertOwner(Request $request, SiteScan $scan): void
    {
        abort_unless($request->user() !== null && $scan->user_id === $request->user()->id, 404);
    }

    /** A scan whose worker died is shown as failed instead of spinning forever. */
    private function status(SiteScan $scan): string
    {
        return ! $scan->isFinished() && $scan->updated_at?->lt(now()->subMinutes((int) config('site_scan.stale_minutes')))
            ? SiteScan::FAILED
            : $scan->status;
    }

    private function usedToday(int $userId): int
    {
        return max(
            SiteScan::query()->where('user_id', $userId)->where('created_at', '>=', now()->startOfDay())->count(),
            (int) Cache::get($this->counterKey($userId), 0),
        );
    }

    private function counterKey(int $userId): string
    {
        return 'site-scan:used:'.$userId.':'.now()->toDateString();
    }
}
