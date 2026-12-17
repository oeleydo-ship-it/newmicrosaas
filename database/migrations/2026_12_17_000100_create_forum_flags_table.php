<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forum_flags')) {
            Schema::create('forum_flags', function (Blueprint $table) {
                $table->id();
                $table->string('flaggable_type', 20); // post | comment
                $table->unsignedBigInteger('flaggable_id');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reason', 40)->default('spam');
                $table->string('details', 500)->nullable();
                $table->string('status', 20)->default('open')->index(); // open | resolved | dismissed
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->unique(['flaggable_type', 'flaggable_id', 'user_id'], 'forum_flags_unique_reporter');
                $table->index(['flaggable_type', 'flaggable_id', 'status'], 'forum_flags_target_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_flags');
    }
};
