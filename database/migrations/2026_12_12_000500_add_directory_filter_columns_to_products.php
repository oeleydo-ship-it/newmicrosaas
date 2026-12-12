<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')->whereNull('pricing_model')->update(['pricing_model' => 'unknown']);

        Schema::table('products', function (Blueprint $table) {
            $table->string('pricing_model')->default('unknown')->nullable(false)->change();
            $table->string('product_type')->default('other');

            $table->index(['status', 'pricing_model']);
            $table->index(['status', 'product_type']);
            $table->index(['status', 'rating_avg']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['status', 'pricing_model']);
            $table->dropIndex(['status', 'product_type']);
            $table->dropIndex(['status', 'rating_avg']);
            $table->dropColumn('product_type');
            $table->string('pricing_model')->nullable()->default(null)->change();
        });
    }
};
