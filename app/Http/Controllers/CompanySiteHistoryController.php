<?php

namespace App\Http\Controllers;

use App\Http\Requests\Economy\SiteHistoryRequest;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Repositories\Economy\SiteHistoryRepository;
use Illuminate\View\View;

class CompanySiteHistoryController
{
    public function __invoke(SiteHistoryRequest $request, Company $company, CompanySite $site, SiteHistoryRepository $history): View
    {
        abort_unless((int) $site->company_id === (int) $company->id, 404);
        $filter = $request->validated('filter', 'all');
        $worker = $request->integer('worker') ?: null;

        return view('company.history', [
            'company' => $company, 'site' => $site, 'filter' => $filter, 'worker' => $worker,
            'history' => $history->paginate($site, $filter, $worker),
            'workers' => $history->workers($site),
        ]);
    }
}
