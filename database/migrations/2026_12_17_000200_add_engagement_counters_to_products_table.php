<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'views_count')) {
                $table->unsignedBigInteger('views_count')->default(0)->after('votes_count');
            }
            if (! Schema::hasColumn('products', 'outbound_clicks_count')) {
                $table->unsignedBigInteger('outbound_clicks_count')->default(0)->after('views_count');
            }
            $table->index(['status', 'votes_count', 'outbound_clicks_count', 'views_count'], 'products_ranking_idx');
        });

        // Backfill real historical views and outbound clicks from analytics_events / product_daily_stats.
        if (Schema::hasTable('product_daily_stats')) {
            DB::statement(<<<'SQL'
                UPDATE products p
                SET views_count = COALESCE(s.total_views, 0),
                    outbound_clicks_count = COALESCE(s.total_clicks, 0)
                FROM (
                    SELECT product_id,
                           SUM(views)::bigint AS total_views,
                           SUM(outbound_clicks)::bigint AS total_clicks
                    FROM product_daily_stats
                    GROUP BY product_id
                ) s
                WHERE p.id = s.product_id
            SQL);
        }

        if (Schema::hasTable('analytics_events')) {
            DB::statement(<<<'SQL'
                UPDATE products p
                SET views_count = GREATEST(p.views_count, COALESCE(e.total_views, 0)),
                    outbound_clicks_count = GREATEST(p.outbound_clicks_count, COALESCE(e.total_clicks, 0))
                FROM (
                    SELECT product_id,
                           COUNT(*) FILTER (WHERE event_type = 'page_view')::bigint AS total_views,
                           COUNT(*) FILTER (WHERE event_type = 'outbound_click')::bigint AS total_clicks
                    FROM analytics_events
                    WHERE product_id IS NOT NULL
                    GROUP BY product_id
                ) e
                WHERE p.id = e.product_id
            SQL);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_ranking_idx');
            $table->dropColumn(['views_count', 'outbound_clicks_count']);
        });
    }
};
