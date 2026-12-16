<?php

namespace App\Infrastructure;

use App\Contracts\AiClient;
use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Schema\ListingSchema;
use Illuminate\Support\Str;

/**
 * Zero-token deterministic extractor used when Super Admin selects AI Driver = "none"
 * (No AI — website metadata only). Never calls any external AI API and never fails.
 */
class MetadataOnlyAiClient implements AiClient
{
    public function assertConfigured(): void
    {
        // Always configured; no external API key required.
    }

    public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
    {
        $rawName = $meta->name->value
            ?? $meta->ogTitle->value
            ?? $meta->title->value
            ?? $content->mainHeading
            ?? 'Untitled Website';

        $name = Str::limit(trim(strip_tags((string) $rawName)), ListingSchema::TEXT['name'][0], '');

        $rawDesc = $meta->description->value
            ?? $meta->ogDescription->value
            ?? Str::limit(trim($content->text), 260, '...');

        $shortDesc = trim(strip_tags((string) $rawDesc));
        $tagline = $shortDesc !== '' ? Str::limit($shortDesc, ListingSchema::TEXT['tagline'][0], '') : null;
        $short = $shortDesc !== '' ? Str::limit($shortDesc, ListingSchema::TEXT['short_description'][0], '') : null;
        $long = $shortDesc !== '' ? Str::limit($shortDesc, ListingSchema::TEXT['long_description'][0], '') : null;

        $features = [];
        foreach (array_slice($content->features, 0, 6) as $item) {
            $clean = trim(strip_tags((string) $item));
            if ($clean !== '') {
                $features[] = Str::limit($clean, ListingSchema::LISTS['features'][1], '');
            }
        }

        return new AiResult([
            'name' => $name !== '' ? $name : 'Untitled Website',
            'tagline' => $tagline,
            'short_description' => $short,
            'long_description' => $long,
            'primary_category' => null,
            'secondary_categories' => [],
            'tags' => [],
            'features' => $features,
            'target_audience' => [],
            'use_cases' => [],
            'product_type' => 'website',
            'pricing_model' => 'unknown',
            'seo_title' => Str::limit($name, ListingSchema::TEXT['seo_title'][0], ''),
            'seo_description' => $short !== null ? Str::limit($short, ListingSchema::TEXT['seo_description'][0], '') : null,
            'alternatives_search_terms' => [],
        ], tokensIn: 0, tokensOut: 0);
    }
}
