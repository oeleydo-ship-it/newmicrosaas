<?php

namespace App\Domain\Extraction\Schema;

use App\Domain\Extraction\Exceptions\InvalidAiOutputException;

/**
 * The only gate between model output and our database. Strict and allow-listed:
 *  - unknown keys are DROPPED;
 *  - wrong types, over-long strings and oversized arrays are REJECTED (InvalidAiOutputException), never truncated;
 *  - every string is stripped of HTML tags and control characters and trimmed (whitespace-only changes are not "truncation");
 *  - optional values may be null / missing: they become null, [] or "unknown";
 *  - `name` is required.
 *
 * Pricing rule: `pricing_model` is forced to "unknown" unless the page itself contained explicit pricing evidence
 * (ExtractedContent::hasPricingEvidence()), so the model cannot invent pricing. The caller passes that flag.
 */
class ListingSchema
{
    public const PRODUCT_TYPES = ['saas', 'app', 'website', 'ai_tool', 'plugin', 'other', 'unknown'];

    public const PRICING_MODELS = ['free', 'freemium', 'paid', 'contact', 'unknown'];

    /** A product gets one primary and up to three secondary categories. */
    public const MAX_CATEGORIES = 4;

    /** Extra links on a listing (social profiles etc.). */
    public const MAX_LINKS = 10;

    public const LINK_LABEL_MAX = 60;

    public const LINK_URL_MAX = 2048;

    /**
     * The limits the editable preview enforces, in one structure: the FormRequest builds its rules from it and
     * `php artisan listing:export-limits` writes the very same numbers to resources/js/lib/listingLimits.ts for the
     * client-side Zod schema (a test fails when that file is stale). The server stays authoritative.
     *
     * @return array<string, mixed>
     */
    public static function limits(): array
    {
        return [
            'name' => self::TEXT['name'][0],
            'tagline' => self::TEXT['tagline'][0],
            'description' => self::TEXT['long_description'][0],
            'tags' => ['maxItems' => self::LISTS['tags'][0], 'maxLength' => self::LISTS['tags'][1]],
            'features' => ['maxItems' => self::LISTS['features'][0], 'maxLength' => self::LISTS['features'][1]],
            'categories' => ['maxItems' => self::MAX_CATEGORIES],
            'links' => ['maxItems' => self::MAX_LINKS, 'labelMax' => self::LINK_LABEL_MAX, 'urlMax' => self::LINK_URL_MAX],
            'pricingModels' => self::PRICING_MODELS,
        ];
    }

    public const TEXT = [
        // key => [max length, multiline]
        'name' => [120, false], 'tagline' => [160, false], 'short_description' => [300, false], 'long_description' => [3000, true],
        'seo_title' => [70, false], 'seo_description' => [170, false],
    ];

    public const LISTS = [
        // key => [max items, max item length, lowercase]
        'secondary_categories' => [3, 60, false], 'tags' => [10, 30, true], 'features' => [15, 140, false],
        'target_audience' => [6, 100, false], 'use_cases' => [8, 140, false], 'alternatives_search_terms' => [5, 100, false],
    ];

    /** @throws InvalidAiOutputException */
    public function validate(array $data, bool $hasPricingEvidence = false): ListingData
    {
        $text = [];
        foreach (self::TEXT as $key => [$max, $multiline]) {
            $text[$key] = $this->text($data[$key] ?? null, $key, $max, $multiline);
        }
        if ($text['name'] === null) {
            throw new InvalidAiOutputException('Required key "name" is missing or empty.');
        }

        $lists = [];
        foreach (self::LISTS as $key => [$maxItems, $maxLen, $lower]) {
            $lists[$key] = $this->list($data[$key] ?? null, $key, $maxItems, $maxLen, $lower);
        }

        $pricing = $this->enum($data['pricing_model'] ?? null, 'pricing_model', self::PRICING_MODELS);
        if (! $hasPricingEvidence) {
            $pricing = 'unknown';
        }

        return new ListingData(
            name: $text['name'],
            tagline: $text['tagline'],
            shortDescription: $text['short_description'],
            longDescription: $text['long_description'],
            primaryCategory: $this->text($data['primary_category'] ?? null, 'primary_category', 60, false),
            secondaryCategories: $lists['secondary_categories'],
            tags: $lists['tags'],
            features: $lists['features'],
            targetAudience: $lists['target_audience'],
            useCases: $lists['use_cases'],
            productType: $this->enum($data['product_type'] ?? null, 'product_type', self::PRODUCT_TYPES),
            pricingModel: $pricing,
            seoTitle: $text['seo_title'],
            seoDescription: $text['seo_description'],
            alternativesSearchTerms: $lists['alternatives_search_terms'],
        );
    }

