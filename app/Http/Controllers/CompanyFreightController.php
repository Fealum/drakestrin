<?php

namespace App\Http\Controllers;

use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\FreightTrip;
use App\Services\Economy\FreightService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CompanyFreightController extends Controller
{
    public function dispatch(Request $request, Company $company, CompanySite $site, FreightService $freight): RedirectResponse
    {
        return $this->submit($company, $site, function () use ($request, $site, $freight) {
            $data = $request->validate([
                'destination_id' => ['required', 'integer', 'min:1'],
                'worker_id' => ['required', 'integer', 'min:1'],
                'wait_for_return_cargo' => ['sometimes', 'boolean'],
            ]);
            $freight->dispatch($site, $data['destination_id'], $data['worker_id'], $this->cargo($request),
                $request->boolean('wait_for_return_cargo'));
        });
    }

    public function returnHome(Request $request, Company $company, CompanySite $site, FreightTrip $trip, FreightService $freight): RedirectResponse
    {
        return $this->submit($company, $site, fn () => $freight->returnHome($site, $trip, $this->cargo($request)));
    }

    private function submit(Company $company, CompanySite $site, callable $operation): RedirectResponse
    {
        abort_unless((int) $site->company_id === (int) $company->id, 404);
        $this->authorize('manageInventory', $site);
        $url = route('company.view', $company).'#site-'.$site->id;
        try {
            $operation();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($url);
        }

        return redirect()->to($url);
    }

    /** @return array<int, string|null> */
    private function cargo(Request $request): array
    {
        $data = $request->validate([
            'cargo' => ['sometimes', 'array'],
            'cargo.*' => ['required', 'in:1'],
            'cargo_quantity' => ['sometimes', 'array'],
            'cargo_quantity.*' => ['nullable', 'string', 'max:64'],
        ]);
        $items = [];
        foreach ($data['cargo'] ?? [] as $id => $selected) {
            if (! ctype_digit((string) $id) || (int) $id < 1) {
                throw ValidationException::withMessages(['cargo' => 'Ungültige Frachtauswahl.']);
            }
            $items[(int) $id] = $data['cargo_quantity'][$id] ?? null;
        }

        return $items;
    }
}
