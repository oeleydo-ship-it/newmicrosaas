<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['operation', 'model', 'input_tokens', 'output_tokens', 'estimated_cost_micros', 'subject_type', 'subject_id'])]
class AiUsageLog extends Model
{
    public const UPDATED_AT = null;

    public static function estimateMicros(string $model, int $inputTokens, int $outputTokens): int
    {
        $rates = (array) config("ai.pricing.{$model}", []);
        $inRate = (int) ($rates['input'] ?? 0);
        $outRate = (int) ($rates['output'] ?? 0);

        return (int) round(($inputTokens * $inRate + $outputTokens * $outRate) / 1_000_000);
    }
}
