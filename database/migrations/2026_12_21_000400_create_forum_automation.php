<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_automation_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('singleton')->default(true)->unique(); // one row
            $table->boolean('enabled')->default(false);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete(); // who switched it on; the threads are theirs
            $table->unsignedTinyInteger('threads_per_day')->default(2);
            $table->unsignedTinyInteger('start_hour')->default(9);
            $table->unsignedTinyInteger('end_hour')->default(21);
            $table->string('timezone', 64)->default('UTC');
            $table->json('topic_ids')->nullable(); // null = the default categories
            $table->boolean('news_enabled')->default(true);
            $table->text('guidance')->nullable();
            $table->timestamp('next_post_at')->nullable();
            $table->string('paused_reason')->nullable();
            $table->timestamps();
        });
        Schema::table('forum_posts', fn (Blueprint $table) => $table->boolean('is_automated')->default(false)); // shown to readers
        DB::statement("create unique index blog_runs_one_active_forum on blog_generation_runs (kind) where status in ('queued', 'running') and kind = 'forum'");
    }

    public function down(): void
    {
        DB::statement('drop index if exists blog_runs_one_active_forum');
        DB::table('blog_generation_runs')->where('kind', 'forum')->delete();
        Schema::table('forum_posts', fn (Blueprint $table) => $table->dropColumn('is_automated'));
        Schema::dropIfExists('forum_automation_settings');
    }
};
