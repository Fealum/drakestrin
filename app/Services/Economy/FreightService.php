<?php

namespace App\Services\Economy;

use App\Data\Economy\InventoryMutationContext;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Models\Economy\FreightLeg;
use App\Models\Economy\FreightTrip;
use App\Models\Economy\Inventory;
use App\Services\InventoryService;
use App\Support\FreightTripStatus;
use App\Support\InventoryMutationClock;
use App\Support\InventoryMutationKind;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FreightService
{
    public const LEG_HOURS = 8;

    public function __construct(private InventoryService $inventory, private SiteEventRecorder $events) {}

    /** @param array<int, int|string|null> $cargo Inventory row IDs mapped to requested quantities. */
    public function dispatch(CompanySite $from, int $destinationId, int $workerId, array $cargo, bool $wait): FreightTrip
    {
        return DB::transaction(function () use ($from, $destinationId, $workerId, $cargo, $wait) {
            [$origin, $destination] = $this->lockSites($from->company_id, $from->id, $destinationId);
            Gate::authorize('manageInventory', $origin);

            $worker = $origin->workers()->without('activeLabours')->whereKey($workerId)
                ->where('type', CompanyWorker::CARRIER_TYPE)->first();
            $at = now()->timestamp;
            if (! $worker || $worker->isOnStrikeAt($at) || $worker->activeLabours()->exists() || $worker->freightTrips()->open()->exists()) {
                $this->invalid('worker_id', 'Diese Fuhrperson kann gerade keine Fahrt übernehmen.');
            }

            $trip = FreightTrip::create([
                'home_site_id' => $origin->id, 'worker_id' => $worker->id, 'worker_name' => $worker->name,
                'status' => FreightTripStatus::TRAVELLING, 'wait_for_return_cargo' => $wait,
            ]);
            $leg = $this->startLeg($trip, $origin, $destination, $at, 1);
            $items = $this->loadCargo($trip, $leg, $origin, $cargo, required: true);
            $this->record($trip, $leg, 'freight_dispatched', $origin, $destination, $items, $at);

            return $trip;
        }, attempts: 3);
    }

    /** @param array<int, int|string|null> $cargo */
    public function returnHome(CompanySite $from, FreightTrip $trip, array $cargo): void
    {
        DB::transaction(function () use ($from, $trip, $cargo) {
            [$origin, $home] = $this->lockSites($from->company_id, $from->id, (int) $trip->home_site_id);
            Gate::authorize('manageInventory', $origin);
            $trip = FreightTrip::query()->lockForUpdate()->findOrFail($trip->id);
            $previous = $trip->currentLeg()->firstOrFail();
            abort_unless(in_array($origin->id, [(int) $previous->origin_site_id, (int) $previous->destination_site_id], true), 404);
            if ($trip->status !== FreightTripStatus::WAITING) {
                $this->invalid('cargo', 'Diese Fahrt wartet nicht mehr auf Rückfracht.');
            }
            abort_unless((int) $previous->destination_site_id === $origin->id, 404);
            $at = now()->timestamp;
            $leg = $this->startLeg($trip, $origin, $home, $at, $previous->position + 1);
            $items = $this->loadCargo($trip, $leg, $origin, $cargo);
            $trip->update(['status' => FreightTripStatus::TRAVELLING]);
            $this->record($trip, $leg, 'freight_dispatched', $origin, $home, $items, $at);
        }, attempts: 3);
    }

    public function nextDue(int $at): ?FreightLeg
    {
        return FreightLeg::query()->whereNull('arrived_at')->where('due_at', '<=', $at)
            ->orderBy('due_at')->orderBy('id')->first();
    }

    public function arrive(FreightLeg $due): void
    {
        DB::transaction(function () use ($due) {
            $companyId = CompanySite::query()->whereKey($due->origin_site_id)->value('company_id');
            [$origin, $destination] = $this->lockSites((int) $companyId, (int) $due->origin_site_id, (int) $due->destination_site_id);
            $leg = FreightLeg::query()->lockForUpdate()->findOrFail($due->id);
            if ($leg->arrived_at !== null) {
                return;
            }
            $trip = FreightTrip::query()->lockForUpdate()->findOrFail($leg->freight_trip_id);
            $items = [];
            foreach ($trip->cargo()->with('item')->lockForUpdate()->get() as $row) {
                $items[] = $this->describe($row, $row->stack);
                $this->inventory->moveInventory($row, PermissionEntityType::COMPANY_SITE, $destination->id,
                    $row->wear, $row->stack, $this->context($leg, $leg->due_at), separateStack: true);
            }
            $leg->update(['arrived_at' => $leg->due_at]);
            $this->record($trip, $leg, 'freight_arrived', $destination, $origin, $items, $leg->due_at);

            if ((int) $trip->home_site_id === $destination->id) {
                $trip->update(['status' => FreightTripStatus::COMPLETED]);
            } elseif ($trip->wait_for_return_cargo) {
                $trip->update(['status' => FreightTripStatus::WAITING]);
            } else {
                $return = $this->startLeg($trip, $destination, $origin, $leg->due_at, $leg->position + 1);
                $this->record($trip, $return, 'freight_returned_empty', $destination, $origin, [], $leg->due_at);
            }
        }, attempts: 3);
    }

    /** @return array{CompanySite, CompanySite} */
    private function lockSites(int $company, int $from, int $to): array
    {
        $company = Company::query()->lockForUpdate()->findOrFail($company);
        $sites = $company->sites()->reorder('id')->whereKey([$from, $to])->lockForUpdate()->get()->keyBy('id');
        if ($sites->count() !== 2 || ! $sites[$from]->location_id || ! $sites[$to]->location_id) {
            $this->invalid('destination_id', 'Wähle zwei verschiedene Standorte dieses Betriebs mit festgelegten Orten.');
        }

        return [$sites[$from], $sites[$to]];
    }

    private function startLeg(FreightTrip $trip, CompanySite $from, CompanySite $to, int $at, int $position): FreightLeg
    {
        return $trip->legs()->create([
            'position' => $position, 'origin_site_id' => $from->id, 'destination_site_id' => $to->id,
            'departed_at' => $at, 'due_at' => $at + self::LEG_HOURS * 3600,
        ]);
    }

    private function loadCargo(FreightTrip $trip, FreightLeg $leg, CompanySite $from, array $cargo, bool $required = false): array
    {
        if ($required && $cargo === []) {
            $this->invalid('cargo', 'Wähle mindestens eine Ware aus.');
        }
        if ($cargo === []) {
            return [];
        }
        $itemIds = Inventory::query()->whereKey(array_keys($cargo))->select('item_id');
        $rows = $from->inventory()->whereIn('item_id', $itemIds)->where('wear', '>=', InventoryStockState::RESERVED->value)
            ->reorder('id')->lockForUpdate()->get()->keyBy('id');
        $groups = $rows->groupBy(fn (Inventory $row) => $row->pickerGroupKey());
        $loaded = [];
        $items = [];
        foreach ($cargo as $id => $amount) {
            $row = $rows->get($id);
            if (! $row?->item) {
                $this->invalid('cargo', 'Die gewählte Fracht ist nicht mehr in dieser Menge verfügbar.');
            }
            $key = $row->pickerGroupKey();
            $group = $groups[$key];
            $quantity = $row->item->stackable ? $row->undounitary($amount)
                : (filter_var($amount ?? 1, FILTER_VALIDATE_INT) ?: 0);
            $available = $row->item->stackable ? $row->stack : $group->count();
            if (isset($loaded[$key]) || $quantity < 1 || $quantity > $available) {
                $this->invalid('cargo', 'Die gewählte Fracht ist nicht mehr in dieser Menge verfügbar.');
            }
            $loaded[$key] = true;
            $members = $row->item->stackable ? [$row] : $group->take($quantity);
            foreach ($members as $member) {
                $count = $row->item->stackable ? $quantity : 1;
                $items[] = $this->describe($member, $count);
                $this->inventory->moveInventory($member, PermissionEntityType::FREIGHT_TRIP, $trip->id, $member->wear, $count,
                    $this->context($leg, $leg->departed_at), separateStack: true);
            }
        }

        return $items;
    }

    private function describe(Inventory $row, int $quantity): array
    {
        return ['name' => $row->item->name, 'quantity' => $row->item->stackable ? $row->item->makeunitary($quantity) : null];
    }

    private function context(FreightLeg $leg, int $at): InventoryMutationContext
    {
        return new InventoryMutationContext(InventoryMutationKind::TRANSFER, InventoryMutationClock::SIMULATION, $at, 'freight_leg', $leg->id);
    }

    private function record(FreightTrip $trip, FreightLeg $leg, string $kind, CompanySite $site, CompanySite $other, array $items, int $at): void
    {
        $this->events->record($site, $kind, [
            'worker' => $trip->worker_name, 'other_site' => $other->name, 'items' => $items, 'leg_id' => $leg->id,
        ], $trip->worker_id, $at, 'freight:'.$leg->id.':'.$kind);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
