<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsorship_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 255);
            $table->string('company', 160);
            $table->string('website', 500)->nullable();
            $table->text('message');
            $table->string('timing', 160)->nullable();
            // new → reviewing → contacted → closed (or spam). Changed only by admins.
            $table->string('status', 20)->default('new')->index();
            $table->text('admin_notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            // Salted hash only, to spot repeat abuse without keeping the raw address.
            $table->string('ip_hash', 64)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorship_inquiries');
    }
};
