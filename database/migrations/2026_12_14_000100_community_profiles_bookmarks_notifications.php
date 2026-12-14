<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Private bookmarks (visible to their owner only). The unique key is the source of truth for idempotency.
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'product_id']);
            $table->index('product_id');
            $table->index(['user_id', 'created_at']);
        });

        // Per user and notification type: may we also send an email? (The in-app notification is always created.)
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->boolean('email')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'type']);
        });

        // Dedupe keys: at most one notification per (user, type, subject). Claimed with INSERT ... ON CONFLICT DO NOTHING.
        Schema::create('notification_dedupes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('subject', 120);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'type', 'subject']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->string('display_name', 60)->nullable();
            $table->string('website', 255)->nullable();
        });

        // Deleting an account anonymises its reviews (user_id becomes null) instead of deleting them.
        DB::statement('alter table reviews alter column user_id drop not null');
        DB::statement('alter table reviews drop constraint reviews_user_id_foreign');
        DB::statement('alter table reviews add constraint reviews_user_id_foreign foreign key (user_id) references users (id) on delete set null');

        // Every account gets a public username (the /u/{username} route), including accounts created before profiles existed.
        $taken = DB::table('profiles')->pluck('username')->flip()->all();
        DB::table('users')->whereNotIn('id', DB::table('profiles')->select('user_id'))->orderBy('id')->each(function ($user) use (&$taken) {
            $base = Str::of((string) $user->name)->slug('_')->limit(24, '')->toString() ?: 'user';
            do {
                $candidate = $base.'_'.Str::lower(Str::random(5));
            } while (isset($taken[$candidate]));
            $taken[$candidate] = true;
            DB::table('profiles')->insert(['user_id' => $user->id, 'username' => $candidate, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        DB::statement('delete from reviews where user_id is null');
        DB::statement('alter table reviews drop constraint reviews_user_id_foreign');
        DB::statement('alter table reviews add constraint reviews_user_id_foreign foreign key (user_id) references users (id) on delete cascade');
        DB::statement('alter table reviews alter column user_id set not null');

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'website']);
        });
        Schema::dropIfExists('notification_dedupes');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('bookmarks');
    }
};
