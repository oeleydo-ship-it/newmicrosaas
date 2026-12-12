<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // categories already has parent_id, description, icon, sort_order.
        Schema::table('categories', function (Blueprint $table) {
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->index(['parent_id', 'sort_order']);
        });

        // Path redirects (merged/renamed products). Admin UI arrives in a later task.
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 500)->unique();
            $table->string('to_path', 500);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redirects');
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['parent_id', 'sort_order']);
            $table->dropColumn(['seo_title', 'seo_description']);
        });
    }
};
