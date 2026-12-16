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
                if (! Schema::hasColumn('products', 'starting_price')) {
                    $table->string('starting_price', 40)->nullable();
                }
                if (! Schema::hasColumn('products', 'affiliate_commission')) {
                    $table->string('affiliate_commission', 60)->nullable();
                }
                if (! Schema::hasColumn('products', 'last_verified_at')) {
                    $table->timestamp('last_verified_at')->nullable()->index();
                }
                if (! Schema::hasColumn('products', 'alternatives_to')) {
                    $table->json('alternatives_to')->nullable();
                }
                if (! Schema::hasColumn('products', 'indie_tags')) {
                    $table->json('indie_tags')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                foreach (['starting_price', 'affiliate_commission', 'last_verified_at', 'alternatives_to', 'indie_tags'] as $col) {
                    if (Schema::hasColumn('products', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
