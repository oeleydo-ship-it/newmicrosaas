<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_posts', function (Blueprint $table) {
            // Cover image uploaded with the post (a /media/forum/... path), shown in the feed.
            $table->string('image_url', 255)->nullable()->after('link_url');
            // YouTube / Vimeo / Loom link; the embed is derived from it at render time.
            $table->string('video_url', 500)->nullable()->after('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('forum_posts', function (Blueprint $table) {
            $table->dropColumn(['image_url', 'video_url']);
        });
    }
};
