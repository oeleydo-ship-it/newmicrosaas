<?php

namespace App\Domain\Extraction\Services;

use Illuminate\Support\Facades\Log;

class AiCostCalculator
{
    /** Integer micro-dollars (rounded up) for the given token counts at config('ai.pricing'). */
    public function micros(?string $model, int $tokensIn, int $tokensOut): int
    {
        $price = config('ai.pricing')[$model] ?? null;
        if (! is_array($price)) {
            Log::warning('No AI price configured for model; cost recorded as 0.', ['model' => $model]);

            return 0;
        }

        return (int) ceil((($tokensIn * (int) $price['input']) + ($tokensOut * (int) $price['output'])) / 1_000_000);
    }
}
