@extends('layouts.app')

@section('title', 'Postulaciones pendientes - Segundo filtro')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dictaminador.segundo-filtro.index') }}" label="Volver al segundo filtro" />
        <h1 class="mt-4 text-2xl font-bold text-gray-900">{{ $convocatoria->titulo }}</h1>
        <x-convocatoria-reviewer-deadline :convocatoria="$convocatoria" />
        <p class="mt-1 text-sm text-gray-600">{{ $postulaciones->total() }} postulación(es) aprobada(s) en el primer filtro y pendiente(s) de dictamen de la Comisión.</p>

        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <div class="mt-5 space-y-3">
            @forelse ($postulaciones as $postulacion)
                <article class="flex flex-col justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                    <div>
                        <h2 class="font-semibold text-gray-900">Expediente #{{ $postulacion->id }}</h2>
                        <p class="mt-1 text-sm text-gray-600">Aprobado en primer filtro · {{ $postulacion->documentos->count() }} documento(s)</p>
                    </div>
                    <a href="{{ route('dictaminador.segundo-filtro.postulacion', $postulacion) }}"
                        class="rounded-lg bg-rose-900 px-4 py-2 text-center text-sm font-semibold text-white transition hover:bg-rose-800">
                        Revisar expediente
                    </a>
                </article>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">No quedan postulaciones pendientes en el segundo filtro.</p>
            @endforelse
        </div>

        <div class="mt-5">{{ $postulaciones->links() }}</div>
    </section>
@endsection
