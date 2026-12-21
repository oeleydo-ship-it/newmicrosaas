<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_topics', function (Blueprint $table) {
            $table->json('sources')->nullable();             // news reports a trending topic rests on
            $table->unsignedTinyInteger('trend')->nullable(); // 0-100, counted from outlets and Hacker News points
            $table->timestamp('expires_at')->nullable();     // news is only worth writing about for a few days
        });
        Schema::table('blog_automation_settings', function (Blueprint $table) {
            $table->boolean('trends_enabled')->default(true);
            $table->text('trend_focus')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('blog_topics', fn (Blueprint $table) => $table->dropColumn(['sources', 'trend', 'expires_at']));
        Schema::table('blog_automation_settings', fn (Blueprint $table) => $table->dropColumn(['trends_enabled', 'trend_focus']));
    }
};
