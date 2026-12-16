<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forum_posts')) {
            Schema::table('forum_posts', function (Blueprint $table) {
                $table->index(['hidden_at', 'is_pinned', 'created_at'], 'forum_posts_feed_idx');
                $table->index(['topic_id', 'hidden_at', 'is_pinned', 'created_at'], 'forum_posts_topic_feed_idx');
                $table->index(['hidden_at', 'is_pinned', 'score', 'created_at'], 'forum_posts_top_idx');
            });
        }

        if (Schema::hasTable('forum_comments')) {
            Schema::table('forum_comments', function (Blueprint $table) {
                $table->index(['post_id', 'hidden_at', 'score', 'created_at'], 'forum_comments_thread_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('forum_posts')) {
            Schema::table('forum_posts', function (Blueprint $table) {
                $table->dropIndex('forum_posts_feed_idx');
                $table->dropIndex('forum_posts_topic_feed_idx');
                $table->dropIndex('forum_posts_top_idx');
            });
        }

        if (Schema::hasTable('forum_comments')) {
            Schema::table('forum_comments', function (Blueprint $table) {
                $table->dropIndex('forum_comments_thread_idx');
            });
        }
    }
};
