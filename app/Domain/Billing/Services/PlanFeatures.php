<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\Role;
use App\Domain\SocialProof\Features;
use App\Models\User;

/**
 * What a product owner's plan unlocks (config/monetization.php `features`).
 *
 * Resolution: admins/super admins get everything; with monetization off and `unlock_features_when_disabled` on,
 * every owner gets the best plan; otherwise the owner gets `free` merged with each plan they hold an active
 * subscription to (booleans OR-ed, lists unioned, the shortest uptime interval wins).
 */
final class PlanFeatures
{
    /** @var array<int, array<string, mixed>> per-request memo, keyed by user id */
    private array $memo = [];

    /** @return array{uptime_monitoring: bool, uptime_interval_minutes: int|null, uptime_monitors_max: int, seo_audits: bool, seo_audit_interval_days: int|null, seo_manual_audits_per_day: int, widget_types: list<string>, widget_unbranded: bool, social_proof_features: list<string>, social_proof_messages_max: int, plan: string} */
    public function for(?User $user): array
    {
        if ($user === null) {
            return $this->resolve(['free']);
        }

        return $this->memo[$user->id] ??= $this->compute($user);
    }

    /** The features of a product's verified owner (a product without an owner gets the free plan). */
    public function forProduct(Product $product): array
    {
        return $this->for($product->owner_id ? User::query()->find($product->owner_id) : null);
    }

    /** Social proof follows the verified owner's plan, or the submitter's while the listing is unclaimed. */
    public function forSocialProof(Product $product): array
    {
        $managerId = $product->owner_id ?? $product->submitted_by;

        return $this->for($managerId ? User::query()->find($managerId) : null);
    }

    public function allows(?User $user, string $feature): bool
    {
        return (bool) ($this->for($user)[$feature] ?? false);
    }

    /** The paid plan the user is on ('free' when none; 'admin'/'unlocked' when everything is unlocked). */
    public function planKey(?User $user): string
    {
        return (string) $this->for($user)['plan'];
    }

    /** What one plan includes on its own (for the pricing table). */
    public function describe(string $planKey): array
    {
        return ['plan' => $planKey] + $this->resolve($planKey === 'free' ? ['free'] : ['free', $planKey]);
    }

    /** Forget the memo (after a subscription changes within the same request/process). */
    public function flush(): void
    {
        $this->memo = [];
    }

    private function compute(User $user): array
    {
        $plans = PlanCatalog::featureKeys();

        if ($user->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN])) {
            return ['plan' => 'admin'] + $this->resolve($plans);
        }

        if (! Monetization::isEnabled()) {
            return config('monetization.unlock_features_when_disabled', true)
                ? ['plan' => 'unlocked'] + $this->resolve($plans)
                : $this->resolve(['free']);
        }

        $active = Subscription::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['active', 'trialing'])
            ->where(fn ($q) => $q->whereNull('current_period_end')->orWhere('current_period_end', '>', now()))
            ->where(fn ($q) => $q->whereNull('canceled_at')->orWhere('current_period_end', '>', now()))
            ->pluck('plan')
            ->unique()
            ->filter(fn ($p) => in_array($p, $plans, true) && $p !== 'free')
            ->values()
            ->all();

        $resolved = $this->resolve(['free', ...$active]);
        $resolved['plan'] = $active[0] ?? 'free';

        return $resolved;
    }

    /** @param list<string> $planKeys */
    private function resolve(array $planKeys): array
    {
        $out = [
            'uptime_monitoring' => false,
            'uptime_interval_minutes' => null,
            'uptime_monitors_max' => 0,
            'seo_audits' => false,
            'seo_audit_interval_days' => null,
            'seo_manual_audits_per_day' => 0,
            'widget_types' => [],
            'widget_unbranded' => false,
            'social_proof_features' => [],
            'social_proof_messages_max' => 0,
            'plan' => $planKeys[array_key_last($planKeys)] ?? 'free',
        ];

        foreach ($planKeys as $key) {
            $f = PlanCatalog::features($key);
            foreach (['uptime_monitoring', 'widget_unbranded', 'seo_audits'] as $flag) {
                $out[$flag] = $out[$flag] || (bool) ($f[$flag] ?? false);
            }
            foreach (['uptime_monitors_max', 'seo_manual_audits_per_day', 'social_proof_messages_max'] as $max) {
                $out[$max] = max($out[$max], (int) ($f[$max] ?? 0));
            }
            // Shortest interval wins (null = not included in that plan).
            foreach (['uptime_interval_minutes', 'seo_audit_interval_days'] as $interval) {
                $v = $f[$interval] ?? null;
                if ($v !== null && ($out[$interval] === null || (int) $v < $out[$interval])) {
                    $out[$interval] = (int) $v;
                }
            }
            $out['widget_types'] = array_values(array_unique([...$out['widget_types'], ...(array) ($f['widget_types'] ?? [])]));
            $out['social_proof_features'] = array_values(array_unique([...$out['social_proof_features'], ...Features::expand((array) ($f['social_proof_features'] ?? []))]));
        }

        if ($out['widget_types'] === []) {
            $out['widget_types'] = ['badge'];
        }
        // Keep the canonical order of the feature list.
        $out['social_proof_features'] = array_values(array_intersect(Features::keys(), $out['social_proof_features']));

        return $out;
    }
}
