@props([
    'code',
    'status' => 'none',
])

@php
    $plazaStatuses = [
        'occupied' => [
            'label' => 'Ocupada',
            'classes' => 'border-slate-300 bg-slate-200 text-slate-800 ring-1 ring-slate-300',
        ],
        'offered' => [
            'label' => 'Ofertada en convocatoria vigente',
            'classes' => 'border-emerald-300 bg-emerald-100 text-emerald-900 ring-1 ring-emerald-200',
        ],
        'none' => [
            'label' => 'Sin oferta vigente',
            'classes' => 'border-slate-200 bg-slate-50 text-slate-700',
        ],
    ];

    $status = array_key_exists($status, $plazaStatuses) ? $status : 'none';
    $plazaStatus = $plazaStatuses[$status];
    $focusRingClass = $status === 'offered' ? 'focus:ring-emerald-500' : 'focus:ring-slate-400';
@endphp

@if ($status === 'offered')
    <a
        href="{{ route('home', ['plaza' => $code]) }}#convocatorias"
        {{ $attributes->merge([
            'class' => 'inline-flex cursor-pointer items-center justify-center rounded-lg border px-2.5 py-1 font-mono text-sm transition hover:brightness-95 focus:outline-none focus:ring-2 '.$focusRingClass.' focus:ring-offset-2 '.$plazaStatus['classes'],
        ]) }}
        data-plaza-code="{{ $code }}"
        data-plaza-status="{{ $status }}"
        title="{{ $plazaStatus['label'] }}. Ver la convocatoria relacionada."
        aria-label="Plaza {{ $code }}: {{ $plazaStatus['label'] }}"
    >
        {{ $code }}
    </a>
@else
    <span
        {{ $attributes->merge([
            'class' => 'inline-flex items-center justify-center rounded-lg border px-2.5 py-1 font-mono text-sm '.$plazaStatus['classes'],
        ]) }}
        data-plaza-code="{{ $code }}"
        data-plaza-status="{{ $status }}"
        title="{{ $plazaStatus['label'] }}"
        aria-label="Plaza {{ $code }}: {{ $plazaStatus['label'] }}"
    >
        {{ $code }}
    </span>
@endif