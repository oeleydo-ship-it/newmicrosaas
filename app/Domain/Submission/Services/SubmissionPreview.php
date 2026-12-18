<?php

namespace App\Domain\Submission\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Submission\Models\Submission;

/**
 * Builds the props of the editable preview: the draft the pipeline produced (already ListingSchema-validated), where
 * each field came from (source badges + confidence), and the flags a moderator also sees. Everything here is data for
 * React to render as TEXT; nothing is HTML.
 */
class SubmissionPreview
{
    /** Below this a metadata-derived field is flagged as low confidence. */
    public const LOW_CONFIDENCE = 0.5;

    /** @return array<string, mixed> */
    public static function draft(?ExtractionResult $result): array
    {
        $data = (array) ($result?->data ?? []);
        $listing = (array) ($data['listing'] ?? []);
        $mapping = (array) ($data['categories'] ?? []);

        $slugs = array_values(array_filter([$mapping['primary_slug'] ?? null, ...(array) ($mapping['secondary_slugs'] ?? [])]));
        $categoryIds = $slugs === [] ? [] : Category::query()->whereIn('slug', $slugs)->get(['id', 'slug'])
            ->sortBy(fn ($c) => array_search($c->slug, $slugs, true))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

        $links = [];
        foreach ((array) ($data['metadata']['social_links'] ?? []) as $l) {
            $url = ProductCardPresenter::safeUrl($l['url'] ?? null);
            if ($url !== null && count($links) < ListingSchema::MAX_LINKS) {
                $links[] = ['label' => ucfirst((string) ($l['platform'] ?? 'Link')), 'url' => $url];
            }
        }

        $description = trim((string) ($listing['long_description'] ?? $listing['short_description'] ?? ''));
        $audience = array_values(array_filter(array_map('strval', (array) ($listing['target_audience'] ?? []))));
        $useCases = array_values(array_filter(array_map('strval', (array) ($listing['use_cases'] ?? []))));

        $extraSections = [];
        if ($audience !== [] && ! str_contains(mb_strtolower($description), 'ideal for')) {
            $extraSections[] = 'Ideal for: '.implode(', ', $audience).'.';
        }
        if ($useCases !== [] && ! str_contains(mb_strtolower($description), 'key use cases')) {
            $extraSections[] = "Key use cases:\n- ".implode("\n- ", $useCases);
        }
        if ($extraSections !== []) {
            $combined = trim($description."\n\n".implode("\n\n", $extraSections));
            if (mb_strlen($combined) <= ListingSchema::TEXT['long_description'][0]) {
                $description = $combined;
            }
        }

        return [
            'name' => (string) ($listing['name'] ?? ''),
            'tagline' => (string) ($listing['tagline'] ?? ''),
            // The product has one description; enriched with AI target_audience & use_cases when available.
            'description' => $description,
            'categories' => $categoryIds,
            'tags' => array_values((array) ($listing['tags'] ?? [])),
            'features' => array_values((array) ($listing['features'] ?? [])),
            'pricing_model' => (string) ($listing['pricing_model'] ?? 'unknown'),
            'starting_price' => '',
            'affiliate_commission' => '',
            'promo_code' => '',
            'promo_description' => '',
            'founders' => [],
            'tech_stack' => [],
            'indie_tags' => [],
            'alternatives_to' => [],
            'is_unique' => false,
            'status_badges' => [],
            'links' => $links,
        ];
    }

    /**
     * Field -> {source, label, confidence|null}. Metadata fields carry the extractor's own confidence; fields written
     * by the model are labelled as AI suggestions (the model gives no calibrated confidence, so none is invented).
     *
     * @return array<string, array{source: string, label: string, confidence: float|null}>
     */
    public static function provenance(?ExtractionResult $result): array
    {
        $conf = (array) ($result?->confidence ?? []);
        $data = (array) ($result?->data ?? []);
        $ai = ['source' => 'ai', 'label' => 'AI suggestion', 'confidence' => null];

        $fromMeta = function (string ...$keys) use ($conf, $ai): array {
            foreach ($keys as $k) {
                if (isset($conf[$k]['source'])) {
                    return ['source' => (string) $conf[$k]['source'], 'label' => self::sourceLabel((string) $conf[$k]['source']), 'confidence' => isset($conf[$k]['confidence']) ? (float) $conf[$k]['confidence'] : null];
                }
            }

            return $ai;
        };

        $pricing = ! empty($data['pricing_evidence'])
            ? ['source' => 'page', 'label' => 'Found on the page', 'confidence' => null]
            : ['source' => 'unknown', 'label' => 'Not found on the page', 'confidence' => null];

        $assets = (array) ($result?->assets ?? []);

        return [
            'name' => $fromMeta('name', 'og_title', 'title'),
            'tagline' => $ai,
            'description' => $fromMeta('description', 'og_description'),
            'categories' => $ai,
            'tags' => $ai,
            'features' => $ai,
            'pricing_model' => $pricing,
            'links' => ['source' => 'page', 'label' => 'Found on the page', 'confidence' => null],
            'logo' => isset($assets['chosen_logo']['reason']) && $assets['chosen_logo']['reason'] === 'user_upload'
                ? ['source' => 'upload', 'label' => 'Uploaded by you', 'confidence' => null]
                : ['source' => 'page', 'label' => 'Found on the page', 'confidence' => null],
            'screenshot' => isset($assets['screenshots']['desktop']['origin']) && $assets['screenshots']['desktop']['origin'] === 'upload'
                ? ['source' => 'upload', 'label' => 'Uploaded by you', 'confidence' => null]
                : ['source' => 'screenshot', 'label' => 'Captured by us', 'confidence' => null],
        ];
    }

    /** @return list<string> metadata fields whose confidence is below the threshold (moderator flag) */
    public static function lowConfidenceFields(?ExtractionResult $result): array
    {
        $out = [];
        foreach ((array) ($result?->confidence ?? []) as $field => $c) {
            if (isset($c['confidence']) && (float) $c['confidence'] < self::LOW_CONFIDENCE) {
                $out[] = (string) $field;
            }
        }

        return $out;
    }

    /** @return list<string> category names the model proposed that do not exist */
    public static function unmatchedCategories(?ExtractionResult $result): array
    {
        return array_values(array_map('strval', (array) ($result?->data['categories']['unmatched'] ?? [])));
    }

    private static function sourceLabel(string $source): string
    {
        return match (true) {
            str_contains($source, 'json') => 'Structured data on the page',
            str_contains($source, 'og') => 'Social preview tags',
            str_contains($source, 'meta') => 'Page meta tags',
            str_contains($source, 'title') => 'Page title',
            default => 'Found on the page',
        };
    }
}
