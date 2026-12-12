<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Extraction\Schema\ListingData;

/**
 * Maps the model's category NAMES onto existing categories by exact, case-insensitive name. Names that do not match
 * become null and are reported in `unmatched` so a moderator can decide. Categories are never created from AI output.
 */
class CategoryMapper
{
    /** @return array{primary_slug: ?string, secondary_slugs: list<string>, unmatched: list<string>} */
    public function map(ListingData $listing): array
    {
        $bySlugKey = [];
        foreach (Category::query()->get(['name', 'slug']) as $c) {
            $bySlugKey[mb_strtolower(trim($c->name))] ??= $c->slug;
        }
        $lookup = fn (string $name): ?string => $bySlugKey[mb_strtolower(trim($name))] ?? null;

        $unmatched = [];
        $primary = null;
        if ($listing->primaryCategory !== null) {
            $primary = $lookup($listing->primaryCategory);
            $primary === null && $unmatched[] = $listing->primaryCategory;
        }

        $secondary = [];
        foreach ($listing->secondaryCategories as $name) {
            $slug = $lookup($name);
            if ($slug === null) {
                $unmatched[] = $name;
            } elseif ($slug !== $primary && ! in_array($slug, $secondary, true)) {
                $secondary[] = $slug;
            }
        }

        return ['primary_slug' => $primary, 'secondary_slugs' => $secondary, 'unmatched' => array_values(array_unique($unmatched))];
    }
}
