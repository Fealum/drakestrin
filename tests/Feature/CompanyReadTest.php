<?php

namespace Tests\Feature;

use App\Data\Economy\InventoryMutationContext;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Models\Economy\FreightTrip;
use App\Models\Economy\Inventory;
use App\Models\Economy\LabourActive;
use App\Models\Economy\Transfer;
use App\Models\User;
use App\Services\Economy\LabourProcessor;
use App\Services\Economy\FreightService;
use App\Services\Economy\SiteEventRecorder;
use App\Services\InventoryService;
use App\Support\Currency;
use App\Support\FreightTripStatus;
use App\Support\InventoryMutationClock;
use App\Support\InventoryMutationKind;
use App\Support\PermissionEntityType;
use Carbon\Carbon;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyReadTest extends TestCase
{
    public function test_freight_preserves_unique_cargo_and_catches_up_both_legs_once(): void
    {
        [$destination, $carrier, $stack] = $this->freightFixture();
        $toolData = [
            'item_id' => $this->toolItemId, 'stack' => 0, 'wear' => 500,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value, 'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp, 'data' => 'engraved',
        ];
        $tool = DB::table('inventories')->insertGetId($toolData);
        $matchingTool = DB::table('inventories')->insertGetId($toolData);
        $otherTool = DB::table('inventories')->insertGetId(array_replace($toolData, ['data' => 'different engraving']));
        $this->actingAs(User::findOrFail($this->userId));
        $this->freezeSecond();
        $at = now()->timestamp;
        $this->get(route('company.view', $this->companyId))->assertOk()->assertSee('Fuhrleute')->assertSee('Frachtfahrt beginnen');
        $dispatch = route('company.freight.dispatch', [$this->companyId, $this->companySiteId]);
        $this->get(route('company.worker', $carrier))->assertOk()
            ->assertSee('Frachtfahrt beginnen')
            ->assertSee('action="'.$dispatch.'"', false)
            ->assertSee('type="hidden" name="worker_id" value="'.$carrier.'"', false)
            ->assertSee('name="cargo_quantity['.$tool.']"', false)
            ->assertDontSee('name="cargo['.$matchingTool.']"', false)
            ->assertSee('name="cargo['.$otherTool.']"', false)
            ->assertDontSee('Arbeit zuweisen');
        $this->post(route('company.assign_labour', $carrier), [
            'labour' => $this->labourId, 'quantity' => 0, 'quantity_count' => 1,
            'instances' => 1, 'prodas' => -2, 'assignlabour' => 1,
        ])->assertForbidden();
        $this->post($dispatch, [
            'destination_id' => $destination, 'worker_id' => $carrier, 'cargo' => [$stack => 1, $tool => 1],
            'cargo_quantity' => [$stack => '2', $tool => '2'],
        ])->assertSessionHasNoErrors()->assertRedirectContains('#site-'.$this->companySiteId);

        $trip = FreightTrip::query()->where('worker_id', $carrier)->sole();
        $this->assertDatabaseHas('inventories', ['id' => $stack, 'stack' => 1, 'owner_id' => $this->companySiteId]);
        $this->assertDatabaseHas('inventories', ['id' => $tool, 'owner_id' => $trip->id, 'owner_type' => PermissionEntityType::FREIGHT_TRIP->value]);
        $this->assertDatabaseHas('inventories', ['id' => $matchingTool, 'owner_id' => $trip->id, 'owner_type' => PermissionEntityType::FREIGHT_TRIP->value]);
        $this->assertDatabaseHas('inventories', ['id' => $otherTool, 'owner_id' => $this->companySiteId, 'owner_type' => PermissionEntityType::COMPANY_SITE->value]);
        $this->assertDatabaseMissing('inventories', ['item_id' => $this->itemId, 'owner_id' => $destination, 'owner_type' => PermissionEntityType::COMPANY_SITE->value]);
        $this->post(route('company.fire', $carrier))->assertRedirect(route('company.worker', $carrier));
        $this->delete(route('company.site.destroy', [$this->companyId, $destination]))->assertSessionHasErrors('site');
        $this->assertDatabaseHas('company_sites', ['id' => $destination]);
        $this->get(route('company.view', $this->companyId))->assertOk()->assertSee('Auf Frachtfahrt');

        $due = $at + FreightService::LEG_HOURS * 3600;
        $processor = app(LabourProcessor::class);
        $this->assertSame(0, $processor->processDue($due - 1)['freight_arrivals']);
        $this->assertSame(2, $processor->processDue($due + FreightService::LEG_HOURS * 3600)['freight_arrivals']);
        $this->assertSame(0, $processor->processDue($due + FreightService::LEG_HOURS * 3600)['freight_arrivals']);
        $this->assertSame(FreightTripStatus::COMPLETED, $trip->refresh()->status);
        $this->assertSame([$due, $due + FreightService::LEG_HOURS * 3600], $trip->legs()->orderBy('position')->pluck('arrived_at')->all());
        $this->assertDatabaseHas('inventories', ['id' => $tool, 'owner_id' => $destination,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value, 'wear' => 500, 'data' => 'engraved', 'timelastvalue' => $this->timestamp]);
        $this->assertDatabaseHas('inventories', ['id' => $matchingTool, 'owner_id' => $destination, 'owner_type' => PermissionEntityType::COMPANY_SITE->value]);
        $this->assertDatabaseHas('inventories', ['item_id' => $this->itemId, 'owner_id' => $destination, 'owner_type' => PermissionEntityType::COMPANY_SITE->value, 'stack' => 2]);
        $this->assertTrue($trip->cargo()->doesntExist());
        $this->assertDatabaseHas('company_site_events', ['company_site_id' => $destination, 'kind' => 'freight_arrived', 'effective_at' => $due, 'actor_user_id' => null]);
    }

    public function test_waiting_carrier_can_bring_cargo_home_once(): void
    {
        [$destination, $carrier, $stack] = $this->freightFixture();
        $this->actingAs(User::findOrFail($this->userId));
        $this->freezeSecond();
        $dispatch = route('company.freight.dispatch', [$this->companyId, $this->companySiteId]);
        $data = ['destination_id' => $destination, 'worker_id' => $carrier, 'cargo' => [$stack => 1], 'wait_for_return_cargo' => 1];
        $this->post($dispatch, $data)->assertSessionHasNoErrors();
        $this->post($dispatch, $data)->assertSessionHasErrors('worker_id');

        $trip = FreightTrip::query()->where('worker_id', $carrier)->sole();
        $this->travel(FreightService::LEG_HOURS + 1)->hours();
        config(['economy.process_labour_on_request' => true]);
        Cache::forget('economy:labour-request-processing');
        $this->get(route('company.view', $this->companyId))->assertOk()->assertSee('Rückfahrt vorbereiten');
        $this->assertSame(FreightTripStatus::WAITING, $trip->refresh()->status);
        config(['economy.process_labour_on_request' => false]);

        $returnCargo = DB::table('inventories')->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $destination)->where('item_id', $this->itemId)->value('id');
        $return = route('company.freight.return', [$this->companyId, $destination, $trip]);
        $this->actingAs(User::findOrFail($this->otherUserId))->post($return, ['cargo' => [$returnCargo => 1]])->assertForbidden();
        $this->actingAs(User::findOrFail($this->userId))->post($return, ['cargo' => [$returnCargo => 1]])->assertSessionHasNoErrors();
        $this->post($return)->assertSessionHasErrors('cargo');
        $this->travel(FreightService::LEG_HOURS)->hours();
        app(LabourProcessor::class)->processDue();
        $this->assertSame(FreightTripStatus::COMPLETED, $trip->refresh()->status);
        $this->assertDatabaseHas('inventories', ['id' => $returnCargo, 'owner_id' => $this->companySiteId, 'stack' => 1]);
    }

    public function test_freight_refuses_invalid_cargo_and_striking_workers_without_removing_stock(): void
    {
        [$destination, $carrier, $stack] = $this->freightFixture();
        $this->actingAs(User::findOrFail($this->userId));
        $dispatch = route('company.freight.dispatch', [$this->companyId, $this->companySiteId]);
        $data = ['destination_id' => $destination, 'worker_id' => $carrier];
        $this->post($dispatch, $data + ['cargo' => [$stack => 1], 'cargo_quantity' => [$stack => '4']])->assertSessionHasErrors('cargo');
        $this->post($dispatch, $data + ['cargo' => []])->assertSessionHasErrors('cargo');
        $this->post($dispatch, ['destination_id' => $this->companySiteId] + $data + ['cargo' => [$stack => 1]])->assertSessionHasErrors('destination_id');
        DB::table('inventories')->where('id', $stack)->update(['wear' => -2]);
        $this->get(route('company.worker', $carrier))->assertOk()
            ->assertSee('Keine Waren zum Verladen.')
            ->assertDontSee('name="cargo['.$stack.']"', false);
        $this->post($dispatch, $data + ['cargo' => [$stack => 1]])->assertSessionHasErrors('cargo');
        DB::table('company_workers')->where('id', $carrier)->update(['paid' => now()->subDays(100)->timestamp]);
        $this->post($dispatch, $data + ['cargo' => [$stack => 1]])->assertSessionHasErrors('worker_id');
        $this->assertDatabaseMissing('freight_trips', ['worker_id' => $carrier]);
        $this->assertDatabaseHas('inventories', ['id' => $stack, 'owner_id' => $this->companySiteId, 'stack' => 3]);
        $this->get(route('company.worker', $carrier))->assertOk()
            ->assertSee('Wegen Streik kann keine Fahrt begonnen werden.')
            ->assertDontSee('Frachtfahrt beginnen');
    }

    private function freightFixture(): array
    {
        $location = \App\Models\Territory\Location::factory()->create(['name' => $this->prefix.'_freight']);
        $destination = CompanySite::create(['company_id' => $this->companyId, 'location_id' => $location->id, 'name' => 'Zielbetrieb']);
        $carrier = CompanyWorker::create(['company_id' => $this->companyId, 'company_site_id' => $this->companySiteId,
            'name' => $this->prefix.'_carrier', 'type' => CompanyWorker::CARRIER_TYPE, 'hired' => now(), 'paid' => now()]);
        $stack = DB::table('inventories')->where('item_id', $this->itemId)->value('id');
        DB::table('inventories')->where('id', $stack)->update(['wear' => -1]);

        return [$destination->id, $carrier->id, $stack];
    }

    public function test_resolving_a_provisional_site_does_not_grant_work_for_its_unresolved_past(): void
    {
        DB::table('company_sites')->where('id', $this->companySiteId)->update(['location_id' => null]);
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->update(['uses_work_calendar' => true]);
        $this->actingAs(User::findOrFail($this->userId))
            ->put(route('company.site.update', ['company' => $this->companyId, 'site' => $this->companySiteId]), [
                'name' => 'Hauptstandort', 'location_id' => $this->locationId,
            ])->assertRedirect();
        $this->assertGreaterThanOrEqual(now()->timestamp, (int) DB::table('labour_actives')->where('company_worker_id', $this->workerId)->value('until'));
    }

    public function test_employee_submission_preserves_the_active_site(): void
    {
        $this->actingAs(User::findOrFail($this->userId))
            ->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/4')
            ->assertRedirect(url('/company/view/'.$this->companyId).'#site-'.$this->companySiteId);
    }

    public static function receiptCases(): array
    {
        return ['already supplied' => [false, 10], 'needs delivery' => [true, 13]];
    }

    #[DataProvider('receiptCases')]
    public function test_receipts_only_delay_production_that_needs_them(bool $needsDelivery, int $finishHour): void
    {
        $this->prepareAssignableLabour();
        DB::table('inventories')->where('item_id', $this->itemId)->where('owner_id', $this->companySiteId)->update(['stack' => $needsDelivery ? 2 : 10]);
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        $this->travelTo(Carbon::parse('2026-11-11 08:00', 'Europe/Berlin'));
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('labours')->where('id', $this->labourId)->update(['duration' => 3600]);
        DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'active']);
        try {
            $this->actingAs(User::findOrFail($this->userId))->post('/company/worker/'.$this->workerId, [
                'labour' => $this->labourId, 'quantity' => 0, 'quantity_count' => 2, 'instances' => 1, 'prodas' => -2, 'assignlabour' => 1,
            ])->assertRedirect();
            $this->travelTo(Carbon::parse('2026-11-11 12:00', 'Europe/Berlin'));
            app(InventoryService::class)->add($this->itemId, 20, PermissionEntityType::COMPANY_SITE, $this->companySiteId, -2,
                new InventoryMutationContext(InventoryMutationKind::ADJUSTMENT, InventoryMutationClock::SIMULATION, now()->timestamp, 'company_site', $this->companySiteId));
            $this->travelTo(now()->addHour());
            app(LabourProcessor::class)->processDue();
            $runs = DB::table('production_runs')->where('company_worker_id', $this->workerId)->orderBy('id')->pluck('completed_at');
            $this->assertCount(2, $runs);
            $this->assertSame(Carbon::parse('2026-11-11 '.$finishHour.':00', 'Europe/Berlin')->timestamp, (int) $runs->last());
        } finally {
            $this->travelBack();
            DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'inactive']);
        }
    }

    public function test_employee_query_count_does_not_grow_with_workforce(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $url = '/company/view/'.$this->companyId;
        $this->get($url)->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get($url)->assertOk();
        $small = count(DB::getQueryLog());
        $worker = DB::table('company_workers')->where('id', $this->workerId)->first();
        for ($i = 0; $i < 20; $i++) {
            $data = (array) $worker;
            unset($data['id']);
            $data['name'] = $this->prefix.'_extra_'.$i;
            DB::table('company_workers')->insert($data);
        }
        DB::flushQueryLog();
        $this->get($url)->assertOk();
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($small + 2, $large);
    }

    public function test_worker_roster_illustrates_recipes_without_losing_saved_quantities(): void
    {
        $this->prepareAssignableLabour();
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('company.view', $this->companyId);
        $response = $this->get($url)->assertOk()
            ->assertSee('title="2 × '.$this->prefix.'_item"', false)
            ->assertSee('class="company-recipe-process"', false)
            ->assertSee('images/item/1.png', false);
        $this->assertMatchesRegularExpression('/<small>\s*Lohn bezahlt bis <time\b/', $response->getContent());

        LabourActive::query()->where('company_worker_id', $this->workerId)->firstOrFail()->update([
            'input_items' => [['item_id' => $this->itemId, 'name' => 'Gespeichertes Material', 'quantity' => 7]],
            'tool_items' => [],
            'output_items' => [['item_id' => 0, 'name' => 'Historisches Erzeugnis', 'quantity' => 2]],
        ]);
        $this->get($url)->assertOk()
            ->assertSee('title="7 × Gespeichertes Material"', false)
            ->assertSee('2 × Historisches Erzeugnis')
            ->assertDontSee('title="2 × '.$this->prefix.'_item"', false)
            ->assertDontSee('title="1 × '.$this->prefix.'_tool"', false);
    }

    public function test_site_events_are_idempotent_and_transactional(): void
    {
        $site = CompanySite::findOrFail($this->companySiteId);
        $events = app(SiteEventRecorder::class);
        $key = $this->prefix.'_operation';
        $events->record($site, 'hired', ['worker' => 'Wayront'], $this->workerId, key: $key);
        $events->record($site, 'hired', ['worker' => 'Wayront'], $this->workerId, key: $key);
        $this->assertSame(1, DB::table('company_site_events')->where('operation_key', $key)->count());
        try {
            DB::transaction(function () use ($events, $site, $key) {
                $events->record($site, 'dismissed', ['worker' => 'Wayront'], $this->workerId, key: $key.'_rollback');
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
            $this->assertDatabaseMissing('company_site_events', ['operation_key' => $key.'_rollback']);
        }
    }

    public function test_calendar_strike_payment_resumes_at_payment_time_without_losing_overnight_progress(): void
    {
        $this->prepareAssignableLabour();
        DB::table('inventories')->insert([
            'item_id' => 1, 'stack' => Currency::TEN_PER_TUK * 40, 'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value, 'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp, 'data' => '',
        ]);
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        $this->travelTo(Carbon::parse('2026-11-11 14:00', 'Europe/Berlin'));
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('labours')->where('id', $this->labourId)->update(['duration' => 14400]);
        DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'active']);
        try {
            $this->actingAs(User::findOrFail($this->userId))->post('/company/worker/'.$this->workerId, [
                'labour' => $this->labourId, 'quantity' => 0, 'quantity_count' => 1, 'instances' => 1, 'prodas' => -2, 'assignlabour' => 1,
            ])->assertRedirect();
            $task = LabourActive::where('company_worker_id', $this->workerId)->whereNull('ended_at')->firstOrFail();
            $strike = Carbon::parse('2026-11-12 08:00', 'Europe/Berlin')->timestamp;
            DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => $strike - 3 * CompanyWorker::SALARY_PERIOD_SECONDS]);
            app(LabourProcessor::class)->processDue($strike);
            $this->assertSame(7200, $task->currentRun()->first()->worked_seconds);
            $this->assertNotNull($task->fresh()->paused_at);
            $this->travelTo(Carbon::parse('2026-11-12 12:00', 'Europe/Berlin'));
            $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay')->assertRedirect();
            $task->refresh();
            $this->assertNull($task->paused_at);
            $this->assertSame(now()->addHours(2)->timestamp, $task->currentRun()->first()->due_at->timestamp);
            $this->assertDatabaseHas('company_payroll_payments', ['company_site_id' => $this->companySiteId]);
            $this->assertDatabaseHas('company_payroll_allocations', ['worker_id' => $this->workerId]);
            $this->travelTo(Carbon::parse('2026-11-12 14:00', 'Europe/Berlin'));
            app(LabourProcessor::class)->processDue();
            $this->assertNotNull($task->fresh()->ended_at);
            $this->assertSame(1, DB::table('company_site_events')->where('company_site_id', $this->companySiteId)->where('kind', 'strike')->count());
            $this->assertSame(1, DB::table('company_site_events')->where('company_site_id', $this->companySiteId)->where('kind', 'resumed')->count());
        } finally {
            $this->travelBack();
            DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'inactive']);
        }
    }

    public function test_activation_preserves_inventory_and_remaining_work_and_is_idempotent(): void
    {
        DB::beginTransaction();
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        $this->travelTo(Carbon::parse('2026-11-11 14:00', 'Europe/Berlin'));
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('labours')->where('id', $this->labourId)->update(['duration' => 14400]);
        try {
            $this->actingAs(User::findOrFail($this->userId))->post('/company/worker/'.$this->workerId, [
                'labour' => $this->labourId, 'quantity' => 0, 'quantity_count' => 1, 'instances' => 1, 'prodas' => -2, 'assignlabour' => 1,
            ])->assertRedirect();
            $task = LabourActive::where('company_worker_id', $this->workerId)->whereNull('ended_at')->firstOrFail();
            $this->travelTo(now()->addHour());
            $inventory = DB::table('inventories')->orderBy('id')->get()->toJson();
            $this->mock(MaintenanceMode::class, function ($mock) {
                $mock->shouldReceive('active')->andReturn(true);
            });
            $this->artisan('economy:activate-work-calendar')->assertSuccessful();
            $task->refresh();
            $run = $task->currentRun;
            $this->assertTrue($task->uses_work_calendar);
            $this->assertSame(3600, $run->worked_seconds);
            $this->assertSame(14400, $run->required_work_seconds);
            $this->assertSame(Carbon::parse('2026-11-12 10:00', 'Europe/Berlin')->timestamp, $run->due_at->timestamp);
            $this->assertSame($inventory, DB::table('inventories')->orderBy('id')->get()->toJson());
            $this->artisan('economy:activate-work-calendar')->assertSuccessful();
            $this->assertSame(1, $task->runs()->count());
        } finally {
            DB::rollBack();
            $this->travelBack();
            DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'inactive', 'cutoff' => null]);
        }
    }

    public function test_overlapping_schedule_revision_rolls_back(): void
    {
        $site = CompanySite::findOrFail($this->companySiteId);
        $site->schedules()->create(['effective_date' => '2000-01-01', 'start_hour' => 23, 'created_at' => now()->timestamp]);
        $this->actingAs(User::findOrFail($this->userId))
            ->post(route('company.site.schedule', ['company' => $this->companyId, 'site' => $site]), ['start_hour' => 2])
            ->assertSessionHasErrors('start_hour');
        $this->assertSame(1, $site->schedules()->count());
    }

    public function test_work_calendar_defers_inputs_and_finishes_across_two_workdays(): void
    {
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        $this->travelTo(Carbon::parse('2026-11-11 20:00', 'Europe/Berlin'));
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('labours')->where('id', $this->labourId)->update(['duration' => 36000]);
        DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'active']);
        try {
            $before = Inventory::where('item_id', $this->itemId)->where('owner_id', $this->companySiteId)->sum('stack');
            $this->actingAs(User::findOrFail($this->userId))->post('/company/worker/'.$this->workerId, [
                'labour' => $this->labourId, 'quantity' => 0, 'quantity_count' => 1, 'instances' => 1, 'prodas' => -2, 'assignlabour' => 1,
            ])->assertRedirect();
            $task = LabourActive::where('company_worker_id', $this->workerId)->whereNull('ended_at')->firstOrFail();
            $this->assertTrue($task->uses_work_calendar);
            $this->assertNull($task->currentRun);
            $this->assertEquals($before, Inventory::where('item_id', $this->itemId)->where('owner_id', $this->companySiteId)->sum('stack'));
            $this->travelTo(Carbon::parse('2026-11-13 10:00', 'Europe/Berlin'));
            app(LabourProcessor::class)->processDue();
            $task->refresh();
            $this->assertNotNull($task->ended_at);
            $run = $task->runs()->firstOrFail();
            $this->assertSame(now()->timestamp, $run->completed_at->timestamp);
            $this->assertSame(36000, $run->worked_seconds);
            $this->assertSame(1, $task->runs()->count());
        } finally {
            DB::table('economy_calendar_state')->where('id', 1)->update(['status' => 'inactive']);
            $this->travelBack();
        }
    }

    public function test_private_site_history_and_pending_schedule_changes(): void
    {
        $site = CompanySite::findOrFail($this->companySiteId);
        $this->actingAs(User::findOrFail($this->userId));
        $url = route('company.site.schedule', ['company' => $this->companyId, 'site' => $site]);
        $this->post($url, ['start_hour' => 24, '_company_dialog' => 'site-'.$site->id.'-schedule'])
            ->assertSessionHasErrors('start_hour')
            ->assertRedirect(route('company.view', $this->companyId).'#site-'.$site->id);
        $this->post($url, ['start_hour' => 10])->assertRedirect();
        $this->post($url, ['start_hour' => 12])->assertRedirect();
        $this->assertSame(1, $site->schedules()->count());
        $this->assertSame(12, $site->schedules()->first()->start_hour);
        $history = route('company.site.history', ['company' => $this->companyId, 'site' => $site]);
        $this->get($history)->assertOk()->assertSee('Arbeitszeit geändert')->assertSee('12:00');
        $this->actingAs(User::findOrFail($this->otherUserId))->get($history)->assertForbidden();
        $this->post($url, ['start_hour' => 5])->assertForbidden();
    }

    public function test_company_journal_and_ledger_show_story_time_without_non_stackable_quantities(): void
    {
        $storyTime = Carbon::parse('1969-12-31 23:32', 'Europe/Berlin')->timestamp;
        $transfer = Transfer::create([
            'sender_type' => PermissionEntityType::COMPANY_SITE->value,
            'sender_id' => $this->companySiteId,
            'recipient_type' => PermissionEntityType::CHARACTER->value,
            'recipient_id' => $this->characterId,
            'acted_by_character_id' => $this->characterId,
            'story_at' => $storyTime,
        ]);
        try {
            $transfer->forceFill(['created_at' => now()->subDay()])->save();
            $transfer->items()->createMany([
                ['item_id' => $this->toolItemId, 'stack' => 0],
                ['item_id' => $this->itemId, 'stack' => 2],
            ]);
            $this->actingAs(User::findOrFail($this->userId));
            $this->get(route('company.view', $this->companyId))->assertOk()
                ->assertSeeInOrder(['>Angestellte</h4>', '>Inventar</h4>', '>Verlauf</h4>', 'Gesamter Verlauf', 'Warenverkehr des Betriebs'], false)
                ->assertSeeInOrder(['Spielzeit:', '31.12.1969', '23:32', 'Übergabe'])
                ->assertSee($this->prefix.'_tool')
                ->assertDontSee($this->prefix.'_tool (0)')
                ->assertSee($this->prefix.'_item (2)')
                ->assertDontSee('Erfasst:');
            $this->get(route('company.site.history', [$this->companyId, $this->companySiteId]))->assertOk()
                ->assertSeeInOrder(['Spielzeit:', '31.12.1969', '23:32', 'Übergabe'])
                ->assertSee($this->prefix.'_tool')
                ->assertDontSee($this->prefix.'_tool (0)')
                ->assertDontSee('Erfasst:');
        } finally {
            $transfer->items()->delete();
            $transfer->delete();
        }
    }

    public function test_employment_mutations_reject_get_requests(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->get('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/4')->assertStatus(405);
        $this->get('/company/fire/'.$this->workerId)->assertStatus(405);
        $this->get('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay')->assertStatus(405);
        $this->assertDatabaseHas('company_workers', ['id' => $this->workerId]);
    }

    public function test_outsider_cannot_see_employee_operations(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));
        $this->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee($this->prefix.'_worker')
            ->assertDontSee($this->prefix.'_labour')
            ->assertDontSee('Arbeitszeit')
            ->assertDontSee('Ausstehende Löhne')
            ->assertDontSee('Handwerker einstellen')
            ->assertDontSee('Lohn bezahlt bis');
        $this->get('/company/worker/'.$this->workerId)->assertForbidden();
    }

    public function test_site_summary_shows_payroll_only_when_wages_are_due_and_a_clerk_is_employed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-24 19:00', 'Europe/Berlin'));
        $this->actingAs(User::findOrFail($this->userId));
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        $page = route('company.view', $this->companyId);
        $this->get($page)->assertOk()
            ->assertSeeInOrder(['Ort', 'Arbeitszeit', 'Feierabend', 'Ausstehende Löhne', 'Standortvertretung'])
            ->assertSee('<time datetime="2026-11-24">24.11.2026</time>', false)
            ->assertDontSee('Beschäftigung und Lohn')
            ->assertDontSee('Löhne auszahlen');

        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->subDays(31)->timestamp]);
        $this->get($page)->assertOk()->assertDontSee('Löhne auszahlen');

        CompanyWorker::factory()->create(['type' => 5, 'company_id' => $this->companyId, 'company_site_id' => $this->companySiteId]);
        $this->get($page)->assertOk()
            ->assertSeeInOrder(['Ausstehende Löhne', 'Löhne auszahlen', 'Standortvertretung'])
            ->assertDontSee('Schreiber einstellen');

        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        $this->get($page)->assertOk()->assertDontSee('Löhne auszahlen');
    }

    private string $prefix;

    private int $userId;

    private int $otherUserId;

    private int $characterId;

    private int $companyId;

    private int $companySiteId;

    private int $workerId;

    private int $itemId;

    private int $toolItemId;

    private int $outputItemId;

    private int $labourId;

    private int $locationId;

    private int $timestamp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['economy.process_labour_on_request' => false]);

        $this->prefix = '000_ct_company_'.substr(str_replace('.', '_', uniqid('', true)), 0, 8);
        $this->timestamp = now()->subDays(10)->timestamp;

        $this->userId = DB::table('users')->insertGetId([
            'name' => $this->prefix.'_owner',
            'password' => 'secret',
            'email' => $this->prefix.'_owner@example.test',
            'regemail' => $this->prefix.'_owner@example.test',
            'regdate' => $this->timestamp,
            'lastvisit' => $this->timestamp,
            'lastactivity' => $this->timestamp,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);

        $this->otherUserId = DB::table('users')->insertGetId([
            'name' => $this->prefix.'_visitor',
            'password' => 'secret',
            'email' => $this->prefix.'_visitor@example.test',
            'regemail' => $this->prefix.'_visitor@example.test',
            'regdate' => $this->timestamp,
            'lastvisit' => $this->timestamp,
            'lastactivity' => $this->timestamp,
            'interests' => '',
            'location' => '',
            'work' => '',
            'usertext' => '',
            'wohnort' => '',
        ]);

        $this->characterId = DB::table('characters')->insertGetId([
            'name' => $this->prefix.'_character',
            'post_count' => 0,
            'regdate' => $this->timestamp,
            'birthday' => 0,
            'interests' => '',
            'location' => '',
            'work' => '',
            'gender' => 0,
            'usertext' => '',
            'user_id' => $this->userId,
        ]);

        $territoryId = (int) DB::table('territories')->value('id');

        $this->locationId = DB::table('locations')->insertGetId([
            'parent_type' => PermissionEntityType::TERRITORY->value,
            'parent_id' => $territoryId,
            'created_by_user_id' => $this->userId,
            'name' => $this->prefix.'_location',
            'description' => '',
            'priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->companyId = DB::table('companies')->insertGetId([
            'name' => $this->prefix.'_company',
            'type' => 2,
            'description' => $this->prefix.'_description',
            'territory_id' => $territoryId,
            'thread_id' => 0,
            'volksgeld' => 0,
        ]);

        DB::table('company_owners')->insert([
            'company_id' => $this->companyId,
            'character_id' => $this->characterId,
            'added_by_user_id' => $this->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->companySiteId = DB::table('company_sites')->insertGetId([
            'company_id' => $this->companyId,
            'location_id' => $this->locationId,
            'name' => 'Hauptstandort',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('companies')->where('id', $this->companyId)->update([
            'headquarters_site_id' => $this->companySiteId,
        ]);

        $this->workerId = DB::table('company_workers')->insertGetId([
            'name' => $this->prefix.'_worker',
            'type' => 3,
            'company_id' => $this->companyId,
            'company_site_id' => $this->companySiteId,
            'hired' => $this->timestamp,
            'paid' => $this->timestamp,
        ]);

        $this->itemId = DB::table('items')->insertGetId([
            'name' => $this->prefix.'_item',
            'stackable' => 1,
            'description' => '',
            'img' => 1,
            'weight' => 1,
            'unit' => '',
        ]);

        $this->toolItemId = DB::table('items')->insertGetId([
            'name' => $this->prefix.'_tool',
            'stackable' => 0,
            'description' => '',
            'img' => 1,
            'weight' => 1,
            'unit' => '',
        ]);

        $this->outputItemId = DB::table('items')->insertGetId([
            'name' => $this->prefix.'_output',
            'stackable' => 1,
            'description' => '',
            'img' => 1,
            'weight' => 1,
            'unit' => '',
        ]);

        DB::table('inventories')->insert([
            'item_id' => $this->itemId,
            'stack' => 3,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $this->labourId = DB::table('labours')->insertGetId([
            'name' => $this->prefix.'_labour',
            'type' => 2,
            'duration' => 120,
            'workload' => 2,
            'benwerkzeug' => '',
            'benrohstoff' => '',
            'ergebnis' => '',
        ]);

        DB::table('labour_actives')->insert([
            'company_worker_id' => $this->workerId,
            'labour_id' => $this->labourId,
            'since' => $this->timestamp,
            'until' => $this->timestamp + 120,
            'prodas' => -2,
            'quantity' => 1,
            'instances' => 1,
            'nextinsta' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $companyIds = DB::table('companies')
            ->where('name', 'like', $this->prefix.'%')
            ->pluck('id');

        $siteIds = DB::table('company_sites')->whereIn('company_id', $companyIds)->pluck('id');
        $freightTripIds = DB::table('freight_trips')->whereIn('home_site_id', $siteIds)->pluck('id');
        DB::table('inventories')->where('owner_type', PermissionEntityType::FREIGHT_TRIP->value)->whereIn('owner_id', $freightTripIds)->delete();
        DB::table('freight_legs')->whereIn('freight_trip_id', $freightTripIds)->delete();
        DB::table('freight_trips')->whereIn('id', $freightTripIds)->delete();
        DB::table('inventories')->where('owner_type', PermissionEntityType::COMPANY_SITE->value)->whereIn('owner_id', $siteIds)
            ->whereIn('item_id', [$this->itemId, $this->toolItemId, $this->outputItemId])->delete();
        $paymentIds = DB::table('company_payroll_payments')->whereIn('company_site_id', $siteIds)->pluck('id');
        DB::table('company_payroll_allocations')->whereIn('payment_id', $paymentIds)->delete();
        DB::table('company_payroll_payments')->whereIn('id', $paymentIds)->delete();
        DB::table('company_site_events')->whereIn('company_id', $companyIds)->delete();
        DB::table('company_site_schedules')->whereIn('company_site_id', $siteIds)->delete();

        DB::table('company_representatives')->whereIn('company_id', $companyIds)->delete();
        DB::table('company_role_events')->whereIn('company_id', $companyIds)->delete();
        DB::table('company_owners')->whereIn('company_id', $companyIds)->delete();
        DB::table('companies')->whereIn('id', $companyIds)->update(['headquarters_site_id' => null]);
        DB::table('company_sites')->whereIn('company_id', $companyIds)->delete();
        DB::table('locations')->where('name', 'like', $this->prefix.'%')->delete();
        DB::table('inventory_mutations')->whereIn('item_id', [$this->itemId, $this->toolItemId, $this->outputItemId])->delete();
        DB::table('production_runs')->where('company_id', $this->companyId)->delete();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('labour_components')
            ->where('labour_id', $this->labourId)
            ->orWhereIn('item_id', [$this->itemId, $this->toolItemId, $this->outputItemId])
            ->delete();
        DB::table('labours')->where('id', $this->labourId)->delete();
        DB::table('inventories')->where('owner_id', $this->companySiteId)->where('owner_type', PermissionEntityType::COMPANY_SITE->value)->delete();
        DB::table('items')->whereIn('id', [$this->itemId, $this->toolItemId, $this->outputItemId])->delete();
        DB::table('company_workers')->where('company_id', $this->companyId)->delete();
        DB::table('companies')->whereIn('id', $companyIds)->delete();
        DB::table('permissions')->where('recipient_type', PermissionEntityType::USER->value)->where('recipient_id', $this->userId)->delete();
        DB::table('characters')->where('name', 'like', $this->prefix.'%')->delete();
        DB::table('onlines')->whereIn('user_id', [$this->userId, $this->otherUserId])->delete();
        DB::table('users')->whereIn('id', [$this->userId, $this->otherUserId])->delete();
        Cache::forget('user_permits:'.$this->userId);
        Cache::forget('user_permissions:'.$this->userId);

        parent::tearDown();
    }

    public function test_owner_can_create_and_edit_company_at_location(): void
    {

        $this->actingAs(User::findOrFail($this->userId))
            ->get('/company/create')
            ->assertOk()
            ->assertSee('Betrieb gründen');

        $this->post('/company', [
            'name' => $this->prefix.'_new_company',
            'sector' => 3,
            'owner_character_id' => $this->characterId,
            'location_mode' => 'existing',
            'location_id' => $this->locationId,
            'description' => "Kurz\n\nLang",
        ])
            ->assertRedirect();

        $companyId = (int) DB::table('companies')
            ->where('name', $this->prefix.'_new_company')
            ->value('id');

        $this->assertDatabaseHas('company_sites', [
            'company_id' => $companyId,
            'location_id' => $this->locationId,
            'name' => 'Hauptstandort',
        ]);
        $this->assertSame(
            (int) DB::table('company_sites')->where('company_id', $companyId)->value('id'),
            (int) DB::table('companies')->where('id', $companyId)->value('headquarters_site_id'),
        );

        $this->get('/company/edit/'.$companyId)
            ->assertOk()
            ->assertSee('Betrieb bearbeiten');

        $this->put('/company/edit/'.$companyId, [
            'name' => $this->prefix.'_renamed_company',
            'sector' => 4,
            'description' => "Neu\n\nNeuer Text",
        ])->assertRedirect('/company/view/'.$companyId);

        $this->assertDatabaseHas('companies', [
            'id' => $companyId,
            'name' => $this->prefix.'_renamed_company',
            'type' => 4,
        ]);
    }

    public function test_company_can_create_its_world_location_and_headquarters_atomically(): void
    {
        $fautheiId = (int) DB::table('territories')->where('type', 5)->value('id');
        $permitId = (int) DB::table('permits')->where('name', 'createlocation')->value('id');
        DB::table('permissions')->insert([
            'recipient_type' => PermissionEntityType::USER->value,
            'recipient_id' => $this->userId,
            'subject_type' => 0,
            'subject_id' => 0,
            'permit_id' => $permitId,
            'value' => 2,
        ]);
        Cache::forget('user_permits:'.$this->userId);
        Cache::forget('user_permissions:'.$this->userId);

        $this->actingAs(User::findOrFail($this->userId));
        $name = $this->prefix.'_new_place_company';
        $this->post('/company', [
            'name' => $name,
            'sector' => 3,
            'owner_character_id' => $this->characterId,
            'location_mode' => 'new',
            'fauthei_id' => $fautheiId,
            'description' => '',
        ])->assertRedirect();

        $company = DB::table('companies')->where('name', $name)->first();
        $location = DB::table('locations')->where('name', $name)->first();
        $site = DB::table('company_sites')->where('company_id', $company->id)->first();

        $this->assertNotNull($location);
        $this->assertSame($fautheiId, (int) $location->parent_id);
        $this->assertSame(PermissionEntityType::TERRITORY->value, (int) $location->parent_type);
        $this->assertSame('Hauptstandort', $site->name);
        $this->assertSame((int) $site->id, (int) $company->headquarters_site_id);
        $this->assertDatabaseHas('company_owners', [
            'company_id' => $company->id,
            'character_id' => $this->characterId,
        ]);
    }

    public function test_sites_use_tabs_and_headquarters_changes_do_not_move_inventory(): void
    {
        $secondLocationId = DB::table('locations')->insertGetId([
            'parent_type' => PermissionEntityType::TERRITORY->value,
            'parent_id' => (int) DB::table('territories')->where('type', 5)->value('id'),
            'created_by_user_id' => $this->userId,
            'name' => $this->prefix.'_second_location',
            'description' => '',
            'priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($this->userId));

        $this->post('/company/'.$this->companyId.'/sites', [
            'name' => 'Sägewerk',
            'location_id' => $secondLocationId,
        ])->assertRedirectContains('/company/view/'.$this->companyId);
        $secondSiteId = (int) DB::table('company_sites')
            ->where('company_id', $this->companyId)
            ->where('location_id', $secondLocationId)
            ->value('id');

        $this->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee('aria-label="Standorte"', false)
            ->assertSee('href="#site-'.$this->companySiteId.'"', false)
            ->assertSee('href="#site-'.$secondSiteId.'"', false)
            ->assertSee('id="site-'.$this->companySiteId.'"', false)
            ->assertSee('id="site-'.$secondSiteId.'"', false)
            ->assertSee('id="site-'.$this->companySiteId.'-representatives-heading">Standortvertretung', false)
            ->assertSee('id="site-'.$secondSiteId.'-representatives-heading">Standortvertretung', false)
            ->assertSee('name="company_site_id" value="'.$this->companySiteId.'"', false)
            ->assertSee('name="company_site_id" value="'.$secondSiteId.'"', false)
            ->assertDontSee('<select name="company_site_id">', false);

        $this->patch('/company/'.$this->companyId.'/sites/'.$secondSiteId.'/headquarters')
            ->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseHas('companies', [
            'id' => $this->companyId,
            'headquarters_site_id' => $secondSiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'item_id' => $this->itemId,
        ]);

        $this->delete('/company/'.$this->companyId.'/sites/'.$this->companySiteId)
            ->assertSessionHasErrors('site');
    }

    public static function relocationCases(): array
    {
        return ['inventory' => [true, false], 'employees' => [false, true], 'empty' => [false, false]];
    }

    #[DataProvider('relocationCases')]
    public function test_site_relocation_is_disabled_when_occupied_but_renaming_remains_possible(bool $inventory, bool $employees): void
    {
        if (! $inventory) {
            DB::table('inventories')->where('owner_type', PermissionEntityType::COMPANY_SITE->value)->where('owner_id', $this->companySiteId)->delete();
        }
        if (! $employees) {
            DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
            DB::table('company_workers')->where('id', $this->workerId)->delete();
        }
        $this->actingAs(User::findOrFail($this->userId));
        $html = $this->get(route('company.view', $this->companyId))->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $selector = $xpath->query('//*[@id="company-edit-site-'.$this->companySiteId.'"]//select[@name="location_id"]')->item(0);
        $this->assertNotNull($selector);
        $this->assertSame($inventory || $employees, $selector->hasAttribute('disabled'));
        if ($inventory || $employees) {
            $hint = 'company-edit-site-'.$this->companySiteId.'-location-hint';
            $this->assertSame($hint, $selector->getAttribute('aria-describedby'));
            $this->assertNotNull($xpath->query('//*[@id="'.$hint.'"]')->item(0));
            $this->assertSame((string) $this->locationId, $xpath->query('//*[@id="company-edit-site-'.$this->companySiteId.'"]//input[@type="hidden" and @name="location_id"]')->item(0)->getAttribute('value'));
        }

        $this->put(route('company.site.update', ['company' => $this->companyId, 'site' => $this->companySiteId]), [
            'name' => 'Umbenannter Standort', 'location_id' => $this->locationId,
        ])->assertSessionHasNoErrors()->assertRedirectContains('#site-'.$this->companySiteId);
        $this->assertDatabaseHas('company_sites', ['id' => $this->companySiteId, 'name' => 'Umbenannter Standort']);

        $location = \App\Models\Territory\Location::factory()->create(['name' => $this->prefix.'_relocation']);
        $response = $this->put(route('company.site.update', ['company' => $this->companyId, 'site' => $this->companySiteId]), [
            'name' => 'Umbenannter Standort', 'location_id' => $location->id,
        ]);
        if ($inventory || $employees) {
            $response->assertSessionHasErrors('location_id');
        } else {
            $response->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('company_sites', ['id' => $this->companySiteId, 'location_id' => $inventory || $employees ? $this->locationId : $location->id]);
    }

    public function test_site_validation_returns_to_the_matching_tab(): void
    {
        $editDialog = 'company-edit-site-'.$this->companySiteId;
        $url = route('company.view', $this->companyId);
        $this->actingAs(User::findOrFail($this->userId))
            ->post(route('company.site.store', $this->companyId), [
                'name' => '', 'location_id' => $this->locationId, '_company_dialog' => 'company-add-site',
            ])
            ->assertSessionHasErrors('name')
            ->assertRedirect($url.'#company-add-site');
        $addPage = $this->get($url)->assertOk()
            ->assertSee('aria-describedby="company-add-site-name-error"', false)
            ->assertDontSee('id="'.$editDialog.'-name-error"', false);
        $this->assertSame(1, substr_count($addPage->getContent(), 'id="company-validation-errors"'));

        $this->put(route('company.site.update', ['company' => $this->companyId, 'site' => $this->companySiteId]), [
            'name' => '', 'location_id' => $this->locationId, '_company_dialog' => $editDialog,
        ])
            ->assertSessionHasErrors('name')
            ->assertRedirect($url.'#site-'.$this->companySiteId);
        $editPage = $this->get($url)->assertOk()
            ->assertSee('aria-describedby="'.$editDialog.'-name-error"', false)
            ->assertDontSee('id="company-add-site-name-error"', false);
        $this->assertSame(1, substr_count($editPage->getContent(), 'id="company-validation-errors"'));

        $fallback = $this->withSession([
            '_old_input' => ['_company_dialog' => 'a-dialog-that-does-not-exist'],
            'errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['name' => 'Standort prüfen.'])),
        ])->get($url)->assertOk()
            ->assertSeeInOrder(['id="company-validation-errors"', 'Standort prüfen.', 'id="company-people"'], false);
        $this->assertSame(1, substr_count($fallback->getContent(), 'id="company-validation-errors"'));
    }

    public function test_owners_are_equal_and_can_only_relinquish_their_own_membership(): void
    {
        $otherCharacterId = $this->createCharacter($this->otherUserId, '_co_owner');
        $this->actingAs(User::findOrFail($this->userId));

        $this->post('/company/'.$this->companyId.'/owners', ['character_id' => $otherCharacterId])
            ->assertRedirectContains('/company/view/'.$this->companyId);
        $otherOwnerId = (int) DB::table('company_owners')
            ->where('company_id', $this->companyId)
            ->where('character_id', $otherCharacterId)
            ->value('id');
        $ownOwnerId = (int) DB::table('company_owners')
            ->where('company_id', $this->companyId)
            ->where('character_id', $this->characterId)
            ->value('id');

        $this->delete('/company/'.$this->companyId.'/owners/'.$otherOwnerId, [
            'confirmed' => 1,
        ])->assertForbidden();

        $this->delete('/company/'.$this->companyId.'/owners/'.$ownOwnerId)
            ->assertSessionHasErrors('confirmed');
        $this->assertDatabaseHas('company_owners', ['id' => $ownOwnerId]);
        $this->delete('/company/'.$this->companyId.'/owners/'.$ownOwnerId, [
            'confirmed' => 1,
        ])->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseMissing('company_owners', ['id' => $ownOwnerId]);
        $this->assertDatabaseHas('company_owners', ['id' => $otherOwnerId]);
        $this->assertSame(1, DB::table('company_owners')->where('company_id', $this->companyId)->count());
        $this->assertDatabaseHas('company_role_events', [
            'company_id' => $this->companyId, 'character_id' => $this->characterId,
            'action' => 'relinquished', 'acted_by_user_id' => $this->userId,
        ]);
        $this->actingAs(User::findOrFail($this->otherUserId))
            ->delete('/company/'.$this->companyId.'/owners/'.$otherOwnerId, ['confirmed' => 1])
            ->assertSessionHasErrors('ownership');
        $this->assertDatabaseHas('company_owners', ['id' => $otherOwnerId]);
    }

    public function test_manager_appointment_hierarchy_and_site_roles_are_enforced(): void
    {
        $managerCharacterId = $this->createCharacter($this->otherUserId, '_hierarchy_manager');
        $foremanCharacterId = $this->createCharacter($this->userId, '_hierarchy_foreman');
        $secondManagerCharacterId = $this->createCharacter($this->userId, '_second_manager');

        $this->actingAs(User::findOrFail($this->userId))
            ->post('/company/'.$this->companyId.'/representatives', [
                'character_id' => $managerCharacterId,
                'role' => 'manager',
            ])->assertRedirectContains('/company/view/'.$this->companyId);

        $this->actingAs(User::findOrFail($this->otherUserId))
            ->post('/company/'.$this->companyId.'/representatives', [
                'character_id' => $secondManagerCharacterId,
                'role' => 'manager',
            ])->assertForbidden();

        $this->post('/company/'.$this->companyId.'/representatives', [
            'character_id' => $foremanCharacterId,
            'role' => 'foreman',
            'company_site_id' => $this->companySiteId,
        ])->assertRedirect(route('company.view', $this->companyId).'#site-'.$this->companySiteId);
        $this->assertDatabaseHas('company_representatives', [
            'company_id' => $this->companyId,
            'company_site_id' => $this->companySiteId,
            'character_id' => $foremanCharacterId,
            'role' => 'foreman',
        ]);

        $representativeId = DB::table('company_representatives')->where('character_id', $foremanCharacterId)->value('id');
        $this->delete(route('company.representative.destroy', [$this->companyId, $representativeId]))
            ->assertRedirect(route('company.view', $this->companyId).'#site-'.$this->companySiteId);
        $this->assertDatabaseMissing('company_representatives', ['id' => $representativeId]);
    }

    public function test_foreman_manages_only_their_site_operations(): void
    {
        $foremanCharacterId = $this->createCharacter($this->otherUserId, '_foreman');
        $this->actingAs(User::findOrFail($this->userId))
            ->post('/company/'.$this->companyId.'/representatives', [
                'character_id' => $foremanCharacterId,
                'role' => 'foreman',
                'company_site_id' => $this->companySiteId,
            ])->assertRedirectContains('/company/view/'.$this->companyId);

        $this->actingAs(User::findOrFail($this->otherUserId));
        $this->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/3', false)
            ->assertSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory', false)
            ->assertSee('Vorarbeiter')
            ->assertDontSee('Standortvertretung ernennen')
            ->assertDontSee('Bevollmächtigung beenden')
            ->assertDontSee('/company/edit/'.$this->companyId, false);
        $this->post('/company/'.$this->companyId.'/sites', [
            'name' => 'Unzulässig',
            'location_id' => $this->locationId,
        ])->assertForbidden();
    }

    public function test_clerk_can_see_but_not_reclassify_site_stock(): void
    {
        $clerkCharacterId = $this->createCharacter($this->otherUserId, '_clerk_role');
        $this->actingAs(User::findOrFail($this->userId))
            ->post('/company/'.$this->companyId.'/representatives', [
                'character_id' => $clerkCharacterId,
                'role' => 'clerk',
                'company_site_id' => $this->companySiteId,
            ])->assertRedirectContains('/company/view/'.$this->companyId);

        $this->actingAs(User::findOrFail($this->otherUserId))
            ->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee('images/item/1.png', false)
            ->assertDontSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory', false)
            ->assertDontSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire', false);
    }

    public function test_company_sector_is_locked_after_operations_begin(): void
    {

        $this->actingAs(User::findOrFail($this->userId))
            ->get('/company/edit/'.$this->companyId)
            ->assertOk()
            ->assertSee('name="sector" value="2"', false)
            ->assertSee('<select id="sector"', false)
            ->assertSee('disabled', false)
            ->assertSee('Der Wirtschaftszweig ist nach Einstellung von Beschäftigten oder Beginn der Produktion festgelegt.');

        $this->put('/company/edit/'.$this->companyId, [
            'name' => $this->prefix.'_company',
            'sector' => 3,
            'description' => $this->prefix.'_description',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors('sector');

        $this->assertDatabaseHas('companies', [
            'id' => $this->companyId,
            'type' => 2,
        ]);
    }

    public function test_owner_can_appoint_manager_and_manager_can_manage_company(): void
    {
        $managerCharacterId = DB::table('characters')->insertGetId([
            'name' => $this->prefix.'_manager',
            'post_count' => 0,
            'regdate' => $this->timestamp,
            'birthday' => 0,
            'interests' => '',
            'location' => '',
            'work' => '',
            'gender' => 0,
            'usertext' => '',
            'user_id' => $this->otherUserId,
        ]);

        $this->actingAs(User::findOrFail($this->userId))
            ->post('/company/'.$this->companyId.'/representatives', [
                'character_id' => $managerCharacterId,
                'role' => 'manager',
            ])
            ->assertRedirectContains('/company/view/'.$this->companyId);

        $this->assertDatabaseHas('company_representatives', [
            'company_id' => $this->companyId,
            'character_id' => $managerCharacterId,
            'role' => 'manager',
        ]);

        $this->actingAs(User::findOrFail($this->otherUserId))
            ->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee('Handwerker einstellen');
    }

    public function test_manager_can_save_multiple_company_inventory_changes_at_once(): void
    {
        $inventoryId = (int) DB::table('inventories')
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->where('item_id', $this->itemId)
            ->value('id');

        $reservedInventoryId = DB::table('inventories')->insertGetId([
            'item_id' => $this->outputItemId,
            'stack' => 2,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $this->actingAs(User::findOrFail($this->userId))
            ->put('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory', [
                'inventory' => [
                    $inventoryId => [
                        'state' => 'sale',
                        'price' => [
                            'til' => '',
                            'tuk' => 2,
                            'ten' => 5000,
                        ],
                        'quantity' => '1',
                    ],
                    $reservedInventoryId => [
                        'state' => 'production',
                        'price' => [
                            'til' => '',
                            'tuk' => '',
                            'ten' => '',
                        ],
                        'quantity' => '2',
                    ],
                ],
            ])
            ->assertRedirectContains('/company/view/'.$this->companyId);

        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->itemId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'wear' => Currency::toTen(0, 2, 5000),
            'stack' => 1,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $inventoryId,
            'wear' => -2,
            'stack' => 2,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $reservedInventoryId,
            'wear' => -2,
            'stack' => 2,
        ]);

        $page = $this->get('/company/view/'.$this->companyId);

        $page->assertSee('name="inventory['.$inventoryId.'][price][til]"', false);
        $page->assertSee('name="inventory['.$inventoryId.'][price][tuk]"', false);
        $page->assertSee('name="inventory['.$inventoryId.'][price][ten]"', false);
        $page->assertSee('Produktionsgüter');
        $page->assertSee('Vorbehaltsgüter');
        $page->assertSee('Verkaufsgüter');
        $page->assertSee('placeholder="0"', false);
        $page->assertSee('class="inventory-item-quantity"', false);
        $page->assertOk()->assertSee('Inventar speichern');
        $this->assertSame(1, substr_count($page->getContent(), '/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory'));
        $this->assertSame(1, substr_count($page->getContent(), 'Inventar speichern'));
        $page->assertDontSee('>Ändern<', false);
    }

    public function test_company_inventory_normalizes_overflowing_denominations(): void
    {
        $inventoryId = (int) DB::table('inventories')
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->where('item_id', $this->itemId)
            ->value('id');

        $this->actingAs(User::findOrFail($this->userId))
            ->from('/company/view/'.$this->companyId)
            ->put('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory', [
                'inventory' => [
                    $inventoryId => [
                        'state' => 'sale',
                        'price' => ['til' => 0, 'tuk' => Currency::TUK_PER_TIL, 'ten' => Currency::TEN_PER_TUK + 1],
                        'quantity' => '1',
                    ],
                ],
            ])
            ->assertRedirectContains('/company/view/'.$this->companyId)
            ->assertSessionDoesntHaveErrors();

        $normalizedPrice = Currency::toTen(0, Currency::TUK_PER_TIL, Currency::TEN_PER_TUK + 1);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->itemId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'wear' => $normalizedPrice,
            'stack' => 1,
        ]);
        $saleInventoryId = (int) DB::table('inventories')
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->where('item_id', $this->itemId)
            ->where('wear', $normalizedPrice)
            ->value('id');

        $page = $this->get('/company/view/'.$this->companyId)->assertOk()->getContent();
        foreach (['til', 'tuk', 'ten'] as $denomination) {
            $name = preg_quote('inventory['.$saleInventoryId.'][price]['.$denomination.']', '/');
            $this->assertMatchesRegularExpression('/name="'.$name.'"[^>]*value="1"/', $page);
        }
    }

    public function test_identical_item_identities_are_grouped_and_can_be_partly_reclassified(): void
    {
        $inventoryIds = collect(range(1, 3))->map(fn () => DB::table('inventories')->insertGetId([
            'item_id' => $this->toolItemId,
            'stack' => 0,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => 0,
            'data' => '',
        ]));
        $representativeId = (int) $inventoryIds->first();

        $page = $this->actingAs(User::findOrFail($this->userId))
            ->get('/company/view/'.$this->companyId)
            ->assertOk();

        $this->assertSame(3, substr_count(
            $page->getContent(),
            'name="inventory['.$representativeId.'][members][]"',
        ));

        $this->put('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/inventory', [
            'inventory' => [
                $representativeId => [
                    'state' => 'sale',
                    'price' => ['til' => 1, 'tuk' => 2, 'ten' => 3],
                    'quantity' => '2',
                    'members' => $inventoryIds->all(),
                ],
            ],
        ])->assertRedirectContains('/company/view/'.$this->companyId);

        $this->assertSame(2, DB::table('inventories')
            ->whereIn('id', $inventoryIds)
            ->where('wear', Currency::toTen(1, 2, 3))
            ->count());
        $this->assertSame(1, DB::table('inventories')
            ->whereIn('id', $inventoryIds)
            ->where('wear', -2)
            ->count());
    }

    public function test_inventory_model_rejects_stacked_item_identities(): void
    {
        $this->expectException(\LogicException::class);

        Inventory::create([
            'item_id' => $this->toolItemId,
            'stack' => 2,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => 0,
            'data' => '',
        ]);
    }

    public function test_company_overview_and_detail_render_legacy_shape(): void
    {
        $overview = $this->get('/company');

        $overview->assertOk();
        $overview->assertSee('Kontor');
        $overview->assertSee($this->prefix.'_company');
        $overview->assertSee('/company/view/'.$this->companyId, false);

        $detail = $this->get('/company/view/'.$this->companyId);

        $detail->assertOk();
        $detail->assertSee($this->prefix.'_description');
        $detail->assertSee($this->prefix.'_character');
        $detail->assertSee($this->prefix.'_worker');
        $detail->assertDontSee($this->prefix.'_labour');
        $detail->assertSee('images/company-worker/3.png', false);
        $detail->assertDontSee('images/item/1.png', false);

        $this->actingAs(User::findOrFail($this->userId))
            ->get('/company/view/'.$this->companyId)
            ->assertOk()
            ->assertSee('Produktionsgut')
            ->assertSee('images/item/1.png', false);
    }

    public function test_company_worker_page_renders_read_only_labour_information(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $response = $this->get('/company/worker/'.$this->workerId);

        $response->assertOk();
        $response->assertSee($this->prefix.'_worker');
        $response->assertSee($this->prefix.'_company');
        $response->assertSee($this->prefix.'_labour');
        $response->assertSee('Zuweisung');
        $response->assertSee('Produktionsgut');
    }

    public function test_company_management_links_are_visible_only_to_owner(): void
    {
        $guest = $this->get('/company/view/'.$this->companyId);
        $guest->assertOk();
        $guest->assertDontSee('/company/fire/'.$this->workerId, false);
        $guest->assertDontSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire', false);

        $this->actingAs(User::findOrFail($this->otherUserId));
        $visitor = $this->get('/company/view/'.$this->companyId);
        $visitor->assertOk();
        $visitor->assertDontSee('/company/fire/'.$this->workerId, false);
        $visitor->assertDontSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire', false);

        $this->actingAs(User::findOrFail($this->userId));
        $owner = $this->get('/company/view/'.$this->companyId);
        $owner->assertOk();
        $owner->assertDontSee('/company/fire/'.$this->workerId, false);
        $owner->assertSee('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/3', false);
    }

    public function test_company_worker_management_links_are_visible_only_to_owner(): void
    {
        $guest = $this->get('/company/worker/'.$this->workerId);
        $guest->assertForbidden();

        $this->actingAs(User::findOrFail($this->userId));
        $owner = $this->get('/company/worker/'.$this->workerId);
        $owner->assertOk();
        $owner->assertDontSee('/company/fire/'.$this->workerId, false);
        $owner->assertSee('/company/labour/', false);
    }

    public function test_company_owner_can_hire_worker_from_legacy_route(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/4');

        $response->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseHas('company_workers', [
            'company_id' => $this->companyId,
            'type' => 4,
        ]);

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('Es wurde ein neuer Arbeiter namens');
    }

    public function test_non_owner_cannot_hire_worker(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));

        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/4');

        $response->assertForbidden();
        $this->assertSame(1, DB::table('company_workers')->where('company_id', $this->companyId)->count());
    }

    public function test_dismissing_a_fresh_hire_does_not_debit_the_site(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $balance = 5 * Currency::TEN_PER_TUK;
        $inventoryId = DB::table('inventories')->insertGetId([
            'item_id' => 1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'stack' => $balance,
            'wear' => -1,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);
        $this->post(route('company.hire', [$this->companyId, $this->companySiteId, 4]))->assertRedirect();
        $worker = CompanyWorker::query()->where('company_site_id', $this->companySiteId)->where('type', 4)->sole();
        $this->post(route('company.fire', $worker))->assertRedirect();
        $this->assertDatabaseMissing('company_workers', ['id' => $worker->id]);
        $this->assertDatabaseHas('inventories', ['id' => $inventoryId, 'stack' => $balance]);
    }

    public function test_company_can_only_have_one_clerk(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        DB::table('company_workers')->insert([
            'name' => $this->prefix.'_clerk',
            'type' => 5,
            'company_id' => $this->companyId,
            'company_site_id' => $this->companySiteId,
            'hired' => $this->timestamp,
            'paid' => $this->timestamp,
        ]);

        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/hire/5');

        $response->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertSame(1, DB::table('company_workers')->where('company_id', $this->companyId)->where('type', 5)->count());

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('Dieser Betrieb verfügt bereits über einen Schreiber.');
    }

    public function test_company_owner_can_fire_worker_and_settle_unpaid_salary(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();

        DB::table('company_workers')
            ->where('id', $this->workerId)
            ->update(['paid' => now()->timestamp - (3 * 2592000)]);

        DB::table('inventories')->insert([
            'item_id' => 1,
            'stack' => 5 * Currency::TEN_PER_TUK,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $response = $this->post('/company/fire/'.$this->workerId);

        $response->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseMissing('company_workers', ['id' => $this->workerId]);
        $this->assertDatabaseMissing('inventories', [
            'item_id' => 1,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('Arbeiter');
        $detail->assertSee('erfolgreich entlassen');
        $detail->assertSee('5 tk ausbezahlt');
        $detail->assertSee('7 tk konnten nicht mehr ausbezahlt');
    }

    public function test_non_owner_cannot_fire_worker(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));

        $response = $this->post('/company/fire/'.$this->workerId);

        $response->assertForbidden();
        $this->assertDatabaseHas('company_workers', ['id' => $this->workerId]);
        $this->assertDatabaseHas('labour_actives', ['company_worker_id' => $this->workerId]);
    }

    public function test_busy_worker_must_finish_work_before_being_fired(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $response = $this->post('/company/fire/'.$this->workerId);

        $response->assertRedirect('/company/worker/'.$this->workerId);
        $this->assertDatabaseHas('company_workers', ['id' => $this->workerId]);

        $detail = $this->followingRedirects()->get('/company/worker/'.$this->workerId);
        $detail->assertOk();
        $detail->assertSee('noch beschäftigt');
    }

    public function test_company_owner_can_pay_due_worker_salaries(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $period = 2592000;
        $firstPaidAt = now()->timestamp - (2 * $period);
        $secondPaidAt = now()->timestamp - (3 * $period);

        DB::table('company_workers')
            ->where('id', $this->workerId)
            ->update(['paid' => $firstPaidAt]);

        $secondWorkerId = DB::table('company_workers')->insertGetId([
            'name' => $this->prefix.'_second_worker',
            'type' => 1,
            'company_id' => $this->companyId,
            'company_site_id' => $this->companySiteId,
            'hired' => $this->timestamp,
            'paid' => $secondPaidAt,
        ]);

        DB::table('inventories')->insert([
            'item_id' => 1,
            'stack' => 17 * Currency::TEN_PER_TUK,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay');

        $response->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseMissing('inventories', [
            'item_id' => 1,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('company_workers', [
            'id' => $this->workerId,
            'paid' => $firstPaidAt + (2 * $period),
        ]);
        $this->assertDatabaseHas('company_workers', [
            'id' => $secondWorkerId,
            'paid' => $secondPaidAt + (3 * $period),
        ]);

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('2 Arbeiter mit insgesamt 17 tk ausgezahlt');
    }

    public function test_company_pay_distributes_limited_money_by_oldest_salary_month(): void
    {
        $this->actingAs(User::findOrFail($this->userId));

        $period = 2592000;
        $paidAt = now()->timestamp - (2 * $period);

        DB::table('company_workers')
            ->where('id', $this->workerId)
            ->update(['paid' => $paidAt]);

        $secondWorkerId = DB::table('company_workers')->insertGetId([
            'name' => $this->prefix.'_unpaid_worker',
            'type' => 1,
            'company_id' => $this->companyId,
            'company_site_id' => $this->companySiteId,
            'hired' => $this->timestamp,
            'paid' => $paidAt,
        ]);

        DB::table('inventories')->insert([
            'item_id' => 1,
            'stack' => 8 * Currency::TEN_PER_TUK,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay');

        $response->assertRedirectContains('/company/view/'.$this->companyId);
        $this->assertDatabaseHas('inventories', [
            'item_id' => 1,
            'stack' => Currency::TEN_PER_TUK,
            'wear' => -1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('company_workers', [
            'id' => $this->workerId,
            'paid' => $paidAt + $period,
        ]);
        $this->assertDatabaseHas('company_workers', [
            'id' => $secondWorkerId,
            'paid' => $paidAt + $period,
        ]);

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('2 Arbeiter mit insgesamt 7 tk ausgezahlt (2 Monatslöhne)');
        $detail->assertSee('2 Arbeiter haben weiterhin ausstehenden Lohn');
    }

    public function test_company_pay_requires_owner_and_money(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));

        $forbidden = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay');
        $forbidden->assertForbidden();

        $this->actingAs(User::findOrFail($this->userId));
        $response = $this->post('/company/'.$this->companyId.'/sites/'.$this->companySiteId.'/pay');

        $response->assertRedirectContains('/company/view/'.$this->companyId);

        $detail = $this->followingRedirects()->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('Der Betrieb verfügt über keine Mittel');
    }

    public function test_worker_page_shows_assign_labour_form_for_possible_labours(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();

        $response = $this->get('/company/worker/'.$this->workerId);

        $response->assertOk();
        $response->assertSee('Arbeit zuweisen');
        $response->assertSee($this->prefix.'_labour');
        $response->assertSee($this->prefix.'_item');
        $response->assertSee($this->prefix.'_tool');
        $response->assertSee($this->prefix.'_output');
        $response->assertSee('/company/worker/'.$this->workerId, false);
        $response->assertSee('name="prodas_value[til]"', false);
        $response->assertSee('name="prodas_value[tuk]"', false);
        $response->assertSee('name="prodas_value[ten]"', false);
    }

    public function test_owner_can_assign_labour_and_inventory_is_consumed_or_reserved(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 5]);
        DB::table('inventories')->insert([
            'item_id' => $this->toolItemId,
            'stack' => 0,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);

        $response = $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => 0,
            'quantity_count' => 2,
            'instances' => 99,
            'prodas' => 0,
            'prodas_value' => [
                'til' => 0,
                'tuk' => Currency::TUK_PER_TIL,
                'ten' => Currency::TEN_PER_TUK + 1,
            ],
            'assignlabour' => 1,
        ]);

        $response->assertRedirect('/company/worker/'.$this->workerId);
        $this->assertDatabaseHas('labour_actives', [
            'company_worker_id' => $this->workerId,
            'labour_id' => $this->labourId,
            'prodas' => Currency::toTen(0, Currency::TUK_PER_TIL, Currency::TEN_PER_TUK + 1),
            'quantity' => 2,
            'instances' => 2,
            'nextinsta' => 0,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->itemId,
            'stack' => 1,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertSame(2, DB::table('inventories')
            ->where('item_id', $this->toolItemId)
            ->where('wear', -3)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->count());
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->toolItemId,
            'wear' => -3,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $runId = (int) DB::table('production_runs')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('completed_at')
            ->value('id');
        $this->assertGreaterThan(0, $runId);
        $run = DB::table('production_runs')->where('id', $runId)->first();
        $this->assertSame(4, (int) json_decode($run->inputs, true)[0]['quantity']);
        $this->assertSame(2, (int) json_decode($run->outputs, true)[0]['quantity']);
        $this->assertDatabaseHas('inventory_mutations', [
            'item_id' => $this->itemId,
            'kind' => 'consumption',
            'clock' => 'simulation',
            'source_type' => 'production_run',
            'source_id' => $runId,
        ]);
        $this->assertDatabaseHas('inventory_mutations', [
            'item_id' => $this->toolItemId,
            'kind' => 'state_change',
            'clock' => 'simulation',
            'source_type' => 'production_run',
            'source_id' => $runId,
        ]);

        $detail = $this->followingRedirects()->get('/company/worker/'.$this->workerId);
        $detail->assertOk();
        $detail->assertSee('Die Tätigkeit '.$this->prefix.'_labour wurde zugewiesen.');
    }

    public function test_non_owner_cannot_assign_labour(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));
        $this->prepareAssignableLabour();

        $response = $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => 0,
            'quantity_count' => 1,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ]);

        $response->assertForbidden();
        $this->assertSame(1, DB::table('labour_actives')->where('company_worker_id', $this->workerId)->count());
    }

    public function test_assign_labour_fails_when_required_inventory_is_missing(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 1]);

        $response = $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => 0,
            'quantity_count' => 1,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ]);

        $response->assertRedirect('/company/worker/'.$this->workerId);
        $this->assertSame(1, DB::table('labour_actives')->where('company_worker_id', $this->workerId)->count());

        $detail = $this->followingRedirects()->get('/company/worker/'.$this->workerId);
        $detail->assertOk();
        $detail->assertSee('benötigten Rohstoffe');
    }

    public function test_labour_processor_finishes_job_creates_outputs_and_returns_tools(): void
    {
        $this->prepareAssignableLabour();
        $now = now()->timestamp;
        $completedAt = $now - 120;

        DB::table('company_workers')
            ->where('id', $this->workerId)
            ->update(['paid' => $now]);

        DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->update([
                'until' => $completedAt,
                'prodas' => -2,
                'quantity' => 1,
                'instances' => 1,
            ]);

        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 1]);

        DB::table('inventories')
            ->where('item_id', $this->toolItemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['wear' => -3]);

        $activeLabourId = (int) DB::table('labour_actives')->where('company_worker_id', $this->workerId)->value('id');
        $stats = app(LabourProcessor::class)->processDue($now);

        $this->assertGreaterThanOrEqual(1, $stats['finished']);
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'quantity' => 0,
            'ended_at' => $completedAt,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->itemId,
            'stack' => 1,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->toolItemId,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 1,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $runId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');
        $this->assertDatabaseHas('production_runs', [
            'id' => $runId,
            'company_id' => $this->companyId,
            'company_worker_id' => $this->workerId,
            'completed_at' => $completedAt,
        ]);
        $this->assertDatabaseHas('inventory_mutations', [
            'item_id' => $this->outputItemId,
            'kind' => 'production',
            'clock' => 'simulation',
            'effective_at' => $completedAt,
            'source_type' => 'production_run',
            'source_id' => $runId,
        ]);

        $detail = $this->actingAs(User::findOrFail($this->userId))->get('/company/view/'.$this->companyId);
        $detail->assertOk();
        $detail->assertSee('Verlauf');
        $detail->assertSee($this->prefix.'_output');
    }

    public function test_overdue_legacy_batch_finishes_once_and_ends_after_strike(): void
    {
        $this->prepareAssignableLabour();
        $now = now()->timestamp;

        DB::table('company_workers')
            ->where('id', $this->workerId)
            ->update(['paid' => $now - 7776001]);

        DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->update(['until' => $now - 120]);

        $this->actingAs(User::findOrFail($this->userId))->get('/company/worker/'.$this->workerId)
            ->assertOk()
            ->assertSee('im Streik');

        $paidAt = $now - (77 * CompanyWorker::SALARY_PERIOD_SECONDS);
        $strikeStartedAt = $paidAt + (CompanyWorker::STRIKE_AFTER_PERIODS * CompanyWorker::SALARY_PERIOD_SECONDS);
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => $paidAt]);
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->update([
            'since' => $strikeStartedAt - 240,
            'until' => $strikeStartedAt - 120,
        ]);

        $this->get('/company/worker/'.$this->workerId)
            ->assertOk()
            ->assertSee('im Streik (77 Monate ohne Gehalt)');

        $stats = app(LabourProcessor::class)->processDue($now);
        $completedAt = $strikeStartedAt - 120;

        $this->assertGreaterThanOrEqual(1, $stats['finished']);
        $this->assertDatabaseHas('labour_actives', [
            'company_worker_id' => $this->workerId,
            'quantity' => 0,
            'ended_at' => $completedAt,
            'paused_at' => null,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 1,
            'owner_id' => $this->companySiteId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
        ]);
    }

    public function test_strike_pauses_running_batch_and_payment_resumes_order(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 5]);

        $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => -1,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ])->assertRedirect('/company/worker/'.$this->workerId);

        $activeLabourId = (int) DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('ended_at')
            ->value('id');
        $runId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');
        $originalDueAt = (int) DB::table('production_runs')->where('id', $runId)->value('due_at');
        $strikeAt = $originalDueAt - 60;

        DB::table('company_workers')->where('id', $this->workerId)->update([
            'paid' => $strikeAt - (CompanyWorker::STRIKE_AFTER_PERIODS * CompanyWorker::SALARY_PERIOD_SECONDS),
        ]);

        $stats = app(LabourProcessor::class)->processDue($strikeAt);

        $this->assertGreaterThanOrEqual(1, $stats['paused']);
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'paused_at' => $strikeAt,
            'pause_reason' => 'strike',
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('production_runs', [
            'id' => $runId,
            'due_at' => $originalDueAt,
            'completed_at' => null,
        ]);
        $this->get('/company/worker/'.$this->workerId)
            ->assertOk()
            ->assertSee('Pausiert seit:')
            ->assertSee('Wegen Streik pausiert')
            ->assertSee('nach der Lohnauszahlung fortgesetzt');

        $resumeAt = $strikeAt + 3600;
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => $resumeAt]);

        app(LabourProcessor::class)->processDue($resumeAt);

        $rescheduledDueAt = $originalDueAt + 3600;
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'paused_at' => null,
            'pause_reason' => null,
            'until' => $rescheduledDueAt,
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('production_runs', [
            'id' => $runId,
            'due_at' => $rescheduledDueAt,
            'completed_at' => null,
        ]);
        $this->assertDatabaseMissing('inventories', [
            'item_id' => $this->outputItemId,
            'owner_id' => $this->companySiteId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
        ]);

        app(LabourProcessor::class)->processDue($rescheduledDueAt);

        $this->assertDatabaseHas('production_runs', ['id' => $runId, 'completed_at' => $rescheduledDueAt]);
        $this->assertSame(2, DB::table('production_runs')->where('labour_active_id', $activeLabourId)->count());
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 1,
            'owner_id' => $this->companySiteId,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
        ]);
        $this->assertDatabaseHas('labour_actives', ['id' => $activeLabourId, 'ended_at' => null]);
    }

    public function test_repeating_work_consumes_each_batch_once_and_keeps_a_durable_run(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 5]);

        $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => 0,
            'quantity_count' => 2,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ])->assertRedirect('/company/worker/'.$this->workerId);

        $activeLabourId = (int) DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('ended_at')
            ->value('id');
        $firstRunId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');
        $firstCompletion = now()->addMinutes(5)->timestamp;
        DB::table('production_runs')->where('id', $firstRunId)->update(['due_at' => $firstCompletion - 1]);
        DB::table('labour_actives')->where('id', $activeLabourId)->update(['until' => $firstCompletion - 1]);

        app(LabourProcessor::class)->processDue($firstCompletion);

        $this->assertDatabaseHas('production_runs', ['id' => $firstRunId, 'completed_at' => $firstCompletion - 1]);
        $this->assertSame(2, DB::table('production_runs')->where('labour_active_id', $activeLabourId)->count());
        $this->assertDatabaseHas('labour_actives', ['id' => $activeLabourId, 'quantity' => 1, 'ended_at' => null]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->itemId,
            'stack' => 1,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);

        $secondRunId = (int) DB::table('production_runs')
            ->where('labour_active_id', $activeLabourId)
            ->whereNull('completed_at')
            ->value('id');
        $secondCompletion = $firstCompletion + 300;
        DB::table('production_runs')->where('id', $secondRunId)->update(['due_at' => $secondCompletion - 1]);
        DB::table('labour_actives')->where('id', $activeLabourId)->update(['until' => $secondCompletion - 1]);

        app(LabourProcessor::class)->processDue($secondCompletion);

        $this->assertDatabaseHas('labour_actives', ['id' => $activeLabourId, 'quantity' => 0, 'ended_at' => $secondCompletion - 1]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->toolItemId,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
    }

    public function test_processor_catches_up_every_elapsed_production_run_in_chronological_order(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 20]);

        $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => 0,
            'quantity_count' => 3,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ])->assertRedirect('/company/worker/'.$this->workerId);

        $now = now()->timestamp;
        $duration = max(1, (int) DB::table('labours')->where('id', $this->labourId)->value('duration'));
        $firstDueAt = $now - (2 * $duration);
        $activeLabourId = (int) DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('ended_at')
            ->value('id');
        $firstRunId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');

        DB::table('production_runs')->where('id', $firstRunId)->update([
            'started_at' => $firstDueAt - $duration,
            'due_at' => $firstDueAt,
        ]);
        DB::table('labour_actives')->where('id', $activeLabourId)->update([
            'since' => $firstDueAt - $duration,
            'until' => $firstDueAt,
        ]);

        $stats = app(LabourProcessor::class)->processDue($now);

        $runs = DB::table('production_runs')
            ->where('labour_active_id', $activeLabourId)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $runs);
        $this->assertSame(
            [$firstDueAt - $duration, $firstDueAt, $firstDueAt + $duration],
            $runs->pluck('started_at')->map(fn ($timestamp) => (int) $timestamp)->all(),
        );
        $this->assertSame(
            [$firstDueAt, $firstDueAt + $duration, $now],
            $runs->pluck('completed_at')->map(fn ($timestamp) => (int) $timestamp)->all(),
        );
        $this->assertSame(1, $stats['finished']);
        $this->assertFalse($stats['limit_reached']);
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'quantity' => 0,
            'ended_at' => $now,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 3,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
    }

    public function test_catch_up_finishes_cycles_due_before_a_strike_and_then_pauses(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('inventories')
            ->where('item_id', $this->itemId)
            ->where('owner_id', $this->companySiteId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->update(['stack' => 20]);

        $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => -1,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ])->assertRedirect('/company/worker/'.$this->workerId);

        $now = now()->timestamp;
        $duration = max(1, (int) DB::table('labours')->where('id', $this->labourId)->value('duration'));
        $strikeStartedAt = $now - max(1, intdiv($duration, 2));
        $firstDueAt = $strikeStartedAt - (2 * $duration);
        $activeLabourId = (int) DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('ended_at')
            ->value('id');
        $firstRunId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');

        DB::table('company_workers')->where('id', $this->workerId)->update([
            'paid' => $strikeStartedAt - (CompanyWorker::STRIKE_AFTER_PERIODS * CompanyWorker::SALARY_PERIOD_SECONDS),
        ]);
        DB::table('production_runs')->where('id', $firstRunId)->update([
            'started_at' => $firstDueAt - $duration,
            'due_at' => $firstDueAt,
        ]);
        DB::table('labour_actives')->where('id', $activeLabourId)->update([
            'since' => $firstDueAt - $duration,
            'until' => $firstDueAt,
        ]);

        $stats = app(LabourProcessor::class)->processDue($now);
        $runs = DB::table('production_runs')
            ->where('labour_active_id', $activeLabourId)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $runs);
        $this->assertSame(
            [$firstDueAt, $firstDueAt + $duration, $strikeStartedAt],
            $runs->whereNotNull('completed_at')->pluck('completed_at')->map(fn ($timestamp) => (int) $timestamp)->all(),
        );
        $this->assertSame(1, $stats['paused']);
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'paused_at' => $strikeStartedAt,
            'pause_reason' => 'strike',
            'ended_at' => null,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 3,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
    }

    public function test_owner_can_stop_after_current_batch_and_tools_are_returned(): void
    {
        $this->actingAs(User::findOrFail($this->userId));
        $this->prepareAssignableLabour();
        DB::table('labour_actives')->where('company_worker_id', $this->workerId)->delete();
        DB::table('company_workers')->where('id', $this->workerId)->update(['paid' => now()->timestamp]);

        $this->post('/company/worker/'.$this->workerId, [
            'labour' => $this->labourId,
            'quantity' => -1,
            'instances' => 1,
            'prodas' => -2,
            'assignlabour' => 1,
        ])->assertRedirect('/company/worker/'.$this->workerId);

        $activeLabourId = (int) DB::table('labour_actives')
            ->where('company_worker_id', $this->workerId)
            ->whereNull('ended_at')
            ->value('id');
        $runId = (int) DB::table('production_runs')->where('labour_active_id', $activeLabourId)->value('id');

        $response = $this->post('/company/labour/'.$activeLabourId.'/stop');

        $response->assertRedirect('/company/worker/'.$this->workerId);
        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'ended_at' => null,
        ]);
        $this->assertNotNull(DB::table('labour_actives')->where('id', $activeLabourId)->value('stop_requested_at'));
        $this->post('/company/labour/'.$activeLabourId.'/stop')->assertRedirect();
        $this->assertSame(1, DB::table('company_site_events')->where('company_site_id', $this->companySiteId)->where('kind', 'stopping')->count());
        $detail = $this->followingRedirects()->get('/company/worker/'.$this->workerId);
        $detail->assertOk();
        $detail->assertSee('nach dem laufenden Durchgang beendet');

        $now = now()->addMinutes(5)->timestamp;
        DB::table('production_runs')->where('id', $runId)->update(['due_at' => $now - 1]);
        DB::table('labour_actives')->where('id', $activeLabourId)->update(['until' => $now - 1]);
        $stats = app(LabourProcessor::class)->processDue($now);

        $this->assertGreaterThanOrEqual(1, $stats['finished']);
        $this->assertDatabaseHas('labour_actives', ['id' => $activeLabourId, 'ended_at' => $now - 1]);
        $this->assertDatabaseHas('production_runs', ['id' => $runId, 'completed_at' => $now - 1]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->toolItemId,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $this->assertDatabaseHas('inventories', [
            'item_id' => $this->outputItemId,
            'stack' => 1,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
        ]);
        $toolInventoryId = (int) DB::table('inventories')
            ->where('item_id', $this->toolItemId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->value('id');
        $outputInventoryId = (int) DB::table('inventories')
            ->where('item_id', $this->outputItemId)
            ->where('owner_type', PermissionEntityType::COMPANY_SITE->value)
            ->where('owner_id', $this->companySiteId)
            ->value('id');
        $this->artisan('economy:audit-inventory --inventory='.$toolInventoryId)
            ->expectsOutputToContain('Issues found: 0')
            ->assertExitCode(0);
        $this->artisan('economy:audit-inventory --inventory='.$outputInventoryId)
            ->expectsOutputToContain('Issues found: 0')
            ->assertExitCode(0);
    }

    public function test_non_owner_cannot_stop_company_work(): void
    {
        $this->actingAs(User::findOrFail($this->otherUserId));
        $activeLabourId = (int) DB::table('labour_actives')->where('company_worker_id', $this->workerId)->value('id');

        $this->post('/company/labour/'.$activeLabourId.'/stop')->assertForbidden();

        $this->assertDatabaseHas('labour_actives', [
            'id' => $activeLabourId,
            'stop_requested_at' => null,
            'ended_at' => null,
        ]);
    }

    private function prepareAssignableLabour(): void
    {
        DB::table('labour_components')->insert([
            [
                'labour_id' => $this->labourId,
                'item_id' => $this->itemId,
                'quantity' => 2,
                'type' => 0,
            ],
            [
                'labour_id' => $this->labourId,
                'item_id' => $this->toolItemId,
                'quantity' => 1,
                'type' => 1,
            ],
            [
                'labour_id' => $this->labourId,
                'item_id' => $this->outputItemId,
                'quantity' => 1,
                'type' => 2,
            ],
        ]);

        DB::table('inventories')->insert([
            'item_id' => $this->toolItemId,
            'stack' => 0,
            'wear' => -2,
            'owner_type' => PermissionEntityType::COMPANY_SITE->value,
            'owner_id' => $this->companySiteId,
            'timelastvalue' => $this->timestamp,
            'data' => '',
        ]);
    }

    private function createCharacter(int $userId, string $suffix): int
    {
        return DB::table('characters')->insertGetId([
            'name' => $this->prefix.$suffix,
            'post_count' => 0,
            'regdate' => $this->timestamp,
            'birthday' => 0,
            'interests' => '',
            'location' => '',
            'work' => '',
            'gender' => 0,
            'usertext' => '',
            'user_id' => $userId,
        ]);
    }
}
