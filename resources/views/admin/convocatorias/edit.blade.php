@extends('layouts.app')

@section('title', 'Editar convocatoria - Panel del Dictaminador')

@section('content')
    <section class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6 flex items-center gap-3">
            <x-back-button href="{{ route('admin.convocatorias.index') }}" label="Volver a convocatorias" />
            <h1 class="text-2xl font-bold text-gray-900">Editar convocatoria</h1>
        </div>
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
            <p class="font-semibold">
                Actualiza {{ $convocatoria->numero_convocatoria ?: 'la convocatoria' }}:
                {{ $convocatoria->tipo_concurso }} para personal {{ strtolower($convocatoria->tipo_personal) }}.
            </p>
            <p class="mt-1">
                La fecha original de publicación es {{ $convocatoria->fecha_publicacion?->format('d/m/Y') }} y se conserva al guardar.
                Los campos de las bases se ajustan al tipo de personal y concurso seleccionado.
            </p>
        </div>
        @include('admin.convocatorias._form', [
            'action' => route('admin.convocatorias.update', $convocatoria),
            'method' => 'PUT',
            'submitLabel' => 'Guardar cambios',
            'tipoConcurso' => $convocatoria->tipo_concurso,
            'tipoPersonal' => $convocatoria->tipo_personal,
        ])
    </section>
@endsection
