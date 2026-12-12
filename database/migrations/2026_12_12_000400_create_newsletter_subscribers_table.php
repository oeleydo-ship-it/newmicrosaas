<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('status')->default('pending'); // pending|confirmed|unsubscribed
            $table->json('topics')->nullable();
            $table->string('confirm_token')->nullable()->unique(); // sha256 of the emailed token; nulled once used
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX newsletter_subscribers_email_lower_unique ON newsletter_subscribers (lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
    }
};
