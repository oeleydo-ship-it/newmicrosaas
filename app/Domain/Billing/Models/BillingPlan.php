<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Services\PlanCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * A plan super admins edit in Admin → Plans & pricing. `key` never changes after creation: subscriptions,
 * payments and Stripe metadata refer to it. Read plans through PlanCatalog (cached, config fallback).
 */
class BillingPlan extends Model
{
    public const KIND_FREE = 'free';

    public const KIND_SUBSCRIPTION = 'subscription';

    public const KIND_SPONSORED = 'sponsored';

    public const SLOTS = ['home', 'directory'];

    protected $fillable = [
        'key', 'kind', 'name', 'tagline', 'amount_minor', 'currency', 'interval', 'duration_days', 'slot',
        'features', 'is_popular', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'duration_days' => 'integer',
            'features' => 'array',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => PlanCatalog::flush());
        static::deleted(fn () => PlanCatalog::flush());
    }
}
