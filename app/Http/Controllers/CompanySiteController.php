<?php

namespace App\Http\Controllers;

use App\Http\Requests\Economy\UpdateSiteScheduleRequest;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Services\Economy\SiteEventRecorder;
use App\Services\Economy\SiteScheduleService;
use App\Services\Economy\WorkCalendar;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanySiteController extends Controller
{
    public function schedule(UpdateSiteScheduleRequest $request, Company $company, CompanySite $site): RedirectResponse
    {
        $this->assertCompany($company, $site);
        try {
            app(SiteScheduleService::class)->change($site, $request->integer('start_hour'));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('company.view', $company).'#site-'.$site->id);
        }

        return redirect()->route('company.view', $company)->withFragment('site-'.$site->id);
    }

    public function __construct(PermissionService $permissionService)
    {
        parent::__construct($permissionService);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('manage', $company);
        $data = $this->validatedData($request, $company);

        $site = $company->sites()->create([
            'name' => trim($data['name']),
            'location_id' => (int) $data['location_id'],
        ]);

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    public function update(Request $request, Company $company, CompanySite $site): RedirectResponse
    {
        $this->assertCompany($company, $site);
        $this->authorize('update', $site);
        $data = $this->validatedData($request, $company, $site);
        $newLocationId = (int) $data['location_id'];

        if ($site->location_id !== null
            && $newLocationId !== (int) $site->location_id
            && ($site->inventory()->exists() || $site->workers()->exists() || $site->hasOpenFreight())) {
            return redirect()->route('company.view', $company)->withFragment('site-'.$site->id)
                ->withInput()->withErrors(['location_id' => 'Ein Standort mit Inventar, Beschäftigten oder laufenden Frachtfahrten kann nicht verlegt werden.']);
        }

        DB::transaction(function () use ($site, $data, $newLocationId) {
            $site->company()->lockForUpdate()->firstOrFail();
            $site->refresh();
            if ($site->location_id !== null && $newLocationId !== (int) $site->location_id
                && ($site->inventory()->exists() || $site->workers()->exists() || $site->hasOpenFreight())) {
                throw ValidationException::withMessages(['location_id' => 'Ein Standort mit Inventar, Beschäftigten oder laufenden Frachtfahrten kann nicht verlegt werden.'])
                    ->redirectTo(route('company.view', $site->company_id).'#site-'.$site->id);
            }
            $resolving = $site->location_id === null;
            $site->update(['name' => trim($data['name']), 'location_id' => $newLocationId]);
            if ($resolving) {
                $calendar = app(WorkCalendar::class);
                foreach ($site->workers()->with('activeLabours.currentRun')->get() as $worker) {
                    foreach ($worker->activeLabours as $task) {
                        if (! $task->uses_work_calendar) {
                            continue;
                        }
                        if ($run = $task->currentRun) {
                            $due = $calendar->completion($site, now()->timestamp, $run->required_work_seconds - $run->worked_seconds);
                            $run->update(['progress_at' => now()->timestamp, 'due_at' => $due]);
                        } else {
                            $due = $calendar->nextStart($site, now()->timestamp);
                        }
                        $task->update(['until' => $due]);
                    }
                }
                app(SiteEventRecorder::class)->record($site, 'location', ['location_id' => $newLocationId]);
            }
        });

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    public function headquarters(Company $company, CompanySite $site): RedirectResponse
    {
        $this->assertCompany($company, $site);
        $this->authorize('update', $site);
        abort_if($site->location_id === null, 422, 'Ein ungeklärter Standort kann nicht Hauptsitz werden.');
        $company->update(['headquarters_site_id' => $site->id]);

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$site->id);
    }

    public function destroy(Request $request, Company $company, CompanySite $site): RedirectResponse
    {
        $this->assertCompany($company, $site);
        $this->authorize('delete', $site);

        if ((int) $company->headquarters_site_id === (int) $site->id) {
            return back()->withErrors(['site' => 'Bestimme zuerst einen anderen Hauptsitz.']);
        }

        if ($company->sites()->count() <= 1 || $site->inventory()->exists() || $site->workers()->exists()) {
            return back()->withErrors(['site' => 'Der letzte, befüllte oder beschäftigte Standort kann nicht gelöscht werden.']);
        }

        DB::transaction(function () use ($request, $company, $site) {
            $company = $site->company()->lockForUpdate()->firstOrFail();
            if ($company->sites()->count() <= 1 || (int) $company->headquarters_site_id === $site->id
                || $site->inventory()->exists() || $site->workers()->exists() || $site->hasOpenFreight()) {
                throw ValidationException::withMessages(['site' => 'Dieser Standort kann zurzeit nicht gelöscht werden.']);
            }
            $site->representatives()->get()->each(function ($representative) use ($request, $company, $site) {
                DB::table('company_role_events')->insert([
                    'company_id' => $company->id,
                    'company_site_id' => $site->id,
                    'character_id' => $representative->character_id,
                    'role' => $representative->role->value,
                    'action' => 'dismissed',
                    'acted_by_user_id' => $request->user()->id,
                    'created_at' => now(),
                ]);
            });
            $site->representatives()->delete();
            $site->productionRuns()->update(['company_site_id' => null]);
            $site->delete();
        });

        return redirect()->route('company.view', ['company' => $company->id])->withFragment('site-'.$company->headquarters_site_id);
    }

    private function validatedData(Request $request, Company $company, ?CompanySite $site = null): array
    {
        try {
            return $request->validate($this->rules($company, $site));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('company.view', $company).'#'.($site ? 'site-'.$site->id : 'company-add-site'));
        }
    }

    private function rules(Company $company, ?CompanySite $site = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'location_id' => [
                'required',
                'integer',
                Rule::exists('locations', 'id'),
                Rule::unique('company_sites', 'location_id')->where('company_id', $company->id)->ignore($site?->id),
            ],
        ];
    }

    private function assertCompany(Company $company, CompanySite $site): void
    {
        abort_unless((int) $site->company_id === (int) $company->id, 404);
    }
}
