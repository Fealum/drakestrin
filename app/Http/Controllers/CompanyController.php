<?php

namespace App\Http\Controllers;

use App\Data\Economy\InventoryMutationContext;
use App\Http\Requests\Economy\AssignLabourRequest;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Models\Economy\Labour;
use App\Models\Economy\LabourActive;
use App\Repositories\Economy\SiteHistoryRepository;
use App\Repositories\Economy\TransferRepository;
use App\Repositories\Territory\LocationRepository;
use App\Services\Economy\PayrollService;
use App\Services\Economy\ProductionService;
use App\Services\Economy\SiteEventRecorder;
use App\Services\InventoryService;
use App\Services\PermissionService;
use App\Support\InventoryMutationClock;
use App\Support\InventoryMutationKind;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function __construct(
        PermissionService $permissionService,
        private InventoryService $inventory,
        private ProductionService $production,
        private TransferRepository $transfers,
    ) {
        parent::__construct($permissionService);
    }

    public function index(): View
    {
        return $this->viewAll();
    }

    public function viewAll(): View
    {
        return view('company.viewall', [
            'canCreate' => auth()->check() && auth()->user()->can('create', Company::class),
            'companies' => Company::query()
                ->orderByRaw('LOWER(name)')
                ->get(),
        ]);
    }

    public function view(Company $company): View
    {
        Gate::authorize('view', $company);

        $company->load([
            'owners.character.user',
            'territory',
            'sites' => fn ($query) => $query->withExists('inventory')->with([
                'location',
                'schedules',
                'representatives.character.user',
                'workers' => fn ($query) => $query->without('activeLabours'),
            ]),
            'representatives.site',
            'representatives.character.user',
        ]);

        $company->sites->each(fn ($site) => $site->setRelation('company', $company));
        $stockSites = $company->sites->filter(fn ($site) => auth()->user()?->can('viewInventory', $site));
        (new Collection($stockSites->all()))->load('inventory.item');
        $operationalSites = $company->sites->filter(fn ($site) => auth()->user()?->can('viewOperations', $site));
        $operationalWorkers = new Collection($operationalSites->flatMap->workers->all());
        $operationalWorkers->load(['activeLabours.labour.components.item', 'activeLabours.currentRun']);
        (new Collection($operationalWorkers->where('type', CompanyWorker::CARRIER_TYPE)->all()))
            ->loadExists(['freightTrips as freight_away' => fn ($query) => $query->open()]);
        $company->sites->each(function (CompanySite $site) {
            if (! $site->relationLoaded('inventory')) {
                $site->setRelation('inventory', new Collection);
            }
            if (auth()->user()?->can('viewHistory', $site)) {
                $site->setAttribute('recent_history', app(SiteHistoryRepository::class)->paginate($site, perPage: 5)->getCollection());
            }
            if (auth()->user()?->can('manageInventory', $site)) {
                $site->setRelation('openFreight', \App\Models\Economy\FreightTrip::query()->open()->involving($site->id)
                    ->with(['currentLeg.origin', 'currentLeg.destination'])->orderBy('id')->get());
            }
            $site->workers->each(function (CompanyWorker $worker) use ($site) {
                $worker->setRelation('site', $site);
                $worker->activeLabours->each(fn ($task) => $task->setRelation('companyWorker', $worker));
            });
            $site->setAttribute('inventory_groups', $site->inventory
                ->where('wear', '!=', InventoryStockState::COMMITTED_TOOL->value)
                ->groupBy(fn ($inventory) => $inventory->pickerGroupKey())
                ->values());
        });

        $this->setLocation($company);

        return view('company.view', [
            'company' => $company,
            'canManage' => Gate::allows('manage', $company),
            'canEdit' => Gate::allows('update', $company),
            'canManageManagers' => Gate::allows('manageManagers', $company),
            'canManageOwners' => Gate::allows('manageOwners', $company),
            'canManageSiteRepresentatives' => Gate::allows('manageSiteRepresentatives', $company),
            'locations' => app(LocationRepository::class)->options(),
            'transfers' => $this->transfers->paginateForParticipants(
                PermissionEntityType::COMPANY_SITE,
                $company->sites->filter(fn ($site) => auth()->user()?->can('viewHistory', $site))->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ),
        ]);
    }

    public function worker(CompanyWorker $worker): View
    {
        Gate::authorize('view', $worker);

        $worker->load([
            'activeLabours.labour.components.item',
            'activeLabours.currentRun',
            'company.owners.character.user',
            'site.location',
            'site.inventory.item',
            'site.schedules',
            'productionRuns' => fn ($query) => $query->limit(10),
        ]);

        $worker->activeLabours->each(fn ($task) => $task->setRelation('companyWorker', $worker));
        $isCarrier = $worker->type === CompanyWorker::CARRIER_TYPE;
        $freightAway = $isCarrier && $worker->freightTrips()->open()->exists();
        $canDispatchFreight = $isCarrier && $worker->company && $worker->site && Gate::allows('manageInventory', $worker->site);
        $destinations = $canDispatchFreight
            ? $worker->company->sites()->whereNotNull('location_id')->whereKeyNot($worker->site->id)->get()
            : collect();
        $this->setLocation($worker);

        return view('company.worker', [
            'canAssignLabour' => ! $freightAway && Gate::allows('assignLabour', $worker),
            'canStopLabour' => Gate::allows('stopLabour', $worker),
            'canFire' => ! $freightAway && Gate::allows('fire', $worker) && $worker->activeLabours->isEmpty(),
            'labours' => ! $freightAway && Gate::allows('assignLabour', $worker) && $this->workload($worker) < 1 ? $this->possibleLabours($worker) : collect(),
            'canDispatchFreight' => $canDispatchFreight,
            'freightDestinations' => $destinations,
            'freightAway' => $freightAway,
            'worker' => $worker,
            'workload' => $this->workload($worker),
        ]);
    }

    public function hire(Company $company, CompanySite $site, int|string $type = 1): RedirectResponse
    {
        abort_unless((int) $site->company_id === (int) $company->id, 404);
        Gate::authorize('manageWorkers', $site);
        abort_unless($site->location_id, 422, 'Der Standort benötigt zuerst einen Ort.');

        $type = (int) $type;
        $type = $type > 0 && $type < 6 ? $type : 1;

        if ($type === 5 && $site->workers()->where('type', 5)->exists()) {
            $this->flashMessage('error', 'company.hire_already_clerk');

            return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
        }

        $workerName = $this->randomWorkerName();

        DB::transaction(function () use ($company, $site, $type, $workerName) {
            $company->newQuery()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            abort_if($type === 5 && $site->workers()->where('type', 5)->exists(), 422);
            $worker = CompanyWorker::create([
                'name' => $workerName,
                'type' => $type,
                'company_id' => $company->id,
                'company_site_id' => $site->id,
                'hired' => now()->timestamp,
                'paid' => now()->timestamp,
            ]);
            app(SiteEventRecorder::class)->record($site, 'hired', ['worker' => $workerName], $worker->id);
        });

        $this->flashMessage('success', 'company.hire', ['workername' => $workerName]);

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    public function assignLabour(AssignLabourRequest $request, CompanyWorker $worker): RedirectResponse
    {
        Gate::authorize('assignLabour', $worker);
        $worker->loadMissing('activeLabours.labour', 'company');
        $company = $worker->company;
        abort_unless($company, 404);

        $labour = Labour::query()
            ->with('components.item')
            ->whereKey((int) $request->validated('labour'))
            ->firstOrFail();

        if ((int) $labour->type > (int) $worker->type || ! $this->labourFitsCapacity($worker, $labour)) {
            $this->flashMessage('error', 'company.assign_labour_not_possible');

            return redirect()->route('company.worker', ['worker' => $worker->id]);
        }

        $created = $this->production->start(
            $worker,
            $labour,
            $request->productionData(),
            $this->maxInstances($worker, $labour),
        );

        if (! $created) {
            $this->flashMessage('error', 'company.assign_labour_no_resources');

            return redirect()->route('company.worker', ['worker' => $worker->id]);
        }

        $this->flashMessage('success', 'company.assign_labour', ['labourname' => $labour->name]);

        return redirect()->route('company.worker', ['worker' => $worker->id]);
    }

    public function stopLabour(LabourActive $activeLabour): RedirectResponse
    {
        $activeLabour->loadMissing('companyWorker');
        $worker = $activeLabour->companyWorker;
        abort_unless($worker, 404);
        Gate::authorize('stopLabour', $worker);

        $status = $this->production->requestStop($activeLabour);
        $this->flashMessage('info', 'company.'.($status === 'stopping' ? 'labour_stopping' : 'labour_stopped'));

        return redirect()->route('company.worker', ['worker' => $worker->id]);
    }

    public function fire(CompanyWorker $worker): RedirectResponse
    {
        Gate::authorize('fire', $worker);
        $worker->loadMissing('company', 'site');

        $company = $worker->company;
        $site = $worker->site;
        abort_unless($company && $site, 404);

        if ($worker->activeLabours()->exists() || $worker->freightTrips()->open()->exists()) {
            $this->flashMessage('error', 'company.fire_busy');

            return redirect()->route('company.worker', ['worker' => $worker->id]);
        }

        $settlement = DB::transaction(function () use ($worker, $site) {
            $site->company()->lockForUpdate()->firstOrFail();
            $worker->refresh();
            abort_if($worker->activeLabours()->exists() || $worker->freightTrips()->open()->exists(), 422);
            $settlement = $this->settleWorkerSalary($worker, $site);

            app(SiteEventRecorder::class)->record($site, 'dismissed', ['worker' => $worker->name, 'amount' => $settlement['paid'], 'unpaid' => $settlement['unpaid']], $worker->id);
            $worker->delete();

            return $settlement;
        });

        $this->flashMessage('success', 'company.fire', $settlement);

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    public function pay(Company $company, CompanySite $site): RedirectResponse
    {
        abort_unless((int) $site->company_id === (int) $company->id, 404);
        Gate::authorize('manageWorkers', $site);

        $paid = app(PayrollService::class)->pay($site);

        if ($paid === null) {
            $this->flashMessage('error', 'company.pay_no_money');
        } else {
            $this->flashMessage('info', 'company.pay', $paid);
        }

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    private function workload(CompanyWorker $worker): float
    {
        return $worker->activeLabours->sum(function ($labour) {
            $workload = (int) ($labour->labour?->workload ?? 0);

            return $workload > 0 ? (1 / $workload) * (int) $labour->instances : 0;
        });
    }

    private function possibleLabours(CompanyWorker $worker)
    {
        $worker->loadMissing('site', 'activeLabours.labour');

        return Labour::query()
            ->with('components.item')
            ->where('type', '<=', (int) $worker->type)
            ->orderByRaw('LOWER(name)')
            ->get()
            ->filter(fn (Labour $labour) => $this->labourFitsCapacity($worker, $labour)
                && $worker->site?->location_id
                && $this->production->maxInstancesByResources($worker->site, $labour) > 0)
            ->values();
    }

    private function labourFitsCapacity(CompanyWorker $worker, Labour $labour): bool
    {
        if ((int) $labour->workload <= 0) {
            return false;
        }

        return $this->maxInstances($worker, $labour) >= 1;
    }

    private function maxInstances(CompanyWorker $worker, Labour $labour): int
    {
        return (int) floor(max(0, 1 - $this->workload($worker)) * (int) $labour->workload);
    }

    private function randomWorkerName(): string
    {
        $firstNames = ['Verion', 'Limnas', 'Kartrim', 'Parnyas', 'Hirion', 'Malnaetos', 'Wayront', 'Emmant', 'Piritugd', 'Lywin', 'Kamren'];
        $lastNames = ['Syrwantal', 'Karimtelmar', 'Vincis', 'Aralyis', 'Ewentem', 'Ionaer', 'Sayarmel'];

        return $firstNames[array_rand($firstNames)].' '.$lastNames[array_rand($lastNames)];
    }

    private function simulationContext(InventoryMutationKind $kind, string $sourceType, int $sourceId): InventoryMutationContext
    {
        return new InventoryMutationContext($kind, InventoryMutationClock::SIMULATION, now()->timestamp, $sourceType, $sourceId);
    }

    private function settleWorkerSalary(CompanyWorker $worker, CompanySite $site): array
    {
        $owed = app(PayrollService::class)->owedSalary($worker);
        $paid = 0;

        if ($owed > 0) {
            $paid = $this->inventory->debitStack(
                1,
                $owed,
                PermissionEntityType::COMPANY_SITE,
                $site->id,
                InventoryStockState::RESERVED->value,
                $this->simulationContext(InventoryMutationKind::CONSUMPTION, 'company_worker', $worker->id),
            );
        }

        return [
            'workername' => $worker->name,
            'owed' => $owed,
            'paid' => $paid,
            'unpaid' => max(0, $owed - $paid),
        ];
    }
}
