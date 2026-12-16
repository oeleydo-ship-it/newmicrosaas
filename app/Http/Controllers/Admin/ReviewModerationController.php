<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Community\Models\Review;
use App\Domain\Identity\Services\PublicIdentity;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class ReviewModerationController extends Controller
{
    public function index(): Response
    {
        $reviews = Review::query()
            ->with(['product:id,name,slug', 'user.profile'])
            ->withCount(['reports as open_reports_count' => fn ($q) => $q->whereNull('resolved_at')])
            ->orderByDesc('open_reports_count')
            ->latest('id')
            ->paginate(25)
            ->through(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'hidden' => $r->hidden_at !== null,
                'hidden_reason' => $r->hidden_reason,
                'open_reports' => (int) ($r->open_reports_count ?? 0),
                'author' => PublicIdentity::name($r->user),
                'product' => $r->product ? ['name' => $r->product->name, 'slug' => $r->product->slug] : null,
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Reviews', ['reviews' => $reviews]);
    }
}
