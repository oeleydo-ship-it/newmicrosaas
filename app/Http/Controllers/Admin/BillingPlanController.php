<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Billing\Models\BillingPlan;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\Monetization;
use App\Domain\Billing\Services\StripeClient;
use App\Domain\SocialProof\Features;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Plans & pricing (super admins only): the free plan's features, owner subscription plans (price + features)
 * and sponsored placement plans (price, slot, days). Prices go to Stripe inline at checkout, so no Stripe price IDs.
 * Editing a price affects new checkouts only; existing subscriptions keep the price they were bought at.
 */
class BillingPlanController extends Controller
{
    public const CURRENCIES = ['usd', 'eur', 'gbp'];

    public const WIDGET_TYPES = ['badge', 'card', 'reviews'];

    public function index(): Response
    {
        $subscribers = Subscription::query()
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->selectRaw('plan, count(*) as n')->groupBy('plan')->pluck('n', 'plan');
        $activePlacements = SponsoredPlacement::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->selectRaw('slot, count(*) as n')->groupBy('slot')->pluck('n', 'slot');

        return Inertia::render('Admin/Billing/Plans', [
            'plans' => BillingPlan::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (BillingPlan $p) => $this->present($p) + [
                    'subscribers' => (int) ($subscribers[$p->key] ?? 0),
                ])->values()->all(),
            'active_placements' => ['home' => (int) ($activePlacements['home'] ?? 0), 'directory' => (int) ($activePlacements['directory'] ?? 0)],
            'monetization_enabled' => Monetization::isEnabled(),
            'stripe_configured' => app(StripeClient::class)->configured(),
        ]);
    }

    public function create(Request $request): Response
    {
        $kind = $request->query('kind') === BillingPlan::KIND_SPONSORED ? BillingPlan::KIND_SPONSORED : BillingPlan::KIND_SUBSCRIPTION;

        return $this->form(null, $kind);
    }

    public function edit(BillingPlan $plan): Response
    {
        return $this->form($plan, $plan->kind);
    }

    public function store(Request $request): RedirectResponse
    {
        $kind = (string) $request->input('kind');
        abort_unless(in_array($kind, [BillingPlan::KIND_SUBSCRIPTION, BillingPlan::KIND_SPONSORED], true), 422);

        $data = $this->validated($request, $kind, null);
        $plan = BillingPlan::query()->create($data + ['kind' => $kind]);

        AuditLog::record($request->user(), 'billing.plan_created', $request->user(), ['plan' => $plan->key, 'amount_minor' => $plan->amount_minor]);

        return redirect()->route('admin.billing.plans.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => "Plan “{$plan->name}” created.", 'variant' => 'success']);
    }

    public function update(Request $request, BillingPlan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan->kind, $plan);
        $before = $plan->only(['name', 'amount_minor', 'currency', 'interval', 'duration_days', 'slot', 'is_active']);
        $plan->update($data);

        AuditLog::record($request->user(), 'billing.plan_updated', $request->user(), [
            'plan' => $plan->key,
            'before' => $before,
            'after' => $plan->only(array_keys($before)),
        ]);

        return redirect()->route('admin.billing.plans.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => "Plan “{$plan->name}” saved.", 'variant' => 'success']);
    }

    public function toggle(Request $request, BillingPlan $plan): RedirectResponse
    {
        abort_if($plan->kind === BillingPlan::KIND_FREE, 422, 'The free plan is always on.');
        $plan->update(['is_active' => ! $plan->is_active]);

        AuditLog::record($request->user(), $plan->is_active ? 'billing.plan_activated' : 'billing.plan_deactivated', $request->user(), ['plan' => $plan->key]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => $plan->is_active ? "“{$plan->name}” is on sale." : "“{$plan->name}” is hidden from new buyers.", 'variant' => 'success']);
    }

    public function destroy(Request $request, BillingPlan $plan): RedirectResponse
    {
        abort_if($plan->kind === BillingPlan::KIND_FREE, 422, 'The free plan cannot be deleted.');

        // Anyone ever billed on a plan keeps a reference to its key: retire it instead so history and features stay.
        $used = Subscription::query()->where('plan', $plan->key)->exists()
            || \App\Domain\Billing\Models\Payment::query()->where('description', $plan->name)->exists();
        if ($used) {
            return back()->withErrors(['plan' => "“{$plan->name}” has been bought before, so it can only be hidden, not deleted."]);
        }

        $plan->delete();
        AuditLog::record($request->user(), 'billing.plan_deleted', $request->user(), ['plan' => $plan->key]);

        return redirect()->route('admin.billing.plans.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => "Plan “{$plan->name}” deleted.", 'variant' => 'success']);
    }

    private function form(?BillingPlan $plan, string $kind): Response
    {
        return Inertia::render('Admin/Billing/PlanForm', [
            'plan' => $plan ? $this->present($plan) : null,
            'kind' => $kind,
            'currencies' => self::CURRENCIES,
            'slots' => BillingPlan::SLOTS,
            'widget_types' => self::WIDGET_TYPES,
            'feature_catalog' => Features::ALL,
        ]);
    }

    private function present(BillingPlan $p): array
    {
        return [
            'id' => $p->id,
            'key' => $p->key,
            'kind' => $p->kind,
            'name' => $p->name,
            'tagline' => $p->tagline,
            'amount_minor' => $p->amount_minor,
            'amount_formatted' => Monetization::formatMinor($p->amount_minor, $p->currency),
            'currency' => $p->currency,
            'interval' => $p->interval,
            'duration_days' => $p->duration_days,
            'slot' => $p->slot,
            'features' => $p->kind === BillingPlan::KIND_SPONSORED ? null : (array) ($p->features ?? []),
            'is_popular' => $p->is_popular,
            'is_active' => $p->is_active,
            'sort_order' => $p->sort_order,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $kind, ?BillingPlan $plan): array
    {
        $isFree = $kind === BillingPlan::KIND_FREE;
        $hasFeatures = $kind !== BillingPlan::KIND_SPONSORED;

        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['boolean'],
            'is_popular' => ['boolean'],
        ];
        if ($plan === null) {
            $rules['key'] = ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,39}$/', 'not_in:free,admin,unlocked', Rule::unique('billing_plans', 'key')];
        }
        if (! $isFree) {
            // Stripe's minimum charge is 0.50 in usd/eur/gbp.
            $rules['price'] = ['required', 'numeric', 'min:0.5', 'max:100000'];
            $rules['currency'] = ['required', Rule::in(self::CURRENCIES)];
        }
        if ($kind === BillingPlan::KIND_SUBSCRIPTION) {
            $rules['interval'] = ['required', Rule::in(['month', 'year'])];
        }
        if ($kind === BillingPlan::KIND_SPONSORED) {
            $rules['duration_days'] = ['required', 'integer', 'min:1', 'max:365'];
            $rules['slot'] = ['required', Rule::in(BillingPlan::SLOTS)];
        }
        if ($hasFeatures) {
            $rules += [
                'features' => ['required', 'array'],
                'features.uptime_monitoring' => ['boolean'],
                'features.uptime_interval_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
                'features.uptime_monitors_max' => ['required', 'integer', 'min:0', 'max:1000'],
                'features.seo_audits' => ['boolean'],
                'features.seo_audit_interval_days' => ['nullable', 'integer', 'min:1', 'max:90'],
                'features.seo_manual_audits_per_day' => ['required', 'integer', 'min:0', 'max:1000'],
                'features.widget_types' => ['present', 'array'],
                'features.widget_types.*' => [Rule::in(self::WIDGET_TYPES)],
                'features.widget_unbranded' => ['boolean'],
                'features.social_proof_features' => ['present', 'array'],
                'features.social_proof_features.*' => [Rule::in(['*', ...Features::keys()])],
                'features.social_proof_messages_max' => ['required', 'integer', 'min:0', 'max:500'],
            ];
        }

        $v = $request->validate($rules, [
            'key.regex' => 'Use lowercase letters, numbers and underscores, starting with a letter.',
            'price.min' => 'The lowest price Stripe accepts is 0.50.',
        ]);

        $out = [
            'name' => $v['name'],
            'tagline' => $v['tagline'] ?? null,
            'sort_order' => (int) ($v['sort_order'] ?? 0),
            'is_active' => $isFree ? true : (bool) ($v['is_active'] ?? true),
            'is_popular' => $kind === BillingPlan::KIND_SUBSCRIPTION && (bool) ($v['is_popular'] ?? false),
        ];
        if (isset($v['key'])) {
            $out['key'] = $v['key'];
        }
        if (! $isFree) {
            $out['amount_minor'] = (int) round(((float) $v['price']) * 100);
            $out['currency'] = $v['currency'];
        }
        if ($kind === BillingPlan::KIND_SUBSCRIPTION) {
            $out['interval'] = $v['interval'];
        }
        if ($kind === BillingPlan::KIND_SPONSORED) {
            $out['duration_days'] = (int) $v['duration_days'];
            $out['slot'] = $v['slot'];
        }
        if ($hasFeatures) {
            $f = $v['features'];
            $spFeatures = array_values(array_unique((array) $f['social_proof_features']));
            $out['features'] = [
                'uptime_monitoring' => (bool) ($f['uptime_monitoring'] ?? false),
                'uptime_interval_minutes' => ($f['uptime_monitoring'] ?? false) ? (int) ($f['uptime_interval_minutes'] ?? 15) : null,
                'uptime_monitors_max' => ($f['uptime_monitoring'] ?? false) ? (int) $f['uptime_monitors_max'] : 0,
                'seo_audits' => (bool) ($f['seo_audits'] ?? false),
                'seo_audit_interval_days' => isset($f['seo_audit_interval_days']) ? (int) $f['seo_audit_interval_days'] : null,
                'seo_manual_audits_per_day' => (int) $f['seo_manual_audits_per_day'],
                'widget_types' => array_values(array_unique(['badge', ...(array) $f['widget_types']])),
                'widget_unbranded' => (bool) ($f['widget_unbranded'] ?? false),
                'social_proof_features' => in_array('*', $spFeatures, true) ? ['*'] : $spFeatures,
                'social_proof_messages_max' => (int) $f['social_proof_messages_max'],
            ];
        }

        return $out;
    }
}
