<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Product launches are separate entities from product listings (§8).
        Schema::create('launches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('status', 32)->default('scheduled')->index();
            $table->string('tagline', 160);
            $table->text('description')->nullable();
            $table->date('launch_date')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedInteger('votes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'scheduled_at']);
            $table->index(['launch_date', 'status']);
        });

        // One active launch per product per local calendar day (soft-delete aware).
        DB::statement('create unique index launches_product_date_live_unique on launches (product_id, launch_date) where deleted_at is null');

        // Launch votes are completely separate from product_votes and never alter products.votes_count.
        Schema::create('launch_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('launch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'launch_id']);
            $table->index(['launch_id', 'created_at']);
        });

        // Threaded launch discussion comments (Task 15). Account deletion anonymises comments (user_id -> null).
        Schema::create('launch_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('launch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('launch_comments')->cascadeOnDelete();
            $table->text('body');
            $table->unsignedInteger('likes_count')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hidden_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['launch_id', 'created_at']);
            $table->index('parent_id');
        });

        // Immutable daily ranking snapshots (Task 15).
        Schema::create('launch_rankings', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('launch_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('rank');
            $table->unsignedInteger('votes');
            $table->string('badge', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['date', 'launch_id']);
            $table->unique(['date', 'rank']);
            $table->index('launch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('launch_rankings');
        Schema::dropIfExists('launch_comments');
        Schema::dropIfExists('launch_votes');
        Schema::dropIfExists('launches');
    }
};
