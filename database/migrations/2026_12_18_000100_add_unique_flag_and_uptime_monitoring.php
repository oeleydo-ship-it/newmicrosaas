<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A listing must name at least one alternative (alternatives_to) unless the maker declares it unique.
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_unique')->default(false);
        });

        // One monitor per product. Only checked while the owner's plan includes uptime monitoring.
        Schema::create('uptime_monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who switched it on
            $table->string('url', 2048);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('interval_minutes')->default(5);
            $table->string('status', 16)->default('unknown'); // up | down | unknown
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->unsignedInteger('last_response_ms')->nullable();
            $table->string('last_error', 64)->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'next_check_at']);
        });

        Schema::create('uptime_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uptime_monitor_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_up');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('error', 64)->nullable();
            $table->timestamp('checked_at');

            $table->index(['uptime_monitor_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uptime_checks');
        Schema::dropIfExists('uptime_monitors');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_unique');
        });
    }
};
