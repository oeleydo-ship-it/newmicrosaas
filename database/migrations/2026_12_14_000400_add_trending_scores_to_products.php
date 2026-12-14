<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Stored per-window trending scores (RecomputeTrending). `all` is the all-time window. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (['today', 'week', 'month', 'all'] as $w) {
                $table->double('trending_score_'.$w)->default(0);
            }
            $table->timestamp('trending_scored_at')->nullable();

            $table->index(['status', 'trending_score_today']);
            $table->index(['status', 'trending_score_week']);
            $table->index(['status', 'trending_score_month']);
            $table->index(['status', 'trending_score_all']);
            $table->index(['status', 'weighted_rating']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (['today', 'week', 'month', 'all'] as $w) {
                $table->dropIndex(['status', 'trending_score_'.$w]);
            }
            $table->dropIndex(['status', 'weighted_rating']);
            $table->dropColumn(['trending_score_today', 'trending_score_week', 'trending_score_month', 'trending_score_all', 'trending_scored_at']);
        });
    }
};
