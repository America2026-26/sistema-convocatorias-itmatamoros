@extends('layouts.app')

@section('title', 'Segundo filtro - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
        <h1 class="mt-4 text-2xl font-bold text-gray-900">Segundo filtro</h1>
        <p class="mt-1 text-sm text-gray-600">Postulaciones aprobadas en el primer filtro que esperan dictamen de la Comisión.</p>
        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        <div class="mt-6 space-y-4">
            @forelse ($convocatorias as $convocatoria)
                <article class="flex flex-col justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                    <div>
                        <h2 class="font-semibold text-gray-900">{{ $convocatoria->titulo }}</h2>
                        <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
                        <p class="mt-1 text-sm text-gray-600">{{ number_format($convocatoria->segundo_filtro_pendientes_count) }} pendiente(s) de observación final</p>
                    </div>
                    <a href="{{ route('dictaminador.segundo-filtro.show', $convocatoria) }}"
                        class="rounded-lg bg-rose-900 px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-rose-800">
                        Ver postulaciones
                    </a>
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">No hay convocatorias con postulaciones pendientes en el segundo filtro.</p>
            @endforelse
        </div>

        <div class="mt-5">{{ $convocatorias->links() }}</div>

        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">Dictámenes definitivos pendientes</h2>
            <p class="mt-1 text-sm text-gray-600">
                La Comisión debe registrar y firmar la decisión definitiva de las postulaciones no beneficiadas cuyo plazo de inconformidad terminó sin una solicitud. El resultado preliminar no se convierte automáticamente en definitivo.
            </p>
            <div class="mt-5 space-y-4">
                @forelse ($awaitingDefinitiveResults as $postulacion)
                    <article class="flex flex-col justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 p-5 sm:flex-row sm:items-center">
                        <div>
                            <h3 class="font-semibold text-gray-900">Expediente #{{ $postulacion->id }}</h3>
                            <p class="mt-1 text-sm text-gray-700">{{ $postulacion->convocatoria->titulo }}</p>
                            <p class="mt-1 text-xs text-gray-600">
                                Dictamen preliminar emitido el {{ $postulacion->resultado_revisado_en->format('d/m/Y') }}; plazo de inconformidad concluido.
                            </p>
                        </div>
                        <a href="{{ route('dictaminador.segundo-filtro.postulacion', $postulacion) }}"
                            class="rounded-lg bg-rose-900 px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-rose-800">
                            Registrar dictamen definitivo
                        </a>
                    </article>
                @empty
                    <p class="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-500">
                        No hay dictámenes definitivos pendientes de registro.
                    </p>
                @endforelse
            </div>
            <div class="mt-5">{{ $awaitingDefinitiveResults->links() }}</div>
        </section>
    </section>
@endsection
