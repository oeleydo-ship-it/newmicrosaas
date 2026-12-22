<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Indexing\Models\SearchSubmission;
use App\Domain\Indexing\Services\IndexingSettings;
use App\Domain\Indexing\Services\PublicPage;
use App\Domain\Indexing\Services\SubmissionQueue;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Announcing new pages to Bing and Google. Super Admin only (routes). Keys go in, but never come back out. */
class SearchEngineController extends Controller
{
    public function __construct(private readonly IndexingSettings $settings) {}

    public function show(Request $request): Response
    {
        $status = $request->query('status');
        $status = in_array($status, ['pending', 'submitted', 'failed', 'skipped'], true) ? $status : null;

        return Inertia::render('Admin/SearchEngines', [
            'settings' => array_combine(IndexingSettings::SWITCHES, array_map($this->settings->on(...), IndexingSettings::SWITCHES)) + ['google_property' => $this->settings->googleProperty() ?? ''],
            'setup' => [
                'external_allowed' => IndexingSettings::externalAllowed(),
                'host' => IndexingSettings::host(),
                'sitemap_url' => IndexingSettings::sitemapUrl(),
                'indexnow_key_set' => $this->settings->indexNowKey() !== null,
                'google_key_set' => $this->settings->googleCredentials() !== null,
                // The account's address, which the owner has to add in Search Console. The private key stays here.
                'google_account' => $this->settings->googleCredentials()['client_email'] ?? null,
                // Work that should have been picked up long ago: the scheduler or the queue worker is not running.
                'stalled' => IndexingSettings::externalAllowed() && SearchSubmission::query()->pending()->where('next_attempt_at', '<', now()->subMinutes(10))->exists(),
            ],
            'submissions' => SearchSubmission::query()->when($status, fn ($q) => $q->where('status', $status))->latest('updated_at')->latest('id')->paginate(25)->withQueryString()
                ->through(fn (SearchSubmission $s) => $s->only(['id', 'engine', 'url', 'event', 'status', 'attempts', 'http_status', 'message']) + [
                    'next_attempt_at' => $s->next_attempt_at?->toIso8601String(), 'updated_at' => $s->updated_at?->toIso8601String(),
                ]),
            'filter' => $status,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(array_fill_keys(IndexingSettings::SWITCHES, ['required', 'boolean']) + [
            'google_property' => ['nullable', 'string', 'max:255'],
            'google_credentials' => ['nullable', 'string', 'max:10000'],
        ]);
        $credentials = filled($data['google_credentials'] ?? null) ? self::parseCredentials($data['google_credentials']) : null;
        $property = filled($data['google_property'] ?? null) ? self::parseProperty($data['google_property']) : null;
        if ($request->boolean('google_enabled')) {
            if ($credentials === null && $this->settings->googleCredentials() === null) {
                throw ValidationException::withMessages(['google_credentials' => 'Paste the JSON key of the service account to switch Google on.']);
            }
            if ($property === null) {
                throw ValidationException::withMessages(['google_property' => 'Enter the property name from Search Console to switch Google on.']);
            }
        }

        $changed = [];
        foreach (IndexingSettings::SWITCHES as $switch) {
            if ($this->settings->on($switch) !== $request->boolean($switch)) {
                $changed[$switch] = $request->boolean($switch);
            }
            $this->settings->set($switch, $request->boolean($switch));
        }
        if ($this->settings->googleProperty() !== $property) {
            $this->settings->setGoogleProperty($property);
            $changed['google_property'] = $property;
        }
        if ($credentials !== null) {
            $this->settings->setGoogleCredentials($credentials);
            $changed['google_credentials'] = 'replaced';
        }
        if ($request->boolean('indexnow_enabled') && $this->settings->indexNowKey() === null) {
            $this->settings->newIndexNowKey();
            $changed['indexnow_key'] = 'created';
        }
        $this->audit($request, 'settings', ['changed' => $changed]);

        return back()->with('toast', BlogAutomationController::toast('Settings saved.'));
    }

    public function submit(Request $request, SubmissionQueue $queue): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in(['recent', 'all', 'url'])], 'url' => ['required_if:scope,url', 'nullable', 'url:http,https', 'max:500']]);
        if (! IndexingSettings::externalAllowed()) {
            throw ValidationException::withMessages(['scope' => 'Calls to search engines are switched off on this copy of the site.']);
        }
        if (! $this->settings->engineReady(SearchSubmission::INDEXNOW) && ! $this->settings->engineReady(SearchSubmission::GOOGLE)) {
            throw ValidationException::withMessages(['scope' => 'Switch on Bing or Google first, and save.']);
        }

        if ($data['scope'] === 'url') {
            $page = PublicPage::find($data['url']);
            if ($page === null || ! $this->settings->reachable(PublicPage::type($page))) {
                throw ValidationException::withMessages(['url' => 'This is not the address of a public blog post, product or forum thread on '.IndexingSettings::host().'.']);
            }
            $pages = [$page];
        } else {
            $pages = $this->pages($data['scope'] === 'recent');
        }
        $count = $queue->submitNow($pages, $request->user());
        $this->audit($request, 'submitted', ['scope' => $data['scope'], 'url' => $data['url'] ?? null, 'pages' => $count]);

        return back()->with('toast', BlogAutomationController::toast('Submitting now. The result appears in the list below in a moment.'));
    }

    /** The key file is public by design (Bing has to read it), but the key itself is not part of this page's data. */
    public function keyFile(): RedirectResponse
    {
        $key = $this->settings->indexNowKey();
        abort_if($key === null, 404);

        return redirect()->to("/{$key}.txt");
    }

    public function newKey(Request $request): RedirectResponse
    {
        $this->settings->newIndexNowKey();
        $this->audit($request, 'indexnow_key_replaced');

        return back()->with('toast', BlogAutomationController::toast('New key created. Its key file is already in place.'));
    }

    public function forgetGoogle(Request $request): RedirectResponse
    {
        $this->settings->setGoogleCredentials(null);
        $this->settings->set('google_enabled', false);
        $this->audit($request, 'google_key_removed');

        return back()->with('toast', BlogAutomationController::toast('The Google key was removed and Google is switched off.'));
    }

    /** @return \Generator<int, Model> */
    private function pages(bool $recent): \Generator
    {
        $left = (int) config('indexing.manual_limit');
        foreach (PublicPage::TYPES as $type => $model) {
            if (! $this->settings->reachable($type)) {
                continue;
            }
            foreach ($model::query()->when($recent, fn ($q) => $q->where('content_updated_at', '>=', now()->subDays(7)))->lazyByIdDesc(500) as $page) {
                if (PublicPage::isIndexable($page)) {
                    if ($left-- <= 0) {
                        return;
                    }
                    yield $page;
                }
            }
        }
    }

    /** @return array{client_email: string, private_key: string} only what is needed to sign in */
    private static function parseCredentials(string $json): array
    {
        $key = json_decode($json, true);
        $fail = fn (string $message) => throw ValidationException::withMessages(['google_credentials' => $message]);
        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || ! is_string($key['client_email'] ?? null) || ! is_string($key['private_key'] ?? null)) {
            $fail('This is not a service account key. Paste the whole content of the JSON file from Google Cloud.');
        }
        if (filter_var($key['client_email'], FILTER_VALIDATE_EMAIL) === false || @openssl_pkey_get_private($key['private_key']) === false) {
            $fail('The key in this file cannot be read. Download a new JSON key and paste its whole content.');
        }

        return ['client_email' => $key['client_email'], 'private_key' => $key['private_key']];
    }

    /** "sc-domain:example.com" or "https://example.com/", exactly as Search Console names it, and only for this site. */
    private static function parseProperty(string $property): string
    {
        $property = trim($property);
        $host = mb_strtolower(IndexingSettings::host());
        if (str_starts_with($property, 'sc-domain:')) {
            $domain = mb_strtolower(substr($property, 10));
            $ok = $domain !== '' && ($host === $domain || str_ends_with($host, '.'.$domain));
            $property = 'sc-domain:'.$domain;
        } else {
            $property = rtrim($property, '/').'/';
            $ok = preg_match('#^https?://[^/]+/#', $property) === 1 && str_starts_with(IndexingSettings::sitemapUrl(), $property);
        }
        if (! $ok) {
            throw ValidationException::withMessages(['google_property' => "Enter the property exactly as Search Console shows it: sc-domain:{$host} for a domain property, or ".IndexingSettings::absolute('/').' for a URL prefix property.']);
        }

        return $property;
    }

    /** @param array<string, mixed> $meta */
    private function audit(Request $request, string $action, array $meta = []): void
    {
        AuditLog::record($request->user(), 'search_engines.'.$action, $request->user(), $meta);
    }
}
