<?php

namespace App\Domain\Catalog\Support;

use Illuminate\Validation\Validator;

/**
 * The deal or perk a listing offers directory visitors (it is what /deals shows). Optional: the submit page only
 * recommends it. When a new listing does give one, it must be a real description, not a placeholder. Mirrored client-side in resources/js/Pages/Submit/previewSchema.ts.
 */
final class DealDescription
{
    public const MIN = 10;

    public const MAX = 240;

    public const VAGUE_MESSAGE = 'Describe a real deal or perk (at least 10 characters), or leave this empty if you have none.';

    /** Placeholders that say "there is no deal" in words. Compared against the normalized, lowercased text. */
    private const PLACEHOLDER = '/^(n\/?a|na|none|nothing|null|nil|tbd|tba|todo|test|asdf+|x+|-+|\.+|not applicable|coming soon|no(ne)?\s+(deal|perk|promo|promotion|discount|offer|code)s?(\s+(yet|available|currently|at the moment|for now|right now))?)[.!]*$/u';

    /** Tags stripped and whitespace collapsed, as the value is stored. */
    public static function normalize(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
    }

    /** Null when acceptable, else the message to show. */
    public static function problem(mixed $value): ?string
    {
        $text = self::normalize($value);
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) < self::MIN
            || preg_match_all('/\p{L}/u', $text) < 3
            || preg_match(self::PLACEHOLDER, mb_strtolower($text))) {
            return self::VAGUE_MESSAGE;
        }

        return null;
    }

    /** Adds the error to promo_description (unless the basic rules already reported one). */
    public static function check(Validator $validator, mixed $value): void
    {
        if ($validator->errors()->has('promo_description')) {
            return;
        }
        if (($message = self::problem($value)) !== null) {
            $validator->errors()->add('promo_description', $message);
        }
    }
}
