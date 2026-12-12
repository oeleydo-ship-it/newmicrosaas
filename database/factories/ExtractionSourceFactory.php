<?php

namespace Database\Factories;

use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Models\ExtractionSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExtractionSource> */
class ExtractionSourceFactory extends Factory
{
    protected $model = ExtractionSource::class;

    public function definition(): array
    {
        return [
            'extraction_result_id' => ExtractionResult::factory(),
            'field' => 'name',
            'source' => 'meta_title',
            'confidence' => 0.80,
            'value_excerpt' => fake()->words(3, true),
        ];
    }
}
