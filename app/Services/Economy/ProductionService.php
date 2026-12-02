<?php

namespace App\Services\Economy;

use App\Data\Economy\InventoryMutationContext;
use App\Data\Economy\StartProductionData;
use App\Exceptions\Economy\InsufficientProductionResources;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Models\Economy\InventoryMutation;
use App\Models\Economy\Item;
use App\Models\Economy\Labour;
use App\Models\Economy\LabourActive;
use App\Models\Economy\ProductionRun;
use App\Services\InventoryService;
use App\Support\InventoryMutationClock;
use App\Support\InventoryMutationKind;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use App\Support\ProductionPauseReason;
use Illuminate\Support\Facades\DB;

class ProductionService
{
    private const RESOURCE_RETRY_SECONDS = 60;

    public function __construct(private InventoryService $inventory) {}

    public function start(
        CompanyWorker $worker,
        Labour $labour,
        StartProductionData $data,
        int $capacity,
        ?int $now = null,
    ): ?LabourActive {
        $now ??= now()->timestamp;

        try {
            return DB::transaction(function () use ($worker, $labour, $data, $capacity, $now) {
                $worker = CompanyWorker::query()->whereKey($worker->id)->lockForUpdate()->firstOrFail();
                $worker->loadMissing('site');
                $site = $worker->site;

                if (! $site?->location_id) {
                    return null;
                }
                $company = Company::query()->whereKey($worker->company_id)->lockForUpdate()->firstOrFail();
                if ($worker->type === CompanyWorker::CARRIER_TYPE) {
                    return null;
                }
                throw_if(DB::table('economy_calendar_state')->where('id', 1)->value('status') === 'activating', \RuntimeException::class, 'Die Arbeitszeiten werden gerade umgestellt.');
                $scheduled = DB::table('economy_calendar_state')->where('id', 1)->value('status') === 'active';
                $labour->loadMissing('components.item');
                $instances = min(
                    $data->instances,
                    max(0, $capacity),
                    $this->availableCapacity($worker, $labour),
                    $this->maxInstancesByResources($site, $labour),
                );

                if ($instances < 1) {
                    return null;
                }

                $inputs = $this->componentSnapshot($labour, 0, $instances);
                $tools = $this->componentSnapshot($labour, 1, $instances);
                $outputs = $this->componentSnapshot($labour, 2, $instances);
                $activeLabour = LabourActive::create([
                    'uses_work_calendar' => $scheduled,
                    'company_worker_id' => $worker->id,
                    'labour_id' => $labour->id,
                    'since' => $now,
                    'until' => $now + max(1, (int) $labour->duration),
                    'prodas' => $data->outputState,
                    'quantity' => $data->quantity,
                    'instances' => $instances,
                    'nextinsta' => 0,
                    'input_items' => $inputs,
                    'output_items' => $outputs,
                    'tool_items' => $tools,
                ]);
                $run = $scheduled ? null : $this->createRun($activeLabour, $company, $site, $worker, $labour, $inputs, $outputs, $now);

                $this->moveItems(
                    $site,
                    $tools,
                    InventoryStockState::PRODUCTION->value,
                    InventoryStockState::COMMITTED_TOOL->value,
                    $run ? $this->context($run, InventoryMutationKind::STATE_CHANGE, $now) : new InventoryMutationContext(InventoryMutationKind::STATE_CHANGE, InventoryMutationClock::SIMULATION, $now, 'labour_active', $activeLabour->id),
                );
                if (! $scheduled) {
                    $this->moveItems(
                        $site,
                        $inputs,
                        InventoryStockState::PRODUCTION->value,
                        null,
                        $this->context($run, InventoryMutationKind::CONSUMPTION, $now),
                    );
                } else {
                    $activeLabour->update(['until' => $now]);
                    $this->processScheduled($activeLabour, $site, $worker, $labour, $now);
                }
                app(SiteEventRecorder::class)->record($site, 'assigned', ['worker' => $worker->name, 'task' => $labour->name], $worker->id, key: 'assignment:'.$activeLabour->id);

                return $activeLabour;
            });
        } catch (InsufficientProductionResources) {
            return null;
        }
    }

