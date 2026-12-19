<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\Settings;
use App\Domain\Newsletter\Models\SponsorshipInquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public "sponsor the newsletter" page and inquiry form. Submissions are only stored for admins to
 * review: nothing is emailed, priced, reserved or charged here, and no availability is promised.
 */
class SponsorshipInquiryController extends Controller
{
    /** Hidden field that people never see or fill; bots that fill every input are dropped quietly. */
    public const HONEYPOT = 'fax_number';

    public function create(): Response
    {
        $siteName = trim((string) app(Settings::class)->get('app_name', config('app.name', 'NewMicroSaaS'))) ?: 'NewMicroSaaS';

        return Inertia::render('Newsletter/Sponsor', [
            'siteName' => $siteName,
            'honeypot' => self::HONEYPOT,
            'seo' => [
                'title' => "Sponsor the {$siteName} newsletter",
                'description' => "Reach founders and makers who follow new micro-SaaS and AI launches. Tell us about your product and we'll get back to you.",
                'canonical' => url('/newsletter/sponsor'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'company' => ['required', 'string', 'min:2', 'max:160'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:500'],
            'message' => ['required', 'string', 'min:20', 'max:3000'],
            'timing' => ['nullable', 'string', 'max:160'],
        ], [
            'message.min' => 'Please share a little more about your product and goals (at least 20 characters).',
            'website.url' => 'Enter a full link starting with http:// or https://.',
        ]);

        if (trim((string) $request->input(self::HONEYPOT, '')) === '') {
            SponsorshipInquiry::create([
                'name' => trim($validated['name']),
                'email' => mb_strtolower(trim($validated['email'])),
                'company' => trim($validated['company']),
                'website' => ($w = trim((string) ($validated['website'] ?? ''))) !== '' ? $w : null,
                'message' => trim($validated['message']),
                'timing' => ($t = trim((string) ($validated['timing'] ?? ''))) !== '' ? $t : null,
                'user_id' => $request->user()?->id,
                'ip_hash' => SponsorshipInquiry::hashIp($request->ip()),
            ]);
        }

        // Same answer either way so the honeypot can't be probed. No promise of a reply time, price or slot.
        return back()->with('toast', [
            'id' => Str::random(8),
            'message' => 'Thanks! Your inquiry has been received. The team reviews every request and will reply if there is a fit.',
            'variant' => 'success',
        ]);
    }
}
