<?php

namespace App\Console\Commands;

use App\Services\Economy\LabourProcessor;
use Illuminate\Console\Command;

class ProcessLabour extends Command
{
    protected $signature = 'labour:process';

    protected $description = 'Process due company work and freight arrivals.';

    public function handle(LabourProcessor $processor): int
    {
        $stats = $processor->processDue();

        $this->info(sprintf(
            'Processed: %d, finished: %d, paused: %d, skipped resources: %d, freight arrivals: %d',
            $stats['processed'],
            $stats['finished'],
            $stats['paused'],
            $stats['skipped_resources'],
            $stats['freight_arrivals'],
        ));

        return self::SUCCESS;
    }
}
