<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Schedules a product launch for a verified product owner on a published product.
 * Enforces launch-timezone date >= today and one live launch per product per calendar day.
 */
final class ScheduleLaunch
{
    /**
     * @param  array{launch_date: string, tagline?: ?string, description?: ?string, save_as_draft?: bool}  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $owner, Product $product, array $data): Launch
    {
        // Same rule as the `verified` middleware, for callers that do not come through a route.
        if (! $owner->hasVerifiedEmail() && app(Settings::class)->get('require_email_verification', true)) {
            throw new AuthorizationException('Verify your email address before scheduling a launch.');
        }

        $isAdmin = $owner->hasAnyRole(['admin', 'super_admin']);
        $ownsOrSubmitted = $product->owner_id === $owner->id || $product->submitted_by === $owner->id;

        if (! $isAdmin && ! $ownsOrSubmitted) {
            throw new AuthorizationException('Only the product owner or submitter can schedule a launch.');
        }

        if ($product->status !== ProductStatus::Published) {
            throw ValidationException::withMessages([
                'product_id' => 'Only published products can be scheduled for launch.',
            ]);
        }

        $launchDate = self::parseAndValidateDate((string) ($data['launch_date'] ?? ''));

        $tagline = trim((string) ($data['tagline'] ?? $product->tagline ?? ''));
        if ($tagline === '') {
            throw ValidationException::withMessages([
                'tagline' => 'Please enter a launch tagline.',
            ]);
        }
        $maxTagline = (int) config('launch.tagline_max', 160);
        if (mb_strlen($tagline) > $maxTagline) {
            throw ValidationException::withMessages([
                'tagline' => "The tagline may not be greater than {$maxTagline} characters.",
            ]);
        }

        $description = isset($data['description']) ? trim((string) $data['description']) : null;
        if ($description === '') {
            $description = null;
        }
        $maxDescription = (int) config('launch.description_max', 5000);
        if ($description !== null && mb_strlen($description) > $maxDescription) {
            throw ValidationException::withMessages([
                'description' => "The description may not be greater than {$maxDescription} characters.",
            ]);
        }

        [$scheduledAt, $endsAt] = LaunchSettings::boundsForDateTime(
            $launchDate,
            isset($data['launch_time']) ? (string) $data['launch_time'] : null,
        );

        $nowUtc = CarbonImmutable::now()->utc();
        $status = ! empty($data['save_as_draft'])
            ? LaunchStatus::Draft
            : (LaunchSettings::requireApproval()
                ? LaunchStatus::PendingApproval
                : ($scheduledAt->lte($nowUtc) ? LaunchStatus::Live : LaunchStatus::Scheduled));

        try {
            return DB::transaction(function () use ($owner, $product, $launchDate, $tagline, $description, $scheduledAt, $endsAt, $status, $nowUtc) {
                $exists = Launch::query()
                    ->where('product_id', $product->id)
                    ->whereDate('launch_date', $launchDate)
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        'launch_date' => 'This product already has a launch scheduled for that date.',
                    ]);
                }

                return Launch::query()->create([
                    'product_id' => $product->id,
                    'created_by' => $owner->id,
                    'slug' => self::uniqueSlug($product->slug, $launchDate),
                    'status' => $status,
                    'tagline' => $tagline,
                    'description' => $description,
                    'launch_date' => $launchDate,
                    'scheduled_at' => $scheduledAt,
                    'activated_at' => $status === LaunchStatus::Live ? $nowUtc : null,
                    'ends_at' => $endsAt,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'launch_date' => 'This product already has a launch scheduled for that date.',
            ]);
        }
    }

    public static function parseAndValidateDate(string $raw): string
    {
        $raw = trim($raw);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            throw ValidationException::withMessages([
                'launch_date' => 'Launch date must be in YYYY-MM-DD format.',
            ]);
        }

        $tz = LaunchSettings::timezone();
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $raw, $tz);
        if ($parsed === false || $parsed->toDateString() !== $raw) {
            throw ValidationException::withMessages([
                'launch_date' => 'Launch date is not a valid calendar date.',
            ]);
        }

        if ($parsed->lt(LaunchSettings::today())) {
            throw ValidationException::withMessages([
                'launch_date' => 'Launch date must be today or in the future ('.$tz.').',
            ]);
        }

        return $raw;
    }

    private static function uniqueSlug(string $productSlug, string $launchDate): string
    {
        $base = Str::limit($productSlug, 100, '').'-'.$launchDate;
        $candidate = $base;
        while (Launch::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.Str::lower(Str::random(4));
        }

        return $candidate;
    }
}
