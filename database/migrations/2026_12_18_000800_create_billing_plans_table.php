<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing plans become editable by super admins (Admin → Plans & pricing) instead of living in config/monetization.php.
 * Seeded once from that config so prices and features are unchanged until someone edits them.
 *
 * kind: free (the features every owner gets; exactly one, key "free"), subscription (monthly/yearly owner plans with
 * features), sponsored (one-off paid placement of a product in a slot for N days).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('billing_plans')) {
            Schema::create('billing_plans', function (Blueprint $table) {
                $table->id();
                $table->string('key', 40)->unique();
                $table->string('kind', 20)->index();
                $table->string('name', 80);
                $table->string('tagline', 200)->nullable();
                $table->unsignedInteger('amount_minor')->default(0);
                $table->string('currency', 3)->default('usd');
                $table->string('interval', 10)->nullable();
                $table->unsignedSmallInteger('duration_days')->nullable();
                $table->string('slot', 20)->nullable();
                $table->json('features')->nullable();
                $table->boolean('is_popular')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (DB::table('billing_plans')->exists()) {
            return;
        }

        $now = now();
        $features = (array) config('monetization.features', []);
        $rows = [[
            'key' => 'free',
            'kind' => 'free',
            'name' => 'Free',
            'tagline' => 'Get listed and show basic social proof.',
            'amount_minor' => 0,
            'currency' => (string) config('monetization.currency', 'usd'),
            'interval' => 'month',
            'features' => json_encode($features['free'] ?? []),
            'sort_order' => 0,
        ]];

        $order = 1;
        foreach ((array) config('monetization.subscription_plans', []) as $key => $plan) {
            $rows[] = [
                'key' => $key,
                'kind' => 'subscription',
                'name' => (string) $plan['name'],
                'tagline' => $plan['tagline'] ?? null,
                'amount_minor' => (int) $plan['amount_minor'],
                'currency' => (string) $plan['currency'],
                'interval' => (string) ($plan['interval'] ?? 'month'),
                'features' => json_encode($features[$key] ?? []),
                'is_popular' => (bool) ($plan['popular'] ?? false),
                'sort_order' => $order++,
            ];
        }

        foreach ((array) config('monetization.plans', []) as $key => $plan) {
            $rows[] = [
                'key' => $key,
                'kind' => 'sponsored',
                'name' => (string) $plan['name'],
                'tagline' => null,
                'amount_minor' => (int) $plan['amount_minor'],
                'currency' => (string) $plan['currency'],
                'duration_days' => (int) ($plan['duration_days'] ?? 7),
                'slot' => (string) ($plan['slot'] ?? 'directory'),
                'features' => null,
                'sort_order' => $order++,
            ];
        }

        foreach ($rows as $row) {
            DB::table('billing_plans')->insert($row + [
                'interval' => null,
                'duration_days' => null,
                'slot' => null,
                'is_popular' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_plans');
    }
};
