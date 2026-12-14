<?php

namespace App\Infrastructure;

use App\Contracts\AiSearchTranslator;

/**
 * Deterministic local/testing translator for natural-language queries (no network).
 */
class FakeAiSearchTranslator implements AiSearchTranslator
{
    public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array
    {
        $lower = mb_strtolower($query);

        $pricing = null;
        $pricingAliases = [
            'open source' => 'open_source',
            'open-source' => 'open_source',
            'freemium' => 'freemium',
            'free' => 'free',
            'paid' => 'paid',
            'enterprise' => 'enterprise',
        ];
        foreach ($pricingAliases as $needle => $value) {
            if (str_contains($lower, $needle) && in_array($value, $allowedPricing, true)) {
                $pricing = $value;
                break;
            }
        }

        $category = null;
        foreach ($allowedCategories as $slug => $name) {
            if (str_contains($lower, mb_strtolower($slug)) || str_contains($lower, mb_strtolower($name))) {
                $category = $slug;
                break;
            }
        }

        $tags = [];
        foreach ($allowedTags as $slug => $name) {
            if (str_contains($lower, mb_strtolower($slug)) || str_contains($lower, mb_strtolower($name))) {
                $tags[] = $slug;
            }
        }

        return [
            'category' => $category,
            'pricing' => $pricing,
            'tags' => array_slice(array_values(array_unique($tags)), 0, 5),
            'q' => trim($query),
        ];
    }
}
