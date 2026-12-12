<?php

namespace Database\Factories;

use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Submission> */
class SubmissionFactory extends Factory
{
    protected $model = Submission::class;

    public function definition(): array
    {
        $domain = fake()->unique()->domainName();

        return [
            'user_id' => User::factory(),
            'submitted_url' => 'https://'.$domain,
            'normalized_url' => 'https://'.$domain.'/',
            'domain' => $domain,
            'status' => SubmissionStatus::Queued,
            'attempts' => 0,
        ];
    }
}
