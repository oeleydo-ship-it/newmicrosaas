<?php

namespace App\Contracts;

/**
 * Translates a natural-language search query into a structured filter payload `{category?, pricing?, tags[], q}`.
 * Returned data is UNVALIDATED — callers must validate every field against real DB categories, tags, and enums.
 */
interface AiSearchTranslator
{
    /**
     * @param  array<string, string>  $allowedCategories  slug => name
     * @param  array<string, string>  $allowedTags  slug => name
     * @param  list<string>  $allowedPricing
     * @return array<string, mixed>
     */
    public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array;
}
