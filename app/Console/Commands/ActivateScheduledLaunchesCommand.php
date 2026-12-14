<?php

namespace App\Console\Commands;

use App\Domain\Launch\Actions\ActivateScheduledLaunches;
use Illuminate\Console\Command;

class ActivateScheduledLaunchesCommand extends Command
{
    protected $signature = 'launches:activate';

    protected $description = 'Activate due scheduled product launches and end expired live launches';

    public function handle(ActivateScheduledLaunches $activator): int
    {
        $activated = $activator->handle();
        $ended = $activator->endExpired();

        if ($activated > 0 || $ended > 0) {
            $this->info("Activated {$activated} launch(es); ended {$ended} launch(es).");
        }

        return self::SUCCESS;
    }
}
