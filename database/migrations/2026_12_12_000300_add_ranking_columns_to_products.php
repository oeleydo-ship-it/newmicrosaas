<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Counters/scores shown on the homepage; maintained by later tasks. (is_featured already exists.) */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('votes_count')->default(0);
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->decimal('weighted_rating', 6, 4)->nullable();
            $table->timestamp('featured_at')->nullable();

            $table->index(['status', 'votes_count']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['status', 'votes_count']);
            $table->dropColumn(['votes_count', 'rating_avg', 'reviews_count', 'weighted_rating', 'featured_at']);
        });
    }
};
