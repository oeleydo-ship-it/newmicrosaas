<?php

namespace App\Domain\Content\Automation;

use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Throwable;

/** Asks Horizon which queues have workers. Supervisors that die vanish from its list within half a minute. */
class WorkerProbe
{
    /** @return array{status: 'running'|'paused'|'stopped'|'unknown', missing: list<string>} unknown = not run by Horizon */
    public function check(): array
    {
        $connection = (string) config('blog.queue.connection');
        if (config("queue.connections.{$connection}.driver") !== 'redis') {
            return ['status' => 'unknown', 'missing' => []];
        }
        $running = $paused = [];
        try {
            foreach (app(SupervisorRepository::class)->all() as $supervisor) {
                foreach ((array) $supervisor->processes as $key => $count) {
                    // "connection:queue" or "connection:queue1,queue2"
                    [$on, $queues] = array_pad(explode(':', (string) $key, 2), 2, '');
                    foreach ($on === $connection ? explode(',', $queues) : [] as $queue) {
                        $supervisor->status === 'running' ? $running[$queue] = true : $paused[$queue] = true;
                    }
                }
            }
        } catch (Throwable) {
            return ['status' => 'stopped', 'missing' => self::queues()]; // Redis is down
        }
        $missing = array_values(array_filter(self::queues(), fn ($q) => ! isset($running[$q])));

        return ['status' => match (true) {
            $missing === [] => 'running',
            array_diff($missing, array_keys($paused)) === [] => 'paused',
            default => 'stopped',
        }, 'missing' => $missing];
    }

    /** @return array<string, int|null> waiting jobs per queue */
    public function sizes(): array
    {
        return collect(self::queues())->mapWithKeys(fn (string $q) => [$q => rescue(fn () => Queue::connection(config('blog.queue.connection'))->size($q), null, false)])->all();
    }

    /** @return list<string> */
    public static function queues(): array
    {
        return array_values(array_unique(array_column(config('blog.jobs'), 'queue')));
    }
}