    /**
     * JSON schema for the provider's strict structured-output mode (all keys required, nullable where optional).
     * Length limits are not expressible in strict mode; validate() enforces them.
     *
     * @param  list<string>  $categoryNames
     * @return array<string, mixed>
     */
    public function jsonSchema(array $categoryNames): array
    {
        $nullableString = ['type' => ['string', 'null']];
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];
        $properties = [
            'name' => ['type' => 'string'],
            'tagline' => $nullableString,
            'short_description' => $nullableString,
            'long_description' => $nullableString,
            'primary_category' => ['type' => ['string', 'null'], 'enum' => [...array_values($categoryNames), null]],
            'secondary_categories' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values($categoryNames)]],
            'tags' => $strings,
            'features' => $strings,
            'target_audience' => $strings,
            'use_cases' => $strings,
            'product_type' => ['type' => 'string', 'enum' => self::PRODUCT_TYPES],
            'pricing_model' => ['type' => 'string', 'enum' => self::PRICING_MODELS],
            'seo_title' => $nullableString,
            'seo_description' => $nullableString,
            'alternatives_search_terms' => $strings,
        ];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($properties), 'properties' => $properties];
    }

    private function text(mixed $value, string $key, int $max, bool $multiline): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new InvalidAiOutputException("Key \"{$key}\" must be a string.");
        }
        $s = $this->clean($value, $multiline);
        if ($s === '') {
            return null;
        }
        if (mb_strlen($s) > $max) {
            throw new InvalidAiOutputException("Key \"{$key}\" exceeds {$max} characters.");
        }

        return $s;
    }

    /** @return list<string> */
    private function list(mixed $value, string $key, int $maxItems, int $maxLen, bool $lower): array
    {
        if ($value === null) {
            return [];
        }
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidAiOutputException("Key \"{$key}\" must be a list.");
        }
        $out = [];
        foreach ($value as $item) {
            if (! is_string($item)) {
                throw new InvalidAiOutputException("Key \"{$key}\" must contain only strings.");
            }
            $s = $this->clean($item, false);
            if ($s === '') {
                continue;
            }
            if (mb_strlen($s) > $maxLen) {
                throw new InvalidAiOutputException("An item of \"{$key}\" exceeds {$maxLen} characters.");
            }
            $s = $lower ? mb_strtolower($s) : $s;
            if (! in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        if (count($out) > $maxItems) {
            throw new InvalidAiOutputException("Key \"{$key}\" has more than {$maxItems} items.");
        }

        return $out;
    }

    /** @param list<string> $allowed */
    private function enum(mixed $value, string $key, array $allowed): string
    {
        if ($value === null) {
            return 'unknown';
        }
        $v = is_string($value) ? strtolower(trim($value)) : null;
        if ($v === null || ! in_array($v, $allowed, true)) {
            throw new InvalidAiOutputException("Key \"{$key}\" has an unsupported value.");
        }

        return $v;
    }

    private function clean(string $s, bool $multiline): string
    {
        $s = strip_tags($s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s) ?? '';
        if ($multiline) {
            $s = preg_replace('/[^\S\n]+/u', ' ', str_replace("\r", '', $s)) ?? '';
            $s = preg_replace('/ ?\n ?/', "\n", $s) ?? '';
            $s = preg_replace('/\n{3,}/', "\n\n", $s) ?? '';
        } else {
            $s = preg_replace('/\s+/u', ' ', $s) ?? '';
        }

        return trim($s);
    }
}
