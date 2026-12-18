<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates editable CMS pages for /about, /privacy and /terms, pre-filled with the text the built-in pages showed,
 * so admins can edit them in Admin → Pages. A page that already exists for a slug (even a trashed one) is left alone.
 * show_in_footer is off: the footer links to these URLs already and is edited in Admin → Footer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        $siteName = 'NewMicroSaaS';
        try {
            $raw = DB::table('platform_settings')->where('key', 'app_name')->value('value');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_string($decoded) && trim($decoded) !== '') {
                $siteName = trim($decoded);
            }
        } catch (\Throwable) {
            // Settings table missing: keep the default name.
        }

        $now = now();
        foreach ($this->pages($siteName) as $slug => [$title, $group, $description, $content]) {
            if (DB::table('pages')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('pages')->insert([
                'title' => $title,
                'slug' => $slug,
                'excerpt' => null,
                'content' => $content,
                'status' => 'published',
                'published_at' => $now,
                'meta_title' => $title,
                'meta_description' => $description,
                'noindex' => false,
                'show_in_nav' => false,
                'show_in_footer' => false,
                'footer_group' => $group,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        try {
            \Illuminate\Support\Facades\Cache::forget('cms:footer_pages:v1');
            \Illuminate\Support\Facades\Cache::forget('cms:nav_pages:v1');
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        // Pages may have been edited by admins since: never delete them on rollback.
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    private function pages(string $site): array
    {
        return [
            'about' => [
                "About {$site}",
                'Company',
                "{$site} is a curated discovery, launch and comparison platform for AI and SaaS products.",
                <<<MD
{$site} is a curated discovery, launch, and comparison platform for AI and SaaS products. Every listing is extracted securely, reviewed by moderators, and ranked transparently using community votes and Bayesian-weighted ratings.

Makers can verify domain ownership to respond to community reviews, schedule daily launches, publish product updates, and view privacy-preserving product analytics without third-party tracking scripts.

[Browse products](/products) · [Submit a product](/submit)
MD,
            ],
            'privacy' => [
                'Privacy Policy',
                'Legal',
                "How {$site} collects, uses and protects your information.",
                <<<'MD'
We collect only the information required to operate your account, verify product ownership, and prevent abuse. Your email address and account name are never shown publicly.

Product page views and outbound clicks are measured using daily-rotating cryptographic hashes — raw IP addresses and personal identifiers are never stored in analytics tables, and raw events are pruned automatically according to the platform retention policy.

You may set your profile to private at any time in Dashboard Settings, manage notification emails per category, or delete your account permanently (which anonymizes your published reviews and removes your profile, bookmarks, votes, and notifications).
MD,
            ],
            'terms' => [
                'Terms of Service',
                'Legal',
                "The rules for submitting, reviewing and voting on {$site}.",
                <<<MD
By submitting products, posting reviews, voting, or participating in launches on {$site}, you agree to provide accurate information and respect community guidelines.

Product owners may not review their own products or manipulate rankings via automated or coordinated voting. Flagged votes may be excluded from daily launch rankings and trending scores.

Moderators reserve the right to reject submissions, hide abusive reviews or comments, and enforce listing accuracy. Sponsored placements are always clearly labeled and kept separate from organic rankings.
MD,
            ],
        ];
    }
};
