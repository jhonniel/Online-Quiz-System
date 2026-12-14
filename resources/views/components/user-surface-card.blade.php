{{-- White content surface (no section header) — profile panels, embedded layouts --}}
@php
    $surfaceClasses = 'min-w-0 rounded-xl border border-slate-200/90 bg-white shadow-sm ring-1 ring-slate-900/[0.04]';
    // Allow callers to opt into overflow-visible (e.g. profile avatar hanging over the cover).
    if (! str_contains((string) ($attributes['class'] ?? ''), 'overflow-')) {
        $surfaceClasses .= ' overflow-hidden';
    }
@endphp
<section {{ $attributes->merge(['class' => $surfaceClasses]) }}>
    {{ $slot }}
</section>
