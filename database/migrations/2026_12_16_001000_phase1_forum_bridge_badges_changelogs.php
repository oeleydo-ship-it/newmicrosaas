<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'forum_thread_id')) {
                    $table->foreignId('forum_thread_id')->nullable()->constrained('forum_posts')->nullOnDelete();
                }
                if (! Schema::hasColumn('products', 'status_badges')) {
                    $table->json('status_badges')->nullable();
                }
                if (! Schema::hasColumn('products', 'last_activity_at')) {
                    $table->timestamp('last_activity_at')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('forum_posts')) {
            Schema::table('forum_posts', function (Blueprint $table) {
                if (! Schema::hasColumn('forum_posts', 'status_badges')) {
                    $table->json('status_badges')->nullable();
                }
            });
        }

        if (! Schema::hasTable('product_changelogs')) {
            Schema::create('product_changelogs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('version', 40)->nullable();
                $table->string('title', 180);
                $table->text('body');
                $table->timestamps();

                $table->index(['product_id', 'created_at']);
            });
        }

        // Ensure the "Product Launches" forum category exists for auto-linked launch threads.
        if (Schema::hasTable('forum_topics')) {
            DB::table('forum_topics')->insertOrIgnore([
                'name' => 'Product Launches',
                'slug' => 'product-launches',
                'description' => 'Official discussion threads automatically created when products launch on the directory.',
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_changelogs');

        if (Schema::hasTable('forum_posts') && Schema::hasColumn('forum_posts', 'status_badges')) {
            Schema::table('forum_posts', function (Blueprint $table) {
                $table->dropColumn('status_badges');
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (Schema::hasColumn('products', 'forum_thread_id')) {
                    $table->dropConstrainedForeignId('forum_thread_id');
                }
                if (Schema::hasColumn('products', 'status_badges')) {
                    $table->dropColumn('status_badges');
                }
                if (Schema::hasColumn('products', 'last_activity_at')) {
                    $table->dropColumn('last_activity_at');
                }
            });
        }
    }
};
