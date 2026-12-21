<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** AI blog automation (docs/BLOG_AUTOMATION.md). blog_posts is extended, not replaced. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('slug', 100)->unique();
            $table->string('description', 320)->nullable();
            $table->timestamps();
        });

        Schema::create('blog_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 80)->unique();
            $table->timestamps();
        });

        Schema::create('blog_post_tags', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('blog_tag_id')->constrained('blog_tags')->cascadeOnDelete();
            $table->primary(['blog_post_id', 'blog_tag_id']);
            $table->index('blog_tag_id');
        });

        // One row (the unique `singleton`), locked FOR UPDATE to serialise "may another article start?" and budget checks.
        Schema::create('blog_automation_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('singleton')->default(true)->unique();
            $table->boolean('enabled')->default(false);
            $table->string('mode', 20)->default('manual'); // manual | immediate | scheduled
            $table->string('provider', 20)->default('openai');
            $table->string('model', 100)->nullable();
            $table->unsignedBigInteger('custom_input_price')->nullable();  // micro-dollars per 1M tokens, for unlisted models
            $table->unsignedBigInteger('custom_output_price')->nullable();
            $table->string('image_provider', 20)->default('none'); // none | openai | gemini
            $table->string('image_model', 100)->nullable();
            $table->text('niche')->nullable();
            $table->text('audience')->nullable();
            $table->string('writing_style', 500)->nullable();
            $table->text('brand_voice')->nullable();
            $table->string('language', 40)->default('English');
            $table->unsignedSmallInteger('min_words')->default(1500);
            $table->unsignedSmallInteger('max_words')->default(2000);
            $table->json('target_keywords')->nullable();
            $table->json('categories')->nullable();
            $table->json('topics_to_avoid')->nullable();
            $table->boolean('seo_enabled')->default(true);
            $table->unsignedSmallInteger('articles_per_period')->default(1);
            $table->string('period', 10)->default('day'); // day | week
            $table->json('week_days')->nullable();        // ISO 1..7, for period=week
            $table->string('generation_time', 5)->default('02:00');
            $table->json('publish_times')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedBigInteger('monthly_budget_micros')->nullable();
            $table->unsignedSmallInteger('daily_article_limit')->default(5);
            $table->unsignedSmallInteger('monthly_article_limit')->default(100);
            $table->unsignedSmallInteger('max_concurrent')->default(1);
            $table->boolean('catch_up_enabled')->default(true);
            $table->unsignedSmallInteger('catch_up_max_age_hours')->default(24);
            $table->unsignedSmallInteger('catch_up_max_articles')->default(2);
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('last_tick_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_discovery_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('blog_topics', function (Blueprint $table) {
            $table->id();
            $table->string('title', 240);
            $table->string('fingerprint', 40)->unique(); // hash of the significant words: the same topic cannot be stored twice
            $table->string('primary_keyword', 120)->nullable();
            $table->json('secondary_keywords')->nullable();
            $table->string('format', 20)->default('guide');
            $table->string('category', 80)->nullable();
            $table->text('angle')->nullable();
            $table->string('source', 20)->default('manual'); // manual | keyword | ai
            $table->string('status', 20)->default('backlog'); // backlog | in_use | used | rejected | duplicate
            $table->unsignedTinyInteger('relevance')->default(50);
            $table->unsignedSmallInteger('priority')->default(50);
            // Only ever typed in by an admin from their own keyword tool; the AI never fills these.
            $table->unsignedInteger('search_volume')->nullable();
            $table->unsignedTinyInteger('keyword_difficulty')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        // One row per article the calendar knows about: planned slots, manual and bulk requests, and their outcome.
        Schema::create('blog_generation_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('slot_key', 80)->unique(); // auto:2026-12-21:1 - a slot can only ever be created once
            $table->string('origin', 10)->default('auto'); // auto | manual | bulk
            $table->string('status', 20)->default('planned');
            $table->foreignId('blog_topic_id')->nullable()->unique()->constrained('blog_topics')->nullOnDelete();
            $table->timestamp('generate_at');
            $table->timestamp('publish_at')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->json('options')->nullable();
            $table->boolean('is_customized')->default(false); // edited by an admin: settings changes leave it alone
            $table->boolean('is_catch_up')->default(false);
            $table->timestamp('due_seen_at')->nullable();
            $table->unsignedSmallInteger('runs_count')->default(0);
            $table->string('error_code', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->boolean('error_retryable')->default(false);
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'generate_at']);
            $table->index('publish_at');
        });

        Schema::table('blog_posts', function (Blueprint $table) {
            $table->foreignId('blog_category_id')->nullable()->constrained('blog_categories')->nullOnDelete();
            // At most one article per calendar entry, whatever happens to the queue.
            $table->foreignId('generation_schedule_id')->nullable()->unique()->constrained('blog_generation_schedules')->nullOnDelete();
            $table->string('cover_image_alt', 200)->nullable();
            $table->json('validation')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['status', 'published_at']);
        });

        // Every attempt, with a checkpoint (`state`) so a retry continues instead of paying for the same text again.
        Schema::create('blog_generation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12)->default('article'); // article | discovery | section
            $table->foreignId('blog_generation_schedule_id')->nullable()->constrained('blog_generation_schedules')->cascadeOnDelete();
            $table->foreignId('blog_post_id')->nullable()->constrained('blog_posts')->nullOnDelete();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('status', 12)->default('queued'); // queued | running | succeeded | failed | cancelled
            $table->string('stage', 12)->default('generate');
            $table->string('provider', 20)->nullable();
            $table->string('model', 100)->nullable();
            $table->json('state')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedSmallInteger('job_attempts')->default(0);
            $table->unsignedSmallInteger('recoveries')->default(0);
            $table->string('error_code', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'heartbeat_at']);
            $table->index(['kind', 'created_at']);
        });
        // The database itself refuses a second active run for one article, and two topic discoveries at once.
        DB::statement("create unique index blog_runs_one_active_per_schedule on blog_generation_runs (blog_generation_schedule_id) where status in ('queued', 'running') and blog_generation_schedule_id is not null");
        DB::statement("create unique index blog_runs_one_active_discovery on blog_generation_runs (kind) where status in ('queued', 'running') and kind = 'discovery'");
        DB::statement("create unique index blog_runs_one_active_section on blog_generation_runs (blog_post_id) where status in ('queued', 'running') and kind = 'section'");

        Schema::create('blog_generation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_generation_run_id')->nullable()->constrained('blog_generation_runs')->cascadeOnDelete();
            $table->foreignId('blog_generation_schedule_id')->nullable()->constrained('blog_generation_schedules')->cascadeOnDelete();
            $table->string('level', 10)->default('info');
            $table->string('event', 40);
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['blog_generation_run_id', 'id']);
            $table->index('created_at');
        });

        // Money ledger. A call is reserved at its maximum price first, then settled at the real one.
        Schema::create('blog_ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_generation_run_id')->nullable()->constrained('blog_generation_runs')->nullOnDelete();
            $table->foreignId('blog_post_id')->nullable()->constrained('blog_posts')->nullOnDelete();
            $table->char('month', 7); // YYYY-MM in the automation timezone
            $table->string('provider', 20);
            $table->string('model', 100);
            $table->string('operation', 30);
            $table->string('status', 10)->default('reserved'); // reserved | settled | released | unknown
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedSmallInteger('images')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->boolean('price_known')->default(true);
            $table->timestamps();
            $table->index(['month', 'status']);
        });

        Schema::create('blog_post_daily_views', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->primary(['blog_post_id', 'date']);
            $table->index('date');
        });

        $this->backfillTaxonomy();
        $this->importOldAutoBlogSettings();
    }

    /** Existing posts keep their category text and tag list; both now also exist as records. */
    private function backfillTaxonomy(): void
    {
        $now = now();
        $lookup = function (string $table, string $name, int $max) use ($now): ?int {
            $name = trim(Str::limit(trim($name), $max, ''));
            if ($name === '') {
                return null;
            }
            $slug = Str::slug($name) ?: substr(md5($name), 0, 10);
            $row = DB::table($table)->where('slug', $slug)->first();

            return $row->id ?? DB::table($table)->insertGetId(['name' => $name, 'slug' => $slug, 'created_at' => $now, 'updated_at' => $now]);
        };

        foreach (DB::table('blog_posts')->orderBy('id')->get(['id', 'category', 'tags']) as $post) {
            $category = $lookup('blog_categories', (string) $post->category, 80);
            if ($category !== null) {
                DB::table('blog_posts')->where('id', $post->id)->update(['blog_category_id' => $category]);
            }
            foreach ((array) json_decode((string) $post->tags, true) as $tag) {
                $id = is_string($tag) ? $lookup('blog_tags', $tag, 60) : null;
                if ($id !== null) {
                    DB::table('blog_post_tags')->insertOrIgnore(['blog_post_id' => $post->id, 'blog_tag_id' => $id]);
                }
            }
        }
    }

    /**
     * The previous auto-blog kept its options in platform_settings. Its style and topic list carry over; automation
     * itself starts switched off, because the new engine spends money and needs a budget and a key first.
     */
    private function importOldAutoBlogSettings(): void
    {
        $old = DB::table('platform_settings')->where('key', 'like', 'autoblog_%')->where('is_secret', false)->pluck('value', 'key')
            ->map(fn ($v) => json_decode((string) $v, true));
        $now = now();

        DB::table('blog_automation_settings')->insert([
            'singleton' => true,
            'writing_style' => is_string($old['autoblog_tone'] ?? null) ? Str::limit($old['autoblog_tone'], 500, '') : 'Clear, practical and direct',
            'publish_times' => json_encode(['09:00']),
            'week_days' => json_encode([1, 3, 5]),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach (preg_split('/\r?\n/', (string) ($old['autoblog_topics'] ?? '')) ?: [] as $line) {
            $title = Str::limit(trim($line), 240, '');
            if ($title !== '') {
                DB::table('blog_topics')->insertOrIgnore([
                    'title' => $title, 'fingerprint' => \App\Domain\Content\Automation\TextSimilarity::fingerprint($title),
                    'source' => 'manual', 'priority' => 80, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_daily_views');
        Schema::dropIfExists('blog_ai_usage');
        Schema::dropIfExists('blog_generation_logs');
        Schema::dropIfExists('blog_generation_runs');
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropIndex(['status', 'published_at']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('generation_schedule_id');
            $table->dropConstrainedForeignId('blog_category_id');
            $table->dropColumn(['cover_image_alt', 'validation', 'approved_at']);
        });
        Schema::dropIfExists('blog_generation_schedules');
        Schema::dropIfExists('blog_topics');
        Schema::dropIfExists('blog_automation_settings');
        Schema::dropIfExists('blog_post_tags');
        Schema::dropIfExists('blog_tags');
        Schema::dropIfExists('blog_categories');
    }
};
