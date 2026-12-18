<?php

namespace App\Http\Middleware;

use App\Domain\Admin\Services\Settings;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'is_admin' => fn () => (bool) $request->user()?->hasAnyRole(['admin', 'super_admin']),
                'is_super_admin' => fn () => (bool) $request->user()?->hasAnyRole(['super_admin']),
                // Lazy: only evaluated for signed-in users (nav bell and the link to the public profile).
                'unread_notifications' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
                'username' => fn () => $request->user()?->profile?->username,
            ],
            // Reverb connection for Echo (null when broadcasting is not on Reverb). Only signed-in pages subscribe.
            'realtime' => fn () => $request->user() ? \App\Support\Realtime::clientConfig() : null,
            'flash' => [
                'newsletter' => fn () => $request->session()->get('newsletter'),
                'toast' => fn () => $request->session()->get('toast'),
            ],
            // Only keys explicitly flagged public; secrets can never reach here.
            'settings' => fn () => app(Settings::class)->allPublic(),
            'cms' => [
                'nav_pages' => fn () => \Illuminate\Support\Facades\Cache::remember('cms:nav_pages:v1', 60, function () {
                    try {
                        return \App\Domain\Content\Models\Page::query()
                            ->published()
                            ->where('show_in_nav', true)
                            ->orderBy('sort_order')
                            ->orderBy('title')
                            ->get(['title', 'slug'])
                            ->map(fn ($p) => ['label' => $p->title, 'href' => $p->publicUrl()])
                            ->values()
                            ->all();
                    } catch (\Throwable) {
                        return [];
                    }
                }),
                'footer_pages' => fn () => \Illuminate\Support\Facades\Cache::remember('cms:footer_pages:v1', 60, function () {
                    try {
                        return \App\Domain\Content\Models\Page::query()
                            ->published()
                            ->where('show_in_footer', true)
                            ->orderBy('sort_order')
                            ->orderBy('title')
                            ->get(['title', 'slug', 'footer_group'])
                            ->map(fn ($p) => ['label' => $p->title, 'href' => $p->publicUrl(), 'group' => $p->footer_group])
                            ->values()
                            ->all();
                    } catch (\Throwable) {
                        return [];
                    }
                }),
            ],
            'features' => [
                'ai_search' => fn () => \App\Domain\Search\Services\AiSearchService::isEnabled(),
            ],
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
