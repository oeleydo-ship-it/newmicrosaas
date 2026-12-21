<?php

namespace App\Console\Commands;

use App\Domain\Content\Automation\AutomationEngine;
use Illuminate\Console\Command;

class BlogTickCommand extends Command
{
    protected $signature = 'blog:tick';

    protected $description = 'Blog automation heartbeat: publish due posts, start due articles, catch up, recover and alert (scheduled every minute)';

    public function handle(AutomationEngine $engine): int
    {
        $this->line($engine->tick() ? 'Done.' : 'Another tick is still running.');

        return self::SUCCESS;
    }
}
