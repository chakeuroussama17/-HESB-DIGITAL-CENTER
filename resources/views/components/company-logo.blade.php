@props(['company', 'size' => 'sm', 'accent' => false])
{{--
    Company logo on a white tile (logos are made for light backgrounds, so this works in both themes).
    Falls back to the company's colour with its initials. `accent` adds a bar in the chart colour,
    for places where the colour is also the key to a chart.
--}}
@php
    $box = [
        'xs' => 'h-5 w-8 p-0.5 rounded-[5px] text-[8px]',
        'sm' => 'h-7 w-10 p-0.5 rounded-md text-[10px]',
        'md' => 'h-10 w-14 p-1 rounded-control text-xs',
        'lg' => 'h-16 w-20 p-1.5 rounded-control text-sm',
        'xl' => 'h-24 w-28 p-2 rounded-card text-base',
    ][$size] ?? 'h-7 w-10 p-0.5 rounded-md text-[10px]';
    $url = $company->logoUrl();
@endphp
<span {{ $attributes->class(["relative inline-grid place-items-center shrink-0 overflow-hidden {$box}", 'bg-white ring-1 ring-black/5' => $url, 'text-white font-black' => ! $url]) }}
      @unless ($url) style="background: {{ $company->color }}" @endunless
      title="{{ $company->name }}">
    @if ($url)
        <img src="{{ $url }}" alt="{{ $company->name }} logo" class="max-h-full max-w-full object-contain mx-auto" loading="lazy" decoding="async">
    @else
        <span aria-hidden="true">{{ $company->initials() }}</span><span class="sr-only">{{ $company->name }}</span>
    @endif
    @if ($accent && $url)
        <span class="absolute inset-x-0 bottom-0 h-[3px]" style="background: {{ $company->color }}" aria-hidden="true"></span>
    @endif
</span>
