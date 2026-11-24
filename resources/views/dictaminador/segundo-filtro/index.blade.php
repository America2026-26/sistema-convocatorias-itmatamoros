@extends('layouts.app')

@section('title', 'Segundo filtro - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dashboard') }}" label="Volver al panel" />
        <h1 class="mt-4 text-2xl font-bold text-gray-900">Segundo filtro</h1>
        <p class="mt-1 text-sm text-gray-600">Postulaciones aprobadas en el primer filtro que aún requieren resultado final.</p>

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
    </section>
@endsection
