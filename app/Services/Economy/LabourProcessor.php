<?php

namespace App\Services\Economy;

use App\Models\Economy\CompanyWorker;
use App\Models\Economy\LabourActive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LabourProcessor
{
    private const MAX_EVENTS_PER_PASS = 500;

    private const PROCESS_LOCK_SECONDS = 300;

    public function __construct(private ProductionService $production, private FreightService $freight) {}

    public function processDue(?int $now = null): array
    {
        $now ??= now()->timestamp;
        $stats = $this->emptyStats();
        $lock = Cache::lock('economy:labour-processing', self::PROCESS_LOCK_SECONDS);

        if (! $lock->get()) {
            $stats['busy'] = true;

            return $stats;
        }

        try {
            if (! (int) DB::selectOne("SELECT GET_LOCK('drakestrin-labour', 0) AS acquired")->acquired) {
                $stats['busy'] = true;

                return $stats;
            }
            if (DB::table('economy_calendar_state')->where('id', 1)->value('status') === 'activating') {
                $stats['busy'] = true;

                return $stats;
            }

            return $this->processDueEvents($now, $stats);
        } finally {
            DB::selectOne("SELECT RELEASE_LOCK('drakestrin-labour')");
            $lock->release();
        }
    }

    public function activationPass(int $cutoff): array
    {
        return $this->processDueEvents($cutoff, $this->emptyStats());
    }

    private function processDueEvents(int $now, array $stats): array
    {
        $blockedIds = [];
        $leg = $this->freight->nextDue($now);

        for ($event = 0; $event < self::MAX_EVENTS_PER_PASS; $event++) {
            $activeLabour = $this->dueQuery($now)
                ->when($blockedIds !== [], fn (Builder $query) => $query->whereNotIn('id', $blockedIds))
                ->orderBy('until')
                ->orderBy('id')
                ->first();

            if ($leg && (! $activeLabour || $leg->due_at <= $activeLabour->until->timestamp)) {
                $this->freight->arrive($leg);
                $stats['freight_arrivals']++;
                $leg = $this->freight->nextDue($now);

                continue;
            }

            if (! $activeLabour) {
                return $stats;
            }

            $result = $this->production->process($activeLabour, $now);
            $stats[$result]++;

            if ($result === 'skipped_resources') {
                $blockedIds[] = $activeLabour->id;
            }
        }

        $stats['limit_reached'] = $this->dueQuery($now)->exists() || $this->freight->nextDue($now) !== null;

        return $stats;
    }

    private function dueQuery(int $now): Builder
    {
        $strikeCutoff = $now - (CompanyWorker::STRIKE_AFTER_PERIODS * CompanyWorker::SALARY_PERIOD_SECONDS);

        return LabourActive::query()
            ->whereNull('ended_at')
            ->whereHas('companyWorker.company')
            ->whereHas('labour')
            ->where(function (Builder $query) use ($now, $strikeCutoff) {
                $query
                    ->where(function (Builder $query) use ($now) {
                        $query->whereNull('paused_at')->where('until', '<=', $now);
                    })
                    ->orWhere(function (Builder $query) use ($strikeCutoff) {
                        $query->whereNull('paused_at')->whereHas('companyWorker', function (Builder $query) use ($strikeCutoff) {
                            $query->whereNull('paid')->orWhere('paid', '<=', $strikeCutoff);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($strikeCutoff) {
                        $query->whereNotNull('paused_at')->whereHas('companyWorker', function (Builder $query) use ($strikeCutoff) {
                            $query->whereNotNull('paid')->where('paid', '>', $strikeCutoff);
                        });
                    });
            });
    }

    private function emptyStats(): array
    {
        return [
            'processed' => 0,
            'finished' => 0,
            'freight_arrivals' => 0,
            'paused' => 0,
            'skipped_resources' => 0,
            'limit_reached' => false,
            'busy' => false,
        ];
    }
}
