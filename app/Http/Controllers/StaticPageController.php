<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/** Public informational and legal pages linked from the site footer. */
class StaticPageController extends Controller
{
    public function about(): Response
    {
        if ($cms = \App\Domain\Content\Models\Page::query()->published()->where('slug', 'about')->first()) {
            return app(PageController::class)->renderPage($cms);
        }

        return Inertia::render('Static/About');
    }

    public function contact(): Response
    {
        return Inertia::render('Static/Contact');
    }

    public function sendContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        Log::info('Contact form submission received', [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'subject' => $validated['subject'],
        ]);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => 'Thanks for reaching out! We have received your message.',
            'variant' => 'success',
        ]);
    }

    public function privacy(): Response
    {
        if ($cms = \App\Domain\Content\Models\Page::query()->published()->where('slug', 'privacy')->first()) {
            return app(PageController::class)->renderPage($cms);
        }

        return Inertia::render('Static/Privacy');
    }

    public function terms(): Response
    {
        if ($cms = \App\Domain\Content\Models\Page::query()->published()->where('slug', 'terms')->first()) {
            return app(PageController::class)->renderPage($cms);
        }

        return Inertia::render('Static/Terms');
    }
}
