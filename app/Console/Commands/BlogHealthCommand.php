<?php

namespace App\Console\Commands;

use App\Domain\Content\Automation\HealthMonitor;
use Illuminate\Console\Command;

class BlogHealthCommand extends Command
{
    protected $signature = 'blog:health {--json : Print the full report as JSON}';

    protected $description = 'Check the blog automation; exits with 1 when something needs attention (for external monitoring)';

    public function handle(HealthMonitor $monitor): int
    {
        $report = $monitor->report();
        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT));
        } else {
            $this->line("Scheduler: {$report['scheduler']}; workers: {$report['workers']}");
            foreach ($report['problems'] as $problem) {
                $this->error($problem);
            }
        }

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
