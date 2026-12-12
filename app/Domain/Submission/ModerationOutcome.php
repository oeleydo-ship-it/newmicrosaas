<?php

namespace App\Domain\Submission;

use App\Domain\Catalog\Models\Product;

/** Result of approve/reject: `applied` is false when the decision had already been made (no side effects ran). */
final class ModerationOutcome
{
    public function __construct(public readonly Product $product, public readonly bool $applied) {}
}
