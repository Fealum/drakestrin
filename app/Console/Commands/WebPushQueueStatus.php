<?php

namespace App\Console\Commands;

use App\Jobs\SendWebPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WebPushQueueStatus extends Command
{
    protected $signature = 'notifications:queue-status';

    protected $description = 'Report Web Push backlog and delivery failures over the past 24 hours';

    public function handle(): int
    {
        $now = now();
        $jobs = DB::table(config('queue.connections.database.table'))->where('queue', SendWebPush::QUEUE);
        $oldest = (clone $jobs)->where('available_at', '<=', $now->timestamp)->min('available_at');
        $age = $oldest === null ? 0 : $now->timestamp - $oldest;
        $failures = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))
            ->where('connection', 'database')->where('queue', SendWebPush::QUEUE)
            ->where('failed_at', '>=', $now->copy()->subDay())->count();

        $this->line(json_encode([
            'queued' => $jobs->count(),
            'oldest_due_seconds' => $age,
            'failed_last_24_hours' => $failures,
        ], JSON_THROW_ON_ERROR));

        return $age >= 120 || $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
