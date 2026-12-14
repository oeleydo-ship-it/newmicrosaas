<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Privacy-preserving product analytics events (no IP, no UA, no email; daily-rotating HMAC visitor_hash only).
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 32);
            $table->string('visitor_hash', 64);
            $table->timestamp('occurred_at')->index();

            $table->index(['product_id', 'event_type', 'occurred_at']);
        });

        Schema::create('analytics_daily_aggregates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('unique_visitors')->default(0);
            $table->unsignedInteger('outbound_clicks')->default(0);
            $table->timestamp('updated_at')->useCurrent();

            $table->unique(['product_id', 'date']);
        });

        Schema::create('product_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('body');
            $table->string('version', 40)->nullable();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamps();

            $table->index(['product_id', 'published_at']);
        });

        // Significant owner edits (name, website_url) wait for moderation instead of publishing immediately.
        Schema::create('product_edit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->json('proposed_changes');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_edit_requests');
        Schema::dropIfExists('product_updates');
        Schema::dropIfExists('analytics_daily_aggregates');
        Schema::dropIfExists('analytics_events');
    }
};
