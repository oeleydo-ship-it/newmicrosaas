<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\FooterNavigation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Footer: edit the public footer's link columns, blurb and copyright line. */
class FooterController extends Controller
{
    public function edit(FooterNavigation $footer): Response
    {
        return Inertia::render('Admin/Footer', [
            'footer' => $footer->current(),
            'customised' => $footer->isCustomised(),
            'limits' => ['columns' => FooterNavigation::MAX_COLUMNS, 'links' => FooterNavigation::MAX_LINKS],
            // Quick-add targets: built-in pages plus every published CMS page.
            'suggestions' => [
                ['label' => 'Contact', 'href' => '/contact'],
                ...Page::query()->published()->orderBy('title')->get(['title', 'slug'])
                    ->map(fn (Page $p) => ['label' => $p->title, 'href' => $p->publicUrl()])->all(),
            ],
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $safeHref = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! FooterNavigation::isSafeHref(trim((string) $value))) {
                $fail('Use a site path starting with / (e.g. /about) or a full http(s):// URL.');
            }
        };

        $data = $request->validate([
            'columns' => ['present', 'array', 'max:'.FooterNavigation::MAX_COLUMNS],
            'columns.*.title' => ['required', 'string', 'max:40'],
            'columns.*.links' => ['present', 'array', 'max:'.FooterNavigation::MAX_LINKS],
            'columns.*.links.*.label' => ['required', 'string', 'max:60'],
            'columns.*.links.*.href' => ['required', 'string', 'max:500', $safeHref],
            'columns.*.links.*.new_tab' => ['boolean'],
            'tagline' => ['nullable', 'string', 'max:300'],
            'copyright' => ['nullable', 'string', 'max:200'],
        ], [
            'columns.*.title.required' => 'Every column needs a heading.',
            'columns.*.links.*.label.required' => 'Every link needs a label.',
            'columns.*.links.*.href.required' => 'Every link needs a URL.',
        ]);

        $settings->set(FooterNavigation::SETTING, FooterNavigation::normalise($data), public: true);
        $this->forgetCmsCaches();

        AuditLog::record($request->user(), 'settings.footer_updated', $request->user(), [
            'columns' => count($data['columns']),
        ]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Footer saved.', 'variant' => 'success']);
    }

    public function reset(Request $request, Settings $settings): RedirectResponse
    {
        PlatformSetting::query()->where('key', FooterNavigation::SETTING)->delete();
        $settings->clearCache();
        $this->forgetCmsCaches();

        AuditLog::record($request->user(), 'settings.footer_reset', $request->user());

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Footer reset to the default links.', 'variant' => 'success']);
    }

    private function forgetCmsCaches(): void
    {
        try {
            \Illuminate\Support\Facades\Cache::forget('cms:footer_pages:v1');
        } catch (\Throwable) {
        }
    }
}
