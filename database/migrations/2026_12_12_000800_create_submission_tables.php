<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Lowercase host without a leading "www.".
            $table->string('domain');
            $table->string('kind', 16)->default('alias'); // canonical | alias | redirect
            $table->timestamps();

            $table->unique(['product_id', 'domain']);
            $table->index('domain');
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('submitted_url', 2048); // exactly what the user typed; display escaped only
            $table->string('normalized_url', 2048);
            $table->string('canonical_url', 2048)->nullable();
            $table->string('domain');
            $table->string('status', 16)->default('queued');
            $table->string('failure_reason', 64)->nullable(); // machine code, never shown verbatim
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('product_id');
            $table->index('canonical_url');
            $table->index('normalized_url');
        });

        DB::statement("ALTER TABLE submissions ADD CONSTRAINT submissions_status_check CHECK (status IN ('queued','processing','ready','failed','submitted','approved','rejected','cancelled'))");
        // One ACTIVE submission per user and URL; makes CreateSubmission idempotent even under a race.
        DB::statement("CREATE UNIQUE INDEX submissions_one_active_per_user_url ON submissions (user_id, normalized_url) WHERE status IN ('queued','processing','ready')");

        Schema::create('extraction_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 32)->default('queued');
            $table->string('status', 16)->default('queued'); // queued | processing | completed | failed
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('ai_tokens_in')->default(0);
            $table->unsignedInteger('ai_tokens_out')->default(0);
            $table->unsignedBigInteger('ai_cost_micros')->default(0); // integer micro-dollars
            $table->timestamps();

            $table->index('submission_id');
        });

        Schema::create('extraction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->jsonb('data');
            $table->jsonb('confidence');
            $table->string('fetched_final_url', 2048)->nullable();
            $table->timestamps();

            $table->index('submission_id');
        });

        Schema::create('extraction_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extraction_result_id')->constrained()->cascadeOnDelete();
            $table->string('field', 64);
            $table->string('source', 64);
            $table->decimal('confidence', 3, 2);
            $table->text('value_excerpt')->nullable();
            $table->timestamps();

            $table->index('extraction_result_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_sources');
        Schema::dropIfExists('extraction_results');
        Schema::dropIfExists('extraction_jobs');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('product_aliases');
    }
};
