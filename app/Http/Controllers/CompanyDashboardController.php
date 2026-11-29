<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Discussion;
use App\Models\Entry;
use App\Services\Finance\FinanceGuru;
use App\Services\Finance\PerformanceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyDashboardController extends Controller
{
    public function show(Request $request, PerformanceService $performance, FinanceGuru $guru, ?Company $company = null): View
    {
        $company = $this->resolveCompany($request, $company);
        $year = $this->year($request);

        $data = $performance->dashboard(collect([$company]), $year);

        $user = $request->user();
        $discussions = Discussion::visibleTo($user)->where('company_id', $company->id)
            ->with(['lastAuthor:id,name,role', 'reads' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderByDesc('last_activity_at')->limit(4)->get();

        return view('company.dashboard', $data + [
            'company' => $company,
            'discussions' => $discussions,
            'openDiscussions' => Discussion::where(['company_id' => $company->id, 'status' => 'open'])->count(),
            'advice' => $guru->advise($data),
            'years' => $this->years(Entry::where('company_id', $company->id)),
        ]);
    }
}
