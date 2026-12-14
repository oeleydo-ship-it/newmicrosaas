<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Updates a Draft, PendingApproval, or Scheduled launch (authorization enforced by LaunchPolicy). */
final class UpdateLaunch
{
    /**
     * @param  array{launch_date: string, tagline: string, description?: ?string, save_as_draft?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(Launch $launch, array $data): Launch
    {
        $launchDate = ScheduleLaunch::parseAndValidateDate((string) ($data['launch_date'] ?? ''));

        $tagline = trim((string) ($data['tagline'] ?? ''));
        if ($tagline === '') {
            throw ValidationException::withMessages(['tagline' => 'Please enter a launch tagline.']);
        }

        $description = isset($data['description']) ? trim((string) $data['description']) : null;
        if ($description === '') {
            $description = null;
        }

        [$scheduledAt, $endsAt] = LaunchSettings::dayBounds($launchDate);

        $status = $launch->status;
        if (array_key_exists('save_as_draft', $data)) {
            $status = $data['save_as_draft']
                ? LaunchStatus::Draft
                : (LaunchSettings::requireApproval() ? LaunchStatus::PendingApproval : LaunchStatus::Scheduled);
        }

        try {
            return DB::transaction(function () use ($launch, $launchDate, $tagline, $description, $scheduledAt, $endsAt, $status) {
                $conflict = Launch::query()
                    ->where('product_id', $launch->product_id)
                    ->whereDate('launch_date', $launchDate)
                    ->whereKeyNot($launch->id)
                    ->exists();

                if ($conflict) {
                    throw ValidationException::withMessages([
                        'launch_date' => 'This product already has a launch scheduled for that date.',
                    ]);
                }

                $launch->forceFill([
                    'launch_date' => $launchDate,
                    'scheduled_at' => $scheduledAt,
                    'ends_at' => $endsAt,
                    'tagline' => $tagline,
                    'description' => $description,
                    'status' => $status,
                ])->save();

                return $launch->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'launch_date' => 'This product already has a launch scheduled for that date.',
            ]);
        }
    }
}
