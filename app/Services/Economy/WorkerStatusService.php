<?php

namespace App\Services\Economy;

use App\Data\Economy\WorkerTaskStatus;
use App\Models\Economy\LabourActive;
use App\Support\InventoryStockState;
use App\Support\ProductionPauseReason;

class WorkerStatusService
{
    public function task(LabourActive $task): WorkerTaskStatus
    {
        $worker = $task->companyWorker;
        $run = $task->currentRun;
        $shortages = [];
        if (! $run && $worker?->site) {
            $stock = $worker->site->inventory->where('wear', InventoryStockState::PRODUCTION->value);
            foreach ($task->input_items ?? [] as $input) {
                $available = $stock->where('item_id', $input['item_id'])
                    ->sum(fn ($entry) => $entry->item?->stackable ? (int) $entry->stack : 1);
                $missing = max(0, (int) $input['quantity'] - $available);
                if ($missing > 0) {
                    $shortages[] = ['name' => $input['name'], 'quantity' => $missing];
                }
            }
        }
        $label = match (true) {
            ! $worker?->site?->location_id => 'Ort fehlt',
            $worker->isOnStrikeAt() || $task->pause_reason === ProductionPauseReason::STRIKE => 'Im Streik',
            $task->uses_work_calendar && app(WorkCalendar::class)->nextStart($worker->site, now()->timestamp) > now()->timestamp => 'Feierabend',
            ! $run && $shortages === [] => 'Arbeitsbeginn ausstehend',
            ! $run => 'Wartet auf Material',
            $run->due_at?->timestamp <= now()->timestamp => 'Fertigstellung ausstehend',
            default => 'Arbeitet',
        };

        return new WorkerTaskStatus($label, in_array($label, ['Arbeitet', 'Feierabend']) ? $run?->due_at?->timestamp : null, (bool) $task->stop_requested_at, $shortages,
            $task->uses_work_calendar ? app(WorkCalendar::class)->nextStart($worker->site, now()->timestamp) : null);
    }
}
