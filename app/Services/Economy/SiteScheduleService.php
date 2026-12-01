<?php

namespace App\Services\Economy;

use App\Models\Economy\CompanySite;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SiteScheduleService
{
    public function change(CompanySite $site, int $hour): void
    {
        DB::transaction(function () use ($site, $hour) {
            $site->company()->lockForUpdate()->firstOrFail();
            $site = CompanySite::query()->lockForUpdate()->findOrFail($site->id);
            $calendar = app(WorkCalendar::class);
            $tomorrow = $calendar->local(now()->timestamp)->addDay()->toDateString();
            $pending = $site->schedules->firstWhere('effective_date', $tomorrow);
            if ($pending && $pending->start_hour === $hour) {
                return;
            }
            [$previousStart, $previousEnd] = $calendar->shift($site, $calendar->local(now()->timestamp)->toDateString());
            $site->schedules()->updateOrCreate(['effective_date' => $tomorrow], ['start_hour' => $hour, 'created_at' => now()->timestamp]);
            $site->unsetRelation('schedules');
            [$newStart] = $calendar->shift($site, $tomorrow);
            if ($newStart < $previousEnd) {
                throw ValidationException::withMessages(['start_hour' => 'Diese Arbeitszeit überschneidet sich mit dem vorherigen Arbeitstag.']);
            }
            app(SiteEventRecorder::class)->record($site, 'schedule', ['start_hour' => $hour, 'effective_date' => $tomorrow]);
            foreach ($site->workers()->with('activeLabours.currentRun')->get() as $worker) {
                foreach ($worker->activeLabours as $task) {
                    if (! $task->uses_work_calendar) {
                        continue;
                    }
                    if ($run = $task->currentRun) {
                        $due = $calendar->completion($site, max((int) $run->progress_at, $task->paused_at ? now()->timestamp : 0), $run->required_work_seconds - $run->worked_seconds);
                        $run->update(['due_at' => $due]);
                    } else {
                        $due = $calendar->nextStart($site, $task->until->timestamp);
                    }
                    $task->update(['until' => $due]);
                }
            }
        });
    }
}
