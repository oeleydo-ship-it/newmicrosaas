<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('website_host')->nullable()->index();
        });
        Schema::table('extraction_results', function (Blueprint $table) {
            $table->string('final_host')->nullable()->index();
        });

        // Populate existing rows (unparseable URLs stay null).
        Artisan::call('catalog:backfill-hosts');
    }

    public function down(): void
    {
        Schema::table('extraction_results', fn (Blueprint $t) => $t->dropColumn('final_host'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('website_host'));
    }
};
