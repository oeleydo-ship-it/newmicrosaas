<?php

namespace Database\Factories;

use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Submission\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExtractionJob> */
class ExtractionJobFactory extends Factory
{
    protected $model = ExtractionJob::class;

    public function definition(): array
    {
        return ['submission_id' => Submission::factory(), 'stage' => 'queued', 'status' => 'queued', 'attempts' => 0];
    }
}
