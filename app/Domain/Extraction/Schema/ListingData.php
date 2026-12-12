<?php

namespace App\Domain\Extraction\Schema;

/** A validated, sanitized listing. Constructed only by ListingSchema::validate(). */
final class ListingData
{
    /**
     * @param  list<string>  $secondaryCategories
     * @param  list<string>  $tags
     * @param  list<string>  $features
     * @param  list<string>  $targetAudience
     * @param  list<string>  $useCases
     * @param  list<string>  $alternativesSearchTerms
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $tagline,
        public readonly ?string $shortDescription,
        public readonly ?string $longDescription,
        public readonly ?string $primaryCategory,
        public readonly array $secondaryCategories,
        public readonly array $tags,
        public readonly array $features,
        public readonly array $targetAudience,
        public readonly array $useCases,
        public readonly string $productType,
        public readonly string $pricingModel,
        public readonly ?string $seoTitle,
        public readonly ?string $seoDescription,
        public readonly array $alternativesSearchTerms,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'tagline' => $this->tagline,
            'short_description' => $this->shortDescription,
            'long_description' => $this->longDescription,
            'primary_category' => $this->primaryCategory,
            'secondary_categories' => $this->secondaryCategories,
            'tags' => $this->tags,
            'features' => $this->features,
            'target_audience' => $this->targetAudience,
            'use_cases' => $this->useCases,
            'product_type' => $this->productType,
            'pricing_model' => $this->pricingModel,
            'seo_title' => $this->seoTitle,
            'seo_description' => $this->seoDescription,
            'alternatives_search_terms' => $this->alternativesSearchTerms,
        ];
    }
}
