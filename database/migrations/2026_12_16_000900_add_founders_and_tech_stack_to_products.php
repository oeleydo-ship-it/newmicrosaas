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
                if (! Schema::hasColumn('products', 'founders')) {
                    $table->json('founders')->nullable();
                }
                if (! Schema::hasColumn('products', 'tech_stack')) {
                    $table->json('tech_stack')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (Schema::hasColumn('products', 'founders')) {
                    $table->dropColumn('founders');
                }
                if (Schema::hasColumn('products', 'tech_stack')) {
                    $table->dropColumn('tech_stack');
                }
            });
        }
    }
};