    public function process(LabourActive $activeLabour, int $now): string
    {
        return DB::transaction(function () use ($activeLabour, $now) {
            $activeLabour = LabourActive::query()
                ->whereKey($activeLabour->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if (! $activeLabour) {
                return 'skipped_resources';
            }

            $activeLabour->load(['companyWorker.site.company', 'labour.components.item', 'currentRun']);
            $worker = $activeLabour->companyWorker;
            $site = $worker?->site;
            $company = $site?->company;
            $labour = $activeLabour->labour;

            if (! $worker || ! $site || ! $company || ! $labour || ! $site->location_id) {
                return 'skipped_resources';
            }

            Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            if ($activeLabour->uses_work_calendar) {
                return $this->processScheduled($activeLabour, $site, $worker, $labour, $now);
            }
            $run = $activeLabour->currentRun;

            if (! $run && $activeLabour->runs()->doesntExist()) {
                $run = $this->bootstrapLegacyRun($activeLabour, $company, $site, $worker, $labour);
            }

            if ($worker->isOnStrikeAt($now)) {
                $strikeStartedAt = $worker->strikeStartedAt() ?? $now;

                if ($run && ($run->due_at?->timestamp ?? PHP_INT_MAX) <= $strikeStartedAt) {
                    return $this->completeRun(
                        $activeLabour,
                        $run,
                        $company,
                        $site,
                        $worker,
                        $labour,
                        $now,
                    );
                }

                $this->pauseForStrike($activeLabour, $strikeStartedAt);

                return 'paused';
            }

            if ($activeLabour->pause_reason === ProductionPauseReason::STRIKE) {
                $this->resumeAfterStrike($activeLabour, $run, $now);

                if ($run) {
                    return 'processed';
                }
            }

            if (! $run) {
                if ($activeLabour->stop_requested_at) {
                    $this->finish($activeLabour, $site, $now);

                    return 'finished';
                }

                if ($this->startNextRun($activeLabour, $company, $site, $worker, $labour, $now)) {
                    return 'processed';
                }

                $activeLabour->update(['until' => $now + self::RESOURCE_RETRY_SECONDS]);

                return 'skipped_resources';
            }

            if (($run->due_at?->timestamp ?? PHP_INT_MAX) > $now) {
                return 'processed';
            }

            return $this->completeRun($activeLabour, $run, $company, $site, $worker, $labour, $now);
        });
    }

    private function completeRun(
        LabourActive $activeLabour,
        ProductionRun $run,
        Company $company,
        CompanySite $site,
        CompanyWorker $worker,
        Labour $labour,
        int $now,
    ): string {
        $completedAt = min($now, $run->due_at?->timestamp ?? $now);
        $this->createOutputs($run, $site, $completedAt);
        $run->update(['completed_at' => $completedAt, 'recorded_at' => now()->timestamp]);
        $remaining = (int) $activeLabour->quantity === -1
            ? -1
            : max(0, (int) $activeLabour->quantity - 1);
        $activeLabour->update(['quantity' => $remaining]);

        if ($activeLabour->stop_requested_at || $remaining === 0) {
            $this->finish($activeLabour, $site, $completedAt);

            return 'finished';
        }

        if ($activeLabour->uses_work_calendar) {
            $activeLabour->update(['until' => app(WorkCalendar::class)->nextStart($site, $completedAt)]);

            return 'processed';
        }

        if (! $this->startNextRun($activeLabour, $company, $site, $worker, $labour, $completedAt)) {
            $activeLabour->update(['until' => $now + self::RESOURCE_RETRY_SECONDS]);
        }

        return 'processed';
    }

    private function pauseForStrike(LabourActive $activeLabour, int $strikeStartedAt): void
    {
        if ($activeLabour->pause_reason === ProductionPauseReason::STRIKE) {
            return;
        }

        $activeLabour->update([
            'paused_at' => $strikeStartedAt,
            'pause_reason' => ProductionPauseReason::STRIKE,
        ]);
        $worker = $activeLabour->companyWorker;
        if ($worker?->site) {
            app(SiteEventRecorder::class)->record($worker->site, 'strike', ['worker' => $worker->name, 'task' => $activeLabour->labour?->name], $worker->id, $strikeStartedAt);
        }
    }

    private function resumeAfterStrike(LabourActive $activeLabour, ?ProductionRun $run, int $now): void
    {
        $pausedAt = $activeLabour->paused_at?->timestamp ?? $now;
        $pausedFor = max(0, $now - $pausedAt);

        if ($run) {
            $dueAt = ($run->due_at?->timestamp ?? $now) + $pausedFor;
            $run->update(['due_at' => $dueAt]);
            $activeLabour->until = $dueAt;
        }

        $activeLabour->paused_at = null;
        $activeLabour->pause_reason = null;
        $activeLabour->save();
    }

    public function requestStop(LabourActive $activeLabour, ?int $now = null): string
    {
        $now ??= now()->timestamp;

        return DB::transaction(function () use ($activeLabour, $now) {
            $activeLabour = LabourActive::query()
                ->whereKey($activeLabour->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->firstOrFail();
            $activeLabour->load(['companyWorker.site.company', 'currentRun']);
            $site = $activeLabour->companyWorker?->site;
            $company = $site?->company;

            if (! $company || ! $site) {
                abort(404);
            }

            Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            if ($activeLabour->currentRun) {
                if ($activeLabour->stop_requested_at) {
                    return 'stopping';
                }
                $activeLabour->update(['stop_requested_at' => $now]);
                app(SiteEventRecorder::class)->record($site, 'stopping', ['worker' => $activeLabour->companyWorker->name, 'task' => $activeLabour->labour?->name], $activeLabour->company_worker_id, $now, 'stop:'.$activeLabour->id);

                return 'stopping';
            }

            $this->finish($activeLabour, $site, $now);

            return 'stopped';
        });
    }

    public function maxInstancesByResources(CompanySite $site, Labour $labour): int
    {
        $maximum = PHP_INT_MAX;
        $requirements = collect([
            ...$this->componentSnapshot($labour, 0, 1),
            ...$this->componentSnapshot($labour, 1, 1),
        ])->groupBy('item_id');

        foreach ($requirements as $itemId => $items) {
            $required = max(1, $items->sum('quantity'));
            $available = $this->inventory->available(
                (int) $itemId,
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                InventoryStockState::PRODUCTION->value,
            );
            $maximum = min($maximum, (int) floor($available / $required));
        }

        return $maximum === PHP_INT_MAX ? PHP_INT_MAX : max(0, $maximum);
    }

    private function startNextRun(
        LabourActive $activeLabour,
        Company $company,
        CompanySite $site,
        CompanyWorker $worker,
        Labour $labour,
        int $now,
    ): bool {
        $this->ensureSnapshots($activeLabour, $labour);
        $inputs = $activeLabour->input_items ?? [];

        if (! $this->itemsAvailable($site, $inputs, InventoryStockState::PRODUCTION->value)) {
            return false;
        }

        $run = $this->createRun(
            $activeLabour,
            $company,
            $site,
            $worker,
            $labour,
            $inputs,
            $activeLabour->output_items ?? [],
            $now,
        );
        $this->moveItems(
            $site,
            $inputs,
            InventoryStockState::PRODUCTION->value,
            null,
            $this->context($run, InventoryMutationKind::CONSUMPTION, $now),
        );

        return true;
    }

    private function bootstrapLegacyRun(
        LabourActive $activeLabour,
        Company $company,
        CompanySite $site,
        CompanyWorker $worker,
        Labour $labour,
    ): ProductionRun {
        $this->ensureSnapshots($activeLabour, $labour);

        return ProductionRun::create([
            'labour_active_id' => $activeLabour->id,
            'company_id' => $company->id,
            'company_site_id' => $site->id,
            'company_worker_id' => $worker->id,
            'labour_id' => $labour->id,
            'labour_name' => $labour->name,
            'worker_name' => $worker->name,
            'instances' => $activeLabour->instances,
            'output_state' => $activeLabour->prodas,
            'inputs' => $activeLabour->input_items ?? [],
            'outputs' => $activeLabour->output_items ?? [],
            'started_at' => $activeLabour->since?->timestamp ?? now()->timestamp,
            'due_at' => $activeLabour->until?->timestamp ?? now()->timestamp,
        ]);
    }

    private function createRun(
        LabourActive $activeLabour,
        Company $company,
        CompanySite $site,
        CompanyWorker $worker,
        Labour $labour,
        array $inputs,
        array $outputs,
        int $startedAt,
    ): ProductionRun {
        $duration = max(1, (int) $labour->duration);
        $dueAt = $activeLabour->uses_work_calendar
            ? app(WorkCalendar::class)->completion($site, $startedAt, $duration)
            : $startedAt + $duration;
        $activeLabour->update(['until' => $dueAt]);

        return ProductionRun::create([
            'required_work_seconds' => $activeLabour->uses_work_calendar ? $duration : null,
            'worked_seconds' => 0,
            'progress_at' => $activeLabour->uses_work_calendar ? $startedAt : null,
            'labour_active_id' => $activeLabour->id,
            'company_id' => $company->id,
            'company_site_id' => $site->id,
            'company_worker_id' => $worker->id,
            'labour_id' => $labour->id,
            'labour_name' => $labour->name,
            'worker_name' => $worker->name,
            'instances' => $activeLabour->instances,
            'output_state' => $activeLabour->prodas,
            'inputs' => $inputs,
            'outputs' => $outputs,
            'started_at' => $startedAt,
            'due_at' => $dueAt,
        ]);
    }

    private function createOutputs(ProductionRun $run, CompanySite $site, int $now): void
    {
        foreach ($run->outputs as $output) {
            $created = $this->inventory->add(
                (int) $output['item_id'],
                (int) $output['quantity'],
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                $run->output_state,
                $this->context($run, InventoryMutationKind::PRODUCTION, $now),
            );

            if ($created !== (int) $output['quantity']) {
                throw new InsufficientProductionResources('A production output item no longer exists.');
            }
        }
    }

    private function finish(LabourActive $activeLabour, CompanySite $site, int $now): void
    {
        foreach ($activeLabour->tool_items ?? [] as $tool) {
            $this->inventory->take(
                (int) $tool['item_id'],
                (int) $tool['quantity'],
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                InventoryStockState::COMMITTED_TOOL->value,
                InventoryStockState::PRODUCTION->value,
                new InventoryMutationContext(
                    InventoryMutationKind::STATE_CHANGE,
                    InventoryMutationClock::SIMULATION,
                    $now,
                    'labour_active',
                    $activeLabour->id,
                ),
            );
        }

        $activeLabour->update([
            'quantity' => 0,
            'until' => $now,
            'ended_at' => $now,
        ]);
        app(SiteEventRecorder::class)->record($site, 'ended', ['worker' => $activeLabour->companyWorker?->name, 'task' => $activeLabour->labour?->name], $activeLabour->company_worker_id, $now, 'assignment-ended:'.$activeLabour->id);
    }

    private function processScheduled(LabourActive $task, CompanySite $site, CompanyWorker $worker, Labour $labour, int $now): string
    {
        $calendar = app(WorkCalendar::class);
        $run = $task->currentRun()->first();
        $strikeAt = $worker->strikeStartedAt() ?? $now;
        $striking = $worker->isOnStrikeAt($now);
        if ($task->paused_at) {
            if ($striking) {
                return 'paused';
            }
            // Payroll invokes this at the actual payment instant, before later catch-up.
            $task->update(['paused_at' => null, 'pause_reason' => null, 'until' => $calendar->nextStart($site, $now)]);
            if ($run) {
                $run->update(['progress_at' => $now]);
            }
            app(SiteEventRecorder::class)->record($site, 'resumed', ['worker' => $worker->name, 'task' => $labour->name], $worker->id, $now);
        }
        $through = $striking ? min($now, $strikeAt) : $now;
        if ($run) {
            $from = (int) $run->progress_at;
            $remaining = max(0, $run->required_work_seconds - $run->worked_seconds);
            $completion = $calendar->completion($site, $from, $remaining);
            if ($completion <= $through) {
                $run->update(['worked_seconds' => $run->required_work_seconds, 'progress_at' => $completion, 'due_at' => $completion]);

                return $this->completeRun($task, $run, $site->company, $site, $worker, $labour, $completion);
            }
            $worked = $run->worked_seconds + $calendar->elapsed($site, $from, max($from, $through));
            $due = $calendar->completion($site, max($from, $through), max(0, $run->required_work_seconds - $worked));
            $run->update(['worked_seconds' => $worked, 'progress_at' => max($from, $through), 'due_at' => $due]);
            $task->update(['until' => $due]);
        } elseif ($task->stop_requested_at) {
            $this->finish($task, $site, $now);

            return 'finished';
        } else {
            // A waiting task retries from its saved checkpoint; never backdate new materials.
            $start = $calendar->nextStart($site, max($task->since->timestamp, $task->until->timestamp));
            if ($start <= $through) {
                $this->ensureSnapshots($task, $labour);
                if ($this->itemsAvailable($site, $task->input_items ?? [], InventoryStockState::PRODUCTION->value)) {
                    $start = $this->resourcesAvailableSince($site, $task->input_items ?? [], $start, $now);
                    $start = $calendar->nextStart($site, $start);
                    if ($start <= $through) {
                        if ($task->waiting_since) {
                            app(SiteEventRecorder::class)->record($site, 'materials_resumed', ['worker' => $worker->name, 'task' => $labour->name], $worker->id, $start);
                            $task->update(['waiting_since' => null]);
                        }
                        $run = $this->createRun($task, $site->company, $site, $worker, $labour, $task->input_items ?? [], $task->output_items ?? [], $start);
                        $this->moveItems($site, $task->input_items ?? [], InventoryStockState::PRODUCTION->value, null, $this->context($run, InventoryMutationKind::CONSUMPTION, $start));

                        return 'processed';
                    }
                } else {
                    if (! $task->waiting_since) {
                        $task->update(['waiting_since' => $start]);
                        app(SiteEventRecorder::class)->record($site, 'waiting', ['worker' => $worker->name, 'task' => $labour->name], $worker->id, $start);
                    }
                    $task->update(['until' => $calendar->nextStart($site, $now + self::RESOURCE_RETRY_SECONDS)]);
                }
            } else {
                $task->update(['until' => $start]);
            }
        }
        if ($striking) {
            $this->pauseForStrike($task, $strikeAt);

            return 'paused';
        }

        return $run ? 'processed' : 'skipped_resources';
    }

    private function resourcesAvailableSince(CompanySite $site, array $inputs, int $start, int $now): int
    {
        foreach ($inputs as $input) {
            $stackable = (bool) Item::findOrFail($input['item_id'])->stackable;
            $quantity = function (?array $state) use ($site, $stackable): int {
                return $state
                    && (int) $state['owner_type'] === PermissionEntityType::COMPANY_SITE->value
                    && (int) $state['owner_id'] === (int) $site->id
                    && (int) $state['wear'] === InventoryStockState::PRODUCTION->value
                    ? ($stackable ? (int) $state['stack'] : 1) : 0;
            };
            $events = InventoryMutation::query()->where('item_id', $input['item_id'])
                ->where('effective_at', '>', $start)->orderBy('effective_at')->orderBy('id')->get()
                ->groupBy('effective_at')->map(fn ($rows) => $rows->sum(fn ($row) => $quantity($row->after_state) - $quantity($row->before_state)));
            $balance = $this->inventory->available($input['item_id'], PermissionEntityType::COMPANY_SITE, $site->id, InventoryStockState::PRODUCTION->value) - $events->sum();
            $balances = [$start => $balance];
            foreach ($events as $at => $delta) {
                $balance += $delta;
                $balances[(int) $at] = $balance;
            }
            // Removing inputs earlier must also preserve every later known stock balance.
            $minimum = PHP_INT_MAX;
            foreach (array_reverse($balances, true) as $at => $balance) {
                $minimum = min($minimum, $balance);
                $balances[$at] = $minimum;
            }
            $availableAt = null;
            foreach ($balances as $at => $balance) {
                if ($at <= $now && $balance >= $input['quantity']) {
                    $availableAt = $at;
                    break;
                }
            }
            if ($availableAt === null) {
                return $now + self::RESOURCE_RETRY_SECONDS;
            }
            $start = max($start, $availableAt);
        }

        return $start;
    }

    private function moveItems(
        CompanySite $site,
        array $items,
        int $fromState,
        ?int $toState,
        InventoryMutationContext $context,
    ): void {
        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $moved = $this->inventory->take(
                (int) $item['item_id'],
                $quantity,
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                $fromState,
                $toState,
                $context,
            );

            if ($moved !== $quantity) {
                throw new InsufficientProductionResources('Production inputs or tools are unavailable.');
            }
        }
    }

    private function itemsAvailable(CompanySite $site, array $items, int $state): bool
    {
        foreach ($items as $item) {
            if ($this->inventory->available(
                (int) $item['item_id'],
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                $state,
            ) < (int) $item['quantity']) {
                return false;
            }
        }

        return true;
    }

    private function ensureSnapshots(LabourActive $activeLabour, Labour $labour): void
    {
        if ($activeLabour->input_items !== null && $activeLabour->output_items !== null && $activeLabour->tool_items !== null) {
            return;
        }

        $activeLabour->update([
            'input_items' => $this->componentSnapshot($labour, 0, $activeLabour->instances),
            'output_items' => $this->componentSnapshot($labour, 2, $activeLabour->instances),
            'tool_items' => $this->componentSnapshot($labour, 1, $activeLabour->instances),
        ]);
        $activeLabour->refresh();
    }

    /** @return list<array{item_id:int,name:string,quantity:int}> */
    private function componentSnapshot(Labour $labour, int $type, int $instances): array
    {
        return $labour->components
            ->where('type', $type)
            ->groupBy('item_id')
            ->map(fn ($components, $itemId) => [
                'item_id' => (int) $itemId,
                'name' => (string) $components->first()?->item?->name,
                'quantity' => $components->sum(fn ($component) => (int) $component->quantity) * $instances,
            ])
            ->values()
            ->all();
    }

    private function availableCapacity(CompanyWorker $worker, Labour $labour): int
    {
        $worker->load('activeLabours.labour');
        $workload = $worker->activeLabours->sum(function (LabourActive $activeLabour) {
            $capacity = (int) ($activeLabour->labour?->workload ?? 0);

            return $capacity > 0 ? (1 / $capacity) * (int) $activeLabour->instances : 0;
        });

        return (int) floor(max(0, 1 - $workload) * max(0, (int) $labour->workload));
    }

    private function context(ProductionRun $run, InventoryMutationKind $kind, int $effectiveAt): InventoryMutationContext
    {
        return new InventoryMutationContext(
            $kind,
            InventoryMutationClock::SIMULATION,
            $effectiveAt,
            'production_run',
            $run->id,
        );
    }
}
