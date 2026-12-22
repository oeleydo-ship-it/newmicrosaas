<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the text itself last changed, for the sitemap's <lastmod>. (updated_at also moves with votes.)
 * Dated before the migrations that seed products: on a new installation those already save through the model.
 */
return new class extends Migration
{
    private const TABLES = ['blog_posts', 'products', 'forum_posts'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('content_updated_at')->nullable());
        }
        DB::statement('update blog_posts set content_updated_at = updated_at');
        DB::statement('update products set content_updated_at = coalesce(published_at, created_at)');
        DB::statement('update forum_posts set content_updated_at = greatest(created_at, (select max(c.created_at) from forum_comments c where c.post_id = forum_posts.id and c.hidden_at is null and c.deleted_at is null))');
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('content_updated_at'));
        }
    }
};
