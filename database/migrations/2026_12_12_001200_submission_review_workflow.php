<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel's database notification channel (ProductApproved / ProductRejected).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejection_reason', 1000)->nullable(); // moderator text, shown to the submitter
            $table->index(['status', 'submitted_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            // The user who submitted the listing. NOT a verified owner (products.owner_id stays null until a claim, Task 19).
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('extraction_jobs', function (Blueprint $table) {
            // The stage that was running when the job failed, so the progress UI can show where it stopped.
            $table->string('failed_stage', 32)->nullable()->after('stage');
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', fn (Blueprint $t) => $t->dropColumn('failed_stage'));
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('submitted_by');
        });
        Schema::table('submissions', function (Blueprint $t) {
            $t->dropIndex(['status', 'submitted_at']);
            $t->dropConstrainedForeignId('reviewed_by');
            $t->dropColumn(['submitted_at', 'reviewed_at', 'rejection_reason']);
        });
        Schema::dropIfExists('notifications');
    }
};
