<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client billing (Stripe customer on subscriptions), saved/scheduled SEO audits of owned listings, and the
 * social-proof popup widget (settings, recorded activity, daily impression/click counters).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('stripe_customer_id')->nullable()->after('stripe_subscription_id')->index();
            $table->boolean('cancel_at_period_end')->default(false)->after('canceled_at');
        });

        Schema::create('seo_monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('last_score')->nullable();
            $table->timestamp('last_audited_at')->nullable();
            $table->timestamp('next_audit_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('seo_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url', 2048);
            $table->unsignedSmallInteger('score')->nullable();
            $table->string('error')->nullable();
            $table->jsonb('summary')->nullable();
            $table->jsonb('checks')->nullable();
            $table->string('trigger', 16)->default('manual'); // manual | scheduled
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });

        Schema::create('social_proof_widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Public id used in the embed URL and the broadcast channel (not the product slug: renames must not break embeds).
            $table->string('public_key', 32)->unique();
            $table->boolean('enabled')->default(true);
            $table->jsonb('settings');
            $table->timestamps();
        });

        Schema::create('social_proof_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24); // upvote | review | bookmark
            $table->jsonb('payload');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });

        Schema::create('social_proof_daily_stats', function (Blueprint $table) {
            $table->foreignId('widget_id')->constrained('social_proof_widgets')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['widget_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_proof_daily_stats');
        Schema::dropIfExists('social_proof_events');
        Schema::dropIfExists('social_proof_widgets');
        Schema::dropIfExists('seo_audits');
        Schema::dropIfExists('seo_monitors');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['stripe_customer_id', 'cancel_at_period_end']);
        });
    }
};
