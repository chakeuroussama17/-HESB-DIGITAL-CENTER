@props(['tone' => 'muted'])
@php $excluded = \App\Models\Company::excludedFromGroup(); @endphp
@if ($excluded->isNotEmpty())
    <span {{ $attributes->merge(['class' => $tone === 'banner' ? 'badge bg-white/15 text-white' : 'badge-muted']) }}
          title="These companies keep their own dashboard but are not part of group totals, rankings or the tracker.">
        <x-icon name="building" class="size-3.5" />
        Excludes {{ $excluded->pluck('name')->join(', ', ' and ') }} (HQ)
    </span>
@endif
