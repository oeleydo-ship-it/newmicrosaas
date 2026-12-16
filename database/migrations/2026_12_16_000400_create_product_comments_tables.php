<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('product_comments')->cascadeOnDelete();
            $table->text('body');
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['product_id', 'parent_id', 'created_at']);
        });

        Schema::create('product_comment_upvotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comment_id')->constrained('product_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'comment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_comment_upvotes');
        Schema::dropIfExists('product_comments');
    }
};
