@extends('layouts.app')

@section('title', 'Postulantes - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6">
            <x-back-button href="{{ route('dictaminador.postulantes.index') }}" label="Volver al panel" />
            <h1 class="text-2xl font-bold text-gray-900">Postulantes</h1>
            <p class="mt-1 text-sm text-gray-600">Consulta únicamente la cantidad de postulantes por convocatoria.</p>
        </div>
        <div class="space-y-4">
            @forelse ($convocatorias as $convocatoria)
                <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-900">{{ $convocatoria->tipo_personal }}</span>
                            <h2 class="mt-2 font-bold text-gray-900">{{ $convocatoria->titulo }}</h2>
                            <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
                            <p class="mt-1 text-sm text-gray-600">{{ number_format($convocatoria->postulantes_count) }} postulante(s)</p>
                            @if ($convocatoria->isClosed())
                                <p class="mt-1 text-sm text-gray-600">
                                    Primer filtro pendiente: {{ number_format($convocatoria->primer_filtro_pendientes_count) }}
                                </p>
                                @if ($convocatoria->primer_filtro_pendientes_count > 0)
                                    <a href="{{ route('dictaminador.postulantes.first-filter', $convocatoria) }}"
                                        class="mt-3 inline-flex rounded-lg bg-rose-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-rose-800">
                                        Revisar primer filtro
                                    </a>
                                @endif
                            @else
                                <p class="mt-1 text-xs text-gray-500">La revisión de expedientes estará disponible al cierre.</p>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">Todavía no hay postulaciones.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $convocatorias->links() }}</div>
    </section>
@endsection


