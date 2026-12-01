<?php

namespace App\Console\Commands;

use App\Models\Economy\CompanySite;
use App\Models\Economy\LabourActive;
use App\Services\Economy\LabourProcessor;
use App\Services\Economy\WorkCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ActivateWorkCalendar extends Command
{
    protected $signature = 'economy:activate-work-calendar';

    protected $description = 'Catch up legacy production and activate eight-hour site schedules (maintenance mode required).';

    public function handle(LabourProcessor $processor, WorkCalendar $calendar): int
    {
        if (! app()->isDownForMaintenance()) {
            $this->error('Place the application in maintenance mode first.');

            return self::FAILURE;
        }
        if (! (int) DB::selectOne("SELECT GET_LOCK('drakestrin-labour', 0) AS acquired")->acquired) {
            $this->error('Production is being processed; retry after it finishes.');

            return self::FAILURE;
        }
        try {
            $state = DB::table('economy_calendar_state')->where('id', 1)->first();
            if ($state->status === 'active') {
                $this->info('Working calendar is already active.');

                return self::SUCCESS;
            }
            $cutoff = $state->cutoff ?? now()->timestamp;
            DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'activating', 'cutoff' => $cutoff]);
            do {
                $stats = $processor->activationPass($cutoff);
            } while ($stats['limit_reached']);

            DB::transaction(function () use ($cutoff, $calendar) {
                $before = $this->fingerprint();
                CompanySite::query()->each(function ($site) use ($cutoff, $calendar) {
                    $site->schedules()->firstOrCreate(
                        ['effective_date' => $calendar->local($cutoff)->toDateString()],
                        ['start_hour' => 8, 'created_at' => $cutoff],
                    );
                });
                LabourActive::query()->whereNull('ended_at')->where('uses_work_calendar', false)
                    ->whereHas('companyWorker.site')
                    ->with(['currentRun', 'companyWorker.site.schedules', 'labour'])->each(function ($task) use ($cutoff, $calendar) {
                        $site = $task->companyWorker?->site;
                        if (! $site) {
                            throw new \RuntimeException('Active assignment '.$task->id.' has no site.');
                        }
                        $run = $task->currentRun;
                        if ($run) {
                            $checkpoint = $task->paused_at?->timestamp ?? $cutoff;
                            $remaining = max(1, $run->due_at->timestamp - $checkpoint);
                            $required = max($remaining, $run->due_at->timestamp - $run->started_at->timestamp);
                            $due = $calendar->completion($site, $cutoff, $remaining);
                            $run->update(['required_work_seconds' => $required, 'worked_seconds' => $required - $remaining, 'progress_at' => $cutoff, 'due_at' => $due]);
                        }
                        $task->update(['uses_work_calendar' => true, 'until' => $run ? $due : $calendar->nextStart($site, $cutoff)]);
                    });
                if ($before !== $this->fingerprint()) {
                    throw new \RuntimeException('Activation reconciliation failed: inventory, wages, or completed production changed.');
                }
                DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'active']);
            });
            $this->info('Eight-hour working calendar activated; inventory, wages and completed production reconciled.');

            return self::SUCCESS;
        } finally {
            DB::selectOne("SELECT RELEASE_LOCK('drakestrin-labour')");
        }
    }

    private function fingerprint(): string
    {
        $hash = hash_init('sha256');
        foreach (['inventories', 'company_workers', 'inventory_mutations'] as $table) {
            foreach (DB::table($table)->orderBy('id')->cursor() as $row) {
                hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
            }
        }
        foreach (DB::table('production_runs')->whereNotNull('completed_at')->orderBy('id')->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
        }

        return hash_final($hash);
    }
}
