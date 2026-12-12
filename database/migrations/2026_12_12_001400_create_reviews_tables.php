<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->unsignedInteger('helpful_count')->default(0);
            $table->timestamp('edited_at')->nullable();

            // Moderation: a hidden review is excluded from every aggregate and from the public list.
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hidden_reason', 500)->nullable();

            // The verified owner's single response (products.owner_id only).
            $table->text('owner_response')->nullable();
            $table->timestamp('owner_responded_at')->nullable();
            $table->foreignId('owner_responder_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['product_id', 'hidden_at', 'deleted_at']);
            $table->index(['product_id', 'helpful_count']);
        });

        // One LIVE review per user and product. Partial, so a user who deleted theirs can write a new one.
        DB::statement('create unique index reviews_user_product_unique on reviews (user_id, product_id) where deleted_at is null');
        DB::statement('alter table reviews add constraint reviews_rating_range check (rating between 1 and 5)');

        Schema::create('review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['review_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('review_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 40);
            $table->string('details', 1000)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['review_id', 'user_id']);
            $table->index(['resolved_at', 'created_at']);
        });

        // The PREVIOUS content of a review, written on every edit that changes it.
        Schema::create('review_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['review_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_revisions');
        Schema::dropIfExists('review_reports');
        Schema::dropIfExists('review_votes');
        Schema::dropIfExists('reviews');
    }
};
