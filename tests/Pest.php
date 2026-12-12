<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(RoleSeeder::class))
    ->in('Feature');

// Security unit tests need the container (config(), logging) but no database.
pest()->extend(TestCase::class)->in('Unit/Security');
pest()->extend(TestCase::class)->in('Unit/Extraction');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** A verified user holding the given role slug. */
function roleUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A submission in the given status (default: ready) with the extraction result the pipeline would have stored.
 * Pass `listing`, `assets`, `categories`, `flags` to override parts of it.
 *
 * @param  array<string, mixed>  $over
 */
function readySubmission(?User $user = null, array $over = []): \App\Domain\Submission\Models\Submission
{
    $user ??= roleUser('user');
    $status = $over['status'] ?? \App\Domain\Submission\Enums\SubmissionStatus::Ready;
    $domain = $over['domain'] ?? 'acme-notes-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)).'.com';

    $submission = \App\Domain\Submission\Models\Submission::create([
        'user_id' => $user->id,
        'submitted_url' => 'https://'.$domain,
        'normalized_url' => 'https://'.$domain.'/',
        'domain' => $domain,
        'status' => $status,
        'failure_reason' => $over['failure_reason'] ?? null,
        'attempts' => 1,
    ]);

    $stage = $over['stage'] ?? match ($status->value) {
        'ready', 'submitted', 'approved', 'rejected' => 'done',
        'failed' => 'failed',
        default => 'queued',
    };
    $submission->extractionJobs()->create([
        'stage' => $stage, 'status' => $over['job_status'] ?? ($status->value === 'failed' ? 'failed' : 'completed'), 'attempts' => 1,
        'error_code' => $over['failure_reason'] ?? null, 'error_message' => $over['error_message'] ?? null,
        'failed_stage' => $over['failed_stage'] ?? null,
        'ai_tokens_in' => 1234, 'ai_tokens_out' => 321, 'ai_cost_micros' => 987,
    ]);

    if (($over['result'] ?? true) !== false && in_array($status->value, ['ready', 'submitted', 'approved', 'rejected', 'cancelled'], true)) {
        $listing = array_merge([
            'name' => 'Acme Notes', 'tagline' => 'Notes for teams', 'short_description' => 'A fast note app.',
            'long_description' => "Line one.\n\nLine two <b>not html</b>.", 'primary_category' => null, 'secondary_categories' => [],
            'tags' => ['notes', 'teams'], 'features' => ['Realtime sync', 'Markdown'], 'target_audience' => [], 'use_cases' => [],
            'product_type' => 'saas', 'pricing_model' => 'freemium', 'seo_title' => null, 'seo_description' => null, 'alternatives_search_terms' => [],
        ], $over['listing'] ?? []);
        $result = \App\Domain\Extraction\Models\ExtractionResult::create([
            'submission_id' => $submission->id,
            'data' => [
                'listing' => $listing,
                'metadata' => ['name' => 'Acme Notes', 'social_links' => [['platform' => 'github', 'url' => 'https://github.com/acme']]],
                'categories' => $over['categories'] ?? ['primary_slug' => null, 'secondary_slugs' => [], 'unmatched' => []],
                'moderation_flags' => $over['flags'] ?? [],
                'pricing_evidence' => ['Free plan available.'],
            ],
            'confidence' => $over['confidence'] ?? ['name' => ['source' => 'json_ld', 'confidence' => 0.9], 'description' => ['source' => 'meta', 'confidence' => 0.3]],
            'assets' => $over['assets'] ?? ['screenshots' => [], 'images' => [], 'chosen_logo' => null, 'skipped' => []],
            'fetched_final_url' => 'https://'.$domain.'/',
        ]);
        $result->sources()->create(['field' => 'name', 'source' => 'json_ld', 'confidence' => 0.9, 'value_excerpt' => 'Acme Notes']);
    }

    return $submission->fresh();
}
