<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\SlugRetry;
use App\Domain\Extraction\Exceptions\InvalidAiOutputException;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ready -> submitted: turns the (edited) draft into a PENDING product for the moderation queue.
 *
 * The submitter is recorded as products.submitted_by; products.owner_id (the verified owner) stays null until a claim.
 * Everything runs in one transaction under a row lock on the submission, so it is idempotent: a second call (double
 * click, retry after a lost response) finds the submission already submitted and returns the SAME product.
 * The website must still be free at this moment (a race may have listed it since the extraction): else DuplicateListing.
 * Text is pushed through ListingSchema again (the same sanitizer as AI output); the website URL is never taken from
 * the edit, it is the submission's normalized URL.
 *
 * @param  array<string, mixed>  $edited  validated ListingEditRequest data
 *
 * @throws ValidationException not ready, or invalid text
 * @throws DuplicateListing
 */
class SubmitForReview
{
    public function __construct(
        private readonly ListingSchema $schema,
        private readonly DuplicateDetector $duplicates,
        private readonly UrlNormalizer $normalizer,
    ) {}

    public function handle(Submission $submission, array $edited): Product
    {
        return DB::transaction(function () use ($submission, $edited) {
            $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);

            // Re-editing an already submitted, approved, or rejected submission updates the linked product in place
            // and places it back in the moderation queue for re-approval.
            if ($locked->product_id !== null && in_array($locked->status, [SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true)) {
                $listing = $this->clean($edited, $locked);
                $product = Product::withTrashed()->lockForUpdate()->findOrFail($locked->product_id);
                if ($product->trashed()) {
                    $product->restore();
                }

                $cleanList = static fn (array $items, int $max, int $maxLen): array => array_slice(
                    array_values(array_unique(array_filter(array_map(
                        static fn ($v) => Str::limit(trim(strip_tags((string) $v)), $maxLen, ''),
                        $items
                    )))),
                    0,
                    $max
                );

                $product->forceFill([
                    'name' => $listing['name'],
                    'tagline' => $listing['tagline'],
                    'description' => $listing['description'],
                    'pricing_model' => PricingModel::from($listing['pricing_model'])->value,
                    'starting_price' => trim(strip_tags((string) ($edited['starting_price'] ?? ''))) ?: null,
                    'affiliate_commission' => trim(strip_tags((string) ($edited['affiliate_commission'] ?? ''))) ?: null,
                    'promo_code' => trim(strip_tags((string) ($edited['promo_code'] ?? ''))) ?: null,
                    'promo_description' => \App\Domain\Catalog\Support\DealDescription::normalize($edited['promo_description'] ?? '') ?: null,
                    'founders' => $cleanList((array) ($edited['founders'] ?? []), 10, 80),
                    'tech_stack' => $cleanList((array) ($edited['tech_stack'] ?? []), 20, 50),
                    'indie_tags' => $cleanList((array) ($edited['indie_tags'] ?? []), 10, 40),
                    'alternatives_to' => ! empty($edited['is_unique']) ? [] : $cleanList((array) ($edited['alternatives_to'] ?? []), 3, 60),
                    'is_unique' => ! empty($edited['is_unique']),
                    'status_badges' => \App\Domain\Catalog\Support\FounderBadges::normalize((array) ($edited['status_badges'] ?? [])),
                    'status' => ProductStatus::Pending,
                ])->save();

                $product->syncCategories($listing['categories']);
                $product->syncTags($this->tagIds($listing['tags']));
                $product->features()->delete();
                foreach (array_values($listing['features']) as $i => $title) {
                    ProductFeature::create(['product_id' => $product->id, 'title' => $title, 'description' => null, 'sort_order' => $i]);
                }
                $product->links()->delete();
                foreach ($listing['links'] as $link) {
                    $product->links()->create(['label' => $link['label'], 'url' => $link['url'], 'type' => null]);
                }

                if (($edited['launch_mode'] ?? 'existing') === 'scheduled' && ! empty($edited['launch_date'])) {
                    $date = \Illuminate\Support\Carbon::parse((string) $edited['launch_date'], (string) config('launch.timezone', 'UTC'))->startOfDay();
                    \App\Domain\Launch\Models\Launch::updateOrCreate(
                        ['product_id' => $product->id, 'status' => \App\Domain\Launch\Enums\LaunchStatus::PendingApproval->value],
                        [
                            'created_by' => $locked->user_id,
                            'slug' => Str::limit($product->slug, 80, '').'-'.$date->format('Ymd').'-'.Str::lower(Str::random(4)),
                            'tagline' => $product->tagline,
                            'description' => $product->description,
                            'launch_date' => $date->toDateString(),
                            'scheduled_at' => $date->utc(),
                            'ends_at' => $date->copy()->endOfDay()->utc(),
                        ],
                    );
                }

                $locked->forceFill([
                    'status' => SubmissionStatus::Submitted,
                    'submitted_at' => now(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'rejection_reason' => null,
                ])->save();

                \App\Domain\Catalog\Services\HomeFeed::forget();
                AuditLog::record($locked->user, 'submission.resubmitted', $product, ['submission_id' => $locked->id, 'slug' => $product->slug]);

                return $product;
            }
            if ($locked->status !== SubmissionStatus::Ready) {
                throw ValidationException::withMessages(['submission' => 'This submission is not ready to be submitted.']);
            }

            try {
                $normalized = $this->normalizer->normalize($locked->normalized_url);
            } catch (UnsafeUrlException $e) {
                throw ValidationException::withMessages(['submission' => $e->publicMessage()]);
            }
            // Serialize same-host submissions across users: the lock is held until this transaction commits, so a
            // concurrent submitter's duplicate check below runs after our product exists.
            \App\Domain\Submission\HostLock::acquire($this->duplicates->hostKey($normalized->host) ?? $normalized->canonical);
            if ($existing = $this->duplicates->find($normalized)) {
                throw new DuplicateListing($existing);
            }

            $listing = $this->clean($edited, $locked);
            $result = ExtractionResult::query()->where('submission_id', $locked->id)->first();
            $type = $this->productType((string) ($result?->data['listing']['product_type'] ?? 'other'));

            $cleanList = static fn (array $items, int $max, int $maxLen): array => array_slice(
                array_values(array_unique(array_filter(array_map(
                    static fn ($v) => Str::limit(trim(strip_tags((string) $v)), $maxLen, ''),
                    $items
                )))),
                0,
                $max
            );
            $founders = $cleanList((array) ($edited['founders'] ?? []), 10, 80);
            $techStack = $cleanList((array) ($edited['tech_stack'] ?? []), 20, 50);
            $indieTags = $cleanList((array) ($edited['indie_tags'] ?? []), 10, 40);
            $isUnique = ! empty($edited['is_unique']);
            $alternativesTo = $isUnique ? [] : $cleanList((array) ($edited['alternatives_to'] ?? []), 3, 60);
            $startingPrice = trim(strip_tags((string) ($edited['starting_price'] ?? ''))) ?: null;
            $affiliateCommission = trim(strip_tags((string) ($edited['affiliate_commission'] ?? ''))) ?: null;
            $promoCode = trim(strip_tags((string) ($edited['promo_code'] ?? ''))) ?: null;
            $promoDescription = \App\Domain\Catalog\Support\DealDescription::normalize($edited['promo_description'] ?? '') ?: null;
            $statusBadges = \App\Domain\Catalog\Support\FounderBadges::normalize((array) ($edited['status_badges'] ?? []));

            $product = SlugRetry::run(fn () => DB::transaction(function () use ($locked, $listing, $normalized, $type, $founders, $techStack, $indieTags, $alternativesTo, $isUnique, $startingPrice, $affiliateCommission, $promoCode, $promoDescription, $statusBadges) {
                return Product::create([
                    'name' => $listing['name'],
                    'slug' => null, // regenerated on every attempt by HasUniqueSlug
                    'tagline' => $listing['tagline'],
                    'description' => $listing['description'],
                    'website_url' => $normalized->canonical,
                    'pricing_model' => PricingModel::from($listing['pricing_model'])->value,
                    'starting_price' => $startingPrice,
                    'affiliate_commission' => $affiliateCommission,
                    'promo_code' => $promoCode,
                    'promo_description' => $promoDescription,
                    'product_type' => $type,
                    'founders' => $founders,
                    'tech_stack' => $techStack,
                    'indie_tags' => $indieTags,
                    'alternatives_to' => $alternativesTo,
                    'is_unique' => $isUnique,
                    'status_badges' => $statusBadges,
                    'status' => ProductStatus::Pending,
                    'submitted_by' => $locked->user_id,
                ]);
            }));

            $product->syncCategories($listing['categories']);
            $product->syncTags($this->tagIds($listing['tags']));
            foreach (array_values($listing['features']) as $i => $title) {
                ProductFeature::create(['product_id' => $product->id, 'title' => $title, 'description' => null, 'sort_order' => $i]);
            }
            foreach ($listing['links'] as $link) {
                $product->links()->create(['label' => $link['label'], 'url' => $link['url'], 'type' => null]);
            }

            if (($edited['launch_mode'] ?? 'existing') === 'scheduled' && ! empty($edited['launch_date'])) {
                $date = \Illuminate\Support\Carbon::parse((string) $edited['launch_date'], (string) config('launch.timezone', 'UTC'))->startOfDay();
                \App\Domain\Launch\Models\Launch::create([
                    'product_id' => $product->id,
                    'created_by' => $locked->user_id,
                    'slug' => Str::limit($product->slug, 80, '').'-'.$date->format('Ymd').'-'.Str::lower(Str::random(4)),
                    'status' => \App\Domain\Launch\Enums\LaunchStatus::PendingApproval,
                    'tagline' => $product->tagline,
                    'description' => $product->description,
                    'launch_date' => $date->toDateString(),
                    'scheduled_at' => $date->utc(),
                    'ends_at' => $date->copy()->endOfDay()->utc(),
                ]);
            }

            $locked->forceFill(['status' => SubmissionStatus::Submitted, 'product_id' => $product->id, 'submitted_at' => now()])->save();
            AuditLog::record($locked->user, 'submission.submitted', $product, ['submission_id' => $locked->id, 'slug' => $product->slug]);

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $edited
     * @return array{name: string, tagline: ?string, description: ?string, tags: list<string>, features: list<string>, categories: list<int>, pricing_model: string, links: list<array{label: string, url: string}>}
     */
    private function clean(array $edited, Submission $submission): array
    {
        try {
            // pricing evidence = true: the submitter is allowed to state the pricing model themselves.
            $data = $this->schema->validate([
                'name' => $edited['name'] ?? null,
                'tagline' => $edited['tagline'] ?? null,
                'long_description' => $edited['description'] ?? null,
                'tags' => array_values((array) ($edited['tags'] ?? [])),
                'features' => array_values((array) ($edited['features'] ?? [])),
                'pricing_model' => $edited['pricing_model'] ?? 'unknown',
            ], hasPricingEvidence: true);
        } catch (InvalidAiOutputException $e) {
            preg_match('/"(\w+)"/', $e->getMessage(), $m);
            $field = ['long_description' => 'description'][$m[1] ?? ''] ?? ($m[1] ?? 'name');
            throw ValidationException::withMessages([$field => 'That value is too long or not allowed.']);
        }

        $links = [];
        foreach ((array) ($edited['links'] ?? []) as $l) {
            $label = trim(strip_tags((string) ($l['label'] ?? '')));
            $url = trim((string) ($l['url'] ?? ''));
            if ($label !== '' && $url !== '') {
                $links[] = ['label' => mb_substr($label, 0, ListingSchema::LINK_LABEL_MAX), 'url' => $url];
            }
        }

        return [
            'name' => $data->name,
            'tagline' => $data->tagline,
            'description' => $data->longDescription,
            'tags' => $data->tags,
            'features' => $data->features,
            'categories' => array_values(array_unique(array_map('intval', (array) ($edited['categories'] ?? [])))),
            'pricing_model' => $data->pricingModel,
            'links' => $links,
        ];
    }

    private function productType(string $type): string
    {
        return ProductType::tryFrom($type)?->value ?? ProductType::Other->value;
    }

    /**
     * Tags are slug-safe and lowercase (1-30 chars); anything that slugifies to nothing is dropped. Existing tags are
     * reused by slug; moderators can merge near-duplicates later.
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    private function tagIds(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $slug = trim(Str::limit(Str::slug($name), 30, ''), '-');
            if ($slug === '') {
                continue;
            }
            $tag = Tag::query()->where('slug', $slug)->first();
            if ($tag === null) {
                try {
                    $tag = DB::transaction(fn () => Tag::create(['name' => $name, 'slug' => $slug]));
                } catch (UniqueConstraintViolationException) {
                    $tag = Tag::query()->where('slug', $slug)->firstOrFail(); // lost a race with another submitter
                }
            }
            $ids[$tag->id] = $tag->id;
        }

        return array_values($ids);
    }
}
