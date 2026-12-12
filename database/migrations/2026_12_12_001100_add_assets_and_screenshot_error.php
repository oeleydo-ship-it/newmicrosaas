<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extraction_results', function (Blueprint $table) {
            // {screenshots:{desktop,mobile,desktop_thumb}, images:{logo,og_image,favicon}, chosen_logo, skipped[]}: S3 keys, never URLs.
            $table->jsonb('assets')->nullable()->after('confidence');
        });
        Schema::table('extraction_jobs', function (Blueprint $table) {
            // Why there is no (or only a partial) screenshot: a stable code, never raw service output.
            $table->string('screenshot_error', 64)->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', fn (Blueprint $t) => $t->dropColumn('screenshot_error'));
        Schema::table('extraction_results', fn (Blueprint $t) => $t->dropColumn('assets'));
    }
};
