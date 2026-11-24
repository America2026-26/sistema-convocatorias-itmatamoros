@extends('layouts.app')

@section('title', 'Expediente para segundo filtro')

@section('content')
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <x-back-button href="{{ route('dictaminador.segundo-filtro.show', $postulacion->convocatoria) }}" label="Volver a postulaciones" />

        @if (session('status'))
            <p role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <article class="mt-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold text-gray-900">Expediente #{{ $postulacion->id }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ $postulacion->convocatoria->titulo }}</p>
            <x-convocatoria-reviewer-deadline :convocatoria="$postulacion->convocatoria" />

            @if ($postulacion->comentarios_revision)
                <section class="mt-5 rounded-lg border border-sky-200 bg-sky-50 p-4">
                    <h2 class="font-semibold text-sky-950">Indicaciones del primer filtro</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-sky-900">{{ $postulacion->comentarios_revision }}</p>
                </section>
            @endif

            <x-postulacion-pdf-viewer
                :postulacion="$postulacion"
                :documents="$postulacion->documentos"
                document-route="dictaminador.postulantes.required-document"
                :legacy-url="$postulacion->documento_path ? route('dictaminador.postulantes.document', $postulacion) : null"
                heading="Documentación entregada"
                empty-message="No se adjuntaron documentos."
            />

            <section class="mt-6 border-t border-gray-100 pt-5">
                <h2 class="font-bold text-gray-900">Registrar resultado final</h2>
                <p class="mt-1 text-sm text-gray-600">Solo puede haber una postulación aprobada por convocatoria. Adjunta el PDF que recibirá el aspirante.</p>
                <form action="{{ route('dictaminador.segundo-filtro.result', $postulacion) }}" method="POST" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    @method('PATCH')
                    <label class="block text-sm font-medium text-gray-700">
                        Resultado
                        <select name="resultado_final" required class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-rose-800 focus:ring-rose-800">
                            <option value="">Selecciona un resultado</option>
                            <option value="{{ \App\Models\Postulacion::FINAL_STATUS_APPROVED }}" @selected(old('resultado_final') === \App\Models\Postulacion::FINAL_STATUS_APPROVED)>Aprobado</option>
                            <option value="{{ \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED }}" @selected(old('resultado_final') === \App\Models\Postulacion::FINAL_STATUS_NOT_APPROVED)>No aprobado</option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-gray-700">
                        PDF del resultado (máximo 10 MB)
                        <input type="file" name="documento_resultado" accept="application/pdf,.pdf" required
                            class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm">
                    </label>
                    <button type="submit" class="rounded-lg bg-rose-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Guardar resultado y entregar PDF
                    </button>
                </form>
            </section>
        </article>
    </section>
@endsection
