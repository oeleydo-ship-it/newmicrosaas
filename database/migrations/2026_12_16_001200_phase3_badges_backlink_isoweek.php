<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'backlink_verified_at')) {
                    $table->timestamp('backlink_verified_at')->nullable();
                }
                if (! Schema::hasColumn('products', 'dofollow_enabled')) {
                    $table->boolean('dofollow_enabled')->default(false);
                }
                if (! Schema::hasColumn('products', 'iso_week')) {
                    $table->string('iso_week', 10)->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                foreach (['backlink_verified_at', 'dofollow_enabled', 'iso_week'] as $col) {
                    if (Schema::hasColumn('products', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
