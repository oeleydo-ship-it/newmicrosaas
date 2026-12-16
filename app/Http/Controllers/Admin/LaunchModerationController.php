<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\ModerationAction;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaunchModerationController extends Controller
{
    public function index(): Response
    {
        app(\App\Domain\Launch\Actions\ActivateScheduledLaunches::class)->syncDue();

        $launches = Launch::query()
            ->with('product:id,name,slug')
            ->orderByDesc('launch_date')
            ->latest('id')
            ->paginate(25)
            ->through(fn (Launch $l) => [
                'id' => $l->id,
                'slug' => $l->slug,
                'status' => $l->status->value,
                'tagline' => $l->tagline,
                'launch_date' => $l->launch_date->toDateString(),
                'votes_count' => $l->votes_count,
                'product' => $l->product ? ['name' => $l->product->name, 'slug' => $l->product->slug] : null,
            ]);

        return Inertia::render('Admin/Launches', ['launches' => $launches]);
    }

    public function approve(Request $request, Launch $launch): RedirectResponse
    {
        if ($launch->status !== LaunchStatus::PendingApproval) {
            return back()->withErrors(['launch' => 'Only pending launches can be approved.']);
        }

        $isDueNow = $launch->scheduled_at !== null
            ? $launch->scheduled_at->lte(now())
            : $launch->launch_date->toDateString() <= now()->toDateString();

        $launch->forceFill([
            'status' => $isDueNow ? LaunchStatus::Live : LaunchStatus::Scheduled,
            'activated_at' => $isDueNow ? now() : null,
        ])->save();
        ModerationAction::record($request->user(), 'launch.approved', $launch);
        AuditLog::record($request->user(), 'launch.approved', $launch);

        return back()->with('toast', [
            'id' => uniqid('t', true),
            'message' => $isDueNow ? 'Launch approved and is now live!' : 'Launch approved and scheduled to auto-launch on '.$launch->launch_date->toDateString().'.',
            'variant' => 'success',
        ]);
    }

    public function reject(Request $request, Launch $launch): RedirectResponse
    {
        if ($launch->status !== LaunchStatus::PendingApproval) {
            return back()->withErrors(['launch' => 'Only pending launches can be rejected.']);
        }

        $reason = trim((string) $request->input('reason', ''));
        $launch->forceFill(['status' => LaunchStatus::Draft])->save();
        ModerationAction::record($request->user(), 'launch.rejected', $launch, $reason !== '' ? $reason : null);
        AuditLog::record($request->user(), 'launch.rejected', $launch, ['reason' => $reason]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Launch returned to draft.', 'variant' => 'success']);
    }
}
