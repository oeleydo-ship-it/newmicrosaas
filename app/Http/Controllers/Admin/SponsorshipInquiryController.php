<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Newsletter\Models\SponsorshipInquiry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Review queue for newsletter sponsorship inquiries (`role:admin,super_admin`; replies happen outside the app). */
class SponsorshipInquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), SponsorshipInquiry::STATUSES, true) ? (string) $request->query('status') : null;

        $inquiries = SponsorshipInquiry::query()
            ->with('reviewer:id,name')
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SponsorshipInquiry $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'email' => $i->email,
                'company' => $i->company,
                'website' => $i->website,
                'message' => $i->message,
                'timing' => $i->timing,
                'status' => $i->status,
                'admin_notes' => $i->admin_notes,
                'reviewer' => $i->reviewer?->name,
                'reviewed_at' => $i->reviewed_at?->toIso8601String(),
                'created_at' => $i->created_at?->toIso8601String(),
            ]);

        $counts = SponsorshipInquiry::query()
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();

        return Inertia::render('Admin/SponsorshipInquiries', [
            'inquiries' => $inquiries,
            'statuses' => SponsorshipInquiry::STATUSES,
            'counts' => $counts,
            'filter' => $status,
        ]);
    }

    public function update(Request $request, SponsorshipInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(SponsorshipInquiry::STATUSES)],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $from = $inquiry->status;
        $inquiry->forceFill([
            'status' => $validated['status'],
            'admin_notes' => ($n = trim((string) ($validated['admin_notes'] ?? ''))) !== '' ? $n : null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        AuditLog::record($request->user(), 'sponsorship_inquiry.updated', $inquiry, ['from' => $from, 'to' => $inquiry->status]);

        return back()->with('toast', ['id' => Str::random(8), 'message' => 'Inquiry updated.', 'variant' => 'success']);
    }
}
