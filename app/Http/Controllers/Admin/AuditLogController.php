<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\ModerationAction;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(): Response
    {
        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->latest('id')
            ->paginate(30)
            ->through(fn (AuditLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'subject_type' => class_basename($l->subject_type),
                'subject_id' => $l->subject_id,
                'actor' => $l->actor ? ['name' => $l->actor->name, 'email' => $l->actor->email] : null,
                'meta' => $l->meta,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $moderation = ModerationAction::query()
            ->with('moderator:id,name,email')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (ModerationAction $m) => [
                'id' => $m->id,
                'action' => $m->action,
                'target_type' => class_basename($m->target_type),
                'target_id' => $m->target_id,
                'reason' => $m->reason,
                'moderator' => $m->moderator ? ['name' => $m->moderator->name, 'email' => $m->moderator->email] : null,
                'created_at' => $m->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/AuditLogs', [
            'logs' => $logs,
            'moderation_actions' => $moderation,
        ]);
    }
}
