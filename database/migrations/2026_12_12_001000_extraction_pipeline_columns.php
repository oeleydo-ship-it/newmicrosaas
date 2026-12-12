<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One result per submission: a retry replaces the row. Keep the NEWEST row of any duplicates (its sources
        // cascade-delete with the older rows).
        DB::statement('DELETE FROM extraction_results a USING extraction_results b WHERE a.submission_id = b.submission_id AND a.id < b.id');

        Schema::table('extraction_results', function (Blueprint $table) {
            $table->dropIndex(['submission_id']); // superseded by the unique index
            $table->unique('submission_id');
        });

        Schema::table('extraction_jobs', function (Blueprint $table) {
            $table->string('error_message', 255)->nullable()->after('error_code'); // user-safe text only
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', fn (Blueprint $t) => $t->dropColumn('error_message'));
        Schema::table('extraction_results', function (Blueprint $table) {
            $table->dropUnique(['submission_id']);
            $table->index('submission_id');
        });
    }
};
