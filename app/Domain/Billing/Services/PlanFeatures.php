<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\Role;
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

    /** @return array{uptime_monitoring: bool, uptime_interval_minutes: int|null, widget_types: list<string>, widget_unbranded: bool, plan: string} */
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

    public function allows(?User $user, string $feature): bool
    {
        return (bool) ($this->for($user)[$feature] ?? false);
    }

    private function compute(User $user): array
    {
        $plans = array_keys((array) config('monetization.features', []));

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
        $out = ['uptime_monitoring' => false, 'uptime_interval_minutes' => null, 'widget_types' => [], 'widget_unbranded' => false, 'plan' => $planKeys[array_key_last($planKeys)] ?? 'free'];

        foreach ($planKeys as $key) {
            $f = (array) config("monetization.features.{$key}", []);
            $out['uptime_monitoring'] = $out['uptime_monitoring'] || (bool) ($f['uptime_monitoring'] ?? false);
            $out['widget_unbranded'] = $out['widget_unbranded'] || (bool) ($f['widget_unbranded'] ?? false);
            $out['widget_types'] = array_values(array_unique([...$out['widget_types'], ...(array) ($f['widget_types'] ?? [])]));
            $interval = $f['uptime_interval_minutes'] ?? null;
            if ($interval !== null && ($out['uptime_interval_minutes'] === null || (int) $interval < $out['uptime_interval_minutes'])) {
                $out['uptime_interval_minutes'] = (int) $interval;
            }
        }

        if ($out['widget_types'] === []) {
            $out['widget_types'] = ['badge'];
        }

        return $out;
    }
}
