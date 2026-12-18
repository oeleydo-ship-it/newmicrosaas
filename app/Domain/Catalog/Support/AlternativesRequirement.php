<?php

namespace App\Domain\Catalog\Support;

use Illuminate\Validation\Validator;

/**
 * Every listing names at least one established tool it is an alternative to (alternatives_to), unless the maker
 * explicitly declares it unique (is_unique). Unique products show a "Unique" badge instead of an alternatives list.
 */
final class AlternativesRequirement
{
    public const MESSAGE = 'Name at least one tool this product is an alternative to, or mark it as unique.';

    /** Adds the error when no non-blank alternative is given and the product is not declared unique. */
    public static function check(Validator $validator, bool $isUnique, mixed $alternatives): void
    {
        if ($isUnique || $validator->errors()->has('alternatives_to')) {
            return;
        }

        $filled = array_filter((array) $alternatives, fn ($v) => is_string($v) && trim(strip_tags($v)) !== '');
        if ($filled === []) {
            $validator->errors()->add('alternatives_to', self::MESSAGE);
        }
    }
}
