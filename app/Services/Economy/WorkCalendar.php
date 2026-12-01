<?php

namespace App\Services\Economy;

use App\Models\Economy\CompanySite;
use Carbon\CarbonImmutable;

class WorkCalendar
{
    public const ZONE = 'Europe/Berlin';

    public const DAILY_SECONDS = 28800;

    public function local(int $at): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($at, self::ZONE);
    }

    /** @return array{int,int} */
    public function shift(CompanySite $site, string $date): array
    {
        $schedule = $site->schedules->where('effective_date', '<=', $date)->sortByDesc('effective_date')->first();
        $hour = $schedule?->start_hour ?? 8;
        // Resolve local wall time explicitly: first occurrence on autumn's repeated hour.
        $wall = strtotime(sprintf('%s %02d:00:00 UTC', $date, $hour));
        $zone = new \DateTimeZone(self::ZONE);
        $matches = [];
        foreach ($zone->getTransitions($wall - 172800, $wall + 172800) as $transition) {
            $candidate = $wall - $transition['offset'];
            if ($this->local($candidate)->format('Y-m-d H:i') === sprintf('%s %02d:00', $date, $hour)) {
                $matches[] = $candidate;
            }
        }
        $start = $matches ? min($matches) : CarbonImmutable::parse(sprintf('%s %02d:00', $date, $hour), self::ZONE)->timestamp;

        return [$start, $start + self::DAILY_SECONDS];
    }

    /** @return \Generator<array{int,int}> */
    public function intervals(CompanySite $site, int $from, int $through): \Generator
    {
        $date = $this->local($from)->startOfDay()->subDay();
        $last = $this->local($through)->startOfDay();
        while ($date <= $last) {
            [$start, $end] = $this->shift($site, $date->toDateString());
            if ($end > $from && $start < $through) {
                yield [max($from, $start), min($through, $end)];
            }
            $date = $date->addDay();
        }
    }

    public function elapsed(CompanySite $site, int $from, int $through): int
    {
        $seconds = 0;
        foreach ($this->intervals($site, $from, max($from, $through)) as [$start, $end]) {
            $seconds += $end - $start;
        }

        return $seconds;
    }

    public function nextStart(CompanySite $site, int $at): int
    {
        $date = $this->local($at)->startOfDay()->subDay();
        for ($i = 0; $i < 4; $i++, $date = $date->addDay()) {
            [$start, $end] = $this->shift($site, $date->toDateString());
            if ($end > $at) {
                return max($start, $at);
            }
        }
        throw new \LogicException('No working interval found.');
    }

    public function completion(CompanySite $site, int $from, int $seconds): int
    {
        $cursor = $from;
        while ($seconds > 0) {
            $cursor = $this->nextStart($site, $cursor);
            // The next interval always ends within eight hours.
            foreach ($this->intervals($site, $cursor, $cursor + self::DAILY_SECONDS + 1) as [$start, $end]) {
                $used = min($seconds, $end - $start);
                $seconds -= $used;
                $cursor = $start + $used;
                break;
            }
        }

        return $cursor;
    }
}
