<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All monetary amounts are stored as integer minor units (e.g. cents) + 3-letter currency code.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_subscription_id', 120)->unique();
            $table->string('plan', 64);
            $table->string('status', 32)->default('active')->index();
            $table->unsignedInteger('amount_minor');
            $table->string('currency', 3)->default('usd');
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_payment_intent_id', 120)->nullable()->unique();
            $table->string('stripe_session_id', 120)->nullable()->unique();
            $table->unsignedInteger('amount_minor');
            $table->string('currency', 3)->default('usd');
            $table->string('status', 32)->default('pending')->index();
            $table->string('description', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sponsored_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slot', 32)->index();
            $table->string('status', 24)->default('pending')->index();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('amount_minor')->default(0);
            $table->string('currency', 3)->default('usd');
            $table->timestamps();

            $table->index(['slot', 'status', 'starts_at', 'ends_at']);
        });

        // Idempotency log for Stripe webhooks: each event_id is processed at most once.
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 120)->unique();
            $table->string('type', 80);
            $table->timestamp('processed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('sponsored_placements');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
    }
};
