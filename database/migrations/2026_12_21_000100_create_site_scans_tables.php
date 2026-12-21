<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Site Scan: one row per scan (private to the user who ran it) and one per page found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_scans', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('host');
            $table->string('status', 16)->default('queued'); // queued | running | done | failed
            $table->unsignedSmallInteger('score')->nullable();
            $table->jsonb('issues')->nullable();
            $table->jsonb('meta')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('site_scan_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_scan_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->char('url_hash', 40);
            $table->string('source', 16); // start | sitemap | link
            $table->string('status', 16)->default('pending'); // pending | done | error | skipped
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->boolean('in_sitemap')->default(false);
            $table->boolean('rendered')->default(false);
            $table->jsonb('report')->nullable();
            $table->jsonb('links')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['site_scan_id', 'url_hash']);
            $table->index(['site_scan_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_scan_pages');
        Schema::dropIfExists('site_scans');
    }
};
