<?php

namespace Database\Factories;

use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExtractionResult> */
class ExtractionResultFactory extends Factory
{
    protected $model = ExtractionResult::class;

    public function definition(): array
    {
        return [
            'submission_id' => Submission::factory(),
            'data' => [],
            'confidence' => [],
            'fetched_final_url' => fake()->url(),
        ];
    }
}
