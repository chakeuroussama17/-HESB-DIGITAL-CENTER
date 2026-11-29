<x-layouts.app :title="$company->exists ? 'Edit '.$company->name : 'Add company'" section="Administration">
    <form method="POST" action="{{ $company->exists ? route('admin.companies.update', $company) : route('admin.companies.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5">
        @csrf
        @if ($company->exists) @method('PUT') @endif
        <div>
            <label for="name" class="label">Company name</label>
            <input id="name" name="name" value="{{ old('name', $company->name) }}" required maxlength="120" class="field">
        </div>
        <div class="grid sm:grid-cols-2 gap-5">
            <div>
                <label for="code" class="label">Short code</label>
                <input id="code" name="code" value="{{ old('code', $company->code) }}" required maxlength="20" class="field uppercase font-mono" placeholder="e.g. HAUTO">
                <p class="mt-1 text-xs text-ink-muted">Used in file names and Excel templates.</p>
            </div>
            <div>
                <label for="color" class="label">Chart colour</label>
                <div class="flex items-center gap-3">
                    <input id="color" name="color" type="color" value="{{ old('color', $company->color) }}" class="h-[50px] w-20 rounded-card border border-line bg-field p-1 cursor-pointer">
                    <span class="text-xs text-ink-muted">Identifies the company in charts and lists.</span>
                </div>
            </div>
        </div>
        <div>
            <label for="logo" class="label">Logo</label>
            <div class="flex flex-wrap items-center gap-4">
                <x-company-logo :company="$company" size="xl" />
                <div class="min-w-0 space-y-2">
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"
                           class="block text-sm text-ink-muted file:mr-3 file:rounded-control file:border-0 file:bg-brand-300 file:px-4 file:py-2 file:text-xs file:font-bold file:text-white file:cursor-pointer">
                    <p class="text-xs text-ink-muted">PNG, JPG or WebP, up to 2 MB. A wide logo on a white or transparent background looks best.</p>
                    @if ($company->logo_path)
                        <label class="flex items-center gap-2 text-xs cursor-pointer">
                            <input type="checkbox" name="remove_logo" value="1" class="size-4 accent-brand-300"> Remove logo (show initials instead)
                        </label>
                    @endif
                </div>
            </div>
        </div>
        <label class="flex items-center gap-3 text-sm cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $company->is_active)) class="size-4 accent-brand-300">
            Active. Inactive companies disappear from dashboards and their users cannot sign in. Data is kept.
        </label>
        <label class="flex items-start gap-3 text-sm cursor-pointer">
            <input type="hidden" name="in_group_total" value="0">
            <input type="checkbox" name="in_group_total" value="1" @checked(old('in_group_total', $company->in_group_total ?? true)) class="size-4 mt-0.5 accent-brand-300">
            <span>Include in group totals.
                <span class="block text-xs text-ink-muted">Untick for HESB headquarters: it keeps its own dashboard but is left out of the group dashboard, scoreboard, comparison, submission tracker and group export.</span>
            </span>
        </label>
        <div class="flex gap-3 pt-2">
            <button class="btn-primary">{{ $company->exists ? 'Save changes' : 'Add company' }}</button>
            <a href="{{ route('admin.companies.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
</x-layouts.app>
