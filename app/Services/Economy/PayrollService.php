<?php

namespace App\Services\Economy;

use App\Data\Economy\InventoryMutationContext;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Services\InventoryService;
use App\Support\Currency;
use App\Support\InventoryMutationClock;
use App\Support\InventoryMutationKind;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    public function __construct(private InventoryService $inventory) {}

    public function pay(CompanySite $site): ?array
    {
        return DB::transaction(function () use ($site) {
            $company = Company::query()->whereKey($site->company_id)->lockForUpdate()->firstOrFail();
            $balance = $this->inventory->available(
                1,
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                InventoryStockState::RESERVED->value,
            );

            if ($balance <= 0) {
                return null;
            }

            $paid = [
                'paid' => 0,
                'sumpaid' => 0,
                'unpaid' => 0,
                'months' => 0,
            ];

            $workers = $site->workers()
                ->orderBy('paid')
                ->lockForUpdate()
                ->get();

            $payroll = [];

            foreach ($workers as $worker) {
                $this->settleProduction($worker);
                ['months' => $months] = $this->owedSalaryDetails($worker);

                if ($months === 0) {
                    continue;
                }

                $payroll[$worker->id] = [
                    'worker' => $worker,
                    'paid_at' => $worker->paid?->timestamp ?? now()->timestamp,
                    'monthly_salary' => $this->monthlySalary($worker),
                    'months_remaining' => $months,
                    'months_paid' => 0,
                ];
            }

            $remainingBalance = $balance;

            while (true) {
                $nextWorkerId = null;

                foreach ($payroll as $workerId => $entry) {
                    if ($entry['months_remaining'] < 1 || $entry['monthly_salary'] > $remainingBalance) {
                        continue;
                    }

                    if ($nextWorkerId === null
                        || $entry['paid_at'] < $payroll[$nextWorkerId]['paid_at']
                        || ($entry['paid_at'] === $payroll[$nextWorkerId]['paid_at'] && $workerId < $nextWorkerId)
                    ) {
                        $nextWorkerId = $workerId;
                    }
                }

                if ($nextWorkerId === null) {
                    break;
                }

                $monthlySalary = $payroll[$nextWorkerId]['monthly_salary'];
                $payroll[$nextWorkerId]['paid_at'] += CompanyWorker::SALARY_PERIOD_SECONDS;
                $payroll[$nextWorkerId]['months_remaining']--;
                $payroll[$nextWorkerId]['months_paid']++;
                $remainingBalance -= $monthlySalary;
                $paid['sumpaid'] += $monthlySalary;
                $paid['months']++;
            }

            foreach ($payroll as $entry) {
                if ($entry['months_paid'] > 0) {
                    $entry['worker']->update(['paid' => $entry['paid_at']]);
                    $this->settleProduction($entry['worker']->fresh());
                    $paid['paid']++;
                }

                if ($entry['months_remaining'] > 0) {
                    $paid['unpaid']++;
                }
            }

            if ($paid['sumpaid'] > 0) {
                $debited = $this->inventory->debitStack(
                    1,
                    $paid['sumpaid'],
                    PermissionEntityType::COMPANY_SITE,
                    $site->id,
                    InventoryStockState::RESERVED->value,
                    $this->simulationContext(InventoryMutationKind::CONSUMPTION, 'company_site', $site->id),
                );

                throw_unless($debited === $paid['sumpaid'], \RuntimeException::class, 'The payroll balance changed during payment.');
                $paymentId = DB::table('company_payroll_payments')->insertGetId([
                    'company_site_id' => $site->id, 'actor_user_id' => auth()->id(),
                    'amount' => $paid['sumpaid'], 'paid_at' => now()->timestamp,
                ]);
                $allocations = [];
                foreach ($payroll as $entry) {
                    if ($entry['months_paid'] < 1) {
                        continue;
                    }
                    $amount = $entry['months_paid'] * $entry['monthly_salary'];
                    DB::table('company_payroll_allocations')->insert([
                        'payment_id' => $paymentId, 'worker_id' => $entry['worker']->id,
                        'worker_name' => $entry['worker']->name, 'periods' => $entry['months_paid'],
                        'amount' => $amount, 'covered_until' => $entry['paid_at'],
                        'covered_from' => $entry['paid_at'] - $entry['months_paid'] * CompanyWorker::SALARY_PERIOD_SECONDS,
                    ]);
                    $allocations[] = ['worker' => $entry['worker']->name, 'periods' => $entry['months_paid'], 'amount' => $amount];
                }
                app(SiteEventRecorder::class)->record($site, 'payroll', ['payment_id' => $paymentId, 'amount' => $paid['sumpaid'], 'allocations' => $allocations], key: 'payroll:'.$paymentId);
            }

            return $paid;
        });

    }

    public function owedSalary(CompanyWorker $worker): int
    {
        return $this->owedSalaryDetails($worker)['owed'];
    }

    private function settleProduction(CompanyWorker $worker): void
    {
        foreach ($worker->activeLabours()->where('uses_work_calendar', true)->get() as $task) {
            for ($pass = 0; $pass < 500; $pass++) {
                $result = app(ProductionService::class)->process($task, now()->timestamp);
                $task->refresh();
                if ($task->ended_at || $task->paused_at || $task->until->timestamp > now()->timestamp || $result === 'skipped_resources') {
                    break;
                }
            }
            if ($pass === 500) {
                throw new \RuntimeException('Production catch-up must finish before wages can be paid.');
            }
        }
    }

    private function simulationContext(InventoryMutationKind $kind, string $sourceType, int $sourceId): InventoryMutationContext
    {
        return new InventoryMutationContext(
            $kind,
            InventoryMutationClock::SIMULATION,
            now()->timestamp,
            $sourceType,
            $sourceId,
        );
    }

    /**
     * @return array{months:int,owed:int}
     */
    public function owedSalaryDetails(CompanyWorker $worker): array
    {
        $paidAt = $worker->paid?->timestamp ?? now()->timestamp;
        $months = (int) floor((now()->timestamp - $paidAt) / 2592000);

        if ($months <= 0) {
            return ['months' => 0, 'owed' => 0];
        }

        return ['months' => $months, 'owed' => $months * $this->monthlySalary($worker)];
    }

    public function monthlySalary(CompanyWorker $worker): int
    {
        $salary = (int) $worker->type === 1 ? 3 : (int) $worker->type + 1;

        return Currency::TEN_PER_TUK * $salary;
    }
}
