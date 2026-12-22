<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Both the waiting list and the log of what was sent.
        Schema::create('search_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('engine', 20); // indexnow | google
            $table->string('url', 500);
            $table->string('event', 20); // published | updated | removed | manual
            $table->string('content_type', 20)->nullable(); // blog | products | forum; null for the sitemap
            $table->unsignedBigInteger('content_id')->nullable();
            $table->string('status', 20)->default('pending'); // pending | submitted | failed | skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('message', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'engine', 'next_attempt_at']);
            $table->index(['engine', 'url', 'submitted_at']);
            $table->index('created_at');
        });
        // A page waits at most once per engine, however often it changes meanwhile.
        DB::statement("create unique index search_submissions_one_pending on search_submissions (engine, url) where status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('search_submissions');
    }
};
