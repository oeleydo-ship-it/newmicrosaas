<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            Schema::create('pages', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200);
                $table->string('slug', 160)->unique();
                $table->text('excerpt')->nullable();
                $table->longText('content');
                $table->string('status', 20)->default('draft')->index(); // draft | published
                $table->timestamp('published_at')->nullable()->index();

                // SEO fields
                $table->string('meta_title', 160)->nullable();
                $table->string('meta_description', 320)->nullable();
                $table->string('meta_keywords', 320)->nullable();
                $table->string('canonical_url', 500)->nullable();
                $table->string('og_image_url', 500)->nullable();
                $table->boolean('noindex')->default(false);

                // Navigation & footer placement
                $table->boolean('show_in_nav')->default(false)->index();
                $table->boolean('show_in_footer')->default(true)->index();
                $table->string('footer_group', 40)->default('Company');
                $table->integer('sort_order')->default(0);

                $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('blog_posts')) {
            Schema::create('blog_posts', function (Blueprint $table) {
                $table->id();
                $table->string('title', 240);
                $table->string('slug', 180)->unique();
                $table->text('excerpt')->nullable();
                $table->longText('content');
                $table->string('cover_image_url', 500)->nullable();
                $table->string('category', 80)->nullable()->index();
                $table->json('tags')->nullable();
                $table->string('status', 20)->default('draft')->index(); // draft | scheduled | published
                $table->boolean('is_featured')->default(false)->index();
                $table->boolean('is_ai_generated')->default(false);
                $table->unsignedSmallInteger('reading_time_minutes')->default(3);
                $table->unsignedBigInteger('views_count')->default(0);
                $table->timestamp('published_at')->nullable()->index();

                // SEO fields
                $table->string('meta_title', 160)->nullable();
                $table->string('meta_description', 320)->nullable();
                $table->string('focus_keyword', 120)->nullable();
                $table->json('secondary_keywords')->nullable();
                $table->string('canonical_url', 500)->nullable();
                $table->string('og_image_url', 500)->nullable();
                $table->boolean('noindex')->default(false);
                $table->unsignedTinyInteger('seo_score')->default(0);
                $table->json('faq_schema')->nullable();

                $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('pages');
    }
};
