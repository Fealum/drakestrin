<?php

namespace Tests\Unit;

use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanySiteSchedule;
use App\Services\Economy\WorkCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class WorkCalendarTest extends TestCase
{
    private function site(int $hour = 8): CompanySite
    {
        $site = new CompanySite;
        $site->setRelation('schedules', collect([new CompanySiteSchedule(['effective_date' => '2000-01-01', 'start_hour' => $hour])]));

        return $site;
    }

    private function at(string $time): int
    {
        return CarbonImmutable::parse($time, WorkCalendar::ZONE)->timestamp;
    }

    public function test_multiday_work_and_exact_shift_boundaries(): void
    {
        $calendar = new WorkCalendar;
        $site = $this->site();
        $this->assertSame($this->at('2026-11-12 10:00'), $calendar->completion($site, $this->at('2026-11-11 14:00'), 14400));
        $this->assertSame($this->at('2026-11-11 16:00'), $calendar->completion($site, $this->at('2026-11-11 14:00'), 7200));
        $this->assertSame($this->at('2026-11-12 08:00'), $calendar->nextStart($site, $this->at('2026-11-11 16:00')));
        $this->assertSame(0, $calendar->elapsed($site, $this->at('2026-11-11 16:00'), $this->at('2026-11-12 08:00')));
        $this->assertSame(57600, $calendar->elapsed($site, $this->at('2026-11-11 00:00'), $this->at('2026-11-13 00:00')));
    }

    public function test_overnight_shift_belongs_to_start_date(): void
    {
        $calendar = new WorkCalendar;
        $site = $this->site(22);
        $this->assertSame($this->at('2026-11-12 01:00'), $calendar->completion($site, $this->at('2026-11-11 23:00'), 7200));
        $this->assertSame($this->at('2026-11-12 22:00'), $calendar->nextStart($site, $this->at('2026-11-12 06:00')));
    }

    public function test_daylight_saving_normalizes_missing_hour_and_chooses_first_repeated_hour(): void
    {
        $calendar = new WorkCalendar;
        [$spring, $springEnd] = $calendar->shift($this->site(2), '2026-03-29');
        $this->assertSame('2026-03-29 03:00 +02:00', $calendar->local($spring)->format('Y-m-d H:i P'));
        $this->assertSame(28800, $springEnd - $spring);
        [$autumn, $autumnEnd] = $calendar->shift($this->site(2), '2026-10-25');
        $this->assertSame('2026-10-25 02:00 +02:00', $calendar->local($autumn)->format('Y-m-d H:i P'));
        $this->assertSame(28800, $autumnEnd - $autumn);
    }

    public function test_old_and_new_schedules_apply_to_their_own_dates(): void
    {
        $calendar = new WorkCalendar;
        $site = $this->site();
        $site->schedules->push(new CompanySiteSchedule(['effective_date' => '2026-11-12', 'start_hour' => 10]));
        $this->assertSame($this->at('2026-11-11 08:00'), $calendar->shift($site, '2026-11-11')[0]);
        $this->assertSame($this->at('2026-11-12 10:00'), $calendar->shift($site, '2026-11-12')[0]);
    }
}
