<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanyRequest;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(): View
    {
        $this->authorize('create', Company::class);

        return view('admin.companies.index', [
            'companies' => Company::withCount('users')->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Company::class);

        return view('admin.companies.form', ['company' => new Company(['color' => '#4FD1C5', 'is_active' => true])]);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $this->authorize('create', Company::class);
        $company = Company::create($this->fields($request));
        $this->saveLogo($request, $company);
        AuditLog::record('company.created', $company, ['company_id' => $company->id, 'new' => $company->name]);

        return redirect()->route('admin.companies.index')->with('status', "{$company->name} added. Create a user for it next.");
    }

    public function edit(Company $company): View
    {
        $this->authorize('update', $company);

        return view('admin.companies.form', compact('company'));
    }

    public function update(CompanyRequest $request, Company $company): RedirectResponse
    {
        $this->authorize('update', $company);
        $before = $company->only(['name', 'code', 'color', 'logo_path', 'is_active', 'in_group_total']);
        $company->update($this->fields($request));
        $this->saveLogo($request, $company);
        AuditLog::record('company.updated', $company, [
            'company_id' => $company->id, 'old' => json_encode($before), 'new' => json_encode($company->only(array_keys($before))),
        ]);

        return redirect()->route('admin.companies.index')->with('status', "{$company->name} updated.");
    }

    private function fields(CompanyRequest $request): array
    {
        return $request->safe()->except(['logo', 'remove_logo']);
    }

    /** Store an uploaded logo under public/images/logos/uploads, or clear it when asked. */
    private function saveLogo(CompanyRequest $request, Company $company): void
    {
        $old = $company->logo_path;
        if ($file = $request->file('logo')) {
            $ext = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
            $name = Str::lower($company->code).'-'.Str::random(10).'.'.$ext;
            $file->move(public_path(Company::LOGO_UPLOAD_DIR), $name);
            $company->update(['logo_path' => Company::LOGO_UPLOAD_DIR.'/'.$name]);
        } elseif ($request->boolean('remove_logo')) {
            $company->update(['logo_path' => null]);
        }
        // Only delete files we uploaded; shipped logos in images/logos stay.
        if ($old && $old !== $company->logo_path && str_starts_with($old, Company::LOGO_UPLOAD_DIR.'/')) {
            File::delete(public_path($old));
        }
    }
}
