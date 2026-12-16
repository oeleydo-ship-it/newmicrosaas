<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\Monetization;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** Admin overview of sponsored placements and Stripe payments (gated by `monetization` + `role:admin,super_admin`). */
class BillingController extends Controller
{
    public function featured(): Response
    {
        $placements = SponsoredPlacement::query()
            ->with(['product:id,name,slug', 'user:id,email'])
            ->latest('id')
            ->paginate(25)
            ->through(fn (SponsoredPlacement $p) => [
                'id' => $p->id,
                'slot' => $p->slot,
                'status' => $p->status,
                'amount_formatted' => Monetization::formatMinor($p->amount_minor, $p->currency),
                'starts_at' => $p->starts_at?->toIso8601String(),
                'ends_at' => $p->ends_at?->toIso8601String(),
                'product' => $p->product ? ['name' => $p->product->name, 'slug' => $p->product->slug] : null,
                'user_email' => $p->user?->email,
            ]);

        return Inertia::render('Admin/Featured', ['placements' => $placements]);
    }

    public function payments(): Response
    {
        $payments = Payment::query()
            ->with(['product:id,name,slug', 'user:id,email'])
            ->latest('id')
            ->paginate(25)
            ->through(fn (Payment $p) => [
                'id' => $p->id,
                'description' => $p->description ?? 'Payment',
                'status' => $p->status,
                'amount_minor' => $p->amount_minor,
                'currency' => $p->currency,
                'amount_formatted' => Monetization::formatMinor($p->amount_minor, $p->currency),
                'paid_at' => $p->paid_at?->toIso8601String(),
                'product' => $p->product ? ['name' => $p->product->name, 'slug' => $p->product->slug] : null,
                'user_email' => $p->user?->email,
            ]);

        $subscriptions = Subscription::query()
            ->with('user:id,email')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (Subscription $s) => [
                'id' => $s->id,
                'plan' => $s->plan,
                'status' => $s->status,
                'amount_formatted' => Monetization::formatMinor($s->amount_minor, $s->currency),
                'user_email' => $s->user?->email,
                'current_period_end' => $s->current_period_end?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Payments', [
            'payments' => $payments,
            'subscriptions' => $subscriptions,
        ]);
    }
}
