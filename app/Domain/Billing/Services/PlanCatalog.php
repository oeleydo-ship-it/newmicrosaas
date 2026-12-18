<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\BillingPlan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The billing plans, read from `billing_plans` (edited in Admin → Plans & pricing), cached, with
 * config/monetization.php as the fallback before the table exists (fresh install mid-migration, some tests).
 *
 * Inactive plans are hidden from checkout and pricing pages, but stay known to features(), find() and the webhook:
 * people already subscribed to a retired plan keep what they paid for.
 */
final class PlanCatalog
{
    private const CACHE_KEY = 'billing:plans:v1';

    /** @return list<array{key: string, kind: string, name: string, tagline: ?string, amount_minor: int, currency: string, interval: ?string, duration_days: ?int, slot: ?string, features: array, popular: bool, active: bool, sort_order: int}> */
    public static function all(): array
    {
        $memo = self::memo();
        if (isset($memo['rows'])) {
            return $memo['rows'];
        }

        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => BillingPlan::query()
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (BillingPlan $p) => [
                    'key' => $p->key,
                    'kind' => $p->kind,
                    'name' => $p->name,
                    'tagline' => $p->tagline,
                    'amount_minor' => (int) $p->amount_minor,
                    'currency' => strtolower($p->currency),
                    'interval' => $p->interval,
                    'duration_days' => $p->duration_days,
                    'slot' => $p->slot,
                    'features' => (array) ($p->features ?? []),
                    'popular' => (bool) $p->is_popular,
                    'active' => (bool) $p->is_active,
                    'sort_order' => (int) $p->sort_order,
                ])->values()->all());
        } catch (Throwable) {
            $rows = [];
        }

        return $memo['rows'] = $rows !== [] ? $rows : self::fromConfig();
    }

    public static function flush(): void
    {
        self::memo()->exchangeArray([]);
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }

    public static function find(string $key): ?array
    {
        foreach (self::all() as $plan) {
            if ($plan['key'] === $key) {
                return $plan;
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> key => plan, subscription plans in display order */
    public static function subscriptionPlans(bool $activeOnly = true): array
    {
        return self::ofKind(BillingPlan::KIND_SUBSCRIPTION, $activeOnly);
    }

    /** @return array<string, array<string, mixed>> key => plan, sponsored placement plans in display order */
    public static function sponsoredPlans(bool $activeOnly = true): array
    {
        return self::ofKind(BillingPlan::KIND_SPONSORED, $activeOnly);
    }

    /** The free plan (always present). */
    public static function free(): array
    {
        return self::find('free') ?? self::fromConfig()[0];
    }

    /** @return list<string> keys of every plan that carries features: "free" first, then all subscription plans */
    public static function featureKeys(): array
    {
        return ['free', ...array_keys(self::subscriptionPlans(activeOnly: false))];
    }

    /** The raw feature settings of one plan ([] for unknown or sponsored plans). */
    public static function features(string $key): array
    {
        $plan = self::find($key);

        return $plan !== null && $plan['kind'] !== BillingPlan::KIND_SPONSORED ? $plan['features'] : [];
    }

    /** Lives for one request or queued job (scoped binding in AppServiceProvider). */
    private static function memo(): \ArrayObject
    {
        return app('billing.plans.memo');
    }

    /** @return array<string, array<string, mixed>> */
    private static function ofKind(string $kind, bool $activeOnly): array
    {
        $out = [];
        foreach (self::all() as $plan) {
            if ($plan['kind'] === $kind && (! $activeOnly || $plan['active'])) {
                $out[$plan['key']] = $plan;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function fromConfig(): array
    {
        $features = (array) config('monetization.features', []);
        $currency = strtolower((string) config('monetization.currency', 'usd'));
        $base = ['tagline' => null, 'interval' => null, 'duration_days' => null, 'slot' => null, 'features' => [], 'popular' => false, 'active' => true];

        $rows = [['key' => 'free', 'kind' => BillingPlan::KIND_FREE, 'name' => 'Free', 'amount_minor' => 0, 'currency' => $currency, 'sort_order' => 0]
            + ['tagline' => 'Get listed and show basic social proof.', 'interval' => 'month', 'features' => (array) ($features['free'] ?? [])] + $base];

        $order = 1;
        foreach ((array) config('monetization.subscription_plans', []) as $key => $p) {
            $rows[] = [
                'key' => (string) $key,
                'kind' => BillingPlan::KIND_SUBSCRIPTION,
                'name' => (string) $p['name'],
                'tagline' => $p['tagline'] ?? null,
                'amount_minor' => (int) $p['amount_minor'],
                'currency' => strtolower((string) $p['currency']),
                'interval' => (string) ($p['interval'] ?? 'month'),
                'features' => (array) ($features[$key] ?? []),
                'popular' => (bool) ($p['popular'] ?? false),
                'sort_order' => $order++,
            ] + $base;
        }
        foreach ((array) config('monetization.plans', []) as $key => $p) {
            $rows[] = [
                'key' => (string) $key,
                'kind' => BillingPlan::KIND_SPONSORED,
                'name' => (string) $p['name'],
                'amount_minor' => (int) $p['amount_minor'],
                'currency' => strtolower((string) $p['currency']),
                'duration_days' => (int) ($p['duration_days'] ?? 7),
                'slot' => (string) ($p['slot'] ?? 'directory'),
                'sort_order' => $order++,
            ] + $base;
        }

        return $rows;
    }
}
