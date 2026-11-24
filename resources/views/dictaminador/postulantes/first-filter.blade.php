@extends('layouts.app')

@section('title', 'Primer filtro - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dictaminador.postulantes.index') }}" label="Volver a postulantes" />
        <h1 class="mt-4 text-2xl font-bold text-gray-900">Primer filtro</h1>
        <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
        <p class="mt-1 text-sm text-gray-600">{{ $convocatoria->titulo }} · {{ $postulaciones->total() }} expediente(s) pendiente(s)</p>

        <div class="mt-6 space-y-4">
            @forelse ($postulaciones as $postulacion)
                <article class="flex flex-col justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                    <div>
                        <h2 class="font-semibold text-gray-900">Expediente #{{ $postulacion->id }}</h2>
                        <p class="mt-1 text-sm text-gray-600">Recibido el {{ $postulacion->created_at->format('d/m/Y') }}</p>
                    </div>
                    <a href="{{ route('dictaminador.postulantes.show', $postulacion) }}"
                        class="rounded-lg bg-rose-900 px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-rose-800">
                        Revisar expediente
                    </a>
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">No hay expedientes pendientes en el primer filtro.</p>
            @endforelse
        </div>

        <div class="mt-5">{{ $postulaciones->links() }}</div>
    </section>
@endsection
